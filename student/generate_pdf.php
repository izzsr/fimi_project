<?php

/**
 * FiMi (FitMind) - Dynamic PDF Progress Report Generator
 * Uses vendored FPDF (offline-first, zero CDN dependency)
 */

date_default_timezone_set('Asia/Kuala_Lumpur');

require_once __DIR__ . '/../includes/auth_guard.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/services.php';

fimi_require_auth('Student');

$fpdf_path = __DIR__ . '/../libs/fpdf/fpdf.php';
if (!file_exists($fpdf_path)) {
    http_response_code(500);
    header('Content-Type: text/plain; charset=utf-8');
    exit('PDF library missing. Expected file at: libs/fpdf/fpdf.php');
}
require_once $fpdf_path;

/** @var PDO|null $pdo */
$pdo = $pdo ?? ($GLOBALS['pdo'] ?? null);
if (!($pdo instanceof PDO)) {
    http_response_code(500);
    header('Content-Type: text/plain; charset=utf-8');
    exit('Database connection unavailable. Cannot generate progress report.');
}

$student_id = fimi_current_user_id();
$student_code = fimi_format_code('ST', $student_id);
$filter_subject_id = isset($_GET['subject_id']) ? max(0, (int) $_GET['subject_id']) : 0;
$output_mode = (($_GET['mode'] ?? '') === 'view') ? 'I' : 'D';
$generated_at = date('d M Y, h:i A');
$report_ref = 'RPT-' . date('Ymd') . '-' . str_pad((string) $student_id, 3, '0', STR_PAD_LEFT);

// Fetch fresh student profile from DB so report never uses stale session values
$u_stmt = $pdo->prepare('SELECT full_name, email FROM user WHERE user_id = :uid LIMIT 1');
$u_stmt->execute([':uid' => $student_id]);
$u_row = $u_stmt->fetch(PDO::FETCH_ASSOC);

$student_name = $u_row['full_name'] ?? ($_SESSION['full_name'] ?? 'Student');
$student_email = $u_row['email'] ?? ($_SESSION['email'] ?? 'N/A');

$summary = fimi_get_student_summary($pdo, $student_id, $filter_subject_id, 'all');
$total_attempts = $summary['total_attempts'];
$avg_score = $summary['avg_score'];
$best_score = $summary['best_score'];
$attempts = fimi_get_student_attempts($pdo, $student_id, 0, 0, $filter_subject_id, 'all', 'date_desc');
$subject_stats = fimi_get_student_subject_stats($pdo, $student_id);

$scope_label = 'All Active Subjects';
if ($filter_subject_id > 0) {
    $filtered_subjects = array_values(array_filter(
        $subject_stats,
        static fn(array $s): bool => (int) $s['subject_id'] === $filter_subject_id
    ));
    if (!empty($filtered_subjects)) {
        $subject_stats = $filtered_subjects;
        $scope_label = $filtered_subjects[0]['subject_name'];
    } else {
        $filter_subject_id = 0;
    }
}

fimi_audit_log($pdo, $student_id, 'PDF_EXPORT', 'report:' . $report_ref . ($filter_subject_id > 0 ? ',subject:' . $filter_subject_id : ''));

function pdf_text(string $text): string
{
    $converted = @iconv('UTF-8', 'ISO-8859-1//TRANSLIT//IGNORE', $text);
    return $converted !== false ? $converted : $text;
}

class FiMiReportPDF extends FPDF
{
    public string $reportRef = '';
    public string $generatedAt = '';

    public function Header(): void
    {
        $this->SetFillColor(29, 78, 216);
        $this->Rect(0, 0, 210, 28, 'F');

        $this->SetXY(15, 7);
        $this->SetFont('Helvetica', 'B', 16);
        $this->SetTextColor(255, 255, 255);
        $this->Cell(125, 7, pdf_text('FiMi (FitMind) Progress Report'), 0, 0, 'L');

        $this->SetFont('Helvetica', 'B', 8.5);
        $this->Cell(55, 7, pdf_text('REF: ' . $this->reportRef), 0, 1, 'R');

        $this->SetX(15);
        $this->SetFont('Helvetica', '', 9);
        $this->SetTextColor(219, 234, 254);
        $this->Cell(125, 6, pdf_text('Cambridge Lower Secondary  |  Business & Commerce Revision System'), 0, 0, 'L');
        $this->Cell(55, 6, pdf_text($this->generatedAt), 0, 1, 'R');

        $this->Ln(10);
    }

