<?php
declare(strict_types=1);

function csrf_token(): string
{
    if (!is_string($_SESSION['_csrf'] ?? null) || !preg_match('/^[a-f0-9]{64}$/D', $_SESSION['_csrf'])) {
        $_SESSION['_csrf'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['_csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="_csrf" value="' . csrf_token() . '">';
}

function csrf_verify(): void
{
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        header('Allow: POST');
        http_response_code(405);
        exit('Método não permitido.');
    }
    $expected = $_SESSION['_csrf'] ?? null;
    $provided = $_POST['_csrf'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? null;
    if (!is_string($expected) || $expected === '' || !is_string($provided)
        || !hash_equals($expected, $provided)) {
        http_response_code(419);
        die('CSRF token inválido.');
    }
}
