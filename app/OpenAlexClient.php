<?php

declare(strict_types=1);

final class OpenAlexClient
{
    private string $mailto;
    private int $perPage;

    public function __construct(array $config)
    {
        $this->mailto = $config['mailto'] ?? '';
        $this->perPage = (int)($config['per_page'] ?? 5);
    }

    public function searchWorks(string $query): array
    {
        $query = trim($query);
        if ($query === '') {
            throw new InvalidArgumentException('Query is required.');
        }

        $params = [
            'search' => $query,
            'per-page' => $this->perPage,
            'sort' => 'relevance_score:desc',
            'filter' => 'has_abstract:true,from_publication_date:2015-01-01',
        ];


        if ($this->mailto !== '') {
            $params['mailto'] = $this->mailto;
        }

        $url = 'https://api.openalex.org/works?' . http_build_query($params);
        $response = $this->getJson($url);

        $results = $response['results'] ?? [];
        if (!is_array($results)) {
            return [];
        }

        return array_map(fn(array $work): array => $this->normalizeWork($work), $results);
    }

    private function getJson(string $url): array
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 30,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_HTTPHEADER => [
                'Accept: application/json',
                'User-Agent: rOS Phase1 Prototype (mailto:' . ($this->mailto ?: 'unset') . ')',
            ],
        ]);

        $body = curl_exec($ch);
        $err = curl_error($ch);
        $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($body === false || $err !== '') {
            throw new RuntimeException('OpenAlex request failed: ' . $err);
        }
        if ($status < 200 || $status >= 300) {
            throw new RuntimeException('OpenAlex returned HTTP ' . $status . ': ' . substr((string)$body, 0, 500));
        }

        $json = json_decode((string)$body, true);
        if (!is_array($json)) {
            throw new RuntimeException('OpenAlex returned invalid JSON.');
        }

        return $json;
    }

    private function normalizeWork(array $work): array
    {
        $externalId = $work['id'] ?? '';
        $externalId = is_string($externalId) ? $externalId : '';

        $title = $work['title'] ?? 'Untitled';
        $title = is_string($title) && trim($title) !== '' ? $title : 'Untitled';

        $doi = $work['doi'] ?? null;
        $doi = is_string($doi) ? $doi : null;

        $abstract = '';
        if (isset($work['abstract_inverted_index']) && is_array($work['abstract_inverted_index'])) {
            $abstract = $this->abstractFromInvertedIndex($work['abstract_inverted_index']);
        }

        $authors = [];
        foreach (($work['authorships'] ?? []) as $authorship) {
            if (!is_array($authorship)) {
                continue;
            }
            $author = $authorship['author'] ?? [];
            if (is_array($author) && isset($author['display_name']) && is_string($author['display_name'])) {
                $authors[] = $author['display_name'];
            }
        }
        $authorsText = implode('; ', array_slice($authors, 0, 12));
        if (count($authors) > 12) {
            $authorsText .= '; et al.';
        }

        $venueName = null;
        $primaryLocation = $work['primary_location'] ?? null;
        if (is_array($primaryLocation) && isset($primaryLocation['source']) && is_array($primaryLocation['source'])) {
            $venueName = $primaryLocation['source']['display_name'] ?? null;
        }
        if (!is_string($venueName) || $venueName === '') {
            $venueName = $work['host_venue']['display_name'] ?? null;
            $venueName = is_string($venueName) ? $venueName : null;
        }

        $pdfUrl = null;
        if (is_array($primaryLocation) && isset($primaryLocation['pdf_url']) && is_string($primaryLocation['pdf_url'])) {
            $pdfUrl = $primaryLocation['pdf_url'];
        }

        $url = $work['id'] ?? null;
        if (is_array($primaryLocation) && isset($primaryLocation['landing_page_url']) && is_string($primaryLocation['landing_page_url'])) {
            $url = $primaryLocation['landing_page_url'];
        }

        return [
            'external_source' => 'openalex',
            'external_id' => $externalId,
            'doi' => $doi,
            'title' => $title,
            'abstract' => $abstract,
            'authors_text' => $authorsText,
            'publication_year' => isset($work['publication_year']) ? (int)$work['publication_year'] : null,
            'venue_name' => $venueName,
            'cited_by_count' => isset($work['cited_by_count']) ? (int)$work['cited_by_count'] : 0,
            'url' => is_string($url) ? $url : null,
            'pdf_url' => $pdfUrl,
            'raw_json' => json_encode($work, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        ];
    }

    private function abstractFromInvertedIndex(array $index): string
    {
        $positions = [];
        foreach ($index as $word => $offsets) {
            if (!is_string($word) || !is_array($offsets)) {
                continue;
            }
            foreach ($offsets as $offset) {
                if (is_numeric($offset)) {
                    $positions[(int)$offset] = $word;
                }
            }
        }
        if (!$positions) {
            return '';
        }
        ksort($positions);
        return implode(' ', array_values($positions));
    }
}
