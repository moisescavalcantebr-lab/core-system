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
$database = 'test_agenda_addon_'.bin2hex(random_bytes(5));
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
    mkdir($fixture.'/web/admin/agenda',0700,true);foreach(glob($root.'/modules/agenda_futebol/web/admin/agenda/*.php')as$file)copy($file,$fixture.'/web/admin/agenda/'.basename($file));
    foreach(['agenda_futebol','partidas','competicoes']as$slug){mkdir($fixture.'/modules/'.$slug,0700,true);copy($root.'/modules/'.$slug.'/module.json',$fixture.'/modules/'.$slug.'/module.json');}
    $bootstrap=file_get_contents($fixture.'/app/bootstrap/project_bootstrap.php');$bootstrap=str_replace('function projectPlanLimit($key,$default=0){return 100;}','function projectPlanLimit($key,$default=0){return $key==="matches_scheduled_per_competition"?(is_file(PROJECT_PATH."/schedule-limit")?(int)file_get_contents(PROJECT_PATH."/schedule-limit"):0):100;}',$bootstrap);file_put_contents($fixture.'/app/bootstrap/project_bootstrap.php',$bootstrap);
    $pdo->exec("INSERT INTO competitions(id,name,context,type,status) VALUES(2,'Campeonato','external','championship','active')");$future=matchAgendaNow()->modify('+2 days')->setTime(8,0);$ids=[];
    for($i=0;$i<20;$i++){$competition=$i<15?1:2;$result=trackingRoute($routes.'partidas/store.php',['_csrf'=>'test','competition_id'=>$competition,'participant_a'=>'Meu Time','participant_b'=>'Visitante '.$i,'match_date'=>$future->modify('+'.($i*2).' hours')->format('Y-m-d\TH:i'),'status'=>'scheduled']);$ids[]=(int)$pdo->query('SELECT MAX(id) FROM matches')->fetchColumn();}
    trackingCheck((int)$pdo->query('SELECT COUNT(*) FROM matches')->fetchColumn()===20,'Agendamentos continuam limitados a quatro');
    $agenda=trackingRoute($routes.'agenda/index.php');trackingCheck(substr_count($agenda,'class="agenda-game"')===12&&str_contains($agenda,'Página 1 de 2'),'Agenda sem paginacao');file_put_contents($root.'/_deploy/agenda-addon-index-preview.html',$agenda);
    $page2=trackingRoute($routes.'agenda/index.php',[],['page'=>2]);trackingCheck(substr_count($page2,'class="agenda-game"')===8,'Pagina dois incorreta');
    $filtered=trackingRoute($routes.'agenda/index.php',[],['competition_id'=>2]);trackingCheck(substr_count($filtered,'class="agenda-game"')===5&&!str_contains($filtered,'Visitante 0<'),'Filtro misturou competicoes');
    $panel=trackingRoute($routes.'competicoes/view.php',[],['id'=>1]);preg_match('~<section class="c-card c-upcoming-card[^>]*>(.*?)</section>~s',$panel,$central);trackingCheck(isset($central[1])&&str_contains($central[1],'Visitante 0')&&!str_contains($central[1],'Visitante 1')&&!preg_match('/<(a|button|form)\b/',$central[1]),'Painel nao mostra apenas a proxima sem acoes');file_put_contents($root.'/_deploy/agenda-addon-competition-preview.html',$panel);
    $choose=trackingRoute($routes.'agenda/create.php');file_put_contents($root.'/_deploy/agenda-addon-create-preview.html',$choose);trackingCheck(str_contains($choose,'agendaCreateCompetition'),'Criar nao permite escolher competicao');trackingCheck(str_contains(trackingRoute($routes.'agenda/create.php',[],['competition_id'=>2]),'create.php?competition_id=2'),'Escolha nao reutiliza formulario de partida');
    trackingCheck(str_contains(trackingRoute($routes.'test-menu.php'),'admin/agenda/index.php'),'Addon nao aparece no menu');trackingCheck(str_contains(trackingRoute($routes.'agenda/index.php',[],[],2),'Acesso negado'),'Cliente acessa Agenda administrativa');
    $first=$ids[0];$pdo->prepare("INSERT INTO match_confirmations(match_id,player_id,status,finance_entry_id) VALUES(?,1,'confirmed',999)")->execute([$first]);
    $protected=trackingRoute($routes.'agenda/index.php');trackingCheck(str_contains($protected,'Possui vínculo financeiro')&&!str_contains($protected,'delete.php?id='.$first.'"'),'Agenda permite excluir jogo vinculado');trackingRoute($routes.'partidas/delete.php',['_csrf'=>'test'],['id'=>$first]);trackingCheck((int)$pdo->query('SELECT COUNT(*) FROM matches WHERE id='.$first)->fetchColumn()===1,'Servidor apagou vinculo financeiro');
    $last=$ids[19];$deleted=trackingRoute($routes.'partidas/delete.php',['_csrf'=>'test'],['id'=>$last]);trackingCheck(str_contains($deleted,'/agenda/index.php?competition_id=2')&&!(int)$pdo->query('SELECT COUNT(*) FROM matches WHERE id='.$last)->fetchColumn(),'Exclusao nao voltou a agenda');
    $edit=trackingRoute($routes.'partidas/update.php',['_csrf'=>'test','participant_b'=>'Adversario corrigido','match_date'=>$future->format('Y-m-d\TH:i'),'form_intent'=>'schedule'],['id'=>$first]);trackingCheck(str_contains($edit,'/agenda/index.php?competition_id=1'),'Edicao nao retorna para Agenda');
    matchAgendaAction($pdo,$first,'prepare');matchAgendaAction($pdo,$first,'confirm');matchAgendaAction($pdo,$first,'start');freeMatchAction($pdo,$first,['action'=>'close','revision'=>'0','score_a'=>'1','score_b'=>'0'],991);
    $review=trackingRoute($routes.'agenda/index.php',[],['status'=>'review']);trackingCheck(substr_count($review,'class="agenda-game"')===1&&str_contains($review,'>Conferir</a>')&&!str_contains($review,'>Excluir</button>'),'Conferencia ausente ou permite excluir');file_put_contents($root.'/_deploy/agenda-addon-review-preview.html',$review);
    // Optional configured capacity is per competition and still enforced at creation.
    file_put_contents($fixture.'/schedule-limit','1');$before=(int)$pdo->query('SELECT COUNT(*) FROM matches')->fetchColumn();trackingRoute($routes.'partidas/store.php',['_csrf'=>'test','competition_id'=>2,'participant_a'=>'Meu Time','participant_b'=>'Limite','match_date'=>$future->modify('+10 days')->format('Y-m-d\TH:i')]);trackingCheck((int)$pdo->query('SELECT COUNT(*) FROM matches')->fetchColumn()===$before,'Limite configurado por competicao ignorado');
    // Scheduling offers one current workspace per supported category; history spans closed events.
    $pdo->exec("INSERT INTO competitions(id,name,context,type,status) VALUES(3,'Campeonato antigo','external','championship','finished'),(4,'Torneio individual antigo','external','tournament','active'),(5,'Treino','internal','training','active'),(6,'Campeonato futuro','external','championship','draft')");
    $chooser=trackingRoute($routes.'agenda/create.php');
    trackingCheck(str_contains($chooser,'value="2">Campeonato</option>')&&str_contains($chooser,'value="5">Treino</option>')&&!str_contains($chooser,'value="3"')&&!str_contains($chooser,'value="4"')&&!str_contains($chooser,'value="6"'),'Categorias nao resolvem o evento atual');
    trackingCheck(!str_contains(trackingRoute($routes.'agenda/create.php',[],['competition_id'=>4]),'REDIRECT:'),'Agenda cria partida em tipo legado');
    $pdo->exec('UPDATE matches SET status="finished",score_a=3,score_b=1,competition_id=3 WHERE id='.(int)$ids[18]);
    $finished=trackingRoute($routes.'agenda/index.php',[],['status'=>'finished','competition_type'=>'championship']);
    trackingCheck(str_contains($finished,'Partidas finalizadas')&&str_contains($finished,'Campeonato antigo')&&str_contains($finished,'Visitante 18')&&str_contains($finished,'Placar final')&&!str_contains($finished,'>Acompanhar</a>')&&!str_contains($finished,'>Excluir</button>'),'Historico centralizado incorreto');
    file_put_contents($root.'/_deploy/agenda-addon-finished-preview.html',$finished);
    $byType=trackingRoute($routes.'agenda/index.php',[],['competition_type'=>'championship']);
    trackingCheck(str_contains($byType,'Visitante 15')&&!str_contains($byType,'Visitante 0<'),'Filtro de categoria misturou partidas');
    file_put_contents($root.'/_deploy/agenda-addon-create-preview.html',$chooser);
    file_put_contents($fixture.'/test-plan','Plano Gratis');$project=['plan_name'=>'Plano Gratis','billing_cycle'=>'free'];$free=trackingRoute($routes.'agenda/index.php');trackingCheck(!str_contains($free,'<option value="2"'),'Gratis lista campeonato');$freeCreate=trackingRoute($routes.'agenda/create.php',[],['competition_id'=>2]);trackingCheck(!str_contains($freeCreate,'create.php?competition_id=2')&&!str_contains($freeCreate,'<option value="2"'),'Gratis cria partida em campeonato pela Agenda');
    echo "PASS: addon sem novas tabelas, mais de quatro agendamentos, paginacao, filtros, menu, painel limpo, criacao reutilizada, acoes protegidas e Gratis preservado.\n";
} finally {
    $pdo->exec('DROP DATABASE IF EXISTS `'.$database.'`');
    if (is_dir($fixture)) {
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($fixture,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($files as $file) $file->isDir()?rmdir($file->getPathname()):unlink($file->getPathname());
        rmdir($fixture);
    }
}