    public function Footer(): void
    {
        $this->SetY(-16);
        $this->SetDrawColor(226, 232, 240);
        $this->Line(15, $this->GetY(), 195, $this->GetY());

        $this->SetY(-13);
        $this->SetFont('Helvetica', 'I', 8);
        $this->SetTextColor(100, 116, 139);
        $this->Cell(120, 6, pdf_text('FiMi System  |  UTeM DITU3934 Workshop  |  Confidential Student Record'), 0, 0, 'L');
        $this->Cell(60, 6, pdf_text('Page ' . $this->PageNo() . ' of {nb}'), 0, 0, 'R');
    }
}

$pdf = new FiMiReportPDF('P', 'mm', 'A4');
$pdf->reportRef = $report_ref;
$pdf->generatedAt = $generated_at;
$pdf->AliasNbPages();
$pdf->SetMargins(15, 34, 15);
$pdf->SetAutoPageBreak(true, 22);
$pdf->SetTitle(pdf_text('FiMi Student Progress Report - ' . $student_name));
$pdf->SetAuthor(pdf_text('FiMi (FitMind) Academic Platform'));
$pdf->AddPage();

// Section 1: Student & Overall Summary
$pdf->SetFont('Helvetica', 'B', 11.5);
$pdf->SetTextColor(15, 23, 42);
$pdf->Cell(0, 7, pdf_text('1. Student Profile & Performance Summary'), 0, 1, 'L');
$pdf->Ln(1);

$pdf->SetFillColor(248, 250, 252);
$pdf->SetDrawColor(226, 232, 240);

$pdf->SetFont('Helvetica', 'B', 9);
$pdf->SetTextColor(71, 85, 105);
$pdf->Cell(34, 8, pdf_text('Student Name:'), 1, 0, 'L', true);
$pdf->SetFont('Helvetica', '', 9.5);
$pdf->SetTextColor(15, 23, 42);
$pdf->Cell(58, 8, pdf_text($student_name), 1, 0, 'L', true);

$pdf->SetFont('Helvetica', 'B', 9);
$pdf->SetTextColor(71, 85, 105);
$pdf->Cell(35, 8, pdf_text('Student ID:'), 1, 0, 'L', true);
$pdf->SetFont('Helvetica', '', 9.5);
$pdf->SetTextColor(15, 23, 42);
$pdf->Cell(53, 8, pdf_text($student_code), 1, 1, 'L', true);

$pdf->SetFont('Helvetica', 'B', 9);
$pdf->SetTextColor(71, 85, 105);
$pdf->Cell(34, 8, pdf_text('Email Address:'), 1, 0, 'L', true);
$pdf->SetFont('Helvetica', '', 9);
$pdf->SetTextColor(15, 23, 42);
$pdf->Cell(58, 8, pdf_text($student_email), 1, 0, 'L', true);

$pdf->SetFont('Helvetica', 'B', 9);
$pdf->SetTextColor(71, 85, 105);
$pdf->Cell(35, 8, pdf_text('Report Scope:'), 1, 0, 'L', true);
$pdf->SetFont('Helvetica', '', 9);
$pdf->SetTextColor(15, 23, 42);
$pdf->Cell(53, 8, pdf_text(mb_strimwidth($scope_label, 0, 28, '...')), 1, 1, 'L', true);

$pdf->SetFont('Helvetica', 'B', 9);
$pdf->SetTextColor(71, 85, 105);
$pdf->Cell(34, 8, pdf_text('Total Attempts:'), 1, 0, 'L', true);
$pdf->SetFont('Helvetica', 'B', 9.5);
$pdf->SetTextColor(29, 78, 216);
$pdf->Cell(58, 8, pdf_text($total_attempts . ' Completed Quiz(zes)'), 1, 0, 'L', true);

