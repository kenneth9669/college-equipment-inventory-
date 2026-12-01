<?php
declare(strict_types=1);

/**
 * Shared Application Helpers
 *
 * File: includes/helpers.php
 * Centralizes HTML output escaping, SQL LIKE wildcard escaping,
 * Tabler UI badge/status mappings, and administrator avatar initials.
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
     * Maps equipment condition_status values to Tabler tinted badge classes.
     */
    function getConditionBadgeClass(string $condition): string
    {
        return match ($condition) {
            'Good'         => 'bg-green-lt',
            'Fair'         => 'bg-yellow-lt',
            'Needs Repair' => 'bg-red-lt',
            default        => 'bg-secondary-lt',
        };
    }
}

if (!function_exists('getConditionIconClass')) {
    /**
     * Maps equipment condition_status values to Tabler icon classes.
     */
    function getConditionIconClass(string $condition): string
    {
        return match ($condition) {
            'Good'         => 'ti-circle-check',
            'Fair'         => 'ti-alert-circle',
            'Needs Repair' => 'ti-tool',
            default        => 'ti-help-circle',
        };
    }
}

if (!function_exists('getAdminInitials')) {
    /**
     * Computes 1-2 uppercase initials from an administrator's display name.
     */
    function getAdminInitials(string $displayName): string
    {
        $trimmed = trim($displayName);
        if ($trimmed === '') {
            return 'AD';
        }

        $parts = preg_split('/\s+/', $trimmed) ?: [];
        if (count($parts) >= 2) {
            $first = mb_substr($parts[0], 0, 1);
            $last = mb_substr($parts[count($parts) - 1], 0, 1);
            return mb_strtoupper($first . $last);
        }

        return mb_strtoupper(mb_substr($trimmed, 0, 2));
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
