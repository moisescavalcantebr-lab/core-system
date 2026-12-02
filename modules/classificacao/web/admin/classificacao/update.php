<?php
declare(strict_types=1);
ini_set('display_errors', 1);
error_reporting(E_ALL);

require __DIR__ . '/../../../app/bootstrap/project_bootstrap.php';
require __DIR__ . '/fields.php';

requireProjectAdmin();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit('Metodo invalido');
}

csrf_verify();

$id = (int)($_GET['id'] ?? 0);
$existing=$pdo->prepare('SELECT * FROM classification_tables WHERE id=?');$existing->execute([$id]);$existingTable=$existing->fetch(PDO::FETCH_ASSOC);if(!$existingTable){http_response_code(404);exit('Classificacao nao encontrada.');}
$fields = $_POST['active_fields'] ?? [];
$competitionId = (int)($existingTable['competition_id']??0);
if($competitionId<=0)$competitionId=(int)($_POST['competition_id']??0);
elseif(isset($_POST['competition_id'])&&(int)$_POST['competition_id']!==$competitionId){http_response_code(409);exit('A classificacao pertence a outra competicao.');}

if ($id <= 0 || $competitionId <= 0 || !is_array($fields) || empty($fields)) {
    exit('Dados invalidos.');
}

$stmt = $pdo->prepare("SELECT * FROM competitions WHERE id = ? LIMIT 1");
$stmt->execute([$competitionId]);
$competition = $stmt->fetch(PDO::FETCH_ASSOC);
$name = (string)($competition['name'] ?? '');
classificationRequireOpenCompetition($competition?:[]);

if ($name === '') {
    exit('Competicao nao encontrada.');
}

$stmt = $pdo->prepare("SELECT id FROM classification_tables WHERE competition_id = ? AND id <> ? LIMIT 1");
$stmt->execute([$competitionId, $id]);
if ($stmt->fetch(PDO::FETCH_ASSOC)) {
    exit('Esta competicao ja possui classificacao.');
}

if(classificationIsTraining($competition))$fields=array_values(array_unique(array_map('classificationTrainingKey',array_filter($fields,'is_string'))));
$available = array_keys(classificationFieldsForCompetition($competition));
$fields = array_values(array_intersect($available, $fields));
if((classificationIsChampionship($competition)||classificationIsTraining($competition))&&!in_array('name',$fields,true))array_unshift($fields,'name');
if(!$fields){http_response_code(422);exit('Escolha pelo menos um campo valido.');}
$removed=array_intersect(array_diff(classificationDecodeFields(classificationTrainingTable($existingTable,$competition)['active_fields']),$fields),classificationPopulatedColumns($pdo,$existingTable,$competition));
if($removed&&($_POST['confirm_remove_columns']??'')!=='1'){http_response_code(409);exit('Confirme a remocao das colunas preenchidas. Os dados e o historico serao preservados.');}
if(classificationIsTraining($competition)&&is_string($_POST['sort_field']??null))$_POST['sort_field']=classificationTrainingKey($_POST['sort_field']);
$sortField = in_array($_POST['sort_field'] ?? '', array_merge(['name'], $available), true) ? $_POST['sort_field'] : (classificationIsChampionship($competition)?'points':'position');
$sortDirection = ($_POST['sort_direction'] ?? '') === 'desc' ? 'desc' : 'asc';
$status = ($_POST['status'] ?? '') === 'inactive' ? 'inactive' : 'active';

$stmt = $pdo->prepare("
    UPDATE classification_tables
    SET competition_id = ?,
        name = ?,
        description = ?,
        active_fields = ?,
        sort_field = ?,
        sort_direction = ?,
        status = ?
    WHERE id = ?
");

$stmt->execute([
    $competitionId > 0 ? $competitionId : null,
    $name,
    null,
    json_encode($fields),
    $sortField,
    $sortDirection,
    $status,
    $id,
]);

if (($competition['context'] ?? '') === 'internal') {
    classificationRebuildInternalCompetition($pdo, $competitionId);
}

redirect(classificationCompetitionHome($competitionId));
exit;
