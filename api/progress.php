<?php

/**
 * FiMi (FitMind) - Read-Only RESTful Student Progress JSON Endpoint
 * GET /api/progress.php -> 401 Unauthenticated | 403 Wrong Role | 200 JSON
 */
require_once __DIR__ . '/../includes/auth_guard.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/services.php';

header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    http_response_code(405);
    echo json_encode(['error' => 'Method not allowed. Use GET.']);
    exit;
}

fimi_require_auth('Student', expect_json: true);

if (!($pdo instanceof PDO)) {
    http_response_code(503);
    echo json_encode(['error' => 'Database service unavailable.']);
    exit;
}

try {
    $student_id = fimi_current_user_id();
    $metrics    = fimi_get_student_metrics($pdo, $student_id);
    $recent     = fimi_get_student_attempts($pdo, $student_id, 5, 0);

    echo json_encode([
        'student_code'   => fimi_format_code('ST', $student_id),
        'total_attempts' => $metrics['total_attempts'],
        'average_score'  => round($metrics['avg_score'], 2),
        'grade'          => $metrics['total_attempts'] > 0 ? fimi_grade($metrics['avg_score']) : null,
        'recent'         => array_map(static fn(array $r): array => [
            'attempt_code'     => fimi_format_code('AT', (int) $r['attempt_id']),
            'subject_name'     => $r['subject_name'],
            'correct_count'    => (int) $r['correct_count'],
            'total_question'   => (int) $r['total_question'],
            'score_percentage' => (float) $r['score_percentage'],
            'attempt_date'     => $r['attempt_date'],
        ], $recent),
    ], JSON_UNESCAPED_SLASHES);
} catch (Throwable $e) {
    error_log('[FiMi API Progress Error] ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['error' => 'Unable to load progress summary.']);
}
