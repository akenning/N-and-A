<?php

declare(strict_types=1);

require_once __DIR__ . '/_bootstrap.php';

$payload = read_json_body();
$evidenceId = require_positive_int($payload['evidence_candidate_id'] ?? null, 'evidence_candidate_id');

$hasDecision = array_key_exists('decision', $payload) && trim((string)$payload['decision']) !== '';
$hasNote = array_key_exists('pi_note', $payload);

if (!$hasDecision && !$hasNote) {
    throw new InvalidArgumentException('decision or pi_note is required.');
}

$decision = null;
if ($hasDecision) {
    $decision = (string)$payload['decision'];
    if (!in_array($decision, ['accepted', 'rejected'], true)) {
        throw new InvalidArgumentException('decision must be accepted or rejected.');
    }
}

$pdo = db();
$stmt = $pdo->prepare('SELECT * FROM evidence_candidates WHERE id = :id');
$stmt->execute(['id' => $evidenceId]);
$evidence = $stmt->fetch();
if (!$evidence) {
    throw new RuntimeException('Evidence candidate not found: ' . $evidenceId);
}

$fields = ['updated_at = NOW()'];
$params = ['id' => $evidenceId];

if ($decision !== null) {
    $fields[] = 'pi_status = :pi_status';
    $params['pi_status'] = $decision;
}
if ($hasNote) {
    $fields[] = 'pi_note = :pi_note';
    $params['pi_note'] = trim((string)$payload['pi_note']);
}

$pdo->prepare('UPDATE evidence_candidates SET ' . implode(', ', $fields) . ' WHERE id = :id')->execute($params);

$read = $pdo->prepare(
    'SELECT ec.*, p.title AS paper_title, p.authors_text, p.publication_year, p.venue_name, p.cited_by_count, p.url
     FROM evidence_candidates ec
     JOIN papers p ON p.id = ec.paper_id
     WHERE ec.id = :id'
);
$read->execute(['id' => $evidenceId]);

json_response([
    'ok' => true,
    'evidence_candidate' => $read->fetch(),
]);
