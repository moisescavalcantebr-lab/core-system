<?php
declare(strict_types=1);
ini_set('display_errors', 1);
error_reporting(E_ALL);

require __DIR__ . '/../../../app/bootstrap/project_bootstrap.php';
require __DIR__ . '/lineup_helpers.php';
require __DIR__ . '/plan_fallback.php';

requireProjectAdmin();
matchLineupEnsureSchema($pdo);

$competitionId = (int)($_GET['competition_id'] ?? 0);
$competition = null;

if ($competitionId > 0) {
    $stmt = $pdo->prepare("SELECT * FROM competitions WHERE id = ? LIMIT 1");
    $stmt->execute([$competitionId]);
    $competition = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($competition && in_array($competition['status'] ?? '', ['finished', 'canceled'], true)) {
        flash('error', 'Esta competicao esta finalizada ou cancelada e nao permite novas partidas.');
        redirect(PROJECT_URL . '/admin/competicoes/view.php?id=' . (int)$competition['id']);
    }
}

if(!$competition){flash('error','Escolha a competicao para agendar a partida.');redirect(PROJECT_URL.'/admin/competicoes/index.php');}
if(matchAgendaFree()&&!matchAgendaFriendly(['context'=>$competition['context']??'','type'=>$competition['type']??''])){flash('error','No Gratis, agende apenas em Amistoso.');redirect(PROJECT_URL.'/admin/competicoes/index.php');}
$teamName = 'Meu Time';
try {
    $teamName = (string)($pdo->query("SELECT name FROM team_profile WHERE id = 1 LIMIT 1")->fetchColumn() ?: $teamName);
} catch (Throwable $e) {
    $teamName = 'Meu Time';
}

$competitionContext = (string)($competition['context'] ?? 'external');
$competitionType = (string)($competition['type'] ?? '');
$isFriendlyMatch = $competitionContext === 'external' && $competitionType === 'friendly';
$isChampionshipMatch = $competitionContext === 'external' && $competitionType === 'championship';
$participantAValue = $competitionContext === 'internal' ? 'Time 1' : $teamName;
$participantBValue = $competitionContext === 'internal' ? 'Time 2' : 'Time adversário';
if ($competitionContext === 'internal' && $competitionType === 'training') {
    $ownTeam = matchLineupOwnTeam($pdo);
    if (!teamSecondFormationAllowed() || (int)($ownTeam['formations_count'] ?? 1) !== 2) {
        flash('error', 'Ative os dois times em Meu Time para criar um treino.');
        redirect(PROJECT_URL . '/admin/competicoes/view.php?id=' . $competitionId);
    }
    $participantAValue = teamFormationName($ownTeam, 'time_1');
    $participantBValue = teamFormationName($ownTeam, 'time_2');
}
$financeEnabled = projectPlanAllows('finance_enabled', true);
$managedSchedule=matchAgendaApplies($competition);
$liveEnabled = !$managedSchedule&&projectPlanAllows('live_match_enabled', false);

$title = 'Criar Partida';

ob_start();
?>

