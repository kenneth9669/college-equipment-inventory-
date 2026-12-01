<?php
declare(strict_types=1);

/**
 * Shared Application Helpers
 *
 * File: includes/helpers.php
 * Centralizes HTML output escaping, SQL LIKE wildcard escaping,
 * Tabler UI badge/status mappings, derived availability rules,
 * structured location formatting, and administrator avatar initials.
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

if (!function_exists('deriveAvailabilityStatus')) {
    /**
     * Deterministically derives availability status from real inventory fields.
     * Matches `getAvailabilitySqlCase()` exactly.
     *
     * Statuses: Available | Low Stock | All Borrowed | Maintenance
     */
    function deriveAvailabilityStatus(string $conditionStatus, int $totalQty, int $availableQty): string
    {
        if ($conditionStatus === 'Needs Repair') {
            return 'Maintenance';
        }

        if ($availableQty <= 0) {
            return 'All Borrowed';
        }

        if ($availableQty < $totalQty && ($availableQty === 1 || ($availableQty * 3) <= $totalQty)) {
            return 'Low Stock';
        }

        return 'Available';
    }
}

if (!function_exists('getAvailabilitySqlCase')) {
    /**
     * Returns the SQL CASE expression computing derived availability status
     * for `equipment_records` (matches `deriveAvailabilityStatus()` 1-to-1).
     */
    function getAvailabilitySqlCase(string $alias = 'e'): string
    {
        if (!preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $alias)) {
            throw new InvalidArgumentException('Invalid SQL table alias.');
        }

        return "CASE
            WHEN {$alias}.condition_status = 'Needs Repair' THEN 'Maintenance'
            WHEN {$alias}.available_qty = 0 THEN 'All Borrowed'
            WHEN {$alias}.available_qty < {$alias}.total_qty AND ({$alias}.available_qty = 1 OR ({$alias}.available_qty * 3) <= {$alias}.total_qty) THEN 'Low Stock'
            ELSE 'Available'
        END";
    }
}

if (!function_exists('getAvailabilityBadgeClass')) {
    /**
     * Maps derived availability status to Tabler tinted badge classes.
     */
    function getAvailabilityBadgeClass(string $availabilityStatus): string
    {
        return match ($availabilityStatus) {
            'Available'    => 'bg-green-lt',
            'Low Stock'    => 'bg-orange-lt',
            'All Borrowed' => 'bg-purple-lt',
            'Maintenance'  => 'bg-red-lt',
            default        => 'bg-secondary-lt',
        };
    }
}

if (!function_exists('formatStructuredLocation')) {
    /**
     * Formats Building -> Room/Laboratory -> Cabinet/Storage cleanly.
     */
    function formatStructuredLocation(
        string $building,
        string $room,
        ?string $storageArea = null,
        string $separator = ' › '
    ): string {
        $b = trim($building);
        $r = trim($room);
        $s = trim((string) $storageArea);

        $parts = [];
        if ($b !== '') {
            $parts[] = $b;
        }
        if ($r !== '') {
            $parts[] = $r;
        }
        if ($s !== '') {
            $parts[] = $s;
        }

        return implode($separator, $parts);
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
