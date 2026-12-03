<?php
/**
 * SILONG - includes/csrf.php
 * CSRF protection (Security Feature 08): every POST form carries a secret
 * token that only our own pages know. A forged form from another website
 * cannot include it, so the server rejects the request.
 */
function csrfToken(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function csrfField(): string
{
    return '<input type="hidden" name="csrf_token" value="' . e(csrfToken()) . '">';
}

/** Call at the top of every script that handles a POST. */
function verifyCsrf(): void
{
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        return;
    }
    $token = $_POST['csrf_token'] ?? '';
    if (!is_string($token) || !hash_equals(csrfToken(), $token)) {
        logAudit('CSRF Validation Failure', 'Security', 'A form was submitted with a missing or invalid security token: ' . requestPath());
        createAlert('CSRF Validation Failure', 'low', 'A form was submitted with an invalid security token (' . requestPath() . ')', currentUser()['id'] ?? null, 10);
        if (countRecentAudit('CSRF Validation Failure', 10) >= 3) {
            createAlert('Repeated CSRF Failures', 'medium', 'Three or more invalid security tokens from the same address within 10 minutes', currentUser()['id'] ?? null, 10);
        }
        showErrorPage(403, 'Security check failed', 'Your form could not be verified. Please go back, refresh the page and try again.');
    }
}
