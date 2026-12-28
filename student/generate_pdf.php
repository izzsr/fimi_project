<?php
require_once __DIR__ . '/../includes/auth_guard.php';
require_once __DIR__ . '/../config/database.php';

fimi_require_auth('Student');

$fpdf_path = __DIR__ . '/../libs/fpdf/fpdf.php';
if (!file_exists($fpdf_path)) {
    http_response_code(503);
    die('FPDF library missing. Ensure libs/fpdf/fpdf.php is installed.');
}

if (!($pdo instanceof PDO)) {
    http_response_code(503);
    die('Database service unavailable. Cannot generate official progress report right now.');
}

require_once $fpdf_path;

$student_id    = fimi_current_user_id();
$student_code  = fimi_format_code('ST', $student_id);
$student_name  = $_SESSION['full_name'] ?? 'Student';
$student_email = $_SESSION['email'] ?? 'N/A';

function pdf_text(string $text): string
{
    $converted = @iconv('UTF-8', 'ISO-8859-1//TRANSLIT//IGNORE', $text);
    return $converted !== false ? $converted : $text;
}

function pdf_fit_text(string $text, int $max_chars): string
{
    $clean = trim(preg_replace('/\s+/', ' ', $text) ?? $text);
    if (mb_strlen($clean) <= $max_chars) {
        return pdf_text($clean);
    }
    return pdf_text(mb_substr($clean, 0, max(1, $max_chars - 3)) . '...');
}

$attempts       = [];
$total_attempts = 0;
$avg_score      = 0.0;

try {
    $kpi = $pdo->prepare(
        'SELECT COUNT(*) AS total_attempts, COALESCE(AVG(score_percentage), 0) AS avg_score
         FROM quiz_attempt
         WHERE user_id = :uid'
    );
    $kpi->execute([':uid' => $student_id]);
    $row            = $kpi->fetch(PDO::FETCH_ASSOC);
    $total_attempts = (int) ($row['total_attempts'] ?? 0);
    $avg_score      = (float) ($row['avg_score'] ?? 0.0);

    $stmt = $pdo->prepare(
        'SELECT qa.attempt_id, qa.total_question, qa.correct_count, qa.score_percentage,
                qa.attempt_date, s.subject_name
         FROM quiz_attempt qa
         INNER JOIN subject s ON s.subject_id = qa.subject_id
         WHERE qa.user_id = :uid
         ORDER BY qa.attempt_date DESC, qa.attempt_id DESC'
    );
    $stmt->execute([':uid' => $student_id]);
    $attempts = $stmt->fetchAll(PDO::FETCH_ASSOC);

    fimi_audit_log($pdo, $student_id, 'PDF_EXPORT', 'user:' . $student_id);
} catch (Throwable $e) {
    error_log('[FiMi PDF Export Error] ' . $e->getMessage());
    http_response_code(500);
    die('Unable to generate progress report at this time.');
}

class FiMiProgressPDF extends FPDF
{
    public string $logo_path = '';
    public string $report_ref = '';
    public string $issued_date = '';
    public bool $repeat_table_header = false;

    public function renderAttemptTableHeader(): void
    {
        $this->SetFillColor(233, 237, 242);
        $this->SetDrawColor(30, 58, 95);
        $this->SetLineWidth(0.35);
        $this->SetTextColor(30, 36, 43);
        $this->SetFont('Helvetica', 'B', 8.5);

        $this->Cell(20, 8, 'REF ID', 'TB', 0, 'C', true);
        $this->Cell(58, 8, 'SUBJECT MODULE', 'TB', 0, 'L', true);
        $this->Cell(34, 8, 'DATE TAKEN', 'TB', 0, 'C', true);
        $this->Cell(18, 8, 'SCORE', 'TB', 0, 'C', true);
        $this->Cell(18, 8, 'PERCENT', 'TB', 0, 'C', true);
        $this->Cell(12, 8, 'GRADE', 'TB', 0, 'C', true);
        $this->Cell(20, 8, 'STATUS', 'TB', 1, 'C', true);

        $this->SetDrawColor(203, 213, 225);
        $this->SetLineWidth(0.2);
    }

