<?php

/**
 * FiMi (FitMind) - JSON Student Progress API Endpoint
 * Consumes decoupled includes/services.php with strict RBAC & PDPA cache protection.
 */

require_once __DIR__ . '/../includes/auth_guard.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/services.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, private');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');

if (!fimi_is_logged_in() || fimi_current_role() !== 'Student') {
    http_response_code(fimi_is_logged_in() ? 403 : 401);
    echo json_encode(['error' => 'Unauthorized']);
    exit;
}

/** @var PDO|null $pdo */
$pdo = $pdo ?? ($GLOBALS['pdo'] ?? null);
if (!($pdo instanceof PDO)) {
    http_response_code(503);
    echo json_encode(['error' => 'Database unavailable']);
    exit;
}

try {
    $student_id = fimi_current_user_id();
    $metrics = fimi_get_student_metrics($pdo, $student_id);
    $subjects = fimi_get_student_subject_stats($pdo, $student_id);
    $recent = fimi_get_student_attempts($pdo, $student_id, 5, 0);

    echo json_encode([
        'student_code' => fimi_format_code('ST', $student_id),
        'total_attempts' => $metrics['total_attempts'],
        'average_score' => round($metrics['avg_score'], 2),
        'best_score' => round($metrics['best_score'], 2),
        'passed_count' => $metrics['passed_count'],
        'grade' => $metrics['total_attempts'] > 0 ? fimi_grade($metrics['avg_score']) : null,
        'subjects' => array_map(static fn(array $s): array => [
            'subject_id' => (int) $s['subject_id'],
            'subject_name' => $s['subject_name'],
            'active_notes' => (int) $s['active_notes'],
            'active_questions' => (int) $s['active_questions'],
            'attempt_count' => (int) $s['attempt_count'],
            'average_score' => round((float) $s['avg_score'], 2),
            'best_score' => round((float) $s['best_score'], 2),
            'grade' => (int) $s['attempt_count'] > 0 ? fimi_grade((float) $s['avg_score']) : null,
        ], $subjects),
        'recent' => array_map(static fn(array $r): array => [
            'attempt_code' => fimi_format_code('AT', (int) $r['attempt_id']),
            'subject_id' => (int) $r['subject_id'],
            'subject_name' => $r['subject_name'],
            'correct_count' => (int) $r['correct_count'],
            'total_question' => (int) $r['total_question'],
            'score_percentage' => (float) $r['score_percentage'],
            'grade' => fimi_grade((float) $r['score_percentage']),
            'attempt_date' => $r['attempt_date'],
        ], $recent),
    ], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    error_log('[FiMi API Progress Error] ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['error' => 'Unable to load progress data']);
}
