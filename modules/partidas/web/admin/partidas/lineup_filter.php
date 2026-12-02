<?php
declare(strict_types=1);
require __DIR__.'/../../../app/bootstrap/project_bootstrap.php';requireProjectAdmin();require __DIR__.'/lineup_helpers.php';
if(($_SERVER['REQUEST_METHOD']??'')!=='POST'){http_response_code(405);exit('Método inválido.');}csrf_verify();matchLineupEnsureSchema($pdo);$id=(int)($_POST['id']??0);
try{matchAgendaLock($pdo);$match=matchAgendaGet($pdo,$id,true);if(!$match||!matchAgendaApplies($match)||$match['status']!=='scheduled'||matchAgendaReview($match))throw new DomainException('A partida não permite alterar o filtro.');matchAgendaAssertPlan($match);
 $choice=$_POST['confirmed_only']??null;if(!in_array($choice,['0','1'],true))throw new DomainException('Filtro inválido.');$pdo->prepare('UPDATE matches SET lineup_confirmed_only=? WHERE id=?')->execute([(int)$choice,$id]);$pdo->commit();flash('success','Filtro atualizado. Titulares e reservas já escolhidos foram mantidos.');
}catch(DomainException $e){if($pdo->inTransaction())$pdo->rollBack();flash('error',$e->getMessage());}catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
redirect(PROJECT_URL.'/admin/partidas/lineup.php?id='.$id);
