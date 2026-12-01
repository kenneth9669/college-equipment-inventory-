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

if (!function_exists('getRoleBadgeClass')) {
    /**
     * Maps user role values to Tabler tinted badge classes.
     */
    function getRoleBadgeClass(string $role): string
    {
        return match ($role) {
            'Administrator' => 'bg-blue-lt',
            'Staff'         => 'bg-purple-lt',
            'Student'       => 'bg-green-lt',
            default         => 'bg-secondary-lt',
        };
    }
}

if (!function_exists('deriveBorrowingDisplayStatus')) {
    /**
     * Computes effective borrowing status dynamically from database fields,
     * surfacing `Overdue` automatically when released/partially-returned items
     * have outstanding units past `expected_return_date`.
     */
    function deriveBorrowingDisplayStatus(
        string $dbStatus,
        string $expectedReturnDate,
        int $releasedQty,
        int $totalReturnedQty,
        ?string $todayYmd = null
    ): string {
        $today = $todayYmd ?? date('Y-m-d');
        $outstanding = max(0, $releasedQty - $totalReturnedQty);

        if (
            in_array($dbStatus, ['Released', 'Partially Returned'], true)
            && $outstanding > 0
            && $expectedReturnDate !== ''
            && $expectedReturnDate < $today
        ) {
            return 'Overdue';
        }

        return $dbStatus;
    }
}

if (!function_exists('getBorrowingStatusSqlCase')) {
    /**
     * Returns SQL CASE expression matching `deriveBorrowingDisplayStatus()` 1-to-1.
     */
    function getBorrowingStatusSqlCase(string $alias = 'br'): string
    {
        if (!preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $alias)) {
            throw new InvalidArgumentException('Invalid SQL table alias.');
        }

        return "CASE
            WHEN {$alias}.status IN ('Released', 'Partially Returned')
                 AND ({$alias}.released_qty - ({$alias}.returned_good_qty + {$alias}.returned_damaged_qty + {$alias}.returned_incomplete_qty)) > 0
                 AND {$alias}.expected_return_date < CURDATE()
            THEN 'Overdue'
            ELSE {$alias}.status
        END";
    }
}

if (!function_exists('getBorrowingStatusBadgeClass')) {
    /**
     * Maps borrowing statuses (including derived `Overdue`) to Tabler tinted badges.
     */
    function getBorrowingStatusBadgeClass(string $status): string
    {
        return match ($status) {
            'Pending'            => 'bg-yellow-lt',
            'Approved'           => 'bg-azure-lt',
            'Rejected'           => 'bg-red-lt',
            'Released'           => 'bg-blue-lt',
            'Partially Returned' => 'bg-orange-lt',
            'Returned'           => 'bg-green-lt',
            'Cancelled'          => 'bg-secondary-lt',
            'Overdue'            => 'bg-red-lt',
            default              => 'bg-secondary-lt',
        };
    }
}

if (!function_exists('getReturnConditionBadgeClass')) {
    /**
     * Maps return condition values (`Good`, `Damaged`, `Incomplete`) to Tabler badges.
     */
    function getReturnConditionBadgeClass(string $condition): string
    {
        return match ($condition) {
            'Good'       => 'bg-green-lt',
            'Damaged'    => 'bg-red-lt',
            'Incomplete' => 'bg-orange-lt',
            default      => 'bg-secondary-lt',
        };
    }
}

if (!function_exists('generateBorrowingReference')) {
    /**
     * Generates a unique borrowing reference code (e.g., BRW-20261202-A4F91C).
     */
    function generateBorrowingReference(PDO $pdo): string
    {
        $datePrefix = date('Ymd');
        $checkStmt = $pdo->prepare('SELECT id FROM borrowing_requests WHERE reference_no = :ref LIMIT 1');

        for ($attempt = 0; $attempt < 10; $attempt++) {
            $suffix = strtoupper(bin2hex(random_bytes(3)));
            $candidate = "BRW-{$datePrefix}-{$suffix}";
            $checkStmt->execute([':ref' => $candidate]);
            if (!$checkStmt->fetch()) {
                return $candidate;
            }
        }

        return 'BRW-' . $datePrefix . '-' . strtoupper(bin2hex(random_bytes(4)));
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

if (!function_exists('getMaintenanceStatusBadgeClass')) {
    /**
     * Maps maintenance status (`Open`, `In Progress`, `Resolved`) to Tabler badges.
     */
    function getMaintenanceStatusBadgeClass(string $status): string
    {
        return match ($status) {
            'Open'        => 'bg-red-lt',
            'In Progress' => 'bg-yellow-lt',
            'Resolved'    => 'bg-green-lt',
            default       => 'bg-secondary-lt',
        };
    }
}

if (!function_exists('getMaintenanceSourceBadgeClass')) {
    /**
     * Maps maintenance source to Tabler badges.
     */
    function getMaintenanceSourceBadgeClass(string $source): string
    {
        return match ($source) {
            'Damaged Return'    => 'bg-red-lt',
            'Incomplete Return' => 'bg-orange-lt',
            'Manual Inspection' => 'bg-azure-lt',
            default             => 'bg-secondary-lt',
        };
    }
}
