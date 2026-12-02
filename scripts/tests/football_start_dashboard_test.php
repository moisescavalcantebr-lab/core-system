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
$database = 'test_start_dashboard_'.bin2hex(random_bytes(5));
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
    mkdir($fixture.'/web/admin/player',0700,true);foreach(glob($root.'/modules/partidas/web/admin/player/*.php')as$file)copy($file,$fixture.'/web/admin/player/'.basename($file));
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
    preg_match('/<style>(.*?)<\/style>/s',file_get_contents($root.'/bases/futebol/web/admin/dashboard.php'),$dashboardCss);$css.=$dashboardCss[1]??'';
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


    define('PROJECT_PATH',$fixture);
    $project=['plan_name'=>'Plano Start','billing_cycle'=>'monthly'];
    mkdir($fixture.'/modules/meu_time',0700,true);foreach(['module.json','dashboard.php','dashboard_start.php']as$file)copy($root.'/modules/meu_time/'.$file,$fixture.'/modules/meu_time/'.$file);
    foreach(['financeiro','financeiro_futebol']as$slug){mkdir($fixture.'/modules/'.$slug,0700,true);copy($root.'/modules/'.$slug.'/module.json',$fixture.'/modules/'.$slug.'/module.json');$pdo->exec(file_get_contents($root.'/modules/'.$slug.'/database/schema.sql'));}
    mkdir($fixture.'/web/admin/financeiro',0700,true);foreach(['financeiro','financeiro_futebol']as$slug)foreach(glob($root.'/modules/'.$slug.'/web/admin/financeiro/*.php')as$file)copy($file,$fixture.'/web/admin/financeiro/'.basename($file));
    mkdir($fixture.'/web/admin/jogadores',0700,true);copy($root.'/modules/jogadores/web/admin/jogadores/participation_helpers.php',$fixture.'/web/admin/jogadores/participation_helpers.php');
    file_put_contents($fixture.'/web/admin/test-start-dashboard.php','<?php require __DIR__."/../../app/bootstrap/project_bootstrap.php";requireProjectAdmin();$panel=require PROJECT_PATH."/modules/meu_time/dashboard.php";$content="";$group=$_GET["dashboard_group"]??"futebol";if(isset($panel["html"]))$content=$panel["html"];else foreach($panel as$item)if(($item["group"]??"")===$group)$content.=$item["html"]??"";require APP_PATH."/views/layout_admin.php";');
    $pdo->exec("INSERT INTO competitions(id,name,context,type,status,initial_points,cards_enabled) VALUES(1,'Amistosos da temporada','external','friendly','active',0,0),(2,'Copa do Meu Time','external','championship','active',7,1),(3,'Campeonato anterior','external','championship','finished',0,0),(4,'Treino do elenco','internal','training','active',0,0)");
    $now=matchAgendaNow();$insert=$pdo->prepare('INSERT INTO matches(competition_id,participant_a,participant_b,match_date,status,score_a,score_b,preparation_state,started_at,yellow_cards_a) VALUES(?,?,?,?,?,?,?,?,?,?)');$friendlyIds=[];
    for($n=0;$n<5;$n++){$insert->execute([1,'Meu Time','Amistoso '.$n,$now->modify('-'.($n+2).' days')->format('Y-m-d H:i:s'),'finished',1,0,'none',null,0]);$friendlyIds[]=(int)$pdo->lastInsertId();}
    $insert->execute([2,'Meu Time','Final conferido',$now->modify('-1 day')->format('Y-m-d H:i:s'),'finished',2,0,'none',null,1]);$finished=(int)$pdo->lastInsertId();
    $insert->execute([4,'Time 1','Time 2',$now->modify('-1 hour')->format('Y-m-d H:i:s'),'finished',5,3,'none',null,0]);$training=(int)$pdo->lastInsertId();
    $insert->execute([2,'Meu Time','Resultado em revisao',$now->format('Y-m-d H:i:s'),'review',9,0,'none',null,8]);
    $insert->execute([1,'Meu Time','Pronta confirmada',$now->modify('+4 hours')->format('Y-m-d H:i:s'),'scheduled',null,null,'confirmed',null,0]);$ready=(int)$pdo->lastInsertId();
    $insert->execute([2,'Meu Time','Antes mas sem escalação',$now->modify('+2 hours')->format('Y-m-d H:i:s'),'scheduled',null,null,'none',null,0]);
    $insert->execute([2,'Meu Time','Esquecida',$now->modify('-25 hours')->format('Y-m-d H:i:s'),'scheduled',null,null,'none',null,0]);
    $insert->execute([2,'Meu Time','Ao vivo',$now->format('Y-m-d H:i:s'),'live',2,1,'none',$now->modify('-30 minutes')->format('Y-m-d H:i:s'),0]);$live=(int)$pdo->lastInsertId();
    foreach([1,2]as$player)foreach([$friendlyIds[0],$finished,$training]as$match)$pdo->prepare("INSERT INTO match_attendance(match_id,player_id,status,points) VALUES(?,?,'present',1)")->execute([$match,$player]);
    $pdo->prepare("INSERT INTO match_attendance(match_id,player_id,status,points) VALUES(?,3,'present',1)")->execute([$finished]);
    $pdo->exec("UPDATE players SET status='inactive' WHERE id=5");
    $pdo->prepare("INSERT INTO classification_tables(competition_id,name,active_fields) VALUES(2,'Copa do Meu Time',?)")->execute([json_encode(['name','points','yellow_cards'])]);
    $pdo->exec("INSERT INTO finance_entries(id,type,title,amount,status,source) VALUES(1,'income','Credito recebido',100,'paid','manual'),(2,'income','Contribuicao',50,'paid','manual'),(3,'expense','Campo',20,'paid','manual'),(4,'income','Pendente',999,'pending','manual'),(5,'income','Cancelado',999,'canceled','manual')");
    $pdo->exec("INSERT INTO finance_team_credit_movements(player_id,player_name,kind,amount,entry_id,movement_date,actor_user_id,request_key,fingerprint) VALUES(1,'Jogador 1','deposit',100,1,CURDATE(),991,REPEAT('a',64),REPEAT('b',64))");
    $pdo->exec("INSERT INTO finance_team_charges(beneficiary_player_id,beneficiary_name,title,total_amount,due_date,status,created_by_user_id,creation_key,creation_fingerprint) VALUES(1,'Jogador 1','Contribuicao',30,CURDATE(),'open',991,REPEAT('c',64),REPEAT('d',64))");
    require $routes.'meu_time/dashboard_helpers.php';
    $snapshot=static function()use($pdo):array{$rows=[];foreach($pdo->query("SHOW FULL TABLES WHERE Table_type='BASE TABLE'")->fetchAll(PDO::FETCH_COLUMN)as$table)$rows[$table]=$pdo->query('SELECT * FROM `'.$table.'` ORDER BY 1')->fetchAll(PDO::FETCH_ASSOC);return $rows;};
    trackingCheck(footballStartDashboardData($pdo)['player_requests']===null,'Modulo sem painel de solicitacoes exibiu atalho');
    copy($root.'/modules/jogadores/web/admin/jogadores/registration_requests.php',$fixture.'/web/admin/jogadores/registration_requests.php');
    $beforeRequestSchema=$snapshot();trackingCheck(footballStartDashboardData($pdo)['player_requests']['pending']===0,'Tabela ainda ausente nao resultou em zero pedidos');trackingCheck($beforeRequestSchema===$snapshot(),'Dashboard criou schema de solicitacoes');
    $pdo->exec(file_get_contents($root.'/modules/jogadores/database/registration.sql'));
    $requestInsert=$pdo->prepare('INSERT INTO player_registration_requests(name,whatsapp,username,status,submission_key) VALUES(?,?,?,?,?)');
    foreach(['pending','approved','pending','rejected']as$i=>$state)$requestInsert->execute(['Pedido '.$i,'11999999999','pedido'.$i,$state,hash('sha256','dashboard-request-'.$i)]);
    $beforeRequests=$snapshot();trackingCheck(footballStartDashboardData($pdo)['player_requests']['pending']===2,'Contagem misturou aprovados ou recusados');
    $requestPage=trackingRoute($routes.'test-start-dashboard.php');trackingCheck(str_contains($requestPage,'data-start-kpi="player_requests">2')&&str_contains($requestPage,'/admin/jogadores/registration_requests.php?status=pending'),'Card sem contagem ou destino correto');file_put_contents($root.'/_deploy/football-dashboard-requests-pending-preview.html',$requestPage);
    trackingCheck($beforeRequests===$snapshot(),'Ler solicitacoes alterou dados');
    $pdo->exec("UPDATE player_registration_requests SET status='approved' WHERE status='pending'");trackingCheck(footballStartDashboardData($pdo)['player_requests']['pending']===0,'Card nao atualizou apos revisar pedidos');$requestZero=trackingRoute($routes.'test-start-dashboard.php');trackingCheck(str_contains($requestZero,'Nenhuma solicitação pendente'),'Card vazio sem orientacao');file_put_contents($root.'/_deploy/football-dashboard-requests-zero-preview.html',$requestZero);
    $pdo->exec("UPDATE player_registration_requests SET status='pending' WHERE username IN ('pedido0','pedido2')");
    $before=$snapshot();$data=footballStartDashboardData($pdo);
    trackingCheck(!$data['unavailable'],'Painel nao carregou: '.implode(',',$data['unavailable']));
    trackingCheck($data['highlight']['id']===$live&&$data['highlight_kind']==='live','Ao vivo nao tem prioridade');
    trackingCheck($data['agenda']===['scheduled'=>2,'ready'=>1,'review'=>2],'Contadores de agenda misturaram pendencias');
    trackingCheck($data['standings']['points']===10&&$data['standings']['played']===1&&$data['standings']['yellow_cards']===1,'Classificacao contou partida pendente ou ao vivo');
    trackingCheck(count($data['results'])===4&&$data['results'][0]['id']===$finished&&!in_array($training,array_column($data['results'],'id'),true),'Ultimos resultados misturam treino ou nao limitam quatro');
    trackingCheck($data['ranking'][0]['count']===3&&$data['ranking'][1]['position']===1&&$data['ranking'][2]['position']===3,'Ranking perdeu participacoes ou empates');
    trackingCheck($data['finance']['cash']===13000&&$data['finance']['reserved']===10000&&$data['finance']['free']===3000&&(float)$data['finance']['outstanding']===30.0,'Financeiro conta pendentes ou duplica credito');
    trackingCheck($before===$snapshot(),'Abrir resumo alterou dados');
    $html=trackingRoute($routes.'test-start-dashboard.php');trackingCheck(!str_contains($html,'Ver upgrade')&&str_contains($html,'Copa do Meu Time')&&!str_contains($html,'Créditos dos jogadores')&&!str_contains($html,'<nav>'),'Start ainda mostra upgrade ou perdeu dados');trackingCheck(!str_contains($html,'Posição oficial'),'Dashboard ainda apresenta posicao oficial');file_put_contents($root.'/_deploy/football-start-dashboard-live-preview.html',$html);
    $financeHtml=trackingRoute($routes.'test-start-dashboard.php',[],['dashboard_group'=>'financeiro']);trackingCheck(str_contains($financeHtml,'Créditos dos jogadores')&&!str_contains($financeHtml,'Campeonato atual'),'Financeiro nao separado do futebol');file_put_contents($root.'/_deploy/football-start-dashboard-finance-preview.html',$financeHtml);
    trackingCheck(str_contains(trackingRoute($routes.'test-start-dashboard.php',[],[],2),'Acesso negado'),'Cliente acessa dashboard administrativa');
    $pdo->exec("UPDATE matches SET status='review' WHERE id=".$live);$data=footballStartDashboardData($pdo);trackingCheck($data['highlight']['id']===$ready&&$data['highlight_kind']==='ready','Rascunho anterior bloqueia primeira pronta');file_put_contents($root.'/_deploy/football-start-dashboard-ready-preview.html',trackingRoute($routes.'test-start-dashboard.php'));
    file_put_contents($fixture.'/test-plan','Plano Gratis');
    $beforeFree=$snapshot();$free=trackingRoute($routes.'test-start-dashboard.php');
    trackingCheck(str_contains($free,'football-free-overview')&&str_contains($free,'start-overview-kpis')&&str_contains($free,'Amistoso atual')&&str_contains($free,'Ver upgrade'),'Gratis nao usa o mesmo padrao visual');
    trackingCheck(!str_contains($free,'Copa do Meu Time')&&!str_contains($free,'Resultado em revisao')&&!str_contains($free,'Participação do elenco')&&!str_contains($free,'data-start-money='),'Gratis exibiu dados exclusivos do Start');
    trackingCheck(str_contains($free,'Pronta confirmada')&&str_contains($free,'data-start-kpi="review">0'),'Gratis misturou agenda do campeonato');
    trackingCheck($beforeFree===$snapshot(),'Dashboard Gratis alterou registros');
    file_put_contents($root.'/_deploy/football-free-dashboard-preview.html',$free);
    $pdo->exec("INSERT INTO competitions(id,name,context,type,status) VALUES(5,'Amistoso anterior arquivado','external','friendly','finished')");
    $insert->execute([5,'Meu Time','Resultado arquivado recente',$now->format('Y-m-d H:i:s'),'finished',9,0,'none',null,0]);
    $free=trackingRoute($routes.'test-start-dashboard.php');trackingCheck(!str_contains($free,'Resultado arquivado recente')&&str_contains($free,'Amistosos da temporada'),'Gratis usa amistoso encerrado ou resultado fora da Agenda');
    $pdo->exec("UPDATE competitions SET status='finished' WHERE id=1");
    $freeEmpty=trackingRoute($routes.'test-start-dashboard.php');trackingCheck(str_contains($freeEmpty,'Criar amistoso')&&!str_contains($freeEmpty,'class="start-overview-numbers"'),'Amistoso vazio exibe indicadores ou nao oferece criar');
    file_put_contents($root.'/_deploy/football-free-dashboard-empty-preview.html',$freeEmpty);
    unlink($fixture.'/test-plan');$pdo->exec("UPDATE competitions SET status='finished' WHERE id=2");$pdo->exec("UPDATE matches SET status='finished' WHERE status IN ('scheduled','review')");$data=footballStartDashboardData($pdo);trackingCheck($data['highlight']===null&&$data['championship']===null,'Estado vazio usa competicao encerrada');file_put_contents($root.'/_deploy/football-start-dashboard-empty-preview.html',trackingRoute($routes.'test-start-dashboard.php'));
    require __DIR__.'/football_finance_dashboard_visual_cases.php';
    require __DIR__.'/football_player_area_cases.php';
    require __DIR__.'/football_match_availability_cases.php';
    require __DIR__.'/football_player_match_credit_cases.php';
    require __DIR__.'/football_player_pending_finance_cases.php';
    require __DIR__.'/football_match_cancellation_cases.php';
    require __DIR__.'/football_resolved_deletion_cases.php';
    unlink($fixture.'/modules/financeiro_futebol/module.json');$data=footballStartDashboardData($pdo);trackingCheck($data['finance']===null&&!in_array('financeiro',$data['unavailable'],true),'Painel depende de financeiro ausente');
    echo "PASS: Dashboard Gratis/Start com visual compartilhado e isolamento por plano, prioridades ao vivo/pronta, pendencias, classificacao conferida, quatro resultados, ranking, caixa/creditos, leitura sem alteracoes e Gratis preservado.\n";
} finally {
    $pdo->exec('DROP DATABASE IF EXISTS `'.$database.'`');
    if (is_dir($fixture)) {
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($fixture,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($files as $file) $file->isDir()?rmdir($file->getPathname()):unlink($file->getPathname());
        rmdir($fixture);
    }
}
