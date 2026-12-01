<?php
declare(strict_types=1);

/**
 * Shared Application Helpers
 *
 * File: includes/helpers.php
 * Centralizes HTML output escaping, SQL LIKE wildcard escaping,
 * and UI badge mapping used across multiple pages.
 */

if (PHP_SAPI !== 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    http_response_code(403);
    exit('Forbidden');
}

if (!function_exists('e')) {
    /**
     * Escapes a string safely for HTML output.
     */
    function e(?string $value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
    }
}

if (!function_exists('getConditionBadgeClass')) {
    /**
     * Maps equipment condition_status values to Bootstrap 5 badge classes.
     */
    function getConditionBadgeClass(string $condition): string
    {
        return match ($condition) {
            'Good'         => 'bg-success-subtle text-success border border-success-subtle',
            'Fair'         => 'bg-warning-subtle text-warning-emphasis border border-warning-subtle',
            'Needs Repair' => 'bg-danger-subtle text-danger border border-danger-subtle',
            default        => 'bg-secondary-subtle text-secondary',
        };
    }
}

if (!function_exists('escapeLikePattern')) {
    /**
     * Escapes SQL LIKE special characters (!, %, _) for safe literal matching.
     */
    function escapeLikePattern(string $value, string $escapeChar = '!'): string
    {
        return strtr($value, [
            $escapeChar => $escapeChar . $escapeChar,
            '%'         => $escapeChar . '%',
            '_'         => $escapeChar . '_',
        ]);
    }
}
