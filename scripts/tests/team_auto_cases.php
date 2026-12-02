<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli' || !isset($pdo, $routes, $fixture, $root)) exit(1);
require_once $root.'/modules/meu_time/web/admin/meu_time/auto_helpers.php';

// A flexible player must not consume the only place of a more restricted player.
for ($trial=0; $trial<20; $trial++) {
    $match=teamAutoMatch([1=>['a','b'],2=>['a']],['a'=>['team'=>'time_1'],'b'=>['team'=>'time_1']],['time_1'=>2]);
    teamCheck(count($match)===2&&$match[2]==='a'&&$match[1]==='b','Sorteio deixou vaga compativel vazia');
}
$standardTeam=['team_type'=>'field','formations_count'=>2,'reserves_count'=>2];
$standardPlayers=[];for($id=1;$id<=4;$id++)$standardPlayers[]=['id'=>$id,'position_code'=>'VOL'.$id,'position_name'=>'Volante','group_key'=>'meia','secondary_position_code'=>'MAT1'];
$standardPlan=teamAutoPlan($standardPlayers,$standardTeam,teamResolveFormationRoster([],$standardTeam),['time_1','time_2']);
teamCheck(count($standardPlan)===4,'Volantes excedentes nao preencheram os bancos');
foreach($standardPlan as$pick)teamCheck($pick['role']==='reserve'||$pick['code']==='VOL1','Autoescalacao improvisou volante como meia-atacante');
$pdo->exec("UPDATE players SET status='inactive'; UPDATE team_roster SET status='inactive'; UPDATE team_profile SET formations_count=2,team_type='custom',starters_count=3,reserves_count=2,custom_slots_json='{\"GO\":1,\"LE\":1,\"CA1\":1}' WHERE id=1");
file_put_contents($fixture.'/test-plan','Plano Start');
$positionIds=[];
foreach (['GO1','LE1','CA1','LD1'] as $code) $positionIds[$code]=(int)$pdo->query("SELECT id FROM player_positions WHERE code='$code' AND status='active' LIMIT 1")->fetchColumn();
for ($id=601; $id<=612; $id++) {
    $code=$id<=604?'GO1':($id<=608?'LE1':'CA1');
    $pdo->prepare("INSERT INTO players(id,name,nickname,position_id,status) VALUES(?,?,?,?,'active')")->execute([$id,'Sorteio '.$id,'Sorteio '.$id,$positionIds[$code]]);
}
$pdo->prepare("INSERT INTO players(id,name,position_id,secondary_position_id,status) VALUES(613,'Sem posicao principal',NULL,?,'active')")->execute([$positionIds['CA1']]);
$pdo->exec("INSERT INTO player_positions(code,name,group_key,status) VALUES('RES_AUTO','Reserva antiga de teste','reserva','active')");
$legacyReserve=(int)$pdo->lastInsertId();
$pdo->prepare("INSERT INTO players(id,name,position_id,status) VALUES(614,'Reserva antiga',?,'active'),(615,'Lateral direito sem vaga',?,'active'),(616,'Jogador inativo',?,'inactive')")->execute([$legacyReserve,$positionIds['LD1'],$positionIds['GO1']]);
$positionsBefore=$pdo->query('SELECT id,position_id,secondary_position_id FROM players ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
$allRoster=fn()=>$pdo->query('SELECT * FROM team_roster ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
$selected=fn()=>$pdo->query("SELECT * FROM team_roster WHERE status='active' AND player_id>=601 ORDER BY player_id")->fetchAll(PDO::FETCH_ASSOC);
$autoPost=['_csrf'=>'test','target'=>'both'];
$before=$allRoster();
teamCheck(str_contains(teamRoute($routes.'auto_store.php',[...$autoPost,'_csrf'=>'wrong']),'CSRF'),'Autoescalacao sem CSRF');
teamCheck(str_contains(teamRoute($routes.'auto_store.php',$autoPost,[],2),'Acesso negado'),'Cliente autoescalou');
teamCheck(str_contains(teamRoute($routes.'auto_store.php'),'Metodo invalido'),'Autoescalacao por GET');
teamCheck(str_contains(teamRoute($routes.'auto_store.php',[...$autoPost,'target'=>'invalid']),'Time invalido'),'Autoescalacao aceitou alvo desconhecido');
teamCheck($before===$allRoster(),'Requisicao rejeitada alterou elenco');

teamRoute($routes.'auto_store.php',[...$autoPost,'target'=>'time_1']);
$first=$selected();
teamCheck(count($first)===5&&count(array_filter($first,fn($row)=>$row['selection_role']==='starter'))===3,'Um time nao preencheu campo e banco');
teamCheck(count(array_filter($first,fn($row)=>$row['team_key']!=='time_1'))===0,'Autoescalar Time 1 alterou outro time');
teamRoute($routes.'auto_store.php',[...$autoPost,'target'=>'time_2']);
$both=$selected();
teamCheck(count($both)===10&&$first===array_values(array_filter($both,fn($row)=>$row['team_key']==='time_1')),'Time 2 alterou escolhas do Time 1');
teamCheck(!array_intersect([613,614,615,616],array_column($both,'player_id')),'Sem posicao, RES antigo, posicao ausente ou inativo foi escalado');
$before=$allRoster();teamRoute($routes.'auto_store.php',$autoPost);
teamCheck($before===$allRoster(),'Reenvio embaralhou jogadores ja escolhidos');

$autoTeam=$pdo->query('SELECT * FROM team_profile WHERE id=1')->fetch(PDO::FETCH_ASSOC);
$purePlayers=$pdo->query("SELECT p.id, pp.code position_code, pp.name position_name, pp.group_key FROM players p LEFT JOIN player_positions pp ON pp.id=p.position_id WHERE p.status='active'")->fetchAll(PDO::FETCH_ASSOC);
$empty=teamResolveFormationRoster([],$autoTeam);
$different=[];
for ($trial=0;$trial<20;$trial++) {
    $plan=teamAutoPlan($purePlayers,$autoTeam,$empty,['time_1','time_2']);
    $counts=['time_1'=>['starter'=>0,'reserve'=>0],'time_2'=>['starter'=>0,'reserve'=>0]];
    foreach ($plan as $pick) $counts[$pick['team']][$pick['role']]++;
    teamCheck($counts===['time_1'=>['starter'=>3,'reserve'=>2],'time_2'=>['starter'=>3,'reserve'=>2]],'Sorteio simultaneo desequilibrou campo ou banco');
    ksort($plan);$different[json_encode($plan)]=true;
}
teamCheck(count($different)>1,'Sorteio manteve ordem fixa');

$resetAuto=static function(string $active='id BETWEEN 601 AND 615')use($pdo):void{
    $pdo->exec("UPDATE team_roster SET status='inactive'; UPDATE players SET status='inactive'; UPDATE players SET status='active' WHERE $active; UPDATE team_profile SET formations_count=2,reserves_count=2 WHERE id=1");
};
$resetAuto();teamRoute($routes.'auto_store.php',$autoPost);
file_put_contents($root.'/_deploy/team-auto-result-preview.html',teamRoute($routes.'index.php'));
$state=teamResolveFormationRoster(teamLoadFormationRoster($pdo),$autoTeam);
foreach($state['teams'] as $key=>$formation){
    teamCheck(count($formation['players'])===3&&count($formation['reserves'])===2,'Quantidades simultaneas incorretas');
    foreach($formation['players'] as $member){
        $allowed=teamCandidateSlots($member,teamFieldLimits('custom',$autoTeam['custom_slots_json']),'custom',$autoTeam['custom_slots_json']);
        teamCheck(in_array([$member['slot_group'],(int)$member['slot_index']],$allowed,true),'Jogador fora da posicao principal atual');
    }
    foreach($formation['reserves'] as $member){
        foreach(teamCandidateSlots($member,teamFieldLimits('custom',$autoTeam['custom_slots_json']),'custom',$autoTeam['custom_slots_json'])as[$group,$index])teamCheck(isset($formation['occupied'][$group.':'.$index]),'Banco recebeu jogador com vaga livre em sua posicao');
    }
}
$resetAuto('id IN(601,602,605,606,609)');teamRoute($routes.'auto_store.php',$autoPost);
$short=$selected();
teamCheck(count($short)===4&&count(array_filter($short,fn($r)=>$r['team_key']==='time_1'))===2&&count(array_filter($short,fn($r)=>$r['selection_role']==='reserve'))===0,'Falta de jogadores nao manteve quantidades iguais');
$resetAuto('id BETWEEN 601 AND 604');teamRoute($routes.'auto_store.php',$autoPost);
$goalies=$selected();
teamCheck(count($goalies)===4&&count(array_filter($goalies,fn($r)=>$r['selection_role']==='starter'))===2,'Excedentes da posicao nao foram ao banco com outras posicoes vazias');
teamCheck(count(array_filter($goalies,fn($r)=>$r['slot_group']!==null&&$r['slot_group']!=='goleiro'))===0,'Goleiro foi improvisado em outra posicao');
$resetAuto();$pdo->exec('UPDATE team_profile SET reserves_count=0 WHERE id=1');teamRoute($routes.'auto_store.php',$autoPost);
teamCheck(count($selected())===6&&count(array_filter($selected(),fn($r)=>$r['selection_role']==='reserve'))===0,'Banco desativado recebeu jogador');
$resetAuto('id IN(613,614,615)');teamRoute($routes.'auto_store.php',$autoPost);teamCheck(!$selected(),'Preencheu vaga sem jogador compativel');

$resetAuto();
$pdo->exec("UPDATE team_roster SET status='active',team_key='time_1',selection_role='starter',slot_group='goleiro',slot_index=0,field_position_code='GO',roster_role='captain',notes='Preservar escolha manual' WHERE player_id=601");
teamRoute($routes.'bench_store.php',['_csrf'=>'test','player_id'=>603,'team_key'=>'time_2']);
$manual=$pdo->query('SELECT * FROM team_roster WHERE player_id IN(601,603) ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
teamRoute($routes.'auto_store.php',$autoPost);
teamCheck($manual===$pdo->query('SELECT * FROM team_roster WHERE player_id IN(601,603) ORDER BY id')->fetchAll(PDO::FETCH_ASSOC),'Autoescalacao sobrescreveu campo ou banco manual');
teamCheck($positionsBefore===$pdo->query('SELECT id,position_id,secondary_position_id FROM players ORDER BY id')->fetchAll(PDO::FETCH_ASSOC),'Autoescalacao alterou cadastro de posicoes');

$resetAuto('id=601');
$pdo->prepare('UPDATE players SET position_id=? WHERE id=601')->execute([$positionIds['CA1']]);
teamRoute($routes.'auto_store.php',[...$autoPost,'target'=>'time_1']);
teamCheck(count($selected())===1&&$selected()[0]['field_position_code']==='CA1','Autoescalacao usou posicao antiga em vez da principal atual');
$pdo->prepare('UPDATE players SET position_id=? WHERE id=601')->execute([$positionIds['GO1']]);

$resetAuto();teamRoute($routes.'auto_store.php',$autoPost);
$before=$allRoster();
$clearPost=[...$autoPost,'action'=>'clear','target'=>'time_1'];
teamCheck(str_contains(teamRoute($routes.'auto_store.php',[...$clearPost,'_csrf'=>'wrong']),'CSRF'),'Remocao sem CSRF');
teamCheck(str_contains(teamRoute($routes.'auto_store.php',$clearPost,[],2),'Acesso negado'),'Cliente removeu escalacao');
teamCheck($before===$allRoster(),'Remocao rejeitada alterou escalacao');
$otherTeam=$pdo->query("SELECT * FROM team_roster WHERE team_key='time_2' ORDER BY id")->fetchAll(PDO::FETCH_ASSOC);
teamRoute($routes.'auto_store.php',$clearPost);
teamCheck(!array_filter($selected(),fn($row)=>$row['team_key']==='time_1'),'Remover Time 1 deixou titulares ou reservas');
teamCheck($otherTeam===$pdo->query("SELECT * FROM team_roster WHERE team_key='time_2' ORDER BY id")->fetchAll(PDO::FETCH_ASSOC),'Remover Time 1 alterou Time 2');
teamRoute($routes.'auto_store.php',[...$clearPost,'target'=>'both']);
teamCheck(!$selected(),'Remover ambos deixou jogadores escalados');
$cleared=$allRoster();teamRoute($routes.'auto_store.php',[...$clearPost,'target'=>'both']);
teamCheck($cleared===$allRoster(),'Reenvio de remocao alterou registros ja liberados');
teamCheck($positionsBefore===$pdo->query('SELECT id,position_id,secondary_position_id FROM players ORDER BY id')->fetchAll(PDO::FETCH_ASSOC),'Remocao alterou posicoes dos jogadores');

$resetAuto();$before=$allRoster();
$pdo->exec("CREATE TRIGGER fail_auto_roster BEFORE INSERT ON team_roster FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Simulated auto failure'");
$failed=false;try{teamRoute($routes.'auto_store.php',$autoPost);}catch(RuntimeException $error){$failed=true;}finally{$pdo->exec('DROP TRIGGER fail_auto_roster');}
teamCheck($failed&&$before===$allRoster(),'Falha deixou autoescalacao parcial');
$pdo->exec('UPDATE team_profile SET formations_count=1 WHERE id=1');
teamCheck(str_contains(teamRoute($routes.'auto_store.php',$autoPost),'Ative o segundo'),'Autoescalou segundo time desativado');
$pdo->exec('UPDATE team_profile SET formations_count=2 WHERE id=1');file_put_contents($fixture.'/test-plan','Plano Gratis');
teamCheck(str_contains(teamRoute($routes.'auto_store.php',$autoPost),'Ative o segundo'),'Gratis autoescalou dois times');
file_put_contents($fixture.'/test-plan','Plano Start');
echo "PASS: autoescalacao por posicao principal, sorteio, equilibrio, excedentes no banco, ausencia de posicao, preservacao manual, permissoes e rollback.\n";
