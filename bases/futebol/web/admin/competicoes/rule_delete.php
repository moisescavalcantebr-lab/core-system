<?php
declare(strict_types=1);
ini_set('display_errors', 1);
error_reporting(E_ALL);

require __DIR__ . '/../../../app/bootstrap/project_bootstrap.php';

require_once __DIR__.'/competition_helpers.php';
requireProjectAdmin();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit('Metodo invalido');
}

csrf_verify();

$id = (int)($_GET['id'] ?? 0);
$q=$pdo->prepare('SELECT competition_id FROM competition_rules WHERE id=?');$q->execute([$id]);$competitionId=(int)$q->fetchColumn();
competitionRequireMutable($pdo,$competitionId);

if ($id > 0) {
    $stmt = $pdo->prepare("DELETE FROM competition_rules WHERE id = ?");
    $stmt->execute([$id]);
}

flash('success', 'Regra excluida.');
redirect(PROJECT_URL . '/admin/competicoes/rules.php?id=' . $competitionId);
