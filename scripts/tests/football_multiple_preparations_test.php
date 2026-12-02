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
$database = 'test_multiple_preparations_'.bin2hex(random_bytes(5));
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



    $project=['plan_name'=>'Plano Start','billing_cycle'=>'monthly'];
    $pdo->exec("INSERT INTO competitions(id,name,context,type,status) VALUES(2,'Campeonato','external','championship','active')");
    $date=matchAgendaNow()->modify('+2 days')->setTime(10,0);$ids=[];
    for($n=0;$n<6;$n++){$pdo->prepare("INSERT INTO matches(competition_id,participant_a,participant_b,match_date,status,lineup_mode) VALUES(?,'Meu Time',?,?,'scheduled','team_roster')")->execute([$n%2?2:1,'Adversario '.$n,$date->modify('+'.($n*2).' hours')->format('Y-m-d H:i:s')]);$ids[]=(int)$pdo->lastInsertId();}
    $reject=function(callable $fn,string $message){try{$fn();}catch(DomainException $e){return;}throw new RuntimeException($message);};
    foreach(array_slice($ids,0,4) as $id)matchAgendaAction($pdo,$id,'prepare');trackingCheck(matchAgendaPreparationCount($pdo)===4,'Nao permitiu quatro preparacoes');
    $empty=trackingRoute($routes.'partidas/index.php');trackingCheck(str_contains($empty,'Nenhuma partida pronta')&&!str_contains($empty,'form action="'.PROJECT_URL.'/admin/partidas/start.php')&&!str_contains($empty,'match-upcoming-panel'),'Partidas ainda lista agendamentos sem confirmacao');
    matchAgendaAction($pdo,$ids[1],'confirm');trackingCheck((int)matchAgendaNextReady($pdo)['id']===$ids[1],'Primeira confirmada nao foi escolhida com anterior em rascunho');$readyOnly=trackingRoute($routes.'partidas/index.php');trackingCheck(str_contains($readyOnly,'start.php?id='.$ids[1])&&!str_contains($readyOnly,'start.php?id='.$ids[0]),'Tela diverge da primeira pronta');
    $saved=[];foreach(array_slice($ids,0,4)as$id)$saved[$id]=$pdo->query('SELECT * FROM match_lineup WHERE match_id='.$id.' ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
    $reject(fn()=>matchAgendaAction($pdo,$ids[4],'prepare'),'Permitiu quinta preparacao');
    matchAgendaAction($pdo,$ids[1],'confirm');trackingCheck(matchAgendaEditBegin($pdo,$ids[1]),'Nao editou preparacao paralela');$pdo->commit();matchAgendaAction($pdo,$ids[1],'confirm');matchAgendaAction($pdo,$ids[0],'confirm');
    $list=trackingRoute($routes.'partidas/index.php');trackingCheck(substr_count($list,'class="match-upcoming-item"')===0&&substr_count($list,'form action="'.PROJECT_URL.'/admin/partidas/start.php')===1,'Lista nao limita quatro ou permite varios inicios');file_put_contents($root.'/_deploy/multiple-preparations-preview.html',$list);
    $blocked=trackingRoute($routes.'partidas/lineup.php',[],['id'=>$ids[4]]);trackingCheck(str_contains($blocked,'4 partidas em preparacao')&&!str_contains($blocked,'Existe outra partida'),'Mensagem de limite incorreta');
    $reject(fn()=>matchAgendaAction($pdo,$ids[1],'start'),'Iniciou fora de ordem');matchAgendaAction($pdo,$ids[0],'start');$reject(fn()=>matchAgendaAction($pdo,$ids[1],'start'),'Permitiu dois jogos em andamento');
    // The live game no longer occupies a preparation slot; future lineups stay editable.
    matchAgendaAction($pdo,$ids[4],'prepare');trackingCheck(matchAgendaPreparationCount($pdo)===4,'Nao preparou futura com um jogo ao vivo');matchAgendaAction($pdo,$ids[2],'confirm');trackingCheck(matchAgendaEditBegin($pdo,$ids[2]),'Partida ao vivo bloqueou edicao de outra');$pdo->commit();
    foreach(array_slice($ids,0,4)as$id)trackingCheck($saved[$id]===$pdo->query('SELECT * FROM match_lineup WHERE match_id='.$id.' ORDER BY id')->fetchAll(PDO::FETCH_ASSOC),'Preparacao de outra partida alterou snapshot');
    $live=trackingRoute($routes.'partidas/index.php');trackingCheck(substr_count($live,'class="match-upcoming-item"')===0&&!str_contains($live,'form action="'.PROJECT_URL.'/admin/partidas/start.php'),'Tela ao vivo mostra preparacoes futuras ou liberou outro inicio');file_put_contents($root.'/_deploy/multiple-preparations-live-preview.html',$live);
    freeMatchAction($pdo,$ids[0],['action'=>'close','revision'=>'0','score_a'=>'1','score_b'=>'0'],991);matchAgendaAction($pdo,$ids[1],'start');trackingCheck((int)$pdo->query("SELECT COUNT(*) FROM matches WHERE status='live'")->fetchColumn()===1,'Revisao nao liberou unico proximo jogo');
    // Concurrent requests competing for the fourth slot must not exceed the limit.
    $pdo->exec("UPDATE matches SET status='canceled',preparation_state='none'");foreach(array_slice($ids,0,3)as$id)$pdo->exec("UPDATE matches SET status='scheduled',preparation_state='draft' WHERE id=".$id);
    $candidates=array_slice($ids,4,2);foreach($candidates as$id)$pdo->exec("UPDATE matches SET status='scheduled',preparation_state='none' WHERE id=".$id);
    $processes=[];foreach($candidates as$id){$post=['_csrf'=>'test','id'=>$id,'action'=>'prepare'];$code='$_SERVER["REQUEST_METHOD"]="POST";$_POST='.var_export($post,true).';$_GET=[];$actor=1;require '.var_export($routes.'partidas/agenda_action.php',true).';';$proc=proc_open([PHP_BINARY,'-r',$code],[1=>['pipe','w'],2=>['pipe','w']],$pipes);$processes[]=[$proc,$pipes];}
    foreach($processes as[$proc,$pipes]){$out=stream_get_contents($pipes[1]);$err=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);trackingCheck(proc_close($proc)===0&&$err==='','Falha de concorrencia '.$err);}
    trackingCheck(matchAgendaPreparationCount($pdo)===4,'Concorrencia ultrapassou quatro preparacoes');
    $pdo->exec("UPDATE matches SET status='scheduled',preparation_state='none',started_at=NULL");matchAgendaAction($pdo,$ids[0],'prepare');matchAgendaAction($pdo,$ids[1],'prepare');matchAgendaAction($pdo,$ids[1],'confirm');matchAgendaAction($pdo,$ids[1],'start');trackingCheck($pdo->query('SELECT status FROM matches WHERE id='.$ids[1])->fetchColumn()==='live'&&$pdo->query('SELECT preparation_state FROM matches WHERE id='.$ids[0])->fetchColumn()==='draft','Rascunho anterior bloqueou a primeira pronta');
    echo "PASS: quatro preparacoes independentes, edicao com jogo ao vivo, limite atomico, snapshots preservados, sem agendamentos em Partidas e apenas uma partida pronta para iniciar.\n";
} finally {
    $pdo->exec('DROP DATABASE IF EXISTS `'.$database.'`');
    if (is_dir($fixture)) {
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($fixture,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($files as $file) $file->isDir()?rmdir($file->getPathname()):unlink($file->getPathname());
        rmdir($fixture);
    }
}
