<?php
// New single-deposit settlement, tested in the disposable finance project.
foreach([1010,1011]as$gameId)$pdo->prepare("INSERT INTO matches VALUES(?,'Meu Time','Crédito e Pix',NOW(),'Campo','scheduled')")->execute([$gameId]);
$createCreditCharge=static function(int$game,int$player,string$key)use($pdo,$incomeCategory):int{
    ffRoute('time_charge_action.php',['_csrf'=>'test','action'=>'create','beneficiary_player_id'=>$player,'title'=>'Partida com crédito','amount'=>'30.00','due_date'=>'2026-10-25','category_id'=>$incomeCategory,'match_id'=>$game,'request_key'=>hash('sha256',$key)]);
    return (int)$pdo->query('SELECT MAX(id) FROM finance_team_charges')->fetchColumn();
};
$overCharge=$createCreditCharge(1010,6,'surplus charge');$beforeOverCash=$cash();$beforeOverCount=$count();$beforeOverCredit=financeTeamCreditBalance($pdo,6);
$deposit=['_csrf'=>'test','action'=>'pay','settlement_mode'=>'match_credit','charge_id'=>$overCharge,'amount'=>'50.00','paid_at'=>'2026-10-25','team_party_kind'=>'player','team_player_id'=>6,'account_checked'=>'1','account_id'=>0,'request_key'=>hash('sha256','surplus deposit')];
ffRoute('time_charge_action.php',[...$deposit,'account_checked'=>'']);ffCheck($cash()===$beforeOverCash&&$count()===$beforeOverCount,'Depósito sem conferência entrou no caixa');
ffRoute('time_charge_action.php',$deposit);$overEntry=(int)$pdo->query('SELECT MAX(id) FROM finance_entries')->fetchColumn();
ffCheck($cash()===$beforeOverCash+5000&&$count()===$beforeOverCount+1,'Depósito excedente não entrou exatamente uma vez no caixa');
ffCheck(financeTeamCreditBalance($pdo,6)===$beforeOverCredit+2000&&financeTeamChargeSnapshot($pdo,$overCharge)['received_amount']==='30.00','Excedente ou quitação incorretos');
ffCheck($entry($overEntry)['amount']==='50.00'&&$entry($overEntry)['source']==='team_credit_deposit','Depósito foi fracionado ou perdeu origem');
$projection=financeTeamMatchPlayerPayment($pdo,1010,6);ffCheck($projection['deposit_paid']===3000&&$projection['credit_used']===0&&$projection['due']===0,'Depósito aplicado foi contado duas vezes ou classificado como crédito anterior');
ffRoute('time_charge_action.php',$deposit);ffCheck($cash()===$beforeOverCash+5000&&$count()===$beforeOverCount+1,'Reenvio duplicou o depósito');
ffRoute('time_charge_action.php',[...$deposit,'amount'=>'51.00']);ffCheck($cash()===$beforeOverCash+5000,'Mesmo token aceitou valor diferente');
ffCheck(str_contains(ffRoute('time_cancel.php',['_csrf'=>'test','id'=>$overEntry,'reason'=>'Correção teste']),'aplicação'),'Cancelou depósito com quitação ativa');
$mapping=$pdo->query('SELECT * FROM finance_team_match_deposits WHERE entry_id='.$overEntry)->fetch(PDO::FETCH_ASSOC);
ffRoute('time_manage_action.php',['_csrf'=>'test','section'=>'credit','action'=>'cancel_use','id'=>$mapping['use_movement_id'],'reason'=>'Reabrir pagamento incorreto']);
ffCheck(financeTeamChargeSnapshot($pdo,$overCharge)['received_amount']==='0.00'&&financeTeamCreditBalance($pdo,6)===$beforeOverCredit+5000,'Cancelar aplicação não reabriu cobrança e saldo');
ffRoute('time_cancel.php',['_csrf'=>'test','id'=>$overEntry,'reason'=>'Depósito informado por engano']);ffCheck($cash()===$beforeOverCash&&financeTeamCreditBalance($pdo,6)===$beforeOverCredit,'Cancelar depósito após desfazer aplicação deixou crédito ou caixa incorreto');
$partialCharge=$createCreditCharge(1011,7,'partial deposit charge');$partialBalance=financeTeamCreditBalance($pdo,7);$partialCash=$cash();
$partial=[...$deposit,'charge_id'=>$partialCharge,'amount'=>'20.00','team_player_id'=>7,'request_key'=>hash('sha256','partial match deposit')];ffRoute('time_charge_action.php',$partial);
ffCheck(financeTeamChargeSnapshot($pdo,$partialCharge)['received_amount']==='20.00'&&financeTeamCreditBalance($pdo,7)===$partialBalance,'Depósito parcial não deixou o restante em aberto');
$creditRequest=['_csrf'=>'test','section'=>'credit','kind'=>'deposit','credit_player_id'=>7,'amount'=>'10.00','paid_at'=>'2026-10-25','team_party_kind'=>'player','team_player_id'=>7,'request_key'=>hash('sha256','credit for remainder')];ffUploadRoute($creditRequest,$png);
$afterTopup=$cash();ffRoute('time_manage_action.php',[...$creditRequest,'kind'=>'use','charge_id'=>$partialCharge,'request_key'=>hash('sha256','complete remainder')]);
ffCheck($cash()===$afterTopup&&financeTeamChargeSnapshot($pdo,$partialCharge)['received_amount']==='30.00'&&financeTeamCreditBalance($pdo,7)===$partialBalance,'Crédito complementar criou nova entrada ou deixou saldo incorreto');
$partialProjection=financeTeamMatchPlayerPayment($pdo,1011,7);ffCheck($partialProjection['deposit_paid']===2000&&$partialProjection['credit_used']===1000,'Painel não separa Pix e crédito');
$atomicCharge=$createCreditCharge(1010,8,'atomic deposit charge');$atomicCash=$cash();$atomicCount=$count();
$pdo->exec("CREATE TRIGGER fail_match_deposit BEFORE INSERT ON finance_team_match_deposits FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='synthetic deposit rollback'");
ffRoute('time_charge_action.php',[...$deposit,'charge_id'=>$atomicCharge,'team_player_id'=>8,'request_key'=>hash('sha256','atomic deposit')]);$pdo->exec('DROP TRIGGER fail_match_deposit');
ffCheck($cash()===$atomicCash&&$count()===$atomicCount&&financeTeamChargeSnapshot($pdo,$atomicCharge)['received_amount']==='0.00','Falha deixou depósito, crédito ou quitação parcial');
// A Pix payment may preserve existing credit or leave an independent unpaid remainder.
$pdo->exec("INSERT INTO matches VALUES(1012,'Meu Time','Pix parcial sem crédito',NOW(),'Campo','scheduled'),(1013,'Meu Time','Pix com crédito preservado',NOW(),'Campo','scheduled')");
$pdo->exec("INSERT INTO players(id,name,status) VALUES(901,'Pix sem crédito','active'),(902,'Pix com crédito','active')");
ffUploadRoute(['_csrf'=>'test','section'=>'credit','kind'=>'deposit','credit_player_id'=>902,'amount'=>'20.00','paid_at'=>'2026-10-25','team_party_kind'=>'player','team_player_id'=>902,'request_key'=>hash('sha256','existing credit for pix choice')],$png);
foreach([[1012,901,'10.00',400],[1013,902,'14.00',0]]as[$pixGame,$pixPlayer,$pixAmount,$pixDue]){
 ffRoute('time_charge_action.php',['_csrf'=>'test','action'=>'create','beneficiary_player_id'=>$pixPlayer,'title'=>'Partida de 14','amount'=>'14.00','due_date'=>'2026-10-25','category_id'=>$incomeCategory,'match_id'=>$pixGame,'request_key'=>hash('sha256','pix choice charge '.$pixGame)]);
 $pixCharge=(int)$pdo->query('SELECT MAX(id) FROM finance_team_charges')->fetchColumn();$pixBalanceBefore=financeTeamCreditBalance($pdo,$pixPlayer);$pixCashBefore=$cash();
 ffRoute('time_charge_action.php',[...$deposit,'charge_id'=>$pixCharge,'team_player_id'=>$pixPlayer,'amount'=>$pixAmount,'request_key'=>hash('sha256','pix choice paid '.$pixGame)]);
 $pixProjection=financeTeamMatchPlayerPayment($pdo,$pixGame,$pixPlayer);
 ffCheck($pixProjection['due']===$pixDue&&financeTeamCreditBalance($pdo,$pixPlayer)===$pixBalanceBefore&&$cash()===$pixCashBefore+financeTeamCents($pixAmount),'Pix parcial ou Pix sem gastar crédito confundiu dívida, crédito ou caixa');
}
file_put_contents($root.'/_deploy/match-credit-admin-payment-preview.html',ffRoute('time_cobrancas.php',[],['charge_id'=>$partialCharge]));
echo "PASS: depósito excedente único, saldo positivo, parcial mais crédito, projeção por origem, idempotência, conferência obrigatória, cancelamento conciliado e rollback integral.\n";
