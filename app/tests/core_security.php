<?php
declare(strict_types=1);

/** Real HTTP/upload regression tests, with temporary files and a PDO double. No real bootstrap or DB. */
if (PHP_SAPI === 'cli-server') {
    $fixture = getenv('CORE_SECURITY_FIXTURE');
    $uri = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
    if ($uri === '/editors') {
        require $fixture . '/app/bootstrap/bootstrap.php';
        require_once APP_PATH . '/helpers/form_renderer.php';
        $count = 0;
        foreach (glob(APP_PATH . '/views/blocks/edit/*.php') as $editor) {
            $render = static function (string $file): string {
                global $pdo;
                $pageId = 1; $index = 0; $block = [];
                ob_start(); require $file; return ob_get_clean();
            };
            $html = $render($editor);
            $document = new DOMDocument();
            $previous = libxml_use_internal_errors(true);
            $document->loadHTML('<?xml encoding="UTF-8">' . $html);
            libxml_clear_errors(); libxml_use_internal_errors($previous);
            $xpath = new DOMXPath($document);
            foreach ($document->getElementsByTagName('form') as $form) {
                $tokens = $xpath->query('.//input[@name="_csrf"]', $form);
                if ($tokens->length !== 1 || $tokens->item(0)->getAttribute('value') !== str_repeat('a', 64)) {
                    http_response_code(500); exit('Token ausente: ' . basename($editor));
                }
                $count++;
            }
        }
        echo json_encode(['forms' => $count]);
        return;
    }
    if ($uri === '/probe') {
        require $fixture . '/app/bootstrap/bootstrap.php';
        require APP_PATH . '/helpers/auth.php';
        requireAdmin();
        csrf_verify();
        echo json_encode($_SESSION['core_user']);
        return;
    }
    $file = $fixture . $uri;
    if (!is_file($file) || !str_ends_with($file, '.php') || str_contains($uri, '..')) { http_response_code(404); return; }
    require $file;
    return;
}
if (PHP_SAPI !== 'cli') exit(1);
if (in_array('--apache', $argv, true) || in_array('--apache-https', $argv, true)) {
    $localHttps = in_array('--apache-https', $argv, true);
    foreach (['/projects/dca-spot/project.json', '/env/env.production.php', '/app/helpers/auth.php', '/storage/mail_error.log', '/web/assets/uploads/probe.php', '/web/assets/uploads/probe.php.png'] as $uri) {
        $curl = curl_init(($localHttps ? 'https://localhost' : 'http://127.0.0.1') . $uri);
        curl_setopt_array($curl, [CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => false, CURLOPT_TIMEOUT => 5]);
        // Only the loopback development certificate is self-signed. No external hosts are contacted.
        if ($localHttps) curl_setopt_array($curl, [CURLOPT_SSL_VERIFYPEER => false, CURLOPT_SSL_VERIFYHOST => 0]);
        curl_exec($curl);
        $status = (int)curl_getinfo($curl, CURLINFO_HTTP_CODE);
        curl_close($curl);
        if ($status !== 403) throw new RuntimeException('Bloqueio Apache falhou: ' . $uri . ' HTTP ' . $status);
    }
    echo "PASS: 6 bloqueios HTTP no Apache local; nenhuma rota PHP de negócio executada.\n";
    exit;
}

