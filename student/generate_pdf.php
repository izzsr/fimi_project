<?php
require_once __DIR__ . '/../includes/auth_guard.php';
require_once __DIR__ . '/../libs/fpdf/fpdf.php';
fimi_require_auth('Student');

$student_name = $_SESSION['full_name'] ?? 'Lingeshevaran A/L Vejanthern';

$pdf = new FPDF('P', 'mm', 'A4');
$pdf->AddPage();
$pdf->SetFont('Arial', 'B', 16);
$pdf->Cell(0, 10, 'FiMi (FitMind) - Revision Progress Report', 0, 1, 'C');
$pdf->SetFont('Arial', 'I', 11);
$pdf->Cell(0, 7, 'Laporan Kemajuan Ulang Kaji | Cambridge Year 9 Business & Commerce', 0, 1, 'C');
$pdf->Ln(8);

$pdf->SetFont('Arial', '', 11);
$pdf->Cell(0, 8, 'Student Name: ' . $student_name . '   |   Level: Year 9 Lower Secondary', 0, 1);
$pdf->Cell(0, 8, 'Total Attempts Logged: 14   |   Cumulative Average Score: 84.5%', 0, 1);
$pdf->Ln(6);

$pdf->SetFont('Arial', 'B', 11);
$pdf->Cell(30, 9, 'Attempt ID', 1);
$pdf->Cell(65, 9, 'Subject Track', 1);
$pdf->Cell(35, 9, 'Correct / Total', 1, 0, 'C');
$pdf->Cell(30, 9, 'Score (%)', 1, 0, 'C');
$pdf->Cell(30, 9, 'Date', 1, 1, 'C');

$pdf->SetFont('Arial', '', 11);
$pdf->Cell(30, 8, '#104', 1);
$pdf->Cell(65, 8, 'Cambridge Business', 1);
$pdf->Cell(35, 8, '9 / 10', 1, 0, 'C');
$pdf->Cell(30, 8, '90.0%', 1, 0, 'C');
$pdf->Cell(30, 8, '2026-10-24', 1, 1, 'C');

$pdf->Cell(30, 8, '#098', 1);
$pdf->Cell(65, 8, 'Cambridge Commerce', 1);
$pdf->Cell(35, 8, '8 / 10', 1, 0, 'C');
$pdf->Cell(30, 8, '80.0%', 1, 0, 'C');
$pdf->Cell(30, 8, '2026-10-22', 1, 1, 'C');

$pdf->Cell(30, 8, '#082', 1);
$pdf->Cell(65, 8, 'Cambridge Business', 1);
$pdf->Cell(35, 8, '7 / 10', 1, 0, 'C');
$pdf->Cell(30, 8, '70.0%', 1, 0, 'C');
$pdf->Cell(30, 8, '2026-10-18', 1, 1, 'C');

$pdf->Output('D', 'FiMi_Revision_Progress_Report.pdf');
