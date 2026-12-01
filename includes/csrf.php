<?php
declare(strict_types=1);

/**
 * CSRF (Cross-Site Request Forgery) Protection Helpers
 *
 * File: includes/csrf.php
 * Generates and verifies secret session tokens so HTML forms only accept
 * legitimate requests submitted from our own application.
 */

require_once __DIR__ . '/auth.php';

if (PHP_SAPI !== 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    http_response_code(403);
    exit('Forbidden');
}

/**
 * Generates a new cryptographically secure CSRF token and saves it in the session.
 */
function generateCsrfToken(): string
{
    startSecureSession();

    $token = bin2hex(random_bytes(32));
    $_SESSION['csrf_token'] = $token;

    return $token;
}

/**
 * Returns the current session CSRF token, or generates one if none exists yet.
 */
function getCsrfToken(): string
{
    startSecureSession();

    if (empty($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token'])) {
        return generateCsrfToken();
    }

    return $_SESSION['csrf_token'];
}

/**
 * Returns a hidden HTML <input> field containing the escaped CSRF token.
 * Echo this inside every <form method="POST"> tag.
 */
function csrfField(): string
{
    $escapedToken = htmlspecialchars(getCsrfToken(), ENT_QUOTES, 'UTF-8');

    return '<input type="hidden" name="csrf_token" value="' . $escapedToken . '">';
}

/**
 * Validates a submitted CSRF token against the token stored in the session.
 * Uses hash_equals() to prevent timing attacks.
 */
function verifyCsrfToken(?string $token = null): bool
{
    startSecureSession();

    $submittedToken = $token;
    if ($submittedToken === null) {
        $submittedToken = isset($_POST['csrf_token']) && is_string($_POST['csrf_token'])
            ? $_POST['csrf_token']
            : '';
    }

    if (
        $submittedToken === '' ||
        empty($_SESSION['csrf_token']) ||
        !is_string($_SESSION['csrf_token'])
    ) {
        return false;
    }

    return hash_equals($_SESSION['csrf_token'], $submittedToken);
}

/**
 * Stops execution with HTTP 403 Forbidden if the CSRF token is missing or invalid.
 */
function requireValidCsrfToken(): void
{
    if (!verifyCsrfToken()) {
        http_response_code(403);
        exit('Security check failed: Invalid or missing CSRF token. Please go back, refresh the page, and try again.');
    }
}
