<?php
declare(strict_types=1);
require __DIR__.'/../../../app/bootstrap/project_bootstrap.php';
require __DIR__.'/helpers.php';
requireProjectRole(['ADMIN','FINANCE']);
if(!financeTeamEnabled()){http_response_code(404);exit;}
financeEnsureEntryMetaSchema($pdo);
if((int)($_GET['transfer_id']??0)>0){require __DIR__.'/time_credit_transfer_history.php';exit;}
if((int)($_GET['credit_id']??0)>0){require __DIR__.'/time_credit_history.php';exit;}
$playerId=max(0,(int)($_GET['player_id']??0));$entryId=max(0,(int)($_GET['entry_id']??0));
$players=financeTeamPlayers($pdo,true);$where='EXISTS(SELECT 1 FROM finance_team_history h WHERE h.entry_id=e.id)';$params=[];
if($playerId){$where.=" AND ((e.party_module='jogadores' AND e.party_id=?) OR EXISTS(SELECT 1 FROM finance_team_charge_payments cp JOIN finance_team_charges c ON c.id=cp.charge_id WHERE cp.entry_id=e.id AND c.beneficiary_player_id=?))";$params[]=$playerId;$params[]=$playerId;}
if($entryId){$where.=' AND e.id=?';$params[]=$entryId;}
$stmt=$pdo->prepare('SELECT e.*,u.name AS actor_name,(SELECT cp.charge_id FROM finance_team_charge_payments cp WHERE cp.entry_id=e.id) AS charge_id,(SELECT c.beneficiary_name FROM finance_team_charge_payments cp JOIN finance_team_charges c ON c.id=cp.charge_id WHERE cp.entry_id=e.id) AS beneficiary_name FROM finance_entries e LEFT JOIN project_users u ON u.id=e.created_by_user_id WHERE '.$where.' ORDER BY e.id DESC LIMIT 100');$stmt->execute($params);$entries=$stmt->fetchAll(PDO::FETCH_ASSOC);
$summaryStmt=$pdo->prepare("SELECT COALESCE(SUM(CASE WHEN e.status='paid' AND e.type='income' THEN e.amount ELSE 0 END),0) AS received,COALESCE(SUM(CASE WHEN e.status='paid' AND e.type='expense' THEN e.amount ELSE 0 END),0) AS paid,COALESCE(SUM(CASE WHEN e.status='pending' AND e.type='income' THEN e.amount ELSE 0 END),0) AS pending FROM finance_entries e WHERE $where");$summaryStmt->execute($params);$summary=$summaryStmt->fetch(PDO::FETCH_ASSOC);
$title='Historico por jogador';ob_start();
if(!$entryId)$summary['pending']=(float)$summary['pending']+(float)financeTeamOutstanding($pdo,$playerId?:null);
?>
<div class="c-page">
<?php financeRenderNavigation($pdo, 'time_elenco.php'); ?>
 <div class="c-page-header"><h1 class="c-page-title">Historico por jogador</h1><div class="c-page-actions"><a class="c-btn-secondary" href="<?= PROJECT_URL ?>/admin/financeiro/time_caixas.php">Transferencias entre jogadores</a><a class="c-btn-secondary" href="<?= PROJECT_URL ?>/admin/financeiro/time_creditos.php">Creditos dos jogadores</a><a class="c-btn-secondary" href="<?= PROJECT_URL ?>/admin/financeiro/time_cobrancas.php">Cobrancas do elenco</a><a class="c-btn-secondary" href="<?= PROJECT_URL ?>/admin/financeiro/create.php">Novo lancamento</a><a class="c-btn-secondary" href="<?= PROJECT_URL ?>/admin/financeiro/lancamentos.php">Todos os lancamentos</a></div></div>
 <div class="c-page-content">
  <form method="get" class="c-card finance-player-filter"><label for="teamPlayerFilter">Historico por jogador</label><select id="teamPlayerFilter" name="player_id" class="c-input"><option value="">Todas as identificacoes</option><?php foreach($players as$player): ?><option value="<?= (int)$player['id'] ?>" <?= $playerId===(int)$player['id']?'selected':'' ?>><?= htmlspecialchars($player['name']) ?><?= $player['status']==='archived'?' (cadastro encerrado)':($player['status']!=='active'?' (inativo)':'') ?></option><?php endforeach; ?></select><button class="c-btn-secondary">Filtrar</button></form>
  <?php if($playerId): ?><p class="c-muted">Movimentacoes em que o jogador e pagador ou beneficiario. As cobrancas em aberto pertencem ao jogador selecionado.</p><?php endif; ?>
  <?php if ($playerId || $entryId): ?>
  <div class="c-card">Recebido: <strong><?= financeMoney((float)$summary['received']) ?></strong> · Pago: <strong><?= financeMoney((float)$summary['paid']) ?></strong> · A receber: <strong><?= financeMoney((float)$summary['pending']) ?></strong><p class="c-muted">Movimentacoes registradas com as novas regras. Registros anteriores continuam em Todos os lancamentos.</p></div>
  <?php else: ?><p class="c-muted">Consulta das movimentacoes identificadas pelo addon. O saldo completo e os registros anteriores ficam na Visao geral e em Lancamentos.</p><?php endif; ?>
  <?php if(!$entries): ?><div class="c-card">Nenhum lancamento encontrado.</div><?php endif; ?>
  <?php foreach($entries as$entry): ?>
   <article class="c-card">
    <h3><?= htmlspecialchars($entry['title']) ?></h3>
    <p><?= $entry['type']==='income'?'De':'Para' ?>: <strong><?= htmlspecialchars((string)$entry['party_name']) ?></strong> · <?= financeMoney((float)$entry['amount']) ?> · <?= financeStatusLabel($entry['status']) ?></p>
    <?php if(!empty($entry['receipt_path'])): ?><p><a href="<?= PROJECT_URL ?>/<?= htmlspecialchars($entry['receipt_path']) ?>" target="_blank" rel="noopener noreferrer">Ver comprovante</a></p><?php endif; ?>
    <?php if($entryId): $returned=financeTeamPaymentRefunded($pdo,(int)$entry['id']);$refunds=$pdo->prepare('SELECT r.*,e.status,e.title FROM finance_team_payment_refunds r JOIN finance_entries e ON e.id=r.refund_entry_id WHERE r.original_entry_id=? ORDER BY r.id');$refunds->execute([$entry['id']]); ?>
     <?php if($returned>0): ?><p>Devolvido: <strong><?= financeMoney($returned/100) ?></strong> · Disponivel para devolucao: <strong><?= financeMoney((financeTeamCents($entry['amount'])-$returned)/100) ?></strong>. Corrija as devolucoes antes de editar ou cancelar este recebimento.</p><?php endif; ?>
     <?php foreach($refunds->fetchAll(PDO::FETCH_ASSOC) as $refund): ?><p><a href="<?= PROJECT_URL ?>/admin/financeiro/time_elenco.php?entry_id=<?= (int)$refund['refund_entry_id'] ?>"><?= htmlspecialchars($refund['title']) ?></a> · <?= financeMoney((float)$refund['amount']) ?> · <?= financeStatusLabel($refund['status']) ?></p><?php endforeach; ?>
     <?php $origin=$pdo->prepare('SELECT original_entry_id FROM finance_team_payment_refunds WHERE refund_entry_id=?');$origin->execute([$entry['id']]);if($originId=(int)$origin->fetchColumn()): ?><p><a href="<?= PROJECT_URL ?>/admin/financeiro/time_elenco.php?entry_id=<?= $originId ?>">Ver pagamento original</a></p><?php endif; ?>
    <?php endif; ?>
    <?php if($entry['source']==='team_credit_withdrawal'): $w=$pdo->prepare('SELECT id FROM finance_team_withdrawals WHERE entry_id=?');$w->execute([$entry['id']]);if($withdrawalId=(int)$w->fetchColumn()): ?><p><a class="c-btn-secondary" href="<?= PROJECT_URL ?>/admin/financeiro/time_saques.php?id=<?= $withdrawalId ?>">Solicitacao de saque e comprovante</a></p><?php endif; endif; ?>
    <?php $activity=financeTeamActivity($pdo,'entry',(int)$entry['id']);if(!empty($activity['match_id'])||!empty($activity['match_label'])): ?><p><strong>Partida vinculada:</strong> <?= htmlspecialchars($activity['match_label']) ?><?= !empty($activity['archived_origin'])?' · registro esportivo excluído':'' ?></p><?php endif; ?>
    <?php if($entry['charge_id']): ?><p>Quitacao da cobranca de <strong><?= htmlspecialchars($entry['beneficiary_name']) ?></strong> · <a href="<?= PROJECT_URL ?>/admin/financeiro/time_cobrancas.php?charge_id=<?= (int)$entry['charge_id'] ?>">Ver cobranca</a></p><?php endif; ?>
    <p>Previsto: <?= htmlspecialchars($entry['due_date']??'—') ?> · Confirmado: <?= htmlspecialchars($entry['paid_at']??'—') ?> · Registrado por: <?= htmlspecialchars($entry['actor_name']??('Responsavel #'.$entry['created_by_user_id'])) ?></p>
    <?php if(!$entryId): ?><a class="c-btn-secondary" href="<?= PROJECT_URL ?>/admin/financeiro/time_elenco.php?entry_id=<?= (int)$entry['id'] ?>">Historico</a><?php endif; ?>
    <?php if($entryId): ?>
     <?php $history=$pdo->prepare('SELECT h.*,u.name AS actor_name FROM finance_team_history h LEFT JOIN project_users u ON u.id=h.actor_user_id WHERE h.entry_id=? ORDER BY h.id');$history->execute([$entry['id']]); ?>
     <?php $historyCategories=array_column($pdo->query('SELECT id,name FROM finance_categories')->fetchAll(PDO::FETCH_ASSOC),'name','id');$historyAccounts=array_column(financeTeamAccounts($pdo),'name','id'); ?>
     <ul class="finance-entry-history"><?php foreach($history->fetchAll(PDO::FETCH_ASSOC) as $event):
        $snapshot=json_decode($event['after_json'],true)?:[];
        $previous=json_decode($event['before_json']??'',true)?:[];
        $labels=['type'=>'Operação','title'=>'Finalidade','amount'=>'Valor','party_name'=>'Pagador / destinatário','due_date'=>'Data prevista','paid_at'=>'Data do pagamento','status'=>'Status','description'=>'Descrição','category_id'=>'Categoria','payment_method'=>'Forma de pagamento','_tags'=>'Marcadores','_account_id'=>'Conta','_refunded_amount'=>'Valor devolvido'];
        $format=static function($key,$value)use($historyCategories,$historyAccounts){if(is_array($value))return implode(', ',$value)?:'Nenhum';if($key==='category_id'&&$value)return $historyCategories[$value]??'Categoria removida';if($key==='_account_id')return $historyAccounts[$value]??'Conta indisponivel';if($value===null||$value==='')return 'Não informado';if(in_array($key,['amount','_refunded_amount'],true))return financeMoney((float)$value);if($key==='type')return $value==='income'?'Entrada':'Saída';if($key==='status')return financeStatusLabel($value);if($key==='payment_method')return financePaymentMethodLabel($value);return (string)$value;};
     ?><li><p><?= htmlspecialchars($event['created_at']) ?> · <?= htmlspecialchars(['created'=>'Registrado','updated'=>'Atualizado','confirmed'=>'Confirmado','canceled'=>'Cancelado','corrected'=>'Corrigido','categorized'=>'Categoria definida','refunded'=>'Devolucao registrada','refund_canceled'=>'Devolucao cancelada'][$event['action']]??$event['action']) ?> · <?= htmlspecialchars($event['actor_name']??((int)$event['actor_user_id']===0?'Sistema':('Responsavel #'.$event['actor_user_id']))) ?> · <?= financeMoney((float)($snapshot['amount']??0)) ?> · <?= htmlspecialchars((string)($snapshot['party_name']??'')) ?></p>
     <?php if($event['reason']): ?><p><strong>Motivo:</strong> <?= htmlspecialchars($event['reason']) ?></p><?php endif; ?>
     <?php if($previous): ?><details><summary>Antes e depois</summary><dl><?php foreach($labels as $key=>$label): if(str_starts_with($key,'_')&&!array_key_exists($key,$previous))continue;if(($previous[$key]??null)===($snapshot[$key]??null))continue; ?><div><dt><?= htmlspecialchars($label) ?></dt><dd><?= htmlspecialchars($format($key,$previous[$key]??null)) ?> → <?= htmlspecialchars($format($key,$snapshot[$key]??null)) ?></dd></div><?php endforeach; ?></dl></details><?php endif; ?></li><?php endforeach; ?></ul>
     <style>.finance-entry-history p,.finance-entry-history dd{overflow-wrap:anywhere}.finance-entry-history li{margin:12px 0}.finance-entry-history dd{margin:4px 0 10px}.finance-history-actions{display:flex;align-items:center;gap:8px;flex-wrap:wrap;margin-top:10px}</style>
     <?php if($entry['status']!=='canceled'&&financeTeamPaymentRefunded($pdo,(int)$entry['id'])===0&&!in_array($entry['source'],['balance_deposit','balance_usage','wallet_payment','team_credit_withdrawal'],true)): ?>
      <form method="post" action="<?= PROJECT_URL ?>/admin/financeiro/time_cancel.php" onsubmit="return confirm('Cancelar este lancamento e ajustar o saldo? O historico sera preservado.');">
       <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$entry['id'] ?>"><label for="financeCancelReason">Motivo do cancelamento</label><input id="financeCancelReason" class="c-input" name="reason" required maxlength="500">
       <div class="finance-history-actions"><button type="submit" class="c-btn-secondary">Cancelar</button><?php if(financeTeamCanEdit($pdo,$entry)): ?><a class="c-btn-secondary" href="<?= PROJECT_URL ?>/admin/financeiro/edit.php?id=<?= (int)$entry['id'] ?>">Editar</a><?php endif; ?></div>
      </form>
     <?php endif; ?>
    <?php endif; ?>
   </article>
  <?php endforeach; ?>
  <?php if(count($entries)===100): ?><p>Mostrando os 100 lancamentos mais recentes. Use o filtro por jogador.</p><?php endif; ?>
 </div>
</div>
<?php $content=ob_get_clean();require APP_PATH.'/views/layout_admin.php';
