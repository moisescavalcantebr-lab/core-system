<?php
declare(strict_types=1);
require __DIR__.'/../../../app/bootstrap/project_bootstrap.php';require __DIR__.'/helpers.php';requireProjectAuth();
if(!financeTeamEnabled()){http_response_code(404);exit;}financeEnsureEntryMetaSchema($pdo);$q=$pdo->prepare('SELECT * FROM finance_team_withdrawals WHERE id=?');$q->execute([(int)($_GET['id']??0)]);$row=$q->fetch(PDO::FETCH_ASSOC);
try{$allowed=$row&&financeTeamWithdrawalVisible($pdo,projectUser(),$row);}catch(DomainException $e){$allowed=false;}
if(!$allowed||$row['status']!=='paid'||!preg_match('/^[a-f0-9]{32}\.(jpg|jpeg|png|webp|pdf)$/D',$row['receipt_path']??'')){http_response_code(404);exit('Comprovante indisponivel.');}
$path=STORAGE_PATH.'/private/finance_withdrawals/'.$row['receipt_path'];if(!is_file($path)){http_response_code(404);exit('Comprovante indisponivel.');}
header('Content-Type: application/octet-stream');header('Content-Disposition: attachment; filename="comprovante-saque-'.(int)$row['id'].'.'.pathinfo($path,PATHINFO_EXTENSION).'"');header('Cache-Control: private, no-store');header('X-Content-Type-Options: nosniff');readfile($path);
