<?php
require_once __DIR__ . '/../includes/auth_guard.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/services.php';

fimi_require_auth('Student');

$fpdf_path = __DIR__ . '/../libs/fpdf/fpdf.php';
if (!file_exists($fpdf_path)) {
    http_response_code(500);
    exit('FPDF library missing. Extract FPDF 1.8x into libs/fpdf/.');
}
require_once $fpdf_path;

$student_id = fimi_current_user_id();
$student_code = fimi_format_code('ST', $student_id);
$student_name = $_SESSION['full_name'] ?? 'Student';
$student_mail = $_SESSION['email'] ?? '';

$total_attempts = 0;
$avg_score = 0.0;
$attempts = [];

if ($pdo instanceof PDO) {
    try {
        $u_stmt = $pdo->prepare('SELECT full_name, email FROM user WHERE user_id = :uid LIMIT 1');
        $u_stmt->execute([':uid' => $student_id]);
        if ($u_row = $u_stmt->fetch(PDO::FETCH_ASSOC)) {
            $student_name = $u_row['full_name'];
            $student_mail = $u_row['email'];
        }

        $metrics = fimi_get_student_metrics($pdo, $student_id);
        $total_attempts = $metrics['total_attempts'];
        $avg_score = $metrics['avg_score'];
        $attempts = fimi_get_student_attempts($pdo, $student_id);

        fimi_audit_log($pdo, $student_id, 'PDF_EXPORT', 'user:' . $student_code);
    } catch (Throwable $e) {
        error_log('[FiMi PDF Export Error] ' . $e->getMessage());
        http_response_code(500);
        exit('Unable to generate progress report right now.');
    }
}

function fimi_pdf_text(string $text): string
{
    $converted = @iconv('UTF-8', 'ISO-8859-1//TRANSLIT', $text);
    return $converted !== false ? $converted : $text;
}

$logo_path = __DIR__ . '/../assets/images/logo.png';
$has_valid_logo = false;
if (is_file($logo_path) && filesize($logo_path) > 0) {
    $img_info = @getimagesize($logo_path);
    $has_valid_logo = ($img_info !== false && ($img_info[2] ?? null) === IMAGETYPE_PNG);
}

$pdf = new FPDF('P', 'mm', 'A4');
$pdf->SetAutoPageBreak(true, 18);
$pdf->AddPage();

// Expressive Header Band (Logo + Title + Primary Accent Rule)
if ($has_valid_logo) {
    $logo_rendered = false;
    try {
        $pdf->Image($logo_path, 10, 10, 14, 14, 'PNG');
        $logo_rendered = true;
    } catch (Throwable $e) {
        error_log('[FiMi PDF Logo Warning] ' . $e->getMessage());
    }

    if ($logo_rendered) {
        $pdf->SetXY(28, 10);
        $pdf->SetTextColor(20, 27, 44);
        $pdf->SetFont('Arial', 'B', 15);
        $pdf->Cell(0, 8, fimi_pdf_text('FiMi (FitMind) - Revision Progress Report'), 0, 1, 'L');

        $pdf->SetX(28);
        $pdf->SetTextColor(67, 75, 95);
        $pdf->SetFont('Arial', 'I', 9.5);
        $pdf->Cell(0, 6, fimi_pdf_text('Official Student Revision Progress Dossier | Cambridge Lower Secondary Year 9'), 0, 1, 'L');
    } else {
        $pdf->SetTextColor(20, 27, 44);
        $pdf->SetFont('Arial', 'B', 15);
        $pdf->Cell(0, 8, fimi_pdf_text('FiMi (FitMind) - Revision Progress Report'), 0, 1, 'C');

        $pdf->SetTextColor(67, 75, 95);
        $pdf->SetFont('Arial', 'I', 9.5);
        $pdf->Cell(0, 6, fimi_pdf_text('Official Student Revision Progress Dossier | Cambridge Lower Secondary Year 9'), 0, 1, 'C');
    }
} else {
    $pdf->SetTextColor(20, 27, 44);
    $pdf->SetFont('Arial', 'B', 15);
    $pdf->Cell(0, 8, fimi_pdf_text('FiMi (FitMind) - Revision Progress Report'), 0, 1, 'C');

    $pdf->SetTextColor(67, 75, 95);
    $pdf->SetFont('Arial', 'I', 9.5);
    $pdf->Cell(0, 6, fimi_pdf_text('Official Student Revision Progress Dossier | Cambridge Lower Secondary Year 9'), 0, 1, 'C');
}

