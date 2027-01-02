<?php

/**
 * FiMi (FitMind) - Decoupled Domain Services Layer
 * Pure service contracts with zero HTTP transport logic.
 */

require_once __DIR__ . '/functions.php';

function fimi_get_active_subjects(PDO $pdo, bool $with_counts = false): array
{
    if (!$with_counts) {
        $stmt = $pdo->query(
            'SELECT subject_id, subject_name, curriculum_level, description
             FROM subject
             WHERE is_active = 1
             ORDER BY subject_id ASC'
        );
        return $stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];
    }

    $stmt = $pdo->query(
        'SELECT s.subject_id, s.subject_name, s.curriculum_level, s.description,
                (SELECT COUNT(*) FROM revision_note rn WHERE rn.subject_id = s.subject_id AND rn.is_active = 1) AS note_count,
                (SELECT COUNT(*) FROM quiz_question qq WHERE qq.subject_id = s.subject_id AND qq.is_active = 1) AS question_count
         FROM subject s
         WHERE s.is_active = 1
         ORDER BY s.subject_id ASC'
    );
    return $stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];
}

function fimi_get_platform_stats(PDO $pdo): array
{
    $row = $pdo->query(
        "SELECT
            (SELECT COUNT(*) FROM user WHERE role = 'Student' AND is_active = 1) AS students,
            (SELECT COUNT(*) FROM revision_note WHERE is_active = 1) AS notes,
            (SELECT COUNT(*) FROM quiz_question WHERE is_active = 1) AS questions,
            (SELECT COUNT(*) FROM quiz_attempt) AS attempts"
    )->fetch(PDO::FETCH_ASSOC);

    return [
        'students' => (int) ($row['students'] ?? 0),
        'notes' => (int) ($row['notes'] ?? 0),
        'questions' => (int) ($row['questions'] ?? 0),
        'attempts' => (int) ($row['attempts'] ?? 0),
    ];
}

function fimi_save_inquiry(PDO $pdo, ?int $user_id, string $name, string $email, string $message): int
{
    $stmt = $pdo->prepare(
        'INSERT INTO inquiry (user_id, sender_name, sender_email, message)
         VALUES (:uid, :name, :email, :msg)'
    );
    $stmt->execute([
        ':uid' => $user_id,
        ':name' => $name,
        ':email' => $email,
        ':msg' => $message,
    ]);
    $new_id = (int) $pdo->lastInsertId();
    fimi_audit_log($pdo, $user_id, 'INQUIRY_SUBMIT', 'inquiry:' . $new_id);
    return $new_id;
}

function fimi_count_inquiries(PDO $pdo): int
{
    return (int) $pdo->query('SELECT COUNT(*) FROM inquiry')->fetchColumn();
}

