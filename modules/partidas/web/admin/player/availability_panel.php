<?php
if(!defined('PROJECT_PATH')){http_response_code(404);exit;}
require_once __DIR__.'/../partidas/availability_helpers.php';
$availabilityMatch=matchAvailabilityMatch($pdo,(int)$match['id']);
$availabilitySettings=matchAvailabilitySettings($pdo,(int)$match['id']);
$availabilityResponse=matchAvailabilityResponse($pdo,(int)$match['id'],(int)$player['id']);
$ownPayment=null;$availabilityFinancialLinked=false;
if(is_file(__DIR__.'/../financeiro/time_match_payment_helpers.php')){require_once __DIR__.'/../financeiro/helpers.php';if(financeTeamEnabled()){$ownPayment=financeTeamMatchPlayerPayment($pdo,(int)$match['id'],(int)$player['id']);$availabilityFinancialLinked=matchAvailabilityFinancialLinked($pdo,(int)$match['id'],(int)$player['id']);}}

?>
<div class="player-match-summary">
<?php if(!$availabilityFinancialLinked): ?><section class="player-card player-match-availability"><h2>Você vai ao jogo?</h2><p>Sua resposta: <strong><?= matchAvailabilityLabel($availabilityResponse['status']??null) ?></strong></p>
<?php if(matchAvailabilityOpen($availabilityMatch,$availabilitySettings)): ?><form method="post" action="<?= PROJECT_URL ?>/admin/player/partidas_confirm.php?id=<?= (int)$match['id'] ?>" class="player-actions"><?= csrf_field() ?><button class="c-btn-secondary" name="status" value="confirmed">Vou</button><button class="c-btn-secondary" name="status" value="declined">Não vou</button></form><p>Respostas até <?= !empty($availabilitySettings['deadline'])?playerAreaEscape(date('d/m/Y H:i',strtotime($availabilitySettings['deadline']))):'o horário ou início do jogo' ?>. A escalação é definida pelo admin.</p><?php else: ?><p>Confirmações indisponíveis no momento.</p><?php endif; ?>
<?php if(($availabilityResponse['source']??'')==='admin'): ?><p>Resposta registrada pela administração.</p><?php endif; ?></section><?php endif; ?>
<?php
if(is_file(__DIR__.'/../financeiro/time_match_payment_helpers.php')){
    require_once __DIR__.'/../financeiro/helpers.php';
    if(financeTeamEnabled()){
        $ownPayment??=financeTeamMatchPlayerPayment($pdo,(int)$match['id'],(int)$player['id']);
        $showPayment=($availabilityResponse['status']??'')==='confirmed'||$ownPayment['blocked'];
        if($showPayment):
        $available=max(0,financeTeamCreditBalance($pdo,(int)$player['id']));$canPay=$match['status']!=='canceled'&&$ownPayment['charge_id']>0&&$ownPayment['due']>0;
        ?>
        <section class="player-card player-match-payment"><h2>Pagamento desta partida</h2><p><strong><?= playerAreaEscape($ownPayment['label']) ?></strong></p>
        <div class="player-payment-values"><?php if($ownPayment['charge_id']): ?><span>Valor da partida <b><?= financeMoney($ownPayment['total']/100) ?></b></span><?php endif; ?><span>Crédito disponível <b><?= financeMoney($available/100) ?></b></span></div>
        <?php if($ownPayment['charge_id']): ?><p class="player-payment-remaining">Falta pagar <strong><?= financeMoney($ownPayment['due']/100) ?></strong></p><?php endif; ?>
        <?php $paymentConfirmed=$ownPayment['charge_id']&&financeTeamPlayerPaymentConfirmed($pdo,(int)$ownPayment['charge_id'],(int)$player['id']);if($canPay&&!$paymentConfirmed):require __DIR__.'/match_credit_form.php'; ?>
        <p class="player-payment-help">O que não for pago continua pendente no Meu financeiro.</p>
        <?php elseif($canPay): ?><p class="player-payment-help">Continue o pagamento da pendência no Meu financeiro.</p><?php endif; ?>
        <p><a class="c-btn-secondary" href="<?= PROJECT_URL ?>/admin/player/financeiro.php">Meu financeiro</a></p>
        <?php if($ownPayment['charge_id']):$proofQuery=$pdo->prepare('SELECT p.id,p.status,p.note,p.reason,p.receipt_path,p.entry_id,e.amount approved_amount,e.status approved_status FROM finance_team_payment_proofs p LEFT JOIN finance_entries e ON e.id=p.entry_id WHERE p.charge_id=? ORDER BY p.id DESC LIMIT 20');$proofQuery->execute([$ownPayment['charge_id']]);$paymentProofs=$proofQuery->fetchAll(PDO::FETCH_ASSOC);if($paymentProofs): ?><details class="player-payment-section"><summary>Comprovantes anteriores desta partida</summary><?php foreach($paymentProofs as$proof): ?>
        <article class="player-payment-proof"><strong><?= ['waiting'=>'Comprovante aguardando conferência','rejected'=>'Comprovante recusado','confirmed'=>'Depósito conferido'][$proof['status']] ?></strong><p><?= playerAreaEscape($proof['note']) ?></p><?php if($proof['approved_amount']!==null): ?><p>Valor conferido: <?= financeMoney((float)$proof['approved_amount']) ?><?= $proof['approved_status']==='canceled'?' · Recebimento cancelado; consulte o histórico':'' ?></p><?php endif; ?><?php if($proof['reason']): ?><p>Motivo: <?= playerAreaEscape($proof['reason']) ?></p><?php endif; ?><?php if($proof['receipt_path']): ?><a class="c-btn-secondary" href="<?= PROJECT_URL ?>/admin/player/partidas_receipt.php?id=<?= (int)$proof['id'] ?>" target="_blank" rel="noopener">Ver meu comprovante</a><?php endif; ?></article>
        <?php endforeach; ?></details><?php endif;endif; ?><p class="player-payment-help">Pagamento pendente não impede a escalação.</p></section>
        <style>.player-payment-values{display:grid;grid-template-columns:repeat(auto-fit,minmax(120px,1fr));gap:10px}.player-payment-values span{display:grid;gap:5px;padding:10px;border:1px solid var(--border-color);border-radius:6px;font-size:12px}.player-payment-values b,.player-payment-remaining strong{white-space:nowrap}.player-payment-remaining{display:flex;flex-wrap:wrap;gap:8px;align-items:baseline}.player-payment-remaining strong{font-size:20px}.player-match-payment .c-input{max-width:100%;width:100%;box-sizing:border-box}.player-payment-section,.player-payment-proof,.player-payment-credit{margin:14px 0;padding:12px;border:1px solid var(--border-color);border-radius:7px;min-width:0}.player-payment-section summary{cursor:pointer;font-weight:600}.player-match-payment .player-payment-credit{display:grid;gap:12px}.player-payment-credit label{display:flex;gap:8px;align-items:start;overflow-wrap:anywhere}.player-payment-credit input[type=checkbox]{flex-shrink:0;width:18px;height:18px}.player-payment-section p,.player-payment-proof p,.player-match-payment .player-payment-help,.player-payment-credit p{font-size:12px;line-height:1.5;overflow-wrap:anywhere}.player-payment-credit p{margin:0}.player-match-payment .player-payment-choice{display:grid;gap:8px}.player-payment-credit h3{margin:0}.player-area .player-match-payment .c-btn-secondary{min-height:44px;box-sizing:border-box;max-width:100%;white-space:normal;text-align:center}@media(max-width:700px){.player-match-payment .c-btn-secondary{display:flex;align-items:center;justify-content:center;width:100%}}</style>
        <?php endif;
    }
}

