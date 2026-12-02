<?php
require __DIR__ . '/../../app/bootstrap/bootstrap.php';
header('Content-Type: application/json');
header('Cache-Control: no-store');
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    http_response_code(405);
    exit(json_encode(['success' => false]));
}

$token = $_POST['token'] ?? '';
if (!is_string($token) || !preg_match('/^[a-f0-9]{64}$/D', $token)) {
    http_response_code(400);
    exit(json_encode(['success' => false]));
}

$pdo->prepare("
    UPDATE project_access_tokens
    SET used = 1
    WHERE token = :token AND used = 0 AND expires_at >= NOW()
")->execute(['token' => $token]);

echo json_encode(['success' => true]);