$pdf->SetFont('Helvetica', 'B', 9);
$pdf->SetTextColor(71, 85, 105);
$pdf->Cell(35, 8, pdf_text('Average / Best:'), 1, 0, 'L', true);
$pdf->SetFont('Helvetica', 'B', 9.5);
if ($total_attempts === 0) {
    $pdf->SetTextColor(100, 116, 139);
    $avg_text = 'N/A';
} elseif ($avg_score < 50.0) {
    $pdf->SetTextColor(185, 28, 28);
    $avg_text = number_format($avg_score, 1) . '% (' . fimi_grade($avg_score) . ') / Best ' . number_format($best_score, 0) . '%';
} else {
    $pdf->SetTextColor(22, 101, 52);
    $avg_text = number_format($avg_score, 1) . '% (' . fimi_grade($avg_score) . ') / Best ' . number_format($best_score, 0) . '%';
}
$pdf->Cell(53, 8, pdf_text($avg_text), 1, 1, 'L', true);

$pdf->Ln(7);

// Section 2: Subject-by-Subject Breakdown (Total = 180mm)
$pdf->SetFont('Helvetica', 'B', 11.5);
$pdf->SetTextColor(15, 23, 42);
$pdf->Cell(0, 7, pdf_text('2. Subject Mastery Breakdown'), 0, 1, 'L');
$pdf->Ln(1);

$pdf->SetFillColor(29, 78, 216);
$pdf->SetTextColor(255, 255, 255);
$pdf->SetFont('Helvetica', 'B', 9);
$pdf->Cell(66, 8, pdf_text('Subject Track'), 1, 0, 'L', true);
$pdf->Cell(22, 8, pdf_text('Attempts'), 1, 0, 'C', true);
$pdf->Cell(24, 8, pdf_text('Average'), 1, 0, 'C', true);
$pdf->Cell(24, 8, pdf_text('Best Score'), 1, 0, 'C', true);
$pdf->Cell(18, 8, pdf_text('Grade'), 1, 0, 'C', true);
$pdf->Cell(26, 8, pdf_text('Standing'), 1, 1, 'C', true);

$pdf->SetFont('Helvetica', '', 9);
$alt = false;
foreach ($subject_stats as $st) {
    $s_cnt = (int) $st['attempt_count'];
    $s_avg = (float) $st['avg_score'];
    $s_best = (float) $st['best_score'];

    $pdf->SetFillColor($alt ? 248 : 255, $alt ? 250 : 255, $alt ? 252 : 255);
    $pdf->SetTextColor(15, 23, 42);
    $pdf->Cell(66, 8, pdf_text(mb_strimwidth($st['subject_name'], 0, 34, '...')), 1, 0, 'L', true);
    $pdf->Cell(22, 8, (string) $s_cnt, 1, 0, 'C', true);
    $pdf->Cell(24, 8, $s_cnt > 0 ? number_format($s_avg, 1) . '%' : '—', 1, 0, 'C', true);
    $pdf->Cell(24, 8, $s_cnt > 0 ? number_format($s_best, 1) . '%' : '—', 1, 0, 'C', true);
    $pdf->Cell(18, 8, $s_cnt > 0 ? fimi_grade($s_avg) : '—', 1, 0, 'C', true);

    if ($s_cnt === 0) {
        $pdf->SetTextColor(100, 116, 139);
        $standing = 'NOT STARTED';
    } elseif ($s_avg < 50.0) {
        $pdf->SetTextColor(185, 28, 28);
        $standing = 'REVIEW';
    } else {
        $pdf->SetTextColor(22, 101, 52);
        $standing = 'ON TRACK';
    }
    $pdf->SetFont('Helvetica', 'B', 8);
    $pdf->Cell(26, 8, pdf_text($standing), 1, 1, 'C', true);
    $pdf->SetFont('Helvetica', '', 9);
    $alt = !$alt;
}

