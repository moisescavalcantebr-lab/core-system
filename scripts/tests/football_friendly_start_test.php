<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') exit(1);
set_error_handler(static function($severity,$message,$file,$line){throw new ErrorException($message,0,$severity,$file,$line);});
$root = dirname(__DIR__, 2);
define('PROJECT_URL', '/projects/football-test/web');
function trackingCheck(bool $ok, string $message): void { if (!$ok) throw new RuntimeException($message); }
require $root.'/bases/futebol/app/helpers/football_plan.php';
foreach([
    [['plan_name'=>'Plano Gratis','billing_cycle'=>'free'],true],
    [['plan_name'=>'Grátis'],true],
    [['plan_name'=>'Plano Start','billing_cycle'=>'free'],true],
    [['plan_name'=>'Plano Start','billing_cycle'=>'monthly'],false],
    [['plan_name'=>'Plano Start','billing_cycle'=>'annual'],false],
    [[],true],
]as[$project,$expectedFree])trackingCheck(footballPlanIsFree()===$expectedFree,'Identificacao do plano Futebol incorreta');
unset($project);
function trackingRoute(string $path, array $post = [], array $get = [], int $actor = 1): string
{
    $code = '$_SERVER["REQUEST_METHOD"]='.var_export($post ? 'POST' : 'GET',true).';$_SERVER["PHP_SELF"]='.var_export('/web/admin/'.basename(dirname($path)).'/'.basename($path),true).';$_POST='.var_export($post,true).';$_GET='.var_export($get,true).';$actor='.$actor.';require '.var_export($path,true).';';
    $process = proc_open([PHP_BINARY,'-r',$code],[1=>['pipe','w'],2=>['pipe','w']],$pipes);
    $out = stream_get_contents($pipes[1]); $err = stream_get_contents($pipes[2]);
    fclose($pipes[1]); fclose($pipes[2]);
    trackingCheck(proc_close($process)===0,'Falha na rota '.basename($path).': '.$err.' '.$out);
    trackingCheck(!str_contains($out,'Warning:')&&!str_contains($out,'Fatal error:'),'Aviso na rota: '.$out);
    return $out;
}
$db = (require $root.'/env/env.production.php')['db'];
$pdo = new PDO('mysql:host='.$db['host'].';charset=utf8mb4',$db['user'],$db['pass'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$database = 'test_friendly_start_'.bin2hex(random_bytes(5));
$fixture = sys_get_temp_dir().'/'.$database;
$pdo->exec('CREATE DATABASE `'.$database.'`');
try {
    $pdo->exec('USE `'.$database.'`');
    $pdo->exec(file_get_contents($root.'/bases/futebol/app/database/schema.sql'));
    foreach (['jogadores','meu_time','competicoes','partidas','classificacao'] as $slug) $pdo->exec(file_get_contents($root.'/modules/'.$slug.'/database/schema.sql'));
    foreach (['app/bootstrap','app/helpers','app/views','web/admin','modules/classificacao'] as $dir) mkdir($fixture.'/'.$dir,0700,true);
    foreach (['meu_time','competicoes','partidas','classificacao','treino'] as $slug) {
        mkdir($fixture.'/web/admin/'.$slug,0700,true);
        foreach (glob($root.'/modules/'.$slug.'/web/admin/'.$slug.'/*.php') as $file) copy($file,$fixture.'/web/admin/'.$slug.'/'.basename($file));
    }
    mkdir($fixture.'/web/admin/player',0700,true);copy($root.'/modules/partidas/web/admin/player/partidas_confirm.php',$fixture.'/web/admin/player/partidas_confirm.php');
    copy($root.'/modules/classificacao/module.json',$fixture.'/modules/classificacao/module.json');
    foreach (['project_auth.php','csrf.php'] as $file) copy($root.'/bases/futebol/app/helpers/'.$file,$fixture.'/app/helpers/'.$file);
    $connection = '$pdo=new PDO('.var_export('mysql:host='.$db['host'].';dbname='.$database.';charset=utf8mb4',true).','.var_export($db['user'],true).','.var_export($db['pass'],true).',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);';
    file_put_contents($fixture.'/app/bootstrap/project_bootstrap.php','<?php ob_start();define("PROJECT_PATH",'.var_export($fixture,true).');define("APP_PATH",PROJECT_PATH."/app");define("PROJECT_URL","/projects/football-test/web");$_SESSION=["project_user_id"=>$actor===1?991:992,"_csrf"=>"test"];'.$connection.'require APP_PATH."/helpers/project_auth.php";require APP_PATH."/helpers/csrf.php";function flash($type,$msg){$_SESSION["flash"]=$msg;echo $msg;}function flash_show(){}function redirect($url){echo "REDIRECT:".$url;exit;}function projectPlanName(){return is_file(PROJECT_PATH."/test-plan") ? trim(file_get_contents(PROJECT_PATH."/test-plan")) : "Plano Start";}function projectPlanAllows($key,$default=false){return projectPlanName()!=="Plano Gratis";}function projectPlanLimit($key,$default=0){return 100;}function projectPlanList($key,$default=[]){return $default;}');
    file_put_contents($fixture.'/app/bootstrap/project_bootstrap.php','require '.var_export($root.'/bases/futebol/app/helpers/football_plan.php',true).';',FILE_APPEND);
    mkdir($fixture.'/app/views/partials',0700,true);
    copy($root.'/bases/futebol/app/views/partials/sidebar_admin.php',$fixture.'/app/views/partials/sidebar_admin.php');
    file_put_contents($fixture.'/web/admin/test-menu.php','<?php require __DIR__."/../../app/bootstrap/project_bootstrap.php";require APP_PATH."/views/partials/sidebar_admin.php";');
    $css = '';
    foreach (['core_base.css','admin/layout.css','admin/components.css','themes/dark.css'] as $file) $css .= file_get_contents($root.'/bases/futebol/web/assets/css/'.$file);
    file_put_contents($fixture.'/app/views/layout_admin.php','<?php echo "<!doctype html><html><head><meta charset=utf-8><meta name=viewport content=\"width=device-width,initial-scale=1\"><style>".'.var_export($css,true).'."body{padding:16px}.c-content{margin:0!important;max-width:1200px}</style></head><body class=c-app><main class=c-content>".$content."</main></body></html>";');
    $pdo->exec("INSERT INTO project_users (id,name,email,username,password,role,status) VALUES (991,'Admin','tracking-admin@example.com','tracking-admin','test','ADMIN','active'),(992,'Cliente','tracking-client@example.com','tracking-client','test','CLIENT','active')");
    $routes = $fixture.'/web/admin/';
    require $routes.'partidas/lineup_helpers.php';
    require $routes.'competicoes/competition_helpers.php';
    require $routes.'classificacao/fields.php';
    matchLineupEnsureSchema($pdo); matchLineupOwnTeam($pdo); competitionEnsureTrackingSchema($pdo);
    $pdo->exec("UPDATE team_profile SET name='Sabia FC',formations_count=2,time_1_name='Sabia A',time_2_name='Sabia B',team_type='custom',starters_count=2,custom_slots_json='{\"GO\":1,\"CA1\":1}' WHERE id=1");
    foreach ([1=>'GO1',2=>'CA1',3=>'GO2',4=>'CA2',5=>'GO3'] as $id=>$code) {
        $position = (int)$pdo->query("SELECT id FROM player_positions WHERE code='$code' LIMIT 1")->fetchColumn();
        $pdo->prepare('INSERT INTO players (id,name,nickname,position_id,status) VALUES (?,?,?,?,?)')->execute([$id,'Jogador '.$id,'Atleta '.$id,$position,'active']);
        if ($id<5) $pdo->prepare('INSERT INTO team_roster (player_id,status,team_key,slot_group,slot_index) VALUES (?,?,?,?,0)')->execute([$id,'active',$id<3?'time_1':'time_2',$id%2===1?'goleiro':'atacante']);
    }
    // Legacy data must remain intact and must not be used as the new lineup source.
    $pdo->exec("CREATE TABLE training_roster (id INT PRIMARY KEY,player_id INT); INSERT INTO training_roster VALUES (42,5); CREATE TABLE training_settings (id INT PRIMARY KEY,custom_slots_json TEXT); INSERT INTO training_settings VALUES (42,'legacy')");

    file_put_contents($fixture.'/app/bootstrap/project_bootstrap.php','function getSetting($key,$default=null){return $key==="friendly_cards_enabled"&&is_file(PROJECT_PATH."/cards-setting")?trim(file_get_contents(PROJECT_PATH."/cards-setting")):$default;}',FILE_APPEND);

    $pdo->exec("ALTER TABLE live_match_events MODIFY event_type ENUM('goal') NOT NULL DEFAULT 'goal', DROP COLUMN revoked_at, DROP COLUMN revoked_by_user_id");
    $pdo->exec("INSERT INTO live_match_events(match_id,player_id,event_type,team_key,created_by_user_id) VALUES(0,1,'goal','team_1',991)");
    $legacyEvent=$pdo->query('SELECT * FROM live_match_events WHERE match_id=0')->fetch(PDO::FETCH_ASSOC);friendlyEventEnsureSchema($pdo);$migrated=$pdo->query('SELECT * FROM live_match_events WHERE match_id=0')->fetch(PDO::FETCH_ASSOC);
    trackingCheck(array_intersect_key($migrated,$legacyEvent)===$legacyEvent&&$migrated['revoked_at']===null,'Migracao alterou evento legado');
    $project=['plan_name'=>'Plano Start','billing_cycle'=>'monthly'];
    trackingRoute($routes.'competicoes/store.php',['_csrf'=>'test','name'=>'Amistoso Start','context'=>'external','type'=>'friendly','status'=>'active']);
    $competitionId=(int)$pdo->query("SELECT id FROM competitions WHERE name='Amistoso Start'")->fetchColumn();
    $newGame=['_csrf'=>'test','competition_id'=>$competitionId,'participant_a'=>'Ignorado','participant_b'=>'Visitante <Seguro>','match_date'=>matchAgendaToday().'T20:00','status'=>'finished'];
    trackingRoute($routes.'partidas/store.php',$newGame);
    $id=(int)$pdo->query('SELECT MAX(id) FROM matches')->fetchColumn();
    $read=fn()=>$pdo->query('SELECT * FROM matches WHERE id='.$id)->fetch(PDO::FETCH_ASSOC);
    trackingCheck($read()['status']==='scheduled'&&$read()['lineup_snapshot_at']===null,'Start criou finalizada ou congelou a escalacao antes da preparacao');
    trackingCheck((int)$pdo->query('SELECT COUNT(*) FROM match_lineup WHERE match_id='.$id)->fetchColumn()===0,'Start copiou jogadores ao agendar');
    $dashboard=trackingRoute($routes.'competicoes/view.php',[],['id'=>$competitionId]);
    trackingCheck(str_contains($dashboard,'friendly-dashboard')&&!str_contains($dashboard,'action="'.PROJECT_URL.'/admin/partidas/start.php'),'Start ainda inicia pelo painel antigo');
    $prepare=['_csrf'=>'test','id'=>$id,'action'=>'prepare'];trackingRoute($routes.'partidas/agenda_action.php',$prepare);
    trackingCheck(!str_contains(trackingRoute($routes.'partidas/index.php'),'start.php?id='.$id),'Rascunho do Start apareceu para iniciar');
    trackingRoute($routes.'partidas/agenda_action.php',[...$prepare,'action'=>'confirm']);
    $ready=trackingRoute($routes.'partidas/index.php');trackingCheck(str_contains($ready,'prepared-lineup')&&str_contains($ready,'start.php?id='.$id),'Start nao mostrou conferencia antes do inicio');
    file_put_contents($root.'/_deploy/friendly-start-ready-preview.html',$ready);
    trackingRoute($routes.'partidas/start.php',['_csrf'=>'test'],['id'=>$id]);trackingCheck($read()['status']==='live','Start nao iniciou');
    $live=trackingRoute($routes.'partidas/index.php');trackingCheck(str_contains($live,'Placar e campo')&&str_contains($live,'data-field-player="1"')&&str_contains($live,'data-live-event="yellow_card"'),'Start nao oferece os modos e jogadores');
    file_put_contents($root.'/_deploy/friendly-start-live-preview.html',$live);
    $mutate=fn(array $extra)=>trackingRoute($routes.'partidas/free_match_action.php',['_csrf'=>'test','id'=>$id,'revision'=>(string)$read()['live_revision'],...$extra]);
    $count=fn()=>(int)$pdo->query('SELECT COUNT(*) FROM live_match_events WHERE match_id='.$id)->fetchColumn();
    $mutate(['action'=>'player_event','player_id'=>'1','event_type'=>'goal']);trackingCheck((int)$read()['score_a']===1&&$count()===1,'Gol nao atualizou placar e evento juntos');
    trackingRoute($routes.'partidas/free_match_action.php',['_csrf'=>'test','id'=>$id,'revision'=>'0','action'=>'player_event','player_id'=>'1','event_type'=>'goal']);trackingCheck($count()===1&&(int)$read()['score_a']===1,'Reenvio duplicou gol');
    $mutate(['action'=>'player_event','player_id'=>'2','event_type'=>'yellow_card']);trackingCheck((int)$read()['yellow_cards_a']===1,'Amarelo nao atualizou');
    $mutate(['action'=>'player_event','player_id'=>'5','event_type'=>'red_card']);trackingCheck((int)$read()['red_cards_a']===1,'Reserva nao registrou cartao');
    file_put_contents($fixture.'/cards-setting','0');$mutate(['action'=>'player_event','player_id'=>'1','event_type'=>'yellow_card']);trackingCheck($count()===3,'Ignorou cartoes ocultos');unlink($fixture.'/cards-setting');
    $mutate(['action'=>'player_event','player_id'=>'3','event_type'=>'goal']);trackingCheck($count()===3,'Registrou jogador de outro time');
    $mutate(['action'=>'player_event','player_id'=>'1','event_type'=>'invalid']);trackingCheck($count()===3,'Registrou tipo invalido');
    $mutate(['action'=>'save','score_a'=>'0','score_b'=>'0']);trackingCheck((int)$read()['score_a']===1,'Placar ficou menor que gols ativos');
    trackingRoute($routes.'partidas/free_match_action.php',['_csrf'=>'wrong','id'=>$id,'action'=>'player_event','player_id'=>'1','event_type'=>'goal','revision'=>(string)$read()['live_revision']]);trackingCheck($count()===3,'Evento sem CSRF');
    trackingRoute($routes.'partidas/free_match_action.php',['_csrf'=>'test','id'=>$id,'action'=>'player_event','player_id'=>'1','event_type'=>'goal','revision'=>(string)$read()['live_revision']],[],2);trackingCheck($count()===3,'Cliente registrou evento');
    $before=$read();$pdo->exec("CREATE TRIGGER fail_event_update BEFORE UPDATE ON matches FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='rollback event'");
    $mutate(['action'=>'player_event','player_id'=>'1','event_type'=>'goal']);trackingCheck($count()===3&&$read()===$before,'Falha deixou evento parcial');$pdo->exec('DROP TRIGGER fail_event_update');
    $mutate(['action'=>'undo_event','event_id'=>(string)$pdo->query("SELECT id FROM live_match_events WHERE match_id=$id AND event_type='red_card'")->fetchColumn()]);trackingCheck((int)$read()['red_cards_a']===0&&$count()===3,'Desfazer removeu historico ou nao corrigiu total');
    trackingRoute($routes.'competicoes/result_store.php',['_csrf'=>'test','match_id'=>$id,'score_a'=>9,'score_b'=>9],['id'=>$competitionId]);trackingCheck($read()['status']==='live','Endpoint antigo ignorou conferencia');
    trackingRoute($routes.'partidas/update.php',['_csrf'=>'test','status'=>'finished','score_a'=>'9','score_b'=>'9'],['id'=>$id]);trackingCheck($read()['status']==='live','Edicao antiga finalizou jogo');
    $mutate(['action'=>'close','score_a'=>'1','score_b'=>'0']);trackingCheck($read()['status']==='review','Encerrar Start enviou ao historico');trackingCheck((int)$pdo->query('SELECT COUNT(*) FROM match_attendance WHERE match_id='.$id)->fetchColumn()===0,'Encerrar contou participacao');
    file_put_contents($root.'/_deploy/friendly-start-review-preview.html',trackingRoute($routes.'partidas/review.php',[],['id'=>$id]));
    $mutate(['action'=>'player_event','player_id'=>'1','event_type'=>'goal']);trackingCheck($count()===3,'Registro tardio aceito');
    $mutate(['action'=>'undo_event','event_id'=>(string)$pdo->query("SELECT id FROM live_match_events WHERE match_id=$id AND event_type='yellow_card'")->fetchColumn()]);trackingCheck((int)$read()['yellow_cards_a']===0,'Conferencia nao permitiu corrigir evento');
    trackingRoute($routes.'partidas/store.php',$newGame);$next=(int)$pdo->query('SELECT MAX(id) FROM matches')->fetchColumn();trackingRoute($routes.'partidas/agenda_action.php',[...$prepare,'id'=>$next]);trackingCheck($pdo->query('SELECT preparation_state FROM matches WHERE id='.$next)->fetchColumn()==='draft','Revisao nao liberou proxima preparacao');
    $mutate(['action'=>'finalize_review','score_a'=>'1','score_b'=>'0','attendance_reviewed'=>'1','player_ids'=>['2']]);trackingCheck($read()['status']==='review','Finalizou sem participante com gol');
    $mutate(['action'=>'finalize_review','score_a'=>'1','score_b'=>'0','attendance_reviewed'=>'1','player_ids'=>['1','2']]);trackingCheck($read()['status']==='finished','Conferencia nao finalizou Start');
    trackingCheck((int)$pdo->query("SELECT COUNT(*) FROM match_attendance WHERE match_id=$id AND status='present' AND points=1")->fetchColumn()===2,'Participacao diferente de um por confirmado');
    $mutate(['action'=>'undo_event','event_id'=>(string)$pdo->query("SELECT MIN(id) FROM live_match_events WHERE match_id=$id")->fetchColumn()]);trackingCheck((int)$read()['score_a']===1,'Alterou evento apos historico');
    trackingCheck(str_contains(trackingRoute($routes.'partidas/show.php',[],['id'=>$id]),'Eventos da partida'),'Historico final perdeu eventos');
    file_put_contents($root.'/_deploy/friendly-start-dashboard-preview.html',trackingRoute($routes.'competicoes/view.php',[],['id'=>$competitionId]));

    $fullSlots=['GO'=>1,'ZC1'=>1,'ZC2'=>1,'LE'=>1,'LD'=>1,'VOL1'=>1,'VOL2'=>1,'MAT1'=>1,'PTE'=>1,'PTD'=>1,'CA1'=>1];
    $pdo->prepare("UPDATE team_profile SET custom_slots_json=?,starters_count=11 WHERE id=1")->execute([json_encode($fullSlots)]);
    matchLineupSaveFieldSnapshot($pdo,$next,true);$fullSetup=matchLineupFieldSetupForMatch($pdo,matchAgendaGet($pdo,$next));$flatSlots=matchLineupFlatSlots($fullSetup);
    for($n=6;$n<=13;$n++)$pdo->prepare("INSERT INTO players(id,name,nickname,status) VALUES(?,?,?,'active')")->execute([$n,'Jogador de campo '.$n,'Atleta '.$n]);
    $pdo->prepare('DELETE FROM match_lineup WHERE match_id=?')->execute([$next]);
    foreach([1,2,5,6,7,8,9,10,11,12,13]as$i=>$playerId){$slot=$flatSlots[$i];matchLineupSavePlayer($pdo,$next,$playerId,'starter',$slot[0],$slot[1]);}
    $pdo->exec("UPDATE matches SET status='live' WHERE id=$next");file_put_contents($root.'/_deploy/friendly-start-full-live-preview.html',trackingRoute($routes.'partidas/index.php'));
    file_put_contents($fixture.'/test-plan','Plano Gratis');$project=['plan_name'=>'Plano Gratis','billing_cycle'=>'free'];
    $pdo->exec("UPDATE matches SET status='live' WHERE id=$next");
    $free=trackingRoute($routes.'partidas/index.php');trackingCheck(!str_contains($free,'Placar e campo')&&!str_contains($free,'data-live-event='),'Gratis recebeu recurso do Start');
    trackingRoute($routes.'partidas/free_match_action.php',['_csrf'=>'test','id'=>$next,'revision'=>'0','action'=>'player_event','player_id'=>'1','event_type'=>'goal']);trackingCheck((int)$pdo->query('SELECT COUNT(*) FROM live_match_events WHERE match_id='.$next)->fetchColumn()===0,'POST direto liberou eventos no Gratis');
    echo "PASS: Amistoso Start agenda sem copia, prepara/confirma, dois modos, eventos atomicos, reserva, CSRF/permissoes, reenvio, rollback, encerramento em revisao, proxima liberada, participacao e Gratis preservado.\n";
} finally {
    $pdo->exec('DROP DATABASE IF EXISTS `'.$database.'`');
    if (is_dir($fixture)) {
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($fixture,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($files as $file) $file->isDir()?rmdir($file->getPathname()):unlink($file->getPathname());
        rmdir($fixture);
    }
}
