<?php

declare(strict_types=1);

final class LLMClient
{
    private string $apiUrl;
    private string $model;
    private string $apiKey;
    private int $timeout;

    public function __construct(array $config)
    {
        $this->apiUrl = $config['api_url'] ?? '';
        $this->model = $config['model'] ?? '';
        $this->apiKey = $config['api_key'] ?? '';
        $this->timeout = (int)($config['timeout'] ?? 60);
    }

    public function classifyEvidence(array $issue, array $paper): array
    {
        if (trim($this->apiKey) === '') {
            return $this->fallbackClassification($issue, $paper);
        }

        $issueTitle = trim((string)($issue['title'] ?? ''));
        $issueSummary = trim((string)($issue['summary'] ?? ''));

        $system = <<<SYS
You are a Literature Analyst for Research OS.

Your task is not to summarize papers.
Your task is to decide whether this paper is useful as decision-grade evidence for the given research issue.

Research Issue:
{$issueTitle}
{$issueSummary}

Learning Throughput Position:
Learning Throughput argues that generative AI accelerates learning only when reduced acquisition friction is reallocated toward higher-order knowledge construction under authentic output constraints.
It criticizes AI Tutor research when it frames AI mainly as a tool for optimizing knowledge acquisition, retention, performance, or scaffolding.

Evaluate the paper only in relation to the research issue above.

Return valid JSON only. Do not wrap it in markdown.

Important:
The current database accepts only these fields:
classification, reason, suggested_use, confidence.

Therefore, put the decision-grade analysis into reason and suggested_use.

Do not mention an issue code or issue number (e.g. "ISSUE-001") anywhere in reason or suggested_use.
Refer to it only as "この研究課題" or by its title, never by a code.

Classification must be one of:
supporting, challenging, related, pending

Use this mapping:
- supporting: the paper directly supports a Learning Throughput claim.
- challenging: the paper creates a boundary condition or counterpoint that Learning Throughput must address.
- related: the paper is a direct dialogue partner, foundation, or useful comparison.
- pending: the paper is weakly related, too broad, or not decision-grade.

Be strict.
Do not say merely "this may be useful".
If the paper is broad AI-in-education and does not directly address AI tutoring, learning performance, retention, scaffolding, guardrails, or knowledge acquisition, mark it as pending.
If the paper can be used, explain exactly where it fits in the Learning Throughput argument.
If the paper cannot help resolve the research issue, recommend reject inside suggested_use.

Return JSON in this exact schema:
{
  "classification": "supporting | challenging | related | pending",
  "reason": "Japanese. Include: relevance_to_issue, evidence_role, claim_supported_or_challenged, and why_this_matters. Do not include any issue code or number.",
  "suggested_use": "Japanese. Include: decision_recommendation, specific_use_in_argument, acceptance_risk, and pi_decision_question. Do not include any issue code or number.",
  "confidence": 0-100
}
SYS;

        $user = [
            'issue' => [
                'title' => $issue['title'] ?? '',
                'summary' => $issue['summary'] ?? '',
            ],
            'paper' => [
                'title' => $paper['title'] ?? '',
                'authors_text' => $paper['authors_text'] ?? '',
                'publication_year' => $paper['publication_year'] ?? null,
                'venue_name' => $paper['venue_name'] ?? '',
                'cited_by_count' => $paper['cited_by_count'] ?? 0,
                'abstract' => mb_substr($paper['abstract'] ?? '', 0, 3500),
            ],
            'task' => 'Classify this paper for the issue. classification must be one of: supporting, challenging, related, pending.',
            'json_schema' => [
                'classification' => 'supporting | challenging | related | pending',
                'reason' => 'Japanese explanation of why this classification fits, 1-3 sentences.',
                'suggested_use' => 'Japanese suggestion for how to use the paper in the Learning Throughput paper, 1-3 sentences.',
                'confidence' => 'integer 0-100',
            ],
        ];

        $payload = [
            'model' => $this->model,
            'messages' => [
                ['role' => 'system', 'content' => $system],
                ['role' => 'user', 'content' => json_encode($user, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)],
            ],
            'temperature' => 0.2,
        ];

        $content = $this->postChatCompletions($payload);
        $json = $this->extractJson($content);

        return $this->normalizeClassification($json, false);
    }