    public function Header(): void
    {
        $text_x = 15.0;

        // Place institution/platform logo safely on the left of the letterhead
        if ($this->logo_path !== '' && is_file($this->logo_path) && filesize($this->logo_path) > 0) {
            $img_info = @getimagesize($this->logo_path);
            if (is_array($img_info) && $img_info[0] > 0 && $img_info[1] > 0) {
                $supported = [IMAGETYPE_PNG, IMAGETYPE_JPEG, IMAGETYPE_GIF];
                if (in_array($img_info[2], $supported, true)) {
                    $target_h = 15.0;
                    $calc_w   = $target_h * ($img_info[0] / $img_info[1]);
                    $draw_w   = min(22.0, $calc_w);
                    $draw_h   = ($draw_w < $calc_w) ? 0.0 : $target_h;

                    try {
                        $this->Image($this->logo_path, 15, 11, $draw_w, $draw_h);
                        $text_x = 15.0 + $draw_w + 4.5;
                    } catch (Throwable $e) {
                        // Fall back cleanly to text-only header if PNG encoding is unsupported by FPDF
                        $text_x = 15.0;
                    }
                }
            }
        }

        // Left block: Official title & academic program
        $this->SetTextColor(30, 36, 43);
        $this->SetFont('Helvetica', 'B', 14);
        $this->SetXY($text_x, 11.5);
        $this->Cell(102, 6, 'FiMi (FitMind) Revision Portal', 0, 1, 'L');

        $this->SetTextColor(90, 101, 115);
        $this->SetFont('Helvetica', '', 8.5);
        $this->SetX($text_x);
        $this->Cell(102, 4.3, 'Cambridge Lower Secondary - Year 9 Business & Commerce', 0, 1, 'L');

        $this->SetFont('Helvetica', 'B', 8.5);
        $this->SetTextColor(30, 58, 95);
        $this->SetX($text_x);
        $this->Cell(102, 4.3, 'OFFICIAL STUDENT PROGRESS REPORT', 0, 0, 'L');

        // Right block: Document reference metadata
        $this->SetTextColor(90, 101, 115);
        $this->SetFont('Helvetica', '', 7.8);
        $this->SetXY(140, 12);
        $this->Cell(55, 4.2, 'Reference: ' . $this->report_ref, 0, 1, 'R');
        $this->SetX(140);
        $this->Cell(55, 4.2, 'Date Issued: ' . $this->issued_date, 0, 1, 'R');
        $this->SetX(140);
        $this->Cell(55, 4.2, 'Classification: Confidential', 0, 0, 'R');

        // Crisp double institutional divider
        $this->SetDrawColor(30, 58, 95);
        $this->SetLineWidth(0.7);
        $this->Line(15, 29.5, 195, 29.5);
        $this->SetDrawColor(203, 213, 225);
        $this->SetLineWidth(0.2);
        $this->Line(15, 30.8, 195, 30.8);

        $this->SetY(36);

        // Repeat column header automatically on continuation pages
        if ($this->PageNo() > 1 && $this->repeat_table_header) {
            $this->SetFont('Helvetica', 'B', 9);
            $this->SetTextColor(90, 101, 115);
            $this->Cell(180, 5.5, 'Recorded Quiz Attempt History (Continued)', 0, 1, 'L');
            $this->Ln(1);
            $this->renderAttemptTableHeader();
        }
    }

