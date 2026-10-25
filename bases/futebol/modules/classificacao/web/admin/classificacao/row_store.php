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

$tableId = (int)($_GET['id'] ?? 0);

if ($tableId <= 0) {
    exit('Dados invalidos.');
}

$stmt = $pdo->prepare("SELECT * FROM classification_tables WHERE id = ? LIMIT 1");
$stmt->execute([$tableId]);
$table = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$table) {
    exit('Classificacao nao encontrada.');
}

$activeFields = classificationDecodeFields($table['active_fields'] ?? '[]');
$classificationCompetition=classificationCompetition($pdo,$table);
classificationRequireOpenCompetition($classificationCompetition);
$availableFields = classificationFieldsForCompetition($classificationCompetition);
if(classificationIsChampionship($classificationCompetition)&&!in_array('name',$activeFields,true))array_unshift($activeFields,'name');
$submitted = $_POST['fields'] ?? [];
if(!is_array($submitted)){http_response_code(422);exit('Dados invalidos.');}
$rowId=max(0,(int)($_POST['row_id']??0));$data=[];
if($rowId){$q=$pdo->prepare('SELECT data_json FROM classification_rows WHERE id=? AND table_id=?');$q->execute([$rowId,$tableId]);$saved=$q->fetchColumn();if($saved===false){http_response_code(404);exit('Linha nao encontrada.');}$data=json_decode($saved,true)?:[];}


foreach ($activeFields as $field) {
    if (!isset($availableFields[$field])) {
        continue;
    }

    $value = $submitted[$field] ?? null;

    if ($availableFields[$field]['type'] === 'number' && $value !== '' && $value !== null) {
        $data[$field] = (float)$value;
    } else {
        $data[$field] = trim((string)$value);
    }
}

$name = trim((string)($data['name'] ?? ''));

if ($name === '') {
    if(classificationIsChampionship($classificationCompetition)){http_response_code(422);exit('Informe o nome do time.');}
    $name = (string)($table['name'] ?? 'Classificacao');
}

$rowId=max(0,(int)($_POST['row_id']??0));
if($rowId){
    $q=$pdo->prepare('SELECT id FROM classification_rows WHERE id=? AND table_id=?');$q->execute([$rowId,$tableId]);if(!$q->fetchColumn()){http_response_code(404);exit('Linha nao encontrada.');}
    $stmt=$pdo->prepare('UPDATE classification_rows SET name=?,data_json=? WHERE id=? AND table_id=?');$stmt->execute([$name,json_encode($data),$rowId,$tableId]);
}else{
    $stmt=$pdo->prepare('INSERT INTO classification_rows(table_id,name,data_json) VALUES(?,?,?)');$stmt->execute([$tableId,$name,json_encode($data)]);
}

header('Location: ' . PROJECT_URL . '/admin/classificacao/rows.php?id=' . $tableId);
exit;
