<?php
if(!defined('PROJECT_PATH')){http_response_code(404);exit;}
require_once __DIR__.'/contribution_helpers.php';
if(matchContributionRuntime($pdo)):
    $contributionCurrent=isset($match['id'])?financeTeamMatchContribution($pdo,(int)$match['id']):null;
    $contributionLocked=false;
    if(isset($match['id'])){$q=$pdo->prepare("SELECT 1 FROM finance_team_activity_links WHERE match_id=? AND target_kind IN ('charge','entry') LIMIT 1");$q->execute([$match['id']]);$contributionLocked=(bool)$q->fetchColumn();}
    $contributionPix=$contributionCurrent['pix_key']??financeSetting($pdo,'pix_key');$contributionHolder=$contributionCurrent['pix_holder']??financeSetting($pdo,'pix_receiver_name');
?>
<section class="c-card football-form-section match-contribution-fields" data-contribution-form>
<header class="football-form-section-title"><h2>Contribuição da partida</h2><p>Defina o valor por jogador. Confirmar “Vou” gera a cobrança no Financeiro; o pagamento não impede escalar. Se já houver jogadores confirmados sem cobrança, salvar o valor também gera as contribuições deles.</p></header>
<?php if($contributionLocked): ?><p>As cobranças desta partida já foram criadas. Valor e Pix ficam preservados. Acompanhe ou corrija os registros pelo Financeiro.</p><p>Valor configurado: <strong><?= $contributionCurrent?financeMoney((float)$contributionCurrent['amount']):'Cobranças já vinculadas' ?></strong></p>
<?php else: ?><label>Forma de contribuição<select class="c-input" name="contribution_mode"><option value="none" <?= !$contributionCurrent||(float)$contributionCurrent['amount']===0.0?'selected':'' ?>>Sem contribuição</option><option value="fixed" <?= $contributionCurrent&&(float)$contributionCurrent['amount']>0?'selected':'' ?>>Valor fixo por jogador</option></select></label><label data-contribution-value>Valor por jogador<input class="c-input" name="contribution_amount" type="number" min="0.01" max="9999999999.99" step="0.01" value="<?= htmlspecialchars($contributionCurrent['amount']??'') ?>"></label><?php endif; ?>
<p>Pix do time: <strong><?= htmlspecialchars($contributionPix?:'Não configurado') ?></strong><br>Titular: <?= htmlspecialchars($contributionHolder?:'Não configurado') ?></p><p><a class="c-btn-secondary" href="<?= PROJECT_URL ?>/admin/financeiro/settings.php">Configurar Pix no Financeiro</a></p>
</section><style>.match-contribution-fields{display:grid;gap:12px;min-width:0}.match-contribution-fields p{font-size:12px;line-height:1.6;overflow-wrap:anywhere}.match-contribution-fields label{display:grid;gap:7px}.match-contribution-fields .c-input{max-width:100%;box-sizing:border-box}.match-contribution-fields [hidden]{display:none!important}</style>
<script>document.querySelectorAll('[data-contribution-form]').forEach(root=>{const mode=root.querySelector('[name=contribution_mode]'),row=root.querySelector('[data-contribution-value]');if(!mode||!row)return;const input=row.querySelector('input'),sync=()=>{row.hidden=mode.value!=='fixed';input.disabled=row.hidden;input.required=!row.hidden;};mode.addEventListener('change',sync);sync();});</script>
<?php endif; ?>