function fimi_search_notes(PDO $pdo, int $subject_id = 0, string $keyword = '', string $sort = 'newest'): array
{
    $keyword = mb_substr(trim($keyword), 0, 100);
    $order_by = match ($sort) {
        'oldest' => 'rn.date_posted ASC, rn.note_id ASC',
        'title_asc' => 'rn.topic_title ASC, rn.note_id DESC',
        'updated' => 'COALESCE(rn.updated_at, rn.date_posted) DESC, rn.note_id DESC',
        default => 'rn.date_posted DESC, rn.note_id DESC',
    };

    $sql = 'SELECT rn.note_id, rn.subject_id, rn.topic_title, rn.content,
                   rn.date_posted, rn.updated_at,
                   s.subject_name, u.full_name AS author_name
            FROM revision_note rn
            INNER JOIN subject s ON s.subject_id = rn.subject_id
            INNER JOIN user u ON u.user_id = rn.user_id
            WHERE rn.is_active = 1 AND s.is_active = 1';
    $params = [];

    if ($subject_id > 0) {
        $sql .= ' AND rn.subject_id = :sid';
        $params[':sid'] = $subject_id;
    }

    if ($keyword !== '') {
        $like = '%' . $keyword . '%';
        $sql .= ' AND (rn.topic_title LIKE :kw1 OR rn.content LIKE :kw2 OR s.subject_name LIKE :kw3)';
        $params[':kw1'] = $like;
        $params[':kw2'] = $like;
        $params[':kw3'] = $like;
    }

    $sql .= ' ORDER BY ' . $order_by;
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

/* --------------------------------------------------------------------------
   Student Services (Metrics, Subject Mastery, Filtered History, Quiz Engine)
   -------------------------------------------------------------------------- */

function fimi_get_student_metrics(PDO $pdo, int $student_id): array
{
    $kpi = $pdo->prepare(
        'SELECT COUNT(*) AS total_attempts,
                COALESCE(AVG(score_percentage), 0) AS avg_score,
                COALESCE(MAX(score_percentage), 0) AS best_score,
                COALESCE(SUM(CASE WHEN score_percentage >= 50.00 THEN 1 ELSE 0 END), 0) AS passed_count
         FROM quiz_attempt
         WHERE user_id = :uid'
    );
    $kpi->execute([':uid' => $student_id]);
    $row = $kpi->fetch(PDO::FETCH_ASSOC);

    $mod_count = (int) $pdo->query(
        'SELECT COUNT(*)
         FROM revision_note rn
         INNER JOIN subject s ON s.subject_id = rn.subject_id
         WHERE rn.is_active = 1 AND s.is_active = 1'
    )->fetchColumn();

    return [
        'total_attempts' => (int) ($row['total_attempts'] ?? 0),
        'avg_score' => (float) ($row['avg_score'] ?? 0.0),
        'best_score' => (float) ($row['best_score'] ?? 0.0),
        'passed_count' => (int) ($row['passed_count'] ?? 0),
        'active_modules' => $mod_count,
    ];
}

function fimi_get_student_subject_stats(PDO $pdo, int $student_id): array
{
    // Unique named placeholders required for PDO::ATTR_EMULATE_PREPARES => false
    $stmt = $pdo->prepare(
        'SELECT
            s.subject_id,
            s.subject_name,
            s.curriculum_level,
            (SELECT COUNT(*) FROM revision_note rn WHERE rn.subject_id = s.subject_id AND rn.is_active = 1) AS active_notes,
            (SELECT COUNT(*) FROM quiz_question qq WHERE qq.subject_id = s.subject_id AND qq.is_active = 1) AS active_questions,
            (SELECT COUNT(*) FROM quiz_attempt qa WHERE qa.subject_id = s.subject_id AND qa.user_id = :uid1) AS attempt_count,
            (SELECT COALESCE(AVG(qa.score_percentage), 0) FROM quiz_attempt qa WHERE qa.subject_id = s.subject_id AND qa.user_id = :uid2) AS avg_score,
            (SELECT COALESCE(MAX(qa.score_percentage), 0) FROM quiz_attempt qa WHERE qa.subject_id = s.subject_id AND qa.user_id = :uid3) AS best_score,
            (SELECT qa.score_percentage FROM quiz_attempt qa WHERE qa.subject_id = s.subject_id AND qa.user_id = :uid4 ORDER BY qa.attempt_date DESC, qa.attempt_id DESC LIMIT 1) AS latest_score,
            (SELECT qa.attempt_date FROM quiz_attempt qa WHERE qa.subject_id = s.subject_id AND qa.user_id = :uid5 ORDER BY qa.attempt_date DESC, qa.attempt_id DESC LIMIT 1) AS last_attempt_date
         FROM subject s
         WHERE s.is_active = 1
         ORDER BY s.subject_id ASC'
    );
    $stmt->execute([
        ':uid1' => $student_id,
        ':uid2' => $student_id,
        ':uid3' => $student_id,
        ':uid4' => $student_id,
        ':uid5' => $student_id,
    ]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

function fimi_build_student_attempt_where(int $student_id, int $subject_id, string $status): array
{
    $clauses = ['qa.user_id = :uid'];
    $params = [':uid' => [$student_id, PDO::PARAM_INT]];

    if ($subject_id > 0) {
        $clauses[] = 'qa.subject_id = :sid';
        $params[':sid'] = [$subject_id, PDO::PARAM_INT];
    }

    match ($status) {
        'review' => $clauses[] = 'qa.score_percentage < 50.00',
        'passed' => $clauses[] = 'qa.score_percentage >= 50.00',
        'excellent' => $clauses[] = 'qa.score_percentage >= 85.00',
        default => null,
    };

    return [implode(' AND ', $clauses), $params];
}

function fimi_count_student_attempts(
    PDO $pdo,
    int $student_id,
    int $subject_id = 0,
    string $status = 'all'
): int {
    [$where, $params] = fimi_build_student_attempt_where($student_id, $subject_id, $status);
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM quiz_attempt qa WHERE {$where}");
    foreach ($params as $k => [$val, $type]) {
        $stmt->bindValue($k, $val, $type);
    }
    $stmt->execute();
    return (int) $stmt->fetchColumn();
}

function fimi_get_student_summary(
    PDO $pdo,
    int $student_id,
    int $subject_id = 0,
    string $status = 'all'
): array {
    [$where, $params] = fimi_build_student_attempt_where($student_id, $subject_id, $status);
    $stmt = $pdo->prepare(
        "SELECT COUNT(*) AS total_attempts,
                COALESCE(AVG(qa.score_percentage), 0) AS avg_score,
                COALESCE(MAX(qa.score_percentage), 0) AS best_score,
                COALESCE(SUM(CASE WHEN qa.score_percentage >= 50.00 THEN 1 ELSE 0 END), 0) AS passed_count
         FROM quiz_attempt qa
         WHERE {$where}"
    );
    foreach ($params as $k => [$val, $type]) {
        $stmt->bindValue($k, $val, $type);
    }
    $stmt->execute();
    $row = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
    $total = (int) ($row['total_attempts'] ?? 0);
    $passed = (int) ($row['passed_count'] ?? 0);

    return [
        'total_attempts' => $total,
        'avg_score' => (float) ($row['avg_score'] ?? 0.0),
        'best_score' => (float) ($row['best_score'] ?? 0.0),
        'passed_count' => $passed,
        'pass_rate' => $total > 0 ? round(($passed / $total) * 100, 1) : 0.0,
    ];
}

function fimi_get_student_attempts(
    PDO $pdo,
    int $student_id,
    int $limit = 0,
    int $offset = 0,
    int $subject_id = 0,
    string $status = 'all',
    string $sort = 'date_desc'
): array {
    [$where, $params] = fimi_build_student_attempt_where($student_id, $subject_id, $status);

    $order_by = match ($sort) {
        'date_asc' => 'qa.attempt_date ASC, qa.attempt_id ASC',
        'score_desc' => 'qa.score_percentage DESC, qa.attempt_date DESC',
        'score_asc' => 'qa.score_percentage ASC, qa.attempt_date DESC',
        default => 'qa.attempt_date DESC, qa.attempt_id DESC',
    };

    $sql = "SELECT qa.attempt_id, qa.subject_id, qa.total_question, qa.correct_count,
                   qa.score_percentage, qa.attempt_date, s.subject_name
            FROM quiz_attempt qa
            INNER JOIN subject s ON s.subject_id = qa.subject_id
            WHERE {$where}
            ORDER BY {$order_by}";

    if ($limit > 0) {
        $sql .= ' LIMIT :lim OFFSET :off';
    }

    $stmt = $pdo->prepare($sql);
    foreach ($params as $k => [$val, $type]) {
        $stmt->bindValue($k, $val, $type);
    }
    if ($limit > 0) {
        $stmt->bindValue(':lim', $limit, PDO::PARAM_INT);
        $stmt->bindValue(':off', max(0, $offset), PDO::PARAM_INT);
    }
    $stmt->execute();
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

function fimi_grade_and_record_attempt(
    PDO $pdo,
    int $student_id,
    int $subject_id,
    array $question_ids,
    array $raw_answers
): array {
    $subj_stmt = $pdo->prepare(
        'SELECT subject_id, subject_name FROM subject WHERE subject_id = :sid AND is_active = 1 LIMIT 1'
    );
    $subj_stmt->execute([':sid' => $subject_id]);
    $subject = $subj_stmt->fetch(PDO::FETCH_ASSOC);

    if (!$subject) {
        throw new InvalidArgumentException('invalid_submission');
    }

    $q_stmt = $pdo->prepare(
        'SELECT question_id, question_text, option_a, option_b, option_c, option_d, correct_option, explanation
         FROM quiz_question
         WHERE subject_id = :sid AND is_active = 1
         ORDER BY question_id ASC'
    );
    $q_stmt->execute([':sid' => $subject_id]);
    $questions = $q_stmt->fetchAll(PDO::FETCH_ASSOC);
    $total_q = count($questions);

    if ($total_q === 0) {
        throw new RuntimeException('No active questions available for this subject.');
    }

    $clean_qids = array_values(array_unique(array_filter(
        array_map('intval', $question_ids),
        static fn(int $id): bool => $id > 0
    )));
    sort($clean_qids);
    $expected_qids = array_map(static fn(array $q): int => (int) $q['question_id'], $questions);
    sort($expected_qids);

    if (!empty($clean_qids) && $clean_qids !== $expected_qids) {
        throw new InvalidArgumentException('tampered_submission');
    }

    $correct_count = 0;
    $results = [];

    foreach ($questions as $idx => $item) {
        $qid = (int) $item['question_id'];
        $valid_options = fimi_extract_question_options($item);
        $valid_keys = array_keys($valid_options);
        $student_ans = strtoupper(trim((string) ($raw_answers[$qid] ?? '')));

        if (!in_array($student_ans, $valid_keys, true)) {
            throw new InvalidArgumentException('incomplete_quiz');
        }

        $correct_key = strtoupper(trim((string) $item['correct_option']));
        $is_correct = ($student_ans === $correct_key);
        if ($is_correct) {
            $correct_count++;
        }

        $results[] = [
            'display_num' => $idx + 1,
            'question_text' => $item['question_text'],
            'student_answer' => $student_ans,
            'student_answer_text' => $valid_options[$student_ans] ?? '',
            'correct_option' => $correct_key,
            'correct_option_text' => $valid_options[$correct_key] ?? '',
            'option_count' => count($valid_options),
            'is_correct' => $is_correct,
            'explanation' => $item['explanation'],
        ];
    }

    $score_percentage = round(($correct_count / $total_q) * 100, 2);

    $pdo->beginTransaction();
    try {
        $ins = $pdo->prepare(
            'INSERT INTO quiz_attempt (user_id, subject_id, total_question, correct_count, score_percentage)
             VALUES (:uid, :sid, :tq, :cc, :pct)'
        );
        $ins->execute([
            ':uid' => $student_id,
            ':sid' => $subject_id,
            ':tq' => $total_q,
            ':cc' => $correct_count,
            ':pct' => $score_percentage,
        ]);

        $attempt_id = (int) $pdo->lastInsertId();
        $attempt_code = fimi_format_code('AT', $attempt_id);
        fimi_audit_log($pdo, $student_id, 'QUIZ_SUBMIT', 'quiz_attempt:' . $attempt_code);
        $pdo->commit();

        return [
            'attempt_id' => $attempt_id,
            'user_id' => $student_id,
            'attempt_code' => $attempt_code,
            'subject_id' => $subject_id,
            'subject_name' => $subject['subject_name'],
            'total_question' => $total_q,
            'correct_count' => $correct_count,
            'score_percentage' => $score_percentage,
            'results' => $results,
        ];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

/* --------------------------------------------------------------------------
   Teacher Services (Cohort Analytics, Subject Health, Support Watchlist)
   -------------------------------------------------------------------------- */

function fimi_normalize_iso_date(string $raw): string
{
    $raw = trim($raw);
    if ($raw === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $raw)) {
        return '';
    }
    $dt = DateTimeImmutable::createFromFormat('!Y-m-d', $raw);
    return ($dt && $dt->format('Y-m-d') === $raw) ? $raw : '';
}

function fimi_get_subject_cohort_stats(PDO $pdo): array
{
    $stmt = $pdo->query(
        'SELECT
            s.subject_id,
            s.subject_name,
            s.curriculum_level,
            (SELECT COUNT(*) FROM revision_note rn WHERE rn.subject_id = s.subject_id AND rn.is_active = 1) AS active_notes,
            (SELECT COUNT(*) FROM quiz_question qq WHERE qq.subject_id = s.subject_id AND qq.is_active = 1) AS active_questions,
            (SELECT COUNT(*) FROM quiz_attempt qa WHERE qa.subject_id = s.subject_id) AS total_attempts,
            (SELECT COALESCE(AVG(qa.score_percentage), 0) FROM quiz_attempt qa WHERE qa.subject_id = s.subject_id) AS avg_score,
            (SELECT COALESCE(SUM(CASE WHEN qa.score_percentage < 50.00 THEN 1 ELSE 0 END), 0) FROM quiz_attempt qa WHERE qa.subject_id = s.subject_id) AS flagged_attempts
         FROM subject s
         WHERE s.is_active = 1
         ORDER BY s.subject_id ASC'
    );
    return $stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];
}

function fimi_get_students_needing_support(PDO $pdo, int $limit = 8): array
{
    $sql = "SELECT qa.attempt_id, qa.user_id AS student_uid, qa.subject_id,
                   qa.score_percentage, qa.correct_count, qa.total_question, qa.attempt_date,
                   u.full_name AS student_name, u.email AS student_email,
                   s.subject_name
            FROM quiz_attempt qa
            INNER JOIN (
                SELECT user_id, subject_id,
                       MAX(CONCAT(DATE_FORMAT(attempt_date, '%Y-%m-%d %H:%i:%s'), '-', LPAD(attempt_id, 10, '0'))) AS latest_key
                FROM quiz_attempt
                GROUP BY user_id, subject_id
            ) latest
                ON latest.user_id = qa.user_id
               AND latest.subject_id = qa.subject_id
               AND latest.latest_key = CONCAT(DATE_FORMAT(qa.attempt_date, '%Y-%m-%d %H:%i:%s'), '-', LPAD(qa.attempt_id, 10, '0'))
            INNER JOIN user u ON u.user_id = qa.user_id
            INNER JOIN subject s ON s.subject_id = qa.subject_id
            WHERE u.is_active = 1
              AND u.role = 'Student'
              AND qa.score_percentage < 50.00
            ORDER BY qa.score_percentage ASC, qa.attempt_date DESC";

    if ($limit > 0) {
        $sql .= ' LIMIT :lim';
    }

    $stmt = $pdo->prepare($sql);
    if ($limit > 0) {
        $stmt->bindValue(':lim', $limit, PDO::PARAM_INT);
    }
    $stmt->execute();
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

function fimi_build_cohort_where(
    int $subject_id,
    string $status,
    string $keyword,
    string $date_from,
    string $date_to
): array {
    $clauses = ['1=1'];
    $params = [];

    if ($subject_id > 0) {
        $clauses[] = 'qa.subject_id = :sid';
        $params[':sid'] = [$subject_id, PDO::PARAM_INT];
    }

    match ($status) {
        'flagged' => $clauses[] = 'qa.score_percentage < 50.00',
        'passed' => $clauses[] = 'qa.score_percentage >= 50.00',
        'excellent' => $clauses[] = 'qa.score_percentage >= 85.00',
        default => null,
    };

    $keyword = mb_substr(trim($keyword), 0, 100);
    if ($keyword !== '') {
        $like = '%' . $keyword . '%';
        $clauses[] = '(u.full_name LIKE :kw1 OR u.email LIKE :kw2)';
        $params[':kw1'] = [$like, PDO::PARAM_STR];
        $params[':kw2'] = [$like, PDO::PARAM_STR];
    }

    $from = fimi_normalize_iso_date($date_from);
    if ($from !== '') {
        $clauses[] = 'qa.attempt_date >= :dfrom';
        $params[':dfrom'] = [$from . ' 00:00:00', PDO::PARAM_STR];
    }

    $to = fimi_normalize_iso_date($date_to);
    if ($to !== '') {
        $clauses[] = 'qa.attempt_date <= :dto';
        $params[':dto'] = [$to . ' 23:59:59', PDO::PARAM_STR];
    }

    return [implode(' AND ', $clauses), $params];
}

function fimi_count_cohort_logs(
    PDO $pdo,
    int $subject_id = 0,
    string $status = 'all',
    string $keyword = '',
    string $date_from = '',
    string $date_to = ''
): int {
    [$where, $params] = fimi_build_cohort_where($subject_id, $status, $keyword, $date_from, $date_to);
    $stmt = $pdo->prepare(
        "SELECT COUNT(*)
         FROM quiz_attempt qa
         INNER JOIN user u ON u.user_id = qa.user_id
         WHERE {$where}"
    );
    foreach ($params as $k => [$val, $type]) {
        $stmt->bindValue($k, $val, $type);
    }
    $stmt->execute();
    return (int) $stmt->fetchColumn();
}

function fimi_get_cohort_summary(
    PDO $pdo,
    int $subject_id = 0,
    string $status = 'all',
    string $keyword = '',
    string $date_from = '',
    string $date_to = ''
): array {
    [$where, $params] = fimi_build_cohort_where($subject_id, $status, $keyword, $date_from, $date_to);
    $stmt = $pdo->prepare(
        "SELECT
            COUNT(*) AS total_attempts,
            COUNT(DISTINCT qa.user_id) AS unique_students,
            COALESCE(AVG(qa.score_percentage), 0) AS avg_score,
            COALESCE(SUM(CASE WHEN qa.score_percentage >= 50.00 THEN 1 ELSE 0 END), 0) AS passed_count,
            COALESCE(SUM(CASE WHEN qa.score_percentage < 50.00 THEN 1 ELSE 0 END), 0) AS flagged_count
         FROM quiz_attempt qa
         INNER JOIN user u ON u.user_id = qa.user_id
         WHERE {$where}"
    );
    foreach ($params as $k => [$val, $type]) {
        $stmt->bindValue($k, $val, $type);
    }
    $stmt->execute();
    $row = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
    $total = (int) ($row['total_attempts'] ?? 0);
    $passed = (int) ($row['passed_count'] ?? 0);

    return [
        'total_attempts' => $total,
        'unique_students' => (int) ($row['unique_students'] ?? 0),
        'avg_score' => (float) ($row['avg_score'] ?? 0.0),
        'passed_count' => $passed,
        'flagged_count' => (int) ($row['flagged_count'] ?? 0),
        'pass_rate' => $total > 0 ? round(($passed / $total) * 100, 1) : 0.0,
    ];
}

function fimi_get_cohort_logs(
    PDO $pdo,
    int $subject_id = 0,
    string $status = 'all',
    string $keyword = '',
    int $limit = 10,
    int $offset = 0,
    string $date_from = '',
    string $date_to = '',
    string $sort = 'date_desc'
): array {
    [$where, $params] = fimi_build_cohort_where($subject_id, $status, $keyword, $date_from, $date_to);

    $order_by = match ($sort) {
        'date_asc' => 'qa.attempt_date ASC, qa.attempt_id ASC',
        'score_desc' => 'qa.score_percentage DESC, qa.attempt_date DESC',
        'score_asc' => 'qa.score_percentage ASC, qa.attempt_date DESC',
        'name_asc' => 'u.full_name ASC, qa.attempt_date DESC',
        default => 'qa.attempt_date DESC, qa.attempt_id DESC',
    };

    $sql = "SELECT qa.attempt_id, qa.subject_id, qa.total_question, qa.correct_count,
                   qa.score_percentage, qa.attempt_date,
                   u.user_id AS student_uid, u.full_name AS student_name, u.email AS student_email,
                   u.is_active AS student_active,
                   s.subject_name
            FROM quiz_attempt qa
            INNER JOIN user u ON u.user_id = qa.user_id
            INNER JOIN subject s ON s.subject_id = qa.subject_id
            WHERE {$where}
            ORDER BY {$order_by}
            LIMIT :lim OFFSET :off";

    $stmt = $pdo->prepare($sql);
    foreach ($params as $k => [$val, $type]) {
        $stmt->bindValue($k, $val, $type);
    }
    $stmt->bindValue(':lim', max(1, min(5000, $limit)), PDO::PARAM_INT);
    $stmt->bindValue(':off', max(0, $offset), PDO::PARAM_INT);
    $stmt->execute();

    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

/* --------------------------------------------------------------------------
   Admin Services (Role Management & Audit Oversight)
   -------------------------------------------------------------------------- */

function fimi_get_admin_metrics(PDO $pdo): array
{
    $row = $pdo->query(
        "SELECT
            COUNT(*) AS total_users,
            COALESCE(SUM(CASE WHEN is_active = 1 THEN 1 ELSE 0 END), 0) AS active_users,
            COALESCE(SUM(CASE WHEN role = 'Student' AND is_active = 1 THEN 1 ELSE 0 END), 0) AS students,
            COALESCE(SUM(CASE WHEN role = 'Teacher' AND is_active = 1 THEN 1 ELSE 0 END), 0) AS teachers,
            COALESCE(SUM(CASE WHEN role = 'Admin' AND is_active = 1 THEN 1 ELSE 0 END), 0) AS admins,
            (SELECT COUNT(*) FROM audit_log) AS audit_events
         FROM user"
    )->fetch(PDO::FETCH_ASSOC);

    return [
        'total_users' => (int) ($row['total_users'] ?? 0),
        'active_users' => (int) ($row['active_users'] ?? 0),
        'students' => (int) ($row['students'] ?? 0),
        'teachers' => (int) ($row['teachers'] ?? 0),
        'admins' => (int) ($row['admins'] ?? 0),
        'audit_events' => (int) ($row['audit_events'] ?? 0),
    ];
}

function fimi_count_users_list(PDO $pdo, string $role_filter = 'all', string $keyword = ''): int
{
    $keyword = mb_substr(trim($keyword), 0, 100);
    $sql = 'SELECT COUNT(*) FROM user WHERE 1=1';
    $params = [];

    if (in_array($role_filter, ['Student', 'Teacher', 'Admin'], true)) {
        $sql .= ' AND role = :role';
        $params[':role'] = $role_filter;
    }
    if ($keyword !== '') {
        $like = '%' . $keyword . '%';
        $sql .= ' AND (full_name LIKE :kw1 OR email LIKE :kw2)';
        $params[':kw1'] = $like;
        $params[':kw2'] = $like;
    }

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return (int) $stmt->fetchColumn();
}

function fimi_get_users_list(
    PDO $pdo,
    string $role_filter = 'all',
    string $keyword = '',
    int $limit = 15,
    int $offset = 0
): array {
    $keyword = mb_substr(trim($keyword), 0, 100);
    $sql = 'SELECT user_id, full_name, email, role, is_active, created_at
            FROM user
            WHERE 1=1';

    if (in_array($role_filter, ['Student', 'Teacher', 'Admin'], true)) {
        $sql .= ' AND role = :role';
    }
    if ($keyword !== '') {
        $sql .= ' AND (full_name LIKE :kw1 OR email LIKE :kw2)';
    }

    $sql .= ' ORDER BY FIELD(role, \'Admin\', \'Teacher\', \'Student\'), user_id ASC LIMIT :lim OFFSET :off';

    $stmt = $pdo->prepare($sql);
    if (in_array($role_filter, ['Student', 'Teacher', 'Admin'], true)) {
        $stmt->bindValue(':role', $role_filter, PDO::PARAM_STR);
    }
    if ($keyword !== '') {
        $like = '%' . $keyword . '%';
        $stmt->bindValue(':kw1', $like, PDO::PARAM_STR);
        $stmt->bindValue(':kw2', $like, PDO::PARAM_STR);
    }
    $stmt->bindValue(':lim', max(1, $limit), PDO::PARAM_INT);
    $stmt->bindValue(':off', max(0, $offset), PDO::PARAM_INT);
    $stmt->execute();

    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

function fimi_get_recent_audit_logs(PDO $pdo, int $limit = 12): array
{
    $stmt = $pdo->prepare(
        'SELECT al.log_id, al.action_type, al.target_entity, al.ip_address, al.created_at,
                u.full_name AS actor_name, u.role AS actor_role
         FROM audit_log al
         LEFT JOIN user u ON u.user_id = al.user_id
         ORDER BY al.created_at DESC, al.log_id DESC
         LIMIT :lim'
    );
    $stmt->bindValue(':lim', max(1, min(100, $limit)), PDO::PARAM_INT);
    $stmt->execute();
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}
