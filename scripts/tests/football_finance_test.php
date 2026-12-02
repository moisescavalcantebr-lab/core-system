<?php
declare(strict_types=1);
require_once dirname(__DIR__,2).'/app/tests/database_config.php';
if(PHP_SAPI!=='cli')exit(1);
$root=dirname(__DIR__,2);$config=coreTestConfig($root);$db=$config['db'];
$server=new PDO('mysql:host='.$db['host'].';charset=utf8mb4',$db['user'],$db['pass'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$database='test_football_finance_'.bin2hex(random_bytes(5));
$fixture=sys_get_temp_dir().'/'.$database;
function ffCheck(bool $condition,string $message):void{if(!$condition)throw new RuntimeException($message);}
function ffRoute(string $route,array $post=[],array $get=[],int $actor=991):string{
    global $fixture;
    $code='$actor='.(int)$actor.';$_POST='.var_export($post,true).';$_GET='.var_export($get,true).';$_FILES=[];$_SERVER["REQUEST_METHOD"]='.var_export($post?'POST':'GET',true).';require '.var_export($fixture.'/web/admin/financeiro/'.$route,true).';';
    $process=proc_open([PHP_BINARY,'-r',$code],[1=>['pipe','w'],2=>['pipe','w']],$pipes);
    $output=stream_get_contents($pipes[1]);$errors=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);$status=proc_close($process);
    if($status!==0||$errors!=='')throw new RuntimeException('Falha na rota '.$route.': '.$errors.' '.substr($output,0,1500));
    return $output;
}
// Real multipart uploads through an isolated server bound only to loopback.
$uploadServer=null;
function ffUploadRoute(array $post,string $contents='',string $filename='comprovante.png',bool $entryRoute=false,string $uploadRoute=""):string{
    global $fixture,$uploadServer,$uploadPort;
    if($uploadServer===null){
        $socket=stream_socket_server('tcp://127.0.0.1:0',$errno,$error);if(!$socket)throw new RuntimeException('Porta de teste indisponivel');
        $uploadPort=(int)substr(strrchr(stream_socket_get_name($socket,false),':'),1);fclose($socket);
        file_put_contents($fixture.'/upload-router.php','<?php $actor=991;$route=match($_SERVER["REQUEST_URI"]){"/withdrawal"=>"time_saque_action.php","/refund"=>"store.php","/proof"=>"time_charge_action.php",default=>"time_manage_action.php"};require __DIR__."/web/admin/financeiro/".$route;');
        $uploadServer=proc_open([PHP_BINARY,'-S','127.0.0.1:'.$uploadPort,$fixture.'/upload-router.php'],[0=>['pipe','r'],1=>['file',$fixture.'/upload-server.log','a'],2=>['file',$fixture.'/upload-server.log','a']],$pipes);
        if(!is_resource($uploadServer))throw new RuntimeException('Servidor de teste indisponivel');fclose($pipes[0]);
        $ready=false;for($i=0;$i<40;$i++){if($conn=@fsockopen('127.0.0.1',$uploadPort,$errno,$error,0.1)){fclose($conn);$ready=true;break;}usleep(50000);}if(!$ready)throw new RuntimeException('Servidor de teste nao iniciou');
    }
    $boundary='finance'.bin2hex(random_bytes(12));$body='';
    foreach($post as $name=>$value)$body.="--$boundary\r\nContent-Disposition: form-data; name=\"$name\"\r\n\r\n$value\r\n";
    $body.="--$boundary\r\nContent-Disposition: form-data; name=\"receipt\"; filename=\"$filename\"\r\nContent-Type: application/octet-stream\r\n\r\n".$contents."\r\n--$boundary--\r\n";
    $context=stream_context_create(['http'=>['method'=>'POST','header'=>"Content-Type: multipart/form-data; boundary=$boundary\r\n",'content'=>$body,'ignore_errors'=>true,'timeout'=>15]]);
    $result=file_get_contents('http://127.0.0.1:'.$uploadPort.($uploadRoute!==''?$uploadRoute:($entryRoute?'/refund':'/credit')),false,$context);if($result===false)throw new RuntimeException('Falha no upload de teste');
    ffCheck(!str_contains($result,'Warning:')&&!str_contains($result,'Fatal error:'),'Erro PHP no upload');return $result;
}
$server->exec('CREATE DATABASE `'.$database.'`');
try{
    $pdo=new PDO('mysql:host='.$db['host'].';dbname='.$database.';charset=utf8mb4',$db['user'],$db['pass'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
    $pdo->exec(file_get_contents($root.'/bases/futebol/app/database/schema.sql'));
    $pdo->exec(file_get_contents($root.'/modules/financeiro/database/schema.sql'));
    $pdo->exec("CREATE TABLE matches(id INT PRIMARY KEY,participant_a VARCHAR(150),participant_b VARCHAR(150),match_date DATETIME,venue VARCHAR(150),status VARCHAR(20));INSERT INTO matches VALUES(101,'Meu Time','Visitante','2026-11-01 10:00:00','Campo de teste','scheduled')");
    $pdo->exec("INSERT INTO project_users(id,name,email,username,password,role,status) VALUES(991,'Gestor Teste','gestor@example.test','gestor','test','ADMIN','active'),(992,'Cliente Teste','cliente@example.test','cliente','test','CLIENT','active')");
    $pdo->exec("INSERT INTO players(id,name,status) VALUES(1,'Jogador sem login','active'),(2,'Jogador <dois>','inactive')");
    foreach(['app/bootstrap','app/helpers','app/views','web/admin/financeiro','web/admin/player','modules/financeiro_futebol/database']as$dir)mkdir($fixture.'/'.$dir,0700,true);
    foreach(glob($root.'/modules/financeiro/web/admin/financeiro/*.php')as$file)copy($file,$fixture.'/web/admin/financeiro/'.basename($file));
    foreach(glob($root.'/modules/financeiro_futebol/web/admin/financeiro/*.php')as$file)copy($file,$fixture.'/web/admin/financeiro/'.basename($file));
    copy($root.'/modules/financeiro_futebol/module.json',$fixture.'/modules/financeiro_futebol/module.json');
    copy($root.'/modules/financeiro_futebol/web/admin/player/credit_summary.php',$fixture.'/web/admin/player/credit_summary.php');
    copy($root.'/modules/financeiro_futebol/database/schema.sql',$fixture.'/modules/financeiro_futebol/database/schema.sql');
    foreach(['project_auth.php','csrf.php','settings.php']as$file)copy($root.'/bases/futebol/app/helpers/'.$file,$fixture.'/app/helpers/'.$file);
    $connection='$pdo=new PDO('.var_export('mysql:host='.$db['host'].';dbname='.$database.';charset=utf8mb4',true).','.var_export($db['user'],true).','.var_export($db['pass'],true).',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);';
    file_put_contents($fixture.'/app/bootstrap/project_bootstrap.php','<?php ob_start();define("PROJECT_PATH",'.var_export($fixture,true).');define("APP_PATH",PROJECT_PATH."/app");define("STORAGE_PATH",PROJECT_PATH."/web/storage");define("PROJECT_URL","/projects/finance-test/web");$_SESSION=["project_user_id"=>$actor,"_csrf"=>"test","finance_team_group_secret"=>str_repeat("9",64)];'.$connection.'require APP_PATH."/helpers/project_auth.php";require APP_PATH."/helpers/csrf.php";require APP_PATH."/helpers/settings.php";function flash($type,$message){echo $message;}function flash_show(){}function redirect($url){echo "REDIRECT:".$url;exit;}');
    $css='';foreach(['core_base.css','admin/layout.css','admin/components.css','themes/dark.css']as$file)$css.=file_get_contents($root.'/bases/futebol/web/assets/css/'.$file);
    file_put_contents($fixture.'/app/views/layout_admin.php','<?php echo "<!doctype html><html><head><meta charset=utf-8><meta name=viewport content=\"width=device-width,initial-scale=1\"><style>".'.var_export($css,true).'."body{padding:12px;background:var(--bg-body);color:var(--text-primary);font-family:Arial,sans-serif}.c-content{margin:0;max-width:1100px}</style></head><body><main class=c-content>".$content."</main></body></html>";');
    file_put_contents($fixture.'/project.json',json_encode(['plan_name'=>'Plano Gratis','billing_cycle'=>'free']));
    $count=fn()=>(int)$pdo->query('SELECT COUNT(*) FROM finance_entries')->fetchColumn();
    $entry=fn(int $id)=>$pdo->query('SELECT * FROM finance_entries WHERE id='.$id)->fetch(PDO::FETCH_ASSOC);
    $history=fn(int $id)=>(int)$pdo->query('SELECT COUNT(*) FROM finance_team_history WHERE entry_id='.$id)->fetchColumn();
    $input=['_csrf'=>'test','edit_reason'=>'Ajuste de teste','type'=>'income','status'=>'pending','title'=>'Contribuicao do time','amount'=>'50.00','due_date'=>'2026-10-25','team_party_kind'=>'player','team_player_id'=>1];
    ffCheck(str_contains(ffRoute('store.php',[...$input,'_csrf'=>'wrong']),'CSRF'),'CSRF ignorado');
    ffCheck(str_contains(ffRoute('store.php',$input,[],992),'Acesso negado'),'Cliente gravou no caixa');
    ffCheck(str_contains(ffRoute('store.php',[...$input,'team_party_kind'=>'']),'Identifique'),'Origem em branco aceita');
    ffCheck(str_contains(ffRoute('store.php',[...$input,'team_player_id'=>999]),'nao encontrado'),'Jogador inventado aceito');
    ffCheck(str_contains(ffRoute('store.php',[...$input,'due_date'=>'2026-02-30']),'data'),'Data invalida aceita');
    ffCheck(str_contains(ffRoute('store.php',[...$input,'type'=>'balance_deposit']),'Selecione'),'Modo antigo burlou validacao');
    ffCheck(str_contains(ffRoute('store.php',[...$input,'status'=>'paid','paid_at'=>'']),'data'),'Confirmado sem data aceito');
    $expenseCategory=(int)$pdo->query("SELECT id FROM finance_categories WHERE name='Campo e Quadra'")->fetchColumn();
    $incomeCategory=(int)$pdo->query("SELECT id FROM finance_categories WHERE name='Contribuição para partida'")->fetchColumn();
    ffCheck($expenseCategory>0&&$incomeCategory>0,'Categorias da partida ausentes');
    ffCheck(str_contains(ffRoute('store.php',[...$input,'category_id'=>$expenseCategory]),'nao corresponde'),'Categoria inverteu recebimento para saida');
    ffCheck(str_contains(ffRoute('store.php',[...$input,'type'=>'expense','category_id'=>$incomeCategory]),'nao corresponde'),'Categoria inverteu pagamento para entrada');
    ffCheck($count()===0,'Tentativa invalida criou lancamento');
    ffRoute('store.php',$input);$id=(int)$pdo->lastInsertId();$id=(int)$pdo->query('SELECT MAX(id) FROM finance_entries')->fetchColumn();
    ffCheck($entry($id)['party_module']==='jogadores'&&(int)$entry($id)['party_id']===1&&$entry($id)['party_name']==='Jogador sem login','Vinculo ao jogador sem login incorreto');
    ffCheck($history($id)===1&&$entry($id)['status']==='pending','Historico inicial ausente');
    ffCheck((float)$pdo->query("SELECT COALESCE(SUM(amount),0) FROM finance_entries WHERE status='paid'")->fetchColumn()===0.0,'Pendente entrou no caixa');
    $pdo->exec("UPDATE players SET name='Jogador renomeado',status='inactive' WHERE id=1");
    ffRoute('update.php',[...$input,'title'=>'Contribuicao corrigida'],['id'=>$id]);
    ffCheck($entry($id)['party_name']==='Jogador sem login','Mudanca de nome alterou historico');
    ffCheck(str_contains(ffRoute('complete.php',['_csrf'=>'test','id'=>$id]),'edit.php'),'Confirmacao rapida ignorou data');
    ffCheck($entry($id)['status']==='pending','Confirmacao sem data alterou caixa');
    ffRoute('update.php',[...$input,'status'=>'paid','paid_at'=>'2026-10-20'],['id'=>$id]);
    ffCheck($entry($id)['status']==='paid'&&$history($id)===3,'Confirmacao sem historico');
    $before=$entry($id);ffRoute('update.php',[...$input,'amount'=>'100.00'],['id'=>$id]);ffRoute('delete.php',['_csrf'=>'test'],['id'=>$id]);
    ffCheck($entry($id)===$before,'Confirmado foi reescrito ou excluido');
    ffRoute('time_cancel.php',['_csrf'=>'test','id'=>$id,'reason'=>'']);ffCheck($entry($id)===$before,'Cancelamento sem motivo');
    ffRoute('time_cancel.php',['_csrf'=>'test','id'=>$id,'reason'=>'Registro duplicado']);
    ffCheck($entry($id)['status']==='canceled'&&$history($id)===4,'Cancelamento sem trilha');
    ffRoute('time_cancel.php',['_csrf'=>'test','id'=>$id,'reason'=>'Repetido']);ffCheck($history($id)===4,'Cancelamento repetido duplicou evento');
    $external=[...$input,'type'=>'expense','status'=>'paid','paid_at'=>'2026-10-20','team_party_kind'=>'external','team_party_name'=>'Loja <Teste>'];
    ffCheck(str_contains(ffRoute('store.php',[...$external,'team_party_name'=>'']),'nome'),'Destino em branco aceito');
    ffRoute('store.php',$external);$externalId=(int)$pdo->query('SELECT MAX(id) FROM finance_entries')->fetchColumn();
    ffCheck($entry($externalId)['party_name']==='Loja <Teste>'&&$entry($externalId)['party_id']===null,'Destino ou responsavel incorreto');
    ffCheck((int)$entry($externalId)['created_by_user_id']===991,'Responsavel nao registrado');
    $pdo->exec("INSERT INTO finance_entries(type,title,amount,status) VALUES('income','Legado sem origem',12,'paid')");$legacyId=(int)$pdo->lastInsertId();$legacy=$entry($legacyId);
    $view=ffRoute('time_elenco.php');ffCheck(str_contains($view,'Loja &lt;Teste&gt;')&&!str_contains($view,'Legado sem origem'),'Historico mistura legado ou permite HTML');
    ffCheck($entry($legacyId)===$legacy&&$history($legacyId)===0,'Legado reescrito');
    file_put_contents($root.'/_deploy/football-finance-form-preview.html',ffRoute('create.php'));
    file_put_contents($root.'/_deploy/football-finance-history-preview.html',$view);
    $pdo->exec("INSERT INTO finance_wallet_requests(user_id,amount,status) VALUES(992,25,'pending')");$requestId=(int)$pdo->lastInsertId();
    ffRoute('wallet_request_review.php',['_csrf'=>'test','action'=>'approve','paid_at'=>'2026-10-20','received_amount'=>'25.00','account_checked'=>'1'],['id'=>$requestId]);
    ffCheck($pdo->query('SELECT status FROM finance_wallet_requests WHERE id='.$requestId)->fetchColumn()==='pending','Credito sem jogador identificado aprovado');
    $pdo->exec('UPDATE players SET user_id=992 WHERE id=2');
    ffRoute('wallet_request_review.php',['_csrf'=>'test','action'=>'approve','paid_at'=>'2026-10-20','received_amount'=>'25.00','account_checked'=>'1'],['id'=>$requestId]);
    $walletId=(int)$pdo->query('SELECT MAX(id) FROM finance_entries')->fetchColumn();
    ffCheck((int)$entry($walletId)['category_id']===(int)$pdo->query("SELECT id FROM finance_categories WHERE template_key='team_credit_deposit'")->fetchColumn(),'Credito aprovado sem categoria automatica');
    ffCheck($entry($walletId)['party_module']==='jogadores'&&(int)$entry($walletId)['party_id']===2&&$history($walletId)===1,'Credito aprovado sem origem ou trilha');
    $afterWalletCount=$count();ffRoute('wallet_request_review.php',['_csrf'=>'test','action'=>'approve','paid_at'=>'2026-10-20','received_amount'=>'25.00','account_checked'=>'1'],['id'=>$requestId]);ffCheck($count()===$afterWalletCount,'Credito aprovado em duplicidade');
    file_put_contents($fixture.'/project.json',json_encode(['plan_name'=>'Plano Start','billing_cycle'=>'monthly']));
    $pdo->exec("INSERT INTO finance_categories(name,type,form_model) VALUES('Parcelamento teste','income','installment'),('Recorrencia teste','income','recurring')");
    foreach(['installment','recurring']as$model){
        $category=(int)$pdo->query("SELECT id FROM finance_categories WHERE form_model='$model' ORDER BY id DESC LIMIT 1")->fetchColumn();
        $beforeSeries=$count();ffRoute('store.php',[...$input,'category_id'=>$category,'installments_total'=>3,'recurrence_count'=>3]);
        ffCheck($count()===$beforeSeries+3,'Serie financeira perdeu parcelas');
        $series=$pdo->query('SELECT id FROM finance_entries ORDER BY id DESC LIMIT 3')->fetchAll(PDO::FETCH_COLUMN);
        foreach($series as$seriesId)ffCheck($history((int)$seriesId)===1,'Serie sem trilha completa');
    }
    $category=(int)$pdo->query("SELECT id FROM finance_categories WHERE form_model='installment' ORDER BY id DESC LIMIT 1")->fetchColumn();
    $beforeSmall=$count();ffRoute('store.php',[...$input,'category_id'=>$category,'amount'=>'0.01','installments_total'=>3]);ffCheck($count()===$beforeSmall,'Criou parcelas zeradas');
    $beforeCount=$count();$pdo->exec("CREATE TRIGGER deny_team_audit BEFORE INSERT ON finance_team_history FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='test rollback'");
    ffRoute('store.php',$input);ffCheck($count()===$beforeCount,'Falha de historico deixou gravacao parcial');
    $pendingId=(int)$pdo->query("SELECT id FROM finance_entries WHERE status='pending' ORDER BY id DESC LIMIT 1")->fetchColumn();$beforePending=$entry($pendingId);
    ffRoute('update.php',[...$input,'status'=>'paid','paid_at'=>'2026-10-20'],['id'=>$pendingId]);ffCheck($entry($pendingId)===$beforePending,'Falha de historico confirmou pagamento parcial');
    $pdo->exec('DROP TRIGGER deny_team_audit');
    // Charges are obligations; only their individual receipts enter the cash ledger.
    $chargeInput=['_csrf'=>'test','action'=>'create','beneficiary_player_id'=>2,'title'=>'Cobranca parcial teste','amount'=>'100.00','due_date'=>'2026-10-25','request_key'=>str_repeat('c',64)];
    $chargeCount=fn()=>(int)$pdo->query('SELECT COUNT(*) FROM finance_team_charges')->fetchColumn();
    $chargeSnapshot=function(int $chargeId)use($pdo):array{$s=$pdo->prepare("SELECT c.*,COALESCE((SELECT SUM(e.amount) FROM finance_team_charge_payments p JOIN finance_entries e ON e.id=p.entry_id WHERE p.charge_id=c.id AND e.status='paid'),0) AS received FROM finance_team_charges c WHERE c.id=?");$s->execute([$chargeId]);return $s->fetch(PDO::FETCH_ASSOC);};
    $receiptTotal=fn()=>(string)$pdo->query("SELECT COALESCE(SUM(amount),0) FROM finance_entries WHERE source='team_payment' AND status='paid'")->fetchColumn();
    ffCheck(str_contains(ffRoute('time_charge_action.php',$chargeInput,[],992),'Acesso negado'),'Cliente criou cobranca');
    ffCheck(str_contains(ffRoute('time_charge_action.php',[...$chargeInput,'_csrf'=>'wrong']),'CSRF'),'Cobranca sem CSRF');
    ffRoute('time_charge_action.php',[...$chargeInput,'beneficiary_player_id'=>999]);ffCheck($chargeCount()===0,'Cobranca para jogador inexistente');
    $beforeChargeEntries=$count();ffRoute('time_charge_action.php',$chargeInput);
    $chargeId=(int)$pdo->query('SELECT MAX(id) FROM finance_team_charges')->fetchColumn();
    ffCheck($chargeCount()===1&&$count()===$beforeChargeEntries,'Criar cobranca movimentou caixa');
    ffRoute('time_charge_action.php',$chargeInput);ffCheck($chargeCount()===1,'Reenvio criou cobranca duplicada');
    ffRoute('time_charge_action.php',[...$chargeInput,'amount'=>'200.00']);ffCheck($chargeSnapshot($chargeId)['total_amount']==='100.00','Reenvio alterado reescreveu cobranca');
    $payInput=['_csrf'=>'test','action'=>'pay','charge_id'=>$chargeId,'amount'=>'30.00','paid_at'=>'2026-10-20','team_party_kind'=>'external','team_party_name'=>'Mae <Teste>','request_key'=>str_repeat('a',64)];
    ffRoute('time_charge_action.php',[...$payInput,'team_party_kind'=>'']);ffCheck($count()===$beforeChargeEntries,'Recebimento anonimo aceito');
    ffRoute('time_charge_action.php',$payInput,[],992);ffCheck($count()===$beforeChargeEntries,'Cliente recebeu dinheiro');
    ffRoute('time_charge_action.php',$payInput);
    $firstPayment=(int)$pdo->query('SELECT MAX(id) FROM finance_entries')->fetchColumn();
    ffCheck($entry($firstPayment)['party_name']==='Mae <Teste>'&&$entry($firstPayment)['party_id']===null,'Pagador substituido pelo beneficiario');
    ffCheck($chargeSnapshot($chargeId)['received']==='30.00'&&$receiptTotal()==='30.00','Parcial inflou caixa');
    ffCheck((int)$chargeSnapshot($chargeId)['beneficiary_player_id']===2,'Beneficiario alterado pelo pagamento');
    $partialPage=ffRoute('time_cobrancas.php',[],['charge_id'=>$chargeId]);
    ffCheck(str_contains($partialPage,'Parcial')&&str_contains($partialPage,'70,00')&&str_contains($partialPage,'Mae &lt;Teste&gt;'),'Tela nao mostra saldo parcial e pagador');
    file_put_contents($root.'/_deploy/football-finance-charge-detail-preview.html',$partialPage);
    file_put_contents($root.'/_deploy/football-finance-charges-preview.html',ffRoute('time_cobrancas.php'));
    $beforeRetry=$count();ffRoute('time_charge_action.php',$payInput);ffCheck($count()===$beforeRetry&&$receiptTotal()==='30.00','Reenvio duplicou dinheiro');
    ffRoute('time_charge_action.php',[...$payInput,'amount'=>'40.00']);ffCheck($count()===$beforeRetry,'Mesmo envio alterado criou pagamento');
    ffRoute('time_charge_action.php',[...$payInput,'amount'=>'70.01','request_key'=>str_repeat('d',64)]);ffCheck($count()===$beforeRetry,'Recebeu mais que o saldo');
    $secondPay=[...$payInput,'amount'=>'70.00','team_party_kind'=>'player','team_player_id'=>1,'request_key'=>str_repeat('b',64)];
    ffRoute('time_charge_action.php',$secondPay);$secondPayment=(int)$pdo->query('SELECT MAX(id) FROM finance_entries')->fetchColumn();
    ffCheck($receiptTotal()==='100.00'&&$chargeSnapshot($chargeId)['received']==='100.00','Quitacao duplicou valor total');
    ffCheck((int)$entry($secondPayment)['party_id']===1,'Jogador pagador confundido com beneficiario');
    ffCheck(str_contains(ffRoute('time_cobrancas.php',[],['charge_id'=>$chargeId]),'Quitada'),'Cobranca nao quitada');
    $beneficiaryView=ffRoute('time_elenco.php',[],['player_id'=>2]);
    ffCheck(str_contains($beneficiaryView,'Mae &lt;Teste&gt;')&&str_contains($beneficiaryView,'Jogador renomeado'),'Historico do beneficiario perdeu pagadores');
    ffRoute('time_charge_action.php',[...$payInput,'amount'=>'0.01','request_key'=>str_repeat('e',64)]);ffCheck($receiptTotal()==='100.00','Quitada recebeu novamente');
    ffRoute('time_charge_action.php',['_csrf'=>'test','action'=>'cancel','charge_id'=>$chargeId,'reason'=>'Teste']);ffCheck($chargeSnapshot($chargeId)['status']==='open','Cancelou cobranca com recebimentos ativos');
    ffRoute('time_cancel.php',['_csrf'=>'test','id'=>$firstPayment,'reason'=>'Recebimento duplicado']);
    ffCheck($receiptTotal()==='70.00'&&$chargeSnapshot($chargeId)['received']==='70.00','Cancelar recebimento nao reabriu pendencia');
    ffCheck(str_contains(ffRoute('time_cobrancas.php',[],['charge_id'=>$chargeId]),'Recebimento cancelado'),'Cancelamento sem trilha na cobranca');
    ffRoute('time_cancel.php',['_csrf'=>'test','id'=>$secondPayment,'reason'=>'Correcao do teste']);ffCheck($receiptTotal()==='0.00','Cancelamento nao ajustou caixa');
    ffRoute('time_charge_action.php',$payInput);ffCheck($receiptTotal()==='0.00','Reenvio ressuscitou recebimento cancelado');
    ffRoute('time_charge_action.php',['_csrf'=>'test','action'=>'cancel','charge_id'=>$chargeId,'reason'=>'Cobranca indevida']);ffCheck($chargeSnapshot($chargeId)['status']==='canceled','Cancelamento da cobranca falhou');
    ffRoute('time_charge_action.php',[...$payInput,'request_key'=>str_repeat('f',64)]);ffCheck($receiptTotal()==='0.00','Cobranca cancelada recebeu pagamento');
    ffRoute('time_charge_action.php',[...$chargeInput,'amount'=>'0.03','title'=>'Centavos','request_key'=>str_repeat('1',64)]);$centCharge=(int)$pdo->query('SELECT MAX(id) FROM finance_team_charges')->fetchColumn();
    foreach(['0.01','0.02']as$i=>$cent){ffRoute('time_charge_action.php',[...$payInput,'charge_id'=>$centCharge,'amount'=>$cent,'request_key'=>str_repeat((string)($i+2),64)]);}
    ffCheck($receiptTotal()==='0.03'&&$chargeSnapshot($centCharge)['received']==='0.03','Erro de arredondamento em centavos');
    ffRoute('time_charge_action.php',[...$chargeInput,'amount'=>'10.00','title'=>'Rollback de recebimento','request_key'=>str_repeat('4',64)]);$failCharge=(int)$pdo->query('SELECT MAX(id) FROM finance_team_charges')->fetchColumn();
    $beforeFail=$count();$pdo->exec("CREATE TRIGGER deny_charge_audit BEFORE INSERT ON finance_team_charge_history FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='test charge rollback'");
    ffRoute('time_charge_action.php',[...$payInput,'charge_id'=>$failCharge,'amount'=>'5.00','request_key'=>str_repeat('5',64)]);
    ffCheck($count()===$beforeFail&&$chargeSnapshot($failCharge)['received']==='0.00','Falha no historico deixou recebimento parcial');$pdo->exec('DROP TRIGGER deny_charge_audit');
    // Concurrent requests cannot both consume the same outstanding balance.
    ffRoute('time_charge_action.php',[...$chargeInput,'amount'=>'100.00','title'=>'Concorrencia','request_key'=>str_repeat('6',64)]);$concurrentCharge=(int)$pdo->query('SELECT MAX(id) FROM finance_team_charges')->fetchColumn();
    $requests=[];
    foreach(['7','8']as$key){
        $post=[...$payInput,'charge_id'=>$concurrentCharge,'amount'=>'70.00','request_key'=>str_repeat($key,64)];
        $code='$actor=991;$_POST='.var_export($post,true).';$_GET=[];$_FILES=[];$_SERVER["REQUEST_METHOD"]="POST";usleep(100000);require '.var_export($fixture.'/web/admin/financeiro/time_charge_action.php',true).';';
        $process=proc_open([PHP_BINARY,'-r',$code],[1=>['pipe','w'],2=>['pipe','w']],$pipes);$requests[]=[$process,$pipes];
    }
    foreach($requests as[$process,$pipes]){$output=stream_get_contents($pipes[1]);$error=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);ffCheck(proc_close($process)===0&&$error==='','Falha em requisicao concorrente');}
    ffCheck($chargeSnapshot($concurrentCharge)['received']==='70.00','Recebimentos concorrentes ultrapassaram saldo');
    $mapping=$pdo->prepare('SELECT COUNT(*) FROM finance_team_charge_payments WHERE charge_id=?');$mapping->execute([$concurrentCharge]);ffCheck((int)$mapping->fetchColumn()===1,'Concorrencia deixou registro duplicado');
    $financeIndex=ffRoute('index.php');
    ffCheck(str_contains($financeIndex,'>Financeiro</h1>')&&substr_count($financeIndex,'aria-label="Secoes do Financeiro"')===1,'Visao geral nao unificada');
    ffCheck(str_contains($financeIndex,'Transferencias entre jogadores')&&str_contains($financeIndex,'Cobrancas do elenco'),'Secoes do addon ausentes');
    ffCheck(!str_contains(ffRoute('settings.php'),'Projeto financeiro pessoal'),'Configuracao do time tratada como pessoal');
    file_put_contents($root.'/_deploy/football-finance-overview-preview.html',$financeIndex);
    foreach(['financeiro','jogadores'] as $parent){mkdir($fixture.'/modules/'.$parent,0700,true);copy($root.'/modules/'.$parent.'/module.json',$fixture.'/modules/'.$parent.'/module.json');}
    file_put_contents($fixture.'/web/admin/financeiro/sidebar_probe.php','<?php require __DIR__."/../../../app/bootstrap/project_bootstrap.php"; ob_start();require '.var_export($root.'/bases/futebol/app/views/partials/sidebar_admin.php',true).';ob_end_clean();echo json_encode(projectModuleMenus());');
    $menus=json_decode(ffRoute('sidebar_probe.php'),true,32,JSON_THROW_ON_ERROR);
    ffCheck(count(array_filter($menus,fn($m)=>$m['key']==='financeiro'))===1&&!array_filter($menus,fn($m)=>$m['slug']==='financeiro_futebol'),'Menu financeiro duplicado');
    file_put_contents($fixture.'/web/admin/financeiro/context_probe.php','<?php require __DIR__."/../../../app/bootstrap/project_bootstrap.php";require __DIR__."/helpers.php";echo json_encode([financeMode($pdo),financeUserLabel(),financeRecommendedCategoryTemplate($pdo)]);');
    ffCheck(json_decode(ffRoute('context_probe.php'),true)===['team','Jogador','financeiro_time'],'Contexto esportivo incorreto');

    ffCheck((bool)preg_match('~<p>Saldo do caixa</p>\s*<strong>R\$ 57,03</strong>~',$financeIndex),'Resumo do caixa contou cobrancas como dinheiro recebido');
    ffCheck((bool)preg_match('~<span>Pendencias liquidas</span>\s*<strong[^>]*>R\$ 240,00</strong>~',$financeIndex),'Resumo nao inclui o saldo restante das cobrancas');
    file_put_contents($fixture.'/web/admin/financeiro/dashboard_probe.php','<?php require __DIR__."/../../../app/bootstrap/project_bootstrap.php"; $panel=require '.var_export($root.'/modules/financeiro/dashboard.php',true).'; echo $panel["html"];');
    ffCheck(str_contains(ffRoute('dashboard_probe.php'),'Pendencias: R$ 240,00'),'Painel financeiro nao inclui cobrancas');
    // Explicit group preview, exact allocation and all-or-nothing creation.
    $pdo->exec("INSERT INTO players(id,name,status) VALUES(3,'Terceiro jogador','active')");
    $groupInput=['_csrf'=>'test','action'=>'preview','player_ids'=>[3,1,2],'allocation_mode'=>'split_total','amount'=>'100.00','title'=>'Rateio <Campo>','due_date'=>'2026-10-25','request_key'=>hash('sha256','first group')];
    $batchCount=fn()=>(int)$pdo->query('SELECT COUNT(*) FROM finance_team_charge_batches')->fetchColumn();
    $groupConfirm=function(array $input):array{$page=ffRoute('time_grupo.php',$input);ffCheck((bool)preg_match('/name="preview_signature" value="([a-f0-9]{64})"/',$page,$m),'Previa assinada ausente');return [...$input,'action'=>'group_create','preview_signature'=>$m[1]];};
    $groupBeforeCash=$count();$groupBeforeCharges=$chargeCount();
    ffCheck(str_contains(ffRoute('time_grupo.php',$groupInput,[],992),'Acesso negado'),'Cliente acessou criacao em grupo');
    ffCheck(str_contains(ffRoute('time_grupo.php',[...$groupInput,'_csrf'=>'wrong']),'CSRF'),'Previa sem CSRF');
    foreach([[],[1,1],[1,999],range(1,31)]as$invalid){ffRoute('time_grupo.php',[...$groupInput,'player_ids'=>$invalid]);}
    ffRoute('time_grupo.php',[...$groupInput,'amount'=>'0.02']);
    ffCheck($batchCount()===0&&$chargeCount()===$groupBeforeCharges&&$count()===$groupBeforeCash,'Previa invalida gravou dados');
    $pdo->exec("INSERT INTO finance_settings(setting_key,setting_value) VALUES('pix_key','pix-time@example.test'),('pix_receiver_name','Time de Teste') ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value)");
    $groupPreview=ffRoute('time_grupo.php',$groupInput);$confirm=$groupConfirm($groupInput);
    ffCheck(str_contains($groupPreview,'33,34')&&str_contains($groupPreview,'33,33')&&str_contains($groupPreview,'Rateio &lt;Campo&gt;'),'Rateio ou escape da previa incorreto');
    ffCheck($chargeCount()===$groupBeforeCharges,'Previa gerou cobrancas antes da confirmacao');
    ffRoute('time_charge_action.php',[...$confirm,'amount'=>'120.00']);ffRoute('time_charge_action.php',[...$confirm,'player_ids'=>[1,2]]);ffRoute('time_charge_action.php',[...$confirm,'preview_signature'=>str_repeat('0',64)]);
    ffCheck($batchCount()===0,'Confirmacao adulterada criou grupo');
    $pdo->exec("UPDATE players SET name='Nome alterado apos previa' WHERE id=3");ffRoute('time_charge_action.php',$confirm);ffCheck($batchCount()===0,'Mudanca de jogador nao invalidou previa');$pdo->exec("UPDATE players SET name='Terceiro jogador' WHERE id=3");
    ffRoute('time_charge_action.php',$confirm);$batchId=(int)$pdo->query('SELECT MAX(id) FROM finance_team_charge_batches')->fetchColumn();
    ffCheck($batchCount()===1&&$chargeCount()===$groupBeforeCharges+3&&$count()===$groupBeforeCash,'Grupo nao criou apenas obrigacoes');
    $groupRows=$pdo->query('SELECT player_id,amount,charge_id FROM finance_team_charge_batch_items WHERE batch_id='.$batchId.' ORDER BY player_id')->fetchAll(PDO::FETCH_ASSOC);
    ffCheck(array_column($groupRows,'amount')===['33.34','33.33','33.33'],'Rateio nao fecha em centavos');
    ffCheck($pdo->query('SELECT SUM(amount) FROM finance_team_charge_batch_items WHERE batch_id='.$batchId)->fetchColumn()==='100.00','Total do rateio alterado');
    ffRoute('time_charge_action.php',$confirm);ffCheck($batchCount()===1&&$chargeCount()===$groupBeforeCharges+3,'Reenvio duplicou grupo');
    $changedConfirm=$groupConfirm([...$groupInput,'amount'=>'200.00']);ffRoute('time_charge_action.php',$changedConfirm);ffCheck($batchCount()===1,'Mesma chave criou novo grupo com valor alterado');
    $creditCategoryForGroup=(int)$pdo->query("SELECT id FROM finance_categories WHERE template_key='team_credit_deposit'")->fetchColumn();ffCheck(str_contains(ffRoute('time_grupo.php',[...$groupInput,'category_id'=>$creditCategoryForGroup]),'categoria'),'Rateio aceitou categoria de deposito de credito');
    $perPlayer=[...$groupInput,'title'=>'Contribuicao por jogador','allocation_mode'=>'per_player','amount'=>'7.00','request_key'=>hash('sha256','per person')];
    ffRoute('time_charge_action.php',$groupConfirm($perPlayer));$perBatch=(int)$pdo->query('SELECT MAX(id) FROM finance_team_charge_batches')->fetchColumn();ffCheck($pdo->query('SELECT SUM(amount) FROM finance_team_charge_batch_items WHERE batch_id='.$perBatch)->fetchColumn()==='21.00','Valor por jogador calculado como total');
    $paidGroupChild=(int)$groupRows[1]['charge_id'];
    ffRoute('time_charge_action.php',[...$payInput,'charge_id'=>$paidGroupChild,'amount'=>'10.00','team_party_kind'=>'player','team_player_id'=>3,'request_key'=>hash('sha256','group receipt')]);
    ffCheck($receiptTotal()==='80.03'&&$chargeSnapshot($paidGroupChild)['received']==='10.00','Recebimento em grupo duplicou caixa');
    $groupResult=ffRoute('time_grupo.php',[],['batch_id'=>$batchId]);ffCheck(str_contains($groupResult,'90,00')&&str_contains($groupResult,'10,00'),'Grupo nao acompanha restante dos recebimentos');
    file_put_contents($root.'/_deploy/football-finance-group-preview.html',$groupPreview);file_put_contents($root.'/_deploy/football-finance-group-result-preview.html',$groupResult);
    ffCheck(str_contains($groupPreview,'id="groupMessageText"')&&str_contains($groupResult,'pix-time@example.test'),'Lista WhatsApp ou Pix configurado ausente');
    ffCheck($count()===$groupBeforeCash+1,'Gerar lista alterou lancamentos');
    $unpaidGroupChild=(int)$groupRows[0]['charge_id'];ffRoute('time_charge_action.php',['_csrf'=>'test','action'=>'cancel','charge_id'=>$unpaidGroupChild,'reason'=>'Jogador dispensado desta cobranca']);
    $canceledGroup=ffRoute('time_grupo.php',[],['batch_id'=>$batchId]);ffCheck(str_contains($canceledGroup,'Cobrancas canceladas')&&str_contains($canceledGroup,'56,66'),'Grupo manteve cobranca cancelada nas pendencias');
    file_put_contents($root.'/_deploy/football-finance-group-canceled-preview.html',$canceledGroup);
    ffRoute('time_charge_action.php',$confirm);ffCheck($chargeSnapshot($unpaidGroupChild)['status']==='canceled','Reenvio de grupo reativou cobranca cancelada');
    $beforeFailedBatches=$batchCount();$beforeFailedCharges=$chargeCount();
    $atomic=[...$groupInput,'request_key'=>hash('sha256','atomic batch'),'title'=>'Grupo atomico'];$atomicConfirm=$groupConfirm($atomic);
    $pdo->exec('CREATE TRIGGER fail_second_batch_item BEFORE INSERT ON finance_team_charge_batch_items FOR EACH ROW SET NEW.amount=IF(NEW.player_id=2,NULL,NEW.amount)');
    ffRoute('time_charge_action.php',$atomicConfirm);ffCheck($batchCount()===$beforeFailedBatches&&$chargeCount()===$beforeFailedCharges,'Falha no segundo jogador deixou grupo parcial');$pdo->exec('DROP TRIGGER fail_second_batch_item');
    $parallel=$groupConfirm([...$groupInput,'request_key'=>hash('sha256','parallel batch'),'title'=>'Grupo concorrente']);$requests=[];
    foreach([1,2]as$ignored){$code='$actor=991;$_POST='.var_export($parallel,true).';$_GET=[];$_FILES=[];$_SERVER["REQUEST_METHOD"]="POST";usleep(100000);require '.var_export($fixture.'/web/admin/financeiro/time_charge_action.php',true).';';$process=proc_open([PHP_BINARY,'-r',$code],[1=>['pipe','w'],2=>['pipe','w']],$pipes);$requests[]=[$process,$pipes];}
    foreach($requests as[$process,$pipes]){$out=stream_get_contents($pipes[1]);$error=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);ffCheck(proc_close($process)===0&&$error===''&&str_contains($out,'REDIRECT:'),'Falha de confirmacao concorrente');}
    ffCheck($batchCount()===$beforeFailedBatches+1&&$chargeCount()===$beforeFailedCharges+3,'Confirmacoes simultaneas duplicaram grupo');
    for($player=4;$player<=30;$player++)$pdo->prepare("INSERT INTO players(id,name,status) VALUES(?,?,'active')")->execute([$player,'Jogador '.$player]);
    $thirty=[...$groupInput,'player_ids'=>range(1,30),'allocation_mode'=>'per_player','amount'=>'0.01','title'=>'Trinta jogadores','request_key'=>hash('sha256','thirty players')];
    ffRoute('time_charge_action.php',$groupConfirm($thirty));$thirtyBatch=(int)$pdo->query('SELECT MAX(id) FROM finance_team_charge_batches')->fetchColumn();ffCheck((int)$pdo->query('SELECT COUNT(*) FROM finance_team_charge_batch_items WHERE batch_id='.$thirtyBatch)->fetchColumn()===30,'Grupo de trinta perdeu jogadores');
    ffCheck($pdo->query('SELECT total_amount FROM finance_team_charge_batches WHERE id='.$thirtyBatch)->fetchColumn()==='0.30','Total de trinta jogadores incorreto');
    file_put_contents($root.'/_deploy/football-finance-group-form-preview.html',ffRoute('time_grupo.php'));
    require $root.'/modules/financeiro_futebol/web/admin/financeiro/time_helpers.php';
    $beforeCash=$count();$treasury=['_csrf'=>'test','section'=>'treasury'];
    ffCheck(str_contains(ffRoute('time_manage_action.php',[...$treasury,'action'=>'account','name'=>'Banco'],[],992),'Acesso negado'),'Cliente criou caixa');
    ffRoute('time_manage_action.php',[...$treasury,'action'=>'account','name'=>'Banco']);$account=(int)$pdo->query('SELECT MAX(id) FROM finance_team_accounts')->fetchColumn();
    $opening=[...$treasury,'action'=>'opening','account_id'=>$account,'amount'=>'100.00','movement_date'=>'2026-10-01','reason'=>'Dinheiro anterior ao historico'];ffRoute('time_manage_action.php',$opening);ffRoute('time_manage_action.php',$opening);
    ffCheck(financeTeamAccountBalance($pdo,$account)===10000&&$count()===$beforeCash,'Saldo inicial virou receita ou duplicou');
    $transfer=[...$treasury,'action'=>'transfer','from_account_id'=>$account,'to_account_id'=>0,'amount'=>'30.00','movement_date'=>'2026-10-20','reason'=>'Dinheiro em especie','request_key'=>hash('sha256','transfer')];$general=financeTeamAccountBalance($pdo,0);
    ffRoute('time_manage_action.php',$transfer);ffRoute('time_manage_action.php',$transfer);ffCheck(financeTeamAccountBalance($pdo,$account)===7000&&financeTeamAccountBalance($pdo,0)===$general+3000&&$count()===$beforeCash,'Transferencia duplicou dinheiro');
    ffCheck(str_contains(ffRoute('time_manage_action.php',[...$transfer,'amount'=>'1000','request_key'=>hash('sha256','transfer insufficient')]),'insuficiente'),'Transferiu sem saldo');
    ffCheck(str_contains(ffRoute('time_manage_action.php',[...$transfer,'movement_date'=>'2026-09-30','request_key'=>hash('sha256','transfer old')]),'anterior'),'Transferencia anterior ao saldo inicial aceita');
    ffRoute('time_manage_action.php',[...$treasury,'action'=>'cancel_transfer','id'=>1,'reason'=>'Conta incorreta']);ffCheck(financeTeamAccountBalance($pdo,$account)===10000&&financeTeamAccountBalance($pdo,0)===$general,'Cancelamento nao devolveu transferencia');
    $credit=['_csrf'=>'test','section'=>'credit','kind'=>'deposit','credit_player_id'=>1,'team_party_kind'=>'external','team_party_name'=>'Pagador identificado','amount'=>'20.00','paid_at'=>'2026-10-20','account_id'=>$account,'request_key'=>hash('sha256','credit deposit')];
    ffCheck(str_contains(ffRoute('time_manage_action.php',$credit),'comprovante'),'Credito administrativo aceito sem comprovante');
    ffCheck(str_contains(ffUploadRoute($credit,'arquivo falso'),'invalido'),'Comprovante com conteudo falso aceito');
    ffCheck(str_contains(ffUploadRoute($credit,str_repeat('x',2*1024*1024+1)),'2 MB'),'Comprovante grande aceito');
    ffCheck($count()===$beforeCash,'Falha de anexo alterou o caixa');
    $png=base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+aFuoAAAAASUVORK5CYII=');
    $reservedBefore=financeTeamCashSummary($pdo);ffUploadRoute($credit,$png);$depositEntry=(int)$pdo->query('SELECT MAX(entry_id) FROM finance_team_credit_movements')->fetchColumn();ffRoute('time_manage_action.php',$credit);ffCheck($count()===$beforeCash+1&&financeTeamCreditBalance($pdo,1)===2000&&financeTeamAccountBalance($pdo,$account)===12000,'Deposito nao entrou uma unica vez no caixa');
    ffCheck((int)$entry($depositEntry)['category_id']===(int)$pdo->query("SELECT id FROM finance_categories WHERE template_key='team_credit_deposit'")->fetchColumn(),'Deposito administrativo sem categoria automatica');
    $creditReceipt=$entry($depositEntry)['receipt_path'];ffCheck(is_file($fixture.'/web/'.$creditReceipt),'Comprovante nao persistiu junto ao credito');
    ffCheck(str_contains(ffRoute('time_elenco.php',[],['entry_id'=>$depositEntry]),'Ver comprovante'),'Historico sem comprovante');
    $reservedAfter=financeTeamCashSummary($pdo);ffCheck($reservedAfter['cash']===$reservedBefore['cash']+2000&&$reservedAfter['reserved']===$reservedBefore['reserved']+2000&&$reservedAfter['free']===$reservedBefore['free'],'Credito aumentou saldo livre ou nao reservou caixa');
    file_put_contents($root.'/_deploy/football-finance-credit-deposit-preview.html',ffRoute('create.php',[],['mode'=>'player_credit']));
    $useCharge=financeTeamChargeCreate($pdo,['beneficiary_player_id'=>2,'title'=>'Cobranca para uso de credito','amount'=>'20','due_date'=>'2026-10-25','request_key'=>hash('sha256','credit charge')],991);
    $use=[...$credit,'kind'=>'use','charge_id'=>$useCharge,'amount'=>'15.00','request_key'=>hash('sha256','credit use')];ffRoute('time_manage_action.php',$use);$useId=(int)$pdo->query('SELECT MAX(id) FROM finance_team_credit_movements')->fetchColumn();ffRoute('time_manage_action.php',$use);
    $reservedUsed=financeTeamCashSummary($pdo);ffCheck($reservedUsed['cash']===$reservedAfter['cash']&&$reservedUsed['reserved']===$reservedAfter['reserved']-1500&&$reservedUsed['free']===$reservedAfter['free']+1500,'Uso de credito alterou caixa ou saldo livre incorretamente');
    ffCheck(financeTeamCreditBalance($pdo,1)===500&&financeTeamChargeSnapshot($pdo,$useCharge)['remaining_amount']==='5.00'&&$count()===$beforeCash+1,'Uso de credito duplicou caixa ou nao quitou a cobranca');
    ffCheck(str_contains(ffRoute('time_cancel.php',['_csrf'=>'test','id'=>$depositEntry,'reason'=>'Cancelar credito usado']),'utilizado'),'Cancelou credito ja utilizado');
    ffCheck(str_contains(ffRoute('time_manage_action.php',[...$use,'amount'=>'6.00','request_key'=>hash('sha256','over credit')]),'insuficiente'),'Usou credito inexistente');
    $refund=[...$credit,'reason'=>'Devolucao realizada em teste','kind'=>'refund','amount'=>'5.00','request_key'=>hash('sha256','credit refund')];ffRoute('time_manage_action.php',$refund);$refundEntry=(int)$pdo->query('SELECT MAX(entry_id) FROM finance_team_credit_movements')->fetchColumn();ffCheck(financeTeamCreditBalance($pdo,1)===0&&financeTeamAccountBalance($pdo,$account)===11500&&$count()===$beforeCash+2,'Devolucao nao reduziu credito e caixa');
    ffRoute('time_manage_action.php',['_csrf'=>'test','section'=>'credit','action'=>'cancel_use','id'=>$useId,'reason'=>'Quitacao incorreta']);ffCheck(financeTeamCreditBalance($pdo,1)===1500&&financeTeamChargeSnapshot($pdo,$useCharge)['remaining_amount']==='20.00','Cancelamento de credito nao reabriu cobranca');
    ffRoute('time_cancel.php',['_csrf'=>'test','id'=>$refundEntry,'reason'=>'Devolucao registrada em duplicidade']);ffRoute('time_cancel.php',['_csrf'=>'test','id'=>$depositEntry,'reason'=>'Credito registrado em duplicidade']);ffCheck(financeTeamCreditBalance($pdo,1)===0&&financeTeamAccountBalance($pdo,$account)===10000,'Cancelamento de credito e devolucao inconsistente');
    $parallelCredit=[...$credit,'credit_player_id'=>3,'request_key'=>hash('sha256','parallel deposit')];ffUploadRoute($parallelCredit,$png);$beforeCreditUse=$count();$requests=[];
    foreach([1,2] as $n){$target=financeTeamChargeCreate($pdo,['beneficiary_player_id'=>3,'title'=>'Quitacao concorrente '.$n,'amount'=>'15','due_date'=>'2026-10-25','request_key'=>hash('sha256','parallel target '.$n)],991);$post=[...$parallelCredit,'kind'=>'use','charge_id'=>$target,'amount'=>'15','request_key'=>hash('sha256','parallel credit use '.$n)];$code='$actor=991;$_POST='.var_export($post,true).';$_GET=[];$_FILES=[];$_SERVER["REQUEST_METHOD"]="POST";usleep(100000);require '.var_export($fixture.'/web/admin/financeiro/time_manage_action.php',true).';';$process=proc_open([PHP_BINARY,'-r',$code],[1=>['pipe','w'],2=>['pipe','w']],$pipes);$requests[]=[$process,$pipes];}
    $successes=0;foreach($requests as [$process,$pipes]){$out=stream_get_contents($pipes[1]);$error=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);ffCheck(proc_close($process)===0&&$error==='','Falha na concorrencia de credito');if(str_contains($out,'REDIRECT:'))$successes++;}
    ffCheck($successes===1&&financeTeamCreditBalance($pdo,3)===500&&$count()===$beforeCreditUse,'Usos concorrentes gastaram credito duas vezes');
    $beforeFail=$count();$pdo->exec("CREATE TRIGGER fail_credit_audit BEFORE INSERT ON finance_team_credit_history FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='audit failure'");ffRoute('time_manage_action.php',[...$credit,'request_key'=>hash('sha256','failed credit')]);$pdo->exec('DROP TRIGGER fail_credit_audit');ffCheck($count()===$beforeFail&&financeTeamCreditBalance($pdo,1)===0,'Falha no historico deixou dinheiro ou credito parcial');
    $mine=ffRoute('meu_saldo.php',[],['player_id'=>1],992);ffCheck(str_contains($mine,'Meu financeiro')&&!str_contains($mine,'Jogador renomeado')&&!str_contains($mine,'Pagador identificado'),'Consulta propria vazou outro jogador');
    $pdo->exec('UPDATE players SET user_id=992 WHERE id=1');ffCheck(str_contains(ffRoute('meu_saldo.php',[],[],992),'único jogador'),'Vinculo ambiguo acessou dados');$pdo->exec('UPDATE players SET user_id=NULL WHERE id=1');
    $ownerCredit=[...$credit,'payer_is_owner'=>'1','credit_player_id'=>2,'request_key'=>hash('sha256','owner credit')];
    $countBeforeOwner=$count();ffUploadRoute($ownerCredit,$png);$ownerEntry=(int)$pdo->query('SELECT MAX(id) FROM finance_entries')->fetchColumn();
    ffCheck($count()===$countBeforeOwner+1&&(int)$entry($ownerEntry)['party_id']===2&&(int)$entry($ownerEntry)['created_by_user_id']===991,'Credito do jogador perdeu identidade ou responsavel');
    $filesBefore=glob($fixture.'/web/storage/uploads/finance_receipts/*');$cashBeforeFailure=financeTeamCashSummary($pdo);
    ffUploadRoute([...$ownerCredit,'account_id'=>999999,'request_key'=>hash('sha256','invalid credit account')],$png);
    ffCheck($count()===$countBeforeOwner+1&&glob($fixture.'/web/storage/uploads/finance_receipts/*')===$filesBefore&&financeTeamCashSummary($pdo)===$cashBeforeFailure,'Falha no credito deixou dinheiro ou anexo orfao');
    $pdo->exec("CREATE TRIGGER fail_credit_audit BEFORE INSERT ON finance_team_credit_history FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='synthetic credit failure'");
    ffUploadRoute([...$ownerCredit,'request_key'=>hash('sha256','failed credit audit')],$png);$pdo->exec('DROP TRIGGER fail_credit_audit');
    ffCheck($count()===$countBeforeOwner+1&&glob($fixture.'/web/storage/uploads/finance_receipts/*')===$filesBefore&&financeTeamCashSummary($pdo)===$cashBeforeFailure,'Falha de historico deixou credito parcial ou comprovante orfao');
    // New-entry checkout uses existing credit; it never creates another cash entry.
    ffUploadRoute([...$ownerCredit,'credit_player_id'=>4,'amount'=>'50.00','request_key'=>hash('sha256','checkout deposit')],$png);
    file_put_contents($root.'/_deploy/football-finance-credit-checkout-preview.html',ffRoute('create.php'));
    $checkout=['_csrf'=>'test','type'=>'income','status'=>'paid','payment_method'=>'player_credit','team_party_kind'=>'player','team_player_id'=>4,'title'=>'Partida paga com credito','description'=>'Baixa de credito de teste','category_id'=>$incomeCategory,'amount'=>'15.00','paid_at'=>'2026-10-23','request_key'=>hash('sha256','checkout payment')];
    $checkoutCash=financeTeamCashSummary($pdo);$checkoutCount=$count();$checkoutCharges=$chargeCount();$checkoutCredit=financeTeamCreditBalance($pdo,4);
    foreach([['status'=>'pending'],['type'=>'expense'],['team_party_kind'=>'external'],['team_player_id'=>99999],['category_id'=>$expenseCategory],['category_id'=>99999],['request_key'=>''],['amount'=>'500'],['paid_at'=>'2026-02-30']] as $invalid){
        ffRoute('store.php',[...$checkout,...$invalid]);ffCheck($count()===$checkoutCount&&$chargeCount()===$checkoutCharges&&financeTeamCashSummary($pdo)===$checkoutCash,'Checkout invalido deixou movimentacao parcial');
    }
    ffCheck(str_contains(ffRoute('store.php',[...$checkout,'_csrf'=>'wrong']),'CSRF'),'Checkout sem CSRF');
    ffCheck(str_contains(ffRoute('store.php',$checkout,[],992),'Acesso negado'),'Jogador executou checkout administrativo');
    $checkoutResult=ffRoute('store.php',$checkout);$checkoutCharge=(int)$pdo->query('SELECT MAX(id) FROM finance_team_charges')->fetchColumn();
    $checkoutMovement=$pdo->query('SELECT * FROM finance_team_credit_movements ORDER BY id DESC LIMIT 1')->fetch(PDO::FETCH_ASSOC);
    $checkoutAfter=financeTeamCashSummary($pdo);
    file_put_contents($root.'/_deploy/football-finance-credit-detail-preview.html',ffRoute('time_elenco.php',[],['credit_id'=>$checkoutMovement['id']]));
    ffCheck(str_contains($checkoutResult,'time_cobrancas.php?charge_id='.$checkoutCharge)&&$count()===$checkoutCount&&$chargeCount()===$checkoutCharges+1,'Checkout duplicou dinheiro ou nao abriu registro');
    ffCheck(financeTeamCreditBalance($pdo,4)===$checkoutCredit-1500&&financeTeamChargeSnapshot($pdo,$checkoutCharge)['remaining_amount']==='0.00'&&$checkoutMovement['entry_id']===null&&(int)$checkoutMovement['actor_user_id']===991,'Checkout nao vinculou jogador, cobranca e responsavel');
    ffCheck($checkoutAfter['cash']===$checkoutCash['cash']&&$checkoutAfter['reserved']===$checkoutCash['reserved']-1500&&$checkoutAfter['free']===$checkoutCash['free']+1500,'Checkout alterou caixa ou reserva incorretamente');
    ffRoute('store.php',$checkout);ffCheck(financeTeamCashSummary($pdo)===$checkoutAfter&&$chargeCount()===$checkoutCharges+1,'Reenvio do checkout duplicou pagamento');
    ffCheck(str_contains(ffRoute('store.php',[...$checkout,'amount'=>'10.00']),'utilizado')&&financeTeamCashSummary($pdo)===$checkoutAfter,'Reenvio com outro valor foi aceito');
    $pdo->exec("CREATE TRIGGER fail_checkout_audit BEFORE INSERT ON finance_team_credit_history FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='synthetic checkout failure'");
    ffRoute('store.php',[...$checkout,'amount'=>'1.00','request_key'=>hash('sha256','checkout failure')]);$pdo->exec('DROP TRIGGER fail_checkout_audit');
    ffCheck($chargeCount()===$checkoutCharges+1&&financeTeamCashSummary($pdo)===$checkoutAfter,'Falha de auditoria deixou cobranca ou credito parcial');
    file_put_contents($root.'/_deploy/football-finance-credit-checkout-result-preview.html',ffRoute('time_cobrancas.php',[],['charge_id'=>$checkoutCharge]));
    $requests=[];foreach([1,2] as $n){$post=[...$checkout,'amount'=>'25.00','request_key'=>hash('sha256','parallel checkout '.$n)];$code='$actor=991;$_POST='.var_export($post,true).';$_GET=[];$_FILES=[];$_SERVER["REQUEST_METHOD"]="POST";usleep(100000);require '.var_export($fixture.'/web/admin/financeiro/store.php',true).';';$process=proc_open([PHP_BINARY,'-r',$code],[1=>['pipe','w'],2=>['pipe','w']],$pipes);$requests[]=[$process,$pipes];}
    $checkoutSuccesses=0;foreach($requests as [$process,$pipes]){$out=stream_get_contents($pipes[1]);$errors=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);ffCheck(proc_close($process)===0&&$errors==='','Erro na concorrencia de checkout');if(str_contains($out,'REDIRECT:'))$checkoutSuccesses++;}
    ffCheck($checkoutSuccesses===1&&$chargeCount()===$checkoutCharges+2&&financeTeamCreditBalance($pdo,4)===1000&&$count()===$checkoutCount,'Concorrencia gastou credito duas vezes ou deixou cobranca pendente');
    ffRoute('time_manage_action.php',['_csrf'=>'test','section'=>'credit','action'=>'cancel_use','id'=>$checkoutMovement['id'],'reason'=>'Cancelar pagamento de teste']);
    ffCheck(financeTeamCreditBalance($pdo,4)===2500&&financeTeamChargeSnapshot($pdo,$checkoutCharge)['remaining_amount']==='15.00'&&$count()===$checkoutCount,'Cancelamento do checkout nao devolveu credito ou movimentou caixa');
    // Both refunds are paid cash outflows, with distinct credit effects and strict origins.
    $creditRefundCategory=(int)$pdo->query("SELECT id FROM finance_categories WHERE template_key='team_refund_credit'")->fetchColumn();
    $paymentRefundCategory=(int)$pdo->query("SELECT id FROM finance_categories WHERE template_key='team_refund_payment'")->fetchColumn();
    ffCheck($creditRefundCategory>0&&$paymentRefundCategory>0,'Categorias de devolucao ausentes');
    ffUploadRoute([...$ownerCredit,'credit_player_id'=>5,'amount'=>'20.00','request_key'=>hash('sha256','refund seed credit')],$png);
    $seedDeposit=(int)$pdo->query('SELECT MAX(id) FROM finance_entries')->fetchColumn();
    $creditRefund=['_csrf'=>'test','type'=>'expense','status'=>'paid','payment_method'=>'pix','team_party_kind'=>'player','team_player_id'=>5,'title'=>'Devolucao de credito de teste','category_id'=>$creditRefundCategory,'amount'=>'5.00','paid_at'=>'2026-10-23','account_id'=>$account,'refund_reason'=>'Saldo devolvido a pedido do jogador','request_key'=>hash('sha256','credit refund via entry')];
    $beforeRefund=financeTeamCashSummary($pdo);$beforeRefundCount=$count();
    foreach([['refund_reason'=>''],['amount'=>'25'],['team_player_id'=>6],['status'=>'pending'],['type'=>'income'],['payment_method'=>'player_credit'],['account_id'=>99999]] as $invalid){ffRoute('store.php',[...$creditRefund,...$invalid]);ffCheck($count()===$beforeRefundCount&&financeTeamCashSummary($pdo)===$beforeRefund,'Devolucao de credito invalida alterou saldo');}
    ffCheck(str_contains(ffRoute('store.php',[...$creditRefund,'_csrf'=>'wrong']),'CSRF'),'Devolucao sem CSRF');
    ffCheck(str_contains(ffRoute('store.php',$creditRefund,[],992),'Acesso negado'),'Cliente registrou devolucao');
    ffRoute('store.php',$creditRefund);$creditRefundEntry=(int)$pdo->query('SELECT MAX(id) FROM finance_entries')->fetchColumn();$creditRefundCash=financeTeamCashSummary($pdo);
    ffCheck($creditRefundCash['cash']===$beforeRefund['cash']-500&&$creditRefundCash['reserved']===$beforeRefund['reserved']-500&&$creditRefundCash['free']===$beforeRefund['free']&&financeTeamCreditBalance($pdo,5)===1500,'Devolucao de credito incorreta');
    ffCheck((int)$entry($creditRefundEntry)['category_id']===$creditRefundCategory&&$entry($creditRefundEntry)['source']==='team_credit_refund','Devolucao sem categoria ou fonte');
    ffRoute('store.php',$creditRefund);ffCheck($count()===$beforeRefundCount+1&&financeTeamCashSummary($pdo)===$creditRefundCash,'Reenvio duplicou devolucao de credito');
    ffRoute('time_cancel.php',['_csrf'=>'test','id'=>$creditRefundEntry,'reason'=>'Corrigir devolucao de teste']);ffCheck(financeTeamCashSummary($pdo)===$beforeRefund&&financeTeamCreditBalance($pdo,5)===2000,'Cancelar devolucao de credito nao restaurou saldo');
    ffRoute('store.php',[...$input,'type'=>'income','status'=>'paid','paid_at'=>'2026-10-20','amount'=>'30.00','title'=>'Pagamento para devolver','team_player_id'=>5,'match_id'=>101,'category_id'=>$incomeCategory,'account_id'=>$account]);$originalRefundId=(int)$pdo->query('SELECT MAX(id) FROM finance_entries')->fetchColumn();$originalRefundEntry=$entry($originalRefundId);
    $paymentRefund=[...$creditRefund,'category_id'=>$paymentRefundCategory,'title'=>'Devolucao de pagamento de teste','amount'=>'10.00','refund_original_id'=>$originalRefundId,'request_key'=>hash('sha256','payment refund entry')];
    $beforePaymentRefund=financeTeamCashSummary($pdo);$beforePaymentRefundCount=$count();
    file_put_contents($root.'/_deploy/football-finance-refund-form-preview.html',ffRoute('create.php'));
    foreach([['refund_original_id'=>0],['refund_original_id'=>$seedDeposit],['team_player_id'=>6],['amount'=>'31.00'],['paid_at'=>'2026-10-19'],['refund_reason'=>''],['status'=>'pending'],['payment_method'=>'player_credit']] as $invalid){ffRoute('store.php',[...$paymentRefund,...$invalid]);ffCheck($count()===$beforePaymentRefundCount&&financeTeamCashSummary($pdo)===$beforePaymentRefund,'Devolucao de pagamento invalida alterou saldo');}
    ffUploadRoute($paymentRefund,$png,'devolucao.png',true);$paymentRefundEntry=(int)$pdo->query('SELECT MAX(id) FROM finance_entries')->fetchColumn();$afterPaymentRefund=financeTeamCashSummary($pdo);
    ffCheck($afterPaymentRefund['cash']===$beforePaymentRefund['cash']-1000&&$afterPaymentRefund['reserved']===$beforePaymentRefund['reserved']&&$afterPaymentRefund['free']===$beforePaymentRefund['free']-1000&&financeTeamCreditBalance($pdo,5)===2000,'Devolucao de pagamento mexeu no credito ou nao saiu do caixa');
    ffCheck(is_file($fixture.'/web/'.$entry($paymentRefundEntry)['receipt_path']),'Comprovante opcional da devolucao nao foi preservado');
    ffCheck($entry($originalRefundId)===$originalRefundEntry&&financeTeamPaymentRefunded($pdo,$originalRefundId)===1000,'Devolucao alterou recebimento original ou perdeu vinculo');
    ffRoute('store.php',$paymentRefund);ffCheck($count()===$beforePaymentRefundCount+1&&financeTeamCashSummary($pdo)===$afterPaymentRefund,'Reenvio duplicou devolucao de pagamento');
    ffCheck(str_contains(ffRoute('store.php',[...$paymentRefund,'amount'=>'11.00']),'utilizado'),'Chave de devolucao reutilizada com outro valor');
    ffCheck(str_contains(ffRoute('time_cancel.php',['_csrf'=>'test','id'=>$originalRefundId,'reason'=>'Cancelar original devolvido']),'devolucoes'),'Cancelou original com devolucao ativa');
    ffRoute('update.php',[...$input,'title'=>'Alteracao proibida','status'=>'paid','paid_at'=>'2026-10-20','edit_revision'=>(string)financeTeamEditRevision($pdo,$originalRefundId)],['id'=>$originalRefundId]);ffCheck($entry($originalRefundId)===$originalRefundEntry,'Editou original com devolucao ativa');
    ffRoute('store.php',[...$paymentRefund,'amount'=>'20.00','request_key'=>hash('sha256','second partial refund')]);ffCheck(financeTeamPaymentRefunded($pdo,$originalRefundId)===3000,'Segunda devolucao parcial incorreta');
    $afterFullRefund=financeTeamCashSummary($pdo);ffRoute('store.php',[...$paymentRefund,'amount'=>'0.01','request_key'=>hash('sha256','excess refund')]);ffCheck(financeTeamCashSummary($pdo)===$afterFullRefund,'Devolveu acima do recebimento original');
    file_put_contents($root.'/_deploy/football-finance-refund-history-preview.html',ffRoute('time_elenco.php',[],['entry_id'=>$originalRefundId]));
    ffRoute('time_cancel.php',['_csrf'=>'test','id'=>$paymentRefundEntry,'reason'=>'Corrigir devolucao parcial']);ffCheck(financeTeamPaymentRefunded($pdo,$originalRefundId)===2000&&financeTeamCreditBalance($pdo,5)===2000,'Cancelar devolucao nao liberou limite do pagamento');
    $requests=[];$beforeConcurrentRefund=$count();foreach([1,2] as $n){$post=[...$paymentRefund,'amount'=>'7.00','request_key'=>hash('sha256','parallel refund '.$n)];$code='$actor=991;$_POST='.var_export($post,true).';$_GET=[];$_FILES=[];$_SERVER["REQUEST_METHOD"]="POST";usleep(100000);require '.var_export($fixture.'/web/admin/financeiro/store.php',true).';';$process=proc_open([PHP_BINARY,'-r',$code],[1=>['pipe','w'],2=>['pipe','w']],$pipes);$requests[]=[$process,$pipes];}
    $refundSuccesses=0;foreach($requests as [$process,$pipes]){$out=stream_get_contents($pipes[1]);$errors=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);ffCheck(proc_close($process)===0&&$errors==='','Erro na concorrencia da devolucao');if(str_contains($out,'REDIRECT:'))$refundSuccesses++;}
    ffCheck($refundSuccesses===1&&$count()===$beforeConcurrentRefund+1&&financeTeamPaymentRefunded($pdo,$originalRefundId)===2700,'Devolucoes concorrentes excederam o limite');
    $beforeFailedRefund=financeTeamCashSummary($pdo);$failedRefundCount=$count();$refundFiles=glob($fixture.'/web/storage/uploads/finance_receipts/*');
    $pdo->exec("CREATE TRIGGER fail_refund_history BEFORE INSERT ON finance_team_history FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='synthetic refund failure'");ffUploadRoute([...$paymentRefund,'amount'=>'1.00','request_key'=>hash('sha256','failed payment refund')],$png,'devolucao.png',true);$pdo->exec('DROP TRIGGER fail_refund_history');
    ffCheck(glob($fixture.'/web/storage/uploads/finance_receipts/*')===$refundFiles&&$count()===$failedRefundCount&&financeTeamCashSummary($pdo)===$beforeFailedRefund&&financeTeamPaymentRefunded($pdo,$originalRefundId)===2700,'Falha de historico deixou devolucao parcial');
    $pdo->prepare('UPDATE finance_categories SET name=? WHERE id=?')->execute(['Reembolso de pagamento',$paymentRefundCategory]);
    ffRoute('store.php',[...$paymentRefund,'amount'=>'1.00','request_key'=>hash('sha256','renamed refund category')]);ffCheck(financeTeamPaymentRefunded($pdo,$originalRefundId)===2800,'Renomear categoria quebrou o vinculo de devolucao');
    $pdo->prepare('UPDATE finance_categories SET name=? WHERE id=?')->execute(['Devolução de pagamento',$paymentRefundCategory]);
    $creditPage=ffRoute('time_creditos.php');ffCheck(!str_contains($creditPage,'id="creditForm"')&&!str_contains($creditPage,'cancel_use'),'Pagina de creditos ainda contem formulario ou cancelamento');
    // Player transfers redistribute credit atomically; they never move cash.
    ffUploadRoute([...$ownerCredit,'credit_player_id'=>6,'amount'=>'50.00','request_key'=>hash('sha256','player transfer seed')],$png);$transferDeposit=(int)$pdo->query('SELECT MAX(id) FROM finance_entries')->fetchColumn();
    $playerTransfer=['_csrf'=>'test','section'=>'credit_transfer','action'=>'transfer','from_player_id'=>6,'to_player_id'=>7,'amount'=>'20.00','movement_date'=>'2026-10-24','reason'=>'Credito cedido ao colega','request_key'=>hash('sha256','player credit transfer')];
    $playerTransferCash=financeTeamCashSummary($pdo);$transferEntryCount=$count();$creditTransferCount=fn()=>(int)$pdo->query('SELECT COUNT(*) FROM finance_team_credit_transfers')->fetchColumn();
    foreach([['from_player_id'=>0],['to_player_id'=>6],['to_player_id'=>99999],['amount'=>'51'],['amount'=>'0'],['amount'=>'-1'],['movement_date'=>'2026-02-30'],['reason'=>''],['request_key'=>'']] as $invalid){ffRoute('time_manage_action.php',[...$playerTransfer,...$invalid]);ffCheck($creditTransferCount()===0&&financeTeamCashSummary($pdo)===$playerTransferCash&&financeTeamCreditBalance($pdo,6)===5000,'Transferencia invalida alterou saldos');}
    ffCheck(str_contains(ffRoute('time_manage_action.php',[...$playerTransfer,'_csrf'=>'wrong']),'CSRF'),'Transferencia sem CSRF');
    ffCheck(str_contains(ffRoute('time_manage_action.php',$playerTransfer,[],992),'Acesso negado'),'Cliente transferiu credito de outro jogador');
    $transferResponse=ffRoute('time_manage_action.php',$playerTransfer);$playerTransferId=(int)$pdo->query('SELECT MAX(id) FROM finance_team_credit_transfers')->fetchColumn();
    ffCheck(financeTeamCreditBalance($pdo,6)===3000&&financeTeamCreditBalance($pdo,7)===2000&&$count()===$transferEntryCount&&financeTeamCashSummary($pdo)===$playerTransferCash,'Transferencia nao redistribuiu credito ou movimentou caixa: '.$transferResponse.' '.json_encode([financeTeamCreditBalance($pdo,6),financeTeamCreditBalance($pdo,7),$count(),$transferEntryCount,financeTeamCashSummary($pdo),$playerTransferCash]));
    $transferEvent=$pdo->query('SELECT * FROM finance_team_credit_transfer_history ORDER BY id DESC LIMIT 1')->fetch(PDO::FETCH_ASSOC);
    ffCheck((int)$transferEvent['actor_user_id']===991&&$transferEvent['reason']===$playerTransfer['reason']&&json_decode($transferEvent['before_json'],true)['from_balance']==='50.00'&&json_decode($transferEvent['after_json'],true)['to_balance']==='20.00','Transferencia sem responsavel ou antes/depois');
    ffRoute('time_manage_action.php',$playerTransfer);ffCheck($creditTransferCount()===1&&financeTeamCreditBalance($pdo,6)===3000,'Reenvio duplicou transferencia');
    ffCheck(str_contains(ffRoute('time_manage_action.php',[...$playerTransfer,'amount'=>'21.00']),'utilizado'),'Chave de transferencia reutilizada com outro valor');
    $pdo->exec("CREATE TRIGGER fail_transfer_history BEFORE INSERT ON finance_team_credit_transfer_history FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='synthetic transfer failure'");
    ffRoute('time_manage_action.php',[...$playerTransfer,'amount'=>'1.00','request_key'=>hash('sha256','failed transfer')]);
    ffRoute('time_manage_action.php',['_csrf'=>'test','section'=>'credit_transfer','action'=>'cancel','id'=>$playerTransferId,'reason'=>'Cancelamento de teste']);$pdo->exec('DROP TRIGGER fail_transfer_history');
    ffCheck($creditTransferCount()===1&&financeTeamCreditBalance($pdo,6)===3000&&financeTeamCreditBalance($pdo,7)===2000,'Falha de auditoria deixou criacao ou cancelamento parcial');
    file_put_contents($root.'/_deploy/football-finance-player-transfers-preview.html',ffRoute('time_caixas.php'));
    file_put_contents($root.'/_deploy/football-finance-player-transfer-history-preview.html',ffRoute('time_elenco.php',[],['transfer_id'=>$playerTransferId]));
    $transferCheckout=[...$checkout,'paid_at'=>'2026-10-24','team_player_id'=>7,'amount'=>'15.00','request_key'=>hash('sha256','spend transferred credit')];ffRoute('store.php',$transferCheckout);$transferUseId=(int)$pdo->query("SELECT MAX(id) FROM finance_team_credit_movements WHERE kind='use'")->fetchColumn();
    ffCheck(financeTeamCreditBalance($pdo,7)===500,'Destino nao conseguiu utilizar credito transferido');
    ffCheck(str_contains(ffRoute('time_manage_action.php',['_csrf'=>'test','section'=>'credit_transfer','action'=>'cancel','id'=>$playerTransferId,'reason'=>'Tentar desfazer credito utilizado']),'utilizou'),'Cancelou transferencia cujo saldo foi utilizado');
    $requests=[];foreach([8,9] as $target){$post=[...$playerTransfer,'to_player_id'=>$target,'request_key'=>hash('sha256','parallel player transfer '.$target)];$code='$actor=991;$_POST='.var_export($post,true).';$_GET=[];$_FILES=[];$_SERVER["REQUEST_METHOD"]="POST";usleep(100000);require '.var_export($fixture.'/web/admin/financeiro/time_manage_action.php',true).';';$process=proc_open([PHP_BINARY,'-r',$code],[1=>['pipe','w'],2=>['pipe','w']],$pipes);$requests[]=[$process,$pipes];}
    $transferSuccesses=0;foreach($requests as [$process,$pipes]){$out=stream_get_contents($pipes[1]);$errors=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);ffCheck(proc_close($process)===0&&$errors==='','Erro na concorrencia de transferencia');if(str_contains($out,'REDIRECT:'))$transferSuccesses++;}
    ffCheck($transferSuccesses===1&&$creditTransferCount()===2&&financeTeamCreditBalance($pdo,6)===1000&&$count()===$transferEntryCount,'Transferencias concorrentes gastaram credito duas vezes ou criaram dinheiro');
    $pdo->exec('UPDATE players SET user_id=NULL WHERE id=2');$pdo->exec('UPDATE players SET user_id=992 WHERE id=7');
    $ownTransfer=ffRoute('meu_saldo.php',[],['player_id'=>6],992);ffCheck(str_contains($ownTransfer,'Recebido de Jogador 6')&&!str_contains($ownTransfer,'Jogador 8')&&!str_contains($ownTransfer,'Jogador 9'),'Consulta propria nao isolou transferencias do jogador');
    $pdo->exec('UPDATE players SET user_id=NULL WHERE id=7');$pdo->exec('UPDATE players SET user_id=992 WHERE id=2');
    ffRoute('time_manage_action.php',['_csrf'=>'test','section'=>'credit','action'=>'cancel_use','id'=>$transferUseId,'reason'=>'Restaurar credito de teste']);
    $cancelPlayerTransfer=['_csrf'=>'test','section'=>'credit_transfer','action'=>'cancel','id'=>$playerTransferId,'reason'=>'Corrigir transferencia'];
    ffRoute('time_manage_action.php',$cancelPlayerTransfer);ffRoute('time_manage_action.php',$cancelPlayerTransfer);
    ffCheck(financeTeamCreditBalance($pdo,6)===3000&&financeTeamCreditBalance($pdo,7)===0&&financeTeamCashSummary($pdo)===$playerTransferCash,'Cancelamento nao devolveu credito ou alterou caixa');
    ffCheck(str_contains(ffRoute('time_cancel.php',['_csrf'=>'test','id'=>$transferDeposit,'reason'=>'Deposito ainda transferido']),'utilizado'),'Cancelou deposito cujo credito esta com outro jogador');
    $remainingTransfer=(int)$pdo->query("SELECT id FROM finance_team_credit_transfers WHERE status='active' ORDER BY id DESC LIMIT 1")->fetchColumn();ffRoute('time_manage_action.php',[...$cancelPlayerTransfer,'id'=>$remainingTransfer]);
    ffCheck(financeTeamCreditBalance($pdo,6)===5000&&financeTeamCashSummary($pdo)===$playerTransferCash&&$count()===$transferEntryCount,'Cancelar transferencias nao restaurou o total original');
    $transferPage=ffRoute('time_caixas.php');ffCheck(!str_contains($transferPage,'from_account_id')&&!str_contains($transferPage,'Adicionar caixa')&&!str_contains($transferPage,'Saldo inicial'),'Pagina ainda contem operacoes de contas do caixa');
    file_put_contents($root.'/_deploy/football-finance-treasury-preview.html',ffRoute('time_caixas.php'));file_put_contents($root.'/_deploy/football-finance-credit-preview.html',ffRoute('time_creditos.php'));

    $pdo->exec("INSERT INTO players(id,name,status) VALUES(100,'Jogador de saque sem dívidas prévias','active')");
    // Withdrawals reserve available credit; only a confirmed Pix changes cash.
    ffUploadRoute([...$ownerCredit,'credit_player_id'=>100,'amount'=>'50.00','request_key'=>hash('sha256','withdrawal deposit')],$png);
    $wdDeposit=(int)$pdo->query('SELECT MAX(id) FROM finance_entries')->fetchColumn();
    $wdCash=financeTeamCashSummary($pdo);$wdEntries=$count();
    $wd=['_csrf'=>'test','action'=>'request','player_id'=>100,'amount'=>'20.00','pix_key'=>'jogador10@example.test','pix_holder'=>'Jogador Dez','reason'=>'Saque de teste','request_key'=>hash('sha256','withdrawal request')];
    $wdCount=fn()=>(int)$pdo->query('SELECT COUNT(*) FROM finance_team_withdrawals')->fetchColumn();
    foreach([['amount'=>'51.00'],['amount'=>'0'],['pix_key'=>''],['pix_holder'=>''],['reason'=>''],['request_key'=>'']] as $invalid){ffRoute('time_saque_action.php',[...$wd,...$invalid]);ffCheck($wdCount()===0&&financeTeamCashSummary($pdo)===$wdCash,'Pedido invalido alterou caixa');}
    ffCheck(str_contains(ffRoute('time_saque_action.php',[...$wd,'_csrf'=>'wrong']),'CSRF'),'Saque sem CSRF');
    ffRoute('time_saque_action.php',$wd);$wdId=(int)$pdo->query('SELECT MAX(id) FROM finance_team_withdrawals')->fetchColumn();
    ffCheck($wdId>0&&financeTeamCreditBalance($pdo,100)===3000&&financeTeamCreditHeld($pdo,100)===2000&&financeTeamCreditGrossBalance($pdo,100)===5000&&financeTeamCashSummary($pdo)===$wdCash&&$count()===$wdEntries,'Reserva movimentou caixa ou saldo incorreto');
    ffRoute('time_saque_action.php',$wd);ffCheck($wdCount()===1,'Reenvio duplicou pedido');
    ffCheck(str_contains(ffRoute('time_saque_action.php',[...$wd,'amount'=>'21']),'utilizado'),'Reutilizou chave de saque');
    ffRoute('time_manage_action.php',[...$playerTransfer,'from_player_id'=>100,'to_player_id'=>11,'amount'=>'40','request_key'=>hash('sha256','reserved transfer')]);
    ffCheck(financeTeamCreditBalance($pdo,100)===3000&&financeTeamCreditBalance($pdo,11)===0,'Transferencia consumiu reserva');
    ffRoute('store.php',[...$checkout,'team_player_id'=>100,'amount'=>'40','request_key'=>hash('sha256','reserved checkout')]);
    ffRoute('time_cancel.php',['_csrf'=>'test','id'=>$wdDeposit,'reason'=>'Deposito reservado']);
    ffCheck(financeTeamCreditBalance($pdo,100)===3000&&$count()===$wdEntries,'Pagamento ou cancelamento consumiu reserva');
    $pay=['_csrf'=>'test','action'=>'pay','id'=>$wdId,'account_id'=>$account,'paid_at'=>'2026-10-24'];
    ffUploadRoute($pay,$png,'pix.png',false,'/withdrawal');ffCheck($count()===$wdEntries,'Pagou pedido sem aprovar');
    ffCheck(!str_contains(ffRoute('time_saques.php',[],['id'=>$wdId],992),'jogador10@example.test'),'Outro jogador viu chave Pix');
    $pdo->exec('UPDATE players SET user_id=NULL WHERE id=2');$pdo->exec('UPDATE players SET user_id=992 WHERE id=100');
    $own=ffRoute('time_saques.php',[],['id'=>$wdId],992);ffCheck(str_contains($own,'jogador10@example.test')&&!str_contains($own,'withdrawalPayForm'),'Dono sem acesso ou pagando o proprio saque');
    ffRoute('time_saque_action.php',['_csrf'=>'test','action'=>'approve','id'=>$wdId,'reason'=>'Aprovar como jogador'],[],992);
    ffCheck($pdo->query('SELECT status FROM finance_team_withdrawals WHERE id='.$wdId)->fetchColumn()==='pending','Jogador aprovou saque');
    $ownRequest=[...$wd,'player_id'=>11,'amount'=>'5','request_key'=>hash('sha256','self withdrawal')];ffRoute('time_saque_action.php',$ownRequest,[],992);$ownId=(int)$pdo->query('SELECT MAX(id) FROM finance_team_withdrawals')->fetchColumn();
    ffCheck((int)$pdo->query('SELECT player_id FROM finance_team_withdrawals WHERE id='.$ownId)->fetchColumn()===100,'Jogador pediu saque para terceiro');
    ffRoute('time_saque_action.php',['_csrf'=>'test','action'=>'cancel','id'=>$ownId,'reason'=>'Desisti'],[],992);ffCheck(financeTeamCreditHeld($pdo,100)===2000,'Cancelamento nao liberou reserva');
    $pdo->exec('UPDATE players SET user_id=NULL WHERE id=100');$pdo->exec('UPDATE players SET user_id=992 WHERE id=2');
    // New debt blocks requests and approval even though credit exists.
    ffRoute('time_charge_action.php',['_csrf'=>'test','action'=>'create','beneficiary_player_id'=>100,'title'=>'Pendência bloqueia saque','amount'=>'14.00','due_date'=>'2026-10-25','request_key'=>hash('sha256','withdrawal debt')]);$withdrawalDebt=(int)$pdo->query('SELECT MAX(id) FROM finance_team_charges')->fetchColumn();
    $requestsBeforeDebt=$wdCount();ffRoute('time_saque_action.php',[...$wd,'amount'=>'1.00','request_key'=>hash('sha256','withdrawal with debt')]);ffCheck($wdCount()===$requestsBeforeDebt,'Solicitou saque com pendência');
    ffRoute('time_saque_action.php',['_csrf'=>'test','action'=>'approve','id'=>$wdId,'reason'=>'Não deve aprovar']);ffCheck($pdo->query('SELECT status FROM finance_team_withdrawals WHERE id='.$wdId)->fetchColumn()==='pending','Aprovou saque com pendência');
    ffRoute('time_charge_action.php',['_csrf'=>'test','action'=>'cancel','charge_id'=>$withdrawalDebt,'reason'=>'Encerrar pendência de teste']);
    ffRoute('time_saque_action.php',['_csrf'=>'test','action'=>'approve','id'=>$wdId,'reason'=>'Conferido pelo administrador']);
    ffCheck(financeTeamCashSummary($pdo)===$wdCash&&$count()===$wdEntries,'Aprovacao movimentou caixa');
    file_put_contents($root.'/_deploy/football-finance-withdrawal-approved-preview.html',ffRoute('time_saques.php',[],['id'=>$wdId]));
    foreach([['paid_at'=>''],['account_id'=>99999]] as $invalid){ffUploadRoute([...$pay,...$invalid],$png,'pix.png',false,'/withdrawal');ffCheck($count()===$wdEntries,'Pagamento invalido alterou caixa');}
    ffRoute('time_saque_action.php',$pay);ffUploadRoute($pay,'texto falso','pix.png',false,'/withdrawal');ffCheck($count()===$wdEntries,'Pagou sem comprovante valido');
    $privateDir=$fixture.'/web/storage/private/finance_withdrawals';$filesBefore=glob($privateDir.'/*')?:[];
    $pdo->exec("CREATE TRIGGER fail_withdrawal_audit BEFORE INSERT ON finance_team_withdrawal_history FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='synthetic withdrawal failure'");
    ffUploadRoute($pay,$png,'pix.png',false,'/withdrawal');$pdo->exec('DROP TRIGGER fail_withdrawal_audit');
    ffCheck($count()===$wdEntries&&financeTeamCashSummary($pdo)===$wdCash&&(glob($privateDir.'/*')?:[])===$filesBefore&&financeTeamCreditHeld($pdo,100)===2000,'Falha deixou pagamento parcial ou comprovante orfao');
    ffRoute('time_charge_action.php',['_csrf'=>'test','action'=>'create','beneficiary_player_id'=>100,'title'=>'Pendência após aprovação','amount'=>'3.00','due_date'=>'2026-10-25','request_key'=>hash('sha256','withdrawal late debt')]);$lateDebt=(int)$pdo->query('SELECT MAX(id) FROM finance_team_charges')->fetchColumn();
    ffUploadRoute($pay,$png,'pix.png',false,'/withdrawal');ffCheck($count()===$wdEntries&&$pdo->query('SELECT status FROM finance_team_withdrawals WHERE id='.$wdId)->fetchColumn()==='approved','Pagou saque com pendência posterior à aprovação');
    ffRoute('time_charge_action.php',['_csrf'=>'test','action'=>'cancel','charge_id'=>$lateDebt,'reason'=>'Encerrar pendência de teste']);
    $out=ffUploadRoute($pay,$png,'pix.png',false,'/withdrawal');$paidWd=$pdo->query('SELECT * FROM finance_team_withdrawals WHERE id='.$wdId)->fetch(PDO::FETCH_ASSOC);
    ffCheck($paidWd['status']==='paid'&&$count()===$wdEntries+1,'Pagamento falhou: '.$out);
    $paidCash=financeTeamCashSummary($pdo);ffCheck($paidCash['cash']===$wdCash['cash']-2000&&$paidCash['reserved']===$wdCash['reserved']-2000&&$paidCash['free']===$wdCash['free']&&financeTeamCreditBalance($pdo,100)===3000&&financeTeamCreditHeld($pdo,100)===0,'Pagamento nao baixou caixa e credito uma vez');
    $paidEntry=$entry((int)$paidWd['entry_id']);ffCheck($paidEntry['source']==='team_credit_withdrawal'&&$paidEntry['payment_method']==='pix'&&(int)$paidEntry['category_id']===financeTeamWithdrawalCategory($pdo),'Saque sem categoria/Pix');
    ffCheck(is_file($privateDir.'/'.$paidWd['receipt_path'])&&file_get_contents($privateDir.'/.htaccess')==="Require all denied\n",'Comprovante sem protecao');
    ffCheck(ffRoute('time_saque_receipt.php',[],['id'=>$wdId])===$png&&str_contains(ffRoute('time_saque_receipt.php',[],['id'=>$wdId],992),'indisponivel'),'Comprovante nao isolado por permissao');
    $pdo->exec('UPDATE players SET user_id=NULL WHERE id=2');$pdo->exec('UPDATE players SET user_id=992 WHERE id=100');ffCheck(ffRoute('time_saque_receipt.php',[],['id'=>$wdId],992)===$png,'Dono nao acessou comprovante');file_put_contents($root.'/_deploy/football-finance-withdrawal-own-preview.html',ffRoute('time_saques.php',[],[],992));$pdo->exec('UPDATE players SET user_id=NULL WHERE id=100');$pdo->exec('UPDATE players SET user_id=992 WHERE id=2');
    ffUploadRoute($pay,$png,'pix.png',false,'/withdrawal');ffRoute('time_saque_action.php',['_csrf'=>'test','action'=>'cancel','id'=>$wdId,'reason'=>'Nao pode cancelar pago']);ffRoute('time_cancel.php',['_csrf'=>'test','id'=>$paidWd['entry_id'],'reason'=>'Nao pode cancelar pago']);
    ffCheck(financeTeamCashSummary($pdo)===$paidCash&&$count()===$wdEntries+1&&count(glob($privateDir.'/*'))===1,'Reenvio ou cancelamento duplicou/reverteu saque');
    file_put_contents($root.'/_deploy/football-finance-withdrawal-paid-preview.html',ffRoute('time_saques.php',[],['id'=>$wdId]));
    file_put_contents($root.'/_deploy/football-finance-withdrawal-list-preview.html',ffRoute('time_saques.php'));
    // Concurrent requests cannot reserve the same available balance twice.
    $parallel=[];foreach([1,2] as $n){$post=[...$wd,'request_key'=>hash('sha256','parallel withdrawal '.$n)];$code='$actor=991;$_POST='.var_export($post,true).';$_GET=[];$_FILES=[];$_SERVER["REQUEST_METHOD"]="POST";usleep(100000);require '.var_export($fixture.'/web/admin/financeiro/time_saque_action.php',true).';';$proc=proc_open([PHP_BINARY,'-r',$code],[1=>['pipe','w'],2=>['pipe','w']],$pipes);$parallel[]=[$proc,$pipes];}
    $success=0;foreach($parallel as [$proc,$pipes]){$out=stream_get_contents($pipes[1]);$err=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);ffCheck(proc_close($proc)===0&&$err==='','Erro na concorrencia de saques');if(str_contains($out,'REDIRECT:'))$success++;}
    ffCheck($success===1&&financeTeamCreditHeld($pdo,100)===2000&&financeTeamCreditBalance($pdo,100)===1000,'Reservas concorrentes excederam saldo');
    $rejectId=(int)$pdo->query('SELECT MAX(id) FROM finance_team_withdrawals')->fetchColumn();ffRoute('time_saque_action.php',['_csrf'=>'test','action'=>'reject','id'=>$rejectId,'reason'=>'Pedido recusado para teste']);ffCheck(financeTeamCreditHeld($pdo,100)===0&&financeTeamCreditBalance($pdo,100)===3000&&financeTeamCashSummary($pdo)===$paidCash,'Recusa nao liberou reserva');

    // Backfill only linked deposits; preserve all money, metadata and manual classifications.
    $depositCategory=financeTeamCreditCategoryId($pdo);
    $pdo->exec('UPDATE finance_entries SET category_id=NULL,updated_at=updated_at WHERE id IN ('.$depositEntry.','.$ownerEntry.')');
    $pdo->prepare('UPDATE finance_entries SET category_id=?,updated_at=updated_at WHERE id=?')->execute([$incomeCategory,$seedDeposit]);$manualCategoryEntry=$entry($seedDeposit);
    $pdo->exec("INSERT INTO finance_entries(type,title,amount,status,source) VALUES('income','Origem sem movimento de credito',2,'paid','team_credit_deposit')");$unlinkedDeposit=(int)$pdo->lastInsertId();$unlinkedBefore=$entry($unlinkedDeposit);
    $beforeCategorization=[$entry($depositEntry),$entry($ownerEntry)];$categoryCash=financeTeamCashSummary($pdo);$creditRows=$pdo->query('SELECT * FROM finance_team_credit_movements ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);$categoryHistory=(int)$pdo->query('SELECT COUNT(*) FROM finance_team_history')->fetchColumn();
    $pdo->exec("CREATE TRIGGER fail_credit_category BEFORE INSERT ON finance_team_history FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='synthetic categorization failure'");
    $categoryFailed=false;try{financeTeamCategorizeCreditDeposits($pdo);}catch(Throwable $e){$categoryFailed=true;}$pdo->exec('DROP TRIGGER fail_credit_category');
    ffCheck($categoryFailed&&[$entry($depositEntry),$entry($ownerEntry)]===$beforeCategorization,'Falha na auditoria deixou categoria parcialmente aplicada');
    ffCheck(financeTeamCategorizeCreditDeposits($pdo)===2,'Classificacao nao encontrou exatamente os depositos vinculados sem categoria');
    foreach($beforeCategorization as $previous){$expected=[...$previous,'category_id'=>$depositCategory];$actual=$entry((int)$previous['id']);ffCheck((int)$actual['category_id']===$depositCategory,'Categoria nao preenchida');unset($expected['category_id'],$actual['category_id']);ffCheck($actual===$expected,'Classificacao alterou valor, datas, estado ou responsaveis');}
    ffCheck(financeTeamCashSummary($pdo)===$categoryCash&&$pdo->query('SELECT * FROM finance_team_credit_movements ORDER BY id')->fetchAll(PDO::FETCH_ASSOC)===$creditRows,'Classificacao movimentou caixa ou credito');
    ffCheck($entry($seedDeposit)===$manualCategoryEntry&&$entry($unlinkedDeposit)===$unlinkedBefore,'Classificacao sobrescreveu categoria ou presumiu credito sem vinculo');
    ffCheck(financeTeamCategorizeCreditDeposits($pdo)===0&&(int)$pdo->query('SELECT COUNT(*) FROM finance_team_history')->fetchColumn()===$categoryHistory+2,'Repetir classificacao duplicou historico');
    $classifiedHtml=ffRoute('time_elenco.php',[],['entry_id'=>$ownerEntry]);ffCheck(str_contains($classifiedHtml,'Categoria definida')&&str_contains($classifiedHtml,'Sistema')&&str_contains($classifiedHtml,'Antes e depois'),'Classificacao sem trilha de auditoria legivel');
    ffCheck(str_contains(ffRoute('store.php',[...$input,'category_id'=>$depositCategory]),'Adicionar credito'),'Lancamento comum usou categoria de credito sem saldo vinculado');
    ffCheck($entry($legacyId)===$legacy,'Novas operacoes alteraram o legado');
    // Explicit cash direction, identified payer vs actor, and paid-only impact.
    $cash=fn()=>(int)$pdo->query("SELECT CAST(COALESCE(SUM(CASE WHEN type='income' THEN amount ELSE -amount END),0)*100 AS SIGNED) FROM finance_entries WHERE status='paid'")->fetchColumn();
    $cashBefore=$cash();
    ffRoute('store.php',[...$input,'type'=>'expense','category_id'=>$expenseCategory,'amount'=>'7.00','title'=>'Teste direcao pendente']);
    $directionId=(int)$pdo->query('SELECT MAX(id) FROM finance_entries')->fetchColumn();
    ffCheck($entry($directionId)['type']==='expense'&&$cash()===$cashBefore,'Pendente movimentou caixa ou mudou direcao');
    $pendingDirection=$entry($directionId);
    ffCheck(str_contains(ffRoute('update.php',[...$input,'edit_reason'=>''],['id'=>$directionId]),'motivo')&&$entry($directionId)===$pendingDirection,'Pendente editado sem motivo');
    ffCheck(str_contains(ffRoute('update.php',[...$input,'type'=>'income','category_id'=>$expenseCategory,'amount'=>'7.00'],['id'=>$directionId]),'nao corresponde'),'Edicao inverteu direcao via categoria');
    ffCheck($entry($directionId)===$pendingDirection&&$cash()===$cashBefore,'Rejeicao alterou caixa');
    ffRoute('update.php',[...$input,'type'=>'income','category_id'=>$incomeCategory,'amount'=>'7.00','status'=>'paid','paid_at'=>'2026-10-23'],['id'=>$directionId]);
    $direction=$entry($directionId);
    ffCheck($direction['type']==='income'&&$direction['status']==='paid'&&$cash()===$cashBefore+700,'Pagamento do jogador nao entrou no caixa');
    ffCheck($direction['party_module']==='jogadores'&&(int)$direction['party_id']===1&&(int)$direction['created_by_user_id']===991&&(int)$direction['updated_by_user_id']===991,'Pagador confundido com responsavel');
    ffRoute('time_cancel.php',['_csrf'=>'test','id'=>$directionId,'reason'=>'Encerrar teste sintetico']);ffCheck($cash()===$cashBefore,'Cancelamento nao ajustou o caixa');
    // Paid manual correction preserves the id, immutable account, audit and paid state.
    ffRoute('store.php',[...$input,'type'=>'expense','category_id'=>$expenseCategory,'amount'=>'9.00','status'=>'paid','paid_at'=>'2026-10-23','title'=>'Saida a corrigir']);
    $correctionId=(int)$pdo->query('SELECT MAX(id) FROM finance_entries')->fetchColumn();$originalCorrection=$entry($correctionId);$countBeforeCorrection=$count();$cashBeforeCorrection=$cash();
    $revision=(int)$pdo->query('SELECT MAX(id) FROM finance_team_history WHERE entry_id='.$correctionId)->fetchColumn();
    $correction=[...$input,'type'=>'income','category_id'=>$incomeCategory,'amount'=>'12.00','status'=>'paid','paid_at'=>'2026-10-23','title'=>'Contribuicao corrigida','edit_reason'=>'Operacao e valor informados incorretamente','edit_revision'=>(string)$revision,'account_id'=>0];
    $linkedCorrectionId=(int)$pdo->query("SELECT id FROM finance_entries WHERE source='team_payment' ORDER BY id DESC LIMIT 1")->fetchColumn();
    if($linkedCorrectionId){$linkedBefore=$entry($linkedCorrectionId);ffCheck(str_contains(ffRoute('update.php',$correction,['id'=>$linkedCorrectionId]),'vinculado'),'Recebimento vinculado foi editado livremente');ffCheck($entry($linkedCorrectionId)===$linkedBefore,'Edicao alterou recebimento vinculado');}

    ffCheck(str_contains(ffRoute('update.php',[...$correction,'edit_reason'=>''],['id'=>$correctionId]),'motivo'),'Correcao sem motivo aceita');
    ffCheck(str_contains(ffRoute('update.php',[...$correction,'edit_revision'=>'0'],['id'=>$correctionId]),'mudou'),'Correcao antiga aceita');
    ffCheck(str_contains(ffRoute('update.php',[...$correction,'status'=>'pending'],['id'=>$correctionId]),'mantem'),'Correcao desfez pagamento');
    ffCheck(str_contains(ffRoute('update.php',[...$correction,'account_id'=>9876],['id'=>$correctionId]),'conta'),'Correcao trocou conta');
    ffCheck($entry($correctionId)===$originalCorrection&&$cash()===$cashBeforeCorrection,'Tentativa invalida alterou dinheiro');
    ffRoute('update.php',$correction,['id'=>$correctionId]);$corrected=$entry($correctionId);
    ffCheck($corrected['type']==='income'&&$corrected['amount']==='12.00'&&$count()===$countBeforeCorrection&&$cash()===$cashBeforeCorrection+2100,'Correcao nao ajustou caixa ou duplicou lancamento');
    $event=$pdo->query("SELECT * FROM finance_team_history WHERE entry_id=$correctionId ORDER BY id DESC LIMIT 1")->fetch(PDO::FETCH_ASSOC);
    ffCheck($event['action']==='corrected'&&$event['reason']===$correction['edit_reason']&&json_decode($event['before_json'],true)['type']==='expense'&&json_decode($event['after_json'],true)['type']==='income','Antes/depois ou motivo ausentes');
    ffCheck(str_contains(ffRoute('update.php',$correction,['id'=>$correctionId]),'mudou'),'Reenvio da correcao nao bloqueado');
    $correction['edit_revision']=(string)$event['id'];$pdo->exec("CREATE TRIGGER fail_correction_audit BEFORE INSERT ON finance_team_history FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='synthetic correction failure'");
    ffRoute('update.php',[...$correction,'amount'=>'20.00'],['id'=>$correctionId]);$pdo->exec('DROP TRIGGER fail_correction_audit');
    ffCheck($entry($correctionId)===$corrected&&$cash()===$cashBeforeCorrection+2100,'Falha no historico deixou correcao parcial');
    ffCheck(!str_contains(ffRoute('lancamentos.php'),'Editar com motivo'),'Lista ainda oferece edicao fora do historico');
    $editHtml=ffRoute('edit.php',[],['id'=>$correctionId]);ffCheck(str_contains($editHtml,'name="edit_reason"')&&str_contains($editHtml,'required'),'Formulario sem justificativa');
    file_put_contents($root.'/_deploy/football-finance-edit-preview.html',$editHtml);
    file_put_contents($root.'/_deploy/football-finance-corrected-history-preview.html',ffRoute('time_elenco.php',[],['entry_id'=>$correctionId]));
    ffRoute('time_cancel.php',['_csrf'=>'test','id'=>$correctionId,'reason'=>'Encerrar teste de correcao']);
    $afterCancel=$entry($correctionId);ffRoute('update.php',$correction,['id'=>$correctionId]);ffCheck($entry($correctionId)===$afterCancel,'Cancelado foi editado');
    // Scheduled games, manual bank reconciliation and copy-only WhatsApp messages.
    foreach([1001,1002,1003,1004] as $gameId)$pdo->prepare("INSERT INTO matches VALUES(?,'Time de teste','Visitante <Seguro>','2026-11-05 10:00:00','Campo de teste','scheduled')")->execute([$gameId]);
    $matchCharge=[...$chargeInput,'beneficiary_player_id'=>1,'category_id'=>$incomeCategory,'match_id'=>1001,'receipt_whatsapp'=>'(11) 99999-1234','title'=>'Contribuicao vinculada','amount'=>'20.00','request_key'=>hash('sha256','match charge')];
    $beforeMatchCharges=$chargeCount();$beforeMatchCash=$count();
    ffCheck(str_contains(ffRoute('time_charge_action.php',[...$matchCharge,'match_id'=>'']),'Selecione a partida'),'Contribuicao sem partida aceita');
    ffCheck(str_contains(ffRoute('time_charge_action.php',[...$matchCharge,'match_id'=>999999]),'partida deste projeto'),'Partida inexistente aceita');
    $pdo->exec("UPDATE matches SET status='canceled' WHERE id=1003");
    ffCheck(str_contains(ffRoute('time_charge_action.php',[...$matchCharge,'match_id'=>1003]),'partida deste projeto'),'Nova cobranca vinculada a jogo cancelado');
    ffCheck(str_contains(ffRoute('time_charge_action.php',[...$matchCharge,'receipt_whatsapp'=>'12']),'WhatsApp'),'Telefone invalido aceito');
    ffRoute('time_charge_action.php',$matchCharge);$matchChargeId=(int)$pdo->query('SELECT MAX(id) FROM finance_team_charges')->fetchColumn();
    ffRoute('time_charge_action.php',$matchCharge);
    ffCheck($chargeCount()===$beforeMatchCharges+1&&$count()===$beforeMatchCash,'Cobranca vinculada duplicada ou entrou no caixa');
    ffRoute('time_charge_action.php',[...$matchCharge,'request_key'=>hash('sha256','duplicate match charge')]);
    ffCheck($chargeCount()===$beforeMatchCharges+1,'Duas cobrancas para mesmo jogador/partida');
    $link=$pdo->query("SELECT * FROM finance_team_activity_links WHERE target_kind='charge' AND target_id=$matchChargeId")->fetch(PDO::FETCH_ASSOC);
    ffCheck((int)$link['match_id']===1001&&$link['receipt_whatsapp']==='(11) 99999-1234','Vinculo ou WhatsApp nao persistiu');
    $matchGroup=[...$groupInput,'category_id'=>$incomeCategory,'match_id'=>1002,'receipt_whatsapp'=>'+55 11 99999-1234','request_key'=>hash('sha256','match group')];
    $matchGroupConfirm=$groupConfirm($matchGroup);ffRoute('time_charge_action.php',$matchGroupConfirm);$matchBatch=(int)$pdo->query('SELECT MAX(id) FROM finance_team_charge_batches')->fetchColumn();
    ffCheck((int)$pdo->query("SELECT COUNT(*) FROM finance_team_activity_links l JOIN finance_team_charge_batch_items i ON i.charge_id=l.target_id WHERE l.target_kind='charge' AND i.batch_id=$matchBatch AND l.match_id=1002")->fetchColumn()===3,'Grupo nao propagou partida a todos');
    $pdo->exec("UPDATE matches SET match_date='2026-11-06 10:00:00' WHERE id=1002");
    $matchGroupPage=ffRoute('time_grupo.php',[],['batch_id'=>$matchBatch]);ffCheck(str_contains($matchGroupPage,'2026-11-06'),'Mensagem nao refletiu o reagendamento da partida');ffCheck(str_contains($matchGroupPage,'+55 11 99999-1234')&&str_contains($matchGroupPage,'Visitante &lt;Seguro&gt;'),'Mensagem sem WhatsApp/partida ou escape incorreto');
    file_put_contents($root.'/_deploy/football-finance-match-group-preview.html',$matchGroupPage);
    $atomicBefore=$chargeCount();$atomicBatches=$batchCount();$duplicateGroup=$groupConfirm([...$matchGroup,'match_id'=>1001,'request_key'=>hash('sha256','duplicate match group')]);ffRoute('time_charge_action.php',$duplicateGroup);
    ffCheck($chargeCount()===$atomicBefore&&$batchCount()===$atomicBatches,'Duplicidade deixou rateio parcial');
    $proofPost=['_csrf'=>'test','action'=>'proof_receive','charge_id'=>$matchChargeId,'proof_note'=>'Recebido via WhatsApp','request_key'=>hash('sha256','match proof')];
    ffCheck(str_contains(ffRoute('time_charge_action.php',$proofPost,[],992),'Acesso negado'),'Cliente registrou conferencia administrativa');
    ffCheck(str_contains(ffRoute('time_charge_action.php',[...$proofPost,'_csrf'=>'wrong']),'CSRF'),'Comprovante sem CSRF');
    ffRoute('time_charge_action.php',$proofPost);$proofId=(int)$pdo->query('SELECT MAX(id) FROM finance_team_payment_proofs')->fetchColumn();
    ffRoute('time_charge_action.php',$proofPost);
    ffCheck((int)$pdo->query('SELECT COUNT(*) FROM finance_team_payment_proofs')->fetchColumn()===1&&$count()===$beforeMatchCash,'Reenvio duplicou comprovante ou movimentou caixa');
    file_put_contents($root.'/_deploy/football-finance-proof-waiting-preview.html',ffRoute('time_cobrancas.php',[],['charge_id'=>$matchChargeId]));
    $proofPay=[...$payInput,'charge_id'=>$matchChargeId,'proof_id'=>$proofId,'amount'=>'5.00','request_key'=>hash('sha256','match proof pay')];
    ffCheck(str_contains(ffRoute('time_charge_action.php',$proofPay),'deposito'),'Comprovante aprovado sem conferencia na conta');
    ffCheck($count()===$beforeMatchCash,'Comprovante nao conferido alterou caixa');
    $reject=['_csrf'=>'test','action'=>'proof_reject','charge_id'=>$matchChargeId,'proof_id'=>$proofId,'reason'=>'Valor ainda nao identificado <na conta>'];
    ffCheck(str_contains(ffRoute('time_charge_action.php',[...$reject,'reason'=>'']),'motivo'),'Recusou sem motivo');
    ffRoute('time_charge_action.php',$reject);ffRoute('time_charge_action.php',$reject);
    $rejected=ffRoute('time_cobrancas.php',[],['charge_id'=>$matchChargeId]);ffCheck(str_contains($rejected,'Copiar resposta para WhatsApp')&&str_contains($rejected,'&lt;na conta&gt;'),'Recusa sem resposta copiavel ou motivo escapado');
    ffCheck($count()===$beforeMatchCash&&$chargeSnapshot($matchChargeId)['status']==='open','Recusa quitou/cancelou cobranca ou movimentou caixa');
    file_put_contents($root.'/_deploy/football-finance-proof-rejected-preview.html',$rejected);
    ffCheck(str_contains(ffRoute('time_charge_action.php',[...$proofPay,'account_checked'=>'1']),'analisado'),'Pagou com comprovante recusado');
    ffRoute('time_charge_action.php',[...$proofPost,'request_key'=>hash('sha256','second proof')]);$proofId2=(int)$pdo->query('SELECT MAX(id) FROM finance_team_payment_proofs')->fetchColumn();
    $proofPay=[...$proofPay,'proof_id'=>$proofId2,'account_checked'=>'1'];
    $pdo->exec("CREATE TRIGGER fail_proof_confirm BEFORE INSERT ON finance_team_charge_history FOR EACH ROW BEGIN IF NEW.action='proof_confirmed' THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='synthetic proof confirmation failure'; END IF; END");
    ffRoute('time_charge_action.php',$proofPay);$pdo->exec('DROP TRIGGER fail_proof_confirm');
    ffCheck($count()===$beforeMatchCash&&$pdo->query('SELECT status FROM finance_team_payment_proofs WHERE id='.$proofId2)->fetchColumn()==='waiting','Falha na auditoria deixou pagamento ou comprovante parcialmente confirmado');
    ffRoute('time_charge_action.php',$proofPay);ffRoute('time_charge_action.php',$proofPay);
    ffCheck($count()===$beforeMatchCash+1&&$chargeSnapshot($matchChargeId)['received']==='5.00','Conferencia nao foi idempotente ou nao confirmou parcial');
    ffCheck($pdo->query('SELECT status FROM finance_team_payment_proofs WHERE id='.$proofId2)->fetchColumn()==='confirmed','Comprovante nao ficou conferido');
    $manualMatch=[...$input,'category_id'=>$incomeCategory,'match_id'=>1001,'status'=>'paid','paid_at'=>'2026-10-24','team_player_id'=>1,'amount'=>'15.00','request_key'=>hash('sha256','manual linked receipt')];
    ffRoute('store.php',$manualMatch);$manualMatchId=(int)$pdo->query('SELECT MAX(id) FROM finance_entries')->fetchColumn();
    ffCheck($chargeSnapshot($matchChargeId)['received']==='20.00'&&$entry($manualMatchId)['source']==='team_payment','Lancamento manual nao abateu cobranca existente');
    ffRoute('store.php',$manualMatch);ffCheck($count()===$beforeMatchCash+2,'Reenvio manual duplicou recebimento');
    ffRoute('time_cancel.php',['_csrf'=>'test','id'=>$manualMatchId,'reason'=>'Deposito registrado por engano']);ffCheck($chargeSnapshot($matchChargeId)['received']==='5.00','Cancelamento nao reabriu saldo correto');
    $pendingMatch=[...$input,'category_id'=>$incomeCategory,'match_id'=>1004,'team_player_id'=>2,'amount'=>'10.00','request_key'=>hash('sha256','pending match entry')];
    ffRoute('store.php',$pendingMatch);$pendingMatchId=(int)$pdo->query('SELECT MAX(id) FROM finance_entries')->fetchColumn();
    $pendingRevision=(int)$pdo->query('SELECT MAX(id) FROM finance_team_history WHERE entry_id='.$pendingMatchId)->fetchColumn();
    ffRoute('update.php',[...$pendingMatch,'status'=>'paid','paid_at'=>'2026-10-24','edit_revision'=>(string)$pendingRevision],['id'=>$pendingMatchId]);
    ffCheck($entry($pendingMatchId)['status']==='paid','Contribuicao pendente nao pode ser confirmada');
    $chargeBeforeDirect=$chargeCount();ffRoute('time_charge_action.php',[...$matchCharge,'beneficiary_player_id'=>2,'match_id'=>1004,'request_key'=>hash('sha256','charge after direct receipt')]);ffCheck($chargeCount()===$chargeBeforeDirect,'Criou cobranca duplicada de recebimento direto');
    $proofFilesBefore=(int)$pdo->query('SELECT COUNT(*) FROM finance_team_payment_proofs')->fetchColumn();
    ffUploadRoute([...$proofPost,'request_key'=>hash('sha256','invalid proof upload')],'<?php echo 1;?>','anexo.php',false,'/proof');
    ffCheck((int)$pdo->query('SELECT COUNT(*) FROM finance_team_payment_proofs')->fetchColumn()===$proofFilesBefore,'Anexo executavel aceito');
    ffUploadRoute([...$proofPost,'request_key'=>hash('sha256','private proof upload')],$png,'comprovante.png',false,'/proof');
    ffUploadRoute([...$proofPost,'request_key'=>hash('sha256','private proof upload')],$png,'comprovante.png',false,'/proof');
    ffCheck(count(glob($fixture.'/web/storage/private/finance_payment_proofs/*.png'))===1,'Reenvio deixou anexo privado sem referencia');
    $privateProof=$pdo->query('SELECT * FROM finance_team_payment_proofs ORDER BY id DESC LIMIT 1')->fetch(PDO::FETCH_ASSOC);
    ffCheck(is_file($fixture.'/web/storage/private/finance_payment_proofs/'.$privateProof['receipt_path']),'Comprovante nao foi guardado em pasta privada');
    ffCheck(str_contains(ffRoute('time_proof_receipt.php',[],['id'=>$privateProof['id']],992),'Acesso negado'),'Cliente acessou comprovante administrativo');
    ffCheck(ffRoute('time_proof_receipt.php',[],['id'=>$privateProof['id']])===$png,'Anexo privado nao pode ser consultado pelo administrador');
    file_put_contents($root.'/_deploy/football-finance-match-form-preview.html',ffRoute('create.php'));
    echo "PASS: partidas agendadas, vinculo de grupos/individuais/lancamentos, WhatsApp copiavel, comprovantes aguardando/recusados/conferidos, caixa somente na confirmacao e bloqueio de duplicidade.\n";
    require __DIR__.'/football_match_pending_cases.php';
    require __DIR__.'/football_match_credit_deposit_cases.php';
    // Render every finance navigation section with the same isolated fixture.
    foreach (['index.php','lancamentos.php','categories.php','time_cobrancas.php','time_grupo.php','time_creditos.php','time_saques.php','time_caixas.php','time_elenco.php','wallet_requests.php','settings.php'] as $workspaceRoute) {
        $workspacePage = ffRoute($workspaceRoute);
        ffCheck(str_contains($workspacePage,'data-team-finance')&&str_contains($workspacePage,'id="finance-workspace-appearance"'),'Secao sem padrao visual compartilhado: '.$workspaceRoute);
        ffCheck(!str_contains($workspacePage,'Warning:')&&!str_contains($workspacePage,'Fatal error:'),'Erro ao renderizar secao: '.$workspaceRoute);
        file_put_contents($root.'/_deploy/finance-workspace-'.basename($workspaceRoute,'.php').'-preview.html',$workspacePage);
    }
    $beforeDisabled=$count();
    // The credit method must remain unavailable without the team addon.

    rename($fixture.'/modules/financeiro_futebol/module.json',$fixture.'/modules/financeiro_futebol/module.disabled');
    ffCheck(str_contains(ffRoute('store.php',$checkout),'indisponivel')&&$count()===$beforeDisabled,'Credito esportivo disponivel sem addon');
    ffCheck(!str_contains(ffRoute('create.php'),'team_party_kind'),'Outro projeto recebeu regras esportivas');
    $withoutAddon=json_decode(ffRoute('context_probe.php'),true);ffCheck($withoutAddon[0]!=='team'&&$withoutAddon[2]!=='financeiro_time','Addon desativado continua impondo contexto esportivo');
    $pdo->exec("UPDATE finance_settings SET setting_value='personal' WHERE setting_key='finance_mode'");
    $generalIndex=ffRoute('index.php');
    ffCheck(!str_contains($generalIndex,'id="finance-workspace-appearance"'),'Estilo esportivo aplicado sem addon');
    ffCheck(!str_contains($generalIndex,'Cobrancas do elenco')&&!str_contains($generalIndex,'Caixa simples do time'),'Modulo geral recebeu interface esportiva');
    $generalContext=json_decode(ffRoute('context_probe.php'),true);ffCheck($generalContext[0]==='personal'&&$generalContext[2]==='financeiro_pessoal','Modo geral alterado sem addon');
    file_put_contents($root.'/_deploy/finance-general-overview-preview.html',$generalIndex);

    ffRoute('store.php',['_csrf'=>'test','type'=>'income','title'=>'Entrada pessoal','amount'=>'5','status'=>'pending']);
    ffCheck($count()===$beforeDisabled+1,'Financeiro sem addon mudou comportamento');
    echo "PASS: regras e legado; recebimentos parciais, caixa e concorrencia; grupos/rateios com previa assinada, trinta jogadores, centavos exatos, confirmacao idempotente e rollback do grupo inteiro.\n";
}finally{
    if(is_resource($uploadServer)){proc_terminate($uploadServer);proc_close($uploadServer);}
    if(!preg_match('/^test_football_finance_[a-f0-9]{10}$/D',$database))throw new RuntimeException('Banco de teste invalido');
    $server->exec('DROP DATABASE `'.$database.'`');
    if(is_dir($fixture)){$files=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($fixture,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);foreach($files as$file)$file->isDir()?rmdir($file->getPathname()):unlink($file->getPathname());rmdir($fixture);}
}