// Material 3 Expressive Primary Accent Bar (#1A56DB)
$pdf->Ln(3);
$pdf->SetFillColor(26, 86, 219);
$pdf->Rect(10, $pdf->GetY(), 190, 1.5, 'F');
$pdf->Ln(6);

// Student Summary Grid (Tonal Surface Container Low #F0F4FB + Outline Variant #C3CBE0)
$pdf->SetFillColor(240, 244, 251);
$pdf->SetDrawColor(195, 203, 224);
$pdf->SetTextColor(20, 27, 44);
$pdf->SetFont('Arial', 'B', 10);
$pdf->Cell(95, 8.5, fimi_pdf_text('Student ID: ' . $student_code), 1, 0, 'L', true);
$pdf->Cell(95, 8.5, fimi_pdf_text('Generated: ' . date('Y-m-d H:i:s') . ' MYT'), 1, 1, 'L', true);

$pdf->SetFont('Arial', '', 10);
$pdf->Cell(95, 8.5, fimi_pdf_text('Student Name: ' . $student_name), 1, 0, 'L');
$pdf->Cell(95, 8.5, fimi_pdf_text('Email: ' . $student_mail), 1, 1, 'L');

$avg_label = $total_attempts > 0
    ? number_format($avg_score, 2) . '% (Grade ' . fimi_grade($avg_score) . ')'
    : 'N/A';

$pdf->SetFont('Arial', 'B', 10);
$pdf->Cell(95, 8.5, fimi_pdf_text('Total Attempts Logged: ' . $total_attempts), 1, 0, 'L', true);
$pdf->Cell(95, 8.5, fimi_pdf_text('Cumulative Average: ' . $avg_label), 1, 1, 'L', true);
$pdf->Ln(7);

// Quiz Attempts Table Header (#1A56DB Primary)
$pdf->SetFillColor(26, 86, 219);
$pdf->SetTextColor(255, 255, 255);
$pdf->SetFont('Arial', 'B', 10);
$pdf->Cell(28, 9, 'Attempt ID', 1, 0, 'C', true);
$pdf->Cell(66, 9, 'Subject Track', 1, 0, 'L', true);
$pdf->Cell(32, 9, 'Correct / Total', 1, 0, 'C', true);
$pdf->Cell(26, 9, 'Score (%)', 1, 0, 'C', true);
$pdf->Cell(38, 9, 'Attempt Timestamp', 1, 1, 'C', true);

$pdf->SetTextColor(20, 27, 44);
$pdf->SetFont('Arial', '', 9.5);

if (empty($attempts)) {
    $pdf->Cell(190, 10, 'No quiz attempts recorded for this student yet.', 1, 1, 'C');
} else {
    $fill = false;
    foreach ($attempts as $row) {
        $pdf->SetFillColor(240, 244, 251);
        $code = fimi_format_code('AT', (int) $row['attempt_id']);
        $ratio = (int) $row['correct_count'] . ' / ' . (int) $row['total_question'];
        $pct = number_format((float) $row['score_percentage'], 2) . '%';
        $dt_str = date('Y-m-d H:i', strtotime($row['attempt_date']));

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
$pdf->SetTextColor(86, 96, 120);
$pdf->Cell(0, 6, fimi_pdf_text('Generated by FiMi (FitMind) Server-Side Reporting Engine | UTeM DITU3934'), 0, 1, 'C');

$pdf->Output('D', 'FiMi_Revision_Progress_Report_' . $student_code . '.pdf');
