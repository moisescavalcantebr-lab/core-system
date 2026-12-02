<?php
declare(strict_types=1);
require_once dirname(__DIR__,2).'/app/tests/database_config.php';
if(PHP_SAPI!=='cli')exit(1);
$root=dirname(__DIR__,2);$db=(coreTestConfig($root))['db'];
$server=new PDO('mysql:host='.$db['host'].';charset=utf8mb4',$db['user'],$db['pass'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$database='test_player_cycle_'.bin2hex(random_bytes(5));$fixture=sys_get_temp_dir().'/'.$database;
function cycleCheck(bool $ok,string $message):void{if(!$ok)throw new RuntimeException($message);}
function cycleFails(callable $operation,string $contains):void{try{$operation();}catch(DomainException $e){cycleCheck(str_contains($e->getMessage(),$contains),'Motivo incorreto: '.$e->getMessage());return;}throw new RuntimeException('Operação deveria falhar: '.$contains);}
function projectPlanLimit(string $key,int $default=30):int{return $default;}
$server->exec('CREATE DATABASE `'.$database.'`');
try{
 $pdo=new PDO('mysql:host='.$db['host'].';dbname='.$database.';charset=utf8mb4',$db['user'],$db['pass'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
 foreach(['bases/futebol/app/database/schema.sql','modules/jogadores/database/schema.sql','modules/participantes/database/schema.sql','modules/financeiro/database/schema.sql','modules/financeiro_futebol/database/schema.sql','modules/partidas/database/schema.sql']as$file)$pdo->exec(file_get_contents($root.'/'.$file));
 foreach(['web/admin/jogadores','web/admin/financeiro','modules/jogadores/database','modules/financeiro_futebol/database']as$dir)mkdir($fixture.'/'.$dir,0700,true);
 foreach(['jogadores','financeiro_futebol']as$module){$sub=$module==='jogadores'?'jogadores':'financeiro';foreach(glob($root.'/modules/'.$module.'/web/admin/'.$sub.'/*.php')as$file)copy($file,$fixture.'/web/admin/'.$sub.'/'.basename($file));}
 foreach(['lifecycle.sql','registration.sql']as$file)copy($root.'/modules/jogadores/database/'.$file,$fixture.'/modules/jogadores/database/'.$file);
 copy($root.'/modules/financeiro_futebol/database/schema.sql',$fixture.'/modules/financeiro_futebol/database/schema.sql');
 define('PROJECT_PATH',$fixture);$project=['plan_name'=>'Plano Start','billing_cycle'=>'monthly'];
 require $root.'/bases/futebol/app/helpers/settings.php';require $fixture.'/web/admin/jogadores/registration_helpers.php';require $fixture.'/web/admin/jogadores/lifecycle_helpers.php';require $fixture.'/web/admin/jogadores/profile_helpers.php';require $fixture.'/web/admin/financeiro/time_helpers.php';
 $pdo->exec("INSERT INTO project_users(id,name,email,username,password,role,status) VALUES(991,'Admin','admin@example.test','admin','x','ADMIN','active'),(992,'Retorno','retorno@local.player','retorno','old-password','FINANCE','inactive');INSERT INTO participants(id,user_id,name,whatsapp,status) VALUES(10,992,'Retorno','11999998888','inactive');INSERT INTO players(id,participant_id,user_id,name,nickname,whatsapp,status) VALUES(10,10,992,'Retorno','Retorno','11999998888','inactive'),(11,NULL,NULL,'Sem conta',NULL,NULL,'active')");
 setSetting('player_public_registration_enabled','1','players');
 // Existing inactive account still reserves username until explicit closure.
 $input=['name'=>'Retorno','nickname'=>'Retorno','whatsapp'=>'11999998888','username'=>'retorno','password'=>'nova-senha'];
 cycleFails(fn()=>playerRegistrationSubmit($pdo,$input,bin2hex(random_bytes(32))),'já está em uso');
 cycleFails(fn()=>playerCycleClose($pdo,10,992),'administrativo');
 cycleFails(fn()=>playerCycleClose($pdo,11,991),'Inative');
 // Real availability history with a cascading FK must survive closure.
 $pdo->exec("INSERT INTO matches(id,participant_a,status) VALUES(500,'Time A','finished');INSERT INTO match_availability_responses(match_id,player_id,status,source,actor_user_id) VALUES(500,10,'confirmed','player',992)");
 $history=$pdo->query('SELECT * FROM match_availability_responses')->fetchAll(PDO::FETCH_ASSOC);
 $pdo->exec("INSERT INTO finance_team_charges(id,beneficiary_player_id,beneficiary_name,title,total_amount,due_date,created_by_user_id,creation_key,creation_fingerprint) VALUES(500,10,'Retorno','Partida antiga',14,'2026-10-01',991,REPEAT('a',64),REPEAT('b',64))");
 cycleFails(fn()=>playerCycleClose($pdo,10,991),'pagamentos pendentes');
 $pdo->exec("UPDATE finance_team_charges SET status='canceled' WHERE id=500");
 $pdo->exec("INSERT INTO finance_team_payment_proofs(id,charge_id,note,actor_user_id,request_key,fingerprint) VALUES(500,500,'Legado',992,REPEAT('1',64),REPEAT('2',64))");
 cycleFails(fn()=>playerCycleClose($pdo,10,991),'comprovante de pagamento');
 $pdo->exec("UPDATE finance_team_payment_proofs SET status='rejected' WHERE id=500");
 $pdo->exec("INSERT INTO finance_team_credit_movements(id,player_id,player_name,kind,amount,movement_date,actor_user_id,request_key,fingerprint) VALUES(500,10,'Retorno','deposit',10,'2026-10-01',991,REPEAT('c',64),REPEAT('d',64))");
 cycleFails(fn()=>playerCycleClose($pdo,10,991),'saldo de crédito');
 $pdo->exec("UPDATE finance_team_credit_movements SET status='canceled' WHERE id=500");
 $pdo->exec("INSERT INTO finance_team_withdrawals(id,player_id,player_name,amount,pix_key,pix_holder,reason,requested_by_user_id,requested_via,request_key,fingerprint) VALUES(500,10,'Retorno',10,'pix','Retorno','Teste',992,'player',REPEAT('e',64),REPEAT('f',64))");
 cycleFails(fn()=>playerCycleClose($pdo,10,991),'saque em andamento');
 $pdo->exec("UPDATE finance_team_withdrawals SET status='approved' WHERE id=500");cycleFails(fn()=>playerCycleClose($pdo,10,991),'saque em andamento');
 $pdo->exec("UPDATE finance_team_withdrawals SET status='canceled' WHERE id=500");
 $pdo->exec("INSERT INTO finance_wallet_requests(id,user_id,amount,status) VALUES(500,992,12,'pending')");
 cycleFails(fn()=>playerCycleClose($pdo,10,991),'depósito aguardando análise');
 $pdo->exec("UPDATE finance_wallet_requests SET status='rejected' WHERE id=500");
 $pdo->exec("INSERT INTO finance_entries(id,type,title,amount,party_module,party_id,status) VALUES(500,'income','Recebimento previsto',10,'jogadores',10,'pending')");
 cycleFails(fn()=>playerCycleClose($pdo,10,991),'lançamento financeiro pendente');$pdo->exec("UPDATE finance_entries SET status='canceled' WHERE id=500");
 // Audit insertion failure must roll back the credential release and closure together.
 $before=$pdo->query('SELECT * FROM project_users WHERE id=992')->fetch(PDO::FETCH_ASSOC);
 $pdo->exec("CREATE TRIGGER cycle_failure BEFORE INSERT ON player_cycle_closures FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='test failure'");
 try{playerCycleClose($pdo,10,991);throw new RuntimeException('Fault accepted');}catch(PDOException $e){}
 cycleCheck($pdo->query('SELECT status FROM players WHERE id=10')->fetchColumn()==='inactive'&&$before===$pdo->query('SELECT * FROM project_users WHERE id=992')->fetch(PDO::FETCH_ASSOC),'Falha parcial alterou cadastro/credenciais');
 $pdo->exec('DROP TRIGGER cycle_failure');
 // A deposit arriving while closure waits for the shared finance mutex blocks closure.
 financeTeamTransaction($pdo);
 $worker='$db='.var_export(coreTestConfig($root)['db'],true).'; $pdo=new PDO("mysql:host=".$db["host"].";dbname='.$database.';charset=utf8mb4",$db["user"],$db["pass"],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);define("PROJECT_PATH",'.var_export($fixture,true).');require PROJECT_PATH."/web/admin/jogadores/registration_helpers.php";require PROJECT_PATH."/web/admin/jogadores/lifecycle_helpers.php";echo "ready\\n";flush();try{playerCycleClose($pdo,10,991);echo "unexpected closure";}catch(DomainException $e){echo $e->getMessage();}';
 $process=proc_open([PHP_BINARY,'-r',$worker],[1=>['pipe','w'],2=>['pipe','w']],$pipes);
 cycleCheck(trim(fgets($pipes[1]))==='ready','Worker não iniciou');
 $pdo->exec("UPDATE finance_wallet_requests SET status='pending' WHERE id=500");$pdo->commit();
 $out=stream_get_contents($pipes[1]);$err=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);
 cycleCheck(proc_close($process)===0&&$err===''&&str_contains($out,'depósito aguardando análise'),'Exclusão ignorou depósito concorrente: '.$out.$err);
 $pdo->exec("UPDATE finance_wallet_requests SET status='rejected' WHERE id=500");
 // Migrate a genuinely old enum and verify idempotence of schema + operation.
 $pdo->exec("ALTER TABLE players MODIFY status ENUM('active','inactive') DEFAULT 'inactive'");
 playerCycleClose($pdo,10,991);playerCycleClose($pdo,10,991);
 $old=$pdo->query('SELECT * FROM players WHERE id=10')->fetch(PDO::FETCH_ASSOC);$oldUser=$pdo->query('SELECT * FROM project_users WHERE id=992')->fetch(PDO::FETCH_ASSOC);
 cycleCheck($old['status']==='archived'&&$old['whatsapp']===null&&$oldUser['status']==='inactive'&&$oldUser['username']!=='retorno'&&$oldUser['password']!==$before['password'],'Encerramento não liberou usuário/revogou credenciais');
 cycleCheck((int)$pdo->query('SELECT COUNT(*) FROM player_cycle_closures WHERE player_id=10')->fetchColumn()===1,'Encerramento duplicado');
 cycleCheck($history===$pdo->query('SELECT * FROM match_availability_responses')->fetchAll(PDO::FETCH_ASSOC),'Histórico de presença apagado');
 cycleCheck((int)$pdo->query('SELECT COUNT(*) FROM finance_wallet_requests WHERE id=500')->fetchColumn()===1,'Comprovante histórico apagado');
 cycleFails(fn()=>financeTeamParty($pdo,['team_party_kind'=>'player','team_player_id'=>10]),'nao encontrado');
 cycleCheck(!in_array(10,array_column(financeTeamPlayers($pdo),'id'))&&in_array(10,array_column(financeTeamPlayers($pdo,true),'id')),'Lista operacional/histórica incorreta');
 cycleFails(fn()=>playerProfileSave($pdo,10,'personal',['version'=>'stale']),'encerrado');
 $request=playerRegistrationSubmit($pdo,$input,bin2hex(random_bytes(32)));
 $position=(int)$pdo->query("SELECT id FROM player_positions WHERE status='active' LIMIT 1")->fetchColumn();
 $fresh=playerRegistrationReview($pdo,$request,['action'=>'approve','mode'=>'new','confirm_identity'=>'1','position_id'=>$position,'shirt_number'=>8],991);
 $new=$pdo->query('SELECT * FROM players WHERE id='.$fresh)->fetch(PDO::FETCH_ASSOC);
 cycleCheck($fresh!==10&&(int)$new['user_id']!==992&&(int)$new['participant_id']!==10,'Novo cadastro reutilizou identidade antiga');
 cycleCheck(financeTeamCreditGrossBalance($pdo,$fresh)===0&&financeTeamCents(financeTeamOutstanding($pdo,$fresh))===0,'Novo cadastro herdou financeiro');
 cycleCheck($pdo->query('SELECT player_id FROM match_availability_responses WHERE match_id=500')->fetchColumn()==10,'Histórico transferido ao novo jogador');
 cycleCheck(password_verify('nova-senha',$pdo->query('SELECT password FROM project_users WHERE id='.(int)$new['user_id'])->fetchColumn()),'Nova senha não funciona');
 // Stale pre-transaction party must not create a new charge after closure.
 financeTeamTransaction($pdo);try{cycleFails(fn()=>financeTeamChargeWrite($pdo,['party_id'=>10,'party_name'=>'Retorno'],'Cobrança tardia',100,null,'2026-11-01',991,bin2hex(random_bytes(32))),'nao encontrado');}finally{$pdo->rollBack();}
 foreach(['app/bootstrap','app/helpers','app/views']as$dir)mkdir($fixture.'/'.$dir,0700,true);
 foreach(['project_auth.php','csrf.php','settings.php']as$file)copy($root.'/bases/futebol/app/helpers/'.$file,$fixture.'/app/helpers/'.$file);
 $connection='$db='.var_export(coreTestConfig($root)['db'],true).'; $pdo=new PDO("mysql:host=".$db["host"].";dbname='.$database.';charset=utf8mb4",$db["user"],$db["pass"],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);';
 file_put_contents($fixture.'/app/bootstrap/project_bootstrap.php','<?php define("PROJECT_PATH",'.var_export($fixture,true).');define("APP_PATH",PROJECT_PATH."/app");define("PROJECT_URL","/test");$_SESSION=["project_user_id"=>$actor,"_csrf"=>"test"];'.$connection.'require APP_PATH."/helpers/project_auth.php";require APP_PATH."/helpers/csrf.php";require APP_PATH."/helpers/settings.php";function flash($type,$msg){echo $msg;}');
 $probe=static function(string $route,int $actor,array $post=[],array $get=[] )use($fixture):string{
  $code='$actor='.$actor.';$_SERVER["REQUEST_METHOD"]="POST";$_SERVER["PHP_SELF"]="/probe.php";$_POST='.var_export($post,true).';$_GET='.var_export($get,true).';require '.var_export($fixture.'/web/admin/jogadores/'.$route,true).';echo "SENTINEL";';
  $proc=proc_open([PHP_BINARY,'-r',$code],[1=>['pipe','w'],2=>['pipe','w']],$pipes);$out=stream_get_contents($pipes[1]);$err=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);cycleCheck(proc_close($proc)===0&&$err==='','Erro de rota: '.$out.$err);return $out;
 };
 cycleCheck(str_contains($probe('toggle.php',991,['_csrf'=>'test'],['id'=>10]),'encerrado'),'Rota reativou jogador encerrado');
 cycleCheck(str_contains($probe('update.php',991,['_csrf'=>'test','name'=>'Alterado'],['id'=>10]),'nao encontrado'),'Rota alterou jogador encerrado');
 cycleCheck(!str_contains($probe('delete.php',992,['_csrf'=>'test'],['id'=>11]),'SENTINEL'),'Sessão FINANCE inativa manteve acesso');
 cycleCheck($pdo->query('SELECT status FROM players WHERE id=10')->fetchColumn()==='archived','Rota antiga reativou cadastro');
 $freePosition=(int)$pdo->query("SELECT pp.id FROM player_positions pp WHERE pp.status='active' AND NOT EXISTS(SELECT 1 FROM players p WHERE p.status='active' AND p.position_id=pp.id) LIMIT 1")->fetchColumn();
 $pdo->exec("UPDATE players SET status='inactive' WHERE id=11");
 cycleCheck(str_contains($probe('toggle.php',991,['_csrf'=>'test'],['id'=>11]),'posição e camisa'),'Reativação não solicitou campos do elenco');
 $probe('update.php',991,['_csrf'=>'test','name'=>'Sem conta','status'=>'active','position_id'=>$freePosition,'shirt_number'=>9,'birth_date'=>'','dominant_foot'=>''],['id'=>11]);
 cycleCheck($pdo->query('SELECT status FROM players WHERE id=11')->fetchColumn()==='active','Jogador apenas inativo não reativou');
 $probe('toggle.php',991,['_csrf'=>'test'],['id'=>11]);
 cycleCheck($pdo->query('SELECT status FROM players WHERE id=11')->fetchColumn()==='inactive','Inativação parou de funcionar');
 playerCycleClose($pdo,11,991);
 cycleCheck($pdo->query('SELECT status FROM players WHERE id=11')->fetchColumn()==='archived','Encerramento sem login falhou');
 echo "player_cycle_test=PASS (financial blockers, rollback, legacy migration, history, new identity, stale financial write)\n";
}finally{
 $server->exec('DROP DATABASE `'.$database.'`');
 if(is_dir($fixture)){$it=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($fixture,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);foreach($it as$file){$file->isDir()?rmdir($file->getPathname()):unlink($file->getPathname());}rmdir($fixture);}
}
