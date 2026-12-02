<?php
declare(strict_types=1);
ini_set('display_errors', 1);
error_reporting(E_ALL);

require __DIR__ . '/../../../app/bootstrap/project_bootstrap.php';
require __DIR__ . '/plan_fallback.php';
require_once __DIR__ . '/competition_helpers.php';

requireProjectAdmin();

$title = 'Criar Competicao';
$formAction = PROJECT_URL . '/admin/competicoes/store.php';
$submitLabel = 'Criar Competicao';
$createType = (string)($_GET['type'] ?? '');
if(competitionFreeFriendlyOnly())$createType='friendly';
$competition = [];
$championshipMode = $createType === 'championship';
$trainingMode = $createType === 'training';
$friendlyMode = $createType === 'friendly';
if($friendlyMode){$title='Criar Amistoso';$submitLabel='Criar Amistoso';$competition=['context'=>'external','type'=>'friendly','status'=>'active'];}
if($trainingMode){$title='Criar Treino';$submitLabel='Criar Treino';$competition=['context'=>'internal','type'=>'training','status'=>'active'];}

if ($championshipMode) {
    $title = 'Criar Campeonato';
    $submitLabel = 'Criar Campeonato';
    $competition = [
        'context' => 'external',
        'type' => 'championship',
        'status' => 'active',
    ];
}

ob_start();
?>

<div class="c-page">
    <div class="c-page-header">
        <div>
            <h1 class="c-page-title"><?= htmlspecialchars($title) ?></h1>
            <p class="c-page-subtitle"><?= $friendlyMode?'Dê um nome ao amistoso e organize seus jogos':($trainingMode?'Defina o treino para organizar as partidas dos dois times':($championshipMode ? 'Defina o campeonato ativo do projeto' : 'Defina contexto, tipo e período')) ?></p>
        </div>

        <a href="<?= PROJECT_URL ?>/admin/competicoes/index.php" class="c-btn-secondary">
            Voltar
        </a>
    </div>

    <div class="c-page-content">
        <?php flash_show(); ?>
        <?php require __DIR__ . '/form.php'; ?>
    </div>
</div>

<?php
$content = ob_get_clean();
require APP_PATH . '/views/layout_admin.php';
