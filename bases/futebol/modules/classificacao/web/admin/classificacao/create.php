<?php
declare(strict_types=1);
ini_set('display_errors', 1);
error_reporting(E_ALL);

require __DIR__ . '/../../../app/bootstrap/project_bootstrap.php';
require __DIR__ . '/fields.php';

requireProjectAdmin();

if (!is_file(PROJECT_PATH . '/modules/classificacao/module.json')) {
    flash('error', 'Classificacao individual precisa do modulo Classificacao.');
    redirect(PROJECT_URL . '/admin/competicoes/index.php');
}

$competition = null;
$competitionId = (int)($_GET['competition_id'] ?? 0);

if ($competitionId > 0) {
    $stmt = $pdo->prepare("SELECT * FROM competitions WHERE id = ? LIMIT 1");
    $stmt->execute([$competitionId]);
    $competition = $stmt->fetch(PDO::FETCH_ASSOC);
}

if($competition)classificationRequireOpenCompetition($competition);
$title = classificationIsChampionship($competition?:[]) ? 'Desempenho do Meu Time' : 'Nova Classificacao';
$table = [
    'id' => null,
    'competition_id' => $competition ? (int)$competition['id'] : null,
    'name' => '',
    'description' => '',
    'active_fields' => json_encode(classificationIsChampionship($competition?:[])?['name','points','played','wins','draws','losses','goals_for','goals_against','balance']:classificationDefaultFields($competition['context'] ?? null)),
    'sort_field' => classificationIsChampionship($competition?:[])||($competition['context'] ?? '') === 'internal' ? 'points' : 'position',
    'sort_direction' => ($competition['context'] ?? '') === 'internal' ? 'desc' : 'asc',
    'status' => 'active',
];
$formAction = PROJECT_URL . '/admin/classificacao/store.php' . ($competition ? '?competition_id=' . (int)$competition['id'] : '');
$submitLabel = classificationIsChampionship($competition?:[]) ? 'Salvar desempenho' : 'Salvar Classificacao';

ob_start();
require __DIR__ . '/form.php';
$content = ob_get_clean();

require APP_PATH . '/views/layout_admin.php';
