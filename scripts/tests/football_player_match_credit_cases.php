<?php
// Full player flow in the disposable Start project, including real multipart uploads on loopback.
require_once $routes.'financeiro/helpers.php';
$bootstrapFile=$fixture.'/app/bootstrap/project_bootstrap.php';$bootstrapCode=file_get_contents($bootstrapFile);$bootstrapCode=str_replace('define("APP_PATH",PROJECT_PATH."/app");','define("APP_PATH",PROJECT_PATH."/app");define("STORAGE_PATH",PROJECT_PATH."/web/storage");',$bootstrapCode);file_put_contents($bootstrapFile,$bootstrapCode);
$scheduledDate=$pdo->query("SELECT DATE_FORMAT(DATE_ADD(NOW(),INTERVAL 20 DAY),'%Y-%m-%dT%H:%i')")->fetchColumn();
$beforeCreateCash=$pdo->query('SELECT * FROM finance_entries ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
$matchCreate=['_csrf'=>'test','competition_id'=>11,'participant_a'=>'Meu Time','participant_b'=>'Partida com saldo','match_date'=>$scheduledDate,'venue'=>'Campo','status'=>'scheduled','contribution_mode'=>'fixed','contribution_amount'=>'30.00'];
trackingRoute($routes.'partidas/store.php',$matchCreate);$creditMatch=(int)$pdo->query('SELECT MAX(id) FROM matches')->fetchColumn();
$pdo->prepare("UPDATE matches SET round_name='1/1' WHERE id=?")->execute([$creditMatch]);
$configured=financeTeamMatchContribution($pdo,$creditMatch);trackingCheck($configured&&$configured['amount']==='30.00'&&$configured['pix_key']==='pix-exclusivo-do-time@example.test','Criação da partida perdeu valor ou Pix do time');
trackingCheck($beforeCreateCash===$pdo->query('SELECT * FROM finance_entries ORDER BY id')->fetchAll(PDO::FETCH_ASSOC),'Criar partida movimentou o caixa');
$open=['_csrf'=>'test','action'=>'configure','is_open'=>'1','deadline'=>''];trackingRoute($routes.'partidas/availability.php',$open,['id'=>$creditMatch]);
$chargeCountBefore=(int)$pdo->query('SELECT COUNT(*) FROM finance_team_charges')->fetchColumn();
trackingRoute($routes.'player/partidas_confirm.php',['_csrf'=>'test','status'=>'confirmed'],['id'=>$creditMatch],2);
$own=financeTeamMatchPlayerPayment($pdo,$creditMatch,1);$ownCharge=$own['charge_id'];
trackingCheck($ownCharge>0&&$own['total']===3000&&$own['due']===3000,'Confirmar não criou a contribuição vinculada');
trackingRoute($routes.'player/partidas_confirm.php',['_csrf'=>'test','status'=>'confirmed'],['id'=>$creditMatch],2);
trackingRoute($routes.'partidas/availability.php',['_csrf'=>'test','action'=>'respond','player_id'=>1,'status'=>'confirmed'],['id'=>$creditMatch]);
trackingCheck((int)$pdo->query('SELECT COUNT(*) FROM finance_team_charges')->fetchColumn()===$chargeCountBefore+1,'Reconfirmar criou cobrança duplicada');
trackingCheck($beforeCreateCash===$pdo->query('SELECT * FROM finance_entries ORDER BY id')->fetchAll(PDO::FETCH_ASSOC),'Confirmar participação movimentou o caixa');
$balanceBefore=financeTeamCreditBalance($pdo,1);
$creditPost=['_csrf'=>'test','action'=>'credit','charge_id'=>$ownCharge,'amount'=>'10.00','confirm_credit'=>'1','request_key'=>hash('sha256','player own match credit')];
trackingRoute($routes.'player/partidas_pay.php',[...$creditPost,'_csrf'=>'bad'],['id'=>$creditMatch],2);trackingCheck(financeTeamCreditBalance($pdo,1)===$balanceBefore,'Crédito usado sem CSRF');
trackingRoute($routes.'player/partidas_pay.php',[...$creditPost,'confirm_credit'=>''],['id'=>$creditMatch],2);trackingCheck(financeTeamCreditBalance($pdo,1)===$balanceBefore,'Confirmar participação bastou para descontar crédito');
trackingRoute($routes.'player/partidas_confirm.php',['_csrf'=>'test','status'=>'confirmed'],['id'=>$creditMatch],3);$otherCharge=financeTeamMatchPlayerPayment($pdo,$creditMatch,2)['charge_id'];
trackingRoute($routes.'player/partidas_pay.php',[...$creditPost,'charge_id'=>$otherCharge],['id'=>$creditMatch],2);trackingCheck(financeTeamCreditBalance($pdo,1)===$balanceBefore,'Jogador usou crédito em cobrança de outro');
// Limit free credit to 10: automatic partial payment must use exactly 10, or zero.
$pdo->prepare("INSERT INTO finance_team_withdrawals(player_id,player_name,amount,pix_key,pix_holder,reason,requested_by_user_id,requested_via,request_key,fingerprint) VALUES(1,'Jogador',?,'pix','Titular','Reserva de teste',992,'player',?,?)")->execute([financeTeamDecimal($balanceBefore-1000),hash('sha256','auto partial reserve'),hash('sha256','auto partial reserve fp')]);$autoReserve=(int)$pdo->lastInsertId();
$movementsBefore=(int)$pdo->query('SELECT COUNT(*) FROM finance_team_credit_movements')->fetchColumn();
trackingRoute($routes.'player/partidas_pay.php',[...$creditPost,'amount'=>'1.00','request_key'=>hash('sha256','forged partial')],['id'=>$creditMatch],2);
trackingRoute($routes.'player/partidas_pay.php',[...$creditPost,'amount'=>'0.00','request_key'=>hash('sha256','pay later')],['id'=>$creditMatch],2);
trackingCheck((int)$pdo->query('SELECT COUNT(*) FROM finance_team_credit_movements')->fetchColumn()===$movementsBefore&&financeTeamMatchPlayerPayment($pdo,$creditMatch,1)['due']===3000,'Valor arbitrário ou zero movimentou saldo/cobrança');
trackingRoute($routes.'player/partidas_pay.php',$creditPost,['id'=>$creditMatch],2);trackingRoute($routes.'player/partidas_pay.php',$creditPost,['id'=>$creditMatch],2);
$pdo->exec("UPDATE finance_team_withdrawals SET status='canceled' WHERE id=$autoReserve");
$part=financeTeamMatchPlayerPayment($pdo,$creditMatch,1);trackingCheck($part['credit_used']===1000&&$part['due']===2000&&financeTeamCreditBalance($pdo,1)===$balanceBefore-1000,'Uso de crédito parcial não foi idempotente');
trackingCheck($beforeCreateCash===$pdo->query('SELECT * FROM finance_entries ORDER BY id')->fetchAll(PDO::FETCH_ASSOC),'Uso de crédito gerou outra entrada no caixa');
$reservedAmount=financeTeamCreditBalance($pdo,1);$pdo->prepare("INSERT INTO finance_team_withdrawals(player_id,player_name,amount,pix_key,pix_holder,reason,requested_by_user_id,requested_via,request_key,fingerprint) VALUES(1,'Jogador',?,'pix','Titular','Reserva de teste',992,'player',?,?)")->execute([financeTeamDecimal($reservedAmount),hash('sha256','reserve own credit'),hash('sha256','reserve own credit fingerprint')]);$reservedWithdrawal=(int)$pdo->lastInsertId();
trackingRoute($routes.'player/partidas_pay.php',[...$creditPost,'amount'=>'1.00','request_key'=>hash('sha256','reserved credit use')],['id'=>$creditMatch],2);trackingCheck(financeTeamMatchPlayerPayment($pdo,$creditMatch,1)['due']===2000,'Usou crédito reservado para saque');
file_put_contents($root.'/_deploy/match-credit-player-zero-preview.html',trackingRoute($routes.'player/partidas_show.php',[],['id'=>$creditMatch],2));
$pdo->prepare('UPDATE finance_team_withdrawals SET amount=? WHERE id=?')->execute([financeTeamDecimal($reservedAmount-500),$reservedWithdrawal]);
file_put_contents($root.'/_deploy/match-credit-player-insufficient-preview.html',trackingRoute($routes.'player/partidas_show.php',[],['id'=>$creditMatch],2));
$pdo->exec("UPDATE finance_team_withdrawals SET status='canceled' WHERE id=$reservedWithdrawal");
file_put_contents($root.'/_deploy/match-credit-player-partial-preview.html',trackingRoute($routes.'player/partidas_show.php',[],['id'=>$creditMatch],2));
file_put_contents($root.'/_deploy/match-credit-create-preview.html',trackingRoute($routes.'partidas/create.php',[],['competition_id'=>11]));
$socket=stream_socket_server('tcp://127.0.0.1:0',$errno,$error);$port=(int)substr(strrchr(stream_socket_get_name($socket,false),':'),1);fclose($socket);
file_put_contents($fixture.'/player-payment-router.php','<?php $actor=(int)($_POST["_actor"]??2);$_GET["id"]='.(int)$creditMatch.';require __DIR__."/web/admin/player/partidas_pay.php";');
$uploadProcess=proc_open([PHP_BINARY,'-S','127.0.0.1:'.$port,$fixture.'/player-payment-router.php'],[0=>['pipe','r'],1=>['file',$fixture.'/player-upload.log','a'],2=>['file',$fixture.'/player-upload.log','a']],$pipes);fclose($pipes[0]);
try{
    $ready=false;for($attempt=0;$attempt<40;$attempt++){try{$connection=@fsockopen('127.0.0.1',$port,$errno,$error,.1);}catch(ErrorException){$connection=false;}if($connection){fclose($connection);$ready=true;break;}usleep(50000);}trackingCheck($ready,'Servidor de upload indisponível');
    $upload=static function(array$post,string$data,string$name)use($port):string{
        $boundary='player'.bin2hex(random_bytes(10));$body='';foreach($post as$key=>$value)$body.="--$boundary\r\nContent-Disposition: form-data; name=\"$key\"\r\n\r\n$value\r\n";
        $body.="--$boundary\r\nContent-Disposition: form-data; name=\"receipt\"; filename=\"$name\"\r\nContent-Type: application/octet-stream\r\n\r\n$data\r\n--$boundary--\r\n";
        $context=stream_context_create(['http'=>['method'=>'POST','header'=>"Content-Type: multipart/form-data; boundary=$boundary\r\n",'content'=>$body,'ignore_errors'=>true,'timeout'=>15]]);$output=file_get_contents('http://127.0.0.1:'.$port.'/',false,$context);trackingCheck($output!==false&&!str_contains($output,'Fatal error:')&&!str_contains($output,'Warning:'),'Falha de upload do jogador: '.$output);return $output;
    };
    $png=base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+aFuoAAAAASUVORK5CYII=');
    $proofPost=['_csrf'=>'test','action'=>'proof','charge_id'=>$ownCharge,'amount'=>'50.00','request_key'=>hash('sha256','player match proof')];
    $proofCount=(int)$pdo->query('SELECT COUNT(*) FROM finance_team_payment_proofs')->fetchColumn();
    $upload($proofPost,'<?php echo 1;?>','comprovante.php');trackingCheck((int)$pdo->query('SELECT COUNT(*) FROM finance_team_payment_proofs')->fetchColumn()===$proofCount,'Upload executável aceito');
    $upload([...$proofPost,'charge_id'=>$otherCharge],$png,'comprovante.png');trackingCheck((int)$pdo->query('SELECT COUNT(*) FROM finance_team_payment_proofs')->fetchColumn()===$proofCount,'Jogador anexou comprovante à cobrança de outro');
    $upload($proofPost,$png,'comprovante.png');$upload($proofPost,$png,'comprovante.png');
    trackingCheck((int)$pdo->query('SELECT COUNT(*) FROM finance_team_payment_proofs')->fetchColumn()===$proofCount+1,'Reenvio duplicou comprovante');
    $proof=$pdo->query('SELECT * FROM finance_team_payment_proofs ORDER BY id DESC LIMIT 1')->fetch(PDO::FETCH_ASSOC);trackingCheck($proof['status']==='waiting'&&(int)$proof['actor_user_id']===992,'Comprovante não ficou aguardando conferência');
    trackingCheck(count(glob($fixture.'/web/storage/private/finance_payment_proofs/*.png'))===1,'Upload recusado/repetido deixou arquivo sem vínculo');
    trackingCheck($beforeCreateCash===$pdo->query('SELECT * FROM finance_entries ORDER BY id')->fetchAll(PDO::FETCH_ASSOC)&&financeTeamCreditBalance($pdo,1)===$balanceBefore-1000,'Comprovante liberou caixa ou crédito antes da conferência');
    trackingCheck(trackingRoute($routes.'player/partidas_receipt.php',[],['id'=>$proof['id']],2)===$png,'Jogador não acessa seu comprovante');
    trackingCheck(str_contains(trackingRoute($routes.'player/partidas_receipt.php',[],['id'=>$proof['id']],3),'indisponível'),'Outro jogador acessou o anexo privado');
    file_put_contents($root.'/_deploy/match-credit-player-waiting-preview.html',trackingRoute($routes.'player/partidas_show.php',[],['id'=>$creditMatch],2));
    // Existing credit may settle the match while the deposit is still awaiting bank reconciliation.
    trackingRoute($routes.'player/partidas_pay.php',[...$creditPost,'amount'=>'20.00','request_key'=>hash('sha256','player settles while proof waits')],['id'=>$creditMatch],2);
    trackingCheck(financeTeamMatchPlayerPayment($pdo,$creditMatch,1)['due']===0,'Crédito não completou a cobrança');
    trackingCheck(str_contains(trackingRoute($routes.'player/partidas_pay.php',[...$creditPost,'amount'=>'0.00','request_key'=>hash('sha256','zero after settlement')],['id'=>$creditMatch],2),'já está quitada'),'Zero apresentou dívida após quitação');
    file_put_contents($root.'/_deploy/match-credit-admin-waiting-preview.html',trackingRoute($routes.'financeiro/time_cobrancas.php',[],['charge_id'=>$ownCharge]));
    $payment=['_csrf'=>'test','action'=>'pay','settlement_mode'=>'match_credit','charge_id'=>$ownCharge,'amount'=>'50.00','paid_at'=>date('Y-m-d'),'team_party_kind'=>'player','team_player_id'=>1,'account_checked'=>'1','proof_id'=>$proof['id'],'request_key'=>hash('sha256','admin approves player deposit')];
    $cashCountBefore=(int)$pdo->query('SELECT COUNT(*) FROM finance_entries')->fetchColumn();
    trackingRoute($routes.'financeiro/time_charge_action.php',$payment);trackingRoute($routes.'financeiro/time_charge_action.php',$payment);
    trackingCheck((int)$pdo->query('SELECT COUNT(*) FROM finance_entries')->fetchColumn()===$cashCountBefore+1&&financeTeamCreditBalance($pdo,1)===$balanceBefore+2000,'Depósito após crédito quitado não virou crédito único disponível');
    trackingCheck($pdo->query('SELECT status FROM finance_team_payment_proofs WHERE id='.(int)$proof['id'])->fetchColumn()==='confirmed','Aprovação não atualizou o comprovante');
    $responseBeforeLinked=matchAvailabilityResponse($pdo,$creditMatch,1);$cashBeforeLinked=$pdo->query('SELECT * FROM finance_entries ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
    $linkedDecline=trackingRoute($routes.'player/partidas_confirm.php',['_csrf'=>'test','status'=>'declined'],['id'=>$creditMatch],2);trackingCheck(str_contains($linkedDecline,'vínculo financeiro')&&matchAvailabilityResponse($pdo,$creditMatch,1)===$responseBeforeLinked,'Jogador mudou resposta após vínculo financeiro');
    trackingRoute($routes.'partidas/availability.php',['_csrf'=>'test','action'=>'respond','player_id'=>1,'status'=>'declined'],['id'=>$creditMatch]);trackingCheck(matchAvailabilityResponse($pdo,$creditMatch,1)['status']==='declined'&&$cashBeforeLinked===$pdo->query('SELECT * FROM finance_entries ORDER BY id')->fetchAll(PDO::FETCH_ASSOC),'Admin não corrigiu presença ou alterou dinheiro');
    $afterDecline=trackingRoute($routes.'player/partidas_show.php',[],['id'=>$creditMatch],2);trackingCheck(str_contains($afterDecline,'Pagamento desta partida')&&str_contains($afterDecline,'Depósito conferido'),'Desistência ocultou pagamento ou comprovante');
    file_put_contents($root.'/_deploy/match-credit-player-paid-preview.html',$afterDecline);
    file_put_contents($root.'/_deploy/match-credit-player-home-preview.html',trackingRoute($routes.'player/index.php',[],[],2));
    $pdo->prepare("UPDATE finance_settings SET setting_value='novo-pix-nao-altera-partida@example.test' WHERE setting_key='pix_key'")->execute();
    trackingCheck(financeTeamMatchContribution($pdo,$creditMatch)['pix_key']==='pix-exclusivo-do-time@example.test','Configuração global reescreveu Pix da partida');
    $beforeConfig=financeTeamMatchContribution($pdo,$creditMatch);$pdo->beginTransaction();try{financeTeamMatchContributionSave($pdo,$creditMatch,['amount'=>'40.00','pix_key'=>$beforeConfig['pix_key'],'pix_holder'=>$beforeConfig['pix_holder']],991);throw new RuntimeException('Valor de cobrança foi reescrito');}catch(DomainException){$pdo->rollBack();}
    trackingCheck(financeTeamMatchContribution($pdo,$creditMatch)===$beforeConfig,'Alteração rejeitada modificou contribuição');
}finally{if(is_resource($uploadProcess)){proc_terminate($uploadProcess);proc_close($uploadProcess);}}
// Installing a contribution on an already-confirmed game creates the missing receivable atomically.
$pdo->prepare("INSERT INTO matches(competition_id,participant_a,participant_b,match_date,status) VALUES(11,'Meu Time','Confirmação anterior',DATE_ADD(NOW(),INTERVAL 30 DAY),'scheduled')")->execute();$oldConfirmedMatch=(int)$pdo->lastInsertId();
$pdo->prepare("INSERT INTO match_availability_responses(match_id,player_id,status,source,actor_user_id) VALUES(?,1,'confirmed','admin',991)")->execute([$oldConfirmedMatch]);
$cashBeforeConfigure=$pdo->query('SELECT * FROM finance_entries ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
$editExisting=['_csrf'=>'test','form_intent'=>'schedule','participant_b'=>'Confirmação anterior','match_date'=>$pdo->query("SELECT DATE_FORMAT(match_date,'%Y-%m-%dT%H:%i') FROM matches WHERE id=$oldConfirmedMatch")->fetchColumn(),'venue'=>'Campo','notes'=>'','contribution_mode'=>'fixed','contribution_amount'=>'5.00'];
trackingRoute($routes.'partidas/update.php',$editExisting,['id'=>$oldConfirmedMatch]);
trackingCheck(financeTeamMatchPlayerPayment($pdo,$oldConfirmedMatch,1)['due']===500,'Configurar valor não gerou a cobrança dos já confirmados');
trackingCheck($cashBeforeConfigure===$pdo->query('SELECT * FROM finance_entries ORDER BY id')->fetchAll(PDO::FETCH_ASSOC),'Configurar contribuição de confirmados movimentou o caixa');
// Fresh match: render the first decision, then keep the confirmation across route reloads.
$cleanDate=$pdo->query("SELECT DATE_FORMAT(DATE_ADD(NOW(),INTERVAL 40 DAY),'%Y-%m-%dT%H:%i')")->fetchColumn();$lastMatchBeforeClean=(int)$pdo->query('SELECT MAX(id) FROM matches')->fetchColumn();
$createClean=trackingRoute($routes.'partidas/store.php',[...$matchCreate,'match_date'=>$cleanDate,'participant_b'=>'Partida limpa','contribution_amount'=>'14.00']);$cleanMatch=(int)$pdo->query('SELECT MAX(id) FROM matches')->fetchColumn();trackingCheck($cleanMatch>$lastMatchBeforeClean,'Criação do cenário limpo falhou: '.$createClean);
trackingRoute($routes.'player/partidas_confirm.php',['_csrf'=>'test','status'=>'confirmed'],['id'=>$cleanMatch],2);
// Player confirmation may be closed by default; open and confirm through the existing settings route.
if(!financeTeamMatchPlayerPayment($pdo,$cleanMatch,1)['charge_id']){trackingRoute($routes.'partidas/availability.php',$open,['id'=>$cleanMatch]);trackingRoute($routes.'player/partidas_confirm.php',['_csrf'=>'test','status'=>'confirmed'],['id'=>$cleanMatch],2);}
$cleanPayment=financeTeamMatchPlayerPayment($pdo,$cleanMatch,1);$cleanCharge=$cleanPayment['charge_id'];trackingCheck($cleanCharge>0,'Cobrança do cenário limpo não foi criada');
$free=financeTeamCreditBalance($pdo,1);trackingCheck($free>1400,'Crédito do cenário limpo insuficiente');
$pdo->prepare("INSERT INTO finance_team_withdrawals(player_id,player_name,amount,pix_key,pix_holder,reason,requested_by_user_id,requested_via,request_key,fingerprint) VALUES(1,'Jogador',?,'pix','Titular','Reserva de teste',992,'player',?,?)")->execute([financeTeamDecimal($free),hash('sha256','clean screen reserve'),hash('sha256','clean screen reserve fingerprint')]);$cleanReserve=(int)$pdo->lastInsertId();
file_put_contents($root.'/_deploy/match-credit-player-zero-preview.html',trackingRoute($routes.'player/partidas_show.php',[],['id'=>$cleanMatch],2));
$pdo->prepare('UPDATE finance_team_withdrawals SET amount=? WHERE id=?')->execute([financeTeamDecimal($free-1100),$cleanReserve]);file_put_contents($root.'/_deploy/match-credit-player-insufficient-preview.html',trackingRoute($routes.'player/partidas_show.php',[],['id'=>$cleanMatch],2));
$pdo->exec("UPDATE finance_team_withdrawals SET status='canceled' WHERE id=$cleanReserve");file_put_contents($root.'/_deploy/match-credit-player-partial-preview.html',trackingRoute($routes.'player/partidas_show.php',[],['id'=>$cleanMatch],2));
$cleanCash=$pdo->query('SELECT * FROM finance_entries ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);$cleanMovements=(int)$pdo->query('SELECT COUNT(*) FROM finance_team_credit_movements')->fetchColumn();
$cleanPost=['_csrf'=>'test','action'=>'credit','charge_id'=>$cleanCharge,'amount'=>'0.00','confirm_credit'=>'1','request_key'=>hash('sha256','clean decision zero')];
trackingRoute($routes.'player/partidas_pay.php',[...$cleanPost,'_csrf'=>'bad'],['id'=>$cleanMatch],2);trackingRoute($routes.'player/partidas_pay.php',$cleanPost,['id'=>$cleanMatch],3);trackingCheck(!financeTeamPlayerPaymentConfirmed($pdo,$cleanCharge,1),'Confirmação sem CSRF/titularidade foi aceita');
trackingRoute($routes.'player/partidas_pay.php',$cleanPost,['id'=>$cleanMatch],2);trackingRoute($routes.'player/partidas_pay.php',$cleanPost,['id'=>$cleanMatch],2);
trackingCheck(financeTeamPlayerPaymentConfirmed($pdo,$cleanCharge,1)&&!financeTeamPlayerPaymentConfirmed($pdo,$cleanCharge,2),'Confirmação não persistiu ou vazou para outro jogador');
trackingCheck((int)$pdo->query("SELECT COUNT(*) FROM finance_team_charge_history WHERE charge_id=$cleanCharge AND action='player_payment_confirmed'")->fetchColumn()===1,'Zero repetido duplicou a confirmação');
trackingCheck($cleanCash===$pdo->query('SELECT * FROM finance_entries ORDER BY id')->fetchAll(PDO::FETCH_ASSOC)&&(int)$pdo->query('SELECT COUNT(*) FROM finance_team_credit_movements')->fetchColumn()===$cleanMovements&&financeTeamMatchPlayerPayment($pdo,$cleanMatch,1)['due']===1400,'Confirmação zero alterou dinheiro ou dívida: '.json_encode(['entries_before'=>count($cleanCash),'entries_after'=>(int)$pdo->query('SELECT COUNT(*) FROM finance_entries')->fetchColumn(),'movements_before'=>$cleanMovements,'movements_after'=>(int)$pdo->query('SELECT COUNT(*) FROM finance_team_credit_movements')->fetchColumn(),'due'=>financeTeamMatchPlayerPayment($pdo,$cleanMatch,1)['due']]));
$cleanView=trackingRoute($routes.'player/partidas_show.php',[],['id'=>$cleanMatch],2);trackingCheck(!str_contains($cleanView,'<form method="post" action="'.PROJECT_URL.'/admin/player/partidas_pay.php'),'Formulário reapareceu após confirmação');file_put_contents($root.'/_deploy/match-credit-player-confirmed-preview.html',$cleanView);
$cleanFinance=trackingRoute($routes.'player/financeiro.php',[],[],2);trackingCheck(str_contains($cleanFinance,'pendencia_pay.php')&&str_contains($cleanFinance,'id="cobranca-'.$cleanCharge.'"'),'Pendência não pode ser resolvida no financeiro');file_put_contents($root.'/_deploy/match-credit-player-finance-preview.html',$cleanFinance);
$paidFromFinance=trackingRoute($routes.'player/pendencia_pay.php',[...$cleanPost,'amount'=>'14.00','request_key'=>hash('sha256','pay clean debt from finance')],[],2);
trackingCheck(str_contains($paidFromFinance,'/player/financeiro.php#cobranca-'.$cleanCharge)&&financeTeamMatchPlayerPayment($pdo,$cleanMatch,1)['due']===0&&financeTeamCreditBalance($pdo,1)===$free-1400,'Financeiro não quitou e retornou para sua cobrança');
trackingCheck($cleanCash===$pdo->query('SELECT * FROM finance_entries ORDER BY id')->fetchAll(PDO::FETCH_ASSOC),'Quitação no financeiro duplicou caixa');
// A real partial payment must disappear too; failed acknowledgement rolls the debit back.
$partialDate=$pdo->query("SELECT DATE_FORMAT(DATE_ADD(NOW(),INTERVAL 50 DAY),'%Y-%m-%dT%H:%i')")->fetchColumn();
trackingRoute($routes.'partidas/store.php',[...$matchCreate,'match_date'=>$partialDate,'participant_b'=>'Parcial confirmada','contribution_amount'=>'14.00']);$partialCleanMatch=(int)$pdo->query('SELECT MAX(id) FROM matches')->fetchColumn();trackingCheck($partialCleanMatch>$cleanMatch,'Partida parcial de teste não foi criada');
trackingRoute($routes.'partidas/availability.php',$open,['id'=>$partialCleanMatch]);trackingRoute($routes.'player/partidas_confirm.php',['_csrf'=>'test','status'=>'confirmed'],['id'=>$partialCleanMatch],2);$partialCleanCharge=financeTeamMatchPlayerPayment($pdo,$partialCleanMatch,1)['charge_id'];
$partialFree=financeTeamCreditBalance($pdo,1);$pdo->prepare("INSERT INTO finance_team_withdrawals(player_id,player_name,amount,pix_key,pix_holder,reason,requested_by_user_id,requested_via,request_key,fingerprint) VALUES(1,'Jogador',?,'pix','Titular','Reserva de teste',992,'player',?,?)")->execute([financeTeamDecimal($partialFree-1100),hash('sha256','ack partial reserve'),hash('sha256','ack partial reserve fp')]);$partialHold=(int)$pdo->lastInsertId();
$partialConfirm=[...$cleanPost,'charge_id'=>$partialCleanCharge,'amount'=>'11.00','request_key'=>hash('sha256','ack positive partial')];
$pdo->exec("CREATE TRIGGER fail_player_ack BEFORE INSERT ON finance_team_charge_history FOR EACH ROW BEGIN IF NEW.action='player_payment_confirmed' THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='synthetic acknowledgement failure'; END IF; END");
trackingRoute($routes.'player/partidas_pay.php',$partialConfirm,['id'=>$partialCleanMatch],2);$pdo->exec('DROP TRIGGER fail_player_ack');
trackingCheck(financeTeamCreditBalance($pdo,1)===1100&&financeTeamMatchPlayerPayment($pdo,$partialCleanMatch,1)['due']===1400&&!financeTeamPlayerPaymentConfirmed($pdo,$partialCleanCharge,1),'Falha de confirmação deixou débito parcial gravado');
trackingRoute($routes.'player/partidas_pay.php',$partialConfirm,['id'=>$partialCleanMatch],2);trackingRoute($routes.'player/partidas_pay.php',$partialConfirm,['id'=>$partialCleanMatch],2);
$partialCleanView=trackingRoute($routes.'player/partidas_show.php',[],['id'=>$partialCleanMatch],2);trackingCheck(financeTeamCreditBalance($pdo,1)===0&&financeTeamMatchPlayerPayment($pdo,$partialCleanMatch,1)['due']===300&&financeTeamPlayerPaymentConfirmed($pdo,$partialCleanCharge,1)&&!str_contains($partialCleanView,'<form method="post" action="'.PROJECT_URL.'/admin/player/partidas_pay.php'),'Parcial não ocultou formulário ou não preservou restante');
file_put_contents($root.'/_deploy/match-credit-player-confirmed-partial-preview.html',$partialCleanView);$pdo->exec("UPDATE finance_team_withdrawals SET status='canceled' WHERE id=$partialHold");
trackingCheck($cleanCash===$pdo->query('SELECT * FROM finance_entries ORDER BY id')->fetchAll(PDO::FETCH_ASSOC),'Confirmação parcial gerou outra entrada no caixa');
echo "PASS: confirmação persistente própria com CSRF, zero sem dinheiro/duplicidade, formulário oculto após reload e quitação da pendência diretamente no financeiro.\n";
echo "PASS: criação com valor/Pix, cobrança por confirmação e para confirmados anteriores, crédito próprio com CSRF/consentimento/reserva, upload privado idempotente, conferência e saldo refletidos, pagamento preservado após desistência e Pix congelado.\n";