<?php if(!isset($game)||!friendlyEventsEnabled($game))return; ?>
<section class="friendly-player-action"><h2>Registrar por jogador</h2><button type="button" id="friendlyPlayerDismiss" aria-label="Limpar seleção do jogador">×</button><p id="friendlySelectedPlayer" aria-live="polite">Selecione um jogador no campo ou entre os reservas.</p><div class="friendly-event-buttons">
<button type="button" data-live-event="goal" disabled>Gol</button>
<?php if(friendlyCardsEnabled($game)): ?><button type="button" data-live-event="yellow_card" data-card-disabled="<?= friendlyCardsEnabled($game)?'0':'1' ?>" disabled>Cartão amarelo</button>
<button type="button" data-live-event="red_card" data-card-disabled="<?= friendlyCardsEnabled($game)?'0':'1' ?>" disabled>Cartão vermelho</button><?php endif; ?></div><small id="friendlyPlayerMessage" role="status" aria-live="polite"></small><a id="friendlyPlayerReload" href="<?= PROJECT_URL ?>/admin/partidas/index.php" hidden>Reabrir partida para conferir</a>
<p><?= matchAgendaTraining($game)?'O registro identifica o jogador e atualiza o total do time em que ele está escalado.':'O registro atualiza o total do Meu Time e identifica o jogador.' ?></p></section>
