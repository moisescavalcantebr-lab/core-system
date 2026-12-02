<?php
declare(strict_types=1);
require_once dirname(__DIR__,2).'/app/tests/database_config.php';
if (PHP_SAPI !== 'cli') exit(1);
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
$database = 'test_football_tracking_'.bin2hex(random_bytes(5));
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
    mkdir($fixture.'/web/admin/player',0700,true);foreach(['partidas_confirm.php','access.php']as$file)copy($root.'/modules/partidas/web/admin/player/'.$file,$fixture.'/web/admin/player/'.$file);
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
    $champ = ['_csrf'=>'test','name'=>'Campeonato 2026','context'=>'external','type'=>'championship','status'=>'active','official_position'=>'7'];
    trackingCheck(str_contains(trackingRoute($routes.'competicoes/store.php',[...$champ,'_csrf'=>'invalid']),'CSRF'),'CSRF ignorado');
    trackingCheck(str_contains(trackingRoute($routes.'competicoes/store.php',$champ,[],2),'Acesso negado'),'Cliente criou competicao');
    trackingRoute($routes.'competicoes/store.php',$champ);
    $champId = (int)$pdo->query("SELECT id FROM competitions WHERE name='Campeonato 2026'")->fetchColumn();
    trackingCheck($champId>0,'Campeonato nao criado');
    $training = ['_csrf'=>'test','name'=>'Treinos de outubro','context'=>'internal','type'=>'training','status'=>'active'];
    trackingRoute($routes.'competicoes/store.php',$training);
    $trainingId = (int)$pdo->query("SELECT id FROM competitions WHERE name='Treinos de outubro'")->fetchColumn();
    trackingCheck($trainingId>0,'Treino nao criado sem addon antigo');
    $testDay=(new DateTimeImmutable('+3 days',new DateTimeZone('America/Sao_Paulo')))->format('Y-m-d');
    $scheduleDay=(new DateTimeImmutable('+4 days',new DateTimeZone('America/Sao_Paulo')))->format('Y-m-d');
    $game = ['_csrf'=>'test','competition_id'=>$trainingId,'participant_a'=>'Nome indevido','participant_b'=>'Outro indevido','status'=>'scheduled','lineup_mode'=>'automatic','match_date'=>$testDay.'T10:00'];
    trackingRoute($routes.'partidas/store.php',$game);
    $matchId = (int)$pdo->query('SELECT MAX(id) FROM matches')->fetchColumn();
    trackingCheck((int)$pdo->query('SELECT COUNT(*) FROM match_lineup WHERE match_id='.$matchId)->fetchColumn()===0,'Agendar treino congelou a escala antes de preparar');
    $project=['plan_name'=>'Plano Start','billing_cycle'=>'monthly'];
    matchAgendaAction($pdo,$matchId,'prepare');
    $match = $pdo->query('SELECT * FROM matches WHERE id='.$matchId)->fetch(PDO::FETCH_ASSOC);
    $lineup = $pdo->query('SELECT * FROM match_lineup WHERE match_id='.$matchId.' ORDER BY player_id')->fetchAll(PDO::FETCH_ASSOC);
    trackingCheck(count($lineup)===4 && $lineup[0]['lineup_team']==='team_1' && $lineup[2]['lineup_team']==='team_2','Nao copiou as duas formacoes');
    trackingCheck($match['participant_a']==='Sabia A' && $match['participant_b']==='Sabia B' && $match['lineup_snapshot_at']!==null,'Nomes ou marcador nao preservados');
    trackingCheck((int)$pdo->query('SELECT COUNT(*) FROM match_confirmations WHERE match_id='.$matchId)->fetchColumn()===4,'Confirmou atleta fora das formacoes');
    file_put_contents($root.'/_deploy/football-start-index-preview.html',trackingRoute($routes.'competicoes/index.php'));
    file_put_contents($root.'/_deploy/football-start-training-lineup-preview.html',trackingRoute($routes.'partidas/lineup.php',[],['id'=>$matchId]));
    require __DIR__.'/football_training_cases.php';
    require __DIR__.'/football_match_auto_cases.php';
    require __DIR__.'/football_training_events_cases.php';
    $pdo->exec("UPDATE matches SET status='live' WHERE id=".$matchId);
    file_put_contents($root.'/_deploy/football-training-live-preview.html',trackingRoute($routes.'partidas/index.php'));
    file_put_contents($root.'/_deploy/football-start-live-preview.html',trackingRoute($routes.'partidas/index.php'));
    $pdo->exec("UPDATE matches SET status='scheduled' WHERE id=".$matchId);
    $pdo->exec("UPDATE team_profile SET formations_count=1,time_1_name='Novo A',custom_slots_json='{\"GO\":1}' WHERE id=1; UPDATE team_roster SET status='inactive' WHERE player_id=3");
    matchLineupSyncTrainingSnapshot($pdo,$matchId);
    matchLineupAutoAssignInternal($pdo,$matchId);
    trackingCheck($lineup===$pdo->query('SELECT * FROM match_lineup WHERE match_id='.$matchId.' ORDER BY player_id')->fetchAll(PDO::FETCH_ASSOC),'Mudanca em Meu Time remontou treino existente');
    $saved = $pdo->query('SELECT * FROM matches WHERE id='.$matchId)->fetch(PDO::FETCH_ASSOC);
    trackingCheck($saved['participant_a']===$match['participant_a'] && $saved['field_slots_snapshot_json']===$match['field_slots_snapshot_json'],'Alteracao do perfil mudou nome ou campo da partida');
    trackingCheck(!str_contains(trackingRoute($routes.'competicoes/index.php'),'<h3>Treino</h3>'),'Opcao de novo treino aparece com um time');
    $count = (int)$pdo->query('SELECT COUNT(*) FROM matches')->fetchColumn();
    trackingCheck(str_contains(trackingRoute($routes.'partidas/store.php',$game),'Ative os dois times'),'Criou treino com um time');
    trackingCheck((int)$pdo->query('SELECT COUNT(*) FROM matches')->fetchColumn()===$count,'Bloqueio deixou partida parcial');
    trackingCheck(str_contains(trackingRoute($routes.'partidas/create.php',[],['competition_id'=>$trainingId]),'Ative os dois times'),'Formulario permitiu treino sem dois times');
    trackingCheck(str_contains(trackingRoute($routes.'competicoes/view.php',[],['id'=>$trainingId]),'Treinos de outubro'),'Historico ficou inacessivel sem segundo time');
    trackingRoute($routes.'classificacao/store.php',['_csrf'=>'test','competition_id'=>$trainingId,'active_fields'=>['position','name','played','wins','draws','losses','points'],'sort_field'=>'points','sort_direction'=>'desc']);
    trackingRoute($routes.'competicoes/result_store.php',['_csrf'=>'test','match_id'=>$matchId,'score_a'=>2,'score_b'=>1],['id'=>$trainingId]);
    trackingCheck($pdo->query('SELECT status FROM matches WHERE id='.$matchId)->fetchColumn()==='scheduled','Treino pulou a conferencia');
    require_once $routes.'partidas/free_match_helpers.php';
    matchAgendaAction($pdo,$matchId,'confirm');matchAgendaAction($pdo,$matchId,'start');
    $closed=freeMatchAction($pdo,$matchId,['action'=>'close','revision'=>'0','score_a'=>'2','score_b'=>'1'],991);
    $reviewHtml=trackingRoute($routes.'partidas/review.php',[],['id'=>$matchId]);
    trackingCheck(!preg_match('/name="player_ids\[\]" value="5" checked/',$reviewHtml),'Reserva do treino foi marcado como participante por padrao');
    file_put_contents($root.'/_deploy/football-training-review-preview.html',$reviewHtml);
    freeMatchAction($pdo,$matchId,['action'=>'finalize_review','revision'=>(string)$closed['live_revision'],'score_a'=>'2','score_b'=>'1','attendance_reviewed'=>'1','player_ids'=>[1,2,3,4]],991);
    trackingCheck($pdo->query('SELECT status FROM match_attendance WHERE match_id='.$matchId.' AND player_id=5')->fetchColumn()==='no_response','Reserva que nao jogou recebeu presenca');
    $rows = $pdo->query('SELECT data_json FROM classification_rows')->fetchAll(PDO::FETCH_COLUMN);
    $points = []; foreach ($rows as $row) { $data=json_decode($row,true); $points[(int)$data['player_id']]=$data['points']; }
    trackingCheck(count($points)===5 && $points[1]==3 && $points[2]==3 && $points[3]==0 && $points[4]==0 && $points[5]==0,'Classificacao individual nao segue resultado da equipe ou pontuou reserva ausente');
    classificationRebuildInternalCompetition($pdo,$trainingId);
    trackingCheck((int)$pdo->query('SELECT COUNT(*) FROM classification_rows')->fetchColumn()===5,'Recalculo duplicou classificacao');
    $project=['plan_name'=>'Plano Start','billing_cycle'=>'monthly'];
    foreach ([[2,0],[1,1]] as $champIndex=>$scores) {
        trackingRoute($routes.'partidas/store.php',[...$game,'match_date'=>$testDay.'T'.($champIndex===0?'10:00':'12:00'),'competition_id'=>$champId,'participant_a'=>'Adversario 1','participant_b'=>'Visitante','lineup_mode'=>'team_roster']);
        $id = (int)$pdo->query('SELECT MAX(id) FROM matches')->fetchColumn();
        trackingCheck($pdo->query('SELECT participant_a FROM matches WHERE id='.$id)->fetchColumn()==='Sabia FC','Criou jogo entre adversarios');
        trackingRoute($routes.'competicoes/result_store.php',['_csrf'=>'test','match_id'=>$id,'score_a'=>$scores[0],'score_b'=>$scores[1]],['id'=>$champId]);
        trackingCheck($pdo->query('SELECT status FROM matches WHERE id='.$id)->fetchColumn()==='scheduled','Resultado antigo ignorou conferencia do Campeonato');
        matchAgendaAction($pdo,$id,'prepare');matchAgendaAction($pdo,$id,'confirm');matchAgendaAction($pdo,$id,'start');$closed=freeMatchAction($pdo,$id,['action'=>'close','revision'=>'0','score_a'=>(string)$scores[0],'score_b'=>(string)$scores[1]],991);freeMatchAction($pdo,$id,['action'=>'finalize_review','revision'=>(string)$closed['live_revision'],'score_a'=>(string)$scores[0],'score_b'=>(string)$scores[1],'attendance_reviewed'=>'1','player_ids'=>[1,2]],991);
    }
    trackingRoute($routes.'competicoes/update.php',[...$champ,'name'=>'Campeonato 2026','official_position'=>'4'],['id'=>$champId]);
    trackingCheck($pdo->query('SELECT official_position FROM competitions WHERE id='.$champId)->fetchColumn()===null,'Edicao gravou posicao manual');
    trackingRoute($routes.'competicoes/update.php',[...$champ,'official_position'=>'-1'],['id'=>$champId]);
    trackingCheck($pdo->query('SELECT official_position FROM competitions WHERE id='.$champId)->fetchColumn()===null,'Edicao aceitou posicao manual invalida');
    $champView = trackingRoute($routes.'competicoes/view.php',[],['id'=>$champId]);
    trackingCheck(str_contains($champView,'Pontos do meu time') && !str_contains($champView,'Posição oficial'),'Resumo perdeu pontos ou manteve posicao');
    $trainingView = trackingRoute($routes.'competicoes/view.php',[],['id'=>$trainingId]);
    trackingCheck(str_contains($trainingView,'Participação do elenco')&&str_contains($trainingView,'Gols do treino')&&str_contains($trainingView,'Classificação do treino'),'Painel do treino nao exibiu indicadores proprios');
    trackingCheck((bool)preg_match('/Participação do elenco<\/h4><div class="c-metric">4<\/div>/',$trainingView),'Participacao do treino incluiu reserva que nao jogou');
    trackingCheck(str_contains($trainingView,'Time 1 venceu')&&!str_contains($trainingView,'Pontos do meu time'),'Treino usa resultado do campeonato externo');
    file_put_contents($root.'/_deploy/training-overview-results-preview.html',$trainingView);
    file_put_contents($root.'/_deploy/football-start-classification-preview.html',trackingRoute($routes.'classificacao/view.php',[],['id'=>(int)$pdo->query('SELECT id FROM classification_tables LIMIT 1')->fetchColumn()]));
    trackingCheck(str_contains($trainingView,'Ver Classificacao'),'Classificacao do treino nao esta disponivel');
    $pdo->exec("UPDATE team_profile SET formations_count=2,team_type='custom',custom_slots_json='{\"GO\":1,\"CA1\":1}' WHERE id=1");
    $pdo->exec("CREATE TRIGGER fail_tracking_snapshot BEFORE INSERT ON match_lineup FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='test rollback'");
    $count = (int)$pdo->query('SELECT COUNT(*) FROM matches')->fetchColumn();
    trackingRoute($routes.'partidas/store.php',$game);
    $failedId=(int)$pdo->query('SELECT MAX(id) FROM matches')->fetchColumn();
    trackingCheck((int)$pdo->query('SELECT COUNT(*) FROM matches')->fetchColumn()===$count+1,'Agendamento depende da escala');
    try{matchAgendaAction($pdo,$failedId,'prepare');throw new RuntimeException('Falha de preparacao nao propagada');}catch(PDOException $e){}
    trackingCheck($pdo->query('SELECT preparation_state FROM matches WHERE id='.$failedId)->fetchColumn()==='none','Falha na escala deixou preparacao parcial');
    $pdo->exec('DROP TRIGGER fail_tracking_snapshot');
    $pdo->exec("UPDATE team_roster SET status='inactive'");
    trackingRoute($routes.'partidas/store.php',$game);
    $emptyId = (int)$pdo->query('SELECT MAX(id) FROM matches')->fetchColumn();
    matchAgendaAction($pdo,$emptyId,'prepare');
    trackingCheck($pdo->query('SELECT lineup_snapshot_at FROM matches WHERE id='.$emptyId)->fetchColumn()!==null,'Escala vazia nao foi congelada');
    $pdo->exec("UPDATE team_roster SET status='active' WHERE player_id=1");
    matchLineupSyncTrainingSnapshot($pdo,$emptyId);
    trackingCheck((int)$pdo->query('SELECT COUNT(*) FROM match_lineup WHERE match_id='.$emptyId)->fetchColumn()===0,'Escala vazia foi preenchida com elenco posterior');
    trackingCheck(str_contains(trackingRoute($routes.'treino/index.php'),'admin/meu_time/index.php'),'Link antigo nao redireciona');
    trackingCheck(str_contains(trackingRoute($routes.'treino/store.php',['_csrf'=>'test']),'admin/meu_time/index.php'),'Acao antiga ainda altera treino');
    trackingCheck((int)$pdo->query('SELECT player_id FROM training_roster WHERE id=42')->fetchColumn()===5 && $pdo->query('SELECT custom_slots_json FROM training_settings WHERE id=42')->fetchColumn()==='legacy','Dados legados foram alterados');
    $retired = json_decode(file_get_contents($root.'/modules/treino/module.json'),true);
    trackingCheck($retired['menu']===null && !isset($retired['database']['schema']),'Treino antigo continua ativo');
    if (!is_dir($root.'/_deploy')) mkdir($root.'/_deploy',0700,true);
    trackingCheck(matchLineupPositionDisplay('VOL2') === 'VOL' && matchLineupPositionDisplay(null) === '-', 'Exibicao das siglas indisponivel');
    trackingCheck(matchLineupInitials('Moises Cavalcante') === 'MC', 'Iniciais indisponiveis');
    trackingCheck(str_contains(matchLineupAvatar(null, 'Moises Cavalcante', 'avatar'), '>MC</span>'), 'Avatar sem foto falhou');
    trackingCheck(str_contains(matchLineupAvatar('foto".png', '<Nome>', 'avatar'), '&quot;.png') && str_contains(matchLineupAvatar(null, '<Nome>', 'avatar'), '&lt;'), 'Avatar nao escapa dados');
    // Friendly games copy the chosen field slot, not the player's primary position.
    $pdo->exec("UPDATE team_profile SET team_type='custom',custom_slots_json='{\"GO\":1,\"CA1\":1,\"MAT1\":1}',starters_count=3 WHERE id=1; UPDATE team_roster SET status='inactive'");
    $pdo->exec("UPDATE team_roster SET status='active',team_key='time_1',slot_group='goleiro',slot_index=0,field_position_code='GO' WHERE player_id=1; UPDATE team_roster SET status='active',team_key='time_1',slot_group='atacante',slot_index=0,field_position_code='CA1' WHERE player_id=2");
    $pdo->exec("UPDATE team_roster SET status='active' WHERE player_id IN (3,4)");
    $winger = (int)$pdo->query("SELECT id FROM player_positions WHERE code='PTD1'")->fetchColumn();
    $pdo->prepare('UPDATE players SET position_id=? WHERE id=2')->execute([$winger]);
    file_put_contents($fixture.'/test-plan', 'Plano Gratis');$project=['plan_name'=>'Plano Gratis','billing_cycle'=>'free'];
    $freeIndex=trackingRoute($routes.'competicoes/index.php');
    trackingCheck(str_contains($freeIndex,'<h3>Amistoso</h3>')&&!str_contains($freeIndex,'<h3>Campeonato</h3>')&&!str_contains($freeIndex,'<h3>Treino</h3>'),'Gratis mostra competicoes do Start');
    trackingCheck(!str_contains(trackingRoute($routes.'test-menu.php'),'/admin/classificacao/'),'Classificacao aparece no menu Gratis');
    $beforeCompetitions=(int)$pdo->query('SELECT COUNT(*) FROM competitions')->fetchColumn();
    foreach(['championship','cup','league','tournament','challenge','ranking','other']as$restrictedType){
        trackingCheck(str_contains(trackingRoute($routes.'competicoes/store.php',[...$champ,'type'=>$restrictedType]),'apenas Amistoso'),'Gratis criou tipo restrito: '.$restrictedType);
    }
    trackingCheck((int)$pdo->query('SELECT COUNT(*) FROM competitions')->fetchColumn()===$beforeCompetitions,'Bloqueio alterou competicoes existentes');
    trackingCheck(str_contains(trackingRoute($routes.'competicoes/update.php',[...$champ,'type'=>'friendly'],['id'=>$champId]),'apenas Amistoso'),'Gratis converteu campeonato existente');
    $freeForm=trackingRoute($routes.'competicoes/create.php',[],['type'=>'championship']);
    trackingCheck(str_contains($freeForm,'value="friendly"')&&!str_contains($freeForm,'value="championship"')&&!str_contains($freeForm,'value="internal"'),'Formulario Gratis oferece outro tipo');
    file_put_contents($root.'/_deploy/football-free-index-preview.html',$freeIndex);
    $beforeTraining = (int)$pdo->query('SELECT COUNT(*) FROM matches')->fetchColumn();
    trackingCheck(str_contains(trackingRoute($routes.'partidas/store.php',$game),'Ative os dois times'), 'Gratis nao bloqueou treino pelo plano');
    trackingCheck((int)$pdo->query('SELECT COUNT(*) FROM matches')->fetchColumn()===$beforeTraining, 'Gratis criou treino usando segundo time antigo');
    trackingRoute($routes.'competicoes/store.php',['_csrf'=>'test','name'=>'Amistosos 2026','context'=>'external','type'=>'friendly','status'=>'active']);
    $friendlyId = (int)$pdo->query("SELECT id FROM competitions WHERE name='Amistosos 2026'")->fetchColumn();
    $friendlyCreate = trackingRoute($routes.'partidas/create.php',[],['competition_id'=>$friendlyId]);
    trackingCheck(!preg_match('/<select[^>]*name="lineup_mode"/', $friendlyCreate) && str_contains($friendlyCreate,'value="team_roster"'), 'Amistoso permite selecionar modo');
    $pdo->exec("UPDATE matches SET status='canceled',preparation_state='none'");
    trackingRoute($routes.'partidas/store.php',[...$game,'competition_id'=>$friendlyId,'participant_b'=>'Visitante','lineup_mode'=>'arrival_order']);
    $friendlyMatchId = (int)$pdo->query('SELECT MAX(id) FROM matches')->fetchColumn();
    trackingCheck($pdo->query('SELECT lineup_mode FROM matches WHERE id='.$friendlyMatchId)->fetchColumn()==='team_roster', 'POST direto mudou modo do amistoso');
    trackingCheck((int)$pdo->query('SELECT COUNT(*) FROM match_lineup WHERE match_id='.$friendlyMatchId)->fetchColumn()===0,'Agendamento copiou jogadores antes da preparacao');
    trackingCheck(str_contains(trackingRoute($routes.'partidas/show.php',[],['id'=>$friendlyMatchId]),'lineup.php?id='),'Ver partida nao abriu a preparacao');
    file_put_contents($root.'/_deploy/football-preparation-pending-preview.html',trackingRoute($routes.'partidas/lineup.php',[],['id'=>$friendlyMatchId]));
    trackingCheck((int)$pdo->query('SELECT COUNT(*) FROM match_lineup WHERE match_id='.$friendlyMatchId)->fetchColumn()===0,'Consultar jogo criou escalacao');
    $agendaPost=['_csrf'=>'test','id'=>$friendlyMatchId,'action'=>'prepare'];
    trackingCheck(str_contains(trackingRoute($routes.'partidas/agenda_action.php',[...$agendaPost,'_csrf'=>'wrong']),'CSRF'),'Agenda sem CSRF');
    trackingCheck(str_contains(trackingRoute($routes.'partidas/agenda_action.php',$agendaPost,[],2),'Acesso negado'),'Cliente preparou partida');
    trackingCheck(str_contains(trackingRoute($routes.'partidas/start.php',['_csrf'=>'test'],['id'=>$friendlyMatchId]),'Confirme'),'Iniciou sem confirmar');
    $pdo->exec("INSERT INTO team_roster(player_id,status,team_key,selection_role) VALUES(5,'active','time_1','reserve') ON DUPLICATE KEY UPDATE status='active',selection_role='reserve',team_key='time_1'");
    trackingRoute($routes.'partidas/agenda_action.php',$agendaPost);
    trackingCheck($pdo->query('SELECT preparation_state FROM matches WHERE id='.$friendlyMatchId)->fetchColumn()==='draft','Nao iniciou preparacao');
    trackingCheck(!str_contains(trackingRoute($routes.'partidas/index.php'),'action="'.PROJECT_URL.'/admin/partidas/start.php'),'Rascunho apareceu para iniciar em Partidas');
    $pdo->exec('UPDATE players SET status="inactive" WHERE id=1');trackingCheck(str_contains(trackingRoute($routes.'partidas/agenda_action.php',[...$agendaPost,'action'=>'confirm']),'inativos'),'Confirmou jogador inativo');$pdo->exec('UPDATE players SET status="active" WHERE id=1');
    trackingRoute($routes.'partidas/agenda_action.php',[...$agendaPost,'action'=>'confirm']);
    trackingCheck($pdo->query('SELECT preparation_state FROM matches WHERE id='.$friendlyMatchId)->fetchColumn()==='confirmed','Nao confirmou escalacao');
    $readyPage=trackingRoute($routes.'partidas/index.php');trackingCheck(str_contains($readyPage,'Partida preparada')&&str_contains($readyPage,'/partidas/start.php?id='.$friendlyMatchId)&&str_contains($readyPage,'Visitante'),'Partidas nao exibiu o jogo confirmado com inicio');file_put_contents($root.'/_deploy/football-prepared-match-preview.html',$readyPage);
    trackingCheck(substr_count($readyPage,'class="c-lineup-token"')===2 && substr_count($readyPage,'class="prepared-reserve-player"')===1,'Conferencia nao mostrou apenas titulares e reservas salvos');
    trackingCheck(str_contains($readyPage,'Revisar escalação') && !str_contains($readyPage,'lineup_remove.php'),'Conferencia deve ser somente leitura com link de revisao');
    $savedPreparedRows=$pdo->query('SELECT * FROM match_lineup WHERE match_id='.$friendlyMatchId.' ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
    $savedRosterRows=$pdo->query('SELECT * FROM team_roster ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
    $pdo->exec("UPDATE team_roster SET status='inactive'");
    $readyAfterRosterChange=trackingRoute($routes.'partidas/index.php');
    trackingCheck(substr_count($readyAfterRosterChange,'class="c-lineup-token"')===2 && substr_count($readyAfterRosterChange,'class="prepared-reserve-player"')===1,'Conferencia usou elenco atual em vez da escalacao da partida');
    trackingCheck($savedPreparedRows===$pdo->query('SELECT * FROM match_lineup WHERE match_id='.$friendlyMatchId.' ORDER BY id')->fetchAll(PDO::FETCH_ASSOC),'Conferencia alterou a escalacao');
    foreach($savedRosterRows as $row)$pdo->prepare('UPDATE team_roster SET status=? WHERE id=?')->execute([$row['status'],$row['id']]);
    trackingCheck(str_contains(trackingRoute($routes.'player/partidas_confirm.php',['_csrf'=>'test','status'=>'declined'],['id'=>$friendlyMatchId],2),'indisponível'),'Confirmacao antiga alterou escala administrativa');
    $friendlyRows = $pdo->query('SELECT * FROM match_lineup WHERE match_id='.$friendlyMatchId.' ORDER BY player_id')->fetchAll(PDO::FETCH_ASSOC);
    trackingCheck(array_map('intval',array_column($friendlyRows,'player_id'))===[1,2,5], 'Amistoso incluiu jogadores do segundo time');
    trackingCheck($friendlyRows[2]['status']==='reserve','Reserva escolhido em Meu Time nao foi carregado');
    $chosen = array_values(array_filter($friendlyRows, static fn($row) => (int)$row['player_id'] === 2));
    trackingCheck(count($chosen)===1 && $chosen[0]['status']==='starter' && $chosen[0]['slot_group']==='atacante' && (int)$chosen[0]['slot_index']===0, 'Amistoso nao copiou posicao escolhida');
    trackingCheck((int)$pdo->query('SELECT position_id FROM players WHERE id=2')->fetchColumn()===$winger, 'Amistoso alterou posicao principal');
    trackingCheck(str_contains(trackingRoute($routes.'partidas/show.php',[],['id'=>$friendlyMatchId],2),'Acesso negado'), 'Cliente acessou tela administrativa');
    trackingCheck(str_contains(trackingRoute($routes.'partidas/show.php',[],['id'=>999999]),'Partida nao encontrada'), 'Partida inexistente nao tratada');
    $friendlyView = trackingRoute($routes.'partidas/lineup.php',[],['id'=>$friendlyMatchId]);
    trackingCheck(str_contains($friendlyView,'Atleta 2') && str_contains($friendlyView,'<small>CA</small>'), 'Campo exibe a principal em vez da posicao escalada');
    trackingCheck((bool)preg_match('/>\s*MAT\s*<\/span>/', $friendlyView), 'Vaga vazia personalizada nao exibiu MAT');
    $friendlyEdit = trackingRoute($routes.'partidas/edit.php',[],['id'=>$friendlyMatchId]);
    trackingCheck(!preg_match('/<select[^>]*name="lineup_mode"/', $friendlyEdit), 'Edicao permite mudar modo do amistoso');
    trackingCheck(!str_contains($friendlyEdit,'name="score_a"')&&!str_contains($friendlyEdit,'name="status"')&&str_contains($friendlyEdit,'matchScheduleEditForm'),'Agendamento ainda oferece placar/status');
    $beforeSchedule=$pdo->query('SELECT * FROM matches WHERE id='.$friendlyMatchId)->fetch(PDO::FETCH_ASSOC);
    $schedulePost=['_csrf'=>'test','participant_a'=>'Nome indevido','participant_b'=>'Adversario corrigido','match_date'=>$scheduleDay.'T12:30','venue'=>'Campo corrigido','notes'=>'Ajuste de horario'];
    trackingRoute($routes.'partidas/update.php',[...$schedulePost,'score_a'=>'2','score_b'=>'0','status'=>'finished'],['id'=>$friendlyMatchId]);
    trackingCheck($pdo->query('SELECT * FROM matches WHERE id='.$friendlyMatchId)->fetch(PDO::FETCH_ASSOC)===$beforeSchedule,'Edicao de agenda alterou resultado');
    trackingRoute($routes.'partidas/update.php',$schedulePost,['id'=>$friendlyMatchId]);$afterSchedule=$pdo->query('SELECT * FROM matches WHERE id='.$friendlyMatchId)->fetch(PDO::FETCH_ASSOC);
    trackingCheck($afterSchedule['participant_b']==='Adversario corrigido'&&$afterSchedule['venue']==='Campo corrigido'&&$afterSchedule['match_date']===$scheduleDay.' 12:30:00','Nao corrigiu dados do agendamento');
    foreach(['status','score_a','score_b','participant_a','lineup_mode','match_fee','lineup_snapshot_at','preparation_state'] as $field)trackingCheck($afterSchedule[$field]===$beforeSchedule[$field],'Editar agendamento alterou '.$field);

    trackingRoute($routes.'partidas/update.php', ['_csrf'=>'test','participant_a'=>'Indevido','participant_b'=>'Visitante','status'=>'scheduled','lineup_mode'=>'arrival_order','match_date'=>$testDay.'T10:00'], ['id'=>$friendlyMatchId]);
    trackingCheck($pdo->query('SELECT lineup_mode FROM matches WHERE id='.$friendlyMatchId)->fetchColumn()==='team_roster', 'Edicao direta mudou modo do amistoso');
    $friendlyStats = trackingRoute($routes.'competicoes/view.php',[],['id'=>$friendlyId]);
    trackingCheck(!str_contains($friendlyStats,'Pontos do meu time') && str_contains($friendlyStats,'Desempenho') && str_contains($friendlyStats,'Gols'), 'Resumo do amistoso exibe pontos ou perdeu estatisticas');
    file_put_contents($root.'/_deploy/football-friendly-create-preview.html',$friendlyCreate);
    file_put_contents($root.'/_deploy/football-friendly-edit-preview.html',$friendlyEdit);
    file_put_contents($root.'/_deploy/football-friendly-stats-preview.html',$friendlyStats);
    // A later change to Meu Time or to the registration must not rewrite a match.
    $pdo->exec("UPDATE team_profile SET custom_slots_json='{\"GO\":1}' WHERE id=1; UPDATE team_roster SET status='inactive' WHERE player_id=2; UPDATE players SET position_id=(SELECT id FROM player_positions WHERE code='GO1' LIMIT 1) WHERE id=2");
    $friendlyView = trackingRoute($routes.'partidas/lineup.php',[],['id'=>$friendlyMatchId]);
    $friendlyLineup = trackingRoute($routes.'partidas/lineup.php',[],['id'=>$friendlyMatchId]);
    trackingCheck(str_contains($friendlyView,'<small>CA</small>') && str_contains($friendlyLineup,'<small>CA</small>'), 'Mudanca posterior alterou sigla da partida');
    trackingCheck((bool)preg_match('/>\s*MAT\s*<\/span>/', $friendlyLineup), 'Escalacao trocou a sigla da vaga vazia');
    trackingCheck($friendlyRows===$pdo->query('SELECT * FROM match_lineup WHERE match_id='.$friendlyMatchId.' ORDER BY player_id')->fetchAll(PDO::FETCH_ASSOC), 'Abrir partida reescreveu escalacao');
    // Preparation is exclusive, but an overdue game releases the next one.
    $future=(new DateTimeImmutable(matchAgendaToday()))->modify('+5 days')->format('Y-m-d').' 15:00:00';
    $yesterday=(new DateTimeImmutable(matchAgendaToday()))->modify('-2 days')->format('Y-m-d').' 15:00:00';
    $insert=$pdo->prepare("INSERT INTO matches(competition_id,participant_a,participant_b,match_date,status,lineup_mode) VALUES(?,'Meu Time',?,?,'scheduled','team_roster')");
    $insert->execute([$friendlyId,'Proximo adversario',$future]);$nextAgenda=(int)$pdo->lastInsertId();
    $nextPost=[...$agendaPost,'id'=>$nextAgenda];
    trackingRoute($routes.'partidas/agenda_action.php',$nextPost);trackingCheck($pdo->query('SELECT preparation_state FROM matches WHERE id='.$nextAgenda)->fetchColumn()==='draft','Nao permitiu preparacao paralela');
    $pdo->prepare('UPDATE matches SET match_date=? WHERE id=?')->execute([$yesterday,$friendlyMatchId]);
    trackingCheck(str_contains(trackingRoute($routes.'partidas/start.php',['_csrf'=>'test'],['id'=>$friendlyMatchId]),'revisao'),'Iniciou jogo vencido');
    trackingRoute($routes.'partidas/agenda_action.php',$nextPost);
    trackingCheck($pdo->query('SELECT preparation_state FROM matches WHERE id='.$nextAgenda)->fetchColumn()==='draft','Revisao bloqueou proxima partida');
    $agendaView=trackingRoute($routes.'partidas/index.php');
    trackingCheck(str_contains($agendaView,'Nenhuma partida pronta')&&!str_contains($agendaView,'Revisoes pendentes'),'Partidas ainda lista os agendamentos');
    $competitionAgenda=trackingRoute($routes.'competicoes/view.php',[],['id'=>$friendlyId]);trackingCheck(str_contains($competitionAgenda,'Próxima partida da competição')&&!str_contains($competitionAgenda,'class="friendly-agenda-actions"')&&!str_contains($competitionAgenda,'Escalar / preparar na agenda'),'Amistoso sem agendamentos e revisoes');file_put_contents($root.'/_deploy/football-competition-agenda-preview.html',$competitionAgenda);
    file_put_contents($root.'/_deploy/football-agenda-preview.html',$agendaView);
    $pdo->exec('UPDATE match_confirmations SET finance_entry_id=999 WHERE match_id='.$friendlyMatchId);
    trackingRoute($routes.'partidas/delete.php',['_csrf'=>'test'],['id'=>$friendlyMatchId]);trackingCheck((int)$pdo->query('SELECT COUNT(*) FROM matches WHERE id='.$friendlyMatchId)->fetchColumn()===1,'Excluiu agendamento com vinculo financeiro');
    $pdo->exec('UPDATE match_confirmations SET finance_entry_id=NULL WHERE match_id='.$friendlyMatchId);
    $insert->execute([$friendlyId,'Agendamento esquecido',$yesterday]);$forgottenId=(int)$pdo->lastInsertId();$finishedBeforeDelete=(int)$pdo->query("SELECT COUNT(*) FROM matches WHERE status='finished'")->fetchColumn();
    matchLineupEnsureSchema($pdo);trackingRoute($routes.'partidas/review_action.php',['_csrf'=>'test','id'=>$forgottenId,'action'=>'cancel','revision'=>(string)$pdo->query('SELECT live_revision FROM matches WHERE id='.$forgottenId)->fetchColumn(),'reason'=>'Jogo nao aconteceu']);trackingCheck($pdo->query('SELECT status FROM matches WHERE id='.$forgottenId)->fetchColumn()==='canceled'&&(int)$pdo->query("SELECT COUNT(*) FROM matches WHERE status='finished'")->fetchColumn()===$finishedBeforeDelete,'Cancelar esquecido alterou historico');
    trackingRoute($routes.'partidas/review_action.php',['_csrf'=>'test','id'=>$friendlyMatchId,'revision'=>(string)$pdo->query('SELECT live_revision FROM matches WHERE id='.$friendlyMatchId)->fetchColumn(),'action'=>'reschedule','participant_b'=>'Visitante','match_date'=>(new DateTimeImmutable($future))->modify('+2 hours')->format('Y-m-d\TH:i')]);
    trackingCheck($pdo->query('SELECT preparation_state FROM matches WHERE id='.$friendlyMatchId)->fetchColumn()==='none','Reagendar recuperou preparacao bloqueando outra');
    // Editing invalidates confirmation; starting requires a fresh confirmation.
    trackingRoute($routes.'partidas/agenda_action.php',[...$nextPost,'action'=>'confirm']);
    $nextLineupId=(int)$pdo->query('SELECT id FROM match_lineup WHERE match_id='.$nextAgenda.' LIMIT 1')->fetchColumn();
    trackingRoute($routes.'partidas/lineup_remove.php',['_csrf'=>'test'],['id'=>$nextLineupId]);
    trackingCheck($pdo->query('SELECT preparation_state FROM matches WHERE id='.$nextAgenda)->fetchColumn()==='draft','Alterar escalacao manteve confirmacao');
    // Refresh is atomic, copies current Meu Time, and rolls back if a write fails.
    $beforeRefresh=$pdo->query('SELECT * FROM match_lineup WHERE match_id='.$nextAgenda)->fetchAll(PDO::FETCH_ASSOC);
    $pdo->exec("CREATE TRIGGER fail_agenda_lineup BEFORE INSERT ON match_lineup FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='synthetic agenda failure'");
    trackingRoute($routes.'partidas/agenda_action.php',[...$nextPost,'action'=>'refresh']);$pdo->exec('DROP TRIGGER fail_agenda_lineup');
    trackingCheck($pdo->query('SELECT * FROM match_lineup WHERE match_id='.$nextAgenda)->fetchAll(PDO::FETCH_ASSOC)===$beforeRefresh,'Refresh falho apagou a escala');
    trackingRoute($routes.'partidas/agenda_action.php',[...$nextPost,'action'=>'refresh']);
    trackingRoute($routes.'partidas/agenda_action.php',[...$nextPost,'action'=>'confirm']);
    file_put_contents($root.'/_deploy/football-agenda-lineup-preview.html',trackingRoute($routes.'partidas/lineup.php',[],['id'=>$nextAgenda]));
    trackingRoute($routes.'partidas/start.php',['_csrf'=>'test'],['id'=>$nextAgenda]);
    trackingCheck($pdo->query('SELECT status FROM matches WHERE id='.$nextAgenda)->fetchColumn()==='live','Nao iniciou apos confirmar');
    $liveRows=$pdo->query('SELECT * FROM match_lineup WHERE match_id='.$nextAgenda)->fetchAll(PDO::FETCH_ASSOC);
    trackingRoute($routes.'partidas/start.php',['_csrf'=>'test'],['id'=>$nextAgenda]);trackingCheck($pdo->query('SELECT * FROM match_lineup WHERE match_id='.$nextAgenda)->fetchAll(PDO::FETCH_ASSOC)===$liveRows,'Reenvio de inicio duplicou escalacao');
    trackingRoute($routes.'partidas/lineup_presence.php',['_csrf'=>'test','player_id'=>1,'presence'=>'declined'],['id'=>$nextAgenda]);
    trackingRoute($routes.'partidas/agenda_action.php',[...$nextPost,'action'=>'refresh']);
    trackingCheck($pdo->query('SELECT * FROM match_lineup WHERE match_id='.$nextAgenda)->fetchAll(PDO::FETCH_ASSOC)===$liveRows,'Alterou escala depois de iniciar');
    $pdo->prepare('UPDATE matches SET match_date=? WHERE id=?')->execute([$yesterday,$nextAgenda]);
    trackingCheck(!matchAgendaReview(['status'=>'live','match_date'=>$yesterday]),'Partida ao vivo entrou em revisao');
    file_put_contents($root.'/_deploy/football-free-live-preview.html',trackingRoute($routes.'partidas/index.php'));
    $liveInput=['_csrf'=>'test','id'=>$nextAgenda,'action'=>'save','score_a'=>'1','score_b'=>'1','revision'=>'0'];
    trackingCheck(str_contains(trackingRoute($routes.'partidas/free_match_action.php',[...$liveInput,'_csrf'=>'wrong']),'CSRF'),'Placar sem CSRF');
    trackingCheck(str_contains(trackingRoute($routes.'partidas/free_match_action.php',$liveInput,[],2),'Acesso negado'),'Cliente alterou placar');
    trackingRoute($routes.'partidas/free_match_action.php',$liveInput);
    trackingRoute($routes.'partidas/free_match_action.php',[...$liveInput,'score_a'=>'8']);
    trackingCheck($pdo->query('SELECT score_a FROM matches WHERE id='.$nextAgenda)->fetchColumn()===1,'Aba antiga sobrescreveu placar');
    trackingRoute($routes.'partidas/live_update.php',['_csrf'=>'test','action'=>'finish','score_a'=>2,'score_b'=>1,'revision'=>'1'],['id'=>$nextAgenda]);
    trackingCheck($pdo->query('SELECT status FROM matches WHERE id='.$nextAgenda)->fetchColumn()==='review','Encerrar enviou direto ao historico');
    trackingCheck((int)$pdo->query('SELECT COUNT(*) FROM match_attendance WHERE match_id='.$nextAgenda)->fetchColumn()===0,'Encerrar contou participantes automaticamente');
    trackingRoute($routes.'partidas/free_match_action.php',[...$liveInput,'action'=>'close','score_a'=>'0']);
    trackingRoute($routes.'partidas/free_match_action.php',[...$liveInput,'score_a'=>'7','revision'=>'2']);
    trackingCheck($pdo->query('SELECT score_a FROM matches WHERE id='.$nextAgenda)->fetchColumn()===2,'Reenvio ou placar tardio alterou jogo encerrado');
    file_put_contents($root.'/_deploy/football-closed-review-preview.html',trackingRoute($routes.'partidas/review.php',[],['id'=>$nextAgenda]));
    trackingCheck((int)$pdo->query('SELECT COUNT(*) FROM match_attendance WHERE match_id='.$nextAgenda)->fetchColumn()===0,'Abrir conferencia gravou presencas antes de confirmar');
    $pendingDashboard=trackingRoute($routes.'competicoes/view.php',[],['id'=>$friendlyId]);trackingCheck($pdo->query('SELECT status FROM matches WHERE id='.$nextAgenda)->fetchColumn()==='review'&&!str_contains($pendingDashboard,'class="friendly-result"'),'Jogo encerrado entrou no historico antes da conferencia');
    file_put_contents($root.'/_deploy/football-pending-results-preview.html',$pendingDashboard);
    // Parallel preparation requests serialize on a project-wide row lock.
    $parallel=[];$parallelIds=[];foreach([1,2] as $n){$insert->execute([$friendlyId,'Concorrente '.$n,$future]);$parallelId=(int)$pdo->lastInsertId();$parallelIds[]=$parallelId;$post=[...$agendaPost,'id'=>$parallelId];$code='$_SERVER["REQUEST_METHOD"]="POST";$_POST='.var_export($post,true).';$_GET=[];$actor=1;require '.var_export($routes.'partidas/agenda_action.php',true).';';$proc=proc_open([PHP_BINARY,'-r',$code],[1=>['pipe','w'],2=>['pipe','w']],$pipes);$parallel[]=[$proc,$pipes];}
    foreach($parallel as [$proc,$pipes]){$out=stream_get_contents($pipes[1]);$err=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);trackingCheck(proc_close($proc)===0&&$err==='','Erro de concorrencia na agenda');}
    trackingCheck((int)$pdo->query("SELECT COUNT(*) FROM matches WHERE id IN (".implode(',',$parallelIds).") AND preparation_state='draft'")->fetchColumn()===2,'Nao permitiu preparacoes concorrentes dentro do limite de quatro');
    foreach($parallelIds as $parallelId)trackingRoute($routes.'partidas/agenda_action.php',[...$agendaPost,'id'=>$parallelId,'action'=>'release']);
    // Final conference is atomic; only explicitly selected players receive participation.
    $finalInput=['_csrf'=>'test','id'=>$nextAgenda,'action'=>'finalize_review','score_a'=>'2','score_b'=>'1','revision'=>'2','player_ids'=>[2],'attendance_reviewed'=>'1'];
    trackingRoute($routes.'partidas/free_match_action.php',[...$finalInput,'attendance_reviewed'=>'']);trackingCheck($pdo->query('SELECT status FROM matches WHERE id='.$nextAgenda)->fetchColumn()==='review','Finalizou sem conferir participantes');
    trackingRoute($routes.'partidas/free_match_action.php',[...$finalInput,'player_ids'=>[999999]]);trackingCheck($pdo->query('SELECT status FROM matches WHERE id='.$nextAgenda)->fetchColumn()==='review','Aceitou jogador de outro projeto');
    $pdo->exec("CREATE TRIGGER fail_review_attendance BEFORE INSERT ON match_attendance FOR EACH ROW BEGIN IF NEW.player_id=2 THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='synthetic conference failure'; END IF; END");
    trackingRoute($routes.'partidas/free_match_action.php',$finalInput);$pdo->exec('DROP TRIGGER fail_review_attendance');
    trackingCheck((int)$pdo->query('SELECT COUNT(*) FROM match_attendance WHERE match_id='.$nextAgenda)->fetchColumn()===0&&$pdo->query('SELECT status FROM matches WHERE id='.$nextAgenda)->fetchColumn()==='review','Falha deixou conferencia parcial');
    trackingRoute($routes.'partidas/free_match_action.php',$finalInput);$finalRows=$pdo->query('SELECT * FROM match_attendance WHERE match_id='.$nextAgenda.' ORDER BY player_id')->fetchAll(PDO::FETCH_ASSOC);
    trackingCheck($pdo->query('SELECT status FROM matches WHERE id='.$nextAgenda)->fetchColumn()==='finished','Conferencia nao finalizou');
    trackingCheck($pdo->query('SELECT status FROM match_attendance WHERE match_id='.$nextAgenda.' AND player_id=2')->fetchColumn()==='present'&&$pdo->query('SELECT status FROM match_attendance WHERE match_id='.$nextAgenda.' AND player_id=1')->fetchColumn()==='no_response','Participacao foi inferida da escalacao');
    trackingRoute($routes.'partidas/free_match_action.php',[...$finalInput,'score_a'=>'9','player_ids'=>[1]]);
    trackingCheck($pdo->query('SELECT score_a FROM matches WHERE id='.$nextAgenda)->fetchColumn()===2&&$pdo->query('SELECT * FROM match_attendance WHERE match_id='.$nextAgenda.' ORDER BY player_id')->fetchAll(PDO::FETCH_ASSOC)===$finalRows,'Reenvio modificou resultado definitivo');
    // Review ends only with explicit result/finalization (or rescheduling).
    $pdo->prepare('UPDATE matches SET match_date=? WHERE id=?')->execute([$yesterday,$friendlyMatchId]);
    $reviewUpdate=['_csrf'=>'test','participant_a'=>'Meu Time','participant_b'=>'Visitante','match_date'=>str_replace(' ','T',$yesterday),'status'=>'finished'];
    file_put_contents($root.'/_deploy/football-agenda-review-preview.html',trackingRoute($routes.'partidas/review.php',[],['id'=>$friendlyMatchId]));
    trackingRoute($routes.'partidas/update.php',$reviewUpdate,['id'=>$friendlyMatchId]);
    trackingCheck($pdo->query('SELECT status FROM matches WHERE id='.$friendlyMatchId)->fetchColumn()==='review','Finalizou revisao sem placar');
    trackingRoute($routes.'partidas/free_match_action.php',['_csrf'=>'test','id'=>$friendlyMatchId,'action'=>'finalize_review','score_a'=>'1','score_b'=>'1','revision'=>(string)$pdo->query('SELECT live_revision FROM matches WHERE id='.$friendlyMatchId)->fetchColumn(),'attendance_reviewed'=>'1','player_ids'=>[1,2]]);
    trackingCheck($pdo->query('SELECT status FROM matches WHERE id='.$friendlyMatchId)->fetchColumn()==='finished','Revisao nao foi para historico');
    $pdo->exec("UPDATE matches SET status='finished' WHERE id=$friendlyMatchId");
    trackingCheck(str_contains(trackingRoute($routes.'partidas/show.php',[],['id'=>$friendlyMatchId]),'<small>CA</small>'), 'Historico finalizado perdeu posicao de campo');
    $dashboard=trackingRoute($routes.'competicoes/view.php',[],['id'=>$friendlyId]);
    trackingCheck(substr_count($dashboard,'class="friendly-result"')===2,'Historico nao exibiu os dois resultados');
    trackingCheck(substr_count($dashboard,'/partidas/create.php?competition_id=')===1,'Criar partida duplicado');
    trackingCheck(!str_contains($dashboard,'class="friendly-agenda-actions"')&&str_contains($dashboard,'Próxima partida da competição'),'Painel ainda mostra acoes de agendamento');
    file_put_contents($root.'/_deploy/football-friendly-dashboard-preview.html',$dashboard);
    // Keep only four latest results in the panel while retaining all finalized games.
    $extraResults=[];for($n=0;$n<5;$n++){$insert->execute([$friendlyId,'Resultado extra '.$n,$future]);$extraId=(int)$pdo->lastInsertId();$extraResults[]=$extraId;$pdo->exec("UPDATE matches SET status='finished',score_a=0,score_b=0 WHERE id=$extraId");}
    $fourResults=trackingRoute($routes.'competicoes/view.php',[],['id'=>$friendlyId]);trackingCheck(substr_count($fourResults,'class="friendly-result"')===4&&str_contains($fourResults,'<strong>7</strong> partida(s) finalizada(s).'),'Historico nao limitou quatro resultados ou perdeu o total');
    file_put_contents($root.'/_deploy/football-four-results-preview.html',$fourResults);$pdo->exec('DELETE FROM matches WHERE id IN ('.implode(',',$extraResults).')');

    file_put_contents($root.'/_deploy/football-friendly-preview.html',$friendlyView);
    file_put_contents($root.'/_deploy/football-friendly-lineup-preview.html',$friendlyLineup);
    file_put_contents($fixture.'/test-plan', 'Plano Start');$project=['plan_name'=>'Plano Start','billing_cycle'=>'monthly'];
    trackingCheck(!str_contains(trackingRoute($routes.'test-menu.php'),'/admin/classificacao/'),'Classificacao ainda aparece como menu independente no Futebol');
    foreach (['championship'=>$champView,'training'=>$trainingView,'tracking-edit'=>trackingRoute($routes.'competicoes/edit.php',[],['id'=>$champId]),'tracking-index'=>trackingRoute($routes.'competicoes/index.php')] as $key=>$html) file_put_contents($root.'/_deploy/football-'.$key.'-preview.html',$html);
    // Only explicitly selected reserves are copied; other available players stay out.
    for($playerId=6;$playerId<=15;$playerId++)$pdo->prepare("INSERT INTO players(id,name,status) VALUES(?,?,'active')")->execute([$playerId,'Disponivel '.$playerId]);
    $pdo->exec('UPDATE team_profile SET formations_count=1 WHERE id=1');
    foreach([0,2,7,8] as $benchLimit){
        $pdo->exec('UPDATE team_profile SET reserves_count='.$benchLimit.' WHERE id=1');
        $pdo->exec("UPDATE team_roster SET status='inactive' WHERE selection_role='reserve'");
        for($benchPlayer=6;$benchPlayer<6+$benchLimit;$benchPlayer++)$pdo->prepare("INSERT INTO team_roster(player_id,status,team_key,selection_role) VALUES(?,'active','time_1','reserve') ON DUPLICATE KEY UPDATE status='active',team_key='time_1',selection_role='reserve'")->execute([$benchPlayer]);
        $pdo->prepare("INSERT INTO matches(competition_id,participant_a,participant_b,status,lineup_mode,preparation_state) VALUES(?,'Meu Time','Teste de reservas','scheduled','team_roster','draft')")->execute([$friendlyId]);
        $benchMatch=(int)$pdo->lastInsertId();matchLineupSyncTeamRosterSnapshot($pdo,$benchMatch,true);
        trackingCheck((int)$pdo->query("SELECT COUNT(*) FROM match_lineup WHERE match_id=$benchMatch AND status='reserve'")->fetchColumn()===$benchLimit,'Reservas nao respeitaram quantidade configurada: '.$benchLimit);
        $savedBench=$pdo->query('SELECT * FROM match_lineup WHERE match_id='.$benchMatch.' ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
        $pdo->exec('UPDATE team_profile SET reserves_count=1 WHERE id=1');matchLineupSyncTeamRosterSnapshot($pdo,$benchMatch,true);
        trackingCheck($savedBench===$pdo->query('SELECT * FROM match_lineup WHERE match_id='.$benchMatch.' ORDER BY id')->fetchAll(PDO::FETCH_ASSOC),'Configuracao posterior alterou escala salva');
    }
    // Financial context must protect scheduled games even before they have confirmations.
    $pdo->exec('CREATE TABLE finance_team_activity_links(match_id INT NOT NULL)');
    $pdo->exec('INSERT INTO finance_team_activity_links(match_id) VALUES('.$benchMatch.')');
    trackingRoute($routes.'partidas/delete.php',['_csrf'=>'test'],['id'=>$benchMatch]);
    trackingCheck((int)$pdo->query('SELECT COUNT(*) FROM matches WHERE id='.$benchMatch)->fetchColumn()===1,'Excluiu partida com vinculo financeiro novo');
    $protectedCompetitionMatch=(int)$pdo->query('SELECT id FROM matches WHERE competition_id='.$champId.' LIMIT 1')->fetchColumn();
    $pdo->exec('INSERT INTO finance_team_activity_links(match_id) VALUES('.$protectedCompetitionMatch.')');
    trackingRoute($routes.'competicoes/delete.php',['_csrf'=>'test'],['id'=>$champId]);
    trackingCheck((int)$pdo->query('SELECT COUNT(*) FROM competitions WHERE id='.$champId)->fetchColumn()===1,'Excluiu competicao com vinculo financeiro novo');
    require __DIR__.'/football_training_lifecycle_cases.php';
    require __DIR__.'/football_classification_training_cases.php';
    require __DIR__.'/football_friendly_lifecycle_cases.php';
    require __DIR__.'/football_agenda_open_finished_cases.php';
    echo "PASS: amistoso, campeonato, treino com criacao e encerramento explicitos, historico, classificacao, snapshots, rollback e permissoes.\n";
} finally {
    $pdo->exec('DROP DATABASE IF EXISTS `'.$database.'`');
    if (is_dir($fixture)) {
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($fixture,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($files as $file) $file->isDir()?rmdir($file->getPathname()):unlink($file->getPathname());
        rmdir($fixture);
    }
}
