<?php
declare(strict_types=1);

require __DIR__ . '/../app/bootstrap/project_bootstrap.php';
require PROJECT_PATH . '/modules/landing_page/web/admin/landing_page/helpers.php';

landingPageEnsureSchema($pdo);
if ($_SERVER['REQUEST_METHOD'] !== 'POST') { http_response_code(405); exit; }
if (isset($_POST['_csrf']) && !is_string($_POST['_csrf'])) { http_response_code(403); exit('CSRF invalido.'); }
csrf_verify();

$pageId = (int)filter_var($_POST['page_id'] ?? 0, FILTER_VALIDATE_INT);
$slug = landingPageSlug(is_string($_POST['slug'] ?? null) ? $_POST['slug'] : '');
$message = is_string($_POST['message'] ?? null) ? trim($_POST['message']) : '';

if ($pageId <= 0) {
    redirect(PROJECT_URL . '/landing_page.php?slug=' . urlencode($slug));
}

$stmt = $pdo->prepare("SELECT id, slug, action_type, destination_url, whatsapp, lead_fields_json FROM landing_page_pages WHERE id = ? AND status = 'published' LIMIT 1");
$stmt->execute([$pageId]);
$page = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$page) {
    redirect(PROJECT_URL . '/landing_page.php?slug=' . urlencode($slug));
}

$slug = (string)$page['slug'];

$funnelPath = PROJECT_PATH . '/modules/funil_afiliados/src/funil.php';
if (is_file($funnelPath)) {
    require_once $funnelPath;
    try {
        $form = funilCapture($pdo, $page, $_POST);
        header('Location: ' . funilAfterCapture($pdo, $page, $form), true, 303); exit;
    } catch (InvalidArgumentException|DomainException|OutOfBoundsException $error) {
        http_response_code($error instanceof DomainException ? 409 : 422);
        header('Cache-Control: no-store');
        exit(htmlspecialchars($error->getMessage(), ENT_QUOTES, 'UTF-8'));
    } catch (Throwable $error) {
        error_log('Funnel capture failed: ' . get_class($error));
        http_response_code(500); exit('Nao foi possivel salvar. Tente novamente.');
    }
}

$values = landingPageLeadValues($page, $_POST);
if ($values === null) {
    redirect(PROJECT_URL . '/landing_page.php?slug=' . urlencode($slug) . '&lead=invalid');
}

$relationshipPath = PROJECT_PATH . '/modules/relacionamento/src/relacionamento.php';
$relationshipCaptured = false;
if (is_file($relationshipPath) && (isset($_POST['relationship_form']) || isset($_POST['relationship_consent']))) {
    require_once $relationshipPath;
    try { relationshipCaptureLead($pdo, $page, $_POST); $relationshipCaptured = true; }
    catch (InvalidArgumentException|DomainException $error) { http_response_code($error instanceof DomainException ? 409 : 422); exit(htmlspecialchars($error->getMessage(), ENT_QUOTES, 'UTF-8')); }
    catch (Throwable $error) { error_log('Relationship capture failed: '.get_class($error)); http_response_code(500); exit('Nao foi possivel salvar. Tente novamente.'); }
}
if (!$relationshipCaptured) {
$stmt = $pdo->prepare("
    INSERT INTO landing_page_leads
        (page_id, name, phone, email, message, ip_address, user_agent)
    VALUES
        (?, ?, ?, ?, ?, ?, ?)
");
$stmt->execute([
    $pageId,
    $values['name'],
    $values['phone'],
    $values['email'] !== '' ? $values['email'] : null,
    $message,
    $_SERVER['REMOTE_ADDR'] ?? null,
    substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 500),
]);
}

$actionType = landingPageActionType((string)($page['action_type'] ?? 'capture'));
if ($actionType === 'redirect') {
    $destinationUrl = landingPageExternalUrl((string)($page['destination_url'] ?? ''));
    if ($destinationUrl !== '') {
        redirect($destinationUrl);
    }
}

if ($actionType === 'whatsapp') {
    $phoneNumber = preg_replace('/\D+/', '', (string)($page['whatsapp'] ?? ''));
    if ($phoneNumber !== '') {
        redirect('https://wa.me/' . $phoneNumber);
    }
}

redirect(PROJECT_URL . '/landing_page.php?slug=' . urlencode($slug) . '&lead=success');