    public function Footer(): void
    {
        $this->SetY(-17);
        $this->SetDrawColor(203, 213, 225);
        $this->SetLineWidth(0.25);
        $this->Line(15, $this->GetY(), 195, $this->GetY());

        $this->SetY(-14);
        $this->SetFont('Helvetica', '', 7.8);
        $this->SetTextColor(100, 110, 125);
        $this->Cell(130, 5, 'FiMi (FitMind) | Confidential Student Academic Record | PDPA Compliant', 0, 0, 'L');
        $this->Cell(50, 5, 'Page ' . $this->PageNo() . ' of {nb}', 0, 0, 'R');
    }
}

$logo_fs_path = __DIR__ . '/../assets/images/logo.png';
$standing     = ($total_attempts === 0)
    ? 'No Attempts Recorded'
    : ($avg_score >= 50.0 ? 'Satisfactory' : 'Requires Academic Review');
$avg_display  = ($total_attempts > 0)
    ? number_format($avg_score, 1) . '% (Grade ' . fimi_grade($avg_score) . ')'
    : 'N/A';

$pdf = new FiMiProgressPDF('P', 'mm', 'A4');
$pdf->logo_path   = $logo_fs_path;
$pdf->report_ref  = 'FIMI-' . date('Ymd-His');
$pdf->issued_date = date('d M Y');
$pdf->AliasNbPages();
$pdf->SetTitle('FiMi Student Progress Report - ' . $student_name);
$pdf->SetAuthor('FiMi (FitMind) Revision Portal');
$pdf->SetMargins(15, 36, 15);
$pdf->SetAutoPageBreak(true, 22);
$pdf->AddPage();

// Section 1: Formal Student Profile & Summary Table
$pdf->SetTextColor(30, 36, 43);
$pdf->SetFont('Helvetica', 'B', 10.5);
$pdf->Cell(180, 6.5, '1. Student Information & Summary', 0, 1, 'L');
$pdf->Ln(1);

$pdf->SetDrawColor(203, 213, 225);
$pdf->SetLineWidth(0.25);

$meta_rows = [
    ['Student Name', pdf_fit_text($student_name, 42), 'Student ID', $student_code],
    ['Email Address', pdf_fit_text($student_email, 42), 'Total Attempts', (string) $total_attempts],
    ['Cumulative Average', $avg_display, 'Academic Standing', $standing],
    ['Curriculum Track', 'Year 9 Business & Commerce', 'Generated Timestamp', date('d M Y, H:i') . ' MYT'],
];

foreach ($meta_rows as $mr) {
    $pdf->SetFillColor(243, 245, 248);
    $pdf->SetTextColor(71, 85, 105);
    $pdf->SetFont('Helvetica', 'B', 8.5);
    $pdf->Cell(34, 7.2, $mr[0], 1, 0, 'L', true);

    $pdf->SetTextColor(30, 36, 43);
    $pdf->SetFont('Helvetica', '', 8.8);
    $pdf->Cell(58, 7.2, $mr[1], 1, 0, 'L', false);

    $pdf->SetFillColor(243, 245, 248);
    $pdf->SetTextColor(71, 85, 105);
    $pdf->SetFont('Helvetica', 'B', 8.5);
    $pdf->Cell(35, 7.2, $mr[2], 1, 0, 'L', true);

    $pdf->SetTextColor(30, 36, 43);
    $pdf->SetFont('Helvetica', '', 8.8);
    $pdf->Cell(53, 7.2, $mr[3], 1, 1, 'L', false);
}

// Section 2: Recorded Quiz Attempt History
$pdf->Ln(9);
$pdf->SetTextColor(30, 36, 43);
$pdf->SetFont('Helvetica', 'B', 10.5);
$pdf->Cell(180, 6.5, '2. Recorded Quiz Attempt History', 0, 1, 'L');
$pdf->Ln(1);

$pdf->repeat_table_header = true;
$pdf->renderAttemptTableHeader();