?>
</div>
<style>
.player-area .player-match-summary{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,320px),1fr));gap:14px;align-items:start;min-width:0}
.player-area .player-match-summary>.player-card{margin:0;padding:14px;min-width:0}
.player-area .player-match-summary h2{font-size:16px;margin:0 0 10px}
.player-area .player-match-summary p{margin:7px 0;font-size:12px;line-height:1.5}
.player-area .player-match-summary .player-actions{gap:8px}
.player-area .player-match-summary .player-actions .c-btn-secondary{flex:0 1 auto;min-width:90px;min-height:44px;padding:8px 12px}
.player-area .player-match-summary .player-payment-values{grid-template-columns:repeat(2,minmax(0,1fr));gap:8px}
.player-area .player-match-summary .player-payment-values span{padding:8px;font-size:11px;gap:4px}
.player-area .player-match-summary .player-payment-values b{font-size:14px}
.player-area .player-match-summary .player-payment-remaining{margin:10px 0}
.player-area .player-match-summary .player-payment-remaining strong{font-size:18px}
.player-area .player-match-summary .player-payment-credit{gap:8px;margin:10px 0;padding:10px}
.player-area .player-match-summary .player-payment-credit h3{font-size:14px;margin:0}
.player-area .player-match-summary .player-payment-credit label{font-size:12px;line-height:1.5}
.player-area .player-match-summary .player-payment-credit p{margin:0}
.player-area .player-match-summary .c-btn-secondary{min-height:44px;padding:8px 12px}
.player-area .player-match-summary select.c-input{min-height:44px}
@media(max-width:740px){.player-area .player-match-summary{grid-template-columns:minmax(0,1fr);gap:12px}}
</style>
