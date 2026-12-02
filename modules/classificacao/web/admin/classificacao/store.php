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

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit('Metodo invalido');
}

csrf_verify();

$fields = $_POST['active_fields'] ?? [];
$competitionId = (int)($_POST['competition_id'] ?? ($_GET['competition_id'] ?? 0));

if ($competitionId <= 0 || !is_array($fields) || empty($fields)) {
    exit('Informe a competicao e pelo menos um campo.');
}

$stmt = $pdo->prepare("SELECT * FROM competitions WHERE id = ? LIMIT 1");
$stmt->execute([$competitionId]);
$competition = $stmt->fetch(PDO::FETCH_ASSOC);
$name = (string)($competition['name'] ?? '');
classificationRequireOpenCompetition($competition?:[]);

if ($name === '') {
    exit('Competicao nao encontrada.');
}

$stmt = $pdo->prepare("SELECT id FROM classification_tables WHERE competition_id = ? LIMIT 1");
$stmt->execute([$competitionId]);
if ($stmt->fetch(PDO::FETCH_ASSOC)) {
    exit('Esta competicao ja possui classificacao.');
}

if(classificationIsTraining($competition))$fields=array_values(array_unique(array_map('classificationTrainingKey',array_filter($fields,'is_string'))));
$available = array_keys(classificationFieldsForCompetition($competition));
$fields = array_values(array_intersect($available, $fields));
if((classificationIsChampionship($competition)||classificationIsTraining($competition))&&!in_array('name',$fields,true))array_unshift($fields,'name');
if(!$fields){http_response_code(422);exit('Escolha pelo menos um campo valido.');}
if(classificationIsTraining($competition)&&is_string($_POST['sort_field']??null))$_POST['sort_field']=classificationTrainingKey($_POST['sort_field']);
$sortField = in_array($_POST['sort_field'] ?? '', array_merge(['name'], $available), true) ? $_POST['sort_field'] : (classificationIsChampionship($competition)?'points':'position');
$sortDirection = ($_POST['sort_direction'] ?? '') === 'desc' ? 'desc' : 'asc';
$status = ($_POST['status'] ?? '') === 'inactive' ? 'inactive' : 'active';

$stmt = $pdo->prepare("
    INSERT INTO classification_tables (competition_id, name, description, active_fields, sort_field, sort_direction, status)
    VALUES (?, ?, ?, ?, ?, ?, ?)
");

$stmt->execute([
    $competitionId,
    $name,
    null,
    json_encode($fields),
    $sortField,
    $sortDirection,
    $status,
]);

$newId = (int)$pdo->lastInsertId();

if (($competition['context'] ?? '') === 'internal') {
    classificationRebuildInternalCompetition($pdo, $competitionId);
}

redirect(classificationCompetitionHome($competitionId));
exit;
