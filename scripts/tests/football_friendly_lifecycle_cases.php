<?php
// Runs against the isolated database and route fixtures from football_tracking_test.php.
file_put_contents($fixture.'/test-plan','Plano Gratis');
$project=['plan_name'=>'Plano Gratis','billing_cycle'=>'free'];
$pdo->exec("UPDATE competitions SET status='canceled' WHERE type='friendly' AND status IN ('draft','active')");
$friendlyBefore=(int)$pdo->query("SELECT COUNT(*) FROM competitions WHERE type='friendly'")->fetchColumn();
$entry=trackingRoute($routes.'competicoes/index.php');
trackingCheck(str_contains($entry,'Criar Amistoso')&&!str_contains($entry,'Entrar no Amistoso'),'Amistoso sem criacao explicita');
trackingCheck(!str_contains($entry,'class="c-event-stats"'),'Card sem competicao exibe indicadores');
trackingCheck((int)$pdo->query("SELECT COUNT(*) FROM competitions WHERE type='friendly'")->fetchColumn()===$friendlyBefore,'Consulta criou amistoso automaticamente');
$form=trackingRoute($routes.'competicoes/create.php',[],['type'=>'friendly']);
trackingCheck(str_contains($form,'Criar Amistoso')&&str_contains($form,'name="type" value="friendly"')&&!str_contains($form,'name="create_classification"'),'Formulario de amistoso perdeu tipo ou adicionou classificacao');
file_put_contents($root.'/_deploy/friendly-create-preview.html',$form);
$friendlyPost=['_csrf'=>'test','name'=>'Amistoso','type'=>'friendly','status'=>'active','starts_at'=>'2026-01-01','ends_at'=>'2030-12-31'];
trackingRoute($routes.'competicoes/store.php',[...$friendlyPost,'_csrf'=>'invalid']);
trackingRoute($routes.'competicoes/store.php',$friendlyPost,[],2);
trackingCheck((int)$pdo->query("SELECT COUNT(*) FROM competitions WHERE type='friendly'")->fetchColumn()===$friendlyBefore,'Criou amistoso sem permissao ou CSRF');
trackingRoute($routes.'competicoes/store.php',$friendlyPost);
$friendlyCycle=(int)$pdo->query("SELECT id FROM competitions WHERE type='friendly' AND status='active'")->fetchColumn();
trackingCheck($friendlyCycle>0,'Nao criou amistoso no Gratis');
trackingCheck($pdo->query('SELECT ends_at FROM competitions WHERE id='.$friendlyCycle)->fetchColumn()===null,'Criacao aceitou fim manual');
trackingCheck($pdo->query('SELECT starts_at FROM competitions WHERE id='.$friendlyCycle)->fetchColumn()==='2026-01-01','Criacao perdeu data de inicio');
trackingCheck(str_contains(trackingRoute($routes.'competicoes/store.php',[...$friendlyPost,'name'=>'Duplicado']),'Ja existe um amistoso aberto'),'Permitiu segundo amistoso aberto');
trackingRoute($routes.'competicoes/update.php',[...$friendlyPost,'name'=>'Amistosos da temporada'],['id'=>$friendlyCycle]);
trackingCheck($pdo->query('SELECT name FROM competitions WHERE id='.$friendlyCycle)->fetchColumn()==='Amistosos da temporada','Nome Amistoso legado continua bloqueado');
$openView=trackingRoute($routes.'competicoes/view.php',[],['id'=>$friendlyCycle]);
trackingCheck(str_contains($openView,'Finalizar amistoso')&&str_contains($openView,'Editar'),'Amistoso sem editar ou finalizar');
file_put_contents($root.'/_deploy/friendly-open-preview.html',$openView);
$pdo->prepare("INSERT INTO matches(competition_id,participant_a,participant_b,status) VALUES(?,'Meu Time','Visitante','scheduled')")->execute([$friendlyCycle]);
$friendlyGame=(int)$pdo->lastInsertId();
foreach(['scheduled','live','review'] as $pendingStatus){
    $pdo->prepare('UPDATE matches SET status=? WHERE id=?')->execute([$pendingStatus,$friendlyGame]);
    trackingRoute($routes.'competicoes/finish.php',['_csrf'=>'test','confirm_finish'=>'1'],['id'=>$friendlyCycle]);
    trackingCheck($pdo->query('SELECT status FROM competitions WHERE id='.$friendlyCycle)->fetchColumn()==='active','Encerrou amistoso com partida '.$pendingStatus);
}
$pdo->exec("UPDATE matches SET status='finished',score_a=3,score_b=1 WHERE id=$friendlyGame");
$pdo->exec("INSERT INTO finance_team_activity_links(match_id) VALUES($friendlyGame)");
$preserved=[];
foreach(['matches','match_lineup','match_attendance','match_confirmations','finance_team_activity_links']as$table)$preserved[$table]=$pdo->query('SELECT * FROM '.$table)->fetchAll(PDO::FETCH_ASSOC);
foreach([[1,'invalid','1'],[2,'test','1'],[1,'test','0']] as [$actor,$csrf,$confirm]){
    trackingRoute($routes.'competicoes/finish.php',['_csrf'=>$csrf,'confirm_finish'=>$confirm],['id'=>$friendlyCycle],$actor);
    trackingCheck($pdo->query('SELECT status FROM competitions WHERE id='.$friendlyCycle)->fetchColumn()==='active','Finalizou sem permissao, CSRF ou confirmacao');
}
trackingRoute($routes.'competicoes/finish.php',['_csrf'=>'test','confirm_finish'=>'1'],['id'=>$friendlyCycle]);
$closedFriendly=$pdo->query('SELECT * FROM competitions WHERE id='.$friendlyCycle)->fetch(PDO::FETCH_ASSOC);
trackingCheck($closedFriendly['status']==='finished'&&$closedFriendly['finished_at']!==null&&json_decode($closedFriendly['closed_snapshot'],true)['competition_name']==='Amistosos da temporada','Amistoso sem encerramento e snapshot');
trackingCheck($closedFriendly['ends_at']===substr($closedFriendly['finished_at'],0,10)&&$closedFriendly['ends_at']===(new DateTimeImmutable('now',new DateTimeZone('America/Sao_Paulo')))->format('Y-m-d'),'Fim nao corresponde ao encerramento real');
foreach($preserved as$table=>$rows)trackingCheck($rows===$pdo->query('SELECT * FROM '.$table)->fetchAll(PDO::FETCH_ASSOC),'Finalizacao alterou '.$table);
trackingRoute($routes.'competicoes/finish.php',['_csrf'=>'test','confirm_finish'=>'1'],['id'=>$friendlyCycle]);
trackingCheck($closedFriendly===$pdo->query('SELECT * FROM competitions WHERE id='.$friendlyCycle)->fetch(PDO::FETCH_ASSOC),'Reenvio alterou encerramento');
$history=trackingRoute($routes.'competicoes/history.php',[],['type'=>'friendly']);
trackingCheck(str_contains($history,'Histórico de amistosos')&&str_contains($history,'Amistosos da temporada')&&!str_contains($history,'value="training"'),'Historico Gratis indisponivel ou oferece Start');
trackingCheck(!str_contains(trackingRoute($routes.'competicoes/history.php',[],['type'=>'championship']),'Campeonato Teste'),'Gratis leu historico do Start');
file_put_contents($root.'/_deploy/friendly-history-preview.html',$history);
$closedView=trackingRoute($routes.'competicoes/view.php',[],['id'=>$friendlyCycle]);
trackingCheck(str_contains($closedView,'Amistoso finalizado')&&!str_contains($closedView,'Criar Partida')&&!str_contains($closedView,'Finalizar amistoso'),'Amistoso finalizado oferece novas partidas');
file_put_contents($root.'/_deploy/friendly-closed-preview.html',$closedView);
trackingRoute($routes.'competicoes/update.php',[...$friendlyPost,'name'=>'Reaberto'],['id'=>$friendlyCycle]);
trackingRoute($routes.'competicoes/edit.php',[],['id'=>$friendlyCycle]);
trackingRoute($routes.'partidas/store.php',['_csrf'=>'test','competition_id'=>$friendlyCycle,'participant_b'=>'Novo adversario','match_date'=>date('Y-m-d H:i:s',time()+86400)]);
trackingCheck($closedFriendly===$pdo->query('SELECT * FROM competitions WHERE id='.$friendlyCycle)->fetch(PDO::FETCH_ASSOC),'Alterou amistoso encerrado');
trackingCheck((int)$pdo->query('SELECT COUNT(*) FROM matches WHERE competition_id='.$friendlyCycle)->fetchColumn()===1,'Criou partida em amistoso encerrado');
// Re-running the module schema must never create a new default friendly.
$pdo->exec(file_get_contents($root.'/modules/competicoes/database/schema.sql'));
$entry=trackingRoute($routes.'competicoes/index.php');
trackingCheck(str_contains($entry,'Criar Amistoso'),'Historico ou sincronizacao impediu novo amistoso');
trackingRoute($routes.'competicoes/store.php',[...$friendlyPost,'name'=>'Amistosos novo periodo']);
$newFriendly=(int)$pdo->query("SELECT id FROM competitions WHERE name='Amistosos novo periodo' AND status='active'")->fetchColumn();
trackingCheck($newFriendly>0&&(int)$pdo->query('SELECT COUNT(*) FROM matches WHERE competition_id='.$newFriendly)->fetchColumn()===0,'Novo amistoso nao comecou vazio');
$nextEntry=trackingRoute($routes.'competicoes/index.php');
trackingCheck(str_contains($nextEntry,'Amistosos novo periodo')&&str_contains($nextEntry,'Entrar no Amistoso'),'Card perdeu nome do novo amistoso');
file_put_contents($root.'/_deploy/friendly-next-period-preview.html',$nextEntry);
trackingRoute($routes.'competicoes/delete.php',['_csrf'=>'test','confirm_delete'=>'1'],['id'=>$friendlyCycle]);
trackingCheck((int)$pdo->query('SELECT COUNT(*) FROM competitions WHERE id='.$friendlyCycle)->fetchColumn()===1,'Excluiu historico com vinculo financeiro');
file_put_contents($fixture.'/test-plan','Plano Start');
$project=['plan_name'=>'Plano Start','billing_cycle'=>'monthly'];
foreach(['friendly','training','championship']as$creationType){
    $creationForm=trackingRoute($routes.'competicoes/create.php',[],['type'=>$creationType]);
    trackingCheck(str_contains($creationForm,'name="starts_at"')&&!str_contains($creationForm,'name="ends_at"'),'Formulario '.$creationType.' perdeu inicio ou permite fim manual');
}
$startHistory=trackingRoute($routes.'competicoes/history.php',[],['type'=>'friendly']);
trackingCheck(str_contains($startHistory,'value="friendly"')&&str_contains($startHistory,'value="training"')&&str_contains($startHistory,'value="championship"'),'Start perdeu tipos de historico');
echo "PASS: Amistoso nomeado, ciclo explicito, Gratis/Start, pendencias, preservacao financeira, arquivo somente consulta e novo periodo vazio.\n";
