<?php
declare(strict_types=1);
ini_set('display_errors', 1);
error_reporting(E_ALL);

require __DIR__ . '/../../../app/bootstrap/project_bootstrap.php';

require __DIR__.'/fields.php';
requireProjectAdmin();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit('Metodo invalido');
}

csrf_verify();

$id = (int)($_GET['id'] ?? 0);
$tableId = (int)($_GET['table_id'] ?? 0);

$q=$pdo->prepare('SELECT * FROM classification_tables WHERE id=?');$q->execute([$tableId]);$table=$q->fetch(PDO::FETCH_ASSOC);if(!$table){http_response_code(404);exit('Tabela nao encontrada.');}
classificationRequireOpenCompetition(classificationCompetition($pdo,$table));
if ($id > 0) {
    $stmt = $pdo->prepare("DELETE FROM classification_rows WHERE id = ? AND table_id = ?");
    $stmt->execute([$id,$tableId]);
}

header('Location: ' . PROJECT_URL . '/admin/classificacao/rows.php?id=' . $tableId);
exit;