<div class="c-page">
    <div class="c-page-header">
        <div>
            <h1 class="c-page-title">Agendar partida</h1>
            <p class="c-page-subtitle"><?= $competition ? htmlspecialchars((string)$competition['name']) : 'Partida avulsa' ?></p>
        </div>

        <a href="<?= $competition ? PROJECT_URL . '/admin/competicoes/view.php?id=' . (int)$competition['id'] : PROJECT_URL . '/admin/partidas/index.php' ?>" class="c-btn-secondary">
            Voltar
        </a>
    </div>

    <div class="c-page-content">
        <?php flash_show(); ?>


        <form action="<?= PROJECT_URL ?>/admin/partidas/store.php" method="POST" class="football-form football-match-form">
            <?= csrf_field(); ?>
            <input type="hidden" name="competition_id" value="<?= (int)$competitionId ?>">

            <section class="c-card football-form-section">
            <header class="football-form-section-title"><h2>Confronto</h2><p>Confira os times que vão disputar a partida.</p></header>

            <div class="c-form-grid">
                <div class="c-form-group">
                    <label><?= $competitionContext === 'internal' ? 'Time 1' : 'Meu Time' ?></label>
                    <input type="text" name="participant_a" class="c-input" value="<?= htmlspecialchars($participantAValue) ?>" readonly required>
                </div>

                <div class="c-form-group">
                    <label><?= $competitionContext === 'internal' ? 'Time 2' : 'Adversário' ?></label>
                    <input type="text" name="participant_b" class="c-input" value="<?= htmlspecialchars($participantBValue) ?>" required>
                </div>

                <?php if (!$isFriendlyMatch): ?>
                    <div class="c-form-group">
                        <label>Rodada/Fase</label>
                        <input type="text" name="round_name" class="c-input">
                    </div>
                <?php else: ?>
                    <input type="hidden" name="round_name" value="">
                <?php endif; ?>
            </div>

            <?php if($managedSchedule): ?><p class="football-match-note">Depois de agendar, abra Partidas para preparar a escalação a partir do Time 1 de Meu Time.</p><?php endif; ?>
            </section>

            <section class="c-card football-form-section">
            <header class="football-form-section-title"><h2>Agendamento</h2><p>Defina quando e onde o jogo vai acontecer.</p></header>
            <div class="c-form-grid">
                <div class="c-form-group">
                    <label>Data e hora</label>
                    <input type="datetime-local" name="match_date" aria-describedby="matchScheduleRule" class="c-input" required>
                </div>

                <div class="c-form-group">
                    <label>Local</label>
                    <input type="text" name="venue" class="c-input">
                </div>

                <div class="c-form-group">
                    <label>Status</label>
                    <select name="status" class="c-input">
                        <option value="scheduled">Agendada</option>
                        <?php if ($liveEnabled): ?>
                            <option value="live">Em andamento</option>
                        <?php endif; ?>
                        <?php if(!$managedSchedule): ?><option value="finished">Finalizada</option>
                        <option value="canceled">Cancelada</option><?php endif; ?>
                    </select>
                </div>
            </div>

            <?php if($managedSchedule): ?><input type="hidden" name="lineup_mode" value="team_roster"><?php else: ?>
            <div class="c-form-group">
                <label>Modo de escalação</label>
                <?php if ($isFriendlyMatch): ?>
                <input type="hidden" name="lineup_mode" value="team_roster">
                <input type="text" class="c-input" value="Meu Time principal" readonly>
                <?php else: ?>
                <select name="lineup_mode" class="c-input">
                    <?php if ($competitionContext === 'internal'): ?>
                        <option value="automatic">Automático</option>
                    <?php elseif ($isFriendlyMatch || $isChampionshipMatch): ?>
                        <option value="team_roster">Meu Time</option>
                    <?php else: ?>
                        <option value="team_roster">Meu Time</option>
                        <option value="arrival_order">Ordem de confirmação</option>
                    <?php endif; ?>
                </select>
                <?php endif; ?>
            </div>

            <?php endif; ?>
            <?php if ($isFriendlyMatch): ?>
                <input type="hidden" name="match_fee" value="0">
            <?php else: ?>
                <div class="c-form-group">
                    <label>Valor da partida</label>
                    <?php if ($financeEnabled): ?>
                        <input type="number" name="match_fee" class="c-input" min="0" step="0.01" value="0.00">
                        <small>Use 0 para partida grátis.</small>
                    <?php else: ?>
                        <input type="hidden" name="match_fee" value="0">
                        <input type="text" class="c-input" value="Grátis" disabled>
                        <small>Financeiro disponivel a partir do Plano Start.</small>
                    <?php endif; ?>
                </div>
            <?php endif; ?>

            </section>

            <section class="c-card football-form-section football-match-notes">
            <header class="football-form-section-title"><h2>Observações</h2><p>Detalhes adicionais para organizar a partida.</p></header>
            <div class="c-form-group">
                <label>Observações</label>
                <textarea name="notes" class="c-input" rows="3"></textarea>
            </div>

            </section>

            <footer class="football-form-actions">
                <a class="c-btn-secondary" href="<?= PROJECT_URL ?>/admin/competicoes/view.php?id=<?= (int)$competitionId ?>">Cancelar</a>
                <button type="submit" class="c-btn-secondary football-form-save">Criar Partida</button>
            </footer>
        <p id="matchScheduleRule" class="c-page-subtitle">Mantenha 2 horas entre os inicios agendados. A duracao real da partida e livre.</p></form>
    </div>
</div>

<style>
.football-form.football-match-form{padding:0;background:transparent;border:0;gap:16px}
.football-match-form .football-match-note{font-size:12px;line-height:1.5;color:var(--text-secondary);margin:0}
@media(min-width:1000px){.football-form.football-match-form{grid-template-columns:repeat(2,minmax(0,1fr));align-items:start}.football-match-form .football-match-notes,.football-match-form>.football-form-actions{grid-column:1/-1}}
</style>
<?php
$content = ob_get_clean();
require APP_PATH . '/views/layout_admin.php';
