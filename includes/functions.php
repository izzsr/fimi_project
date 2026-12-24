<?php

/**
 * FiMi (FitMind) - Shared Pure Helper Functions
 * Aligned with DITM 2123 Lecture 9-10 (e(), match (true), typed signatures, pagination)
 */

/**
 * Escape output safely for HTML contexts (XSS prevention).
 */
function e(?string $value): string
{
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES, 'UTF-8');
}

/**
 * Format numeric primary keys into SDD display codes (e.g. ST0000001, AT0000001).
 */
function fimi_format_code(string $prefix, int $id): string
{
    return $prefix . str_pad((string) $id, 7, '0', STR_PAD_LEFT);
}

/**
 * Extract up to 2 uppercase initials from a full name.
 */
function fimi_initials(string $full_name): string
{
    $parts    = preg_split('/\s+/', trim($full_name)) ?: [];
    $initials = '';
    foreach (array_slice($parts, 0, 2) as $part) {
        if ($part !== '') {
            $initials .= strtoupper(mb_substr($part, 0, 1));
        }
    }
    return $initials !== '' ? $initials : 'ST';
}

/**
 * Map numeric percentage to letter grade using PHP 8 match (true) (Lecture 9 Slide 33).
 */
function fimi_grade(float $score): string
{
    return match (true) {
        $score >= 85.0 => 'A',
        $score >= 75.0 => 'B',
        $score >= 60.0 => 'C',
        $score >= 50.0 => 'D',
        default        => 'F',
    };
}

/**
 * Map quiz score percentage to unified UI badge/status metadata using match (true).
 */
function fimi_status_meta(float $score, bool $is_teacher = false): array
{
    return match (true) {
        $score < 50.0  => [
            'label'      => $is_teacher ? 'NEEDS SUPPORT (<50%)' : 'NEEDS REVISION',
            'pill_class' => 'badge-pill--danger',
            'text_class' => 'text-danger',
        ],
        $score >= 85.0 => [
            'label'      => 'EXCELLENT PASS',
            'pill_class' => 'badge-pill--success',
            'text_class' => 'text-success',
        ],
        $score >= 75.0 => [
            'label'      => 'PASS',
            'pill_class' => '',
            'text_class' => 'text-success',
        ],
        default        => [
            'label'      => 'MODERATE PASS',
            'pill_class' => 'badge-pill--warning',
            'text_class' => 'text-muted',
        ],
    };
}

/**
 * Compute safe LIMIT/OFFSET pagination metadata (DITM 2123 Lecture 12 Slide 14).
 */
function fimi_paginate(int $total_rows, int $per_page, int $requested_page): array
{
    $per_page = max(1, $per_page);
    $pages    = max(1, (int) ceil($total_rows / $per_page));
    $page     = max(1, min($pages, $requested_page));
    $offset   = ($page - 1) * $per_page;

    return [
        'total'    => $total_rows,
        'per_page' => $per_page,
        'pages'    => $pages,
        'page'     => $page,
        'offset'   => $offset,
    ];
}
