<?php
declare(strict_types=1);
require __DIR__ . '/../../app/bootstrap/bootstrap.php';
header('Content-Type: application/json');
header('Cache-Control: no-store');
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    http_response_code(405);
    exit(json_encode(['error' => 'Método não permitido']));
}

/* =========================
   VALIDAR API KEY
========================= */

$apiKey = $_SERVER['HTTP_X_API_KEY'] ?? '';

if (!is_string($apiKey) || $apiKey === '' || strlen($apiKey)>256) {
    http_response_code(403);
    echo json_encode(['error' => 'Acesso negado']);
    exit;
}

/* =========================
   VALIDAR INPUT
========================= */

$input = json_decode(file_get_contents('php://input'), true);

if (!is_array($input)) {
    http_response_code(400);
    echo json_encode(['error' => 'JSON inválido']);
    exit;
}

$email     = is_string($input['email'] ?? null) ? trim($input['email']) : '';
$projectId = (int)filter_var($input['project_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$requestedPurpose = $input['purpose'] ?? $input['mode'] ?? 'reset';
$purpose = is_string($requestedPurpose) ? strtolower(trim($requestedPurpose)) : 'reset';

if (!$email || $projectId <= 0 || strlen($email) > 150 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    http_response_code(400);
    echo json_encode(['error' => 'Dados inválidos']);
    exit;
}
require_once APP_PATH.'/services/projects/ProjectApiCredentials.php';
try {
    $legacy=is_string($config['api_key']??null)?$config['api_key']:'';
    $authorized=(new ProjectApiCredentials($pdo))->authorize($projectId,$apiKey,$legacy);
}catch(Throwable $e){http_response_code(503);exit(json_encode(['error'=>'Verificação de acesso indisponível']));}
if(!$authorized){http_response_code(403);exit(json_encode(['error'=>'Acesso negado']));}

if (!in_array($purpose, ['access', 'reset'], true)) {
    $purpose = 'reset';
}

$stmt = $pdo->prepare('SELECT id, name, slug, path, status, owner_email FROM projects WHERE id = ? LIMIT 1');
$stmt->execute([$projectId]);
$project = $stmt->fetch(PDO::FETCH_ASSOC);
require_once APP_PATH . '/helpers/project_token_recipient.php';
try {
    $allowed = $project && coreProjectTokenRecipient($project, $email, $purpose, PROJECTS_PATH);
} catch (Throwable $e) {
    http_response_code(503);
    exit(json_encode(['error' => 'Não foi possível verificar o acesso ao projeto']));
}
if (!$allowed) {
    http_response_code(403);
    exit(json_encode(['error' => 'Acesso não disponível para este cadastro']));
}

/* =========================
   GERAR TOKEN
========================= */

$token   = bin2hex(random_bytes(32));
$ttlSeconds = $purpose === 'access' ? 86400 : 3600;
$expires = date('Y-m-d H:i:s', time() + $ttlSeconds);

/* Invalidar tokens antigos */

$stmt = $pdo->prepare("
    UPDATE project_access_tokens
    SET used = 1
    WHERE project_id = :project_id
    AND email = :email
");

$stmt->execute([
    'project_id' => $projectId,
    'email'      => $email
]);

/* Inserir novo token */

$stmt = $pdo->prepare("
    INSERT INTO project_access_tokens
    (project_id, email, token, expires_at, used, created_at)
    VALUES
    (:project_id, :email, :token, :expires_at, 0, NOW())
");

$stmt->execute([
    'project_id' => $projectId,
    'email'      => $email,
    'token'      => $token,
    'expires_at' => $expires
]);

/* Montar link */

$baseUrl = rtrim((string)($config['app_url'] ?? ''), '/');
if ($baseUrl === '') {
    http_response_code(500);
    echo json_encode(['error' => 'URL do sistema não configurada']);
    exit;
}

$resetLink = $baseUrl . '/' . ltrim((string)$project['path'], '/') . '/web/create-password.php?token=' . rawurlencode($token);

/* =========================
   ENVIAR EMAIL
========================= */

$safeLink = htmlspecialchars($resetLink, ENT_QUOTES, 'UTF-8');
$projectName = htmlspecialchars((string)($project['name'] ?? 'seu projeto'), ENT_QUOTES, 'UTF-8');
$expiresText = $purpose === 'access' ? '24 horas' : '1 hora';

if ($purpose === 'access') {
    $subject = 'Acesso ao seu projeto';
    $heading = 'Acesso ao seu projeto';
    $intro = "Seu projeto <strong>{$projectName}</strong> foi criado. Clique abaixo para criar sua senha e acessar o painel.";
    $button = 'Criar senha';
} else {
    $subject = 'Recuperação de senha';
    $heading = 'Recuperação de senha';
    $intro = "Recebemos uma solicitação para redefinir a senha do projeto <strong>{$projectName}</strong>.";
    $button = 'Redefinir senha';
}

$html = "
<h2>{$heading}</h2>
<p>{$intro}</p>
<p>
    <a href='{$safeLink}'
       style='background:#2563eb;color:#fff;padding:10px 20px;
              text-decoration:none;border-radius:6px;'>
        {$button}
    </a>
</p>
<p>Este link expira em {$expiresText}.</p>
<p>Se o botão não abrir, copie este link:</p>
<p>{$safeLink}</p>
";

$result = MailService::send(
    $email,
    $subject,
    $html
);

if (!$result) {
    error_log("Falha ao enviar email {$purpose} para {$email} no projeto {$projectId}");
}

echo json_encode([
    'success' => true,
    'mail_sent' => (bool)$result,
    'purpose' => $purpose,
]);
