<?php
declare(strict_types=1);
require __DIR__.'/../../../app/bootstrap/project_bootstrap.php';
require __DIR__.'/lineup_helpers.php';
requireProjectAdmin();
if($_SERVER['REQUEST_METHOD']!=='POST'){http_response_code(405);exit('Metodo invalido');}csrf_verify();matchLineupEnsureSchema($pdo);
$id=(int)($_POST['id']??0);$action=(string)($_POST['action']??'');$target=(string)($_POST['target']??'');
try{
    if(!in_array($action,['auto','clear'],true)||!in_array($target,['team_1','team_2','both'],true))throw new DomainException('Acao ou time invalido.');
    if(!matchAgendaEditBegin($pdo,$id))throw new DomainException('Partida indisponivel neste fluxo.');
    $match=matchAgendaGet($pdo,$id,true);
    if(!matchAgendaTraining($match)&&$target!=='team_1')throw new DomainException('Esta partida utiliza apenas o Meu Time principal.');
    $keys=$target==='both'?['team_1','team_2']:[$target];
    if($action==='clear'){
        $q=$pdo->prepare('DELETE FROM match_lineup WHERE match_id=? AND lineup_team IN ('.implode(',',array_fill(0,count($keys),'?')).')');$q->execute([$id,...$keys]);
        $message='Escalacao removida. Titulares e reservas voltaram aos disponiveis.';
    }else{
        require_once __DIR__.'/lineup_auto_helpers.php';
        $q=$pdo->prepare("SELECT p.id,pp.code position_code,COALESCE(c.status,'') legacy_status FROM players p LEFT JOIN player_positions pp ON pp.id=p.position_id AND pp.status='active' LEFT JOIN match_confirmations c ON c.match_id=? AND c.player_id=p.id WHERE p.status='active' ORDER BY p.id");$q->execute([$id]);$players=$q->fetchAll(PDO::FETCH_ASSOC);
        $only=matchLineupConfirmedOnly($pdo,$id);$responses=matchLineupAvailabilityResponses($pdo,$id);$players=array_values(array_filter($players,static fn($p)=>$only?($responses[$p['id']]??'')==='confirmed':($responses[$p['id']]??$p['legacy_status'])!=='declined'));
        $q=$pdo->prepare('SELECT * FROM match_lineup WHERE match_id=? FOR UPDATE');$q->execute([$id]);$existing=$q->fetchAll(PDO::FETCH_ASSOC);
        $limit=max(0,min(8,(int)$pdo->query('SELECT reserves_count FROM team_profile WHERE id=1')->fetchColumn()));
        $plan=matchAutoPlan($players,matchLineupFieldSetupForMatch($pdo,$match),$existing,$keys,$limit);
        $confirm=$pdo->prepare("INSERT INTO match_confirmations(match_id,player_id,status,payment_status,confirmed_at) VALUES(?,?,'confirmed','not_required',NOW()) ON DUPLICATE KEY UPDATE status='confirmed',confirmed_at=COALESCE(confirmed_at,NOW())");
        foreach($plan as$player=>$selection){$confirm->execute([$id,$player]);matchLineupSavePlayer($pdo,$id,(int)$player,$selection['role'],$selection['group'],$selection['index'],null,$selection['team']);}
        $message=$plan?'Autoescalacao concluida: '.count($plan).' jogador(es) adicionado(s). As escolhas anteriores foram mantidas.':'Nenhum disponivel pode ser adicionado respeitando as posicoes, os limites e o equilibrio dos times.';
    }
    $pdo->commit();flash('success',$message);
}catch(DomainException $e){if($pdo->inTransaction())$pdo->rollBack();flash('error',$e->getMessage());}catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
redirect(PROJECT_URL.'/admin/partidas/lineup.php?id='.$id);
