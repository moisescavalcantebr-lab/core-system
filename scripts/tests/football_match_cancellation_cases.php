<?php
// All records are synthetic, inside the existing disposable Start fixture.
$cancelDate=(new DateTimeImmutable('now',new DateTimeZone('America/Sao_Paulo')))->modify('+40 days')->format('Y-m-d H:i:s');
$pdo->prepare("INSERT INTO matches(id,competition_id,participant_a,participant_b,match_date,status) VALUES(9901,11,'Time cancelado','Visitante',?,'scheduled')")->execute([$cancelDate]);
$pdo->exec("INSERT INTO players(id,name,status) VALUES(201,'Parcial cancelado','active'),(202,'Pendente cancelado','active'),(203,'Quitado cancelado','active'),(204,'Pagamento antigo','active')");
$cancellationCharges=[];
foreach([201,202,203,204]as$playerId){
 $pdo->prepare("INSERT INTO finance_team_charges(beneficiary_player_id,beneficiary_name,title,total_amount,due_date,created_by_user_id,creation_key,creation_fingerprint) VALUES(?,?,'Partida a cancelar',14,?,991,?,?)")->execute([$playerId,'Jogador '.$playerId,substr($cancelDate,0,10),hash('sha256','cancel-charge-'.$playerId),hash('sha256','cancel-charge-fp-'.$playerId)]);$charge=(int)$pdo->lastInsertId();$cancellationCharges[$playerId]=$charge;
 $pdo->prepare("INSERT INTO finance_team_activity_links(target_kind,target_id,match_id,match_label) VALUES('charge',?,9901,'Time cancelado x Visitante')")->execute([$charge]);
}
foreach([201=>6,203=>14]as$playerId=>$amount){
 $pdo->prepare("INSERT INTO finance_entries(type,title,amount,party_module,party_id,party_name,status,source,paid_at) VALUES('income','Depósito de teste',14,'jogadores',?,?,'paid','team_credit_deposit',?)")->execute([$playerId,'Jogador '.$playerId,date('Y-m-d')]);$entry=(int)$pdo->lastInsertId();
 $pdo->prepare("INSERT INTO finance_team_credit_movements(player_id,player_name,kind,amount,entry_id,movement_date,actor_user_id,request_key,fingerprint) VALUES(?,?,'deposit',14,?,?,991,?,?)")->execute([$playerId,'Jogador '.$playerId,$entry,date('Y-m-d'),hash('sha256','cancel-credit-'.$playerId),hash('sha256','cancel-credit-fp-'.$playerId)]);
 $pdo->prepare("INSERT INTO finance_team_credit_movements(player_id,player_name,kind,amount,charge_id,movement_date,actor_user_id,request_key,fingerprint) VALUES(?,?,'use',?,?,?,991,?,?)")->execute([$playerId,'Jogador '.$playerId,$amount,$cancellationCharges[$playerId],date('Y-m-d'),hash('sha256','cancel-use-'.$playerId),hash('sha256','cancel-use-fp-'.$playerId)]);
}
// A legacy receipt was already refunded R$4 in cash: only the R$10 remainder becomes credit.
$pdo->prepare("INSERT INTO finance_entries(type,title,amount,party_module,party_id,party_name,status,source,paid_at) VALUES('income','Pagamento antigo',14,'jogadores',204,'Jogador 204','paid','team_payment',?)")->execute([date('Y-m-d')]);$legacyEntry=(int)$pdo->lastInsertId();
$pdo->prepare("INSERT INTO finance_team_charge_payments(charge_id,entry_id,request_key,request_fingerprint) VALUES(?,?,?,?)")->execute([$cancellationCharges[204],$legacyEntry,hash('sha256','legacy-pay'),hash('sha256','legacy-pay-fp')]);
$pdo->prepare("INSERT INTO finance_entries(type,title,amount,party_module,party_id,party_name,status,source,paid_at) VALUES('expense','Devolução anterior',4,'jogadores',204,'Jogador 204','paid','team_payment_refund',?)")->execute([date('Y-m-d')]);$oldRefund=(int)$pdo->lastInsertId();
$pdo->prepare("INSERT INTO finance_team_payment_refunds(original_entry_id,refund_entry_id,amount,reason,actor_user_id,request_key,fingerprint) VALUES(?,?,4,'Teste',991,?,?)")->execute([$legacyEntry,$oldRefund,hash('sha256','old-refund'),hash('sha256','old-refund-fp')]);
$pdo->prepare("INSERT INTO finance_team_payment_proofs(charge_id,note,actor_user_id,request_key,fingerprint) VALUES(?,'Comprovante pendente',991,?,?)")->execute([$cancellationCharges[202],hash('sha256','cancel-proof'),hash('sha256','cancel-proof-fp')]);$lateProof=(int)$pdo->lastInsertId();
$pdo->exec("INSERT INTO match_availability_responses(match_id,player_id,status,source,actor_user_id) VALUES(9901,201,'confirmed','admin',991)");
$entriesBeforeCancel=$pdo->query('SELECT * FROM finance_entries ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
$availabilityBeforeCancel=$pdo->query('SELECT * FROM match_availability_responses WHERE match_id=9901')->fetchAll(PDO::FETCH_ASSOC);
// Old delete forms route the admin to cancellation; they never erase linked financial context.
trackingCheck(str_contains(trackingRoute($routes.'partidas/delete.php',['_csrf'=>'test'],['id'=>9901]),'delete.php?id=9901'),'Excluir sem conferência não encaminhou para revisão');
trackingCheck($pdo->query('SELECT status FROM matches WHERE id=9901')->fetchColumn()==='scheduled','Excluir apagou partida com financeiro');
trackingRoute($routes.'partidas/cancel.php',['_csrf'=>'bad','id'=>9901,'revision'=>0,'reason'=>'Chuva']);trackingCheck($pdo->query('SELECT status FROM matches WHERE id=9901')->fetchColumn()==='scheduled','Cancelamento ignorou CSRF');
trackingRoute($routes.'partidas/cancel.php',['_csrf'=>'test','id'=>9901,'revision'=>0,'reason'=>'Chuva forte']);
trackingCheck($pdo->query('SELECT status FROM matches WHERE id=9901')->fetchColumn()==='canceled','Financeiro travou cancelamento esportivo');
trackingCheck($entriesBeforeCancel===$pdo->query('SELECT * FROM finance_entries ORDER BY id')->fetchAll(PDO::FETCH_ASSOC),'Cancelar jogo alterou caixa');
trackingCheck(financeTeamCents(financeTeamOutstanding($pdo,201))===0&&financeTeamCents(financeTeamOutstanding($pdo,202))===0,'Partida cancelada continua como dívida exigível');
file_put_contents($root.'/_deploy/match-cancel-pending-preview.html',trackingRoute($routes.'financeiro/time_partidas_canceladas.php',[],['match_id'=>9901]));
$preview=financeTeamMatchCancellationPreview($pdo,9901);trackingCheck($preview['credit']===3000&&$preview['remaining']===2200&&count($preview['proofs'])===1,'Prévia de estorno parcial/total/legado incorreta');
$unauthed=trackingRoute($routes.'financeiro/time_partidas_canceladas.php',['_csrf'=>'test','match_id'=>9901,'confirmed'=>'1','preview'=>$preview['hash']],[],2);trackingCheck(!str_contains($unauthed,'Créditos devolvidos'),'Jogador regularizou partida');
try{financeTeamMatchCancellationSettle($pdo,9901,991,'stale');throw new RuntimeException('Prévia vencida aceita');}catch(DomainException $e){}
// Fault after undoing use must roll back the returned credit as well.
$pdo->exec("CREATE TRIGGER cancel_settle_failure BEFORE UPDATE ON finance_team_charges FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='forced cancellation failure'");
try{financeTeamMatchCancellationSettle($pdo,9901,991,$preview['hash']);throw new RuntimeException('Falha injetada ignorada');}catch(PDOException $e){}
trackingCheck(financeTeamCreditBalance($pdo,201)===800&&financeTeamCreditBalance($pdo,203)===0&&financeTeamCreditBalance($pdo,204)===0,'Falha devolveu crédito parcialmente');$pdo->exec('DROP TRIGGER cancel_settle_failure');
financeTeamMatchCancellationSettle($pdo,9901,991,$preview['hash']);financeTeamMatchCancellationSettle($pdo,9901,991,$preview['hash']);
trackingCheck(financeTeamCreditBalance($pdo,201)===1400&&financeTeamCreditBalance($pdo,202)===0&&financeTeamCreditBalance($pdo,203)===1400&&financeTeamCreditBalance($pdo,204)===1000,'Crédito estornado incorreto ou duplicado');
trackingCheck($entriesBeforeCancel===$pdo->query('SELECT * FROM finance_entries ORDER BY id')->fetchAll(PDO::FETCH_ASSOC),'Regularização adicionou/mudou caixa');
trackingCheck($availabilityBeforeCancel===$pdo->query('SELECT * FROM match_availability_responses WHERE match_id=9901')->fetchAll(PDO::FETCH_ASSOC),'Regularização apagou histórico esportivo');
foreach($cancellationCharges as$id)trackingCheck(financeTeamChargeSnapshot($pdo,$id)['status']==='canceled','Cobrança não cancelada');
// Confirming an old pending receipt after regularization adds credit, never pays the canceled match.
financeTeamMatchDeposit($pdo,$cancellationCharges[202],['amount'=>'5.00','paid_at'=>date('Y-m-d'),'request_key'=>hash('sha256','late-cancel-proof'),'proof_id'=>$lateProof,'account_checked'=>'1','team_party_kind'=>'player','team_player_id'=>202],991);
trackingCheck(financeTeamCreditBalance($pdo,202)===500&&financeTeamChargeSnapshot($pdo,$cancellationCharges[202])['received_amount']==='0.00','Comprovante tardio quitou partida cancelada');
trackingCheck(financeTeamMatchCancellationPreview($pdo,9901)['actions']===0&&!financeTeamMatchCancellationPreview($pdo,9901)['proofs'],'Regularização voltou a cobrar/devolver depósito tardio');
$cancelHtml=trackingRoute($routes.'financeiro/time_partidas_canceladas.php',[],['match_id'=>9901]);trackingCheck(str_contains($cancelHtml,'Regularização concluída'),'Financeiro não mostra conclusão');file_put_contents($root.'/_deploy/match-cancel-complete-preview.html',$cancelHtml);
trackingCheck(!in_array($legacyEntry,array_column(financeTeamRefundablePayments($pdo),'id')),'Pagamento convertido em crédito permite segunda devolução em dinheiro');
echo "PASS: cancelamento independente, exclusão segura, CSRF, revisão sem dívida, estorno parcial/total/legado sem caixa duplicado, rollback, idempotência e comprovante tardio como crédito.\n";
