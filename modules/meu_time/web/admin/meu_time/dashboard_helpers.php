<?php
declare(strict_types=1);
/** Shared overview: plan-scoped data without installing schemas or changing game state. */
function footballStartDashboardData(PDO $pdo): array
{
    $isFree=!function_exists('footballPlanIsFree')||footballPlanIsFree();
    $scope=$isFree?" AND c.context='external' AND c.type='friendly'":'';
    $data=['friendly'=>null,'friendly_summary'=>null,'team'=>[],'players'=>['active'=>0,'pending'=>0,'inactive'=>0],'agenda'=>['scheduled'=>0,'ready'=>0,'review'=>0],'highlight'=>null,'highlight_kind'=>null,'championship'=>null,'standings'=>null,'table_id'=>null,'archives'=>0,'results'=>[],'ranking'=>[],'finance'=>null,'player_requests'=>null,'unavailable'=>[]];
    try{$data['team']=$pdo->query('SELECT * FROM team_profile WHERE id=1')->fetch(PDO::FETCH_ASSOC)?:[];$row=$pdo->query("SELECT COALESCE(SUM(status='active'),0) active,COALESCE(SUM(status='pending'),0) pending,COALESCE(SUM(status='inactive'),0) inactive FROM players")->fetch(PDO::FETCH_ASSOC);$data['players']=array_map('intval',$row?:$data['players']);}catch(Throwable $e){$data['unavailable'][]='elenco';}
    if(!$isFree&&is_file(PROJECT_PATH.'/web/admin/jogadores/registration_requests.php')){
        $data['player_requests']=['pending'=>0];
        try{if($pdo->query("SHOW TABLES LIKE 'player_registration_requests'")->fetchColumn())$data['player_requests']['pending']=(int)$pdo->query("SELECT COUNT(*) FROM player_registration_requests WHERE status='pending'")->fetchColumn();}
        catch(Throwable $e){$data['player_requests']['pending']=null;$data['unavailable'][]='solicitações de jogadores';}
    }
    $cutoff=(new DateTimeImmutable('now',new DateTimeZone('America/Sao_Paulo')))->modify('-24 hours')->format('Y-m-d H:i:s');
    try{
        $q=$pdo->prepare("SELECT m.*,c.name competition_name,c.type competition_type FROM matches m JOIN competitions c ON c.id=m.competition_id WHERE m.status IN ('scheduled','live','review') AND c.status IN ('draft','active') {$scope} ORDER BY m.match_date IS NULL,m.match_date,m.id");$q->execute();$candidates=[];
        foreach($q->fetchAll(PDO::FETCH_ASSOC)as$match){
            $expired=($match['status']==='scheduled'&&!empty($match['match_date'])&&$match['match_date']<=$cutoff)||($match['status']==='live'&&($match['started_at']??$match['match_date']??$match['created_at'])<=$cutoff);
            if($match['status']==='review'||$expired){$data['agenda']['review']++;continue;}
            if($match['status']==='live')$kind='live';else{$data['agenda']['scheduled']++;$kind=($match['preparation_state']??'none')==='confirmed'?'ready':'scheduled';if($kind==='ready')$data['agenda']['ready']++;}
            $candidates[$kind][]=$match;
        }
        foreach(['live','ready','scheduled']as$kind)if(!empty($candidates[$kind])){$data['highlight']=$candidates[$kind][0];$data['highlight_kind']=$kind;break;}
        $data['results']=$pdo->query("SELECT m.id,m.participant_a,m.participant_b,m.score_a,m.score_b,m.match_date,m.created_at,c.name competition_name,c.type competition_type FROM matches m JOIN competitions c ON c.id=m.competition_id WHERE m.status='finished' AND m.score_a IS NOT NULL AND m.score_b IS NOT NULL AND c.context='external' AND c.type IN ('friendly','championship') AND c.status IN ('draft','active') {$scope} ORDER BY COALESCE(m.match_date,m.created_at) DESC,m.id DESC LIMIT 4")->fetchAll(PDO::FETCH_ASSOC);
        $archiveType=$isFree?'friendly':'championship';
        $data['archives']=(int)$pdo->query("SELECT COUNT(*) FROM competitions WHERE context='external' AND type='$archiveType' AND status='finished'")->fetchColumn();
        if(!$isFree)$data['championship']=$pdo->query("SELECT * FROM competitions WHERE context='external' AND type='championship' AND status IN ('active','draft') ORDER BY CASE status WHEN 'active' THEN 0 ELSE 1 END,id DESC LIMIT 1")->fetch(PDO::FETCH_ASSOC)?:null;
    }catch(Throwable $e){$data['unavailable'][]='partidas';}
    if($isFree){
        try{
            $data['friendly']=$pdo->query("SELECT * FROM competitions WHERE context='external' AND type='friendly' AND status IN ('active','draft') ORDER BY CASE status WHEN 'active' THEN 0 ELSE 1 END,id DESC LIMIT 1")->fetch(PDO::FETCH_ASSOC)?:null;
            if($data['friendly']){
                $q=$pdo->prepare("SELECT COUNT(*) played,COALESCE(SUM(score_a>score_b),0) wins,COALESCE(SUM(score_a=score_b),0) draws,COALESCE(SUM(score_a<score_b),0) losses FROM matches WHERE competition_id=? AND status='finished' AND score_a IS NOT NULL AND score_b IS NOT NULL");
                $q->execute([$data['friendly']['id']]);$data['friendly_summary']=array_map('intval',$q->fetch(PDO::FETCH_ASSOC));
            }
        }catch(Throwable $e){$data['unavailable'][]='amistoso';}
    }
    if($data['championship']){
        try{$fields=PROJECT_PATH.'/web/admin/classificacao/fields.php';if(is_file(PROJECT_PATH.'/modules/classificacao/module.json')&&is_file($fields)){require_once $fields;$data['standings']=classificationChampionshipData($pdo,$data['championship']);$q=$pdo->prepare('SELECT id FROM classification_tables WHERE competition_id=? ORDER BY id DESC LIMIT 1');$q->execute([$data['championship']['id']]);$data['table_id']=$q->fetchColumn()?:null;}}catch(Throwable $e){$data['unavailable'][]='classificacao';}
    }
    if(!$isFree)try{
        $helper=PROJECT_PATH.'/web/admin/jogadores/participation_helpers.php';if(is_file($helper)){require_once $helper;$ranking=playerParticipationRanking($pdo)??[];$names=$pdo->query("SELECT id,COALESCE(NULLIF(nickname,''),name) name FROM players WHERE status='active'")->fetchAll(PDO::FETCH_KEY_PAIR);foreach($ranking as$id=>$row)if($row['count']>0&&isset($names[$id])){$data['ranking'][]=$row+['id'=>$id,'name'=>$names[$id]];if(count($data['ranking'])===5)break;}}
    }catch(Throwable $e){$data['unavailable'][]='participacao';}
    if(!$isFree&&is_file(PROJECT_PATH.'/modules/financeiro_futebol/module.json')&&is_file(PROJECT_PATH.'/web/admin/financeiro/helpers.php')){
        try{require_once PROJECT_PATH.'/web/admin/financeiro/helpers.php';if(function_exists('financeTeamCashSummary')){$data['finance']=financeTeamCashSummary($pdo);$data['finance']['outstanding']=financeTeamOutstanding($pdo);}}
        catch(Throwable $e){$data['unavailable'][]='financeiro';}
    }
    return $data;
}
