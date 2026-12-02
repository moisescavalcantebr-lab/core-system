<?php
declare(strict_types=1);
require __DIR__.'/../../../app/bootstrap/project_bootstrap.php';require __DIR__.'/access.php';
$player=playerAreaRequire($pdo);$id=(int)($_GET['id']??0);
$q=$pdo->prepare("SELECT p.receipt_path FROM finance_team_payment_proofs p JOIN finance_team_charges c ON c.id=p.charge_id JOIN finance_team_activity_links l ON l.target_kind='charge' AND l.target_id=c.id WHERE p.id=? AND c.beneficiary_player_id=? AND l.match_id IS NOT NULL");$q->execute([$id,$player['id']]);$name=$q->fetchColumn();
if(!is_string($name)||!preg_match('/^[a-f0-9]{32}\.(jpg|jpeg|png|webp|pdf)$/D',$name)){http_response_code(404);exit('Comprovante indisponível.');}
$file=STORAGE_PATH.'/private/finance_payment_proofs/'.$name;
if(!is_file($file)){http_response_code(404);exit('Comprovante indisponível.');}
$types=['jpg'=>'image/jpeg','jpeg'=>'image/jpeg','png'=>'image/png','webp'=>'image/webp','pdf'=>'application/pdf'];
header('Content-Type: '.$types[pathinfo($name,PATHINFO_EXTENSION)]);header('Content-Disposition: inline; filename="comprovante.'.pathinfo($name,PATHINFO_EXTENSION).'"');header('Cache-Control: private, no-store');header('X-Content-Type-Options: nosniff');header("Content-Security-Policy: sandbox; default-src 'none'");readfile($file);
