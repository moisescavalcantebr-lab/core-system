<?php
$teamAccountSelected=(int)($entry['account_id']??0);
$teamAccountLocked=!empty($entry['id'])&&($entry['status']??'')==='paid';
?>
<div class="c-form-group"><label>Caixa / conta</label><select name="account_id" class="c-input" <?= $teamAccountLocked?'disabled':'' ?>><?php foreach(financeTeamAccounts($pdo) as $account): ?><option value="<?= (int)$account['id'] ?>" <?= (int)$account['id']===$teamAccountSelected?'selected':'' ?>><?= htmlspecialchars($account['name']) ?></option><?php endforeach; ?></select>
<?php if($teamAccountLocked): ?><input type="hidden" name="account_id" value="<?= $teamAccountSelected ?>"><small>A conta do pagamento é preservada. Movimentações entre contas usam Transferências.</small><?php endif; ?></div>
