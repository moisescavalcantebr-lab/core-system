<?php
declare(strict_types=1);
require_once dirname(__DIR__,2).'/app/tests/database_config.php';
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
$db = (coreTestConfig($root))['db'];
$pdo = new PDO('mysql:host='.$db['host'].';charset=utf8mb4',$db['user'],$db['pass'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$database = 'test_agenda_lifecycle_'.bin2hex(random_bytes(5));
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

    $pdo->exec("INSERT INTO team_roster(player_id,status,team_key,selection_role) VALUES(5,'active','time_1','reserve')");
    $pdo->exec("ALTER TABLE live_match_events MODIFY event_type ENUM('goal','yellow_card') NOT NULL DEFAULT 'goal'");
    $pdo->exec("INSERT INTO live_match_events(match_id,player_id,event_type,team_key,created_by_user_id) VALUES(0,1,'goal','team_1',991)");$legacy=$pdo->query('SELECT * FROM live_match_events WHERE match_id=0')->fetch(PDO::FETCH_ASSOC);friendlyEventEnsureSchema($pdo);trackingCheck($pdo->query('SELECT * FROM live_match_events WHERE match_id=0')->fetch(PDO::FETCH_ASSOC)===$legacy,'Migracao de enum alterou evento antigo');
    $project=['plan_name'=>'Plano Start','billing_cycle'=>'monthly'];
    function getSetting($key,$default=null){global $fixture;return $key==='friendly_cards_enabled'&&is_file($fixture.'/cards-setting')?trim(file_get_contents($fixture.'/cards-setting')):$default;}
    file_put_contents($fixture.'/cards-setting','1');
    file_put_contents($fixture.'/app/bootstrap/project_bootstrap.php','function getSetting($key,$default=null){return $key==="friendly_cards_enabled"&&is_file(PROJECT_PATH."/cards-setting")?trim(file_get_contents(PROJECT_PATH."/cards-setting")):$default;}',FILE_APPEND);
    $pdo->exec("REPLACE INTO competitions(id,name,context,type,status) VALUES(1,'Amistoso','external','friendly','active'),(2,'Copa','external','championship','active'),(3,'Treino','internal','training','active')");
    $future=matchAgendaNow()->modify('+3 days')->setTime(10,0);
    $insert=function(int $competition,DateTimeImmutable $date,string $status='scheduled',string $prep='none')use($pdo):int{
        $pdo->prepare('INSERT INTO matches(competition_id,participant_a,participant_b,match_date,status,preparation_state) VALUES(?,?,?,?,?,?)')->execute([$competition,'Sabia FC','Visitante '.$competition,$date->format('Y-m-d H:i:s'),$status,$prep]);return (int)$pdo->lastInsertId();
    };
    $first=$insert(1,$future);$later=$insert(2,$future->modify('+2 hours'),'scheduled','none');
    $read=fn(int $id)=>matchAgendaGet($pdo,$id);
    trackingCheck((int)matchAgendaNext($pdo)['id']===$first,'Jogo posterior preparado passou a frente do anterior');
    $page=trackingRoute($routes.'partidas/index.php');trackingCheck(str_contains($page,'Nenhuma partida pronta')&&!str_contains($page,'start.php?id='.$later),'Proxima partida vazia ou inicio posterior liberado');file_put_contents($root.'/_deploy/agenda-next-preview.html',$page);
    $agenda=trackingRoute($routes.'competicoes/view.php',[],['id'=>1]);trackingCheck(str_contains($agenda,'Próxima partida da competição')&&!str_contains($agenda,'Ver na agenda')&&!str_contains($agenda,'Visitante 2'),'Competicao nao manteve apenas seus agendamentos');file_put_contents($root.'/_deploy/agenda-central-preview.html',$agenda);
    trackingCheck(str_contains(trackingRoute($routes.'partidas/agenda.php'),'REDIRECT:'.PROJECT_URL.'/admin/partidas/index.php'),'Link antigo nao redireciona');
    trackingRoute($routes.'partidas/start.php',['_csrf'=>'test'],['id'=>$later]);trackingCheck($read($later)['status']==='scheduled','Iniciou jogo posterior por POST direto');
    $rejected=function(callable $fn,string $msg){try{$fn();}catch(DomainException $e){return;}throw new RuntimeException($msg);};
    $rejected(fn()=>matchAgendaValidateSchedule($pdo,$future->modify('+119 minutes')->format('Y-m-d H:i:s')),'Permitiu conflito entre competicoes');
    $rejected(fn()=>matchAgendaValidateSchedule($pdo,$future->modify('-119 minutes')->format('Y-m-d H:i:s')),'Permitiu conflito anterior');
    trackingCheck(matchAgendaValidateSchedule($pdo,$future->format('Y-m-d H:i:s'),$first)===$future->format('Y-m-d H:i:s'),'Edicao conflita consigo mesma');
    trackingCheck(matchAgendaValidateSchedule($pdo,$future->modify('-2 hours')->format('Y-m-d H:i:s'))===$future->modify('-2 hours')->format('Y-m-d H:i:s'),'Limite exato de duas horas bloqueado');
    $count=(int)$pdo->query('SELECT COUNT(*) FROM matches')->fetchColumn();
    trackingRoute($routes.'partidas/store.php',['_csrf'=>'test','competition_id'=>2,'participant_a'=>'Meu Time','participant_b'=>'Conflito','match_date'=>$future->modify('+1 hour')->format('Y-m-d\TH:i'),'status'=>'scheduled']);trackingCheck((int)$pdo->query('SELECT COUNT(*) FROM matches')->fetchColumn()===$count,'Criacao ignorou conflito');
    trackingRoute($routes.'partidas/update.php',['_csrf'=>'test','participant_a'=>'Sabia FC','participant_b'=>'Novo','match_date'=>$future->modify('+1 hour')->format('Y-m-d\TH:i'),'form_intent'=>'schedule'],['id'=>$first]);trackingCheck($read($first)['match_date']===$future->format('Y-m-d H:i:s'),'Edicao ignorou conflito');
    $pdo->exec("UPDATE matches SET preparation_state='none' WHERE id=".$later);
    matchAgendaAction($pdo,$first,'prepare');trackingCheck((int)$pdo->query('SELECT COUNT(*) FROM match_lineup WHERE player_id IN (3,4) AND match_id='.$first)->fetchColumn()===0,'Amistoso copiou Time2');matchAgendaAction($pdo,$first,'confirm');matchAgendaAction($pdo,$first,'start');
    trackingCheck($read($first)['started_at']!==null,'Inicio real nao registrado');
    $live=trackingRoute($routes.'partidas/index.php');trackingCheck(!str_contains($live,'Placar e campo')&&!str_contains($live,'data-live-event=')&&!str_contains($live,' data-simple-card '),'Amistoso nao simplificado');file_put_contents($root.'/_deploy/agenda-simple-live-preview.html',$live);
    $rejected(fn()=>friendlyEventAction($pdo,$first,['action'=>'player_event','revision'=>'0','player_id'=>'1','event_type'=>'goal'],991),'POST reativou campo do Amistoso');
    $result=freeMatchAction($pdo,$first,['action'=>'save','revision'=>'0','score_a'=>'2','score_b'=>'1','yellow_cards_a'=>'1'],991);trackingCheck((int)$result['yellow_cards_a']===1,'Cartoes agregados nao salvos');
    $result=freeMatchAction($pdo,$first,['action'=>'close','revision'=>(string)$result['live_revision'],'score_a'=>'2','score_b'=>'1'],991);trackingCheck($result['status']==='review'&&(int)matchAgendaNext($pdo)['id']===$later,'Encerramento nao liberou proxima');trackingCheck((int)$pdo->query('SELECT COUNT(*) FROM match_attendance')->fetchColumn()===0,'Encerramento validou participacao');
    // Existing event records remain available for conference and can be reversed without deletion.
    $pdo->prepare("INSERT INTO live_match_events(match_id,player_id,event_type,team_key,created_by_user_id) VALUES(?,1,'goal','team_1',991)")->execute([$first]);$legacyId=(int)$pdo->lastInsertId();
    $result=friendlyEventAction($pdo,$first,['action'=>'undo_event','revision'=>(string)$result['live_revision'],'event_id'=>(string)$legacyId],991);
    trackingCheck($pdo->query('SELECT revoked_at FROM live_match_events WHERE id='.$legacyId)->fetchColumn()!==null,'Simplificacao apagou ou impediu correcao de evento anterior');
    // Cancellation requires permission, CSRF, revision and reason; linked deposits survive.
    $pdo->prepare('UPDATE match_confirmations SET finance_entry_id=999 WHERE match_id=?')->execute([$first]);
    $cancel=['_csrf'=>'test','id'=>$first,'action'=>'cancel','revision'=>(string)$result['live_revision'],'reason'=>'Jogo nao realizado'];
    trackingRoute($routes.'partidas/review_action.php',[...$cancel,'_csrf'=>'bad']);trackingRoute($routes.'partidas/review_action.php',$cancel,[],2);trackingRoute($routes.'partidas/review_action.php',[...$cancel,'reason'=>'']);trackingCheck($read($first)['status']==='review','Cancelamento sem motivo ou permissao');
    trackingRoute($routes.'partidas/review_action.php',$cancel);trackingCheck($read($first)['status']==='canceled'&&$read($first)['cancellation_reason']==='Jogo nao realizado','Cancelamento nao auditado');trackingCheck((int)$pdo->query('SELECT COUNT(*) FROM match_confirmations WHERE finance_entry_id=999')->fetchColumn()===3,'Cancelamento apagou vinculo financeiro');
    // Full 24h, not midnight; scheduled and live references are different.
    $now=matchAgendaNow();$recent=$insert(1,$now->modify('-23 hours -59 minutes'));$due=$insert(1,$now->modify('-24 hours'));$running=$insert(2,$now->modify('-5 days'),'live');$pdo->prepare('UPDATE matches SET started_at=?,score_a=3,score_b=2 WHERE id=?')->execute([$now->modify('-23 hours')->format('Y-m-d H:i:s'),$running]);
    $late=$insert(3,$now->modify('-2 days'),'live');$pdo->prepare('UPDATE matches SET started_at=?,score_a=1,score_b=0 WHERE id=?')->execute([$now->modify('-24 hours')->format('Y-m-d H:i:s'),$late]);
    $before=$pdo->query('SELECT * FROM match_lineup ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
    trackingCheck(matchAgendaProcessTimeouts($pdo,$now)===2,'Prazo exato nao respeitado');trackingCheck($read($recent)['status']==='scheduled'&&$read($running)['status']==='live','Virada do dia ou data agendada encerrou jogo cedo');trackingCheck($read($due)['review_source']==='timeout_scheduled'&&$read($late)['review_source']==='timeout_live'&&(int)$read($late)['score_a']===1,'Timeout perdeu referencia ou placar');
    trackingCheck(matchAgendaProcessTimeouts($pdo,$now)===0,'Timeout repetido');trackingCheck($before===$pdo->query('SELECT * FROM match_lineup ORDER BY id')->fetchAll(PDO::FETCH_ASSOC),'Timeout alterou escalacao');trackingCheck((int)$pdo->query('SELECT COUNT(*) FROM match_attendance')->fetchColumn()===0,'Timeout criou participacao');
    $review=trackingRoute($routes.'partidas/review.php',[],['id'=>$late]);trackingCheck(str_contains($review,'automaticamente')&&str_contains($review,'value="1"'),'Revisao nao identifica timeout ou placar');file_put_contents($root.'/_deploy/agenda-review-preview.html',$review);
    // Prevent late writes from reviving automatically closed games, including non-friendly handlers.
    trackingRoute($routes.'partidas/live_update.php',['_csrf'=>'test','action'=>'score','score_a'=>'99'],['id'=>$late]);trackingCheck($read($late)['status']==='review'&&(int)$read($late)['score_a']===1,'Atualizacao tardia alterou partida em revisao');
    $reschedule=['_csrf'=>'test','id'=>$due,'action'=>'reschedule','revision'=>(string)$read($due)['live_revision'],'participant_b'=>'Novo adversario','venue'=>'Campo','notes'=>'Teste','match_date'=>$future->modify('+2 days')->format('Y-m-d\TH:i')];
    trackingRoute($routes.'partidas/review_action.php',$reschedule);trackingCheck($read($due)['status']==='scheduled'&&$read($due)['preparation_state']==='none','Reagendamento nao voltou a preparacao');
    $pdo->exec("INSERT INTO classification_tables(competition_id,name,active_fields,status) VALUES(3,'Ranking treino','[\"name\",\"points\"]','active')");
    $final=freeMatchAction($pdo,$late,['action'=>'finalize_review','revision'=>(string)$read($late)['live_revision'],'score_a'=>'1','score_b'=>'0','attendance_reviewed'=>'1','player_ids'=>[1,2]],991);trackingCheck($final['status']==='finished'&&(int)$pdo->query('SELECT COUNT(*) FROM match_attendance WHERE status=\'present\'')->fetchColumn()===2,'Conferencia de timeout nao validou participacao');
    // Free also sees unprepared next match, but no cards/field.
    $pdo->exec("UPDATE matches SET status='canceled' WHERE status IN ('live','scheduled')");$freeId=$insert(1,$future);file_put_contents($fixture.'/test-plan','Plano Gratis');$project=['plan_name'=>'Plano Gratis','billing_cycle'=>'free'];$freePage=trackingRoute($routes.'partidas/index.php');trackingCheck(str_contains($freePage,'Nenhuma partida pronta'),'Gratis continua vazio sem escalacao');
    matchAgendaAction($pdo,$freeId,'prepare');matchAgendaAction($pdo,$freeId,'confirm');matchAgendaAction($pdo,$freeId,'start');$freeLive=trackingRoute($routes.'partidas/index.php');trackingCheck(!str_contains($freeLive,'name="yellow_cards_a"')&&!str_contains($freeLive,'Placar e campo'),'Gratis recebeu cartoes ou campo');
    file_put_contents($root.'/_deploy/agenda-free-live-preview.html',$freeLive);
    require __DIR__.'/football_lineup_eligibility_cases.php';
    echo "PASS: agenda global, filtros, ordem cronologica, intervalo 2h, Time1, placar simples, cartoes por plano, timeout 24h, revisao sem pontos, cancelamento auditado, reagendamento e preservacao financeira.\n";
} finally {
    $pdo->exec('DROP DATABASE IF EXISTS `'.$database.'`');
    if (is_dir($fixture)) {
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($fixture,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($files as $file) $file->isDir()?rmdir($file->getPathname()):unlink($file->getPathname());
        rmdir($fixture);
    }
}
