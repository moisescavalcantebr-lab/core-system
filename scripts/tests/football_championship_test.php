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
$database = 'test_championship_'.bin2hex(random_bytes(5));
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
    file_put_contents($fixture.'/app/bootstrap/project_bootstrap.php','function getSetting($key,$default=null){return $key==="friendly_cards_enabled"&&is_file(PROJECT_PATH."/cards-setting")?trim(file_get_contents(PROJECT_PATH."/cards-setting")):$default;}',FILE_APPEND);
    $bootstrap=file_get_contents($fixture.'/app/bootstrap/project_bootstrap.php');$bootstrap=str_replace('function projectPlanLimit($key,$default=0){return 100;}','function projectPlanLimit($key,$default=0){return $key==="competitions_open"?3:100;}',$bootstrap);file_put_contents($fixture.'/app/bootstrap/project_bootstrap.php',$bootstrap);
    // Real local projects load plan metadata even when the legacy plan API falls back to Gratis.
    $bootstrap=file_get_contents($fixture.'/app/bootstrap/project_bootstrap.php');$bootstrap=str_replace('function projectPlanName(){return','function projectPlanName(){if(is_file(PROJECT_PATH."/fallback-plan"))return "Plano Gratis";return',$bootstrap);file_put_contents($fixture.'/app/bootstrap/project_bootstrap.php',$bootstrap);
    file_put_contents($fixture.'/app/bootstrap/project_bootstrap.php','if(is_file(PROJECT_PATH."/metadata-plan"))$project=json_decode(file_get_contents(PROJECT_PATH."/metadata-plan"),true);',FILE_APPEND);
    file_put_contents($fixture.'/fallback-plan','1');file_put_contents($fixture.'/metadata-plan',json_encode(['plan_name'=>'Plano Start','billing_cycle'=>'monthly']));
    $pdo->exec("INSERT INTO competitions(name,context,type,status) VALUES('Treino antigo 1','internal','training','active'),('Treino antigo 2','internal','training','active')");
    $entry=trackingRoute($routes.'competicoes/index.php');trackingCheck(str_contains($entry,'Criar Campeonato'),'Eventos permanentes esconderam o botao de criar Campeonato');
    file_put_contents($root.'/_deploy/championship-entry-preview.html',$entry);
    $pdo->exec("INSERT INTO competitions(name,context,type,status) VALUES('Limite teste 1','external','cup','active'),('Limite teste 2','external','cup','active'),('Limite teste 3','external','cup','active')");
    $full=trackingRoute($routes.'competicoes/index.php');trackingCheck(str_contains($full,'Limite atingido')&&!str_contains($full,'Criar Campeonato'),'Limite real sem explicacao ou ignorado');
    trackingRoute($routes.'competicoes/store.php',['_csrf'=>'test','name'=>'Bloqueado pelo limite','context'=>'external','type'=>'championship','status'=>'active']);trackingCheck(!(int)$pdo->query("SELECT COUNT(*) FROM competitions WHERE name='Bloqueado pelo limite'")->fetchColumn(),'Servidor ignorou limite real');
    $pdo->exec("DELETE FROM competitions WHERE name IN ('Limite teste 1','Limite teste 2','Limite teste 3')");

    trackingCheck(competitionStartingState(['tracking_start'=>'beginning','initial_points'=>'99','official_position'=>'9'])===['tracking_start'=>'beginning','initial_points'=>0,'official_position'=>1],'Inicio nao fixa 1o e zero');
    foreach([['tracking_start'=>'other'],['tracking_start'=>'in_progress','official_position'=>'2'],['tracking_start'=>'in_progress','official_position'=>'0','initial_points'=>'10'],['tracking_start'=>'in_progress','official_position'=>'2','initial_points'=>'-1']]as$invalid){$failed=false;try{competitionStartingState($invalid);}catch(InvalidArgumentException $e){$failed=true;}trackingCheck($failed,'Saldo inicial invalido aceito');}
    $registration=trackingRoute($routes.'competicoes/create.php',[],['type'=>'championship']);trackingCheck(str_contains($registration,'name="tracking_start"')&&!preg_match('/<select[^>]*name="context"/',$registration)&&!preg_match('/<input[^>]*type="text"[^>]*name="season"/',$registration),'Cadastro manteve contexto ou temporada visiveis');file_put_contents($root.'/_deploy/championship-registration-preview.html',$registration);
    trackingRoute($routes.'competicoes/store.php',['_csrf'=>'test','name'=>'Inicio zero sintetico','context'=>'internal','type'=>'championship','tracking_start'=>'beginning','initial_points'=>'99','official_position'=>'9','season'=>'2026']);$zero=$pdo->query("SELECT * FROM competitions WHERE name='Inicio zero sintetico'")->fetch(PDO::FETCH_ASSOC);trackingCheck($zero&&(int)$zero['official_position']===1&&(int)$zero['initial_points']===0&&$zero['season']===null&&$zero['context']==='external','Criacao desde o inicio nao respeitou defaults');$pdo->prepare('DELETE FROM competitions WHERE id=?')->execute([$zero['id']]);
    trackingRoute($routes.'competicoes/store.php',['_csrf'=>'test','name'=>'Campeonato Teste','cards_enabled'=>'1','context'=>'internal','type'=>'championship','status'=>'active','tracking_start'=>'in_progress','initial_points'=>'12','official_position'=>'7']);
    $competition=(int)$pdo->query("SELECT id FROM competitions WHERE name='Campeonato Teste'")->fetchColumn();
    $startingRow=$pdo->query('SELECT * FROM competitions WHERE id='.$competition)->fetch(PDO::FETCH_ASSOC);trackingCheck($startingRow['context']==='external'&&(int)$startingRow['initial_points']===12&&$startingRow['tracking_start']==='in_progress'&&$startingRow['season']===null,'Ponto de partida/contexto nao gravado');
    trackingCheck($competition>0,'Eventos permanentes bloquearam criacao no servidor');$entry=trackingRoute($routes.'competicoes/index.php');trackingCheck(str_contains($entry,'Entrar no Campeonato')&&!str_contains($entry,'Criar Campeonato'),'Campeonato existente sem acao de entrada');
    $openBefore=(int)$pdo->query("SELECT COUNT(*) FROM competitions WHERE type='championship'")->fetchColumn();trackingRoute($routes.'competicoes/store.php',['_csrf'=>'test','name'=>'Segundo campeonato','context'=>'external','type'=>'championship','status'=>'active']);trackingCheck((int)$pdo->query("SELECT COUNT(*) FROM competitions WHERE type='championship'")->fetchColumn()===$openBefore,'Permitiu dois campeonatos abertos');
    $future=matchAgendaNow()->modify('+3 days')->setTime(10,0);
    $new=['_csrf'=>'test','competition_id'=>$competition,'participant_a'=>'Indevido','participant_b'=>'Visitante','match_date'=>$future->format('Y-m-d\TH:i'),'round_name'=>'Rodada 1','status'=>'finished','lineup_mode'=>'arrival_order','match_fee'=>'20'];
    $create=trackingRoute($routes.'partidas/create.php',[],['competition_id'=>$competition]);trackingCheck(!str_contains($create,'value="live"')&&!str_contains($create,'value="finished"')&&!str_contains($create,'name="lineup_mode" class="c-input"'),'Criacao ainda oferece atalhos antigos');file_put_contents($root.'/_deploy/championship-create-preview.html',$create);
    trackingRoute($routes.'partidas/store.php',$new);$id=(int)$pdo->query('SELECT MAX(id) FROM matches')->fetchColumn();$read=fn(int $matchId)=>matchAgendaGet($pdo,$matchId);
    trackingCheck($read($id)['status']==='scheduled'&&$read($id)['lineup_mode']==='team_roster'&&$read($id)['lineup_snapshot_at']===null,'Campeonato congela escalacao ou cria resultado ao agendar');trackingCheck((int)$pdo->query('SELECT COUNT(*) FROM match_lineup WHERE match_id='.$id)->fetchColumn()===0,'Agendamento copiou jogadores');
    trackingCheck((float)$read($id)['match_fee']===0.0,'Criacao aceitou cobranca pela partida');
    $newMatchForm=trackingRoute($routes.'partidas/create.php',[],['competition_id'=>$competition]);trackingCheck(!str_contains($newMatchForm,'name="match_fee"')&&!str_contains($newMatchForm,'Valor da partida'),'Criacao ainda mostra valor');
    $next=trackingRoute($routes.'partidas/index.php');trackingCheck(str_contains($next,'Nenhuma partida pronta')&&!str_contains($next,'start.php?id='.$id),'Campeonato permite iniciar sem preparo');file_put_contents($root.'/_deploy/championship-next-preview.html',$next);
    trackingRoute($routes.'partidas/start.php',['_csrf'=>'test'],['id'=>$id]);trackingCheck($read($id)['status']==='scheduled','Inicio direto sem confirmar');
    $prepare=['_csrf'=>'test','id'=>$id,'action'=>'prepare'];trackingRoute($routes.'partidas/agenda_action.php',$prepare);
    trackingCheck($read($id)['preparation_state']==='draft'&&(int)$pdo->query('SELECT COUNT(*) FROM match_lineup WHERE match_id='.$id.' AND player_id IN (3,4)')->fetchColumn()===0,'Preparo incluiu Time2');
    trackingRoute($routes.'partidas/agenda_action.php',[...$prepare,'action'=>'confirm']);$ready=trackingRoute($routes.'partidas/index.php');trackingCheck(str_contains($ready,'prepared-lineup')&&str_contains($ready,'is-ready')&&str_contains($ready,'start.php?id='.$id),'Conferencia da escalacao ausente');file_put_contents($root.'/_deploy/championship-ready-preview.html',$ready);
    $edit=trackingRoute($routes.'partidas/edit.php',[],['id'=>$id]);trackingCheck(str_contains($edit,'name="round_name"')&&!str_contains($edit,'name="score_a"')&&!str_contains($edit,'name="status"'),'Editar nao usa formulario de agendamento');
    trackingRoute($routes.'partidas/update.php',['_csrf'=>'test','participant_b'=>'Visitante corrigido','match_date'=>$future->format('Y-m-d\TH:i'),'round_name'=>'Semifinal','venue'=>'Campo','form_intent'=>'schedule'],['id'=>$id]);trackingCheck($read($id)['round_name']==='Semifinal'&&$read($id)['participant_b']==='Visitante corrigido','Edicao perdeu rodada/adversario');
    trackingRoute($routes.'partidas/start.php',['_csrf'=>'test'],['id'=>$id]);trackingCheck($read($id)['status']==='live'&&$read($id)['started_at']!==null,'Inicio nao registra hora real');
    file_put_contents($fixture.'/cards-setting','0');$live=trackingRoute($routes.'partidas/index.php');trackingCheck(str_contains($live,'Placar e campo')&&str_contains($live,'data-field-player="1"')&&str_contains($live,'Voltar ao Campeonato')&&str_contains($live,'friendlyEventEmpty'),'Campeonato nao reutiliza placar/campo ou herdou ocultacao do Amistoso');file_put_contents($root.'/_deploy/championship-live-preview.html',$live);
    $mutate=fn(array $extra)=>trackingRoute($routes.'partidas/free_match_action.php',['_csrf'=>'test','id'=>$id,'revision'=>(string)$read($id)['live_revision'],...$extra]);
    file_put_contents($fixture.'/cards-setting','1');
    trackingRoute($routes.'competicoes/update.php',['_csrf'=>'test','name'=>'Campeonato Teste','type'=>'championship','cards_enabled'=>'0'],['id'=>$competition]);
    $blockedRevision=$read($id)['live_revision'];$mutate(['action'=>'player_event','player_id'=>'1','event_type'=>'yellow_card']);trackingCheck($read($id)['live_revision']===$blockedRevision&&(int)$read($id)['yellow_cards_a']===0,'Campeonato desativado aceitou cartao');
    $withoutCards=trackingRoute($routes.'partidas/index.php');trackingCheck(!str_contains($withoutCards,'data-live-event="yellow_card"')&&!str_contains($withoutCards,'class="friendly-team-card-totals"'),'Controles de cartoes aparecem desativados');file_put_contents($root.'/_deploy/championship-live-no-cards-preview.html',$withoutCards);
    $disabledCompetition=$pdo->query('SELECT * FROM competitions WHERE id='.$competition)->fetch(PDO::FETCH_ASSOC);trackingCheck(!isset(classificationFieldsForCompetition($disabledCompetition)['yellow_cards']),'Coluna de cartao disponivel desativada');
    trackingRoute($routes.'competicoes/update.php',['_csrf'=>'test','name'=>'Campeonato Teste','type'=>'championship','cards_enabled'=>'1'],['id'=>$competition]);file_put_contents($fixture.'/cards-setting','0');trackingCheck(friendlyCardsEnabled($read($id)),'Campeonato nao pode liberar cartoes sobre padrao desligado');
    $mutate(['action'=>'player_event','player_id'=>'1','event_type'=>'goal']);$mutate(['action'=>'player_event','player_id'=>'5','event_type'=>'goal']);$mutate(['action'=>'player_event','player_id'=>'2','event_type'=>'yellow_card']);trackingCheck((int)$read($id)['score_a']===2&&(int)$read($id)['yellow_cards_a']===1,'Eventos nao atualizam totais ou reserva');
    $firstEvent=(int)$pdo->query('SELECT MIN(id) FROM live_match_events WHERE match_id='.$id)->fetchColumn();$lastEvent=(int)$pdo->query('SELECT MAX(id) FROM live_match_events WHERE match_id='.$id)->fetchColumn();$beforeUndo=$read($id)['live_revision'];
    $mutate(['action'=>'undo_event','event_id'=>$firstEvent]);trackingCheck($read($id)['live_revision']===$beforeUndo,'Desfez evento anterior durante jogo');
    $mutate(['action'=>'undo_event','event_id'=>$lastEvent]);trackingCheck((int)$read($id)['yellow_cards_a']===0&&$pdo->query('SELECT revoked_at FROM live_match_events WHERE id='.$lastEvent)->fetchColumn()!==null,'Desfazer nao preservou registro ou total');
    $mutate(['action'=>'player_event','player_id'=>'2','event_type'=>'yellow_card']);$single=trackingRoute($routes.'partidas/index.php');trackingCheck(substr_count($single,'data-live-undo="')===1&&!str_contains($single,'<h3>Eventos da partida</h3>')&&!str_contains($single,'name="yellow_cards_b"'),'Tela ao vivo lista todos eventos ou adversario');file_put_contents($root.'/_deploy/championship-live-last-preview.html',$single);
    $mutate(['action'=>'save','score_a'=>'2','score_b'=>'0','yellow_cards_a'=>'99','red_cards_a'=>'99','yellow_cards_b'=>'99']);trackingCheck((int)$read($id)['yellow_cards_a']===1&&(int)$read($id)['red_cards_a']===0&&(int)$read($id)['yellow_cards_b']===0,'Contadores manuais duplicam cartoes por jogador');
    $revision=(string)$read($id)['live_revision'];trackingRoute($routes.'partidas/free_match_action.php',['_csrf'=>'test','id'=>$id,'revision'=>'0','action'=>'player_event','player_id'=>'1','event_type'=>'goal']);$mutate(['action'=>'player_event','player_id'=>'3','event_type'=>'goal']);trackingCheck((string)$read($id)['live_revision']===$revision,'Evento duplicado ou jogador do Time2 aceito');
    trackingRoute($routes.'partidas/free_match_action.php',['_csrf'=>'wrong','id'=>$id,'revision'=>$revision,'action'=>'player_event','player_id'=>'1','event_type'=>'goal']);trackingRoute($routes.'partidas/free_match_action.php',['_csrf'=>'test','id'=>$id,'revision'=>$revision,'action'=>'player_event','player_id'=>'1','event_type'=>'goal'],[],2);trackingCheck((string)$read($id)['live_revision']===$revision,'CSRF ou permissoes ignoradas');
    $pdo->exec("CREATE TRIGGER fail_champ_event BEFORE INSERT ON live_match_events FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='synthetic event failure'");$mutate(['action'=>'player_event','player_id'=>'1','event_type'=>'goal']);$pdo->exec('DROP TRIGGER fail_champ_event');trackingCheck((int)$read($id)['score_a']===2&&(string)$read($id)['live_revision']===$revision,'Falha deixou evento parcial');
    $mutate(['action'=>'save','score_a'=>'0','score_b'=>'0','yellow_cards_a'=>'0']);trackingCheck((int)$read($id)['score_a']===2,'Placar abaixo dos eventos aceito');
    $mutate(['action'=>'close','score_a'=>'2','score_b'=>'1','yellow_cards_a'=>'1','red_cards_a'=>'0']);trackingCheck($read($id)['status']==='review'&&(int)$pdo->query('SELECT COUNT(*) FROM match_attendance WHERE match_id='.$id)->fetchColumn()===0,'Encerrar validou participacao');
    file_put_contents($root.'/_deploy/championship-review-preview.html',trackingRoute($routes.'partidas/review.php',[],['id'=>$id]));
    trackingCheck(classificationChampionshipData($pdo,$pdo->query('SELECT * FROM competitions WHERE id='.$competition)->fetch(PDO::FETCH_ASSOC))['yellow_cards']===null,'Cartao em revisao contou na classificacao');
    $before=trackingRoute($routes.'competicoes/view.php',[],['id'=>$competition]);trackingCheck(!str_contains($before,'class="friendly-result"'),'Jogo em revisao entrou no historico');
    $mutate(['action'=>'finalize_review','score_a'=>'2','score_b'=>'1','attendance_reviewed'=>'1','player_ids'=>[1,2]]);trackingCheck($read($id)['status']==='review','Finalizou sem participante com gol');
    $mutate(['action'=>'finalize_review','score_a'=>'2','score_b'=>'1','attendance_reviewed'=>'1','player_ids'=>[1,2,5]]);trackingCheck($read($id)['status']==='finished'&&(int)$pdo->query('SELECT COUNT(*) FROM match_attendance WHERE match_id='.$id." AND status='present'")->fetchColumn()===3,'Conferencia nao validou jogadores');
    $history=trackingRoute($routes.'partidas/show.php',[],['id'=>$id]);trackingCheck(!str_contains($history,'>Editar</a>')&&str_contains($history,'Eventos da partida'),'Historico ainda oferece formulario antigo ou perdeu eventos');
    $dashboard=trackingRoute($routes.'competicoes/view.php',[],['id'=>$competition]);trackingCheck(substr_count($dashboard,'class="friendly-result"')===1&&str_contains($dashboard,'Pontos do meu time')&&str_contains($dashboard,'7º'),'Painel perdeu resultado, pontos ou posicao oficial');file_put_contents($root.'/_deploy/championship-dashboard-preview.html',$dashboard);
    trackingCheck(str_contains($dashboard,'data-championship-points>15</div>'),'Saldo inicial nao somou resultado conferido');
    trackingRoute($routes.'competicoes/update.php',['_csrf'=>'test','name'=>'Campeonato Teste','context'=>'internal','type'=>'championship','official_position'=>'7','initial_points'=>'999','tracking_start'=>'beginning'],['id'=>$competition]);trackingCheck((int)$pdo->query('SELECT initial_points FROM competitions WHERE id='.$competition)->fetchColumn()===12,'Edicao alterou pontuacao inicial');

    // Older scheduled championship snapshots are reused without rewriting player records.
    $pdo->prepare("INSERT INTO matches(competition_id,participant_a,participant_b,match_date,status,lineup_mode,preparation_state,lineup_snapshot_at) VALUES(?,'Meu Time','Legado',?,'scheduled','arrival_order','none',NOW())")->execute([$competition,$future->modify('+2 hours')->format('Y-m-d H:i:s')]);$old=(int)$pdo->lastInsertId();$pdo->prepare("INSERT INTO match_lineup(match_id,player_id,status,lineup_team,slot_group,slot_index) VALUES(?,1,'starter','team_1','goleiro',0)")->execute([$old]);$saved=$pdo->query('SELECT * FROM match_lineup WHERE match_id='.$old)->fetchAll(PDO::FETCH_ASSOC);matchAgendaAction($pdo,$old,'prepare');trackingCheck($saved===$pdo->query('SELECT * FROM match_lineup WHERE match_id='.$old)->fetchAll(PDO::FETCH_ASSOC),'Preparo reescreveu escalacao antiga');matchAgendaAction($pdo,$old,'release');
    // Training retains its existing two-formation scheduling/snapshot behavior.
    trackingRoute($routes.'competicoes/store.php',['_csrf'=>'test','name'=>'Treino preservado','context'=>'internal','type'=>'training','status'=>'active']);$training=(int)$pdo->query("SELECT id FROM competitions WHERE name='Treino preservado'")->fetchColumn();trackingRoute($routes.'partidas/store.php',[...$new,'competition_id'=>$training,'status'=>'scheduled','match_date'=>$future->modify('+2 days')->format('Y-m-d\TH:i')]);$train=(int)$pdo->query('SELECT MAX(id) FROM matches')->fetchColumn();trackingCheck(!matchAgendaApplies($read($train))&&(int)$pdo->query('SELECT COUNT(*) FROM match_lineup WHERE match_id='.$train)->fetchColumn()===4,'Treino perdeu as duas formacoes');
    // Legacy fees/payments remain stored, but cannot create a second financial flow.
    $pdo->exec('UPDATE matches SET match_fee=25 WHERE id='.$train);
    trackingRoute($routes.'partidas/update.php',['_csrf'=>'test','participant_a'=>'Meu Time','participant_b'=>'Treino','match_date'=>$future->modify('+2 days')->format('Y-m-d\TH:i'),'status'=>'scheduled','lineup_mode'=>'automatic','match_fee'=>'999'],['id'=>$train]);trackingCheck((float)$read($train)['match_fee']===25.0,'Edicao alterou valor historico');
    $trainingForm=trackingRoute($routes.'partidas/edit.php',[],['id'=>$train]);trackingCheck(!str_contains($trainingForm,'name="match_fee"')&&!str_contains($trainingForm,'Valor da partida'),'Edicao ainda oferece taxa');
    $pdo->exec('UPDATE players SET user_id=992 WHERE id=2');trackingRoute($routes.'player/partidas_confirm.php',['_csrf'=>'test','status'=>'confirmed'],['id'=>$train],2);trackingCheck($pdo->query('SELECT status FROM match_confirmations WHERE match_id='.$train.' AND player_id=2')->fetchColumn()==='confirmed','Taxa antiga bloqueia presenca');
    $pdo->exec('UPDATE players SET user_id=991 WHERE id=1');$pdo->prepare("INSERT INTO match_confirmations(match_id,player_id,status,payment_status,payment_amount,finance_entry_id) VALUES(?,1,'confirmed','paid',25,1234) ON DUPLICATE KEY UPDATE payment_status='paid',payment_amount=25,finance_entry_id=1234")->execute([$train]);
    $paymentBefore=$pdo->query('SELECT * FROM match_confirmations WHERE match_id='.$train)->fetchAll(PDO::FETCH_ASSOC);$retired=trackingRoute($routes.'player/partidas_pay.php',['_csrf'=>'test'],['id'=>$train]);trackingCheck(str_contains($retired,'foi desativado')&&$paymentBefore===$pdo->query('SELECT * FROM match_confirmations WHERE match_id='.$train)->fetchAll(PDO::FETCH_ASSOC),'Rota antiga ainda movimenta pagamentos');
    $playerPage=trackingRoute($routes.'player/partidas.php');trackingCheck(str_contains($playerPage,'Pagamento anterior registrado: R$ 25,00')&&!str_contains($playerPage,'partidas_pay.php')&&!str_contains($playerPage,'Grátis'),'Area do jogador cobra ou rotula como gratis');
    // Championship table is configured and displayed in its competition workspace.
    $form=trackingRoute($routes.'classificacao/create.php',[],['competition_id'=>$competition]);
    trackingCheck(str_contains($form,'type="hidden" name="competition_id"')&&!str_contains($form,'<select name="competition_id"'),'Formulario permite trocar campeonato');
    file_put_contents($root.'/_deploy/championship-classification-form-preview.html',$form);
    $saved=trackingRoute($routes.'classificacao/store.php',['_csrf'=>'test','competition_id'=>$competition,'active_fields'=>['position','name','points','played','yellow_cards','red_cards'],'sort_field'=>'points','sort_direction'=>'desc']);
    $tableId=(int)$pdo->query('SELECT id FROM classification_tables WHERE competition_id='.$competition)->fetchColumn();
    trackingCheck($tableId>0&&str_contains($saved,'view.php?id='.$competition.'#classificacao'),'Salvar nao retorna ao campeonato');
    trackingRoute($routes.'classificacao/row_store.php',['_csrf'=>'test','fields'=>['name'=>'Time Azul','position'=>1,'points'=>18,'played'=>7]],['id'=>$tableId]);
    $rowId=(int)$pdo->query('SELECT MAX(id) FROM classification_rows')->fetchColumn();
    $pdo->exec("UPDATE classification_rows SET data_json=JSON_SET(data_json,'$.notes','Preservar campo oculto') WHERE id=".$rowId);
    trackingRoute($routes.'classificacao/row_store.php',['_csrf'=>'test','row_id'=>$rowId,'fields'=>['name'=>'Time Azul','position'=>1,'points'=>21,'played'=>8]],['id'=>$tableId]);
    $row=json_decode($pdo->query('SELECT data_json FROM classification_rows WHERE id='.$rowId)->fetchColumn(),true);
    trackingCheck($row['points']==21&&$row['notes']==='Preservar campo oculto','Edicao perdeu valores ocultos');
    $dataBefore=$pdo->query('SELECT * FROM classification_rows')->fetchAll(PDO::FETCH_ASSOC);
    $panel=trackingRoute($routes.'competicoes/view.php',[],['id'=>$competition]);
    trackingCheck(str_contains($panel,'id="classificacao"')&&str_contains($panel,'Ver classificação completa')&&str_contains($panel,'Classificação do Meu Time')&&!str_contains($panel,'Time Azul'),'Tabela nao aparece no campeonato');
    trackingCheck($dataBefore===$pdo->query('SELECT * FROM classification_rows')->fetchAll(PDO::FETCH_ASSOC),'Consultar recalculou tabela manual');
    file_put_contents($root.'/_deploy/championship-classification-panel-preview.html',$panel);
    $rowsPage=trackingRoute($routes.'classificacao/rows.php',[],['id'=>$tableId,'row_id'=>$rowId]);
    trackingCheck(str_contains($rowsPage,'value="Time Azul"')&&str_contains($rowsPage,'#classificacao'),'Editor nao preenche dados ou perde retorno');
    file_put_contents($root.'/_deploy/championship-classification-rows-preview.html',$rowsPage);
    $move=trackingRoute($routes.'classificacao/update.php',['_csrf'=>'test','competition_id'=>$training,'active_fields'=>['name','points']],['id'=>$tableId]);
    trackingCheck(str_contains($move,'pertence a outra')&&(int)$pdo->query('SELECT competition_id FROM classification_tables WHERE id='.$tableId)->fetchColumn()===$competition,'Edicao transferiu tabela');
    trackingRoute($routes.'classificacao/row_delete.php',['_csrf'=>'test'],['id'=>$rowId,'table_id'=>$tableId+999]);
    trackingCheck((int)$pdo->query('SELECT COUNT(*) FROM classification_rows WHERE id='.$rowId)->fetchColumn()===1,'Excluiu linha de outra tabela');
    $ownData=classificationChampionshipData($pdo,$pdo->query('SELECT * FROM competitions WHERE id='.$competition)->fetch(PDO::FETCH_ASSOC));
    trackingCheck($ownData['yellow_cards']===1&&$ownData['red_cards']===0&&$ownData['played']===1&&$ownData['wins']===1&&$ownData['losses']===0&&$ownData['points']===15,'Tabela nao acompanha partidas conferidas e saldo inicial');
    $full=trackingRoute($routes.'classificacao/view.php',[],['id'=>$tableId]);trackingCheck(!str_contains($full,'Time Azul')&&str_contains($full,'Configurar colunas'),'Pagina completa usa linhas adversarias');file_put_contents($root.'/_deploy/championship-classification-full-preview.html',$full);
    file_put_contents($root.'/_deploy/championship-classification-edit-preview.html',trackingRoute($routes.'classificacao/edit.php',[],['id'=>$tableId]));
    $blocked=trackingRoute($routes.'classificacao/update.php',['_csrf'=>'test','competition_id'=>$competition,'active_fields'=>['name','position']],['id'=>$tableId]);trackingCheck(str_contains($blocked,'Confirme a remocao'),'Remove coluna preenchida sem confirmacao');
    $oldRows=$pdo->query('SELECT * FROM classification_rows WHERE table_id='.$tableId)->fetchAll(PDO::FETCH_ASSOC);
    trackingRoute($routes.'classificacao/update.php',['_csrf'=>'test','competition_id'=>$competition,'active_fields'=>['name','position'],'confirm_remove_columns'=>'1'],['id'=>$tableId]);trackingCheck($oldRows===$pdo->query('SELECT * FROM classification_rows WHERE table_id='.$tableId)->fetchAll(PDO::FETCH_ASSOC),'Remocao apagou dados de coluna');
    $pdo->exec("UPDATE competitions SET status='finished' WHERE id=".$competition);
    trackingRoute($routes.'competicoes/store.php',['_csrf'=>'test','name'=>'Novo fluxo','type'=>'championship','cards_enabled'=>'0','tracking_start'=>'beginning','create_classification'=>'1','classification_fields'=>['played','wins','losses','points','yellow_cards']]);
    $newId=(int)$pdo->query("SELECT id FROM competitions WHERE name='Novo fluxo'")->fetchColumn();$newTable=$pdo->query('SELECT * FROM classification_tables WHERE competition_id='.$newId)->fetch(PDO::FETCH_ASSOC);
    trackingCheck($newId>0&&$newTable&&!in_array('yellow_cards',json_decode($newTable['active_fields'],true),true)&&in_array('name',json_decode($newTable['active_fields'],true),true),'Campeonato nao nasce vinculado a tabela');
    $fresh=classificationChampionshipData($pdo,$pdo->query('SELECT * FROM competitions WHERE id='.$newId)->fetch(PDO::FETCH_ASSOC));trackingCheck($fresh['played']===null&&$fresh['wins']===null&&$fresh['points']===null,'Tabela nova nao inicia sem dados');
    $pdo->prepare("INSERT INTO matches(competition_id,participant_a,participant_b,status,score_a,score_b) VALUES(?,'Meu Time','Adversario','review',0,1)")->execute([$newId]);$lossId=(int)$pdo->lastInsertId();$comp=$pdo->query('SELECT * FROM competitions WHERE id='.$newId)->fetch(PDO::FETCH_ASSOC);trackingCheck(classificationChampionshipData($pdo,$comp)['played']===null,'Partida em revisao contou');
    $pdo->exec("UPDATE matches SET status='finished' WHERE id=".$lossId);$lost=classificationChampionshipData($pdo,$comp);trackingCheck($lost['losses']===1&&$lost['wins']===0&&$lost['points']===0,'Primeira derrota nao diferencia zero de ausencia');
    // A failure creating the table must roll back the new competition as well.
    $pdo->exec("UPDATE competitions SET status='finished' WHERE id=".$newId);$pdo->exec('RENAME TABLE classification_tables TO classification_tables_unavailable');
    trackingRoute($routes.'competicoes/store.php',['_csrf'=>'test','name'=>'Teste atomico','type'=>'championship','create_classification'=>'1','classification_fields'=>['points']]);
    $pdo->exec('RENAME TABLE classification_tables_unavailable TO classification_tables');trackingCheck((int)$pdo->query("SELECT COUNT(*) FROM competitions WHERE name='Teste atomico'")->fetchColumn()===0,'Falha da tabela deixou campeonato parcial');
    // Explicit archive confirmation, pending-match guard and immutable closing snapshot.
    $pdo->exec("UPDATE competitions SET status='active' WHERE id=".$competition);
    $pendingPage=trackingRoute($routes.'competicoes/finish.php',[],['id'=>$competition]);trackingCheck(str_contains($pendingPage,'Existem partidas pendentes'),'Encerramento nao mostra pendencias');file_put_contents($root.'/_deploy/championship-archive-pending-preview.html',$pendingPage);
    trackingRoute($routes.'competicoes/finish.php',['_csrf'=>'test','confirm_finish'=>'1'],['id'=>$competition]);trackingCheck($pdo->query('SELECT status FROM competitions WHERE id='.$competition)->fetchColumn()==='active','Finalizou com jogo agendado');
    $pdo->exec("UPDATE matches SET status='canceled' WHERE id=".$old);
    $finishPage=trackingRoute($routes.'competicoes/finish.php',[],['id'=>$competition]);file_put_contents($root.'/_deploy/championship-archive-finish-preview.html',$finishPage);
    trackingRoute($routes.'competicoes/finish.php',['_csrf'=>'test'],['id'=>$competition]);trackingCheck($pdo->query('SELECT status FROM competitions WHERE id='.$competition)->fetchColumn()==='active','Encerrou sem confirmacao');
    $archived=trackingRoute($routes.'competicoes/finish.php',['_csrf'=>'test','confirm_finish'=>'1'],['id'=>$competition]);trackingCheck(str_contains($archived,'history.php'),'Finalizar nao retorna ao historico');
    $closed=$pdo->query('SELECT * FROM competitions WHERE id='.$competition)->fetch(PDO::FETCH_ASSOC);$snapshot=json_decode($closed['closed_snapshot'],true);trackingCheck($closed['status']==='finished'&&!empty($closed['finished_at'])&&$snapshot['classification_data']['points']===15&&$snapshot['classification_data']['yellow_cards']===1,'Arquivo sem dados finais');
    trackingRoute($routes.'competicoes/rule_store.php',['_csrf'=>'test','title'=>'Regra depois do encerramento'],['id'=>$competition]);trackingCheck((int)$pdo->query("SELECT COUNT(*) FROM competition_rules WHERE competition_id=".$competition)->fetchColumn()===0,'Rota antiga alterou regras arquivadas');
    $originalTeam=$pdo->query('SELECT name FROM team_profile WHERE id=1')->fetchColumn();$pdo->exec("UPDATE team_profile SET name='Time renomeado depois' WHERE id=1");
    $historyPage=trackingRoute($routes.'competicoes/history.php');trackingCheck(str_contains($historyPage,$originalTeam)&&str_contains($historyPage,'Campeonato Teste'),'Historico perdeu nome original');file_put_contents($root.'/_deploy/championship-archive-history-preview.html',$historyPage);
    $archivedView=trackingRoute($routes.'classificacao/view.php',[],['id'=>$tableId]);trackingCheck(str_contains($archivedView,$originalTeam)&&!str_contains($archivedView,'Time renomeado depois')&&!str_contains($archivedView,'Configurar colunas'),'Classificacao arquivada mudou ou permite editar');
    trackingRoute($routes.'classificacao/update.php',['_csrf'=>'test','competition_id'=>$competition,'active_fields'=>['name','played']],['id'=>$tableId]);trackingCheck($pdo->query('SELECT active_fields FROM classification_tables WHERE id='.$tableId)->fetchColumn()===$snapshot['classification_config']['active_fields'],'Alterou colunas arquivadas');
    trackingRoute($routes.'competicoes/update.php',['_csrf'=>'test','name'=>'Alteracao indevida','type'=>'championship'],['id'=>$competition]);trackingCheck($pdo->query('SELECT name FROM competitions WHERE id='.$competition)->fetchColumn()==='Campeonato Teste','Alterou campeonato encerrado');
    $allPlayers=(int)$pdo->query('SELECT COUNT(*) FROM players')->fetchColumn();$otherMatches=$pdo->query('SELECT * FROM matches WHERE competition_id<>'.$competition)->fetchAll(PDO::FETCH_ASSOC);
    $warning=trackingRoute($routes.'competicoes/delete.php',[],['id'=>$competition]);trackingCheck(str_contains($warning,'Esta exclusão é permanente')&&str_contains($warning,'Tabelas de classificação'),'Tela de exclusao nao mostra impacto');file_put_contents($root.'/_deploy/championship-archive-delete-preview.html',$warning);
    trackingRoute($routes.'competicoes/delete.php',['_csrf'=>'test'],['id'=>$competition]);trackingCheck((int)$pdo->query('SELECT COUNT(*) FROM competitions WHERE id='.$competition)->fetchColumn()===1,'Excluiu sem confirmar');
    $pdo->prepare("INSERT INTO match_confirmations(match_id,player_id,status,finance_entry_id) VALUES(?,1,'confirmed',777) ON DUPLICATE KEY UPDATE finance_entry_id=777")->execute([$id]);
    $financialWarning=trackingRoute($routes.'competicoes/delete.php',[],['id'=>$competition]);trackingCheck(str_contains($financialWarning,'Exclusão bloqueada'),'Aviso omite vinculo financeiro');file_put_contents($root.'/_deploy/championship-archive-financial-preview.html',$financialWarning);
    trackingRoute($routes.'competicoes/delete.php',['_csrf'=>'test','confirm_delete'=>'1'],['id'=>$competition]);trackingCheck((int)$pdo->query('SELECT COUNT(*) FROM competitions WHERE id='.$competition)->fetchColumn()===1,'Excluiu vinculo financeiro');$pdo->exec('UPDATE match_confirmations SET finance_entry_id=NULL WHERE match_id='.$id);
    $beforeDelete=$pdo->query('SELECT * FROM match_attendance WHERE match_id='.$id)->fetchAll(PDO::FETCH_ASSOC);
    $pdo->exec("CREATE TRIGGER test_competition_rollback BEFORE DELETE ON competitions FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Simulated failure'");trackingRoute($routes.'competicoes/delete.php',['_csrf'=>'test','confirm_delete'=>'1'],['id'=>$competition]);$pdo->exec('DROP TRIGGER test_competition_rollback');
    trackingCheck($beforeDelete===$pdo->query('SELECT * FROM match_attendance WHERE match_id='.$id)->fetchAll(PDO::FETCH_ASSOC)&&(int)$pdo->query('SELECT COUNT(*) FROM classification_tables WHERE id='.$tableId)->fetchColumn()===1,'Falha deixou exclusao parcial');
    trackingRoute($routes.'competicoes/delete.php',['_csrf'=>'test','confirm_delete'=>'1'],['id'=>$competition]);
    trackingCheck((int)$pdo->query('SELECT COUNT(*) FROM competitions WHERE id='.$competition)->fetchColumn()===0&&(int)$pdo->query('SELECT COUNT(*) FROM classification_tables WHERE id='.$tableId)->fetchColumn()===0&&(int)$pdo->query('SELECT COUNT(*) FROM classification_rows WHERE table_id='.$tableId)->fetchColumn()===0,'Exclusao deixou classificacao orfa');
    foreach(['match_attendance','match_lineup','match_confirmation_logs','match_confirmations','live_match_events','match_lifecycle_logs']as$table)trackingCheck((int)$pdo->query('SELECT COUNT(*) FROM '.$table.' WHERE match_id IN ('.$id.','.$old.')')->fetchColumn()===0,'Exclusao deixou registros em '.$table);
    trackingCheck((int)$pdo->query('SELECT COUNT(*) FROM players')->fetchColumn()===$allPlayers&&$otherMatches===$pdo->query('SELECT * FROM matches WHERE competition_id<>'.$competition)->fetchAll(PDO::FETCH_ASSOC),'Exclusao alterou jogadores ou outras competicoes');
    file_put_contents($fixture.'/metadata-plan',json_encode(['plan_name'=>'Plano Gratis','billing_cycle'=>'free']));file_put_contents($fixture.'/test-plan','Plano Gratis');$project=['plan_name'=>'Plano Gratis','billing_cycle'=>'free'];$count=(int)$pdo->query('SELECT COUNT(*) FROM matches')->fetchColumn();trackingRoute($routes.'partidas/store.php',$new);trackingCheck((int)$pdo->query('SELECT COUNT(*) FROM matches')->fetchColumn()===$count,'Gratis agendou campeonato');trackingRoute($routes.'partidas/agenda_action.php',[...$prepare,'id'=>$lossId]);trackingCheck($read($lossId)['status']==='finished','Gratis alterou campeonato por POST direto');
    echo "PASS: Campeonato agenda sem copiar, Time1, rodada editavel, confirmacao obrigatoria, placar/campo, eventos atomicos, reenvio e permissoes, revisao antes de pontos, legado e Treino preservados, Gratis bloqueado.\n";
} finally {
    $pdo->exec('DROP DATABASE IF EXISTS `'.$database.'`');
    if (is_dir($fixture)) {
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($fixture,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($files as $file) $file->isDir()?rmdir($file->getPathname()):unlink($file->getPathname());
        rmdir($fixture);
    }
}
