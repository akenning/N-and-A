<?php

declare(strict_types=1);

require_once __DIR__ . '/_bootstrap.php';

$payload = read_json_body();
$query = trim((string)($payload['query'] ?? ''));
$issueId = require_positive_int($payload['issue_id'] ?? 1, 'issue_id');

if ($query === '') {
    throw new InvalidArgumentException('query is required.');
}

$pdo = db();
$issue = get_issue($pdo, $issueId);
require_once dirname(__DIR__, 2) . '/app/config.php';
$config = app_config();
$openAlex = new OpenAlexClient($config['openalex']);
$llm = new LLMClient($config['llm']);

$pdo->beginTransaction();
try {
    $stmt = $pdo->prepare('INSERT INTO search_queries (issue_id, query_text, source, status, search_intent, created_at, updated_at) VALUES (:issue_id, :query_text, :source, :status, :search_intent, NOW(), NOW())');
    $stmt->execute([
        'issue_id' => $issue['id'],
        'query_text' => $query,
        'source' => 'openalex',
        'status' => 'draft',
        'search_intent' => trim((string)($payload['search_intent'] ?? '')),
    ]);
    $searchQueryId = (int)$pdo->lastInsertId();
    $pdo->commit();
} catch (Throwable $e) {
    $pdo->rollBack();
    throw $e;
}

$works = $openAlex->searchWorks($query);

$evidenceItems = [];
$mockLlm = false;

$pdo->beginTransaction();
try {
    foreach ($works as $work) {
        $stmt = $pdo->prepare(
            'INSERT INTO papers (
                external_source, external_id, doi, title, abstract, authors_text,
                publication_year, venue_name, cited_by_count, url, pdf_url, raw_json,
                created_at, updated_at
            ) VALUES (
                :external_source, :external_id, :doi, :title, :abstract, :authors_text,
                :publication_year, :venue_name, :cited_by_count, :url, :pdf_url, :raw_json,
                NOW(), NOW()
            ) ON DUPLICATE KEY UPDATE
                doi = VALUES(doi),
                title = VALUES(title),
                abstract = VALUES(abstract),
                authors_text = VALUES(authors_text),
                publication_year = VALUES(publication_year),
                venue_name = VALUES(venue_name),
                cited_by_count = VALUES(cited_by_count),
                url = VALUES(url),
                pdf_url = VALUES(pdf_url),
                raw_json = VALUES(raw_json),
                updated_at = NOW()'
        );
        $stmt->execute([
            'external_source' => $work['external_source'],
            'external_id' => $work['external_id'],
            'doi' => $work['doi'],
            'title' => $work['title'],
            'abstract' => $work['abstract'],
            'authors_text' => $work['authors_text'],
            'publication_year' => $work['publication_year'],
            'venue_name' => $work['venue_name'],
            'cited_by_count' => $work['cited_by_count'],
            'url' => $work['url'],
            'pdf_url' => $work['pdf_url'],
            'raw_json' => $work['raw_json'],
        ]);

        $paperId = (int)$pdo->lastInsertId();
        if ($paperId === 0) {
            $lookup = $pdo->prepare('SELECT id FROM papers WHERE external_source = :source AND external_id = :external_id');
            $lookup->execute(['source' => $work['external_source'], 'external_id' => $work['external_id']]);
            $paperId = (int)$lookup->fetchColumn();
        }

        $paper = array_merge($work, ['id' => $paperId]);
        $classification = $llm->classifyEvidence($issue, $paper);
        if ($classification['mock_llm']) {
            $mockLlm = true;
        }

        if ($classification['classification'] === 'pending') {
            continue;
        }

        $evStmt = $pdo->prepare(
            'INSERT INTO evidence_candidates (
                issue_id, paper_id, search_query_id, classification, reason, suggested_use,
                confidence, pi_status, created_at, updated_at
            ) VALUES (
                :issue_id, :paper_id, :search_query_id, :classification, :reason, :suggested_use,
                :confidence, :pi_status, NOW(), NOW()
            ) ON DUPLICATE KEY UPDATE
                classification = VALUES(classification),
                reason = VALUES(reason),
                suggested_use = VALUES(suggested_use),
                confidence = VALUES(confidence),
                updated_at = NOW()'
        );
        $evStmt->execute([
            'issue_id' => $issueId,
            'paper_id' => $paperId,
            'search_query_id' => $searchQueryId,
            'classification' => $classification['classification'],
            'reason' => $classification['reason'],
            'suggested_use' => $classification['suggested_use'],
            'confidence' => $classification['confidence'],
            'pi_status' => 'pending',
        ]);

        $evidenceId = (int)$pdo->lastInsertId();
        if ($evidenceId === 0) {
            $lookup = $pdo->prepare('SELECT id FROM evidence_candidates WHERE issue_id = :issue_id AND paper_id = :paper_id AND search_query_id = :search_query_id');
            $lookup->execute([
                'issue_id' => $issueId,
                'paper_id' => $paperId,
                'search_query_id' => $searchQueryId,
            ]);
            $evidenceId = (int)$lookup->fetchColumn();
        }

        $evidenceItems[] = [
            'id' => $evidenceId,
            'issue_id' => $issueId,
            'paper_id' => $paperId,
            'search_query_id' => $searchQueryId,
            'classification' => $classification['classification'],
            'reason' => $classification['reason'],
            'suggested_use' => $classification['suggested_use'],
            'confidence' => $classification['confidence'],
            'pi_status' => 'pending',
            'pi_note' => null,
            'paper_title' => $paper['title'],
            'authors_text' => $paper['authors_text'],
            'publication_year' => $paper['publication_year'],
            'venue_name' => $paper['venue_name'],
            'cited_by_count' => $paper['cited_by_count'],
            'url' => $paper['url'],
        ];
    }

    $update = $pdo->prepare('UPDATE search_queries SET status = :status, result_count = :result_count, executed_at = NOW(), updated_at = NOW() WHERE id = :id');
    $update->execute([
        'status' => 'executed',
        'result_count' => count($evidenceItems),
        'id' => $searchQueryId,
    ]);

    $pdo->commit();
} catch (Throwable $e) {
    $pdo->rollBack();
    throw $e;
}

json_response([
    'ok' => true,
    'issue' => $issue,
    'search_query_id' => $searchQueryId,
    'mock_llm' => $mockLlm,
    'evidence_candidates' => $evidenceItems,
]);