    private function postChatCompletions(array $payload): string
    {
        $ch = curl_init($this->apiUrl);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => $this->timeout,
            CURLOPT_HTTPHEADER => [
                'Content-Type: application/json',
                'Authorization: Bearer ' . $this->apiKey,
            ],
            CURLOPT_POSTFIELDS => json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        ]);

        $body = curl_exec($ch);
        $err = curl_error($ch);
        $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($body === false || $err !== '') {
            throw new RuntimeException('LLM request failed: ' . $err);
        }
        if ($status === 429) {
            throw new RuntimeException('LLM APIのレート制限に達しました。しばらく時間をおいてから再実行してください。');
        }
        if ($status < 200 || $status >= 300) {
            $errorJson = json_decode((string)$body, true);
            $errorMessage = is_array($errorJson) ? ($errorJson['error']['message'] ?? null) : null;
            if (is_string($errorMessage)) {
                $errorMessage = preg_replace('/\borg_[a-zA-Z0-9]+\b/', 'org_***', $errorMessage);
            }
            throw new RuntimeException(
                'LLM APIの呼び出しに失敗しました (HTTP ' . $status . ')'
                . (is_string($errorMessage) ? ': ' . $errorMessage : '')
            );
        }

        $json = json_decode((string)$body, true);
        if (!is_array($json)) {
            throw new RuntimeException('LLM returned invalid JSON response envelope.');
        }

        $content = $json['choices'][0]['message']['content'] ?? null;
        if (!is_string($content) || trim($content) === '') {
            throw new RuntimeException('LLM response did not include message content.');
        }

        return $content;
    }

    private function extractJson(string $content): array
    {
        $content = trim($content);
        $content = preg_replace('/^```(?:json)?\s*/i', '', $content) ?? $content;
        $content = preg_replace('/\s*```$/', '', $content) ?? $content;

        $decoded = json_decode($content, true);
        if (is_array($decoded)) {
            return $decoded;
        }

        // LLMs sometimes emit raw (unescaped) newlines/tabs inside JSON string
        // values when asked for multi-paragraph text, which is invalid JSON.
        $sanitized = $this->escapeRawControlCharsInJsonStrings($content);
        $decoded = json_decode($sanitized, true);
        if (is_array($decoded)) {
            return $decoded;
        }

        $start = strpos($sanitized, '{');
        $end = strrpos($sanitized, '}');
        if ($start !== false && $end !== false && $end > $start) {
            $slice = substr($sanitized, $start, $end - $start + 1);
            $decoded = json_decode($slice, true);
            if (is_array($decoded)) {
                return $decoded;
            }
        }

        throw new RuntimeException('LLM did not return valid JSON: ' . mb_substr($content, 0, 500));
    }

    private function escapeRawControlCharsInJsonStrings(string $content): string
    {
        $result = '';
        $inString = false;
        $length = strlen($content);
        $validEscapes = ['"', '\\', '/', 'b', 'f', 'n', 'r', 't', 'u'];

        for ($i = 0; $i < $length; $i++) {
            $char = $content[$i];

            if (!$inString) {
                if ($char === '"') {
                    $inString = true;
                }
                $result .= $char;
                continue;
            }

            if ($char === '\\') {
                $next = $i + 1 < $length ? $content[$i + 1] : '';
                if (in_array($next, $validEscapes, true)) {
                    $result .= $char . $next;
                    $i++;
                    continue;
                }
                // Backslash not followed by a legal JSON escape char (e.g. the
                // model emitted "\" then a raw newline). Escape the backslash
                // itself; the following raw char is handled on the next iteration.
                $result .= '\\\\';
                continue;
            }

            if ($char === '"') {
                $inString = false;
                $result .= $char;
                continue;
            }

            $result .= match ($char) {
                "\n" => '\\n',
                "\r" => '\\r',
                "\t" => '\\t',
                default => $char,
            };
        }

        return $result;
    }

    private function normalizeClassification(array $json, bool $mock): array
    {
        $allowed = ['supporting', 'challenging', 'related', 'pending'];
        $classification = strtolower((string)($json['classification'] ?? 'pending'));
        if (!in_array($classification, $allowed, true)) {
            $classification = 'pending';
        }

        $confidence = $json['confidence'] ?? null;
        $confidence = is_numeric($confidence) ? max(0, min(100, (int)$confidence)) : null;

        return [
            'classification' => $classification,
            'reason' => trim((string)($json['reason'] ?? '分類理由が返されませんでした。')),
            'suggested_use' => trim((string)($json['suggested_use'] ?? '使途候補が返されませんでした。')),
            'confidence' => $confidence,
            'mock_llm' => $mock,
        ];
    }

    private function fallbackClassification(array $issue, array $paper): array
    {
        $text = mb_strtolower(($paper['title'] ?? '') . ' ' . ($paper['abstract'] ?? ''));

        $classification = 'related';
        $reason = 'LLM_API_KEYが未設定のため、キーワードに基づく簡易分類を行いました。';
        $suggestedUse = '本分類は動作確認用です。LLM_API_KEYを設定したうえで再分類してください。';
        $confidence = 35;

        if (str_contains($text, 'guardrail') || str_contains($text, 'harm') || str_contains($text, 'retention') || str_contains($text, 'cognitive')) {
            $classification = 'challenging';
            $reason .= ' Guardrail、harm、retention、cognitive などの語が含まれるため、AI Tutor研究との差分や境界条件の検討に関係する可能性があります。';
            $suggestedUse = 'AI利用がLearning Throughputを自動的に高めるわけではないことを示す境界条件候補として確認してください。';
            $confidence = 50;
        }

        if (str_contains($text, 'tutor') || str_contains($text, 'tutoring') || str_contains($text, 'scaffold')) {
            $classification = 'related';
            $reason .= ' Tutor / tutoring / scaffold に関する語が含まれるため、AI Tutor研究の代表例または比較対象になる可能性があります。';
            $suggestedUse = 'Learning ThroughputがAI Tutor設計と何を共有し、どこで分岐するかを整理する比較対象として使えるか確認してください。';
            $confidence = 55;
        }

        return [
            'classification' => $classification,
            'reason' => $reason,
            'suggested_use' => $suggestedUse,
            'confidence' => $confidence,
            'mock_llm' => true,
        ];
    }
}