$source = dirname(__DIR__, 2);
$fixture = sys_get_temp_dir() . '/core-security-' . bin2hex(random_bytes(8));
mkdir($fixture, 0700);
$server = null;
$checks = 0;
$assert = static function (bool $ok, string $message) use (&$checks): void {
    if (!$ok) throw new RuntimeException($message);
    $checks++;
};
$actions = [
    'media/upload', 'media/delete', 'users/promote', 'users/toggle_status',
    'bases/toggle_protection', 'bases/base_clone_store', 'settings/save', 'profile/save',
    'pages/block_add', 'pages/block_delete', 'pages/block_update', 'pages/block_reorder',
    'pages/category_update', 'pages/delete', 'pages/store', 'pages/update',
    'pages/taxonomy_save', 'pages/taxonomy_update', 'pages/taxonomy_delete', 'pages/toggle_status',
];
try {
    $files = array_map(static fn($action) => 'app/actions/' . $action . '.php', $actions);
    array_push($files, 'web/projects/create.php', 'web/p.php', 'web/media.php', 'web/api/create-token.php', 'web/api/validate-token.php', 'web/api/mark-token-used.php');
    foreach ($files as $relative) {
        $target = $fixture . '/' . $relative;
        if (!is_dir(dirname($target))) mkdir(dirname($target), 0700, true);
        copy($source . '/' . $relative, $target);
    }
    mkdir($fixture . '/app/bootstrap', 0700, true);
    file_put_contents($fixture . '/app/bootstrap/bootstrap.php', '<?php require_once ' . var_export(__DIR__ . '/core_security_fixture.php', true) . ';');
    mkdir($fixture . '/storage/media/thumb', 0700, true);
    mkdir($fixture . '/web/assets/uploads', 0700, true);
    $socket = stream_socket_server('tcp://127.0.0.1:0', $errno, $error);
    if (!$socket) throw new RuntimeException('Não foi possível reservar uma porta local.');
    $address = stream_socket_get_name($socket, false);
    fclose($socket);
    $environment = array_merge(getenv(), ['CORE_SECURITY_FIXTURE' => $fixture, 'CORE_SECURITY_SOURCE' => $source]);
    $server = proc_open([PHP_BINARY, '-S', $address, __FILE__], [0 => ['pipe', 'r'], 1 => ['file', $fixture . '/server.log', 'a'], 2 => ['file', $fixture . '/server.log', 'a']], $pipes, $fixture, $environment);
    if (!is_resource($server)) throw new RuntimeException('Não foi possível iniciar o servidor isolado.');
    fclose($pipes[0]);
    for ($i = 0; $i < 50; $i++) {
        $connection = @stream_socket_client('tcp://' . $address, $errno, $error, 0.1);
        if ($connection) { fclose($connection); break; }
        usleep(100000);
    }
    $request = static function (string $uri, string $method = 'GET', array $data = [], array $headers = []) use ($address): array {
        $curl = curl_init('http://' . $address . $uri);
        $receivedHeaders = [];
        curl_setopt_array($curl, [CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => false, CURLOPT_TIMEOUT => 10, CURLOPT_CUSTOMREQUEST => $method, CURLOPT_HTTPHEADER => $headers,
            CURLOPT_HEADERFUNCTION => static function ($handle, string $line) use (&$receivedHeaders): int { $receivedHeaders[] = trim($line); return strlen($line); }]);
        if ($method === 'POST') {
            $multipart = (bool)array_filter($data, static fn($value) => $value instanceof CURLFile);
            $json = in_array('Content-Type: application/json', $headers, true);
            curl_setopt($curl, CURLOPT_POSTFIELDS, $multipart ? $data : ($json ? json_encode($data) : http_build_query($data)));
        }
        $body = curl_exec($curl);
        $status = (int)curl_getinfo($curl, CURLINFO_HTTP_CODE);
        $error = curl_error($curl);
        curl_close($curl);
        if ($body === false) throw new RuntimeException('Falha HTTP: ' . $error);
        return [$status, $body, $receivedHeaders];
    };
    $admin = ['X-Test-Role: ADMIN'];
    $token = str_repeat('a', 64);
    [$status, $body] = $request('/editors');
    $assert($status === 200 && (json_decode($body, true)['forms'] ?? 0) === 15, 'Editores de blocos perderam o token CSRF: ' . $body);
    foreach ($actions as $action) {
        $uri = '/app/actions/' . $action . '.php';
        $assert($request($uri)[0] === 302, 'Acesso anônimo não bloqueado: ' . $action);
        $assert($request($uri, 'GET', [], $admin)[0] === 405, 'GET mutável aceito: ' . $action);
        $assert($request($uri, 'POST', [], $admin)[0] === 419, 'POST sem CSRF aceito: ' . $action);
    }
    $assert($request('/probe', 'POST', ['_csrf' => ['invalid']], $admin)[0] === 419, 'CSRF malformado deve ser recusado sem erro PHP.');
    $assert($request('/probe', 'POST', ['_csrf' => $token], ['X-Test-Role: USER'])[0] === 403, 'USER ganhou acesso administrativo.');
    $assert($request('/probe', 'POST', ['_csrf' => $token], ['X-Test-Role: ADMIN', 'X-Test-Db-Role: USER'])[0] === 403, 'Papel antigo da sessão prevaleceu.');
    $assert($request('/probe', 'POST', ['_csrf' => $token], ['X-Test-Role: ADMIN', 'X-Test-Active: 0'])[0] === 302, 'Usuário bloqueado manteve acesso.');
    $assert($request('/probe', 'POST', ['_csrf' => $token], ['X-Test-Role: ADMIN', 'X-Test-Idle: 8000'])[0] === 302, 'Sessão ociosa manteve acesso.');
    foreach (['ADMIN', 'SUPER_ADMIN'] as $role) {
        [$status, $body] = $request('/probe', 'POST', ['_csrf' => $token], ['X-Test-Role: ' . $role]);
        $assert($status === 200 && !str_contains($body, 'password'), 'Sessão válida inválida ou contendo hash.');
    }
    $assert($request('/probe', 'POST', [], ['X-Test-Role: ADMIN', 'X-CSRF-Token: ' . $token])[0] === 200, 'CSRF por header não aceito.');
    $assert(!is_file($fixture . '/mutations.log'), 'Um controle de segurança permitiu escrita antes de validar o acesso.');
    $assert($request('/web/api/create-token.php')[0] === 405, 'Emissão de token aceita GET.');
    $assert($request('/web/api/create-token.php', 'POST')[0] === 403, 'Emissão de token sem chave aceita.');
    $assert($request('/web/api/create-token.php', 'POST', ['project_id' => 1, 'email' => 'other@example.invalid', 'purpose' => 'access'], ['Content-Type: application/json', 'X-API-KEY: fixture-key'])[0] === 403, 'API emitiu primeiro acesso para terceiro.');
    $assert($request('/web/api/create-token.php', 'POST', ['project_id' => 1, 'email' => 'other@example.invalid', 'purpose' => 'reset'], ['Content-Type: application/json', 'X-API-KEY: fixture-key'])[0] === 403, 'API emitiu recuperação sem usuário cadastrado.');
    foreach (['validate-token', 'mark-token-used'] as $endpoint) {
        $assert($request('/web/api/' . $endpoint . '.php')[0] === 405, 'API de token aceita GET.');
        $assert($request('/web/api/' . $endpoint . '.php', 'POST', ['token' => ['bad']])[0] === 400, 'API aceitou token malformado.');
    }
    $assert(!is_file($fixture . '/mutations.log'), 'API de token gravou antes de autorizar o destinatário.');
    $assert($request('/web/projects/create.php?lead_id=1')[0] === 404, 'Lead acessível sem token.');
    $assert($request('/web/projects/create.php?token[]=bad')[0] === 404, 'Token malformado não tratado.');
    $assert($request('/web/p.php?slug=draft&preview=1')[0] === 302, 'Preview de rascunho público.');

    $png = $fixture . '/image.png';
    $image = imagecreatetruecolor(4, 4);
    imagepng($image, $png);
    imagedestroy($image);
    $html = $fixture . '/payload.png';
    file_put_contents($html, '<!doctype html><script>alert(1)</script>');
    foreach ([[$png, 'logo.php', 'image/png'], [$html, 'logo.png', 'image/png']] as [$file, $name, $type]) {
        $request('/app/actions/settings/save.php', 'POST', ['_csrf' => $token, 'app_name' => 'Fixture', 'app_logo' => new CURLFile($file, $type, $name)], $admin);
        $assert(count(glob($fixture . '/web/assets/uploads/*') ?: []) === 0, 'Upload inválido foi armazenado nas configurações.');
        $request('/app/actions/media/upload.php', 'POST', ['_csrf' => $token, 'image' => new CURLFile($file, $type, $name)], $admin);
        $assert(count(glob($fixture . '/storage/media/*.*') ?: []) === 0, 'Mídia inválida foi armazenada.');
    }
    $status = $request('/app/actions/media/upload.php', 'POST', ['_csrf' => $token, 'image' => new CURLFile($png, 'application/octet-stream', 'valid.png')], $admin)[0];
    $stored = glob($fixture . '/storage/media/*.png') ?: [];
    $assert($status === 302 && count($stored) === 1, 'Upload PNG legítimo falhou.');
    $served = $request('/web/media.php?id=1', 'GET', [], ['X-Test-File: ' . basename($stored[0])]);
    $assert($served[0] === 200, 'Imagem legítima não foi servida.');
    $assert(in_array('X-Content-Type-Options: nosniff', $served[2], true), 'Mídia sem proteção contra MIME sniffing.');
    copy($html, $fixture . '/storage/media/invalid.png');
    $assert($request('/web/media.php?id=1', 'GET', [], ['X-Test-File: invalid.png'])[0] === 404, 'HTML foi servido como mídia.');
    $status = $request('/app/actions/settings/save.php', 'POST', ['_csrf' => $token, 'app_name' => 'Fixture', 'app_logo' => new CURLFile($png, 'application/octet-stream', 'valid.png')], $admin)[0];
    $assert($status === 302 && count(glob($fixture . '/web/assets/uploads/*.png') ?: []) === 1, 'Logo legítima falhou.');
    $beforeWrites = (string)file_get_contents($fixture . '/mutations.log');
    $request('/app/actions/profile/save.php', 'POST', ['_csrf' => $token, 'name' => 'Updated', 'email' => 'fixture@example.invalid', 'new_password' => 'new-password', 'confirm_password' => 'new-password', 'current_password' => 'wrong'], $admin);
    $assert(file_get_contents($fixture . '/mutations.log') === $beforeWrites, 'Perfil gravou dados antes de validar a senha atual.');

    require $source . '/app/helpers/login_limiter.php';
    for ($i = 0; $i < 3; $i++) $assert(coreReserveLoginAttempt($fixture . '/limiter', '127.0.0.1', 1000, 3, 60) === 0, 'Tentativa legítima bloqueada.');
    $assert(coreReserveLoginAttempt($fixture . '/limiter', '127.0.0.1', 1001, 3, 60) === 59, 'Limite de tentativas não aplicado.');
    $assert(coreReserveLoginAttempt($fixture . '/limiter', '127.0.0.2', 1001, 3, 60) === 0, 'Outro endereço foi bloqueado indevidamente.');
    $assert(coreReserveLoginAttempt($fixture . '/limiter', '127.0.0.1', 1060, 3, 60) === 0, 'Janela expirada não liberada.');

    require $source . '/app/helpers/environment.php';
    $originalEnvironment = getenv('CORE_ENV');
    putenv('CORE_ENV');
    unset($_SERVER['CORE_ENV']);
    $_SERVER['HTTP_HOST'] = 'localhost.attacker.invalid';
    $config = ['app_url' => 'https://production.example.invalid'];
    $assert(coreEnvironment() === 'production', 'Host da requisição desbloqueou o laboratório.');
    $config = ['app_url' => 'http://localhost:8000'];
    $assert(coreEnvironment() === 'local', 'Ambiente local canônico não reconhecido.');
    $config = [];
    $assert(coreEnvironment() === 'production', 'Ambiente sem configuração deve falhar fechado.');
    if ($originalEnvironment !== false) putenv('CORE_ENV=' . $originalEnvironment);
    require $source . '/app/helpers/image_upload.php';
    $assert(coreInspectImageFile($png) === 'png', 'PNG válido recusado.');
    foreach (['jpg', 'webp'] as $extension) {
        $image = imagecreatetruecolor(4, 4);
        $file = $fixture . '/valid.' . $extension;
        $extension === 'jpg' ? imagejpeg($image, $file) : imagewebp($image, $file);
        imagedestroy($image);
        $assert(coreInspectImageFile($file) === $extension, 'Imagem legítima recusada: ' . $extension);
    }
    $icon = $fixture . '/valid.ico';
    $bytes = file_get_contents($png);
    file_put_contents($icon, pack('vvv', 0, 1, 1) . pack('CCCCvvVV', 4, 4, 0, 0, 1, 32, strlen($bytes), 22) . $bytes);
    $assert(coreInspectImageFile($icon, true) === 'ico', 'Favicon ICO válido recusado.');
    $large = $fixture . '/large.png';
    $handle = fopen($large, 'wb'); ftruncate($handle, 10 * 1024 * 1024 + 1); fclose($handle);
    foreach ([$html, $large] as $invalid) {
        $rejected = false;
        try { coreInspectImageFile($invalid); } catch (InvalidArgumentException $e) { $rejected = true; }
        $assert($rejected, 'Conteúdo inválido ou acima do limite foi aceito.');
    }
    require $source . '/app/helpers/project_token_recipient.php';
    $project = ['slug' => 'fixture', 'path' => '/projects/fixture', 'status' => 'active', 'owner_email' => 'owner@example.invalid'];
    $assert(coreProjectTokenRecipient($project, 'OWNER@example.invalid', 'access', $fixture), 'Primeiro acesso do proprietário bloqueado.');
    $assert(!coreProjectTokenRecipient($project, 'other@example.invalid', 'access', $fixture), 'Primeiro acesso emitido para outro e-mail.');
    $assert(!coreProjectTokenRecipient($project + [], 'other@example.invalid', 'reset', $fixture), 'Reset emitido sem cadastro de projeto.');
    $assert(!coreProjectTokenRecipient(array_replace($project, ['status' => 'blocked']), 'owner@example.invalid', 'reset', $fixture), 'Projeto bloqueado recebeu token.');
    $assert(!coreProjectTokenRecipient(array_replace($project, ['slug' => '../fixture']), 'owner@example.invalid', 'access', $fixture), 'Caminho inválido aceito na emissão de token.');
    mkdir($fixture . '/fixture/app/config', 0700, true);
    file_put_contents($fixture . '/fixture/app/config/database.php', '<?php return ["host"=>"unused","name"=>"fixture","user"=>"unused","pass"=>"unused"];');
    $recipientDatabase = new class extends PDO {
        public bool $exists = false;
        public function __construct() {}
        public function prepare(string $query, array $options = []): PDOStatement|false {
            return new class($this->exists) extends PDOStatement {
                public function __construct(private bool $exists) {}
                public function execute(?array $params = null): bool { return true; }
                public function fetchColumn(int $column = 0): mixed { return $this->exists ? 2 : false; }
            };
        }
    };
    $connect = static fn($database) => $recipientDatabase;
    $assert(!coreProjectTokenRecipient($project, 'other@example.invalid', 'reset', $fixture, $connect), 'Reset emitido para usuário inexistente.');
    $recipientDatabase->exists = true;
    $assert(coreProjectTokenRecipient($project, 'existing@example.invalid', 'reset', $fixture, $connect), 'Reset de usuário cadastrado bloqueado.');
    echo "PASS: {$checks} verificações; HTTP, uploads reais, autenticação, revogação, CSRF, limites e ambiente. Nenhum banco real acessado.\n";
} finally {
    if (is_resource($server)) { proc_terminate($server); proc_close($server); }
    $remove = static function (string $directory) use (&$remove): void {
        foreach (scandir($directory) ?: [] as $item) {
            if ($item === '.' || $item === '..') continue;
            $file = $directory . '/' . $item;
            if (is_dir($file) && !is_link($file)) $remove($file); else unlink($file);
        }
        rmdir($directory);
    };
    $remove($fixture);
}
