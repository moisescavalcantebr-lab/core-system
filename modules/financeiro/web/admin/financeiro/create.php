<?php
declare(strict_types=1);
ini_set('display_errors', 1);
error_reporting(E_ALL);

require __DIR__ . '/../../../app/bootstrap/project_bootstrap.php';
require __DIR__ . '/helpers.php';

requireProjectRole(['ADMIN', 'FINANCE']);
financeEnsureEntryMetaSchema($pdo);
financeEnsureCategoryAddonSchema($pdo);
$simpleAdminMode = financeSimpleAdminMode($pdo);
$usesParticipants = financeUsesParticipants($pdo) && !$simpleAdminMode;
$advancedCategories = financeAdvancedCategoriesEnabled();

if(financeTeamEnabled() && ($_GET['mode']??'')==='player_credit'){
    $title='Adicionar credito ao jogador';$players=financeTeamPlayers($pdo);$creditDepositOnly=true;ob_start();
    ?>
    <div class="c-page"><?php financeRenderNavigation($pdo,'create.php'); ?>
    <div class="c-page-header"><h1 class="c-page-title">Novo lancamento</h1><a class="c-btn-secondary" href="<?= PROJECT_URL ?>/admin/financeiro/index.php">Voltar</a></div>
    <div class="c-page-content"><div class="c-card"><a class="c-btn-secondary" href="<?= PROJECT_URL ?>/admin/financeiro/create.php">Entrada ou saida</a> <a class="c-btn-secondary" aria-current="page" href="<?= PROJECT_URL ?>/admin/financeiro/create.php?mode=player_credit">Adicionar credito ao jogador</a><p>Registre o valor ja recebido do jogador e anexe o comprovante. O dinheiro entra uma unica vez no caixa e fica reservado como credito desse jogador.</p></div>
    <?php require __DIR__.'/time_credit_form.php'; ?></div></div>
    <?php $content=ob_get_clean();require APP_PATH.'/views/layout_admin.php';exit;
}

$title = 'Novo Lancamento';
$isBalanceMode = !$simpleAdminMode && (string)($_GET['mode'] ?? '') === 'balance';
$entry = [
    'category_id' => '',
    'type' => 'income',
    'title' => '',
    'description' => '',
    'amount' => '',
    'party_type' => 'other',
    'party_module' => '',
    'party_id' => '',
    'party_name' => '',
    'due_date' => '',
    'paid_at' => '',
    'status' => 'pending',
    'source' => $isBalanceMode ? 'balance_deposit' : 'manual',
    'payment_method' => '',
    'receipt_path' => '',
    'tags' => '',
];
if (financeTeamEnabled()) {
    $isBalanceMode=false;
    $entry['type']='';$entry['party_type']='';$entry['source']='manual';
}

$categories = financeCategoryOptions($pdo, $advancedCategories);
$projectUsers = $usesParticipants
    ? $pdo->query("
        SELECT id, name, email, username, role
        FROM project_users
        WHERE status = 'active'
        ORDER BY name ASC
    ")->fetchAll(PDO::FETCH_ASSOC)
    : [];

$formAction = PROJECT_URL . '/admin/financeiro/store.php';
$submitLabel = $isBalanceMode ? 'Adicionar Saldo' : 'Salvar Lancamento';

ob_start();
require __DIR__ . '/form.php';
$content = ob_get_clean();

require APP_PATH . '/views/layout_admin.php';

