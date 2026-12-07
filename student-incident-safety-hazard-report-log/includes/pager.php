<?php
/**
 * Modern pagination control: « 1 2 3 … 9 »
 * $url receives a page number and returns the link for it. Disabled/active states are real elements
 * (span for disabled, aria-current for the active page) so they are announced correctly by screen readers.
 */
declare(strict_types=1);

function render_pager(int $page, int $pages, callable $url, string $extraClass = ''): string
{
    $page  = max(1, min($page, max(1, $pages)));
    $pages = max(1, $pages);

    // Page numbers to show: first, last, and a window of two either side of the current page.
    $show = [];
    for ($i = 1; $i <= $pages; $i++) {
        if ($i === 1 || $i === $pages || abs($i - $page) <= 2) {
            $show[] = $i;
        }
    }

    $btn = function (string $inner, ?int $target, string $label, string $cls = '') use ($url): string {
        if ($target === null) {
            return '<span class="pg ' . $cls . ' is-disabled" aria-disabled="true" aria-label="' . e($label) . '">' . $inner . '</span>';
        }
        return '<a class="pg ' . $cls . '" href="' . e($url($target)) . '" aria-label="' . e($label) . '" title="' . e($label) . '">' . $inner . '</a>';
    };

    $h  = '<nav class="pager ' . e($extraClass) . '" aria-label="Pagination">';
    $h .= $btn('<i class="bi bi-chevron-double-left"></i>', $page > 1 ? $page - 1 : null, 'Previous page', 'pg-arrow');
    $prev = 0;
    foreach ($show as $i) {
        if ($i - $prev > 1) {
            $h .= '<span class="pg-gap" aria-hidden="true">…</span>';
        }
        if ($i === $page) {
            $h .= '<span class="pg is-active" aria-current="page" aria-label="Page ' . $i . ', current page">' . $i . '</span>';
        } else {
            $h .= '<a class="pg" href="' . e($url($i)) . '" aria-label="Go to page ' . $i . '">' . $i . '</a>';
        }
        $prev = $i;
    }
    $h .= $btn('<i class="bi bi-chevron-double-right"></i>', $page < $pages ? $page + 1 : null, 'Next page', 'pg-arrow');
    return $h . '</nav>';
}
