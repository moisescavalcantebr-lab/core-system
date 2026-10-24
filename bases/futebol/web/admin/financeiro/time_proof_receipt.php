<?php
declare(strict_types=1);
require __DIR__.'/../../../app/bootstrap/project_bootstrap.php';require __DIR__.'/helpers.php';requireProjectRole(['ADMIN','FINANCE']);
if(!financeTeamEnabled()){http_response_code(404);exit;}financeEnsureEntryMetaSchema($pdo);
$q=$pdo->prepare('SELECT receipt_path FROM finance_team_payment_proofs WHERE id=?');$q->execute([(int)($_GET['id']??0)]);$file=(string)$q->fetchColumn();
if(!preg_match('/^[a-f0-9]{32}\.(jpg|jpeg|png|webp|pdf)$/D',$file)||!is_file(STORAGE_PATH.'/private/finance_payment_proofs/'.$file)){http_response_code(404);exit('Comprovante indisponivel.');}
header('Content-Type: application/octet-stream');header('Content-Disposition: attachment; filename="comprovante-'.(int)($_GET['id']??0).'.'.pathinfo($file,PATHINFO_EXTENSION).'"');header('Cache-Control: private, no-store');header('X-Content-Type-Options: nosniff');readfile(STORAGE_PATH.'/private/finance_payment_proofs/'.$file);
