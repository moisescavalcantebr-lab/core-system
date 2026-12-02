<?php
declare(strict_types=1);

function financeNavigationItems(PDO $pdo): array
{
    $items = ['index.php'=>'Visao geral','lancamentos.php'=>'Lancamentos','categories.php'=>'Categorias'];
    if (financeTeamEnabled()) $items += financeTeamNavigationItems();
    if (financeUsesParticipants($pdo) && !financeSimpleAdminMode($pdo)) $items['wallet_requests.php']='Solicitacoes de saldo';
    $items['settings.php']='Configuracoes';
    return $items;
}

function financeRenderNavigation(PDO $pdo, string $route): void
{
    if (function_exists('projectUserRole') && !in_array(projectUserRole(), ['ADMIN','FINANCE'], true)) return;
    $teamWorkspace = financeTeamEnabled();
    if ($teamWorkspace) require __DIR__ . '/workspace_appearance.php';
    $active = match ($route) {
        'create.php','edit.php','form.php' => 'lancamentos.php',
        'category_edit.php' => 'categories.php',
        default => $route,
    };
    ?>
    <style>.finance-section-nav{display:flex;flex-wrap:wrap;gap:8px;margin:0 0 16px;min-width:0}.finance-section-nav a{display:block;max-width:100%;box-sizing:border-box;padding:8px 10px;border:1px solid var(--border-color,#555);border-radius:6px;color:var(--text-secondary,#ccc);text-decoration:none;font-size:13px;overflow-wrap:anywhere}.finance-section-nav a[aria-current=page]{color:var(--text-primary,#fff);background:var(--bg-card,#222);border-color:var(--primary-color,#b77b31);font-weight:700}</style>
    <nav class="finance-section-nav" aria-label="Secoes do Financeiro"<?= $teamWorkspace ? ' data-team-finance' : '' ?>>
    <?php foreach(financeNavigationItems($pdo) as $file=>$label): ?>
        <a href="<?= htmlspecialchars(PROJECT_URL.'/admin/financeiro/'.$file,ENT_QUOTES,'UTF-8') ?>"<?= $file===$active?' aria-current="page"':'' ?>><?= htmlspecialchars($label,ENT_QUOTES,'UTF-8') ?></a>
    <?php endforeach; ?>
    </nav>
    <?php
}
