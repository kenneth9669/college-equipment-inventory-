<?php

/**
 * Activity Logging / Audit Trail Helper
 *
 * Records accountability events into `activity_logs` without storing passwords,
 * password hashes, session IDs, or CSRF tokens.
 */

if (PHP_SAPI !== 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    http_response_code(403);
    exit('Forbidden');
}

if (!function_exists('logActivity')) {
    /**
     * Inserts a concise accountability entry into `activity_logs`.
     */
    function logActivity(
        PDO $pdo,
        string $action,
        string $entityType,
        ?int $entityId,
        string $details,
        ?int $actorId = null,
        ?string $actorUsername = null,
        ?string $actorRole = null
    ): void {
        try {
            $resolvedActorId = $actorId;
            if ($resolvedActorId === null && isset($_SESSION['admin_id']) && (int) $_SESSION['admin_id'] > 0) {
                $resolvedActorId = (int) $_SESSION['admin_id'];
            }

            $resolvedUsername = trim((string) ($actorUsername ?? ($_SESSION['admin_username'] ?? 'system')));
            if ($resolvedUsername === '') {
                $resolvedUsername = 'system';
            }

            $resolvedRole = trim((string) ($actorRole ?? ($_SESSION['user_role'] ?? '')));
            $ipAddress = isset($_SERVER['REMOTE_ADDR']) ? mb_substr(trim((string) $_SERVER['REMOTE_ADDR']), 0, 45) : null;
            if ($ipAddress === '') {
                $ipAddress = null;
            }

            $stmt = $pdo->prepare(
                'INSERT INTO activity_logs
                    (actor_id, actor_username, actor_role, action, entity_type, entity_id, details, ip_address)
                 VALUES
                    (:actor_id, :actor_username, :actor_role, :action, :entity_type, :entity_id, :details, :ip_address)'
            );
            $stmt->execute([
                ':actor_id'       => $resolvedActorId,
                ':actor_username' => mb_substr($resolvedUsername, 0, 50),
                ':actor_role'     => mb_substr($resolvedRole, 0, 30),
                ':action'         => mb_substr(trim($action), 0, 80),
                ':entity_type'    => mb_substr(trim($entityType), 0, 50),
                ':entity_id'      => $entityId,
                ':details'        => mb_substr(trim($details), 0, 500),
                ':ip_address'     => $ipAddress,
            ]);
        } catch (Throwable $e) {
            error_log('Activity log insert failed: ' . $e->getMessage());
        }
    }
}
