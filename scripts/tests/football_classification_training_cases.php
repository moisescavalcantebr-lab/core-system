<?php
// Isolated fixture: collective scores and individual events must stay distinct.
$pdo->exec("INSERT INTO competitions(name,context,type,status) VALUES('Treino indicadores','internal','training','active')");$individualCompetition=(int)$pdo->lastInsertId();
$pdo->prepare("INSERT INTO matches(competition_id,participant_a,participant_b,status,score_a,score_b) VALUES(?,'A','B','finished',3,2)")->execute([$individualCompetition]);$individualMatch=(int)$pdo->lastInsertId();
foreach([1,2,3,4,5]as$player){$side=$player<=2||$player===5?'team_1':'team_2';$status=$player===5?'reserve':'starter';$pdo->prepare('INSERT INTO match_lineup(match_id,player_id,status,lineup_team) VALUES(?,?,?,?)')->execute([$individualMatch,$player,$status,$side]);$pdo->prepare('INSERT INTO match_attendance(match_id,player_id,status,points) VALUES(?,?,?,?)')->execute([$individualMatch,$player,$player===5?'no_response':'present',$player===5?0:1]);}
foreach([[1,'goal','team_1'],[2,'goal','team_1'],[3,'goal','team_2'],[3,'goal','team_2'],[1,'yellow_card','team_1'],[2,'red_card','team_1']]as[$player,$kind,$side])$pdo->prepare('INSERT INTO live_match_events(match_id,player_id,event_type,team_key) VALUES(?,?,?,?)')->execute([$individualMatch,$player,$kind,$side]);
$pdo->prepare("INSERT INTO live_match_events(match_id,player_id,event_type,team_key,revoked_at) VALUES(?,1,'goal','team_1',NOW()),(?,5,'red_card','team_1',NOW())")->execute([$individualMatch,$individualMatch]);
$pdo->exec("UPDATE matches SET yellow_cards_a=1,red_cards_a=1 WHERE id=$individualMatch");
$pdo->prepare("INSERT INTO matches(competition_id,participant_a,participant_b,status,score_a,score_b) VALUES(?,'A','B','live',9,0)")->execute([$individualCompetition]);$unreviewed=(int)$pdo->lastInsertId();
$pdo->prepare("INSERT INTO live_match_events(match_id,player_id,event_type,team_key) VALUES(?,4,'goal','team_1')")->execute([$unreviewed]);
$legacyColumns=['position','name','group_name','category','played','presences','presence_points','score','points','goals','yellow_cards','red_cards','goals_for','goals_against'];
$pdo->prepare("INSERT INTO classification_tables(competition_id,name,active_fields,sort_field,sort_direction,status) VALUES(?,'Individual',?,'goals','desc','active')")->execute([$individualCompetition,json_encode($legacyColumns)]);$individualTable=(int)$pdo->lastInsertId();
classificationRebuildInternalCompetition($pdo,$individualCompetition);
$individualRows=$pdo->query('SELECT * FROM classification_rows WHERE table_id='.$individualTable.' ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);$byPlayer=[];foreach($individualRows as$row){$data=json_decode($row['data_json'],true);$byPlayer[$data['player_id']]=$data;}
trackingCheck($byPlayer[1]['goals']===1&&$byPlayer[2]['goals']===1&&$byPlayer[3]['goals']===2&&$byPlayer[4]['goals']===0,'Gols individuais herdaram placar coletivo ou partida nao finalizada');
trackingCheck($byPlayer[1]['goals_for']===3&&$byPlayer[3]['goals_for']===2,'Indicadores coletivos nas participacoes foram perdidos');
trackingCheck($byPlayer[1]['yellow_cards']===1&&$byPlayer[2]['red_cards']===1&&$byPlayer[5]['red_cards']===0,'Cartoes individuais incluiram registro desfeito');
trackingCheck($byPlayer[5]['played']===0&&$byPlayer[5]['points']===0&&$byPlayer[5]['presences']===0,'Reserva ausente recebeu participacao ou resultado');
trackingCheck($byPlayer[3]['position']===1&&$byPlayer[1]['position']===2,'Ranking nao acompanha ordenacao por gols');
trackingCheck(!preg_match('/\d$/',$byPlayer[1]['field_position']),'Posicao do jogador manteve sufixo do catalogo');
$trainingFields=classificationFieldsForCompetition(['context'=>'internal','type'=>'training','status'=>'active']);$collectiveFields=classificationFieldsForCompetition(['context'=>'external','type'=>'championship','status'=>'active','cards_enabled'=>1]);
trackingCheck(isset($trainingFields['goals'],$trainingFields['field_position'],$trainingFields['yellow_cards'])&&!isset($trainingFields['group_name'],$trainingFields['category'],$trainingFields['score']),'Catalogo do treino continua generico');
trackingCheck(!isset($collectiveFields['goals'],$collectiveFields['field_position'],$collectiveFields['presences'])&&$collectiveFields['name']['label']==='Time','Colunas individuais vazaram para Campeonato');
$adapted=classificationTrainingTable(['active_fields'=>json_encode(['name','group_name','category','score'])],['context'=>'internal','type'=>'training','status'=>'active']);
trackingCheck(json_decode($adapted['active_fields'],true)===['name','field_position','points','goals'],'Configuracao antiga nao ganhou os gols individuais ou manteve duplicacoes');
$saveColumns=['_csrf'=>'test','competition_id'=>$individualCompetition,'active_fields'=>$legacyColumns,'sort_field'=>'group_name','sort_direction'=>'asc','confirm_remove_columns'=>'1'];
trackingRoute($routes.'classificacao/update.php',$saveColumns,['id'=>$individualTable]);
$savedColumns=$pdo->query('SELECT * FROM classification_tables WHERE id='.$individualTable)->fetch(PDO::FETCH_ASSOC);
trackingCheck($savedColumns['sort_field']==='field_position'&&!array_intersect(['group_name','category','score','presence_points'],json_decode($savedColumns['active_fields'],true)),'Salvar colunas manteve chaves antigas ou ordenacao ambigua');
trackingRoute($routes.'classificacao/update.php',[...$saveColumns,'sort_field'=>'goals','sort_direction'=>'desc'],['id'=>$individualTable]);
$oldCatalog=classificationFieldsForCompetition(['context'=>'internal','type'=>'training','status'=>'finished','closed_snapshot'=>null]);
trackingCheck(isset($oldCatalog['group_name'],$oldCatalog['category'],$oldCatalog['score']),'Catalogo de arquivo antigo foi convertido');
$view=trackingRoute($routes.'classificacao/view.php',[],['id'=>$individualTable]);
trackingCheck(str_contains($view,'Gols registrados')&&str_contains($view,'Posição do jogador')&&!str_contains($view,'<th>Categoria</th>')&&!str_contains($view,'<th>Grupo</th>'),'Exibicao nao normalizou colunas antigas');
file_put_contents($root.'/_deploy/training-individual-classification-preview.html',$view);
file_put_contents($root.'/_deploy/training-individual-columns-preview.html',trackingRoute($routes.'classificacao/edit.php',[],['id'=>$individualTable]));
file_put_contents($root.'/_deploy/training-individual-panel-preview.html',trackingRoute($routes.'competicoes/view.php',[],['id'=>$individualCompetition]));
$pdo->exec("UPDATE matches SET status='canceled' WHERE id=$unreviewed");
trackingRoute($routes.'competicoes/finish.php',['_csrf'=>'test','confirm_finish'=>'1'],['id'=>$individualCompetition]);
$individualClosed=$pdo->query('SELECT * FROM competitions WHERE id='.$individualCompetition)->fetch(PDO::FETCH_ASSOC);$individualArchive=json_decode($individualClosed['closed_snapshot'],true);
trackingCheck($individualClosed['status']==='finished'&&isset($individualArchive['classification_fields']['goals']),'Encerramento nao preservou catalogo individual');
trackingCheck(!array_intersect(['group_name','category','score','presence_points'],json_decode($individualArchive['classification_config']['active_fields'],true)),'Arquivo guardou configuracao ambigua');
$frozen=$pdo->query('SELECT * FROM classification_rows WHERE table_id='.$individualTable.' ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
$pdo->exec("UPDATE live_match_events SET revoked_at=NOW() WHERE match_id=$individualMatch");classificationRebuildInternalCompetition($pdo,$individualCompetition);
trackingCheck($frozen===$pdo->query('SELECT * FROM classification_rows WHERE table_id='.$individualTable.' ORDER BY id')->fetchAll(PDO::FETCH_ASSOC),'Recalculo alterou treino encerrado');
file_put_contents($root.'/_deploy/training-individual-archive-preview.html',trackingRoute($routes.'classificacao/view.php',[],['id'=>$individualTable]));
