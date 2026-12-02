<?php
require __DIR__ . '/../../app/bootstrap/bootstrap.php';
header('Content-Type: application/json');
header('Cache-Control: no-store');
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    http_response_code(405);
    exit(json_encode(['valid' => false]));
}

$token = $_POST['token'] ?? '';

if (!is_string($token) || !preg_match('/^[a-f0-9]{64}$/D', $token)) {
    http_response_code(400);
    exit;
}

$stmt = $pdo->prepare("
    SELECT t.project_id, t.email FROM project_access_tokens t
    INNER JOIN projects p ON p.id = t.project_id
    WHERE t.token = :token
    AND t.used = 0
    AND t.expires_at >= NOW()
    AND p.status = 'active'
");
$stmt->execute(['token' => $token]);

$access = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$access) {
    echo json_encode(['valid' => false]);
    exit;
}

echo json_encode([
    'valid' => true,
    'project_id' => $access['project_id'],
    'email' => $access['email']
]);
