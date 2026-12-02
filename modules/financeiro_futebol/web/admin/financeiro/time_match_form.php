<?php
if(!defined('PROJECT_PATH')){http_response_code(404);exit;}
$matchChoices=financeTeamMatchChoices($pdo);$matchCategories=[];
foreach($pdo->query('SELECT id FROM finance_categories')->fetchAll(PDO::FETCH_COLUMN) as $categoryId)if(financeTeamMatchCategory($pdo,(int)$categoryId))$matchCategories[]=(string)$categoryId;
?>
<div data-team-match-fields>
 <div class="c-form-group" data-match-select-group hidden><label>Partida</label><select name="match_id" class="c-input" disabled><option value="">Selecione a partida</option><?php foreach($matchChoices as $game): ?><option value="<?= (int)$game['id'] ?>" <?= (int)$game['id']===(int)($prefillMatch??0)?'selected':'' ?>><?= htmlspecialchars(financeTeamMatchLabel($game)) ?></option><?php endforeach; ?></select><small>A contribuicao fica vinculada a esta partida. Pagamento e escalacao sao independentes.</small></div>
 <?php if(empty($matchEntryForm)): ?><div class="c-form-group"><label>WhatsApp para receber comprovantes</label><input type="tel" name="receipt_whatsapp" class="c-input" maxlength="30" placeholder="DDD + numero do responsavel"><small>Incluido no texto para copiar e colar. O comprovante nao confirma o recebimento.</small></div><?php endif; ?>
</div>
<style>[data-team-match-fields]{display:grid;gap:12px;min-width:0}[data-team-match-fields] .c-form-group{display:grid;gap:7px;min-width:0}[data-team-match-fields] .c-input{width:100%;box-sizing:border-box;min-width:0}[data-team-match-fields] small{font-size:11px;color:var(--text-secondary)}[data-team-match-fields] [hidden]{display:none}</style>
<script>
document.addEventListener('DOMContentLoaded',()=>{const ids=<?= json_encode($matchCategories,JSON_HEX_TAG) ?>;document.querySelectorAll('[data-team-match-fields]').forEach(root=>{if(root.dataset.ready)return;root.dataset.ready='1';const form=root.closest('form'),category=form?.querySelector('[name=category_id]'),group=root.querySelector('[data-match-select-group]'),select=group.querySelector('select');const sync=()=>{const show=ids.includes(category?.value);group.hidden=!show;select.disabled=!show;select.required=show;if(!show)select.value='';};form?.addEventListener('change',sync);sync();});});
</script>
