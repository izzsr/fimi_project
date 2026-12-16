<?php
require_once __DIR__ . '/../includes/auth_guard.php';
require_once __DIR__ . '/../config/database.php';

fimi_require_auth('Student');

$fpdf_path = __DIR__ . '/../libs/fpdf/fpdf.php';
if (!file_exists($fpdf_path)) {
    http_response_code(500);
    exit('FPDF library missing. Extract FPDF 1.8x into libs/fpdf/.');
}
require_once $fpdf_path;

$student_id   = fimi_current_user_id();
$student_code = fimi_format_code('ST', $student_id);
$student_name = $_SESSION['full_name'] ?? 'Student';
$student_mail = $_SESSION['email'] ?? '';

$total_attempts = 0;
$avg_score      = 0.0;
$attempts       = [];

if ($pdo instanceof PDO) {
    try {
        $u_stmt = $pdo->prepare('SELECT full_name, email FROM user WHERE user_id = :uid LIMIT 1');
        $u_stmt->execute([':uid' => $student_id]);
        if ($u_row = $u_stmt->fetch(PDO::FETCH_ASSOC)) {
            $student_name = $u_row['full_name'];
            $student_mail = $u_row['email'];
        }

        // Strict ownership filter (BR-07): user_id = :uid
        $kpi_stmt = $pdo->prepare(
            'SELECT COUNT(*) AS total_attempts, COALESCE(AVG(score_percentage), 0) AS avg_score
             FROM quiz_attempt
             WHERE user_id = :uid'
        );
        $kpi_stmt->execute([':uid' => $student_id]);
        if ($kpi = $kpi_stmt->fetch(PDO::FETCH_ASSOC)) {
            $total_attempts = (int) $kpi['total_attempts'];
            $avg_score      = (float) $kpi['avg_score'];
        }

        $att_stmt = $pdo->prepare(
            'SELECT qa.attempt_id, qa.total_question, qa.correct_count, qa.score_percentage, qa.attempt_date,
                    s.subject_name
             FROM quiz_attempt qa
             INNER JOIN subject s ON s.subject_id = qa.subject_id
             WHERE qa.user_id = :uid
             ORDER BY qa.attempt_date DESC, qa.attempt_id DESC'
        );
        $att_stmt->execute([':uid' => $student_id]);
        $attempts = $att_stmt->fetchAll(PDO::FETCH_ASSOC);

        fimi_audit_log($pdo, $student_id, 'PDF_EXPORT', 'user:' . $student_code);
    } catch (Throwable $e) {
        error_log('[FiMi PDF Export Error] ' . $e->getMessage());
        http_response_code(500);
        exit('Unable to generate progress report right now.');
    }
}

/**
 * Safely encode UTF-8 text to ISO-8859-1 for FPDF core fonts.
 */
function fimi_pdf_text(string $text): string
{
    $converted = @iconv('UTF-8', 'ISO-8859-1//TRANSLIT', $text);
    return $converted !== false ? $converted : $text;
}

$pdf = new FPDF('P', 'mm', 'A4');
$pdf->SetAutoPageBreak(true, 18);
$pdf->AddPage();

// Document Header
$pdf->SetFillColor(29, 99, 237);
$pdf->SetTextColor(255, 255, 255);
$pdf->SetFont('Arial', 'B', 15);
$pdf->Cell(0, 12, fimi_pdf_text('FiMi (FitMind) - Laporan Kemajuan Ulang Kaji'), 0, 1, 'C', true);

$pdf->SetTextColor(71, 85, 105);
$pdf->SetFont('Arial', 'I', 10);
$pdf->Cell(0, 8, fimi_pdf_text('Official Student Revision Progress Dossier | Cambridge Lower Secondary Year 9'), 0, 1, 'C');
$pdf->Ln(4);

// Student Profile & Cumulative Summary Box
$pdf->SetFillColor(248, 250, 252);
$pdf->SetDrawColor(203, 213, 225);
$pdf->SetTextColor(15, 23, 42);
$pdf->SetFont('Arial', 'B', 10);
$pdf->Cell(95, 8, fimi_pdf_text('Student ID: ' . $student_code), 1, 0, 'L', true);
$pdf->Cell(95, 8, fimi_pdf_text('Generated: ' . date('Y-m-d H:i:s')), 1, 1, 'L', true);

$pdf->SetFont('Arial', '', 10);
$pdf->Cell(95, 8, fimi_pdf_text('Student Name: ' . $student_name), 1, 0, 'L');
$pdf->Cell(95, 8, fimi_pdf_text('Email: ' . $student_mail), 1, 1, 'L');

$pdf->SetFont('Arial', 'B', 10);
$pdf->Cell(95, 8, fimi_pdf_text('Total Attempts Logged: ' . $total_attempts), 1, 0, 'L', true);
$pdf->Cell(95, 8, fimi_pdf_text('Cumulative Average Score: ' . number_format($avg_score, 2) . '%'), 1, 1, 'L', true);
$pdf->Ln(7);

// Attempt History Table Header
$pdf->SetFillColor(29, 99, 237);
$pdf->SetTextColor(255, 255, 255);
$pdf->SetFont('Arial', 'B', 10);
$pdf->Cell(28, 9, 'Attempt ID', 1, 0, 'C', true);
$pdf->Cell(66, 9, 'Subject Track', 1, 0, 'L', true);
$pdf->Cell(32, 9, 'Correct / Total', 1, 0, 'C', true);
$pdf->Cell(26, 9, 'Score (%)', 1, 0, 'C', true);
$pdf->Cell(38, 9, 'Attempt Timestamp', 1, 1, 'C', true);

// Attempt History Rows
$pdf->SetTextColor(15, 23, 42);
$pdf->SetFont('Arial', '', 9.5);

if (empty($attempts)) {
    $pdf->Cell(190, 10, 'No quiz attempts recorded for this student yet.', 1, 1, 'C');
} else {
    $fill = false;
    foreach ($attempts as $row) {
        $pdf->SetFillColor(248, 250, 252);
        $code    = fimi_format_code('AT', (int) $row['attempt_id']);
        $ratio   = (int) $row['correct_count'] . ' / ' . (int) $row['total_question'];
        $pct     = number_format((float) $row['score_percentage'], 2) . '%';
        $dt_str  = date('Y-m-d H:i', strtotime($row['attempt_date']));

        $pdf->Cell(28, 8, fimi_pdf_text($code), 1, 0, 'C', $fill);
        $pdf->Cell(66, 8, fimi_pdf_text($row['subject_name']), 1, 0, 'L', $fill);
        $pdf->Cell(32, 8, fimi_pdf_text($ratio), 1, 0, 'C', $fill);
        $pdf->Cell(26, 8, fimi_pdf_text($pct), 1, 0, 'C', $fill);
        $pdf->Cell(38, 8, fimi_pdf_text($dt_str), 1, 1, 'C', $fill);
        $fill = !$fill;
    }
}

$pdf->Ln(8);
$pdf->SetFont('Arial', 'I', 8.5);
$pdf->SetTextColor(100, 116, 139);
$pdf->Cell(0, 6, fimi_pdf_text('Generated by FiMi (FitMind) Server-Side Reporting Engine | UTeM DITU3934'), 0, 1, 'C');

$pdf->Output('D', 'FiMi_Laporan_Kemajuan_' . $student_code . '.pdf');