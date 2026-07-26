<?php

declare(strict_types=1);

function json_response(array $payload, int $status = 200): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function read_json_body(): array
{
    $raw = file_get_contents('php://input');
    if ($raw === false || trim($raw) === '') {
        return [];
    }

    $data = json_decode($raw, true);
    if (!is_array($data)) {
        throw new InvalidArgumentException('Invalid JSON request body.');
    }

    return $data;
}

function h(?string $value): string
{
    return htmlspecialchars($value ?? '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function require_positive_int(mixed $value, string $name): int
{
    if (!is_numeric($value) || (int)$value <= 0) {
        throw new InvalidArgumentException($name . ' must be a positive integer.');
    }
    return (int)$value;
}

function get_issue(PDO $pdo, int $issueId): array
{
    $stmt = $pdo->prepare('SELECT * FROM issues WHERE id = :id');
    $stmt->execute(['id' => $issueId]);
    $issue = $stmt->fetch();
    if (!$issue) {
        throw new RuntimeException('Issue not found: ' . $issueId);
    }
    return $issue;
}

function get_issue001(PDO $pdo): array
{
    $stmt = $pdo->prepare("SELECT * FROM issues WHERE issue_code = 'ISSUE-001' LIMIT 1");
    $stmt->execute();
    $issue = $stmt->fetch();
    if (!$issue) {
        throw new RuntimeException('ISSUE-001 not found. Please run database/schema.sql.');
    }
    return $issue;
}

function project_abstract(): string
{
    return 'Generative AI fundamentally changes the economics of learning. Existing educational theories were '
        . 'developed under the assumption that knowledge acquisition itself constitutes the primary cognitive '
        . 'bottleneck. We argue that this assumption no longer fully captures learning in the era of generative AI. '
        . 'By reducing undesirable learning frictions associated with knowledge acquisition, generative AI '
        . 'reallocates human cognitive resources toward higher-order knowledge construction. Learning Throughput '
        . 'is the cumulative growth of meaningful knowledge construction over a unit of time.';
}