$pdf->Ln(7);

// Section 3: Attempt History Log (Total = 180mm)
$pdf->SetFont('Helvetica', 'B', 11.5);
$pdf->SetTextColor(15, 23, 42);
$pdf->Cell(0, 7, pdf_text('3. Recorded Quiz Attempt History'), 0, 1, 'L');
$pdf->Ln(1);

$pdf->SetFillColor(29, 78, 216);
$pdf->SetTextColor(255, 255, 255);
$pdf->SetFont('Helvetica', 'B', 9);
$pdf->Cell(20, 8, pdf_text('Attempt'), 1, 0, 'C', true);
$pdf->Cell(58, 8, pdf_text('Subject Track'), 1, 0, 'L', true);
$pdf->Cell(34, 8, pdf_text('Date & Time'), 1, 0, 'C', true);
$pdf->Cell(18, 8, pdf_text('Correct'), 1, 0, 'C', true);
$pdf->Cell(18, 8, pdf_text('Score'), 1, 0, 'C', true);
$pdf->Cell(12, 8, pdf_text('Grade'), 1, 0, 'C', true);
$pdf->Cell(20, 8, pdf_text('Status'), 1, 1, 'C', true);

$pdf->SetFont('Helvetica', '', 8.8);
if (!empty($attempts)) {
    $alt = false;
    foreach ($attempts as $row) {
        $score = (float) $row['score_percentage'];
        $grade = fimi_grade($score);
        $status = $score < 50.0 ? 'REVIEW' : 'PASSED';

        $pdf->SetFillColor($alt ? 248 : 255, $alt ? 250 : 255, $alt ? 252 : 255);
        $pdf->SetTextColor(15, 23, 42);
        $pdf->Cell(20, 7.5, pdf_text(fimi_format_code('AT', (int) $row['attempt_id'])), 1, 0, 'C', true);
        $pdf->Cell(58, 7.5, pdf_text(mb_strimwidth($row['subject_name'], 0, 30, '...')), 1, 0, 'L', true);
        $pdf->Cell(34, 7.5, pdf_text(date('Y-m-d H:i', strtotime($row['attempt_date']))), 1, 0, 'C', true);
        $pdf->Cell(18, 7.5, (int) $row['correct_count'] . ' / ' . (int) $row['total_question'], 1, 0, 'C', true);

        $pdf->SetFont('Helvetica', 'B', 8.8);
        $pdf->SetTextColor($score < 50.0 ? 185 : 22, $score < 50.0 ? 28 : 101, $score < 50.0 ? 28 : 52);
        $pdf->Cell(18, 7.5, number_format($score, 1) . '%', 1, 0, 'C', true);
        $pdf->Cell(12, 7.5, pdf_text($grade), 1, 0, 'C', true);
        $pdf->SetFont('Helvetica', 'B', 7.8);
        $pdf->Cell(20, 7.5, pdf_text($status), 1, 1, 'C', true);
        $pdf->SetFont('Helvetica', '', 8.8);

        $alt = !$alt;
    }
} else {
    $pdf->SetFillColor(248, 250, 252);
    $pdf->SetTextColor(100, 116, 139);
    $pdf->Cell(180, 11, pdf_text('No quiz attempts recorded for this selection yet.'), 1, 1, 'C', true);
}

$pdf->Ln(8);
$pdf->SetFont('Helvetica', 'I', 8.5);
$pdf->SetTextColor(100, 116, 139);
$pdf->MultiCell(
    180,
    5,
    pdf_text('Grading Scale: A (>=85%), B (75-84.9%), C (60-74.9%), D (50-59.9%), F (<50% - Needs Revision). '
        . 'This report is generated directly from verified FiMi MySQL records to prevent client-side tampering.')
);

if (ob_get_level() > 0) {
    ob_end_clean();
}

$filename = 'FiMi_Progress_Report_' . $student_code . '_' . date('Ymd') . '.pdf';
$pdf->Output($output_mode, $filename);
exit;