$pdf->SetFont('Helvetica', '', 8.5);
if (empty($attempts)) {
    $pdf->SetTextColor(90, 101, 115);
    $pdf->Cell(180, 11, 'No quiz attempts have been recorded for this student account.', 'B', 1, 'C');
} else {
    foreach ($attempts as $i => $row) {
        $pct   = (float) $row['score_percentage'];
        $grade = fimi_grade($pct);
        $pass  = ($pct >= 50.0);
        $fill  = ($i % 2 === 1);

        $pdf->SetFillColor(248, 249, 251);
        $pdf->SetDrawColor(226, 232, 240);
        $pdf->SetLineWidth(0.2);
        $pdf->SetTextColor(30, 36, 43);

        $pdf->Cell(20, 7.5, fimi_format_code('AT', (int) $row['attempt_id']), 'B', 0, 'C', $fill);
        $pdf->Cell(58, 7.5, pdf_fit_text((string) $row['subject_name'], 36), 'B', 0, 'L', $fill);
        $pdf->Cell(34, 7.5, date('d M Y, H:i', strtotime($row['attempt_date'])), 'B', 0, 'C', $fill);
        $pdf->Cell(18, 7.5, (int) $row['correct_count'] . ' / ' . (int) $row['total_question'], 'B', 0, 'C', $fill);
        $pdf->Cell(18, 7.5, number_format($pct, 1) . '%', 'B', 0, 'C', $fill);
        $pdf->Cell(12, 7.5, $grade, 'B', 0, 'C', $fill);

        if ($pass) {
            $pdf->SetTextColor(20, 83, 45);
            $status_label = 'PASSED';
        } else {
            $pdf->SetTextColor(127, 29, 29);
            $status_label = 'REVIEW';
        }
        $pdf->SetFont('Helvetica', 'B', 7.8);
        $pdf->Cell(20, 7.5, $status_label, 'B', 1, 'C', $fill);
        $pdf->SetFont('Helvetica', '', 8.5);
    }
}

$pdf->repeat_table_header = false;

// Closing Official Verification Note & Educator Sign-Off
if ($pdf->GetY() > 230) {
    $pdf->AddPage();
}

$pdf->Ln(10);
$pdf->SetDrawColor(203, 213, 225);
$pdf->SetLineWidth(0.25);
$pdf->SetFillColor(248, 249, 251);
$pdf->SetTextColor(71, 85, 105);
$pdf->SetFont('Helvetica', 'I', 8);
$pdf->MultiCell(
    180,
    4.6,
    pdf_text(
        'Note: Scores listed in this report are computed server-side from verified student quiz submissions stored in the '
            . 'FiMi (FitMind) database. Passing threshold is 50.0%. This document is computer-generated and issued for internal '
            . 'academic review purposes.'
    ),
    1,
    'L',
    true
);

$pdf->Ln(14);
$sig_y = $pdf->GetY();
$pdf->SetDrawColor(100, 110, 125);
$pdf->SetLineWidth(0.3);
$pdf->Line(15, $sig_y, 75, $sig_y);
$pdf->Line(130, $sig_y, 195, $sig_y);

$pdf->SetFont('Helvetica', 'B', 8);
$pdf->SetTextColor(30, 36, 43);
$pdf->SetXY(15, $sig_y + 1.5);
$pdf->Cell(60, 4.5, 'Student Acknowledgement', 0, 0, 'L');
$pdf->SetXY(130, $sig_y + 1.5);
$pdf->Cell(65, 4.5, 'Subject Educator / Reviewer', 0, 1, 'L');

$pdf->SetFont('Helvetica', '', 7.6);
$pdf->SetTextColor(90, 101, 115);
$pdf->SetX(15);
$pdf->Cell(60, 4, pdf_fit_text($student_name, 34), 0, 0, 'L');
$pdf->SetX(130);
$pdf->Cell(65, 4, 'Name & Date:', 0, 1, 'L');

$filename = 'FiMi_Progress_Report_' . date('Ymd') . '.pdf';
$pdf->Output('D', $filename);
exit;
