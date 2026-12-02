<?php
declare(strict_types=1);
ini_set('display_errors', 1);
error_reporting(E_ALL);

require __DIR__ . '/../../../app/bootstrap/project_bootstrap.php';
require __DIR__ . '/plan_fallback.php';
require __DIR__ . '/competition_helpers.php';

$classificationFieldsPath = __DIR__ . '/../classificacao/fields.php';
$classificationEnabled = is_file(PROJECT_PATH . '/modules/classificacao/module.json')
    && is_file($classificationFieldsPath);

if ($classificationEnabled) {
    require_once $classificationFieldsPath;
}

requireProjectAdmin();
require_once __DIR__.'/../partidas/lineup_helpers.php';
matchLineupEnsureSchema($pdo);
competitionEnsureTrackingSchema($pdo);

$friendlyCardsEnabled = function_exists('getSetting')
    ? getSetting('friendly_cards_enabled', '1') !== '0'
    : true;

$id = (int)($_GET['id'] ?? 0);

$stmt = $pdo->prepare("SELECT * FROM competitions WHERE id = ? LIMIT 1");
$stmt->execute([$id]);
$competition = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$competition) {
    http_response_code(404);
    exit('Competicao nao encontrada.');
}

$stmt = $pdo->prepare("
    SELECT *
    FROM matches
    WHERE competition_id = ?
    ORDER BY COALESCE(match_date, created_at) ASC
");
$stmt->execute([$id]);
$matches = $stmt->fetchAll(PDO::FETCH_ASSOC);

$classification = null;
$classificationRows = [];
$classificationLeader = null;
try {
    if (!$classificationEnabled) {
        throw new RuntimeException('Classificacao nao instalada.');
    }

    $stmt = $pdo->prepare("SELECT * FROM classification_tables WHERE competition_id = ? ORDER BY id DESC LIMIT 1");
    $stmt->execute([$id]);
    $classification = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;

    if (($competition['context'] ?? '') === 'internal') {
        classificationRebuildInternalCompetition($pdo, $id);

        if ($classification) {
            $stmt = $pdo->prepare("SELECT * FROM classification_rows WHERE table_id = ? ORDER BY id ASC");
            $stmt->execute([(int)$classification['id']]);
            $classificationRows = $stmt->fetchAll(PDO::FETCH_ASSOC);

            if (!empty($classificationRows)) {
                $classificationLeader = json_decode((string)($classificationRows[0]['data_json'] ?? '[]'), true) ?: null;
            }
        }
    }
} catch (Throwable $e) {
    $classification = null;
    $classificationRows = [];
    $classificationLeader = null;
}

$wins = 0;
$losses = 0;
$draws = 0;
$initialPoints=(($competition['context']??'')==='external'&&($competition['type']??'')==='championship')?(int)($competition['initial_points']??0):0;
$points = $initialPoints;
$goalsFor = 0;
$goalsAgainst = 0;

foreach ($matches as $match) {
    if (($match['status'] ?? '') !== 'finished' || $match['score_a'] === null || $match['score_b'] === null) {
        continue;
    }

    $scoreA = (int)$match['score_a'];
    $scoreB = (int)$match['score_b'];

    $goalsFor += $scoreA;
    $goalsAgainst += $scoreB;

    if ($scoreA > $scoreB) {
        $wins++;
        $points += 3;
    } elseif ($scoreA < $scoreB) {
        $losses++;
    } else {
        $draws++;
        $points++;
    }
}

$goalBalance = $goalsFor - $goalsAgainst;
$yellowCards = 0;
$redCards = 0;
$finishedMatches = 0;
foreach ($matches as $match) {
    if (($match['status'] ?? '') === 'finished') {
        $finishedMatches++;
        $yellowCards += (int)($match['yellow_cards_a'] ?? 0) + ((($competition['context']??'')==='external'&&($competition['type']??'')==='championship')?0:(int)($match['yellow_cards_b']??0));
        $redCards += (int)($match['red_cards_a'] ?? 0) + ((($competition['context']??'')==='external'&&($competition['type']??'')==='championship')?0:(int)($match['red_cards_b']??0));
    }
}

function competitionRelatedCount(PDO $pdo, int $competitionId): int
{
    $total = 0;

    foreach (['competition_participants', 'statistic_records', 'matches'] as $table) {
        try {
            $stmt = $pdo->prepare("SELECT COUNT(*) FROM {$table} WHERE competition_id = ?");
            $stmt->execute([$competitionId]);
            $total += (int)$stmt->fetchColumn();
        } catch (Throwable $e) {
            continue;
        }
    }

    return $total;
}

$isClosed = in_array($competition['status'] ?? '', ['finished', 'canceled'], true);
$isFriendlyExternal = ($competition['context'] ?? '') === 'external' && ($competition['type'] ?? '') === 'friendly';
$isChampionshipExternal = ($competition['context'] ?? '') === 'external' && ($competition['type'] ?? '') === 'championship';
$isTraining = ($competition['context']??'')==='internal'&&($competition['type']??'')==='training';
$showCardsMetric = !($isFriendlyExternal&&matchAgendaFree()) && (!$isFriendlyExternal || $friendlyCardsEnabled);
if($isChampionshipExternal){$showCardsMetric=competitionCardsEnabled($competition);$archivePolicy=json_decode($competition['closed_snapshot']??'null',true)?:[];if($competition['status']==='finished'&&array_key_exists('cards_enabled',$archivePolicy))$showCardsMetric=(bool)$archivePolicy['cards_enabled'];}
$hasLiveMatch = false;
try {
    $hasLiveMatch = (int)$pdo->query("SELECT COUNT(*) FROM matches WHERE status = 'live'")->fetchColumn() > 0;
} catch (Throwable $e) {
    $hasLiveMatch = false;
}
$scheduledMatchesCount = 0;
$scheduledMatches = [];
$reviewMatches = [];
$finishedMatchesList = [];
foreach ($matches as $match) {
    if(($match['status']??'')==='review')$reviewMatches[]=$match;
    if (($match['status'] ?? '') === 'scheduled') {
        $scheduledMatchesCount++;
        if(($isFriendlyExternal||$isChampionshipExternal||$isTraining)&&matchAgendaReview($match))$reviewMatches[]=$match;else $scheduledMatches[] = $match;
    }

    if (($match['status'] ?? '') === 'finished') {
        $finishedMatchesList[] = $match;
    }
}
$nextScheduledMatch = $scheduledMatches[0] ?? null;
$upcomingMatches = $scheduledMatches;
$scheduledMatchLimit = matchAgendaScheduleLimit();
$canCreateMatch = !$isClosed && (!$scheduledMatchLimit||$scheduledMatchesCount < $scheduledMatchLimit);
if (($competition['context'] ?? '') === 'internal' && !competitionTrainingAvailable($pdo)) {
    $canCreateMatch = false;
}

$contextLabels = ['external' => 'Externa', 'internal' => 'Interna'];
$typeLabels = [
    'championship' => 'Campeonato',
    'cup' => 'Copa',
    'league' => 'Liga',
    'tournament' => 'Torneio',
    'friendly' => 'Amistoso',
    'training' => 'Treino',
    'challenge' => 'Desafio',
    'ranking' => 'Ranking',
    'other' => 'Outro',
];
$statusLabels = [
    'active' => 'Ativa',
    'draft' => 'Rascunho',
    'finished' => 'Finalizada',
    'canceled' => 'Cancelada',
];

$matchStatusLabels = [
    'scheduled' => 'Agendada',
    'live' => 'Em andamento',
    'finished' => 'Finalizada',
    'canceled' => 'Cancelada',
];

function competitionViewMatchStatusBadge(?string $status): string
{
    return match ($status) {
        'live' => 'c-badge--success',
        'scheduled' => 'c-badge--info',
        'finished' => 'c-badge--neutral',
        'canceled' => 'c-badge--danger',
        default => 'c-badge--warning',
    };
}

function competitionViewResultClass(array $match): string
{
    if (($match['score_a'] ?? null) === null || ($match['score_b'] ?? null) === null) {
        return 'c-competition-result-score--draw';
    }

    $scoreA = (int)$match['score_a'];
    $scoreB = (int)$match['score_b'];

    return match (true) {
        $scoreA > $scoreB => 'c-competition-result-score--win',
        $scoreA < $scoreB => 'c-competition-result-score--loss',
        default => 'c-competition-result-score--draw',
    };
}

$friendlyDashboard=$isFriendlyExternal||$isChampionshipExternal||$isTraining;
if($isTraining)require __DIR__.'/training_overview_data.php';
$recentFinished=$finishedMatchesList;
usort($recentFinished,static fn($a,$b)=>strcmp((string)($b['match_date']?:$b['created_at']),(string)($a['match_date']?:$a['created_at']))?:((int)$b['id']<=>(int)$a['id']));
$recentFinished=array_slice($recentFinished,0,4);
$title = 'Ver Competicao';

ob_start();
?>

<div class="c-page competition-simple-overview <?= $friendlyDashboard?'friendly-dashboard'.($isChampionshipExternal?' football-start-dashboard championship-dashboard':($isTraining?' football-start-dashboard training-dashboard':'')):(!matchAgendaFree()?'football-start-dashboard':'') ?>">
    <div class="c-page-header">
        <div>
            <h1 class="c-page-title"><?= htmlspecialchars((string)$competition['name']) ?></h1>
            <p class="c-page-subtitle">
                <?= $isFriendlyExternal
                    ? ($isClosed?'Amistoso encerrado · histórico preservado':'Partidas rápidas e estatísticas simples do seu time')
                    : ($isChampionshipExternal
                        ? ($isClosed?'Campeonato encerrado · histórico preservado':'Campeonato ativo com partidas, agenda e resumo do Meu Time')
                        : ($isTraining?($isClosed?'Treino encerrado · histórico preservado':'Partidas dos dois times, participação e classificação do elenco'):htmlspecialchars($contextLabels[$competition['context']] ?? $competition['context']) . ' · ' . htmlspecialchars($typeLabels[$competition['type']] ?? $competition['type']))) ?>
            </p>
        </div>

        <div>
            <?php if (!$isClosed): ?>
                <a href="<?= PROJECT_URL ?>/admin/competicoes/edit.php?id=<?= (int)$competition['id'] ?>" class="c-btn-secondary">
                    Editar
                </a>
                <?php if(!$isFriendlyExternal): ?><a href="<?= PROJECT_URL ?>/admin/competicoes/rules.php?id=<?= (int)$competition['id'] ?>" class="c-btn-secondary">
                    Regras
                </a><?php endif; ?>
            <?php endif; ?>
            <?php if ($canCreateMatch): ?>
                <a href="<?= PROJECT_URL ?>/admin/partidas/create.php?competition_id=<?= (int)$competition['id'] ?>" class="c-btn-secondary">
                    Criar Partida
                </a>
            <?php endif; ?>
            <?php if($isChampionshipExternal&&$classificationEnabled&&$classification): ?><a class="c-btn-secondary" href="<?= PROJECT_URL ?>/admin/classificacao/view.php?id=<?= (int)$classification['id'] ?>">Desempenho do Meu Time</a><?php endif; ?>
            <?php if (($competition['context'] ?? '') !== 'external' && $classificationEnabled): ?>
                <?php if ($classification): ?>
                    <a href="<?= PROJECT_URL ?>/admin/classificacao/view.php?id=<?= (int)$classification['id'] ?>" class="c-btn-secondary">
                        Ver Classificacao
                    </a>
                <?php elseif(!$isClosed): ?>
                    <a href="<?= PROJECT_URL ?>/admin/classificacao/create.php?competition_id=<?= (int)$competition['id'] ?>" class="c-btn-secondary">
                        Criar Classificacao
                    </a>
                <?php endif; ?>
            <?php endif; ?>
            <?php if(($isFriendlyExternal||$isChampionshipExternal||$competition['type']==='training')&&!$isClosed): ?><a class="c-btn-secondary" href="<?= PROJECT_URL ?>/admin/competicoes/finish.php?id=<?= (int)$competition['id'] ?>"><?= ['training'=>'Finalizar treino','friendly'=>'Finalizar amistoso'][$competition['type']]??'Finalizar campeonato' ?></a><?php endif; ?>
            <a class="c-btn-secondary" href="<?= PROJECT_URL ?>/admin/competicoes/delete.php?id=<?= (int)$competition['id'] ?>">Excluir</a>
            <a href="<?= PROJECT_URL ?>/admin/competicoes/<?= ($isFriendlyExternal||$isChampionshipExternal||$competition['type']==='training')&&$competition['status']==='finished'?'history.php?type='.urlencode($competition['type']):'index.php' ?>" class="c-btn-secondary">
                Voltar
            </a>
        </div>
    </div>

    <div class="c-page-content">
        <?php flash_show(); ?>
        <?php if($isFriendlyExternal&&$competition['status']==='finished'): ?><section class="c-card"><strong>Amistoso finalizado</strong><p>Partidas, resultados e participações preservados para consulta.</p></section><?php endif; ?>
        <?php if($competition['type']==='training'&&$competition['status']==='finished'): ?><section class="c-card"><strong>Treino finalizado</strong><p>Partidas, resultados e classificação preservados para consulta.</p></section><?php endif; ?>
        <?php if($isChampionshipExternal&&$competition['status']==='finished'): ?><div class="c-card" style="border-radius:10px;margin-bottom:16px"><strong>Campeonato finalizado</strong><p>Resultados e desempenho preservados para consulta.<?php $archived=json_decode($competition['closed_snapshot']??'null',true)?:[];if(!empty($archived['team_name'])): ?> Meu Time no encerramento: <?= htmlspecialchars($archived['team_name']) ?>.<?php endif; ?></p></div><?php endif; ?>
        <?php if($isChampionshipExternal && $classificationEnabled) require __DIR__.'/../classificacao/competition_panel.php'; ?>
        <div class="c-competition-overview">
            <div class="c-competition-metrics">
                <?php if($isTraining):require __DIR__.'/training_metrics.php'; ?>
                <?php elseif (($competition['context'] ?? '') === 'internal'): ?>
                    <div class="c-dashboard-card c-card--info">
                        <h4>Partidas</h4>
                        <div class="c-metric"><?= count($matches) ?></div>
                        <div class="c-metric-notes">
                            <small><?= $finishedMatches ?> finalizada<?= $finishedMatches === 1 ? '' : 's' ?></small>
                            <small><?= $scheduledMatchesCount ?><?= $scheduledMatchLimit?'/'.$scheduledMatchLimit:'' ?> agendadas</small>
                        </div>
                    </div>
                    <div class="c-dashboard-card c-card--success">
                        <h4>Finalizadas</h4>
                        <div class="c-metric"><?= $finishedMatches ?></div>
                    </div>
                    <?php if ($classificationEnabled): ?>
                        <div class="c-dashboard-card c-card--info">
                            <h4>Na classificação</h4>
                            <div class="c-metric"><?= count($classificationRows) ?></div>
                        </div>
                        <div class="c-dashboard-card c-card--neutral">
                            <h4>Lider</h4>
                            <div class="c-metric c-metric--text"><?= htmlspecialchars((string)($classificationLeader['name'] ?? '-')) ?></div>
                        </div>
                    <?php endif; ?>
                <?php elseif (($competition['context'] ?? '') === 'external'): ?>
                    <?php if (!$isFriendlyExternal): ?>
                    <div class="c-dashboard-card c-card--info">
                        <h4>Pontos do meu time</h4>
                        <div class="c-metric" data-championship-points><?= $points ?></div><?php if($isChampionshipExternal): ?><small class="c-page-subtitle">Inicial: <?= $initialPoints ?> · Jogos conferidos: <?= $points-$initialPoints ?></small><?php endif; ?>
                    </div>
                    <?php endif; ?>
                    <div class="c-dashboard-card c-card--info">
                        <h4>Partidas</h4>
                        <div class="c-metric"><?= count($matches) ?></div>
                        <div class="c-metric-notes">
                            <small><?= $finishedMatches ?> finalizada<?= $finishedMatches === 1 ? '' : 's' ?></small>
                            <small><?= $scheduledMatchesCount ?><?= $scheduledMatchLimit?'/'.$scheduledMatchLimit:'' ?> agendadas</small>
                        </div>
                    </div>
                    <div class="c-dashboard-card c-card--neutral c-metric-combo-card">
                        <h4>Desempenho</h4>
                        <div class="c-metric-combo">
                            <span class="c-metric-combo-item c-metric-combo-item--success">
                                <small>Vitórias</small>
                                <strong><?= $wins ?></strong>
                            </span>
                            <span class="c-metric-combo-item c-metric-combo-item--neutral">
                                <small>Empates</small>
                                <strong><?= $draws ?></strong>
                            </span>
                            <span class="c-metric-combo-item c-metric-combo-item--danger">
                                <small>Derrotas</small>
                                <strong><?= $losses ?></strong>
                            </span>
                        </div>
                    </div>
                    <div class="c-dashboard-card c-card--neutral c-metric-combo-card">
                        <h4>Gols</h4>
                        <div class="c-metric-combo">
                            <span class="c-metric-combo-item c-metric-combo-item--info">
                                <small>A favor</small>
                                <strong><?= $goalsFor ?></strong>
                            </span>
                            <span class="c-metric-combo-item c-metric-combo-item--danger">
                                <small>Contra</small>
                                <strong><?= $goalsAgainst ?></strong>
                            </span>
                            <span class="c-metric-combo-item c-metric-combo-item--success">
                                <small>Saldo</small>
                                <strong><?= $goalBalance > 0 ? '+' . $goalBalance : $goalBalance ?></strong>
                            </span>
                        </div>
                    </div>
                    <?php if ($showCardsMetric): ?>
                        <div class="c-dashboard-card c-card--neutral c-metric-combo-card">
                            <h4>Cartões</h4>
                            <div class="c-metric-combo c-metric-combo--cards">
                                <span class="c-metric-combo-item c-metric-combo-item--warning">
                                    <small>Amarelos</small>
                                    <strong><?= $yellowCards ?></strong>
                                </span>
                                <span class="c-metric-combo-item c-metric-combo-item--danger">
                                    <small>Vermelhos</small>
                                    <strong><?= $redCards ?></strong>
                                </span>
                            </div>
                        </div>
                    <?php endif; ?>
                <?php endif; ?>
            </div>

            <div class="c-card c-history-card">
                <h3>Histórico</h3>
                <?php if($friendlyDashboard): ?>
                <div class="friendly-results"><p class="friendly-history-caption">Ultimos resultados</p>
                <?php if(!$recentFinished): ?><p class="friendly-empty">Os resultados aparecerao aqui depois que as partidas forem finalizadas.</p><?php endif; ?>
                <?php foreach($recentFinished as $result): $hasScore=$result['score_a']!==null&&$result['score_b']!==null;$outcome=!$hasScore?'Sem placar':((int)$result['score_a']>(int)$result['score_b']?($isTraining?'Time 1 venceu':'Vitoria'):((int)$result['score_a']<(int)$result['score_b']?($isTraining?'Time 2 venceu':'Derrota'):'Empate')); ?>
                  <article class="friendly-result"><div class="friendly-result-heading"><time><?= !empty($result['match_date'])?htmlspecialchars(date('d/m/Y',strtotime($result['match_date']))):'Data nao informada' ?></time><span class="friendly-outcome <?= $outcome==='Vitoria'?'is-win':($outcome==='Derrota'?'is-loss':'is-draw') ?>"><?= $outcome ?></span></div><div class="friendly-result-score"><div><strong><?= htmlspecialchars($result['participant_a']) ?></strong><span><?= htmlspecialchars($result['participant_b']??'Adversario') ?></span></div><b><?= $hasScore?(int)$result['score_a'].' × '.(int)$result['score_b']:'—' ?></b></div></article>
                <?php endforeach; ?></div>
                <div class="friendly-history-footer"><p><strong><?= count($finishedMatchesList) ?></strong> partida(s) finalizada(s).</p>
                <?php else: ?><p><?= count($finishedMatchesList) ?> partida(s) finalizada(s).</p><?php endif; ?>
                <a href="<?= PROJECT_URL ?>/admin/competicoes/finished.php?id=<?= (int)$competition['id'] ?>" class="c-btn-secondary">
                    Ver finalizadas
                </a><?php if($friendlyDashboard): ?></div><?php endif; ?>
            </div>

            <?php if($isChampionshipExternal||$isTraining): ?><div class="championship-center-stack"><?php endif; ?>
            <section class="c-card c-upcoming-card competition-next-only"><h3><?= $isTraining?'Próxima partida do treino':'Próxima partida da competição' ?></h3>
                <?php if(!$nextScheduledMatch): ?><p class="friendly-empty">Nenhuma partida agendada.</p><?php else: ?>
                <strong class="competition-next-teams"><?= htmlspecialchars($nextScheduledMatch['participant_a'].' × '.($nextScheduledMatch['participant_b']??'Adversário')) ?></strong>
                <div class="competition-next-data"><div><small>Data e hora</small><strong><?= !empty($nextScheduledMatch['match_date'])?htmlspecialchars(date('d/m/Y · H:i',strtotime($nextScheduledMatch['match_date']))):'A definir' ?></strong></div><div><small>Local</small><strong><?= htmlspecialchars($nextScheduledMatch['venue']?:'A definir') ?></strong></div></div>
                <?php if(!empty($nextScheduledMatch['round_name'])): ?><p><?= htmlspecialchars($nextScheduledMatch['round_name']) ?></p><?php endif; ?>
                <span class="c-badge"><?= htmlspecialchars(matchAgendaLabel($nextScheduledMatch)) ?></span>
                <?php endif; ?>
            </section>
            <?php if($isTraining&&$classificationEnabled)require __DIR__.'/training_classification_panel.php'; ?>
            <?php if($isChampionshipExternal||$isTraining): ?></div><?php endif; ?>
        </div>
    </div>
</div>

<style>
.championship-center-stack{grid-column:2;grid-row:1;display:grid;gap:14px;align-content:start;min-width:0}.championship-center-stack .c-upcoming-card{margin:0!important;grid-area:auto!important}.championship-center-stack>.championship-classification{grid-area:auto}.championship-center-stack .championship-classification{padding:16px}.championship-center-stack .c-table-wrapper{max-width:100%;overflow:auto}@media(max-width:1100px){.championship-center-stack{grid-column:1;grid-row:auto}}@media(max-width:700px){.championship-center-stack{width:100%;order:1}}
.c-competition-overview {
    display: grid;
    grid-template-columns: minmax(170px, .55fr) minmax(0, 1.2fr) minmax(220px, .72fr);
    gap: 12px;
    margin-bottom: 14px;
    align-items: start;
}

.c-next-match-card,
.c-history-card {
    min-height: 190px;
}

.c-upcoming-card {
    grid-column: 2 / 4;
    grid-row: 2;
}

.c-next-match-header,
.c-next-match-actions {
    display: flex;
    justify-content: space-between;
    gap: 12px;
    align-items: flex-start;
}

.c-next-match-header p {
    margin: 4px 0 0;
    color: var(--text-secondary);
}

.c-next-match-body {
    display: grid;
    grid-template-columns: 1.35fr .8fr .8fr;
    gap: 8px;
    margin: 12px 0;
}

.c-next-match-body > div {
    padding: 10px;
    border: 1px solid var(--border-color, rgba(255,255,255,.14));
    background: color-mix(in srgb, var(--sidebar-bg, #111827) 76%, transparent);
}

.c-next-label {
    display: block;
    margin-bottom: 6px;
    color: var(--text-secondary);
    font-size: 11px;
    font-weight: 700;
}

.c-next-match-actions {
    justify-content: flex-start;
    align-items: center;
}

.c-history-card {
    display: flex;
    flex-direction: column;
    justify-content: space-between;
}

.c-competition-metrics {
    display: grid;
    grid-row: 1 / 3;
    grid-template-columns: 1fr;
    gap: 8px;
}

.c-competition-metrics .c-dashboard-card {
    min-height: 70px;
    padding: 12px;
}

.c-competition-metrics .c-dashboard-card h4 {
    margin-bottom: 8px;
}

.c-competition-metrics .c-metric {
    font-size: 22px;
    line-height: 1.1;
}

.c-metric-notes {
    display: flex;
    flex-wrap: wrap;
    gap: 4px 10px;
    margin-top: 4px;
}

.c-metric-notes small {
    color: var(--text-secondary);
    font-size: 11px;
}

.c-competition-metrics .c-metric--text {
    font-size: 14px;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.c-metric-combo-card {
    min-width: 0;
}

.c-metric-combo {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 8px;
}

.c-metric-combo--cards {
    grid-template-columns: repeat(2, minmax(0, 1fr));
}

.c-metric-combo-item {
    display: grid;
    gap: 2px;
    min-width: 0;
}

.c-metric-combo-item small {
    color: var(--text-secondary);
    font-size: 10px;
    font-weight: 700;
    line-height: 1.1;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.c-metric-combo-item strong {
    font-size: 18px;
    line-height: 1.1;
}

.c-metric-combo-item--info strong {
    color: var(--info-color, #0891b2);
}

.c-metric-combo-item--danger strong {
    color: var(--danger-color, #ef4444);
}

.c-metric-combo-item--success strong {
    color: var(--success-color, #22c55e);
}

.c-metric-combo-item--neutral strong {
    color: var(--text-primary);
}

.c-metric-combo-item--warning strong {
    color: var(--warning-color, #f59e0b);
}

.c-competition-result-score {
    display: inline-grid;
    min-width: 64px;
    height: 28px;
    place-items: center;
    border-radius: 6px;
    font-weight: 900;
}

.c-competition-result-score--win {
    background: color-mix(in srgb, var(--success-color, #22c55e) 16%, transparent);
    color: var(--success-color, #22c55e);
}

.c-competition-result-score--draw {
    background: color-mix(in srgb, var(--text-secondary, #94a3b8) 16%, transparent);
    color: var(--text-primary);
}

.c-competition-result-score--loss {
    background: color-mix(in srgb, var(--danger-color, #ef4444) 16%, transparent);
    color: var(--danger-color, #ef4444);
}

@media (max-width: 1100px) {
    .c-competition-overview {
        grid-template-columns: 1fr;
    }

    .c-upcoming-card {
        grid-column: auto;
        grid-row: auto;
    }

    .c-competition-metrics {
        grid-row: auto;
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }

    .c-next-match-card,
    .c-history-card {
        min-height: auto;
    }
}

@media (max-width: 700px) {
    .c-competition-metrics {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }

    .c-competition-metrics .c-dashboard-card {
        min-height: 88px;
    }

    .c-next-match-body {
        grid-template-columns: 1fr;
    }

    .c-next-match-header {
        flex-direction: column;
    }

    .c-next-match-actions {
        flex-direction: row;
        flex-wrap: nowrap;
    }

    .c-next-match-actions > a,
    .c-next-match-actions > form {
        flex: 1 1 0;
    }

    .c-next-match-actions button,
    .c-next-match-actions .c-btn-secondary {
        width: 100%;
        text-align: center;
    }
}
</style>


<?php if($friendlyDashboard): ?><style>
.friendly-dashboard .c-page-header{gap:16px;flex-wrap:wrap}.friendly-dashboard .c-page-header>div:last-child{display:flex;gap:8px;align-items:center;flex-wrap:wrap;max-width:100%}
.friendly-dashboard .c-competition-overview{grid-template-columns:minmax(170px,.55fr) minmax(0,1.2fr) minmax(270px,.9fr);grid-template-areas:"metrics next history" "metrics upcoming history";gap:16px;align-items:start}.friendly-dashboard .c-competition-overview>.c-card{margin:0;border-radius:10px;min-width:0}.friendly-dashboard .c-competition-metrics{grid-area:metrics;gap:12px}.friendly-dashboard .c-competition-metrics .c-dashboard-card{border-radius:8px;margin:0;min-width:0}
.friendly-dashboard .c-next-match-card{grid-area:next;min-height:0;padding:22px;background:linear-gradient(145deg,rgba(56,189,248,.06),transparent 70%),var(--card-bg,#0f172a);border-top:2px solid #38bdf8}.friendly-dashboard .c-next-match-header{justify-content:center;text-align:center}.friendly-dashboard .c-next-match-header h3{margin:0 0 6px;font-size:16px}.friendly-dashboard .c-next-match-header p{font-size:12px;line-height:1.6;max-width:360px}.friendly-dashboard .c-next-match-body{grid-template-columns:repeat(2,minmax(0,1fr));gap:10px;margin:20px 0}.friendly-dashboard .c-next-match-body>div{border-radius:7px;min-width:0}.friendly-dashboard .c-next-match-body>div:first-child{grid-column:1/-1;text-align:center;background:transparent;border:0;padding:6px 0 12px}.friendly-dashboard .c-next-match-body>div:first-child strong{font-size:19px;line-height:1.5;overflow-wrap:anywhere}.friendly-dashboard .c-next-match-body strong{overflow-wrap:anywhere}.friendly-dashboard .c-next-match-actions{justify-content:center}.friendly-dashboard .c-next-match-actions>.c-btn-secondary{min-width:140px;text-align:center;border-color:#38bdf877;background:#38bdf810}
.friendly-dashboard .c-history-card{grid-area:history;min-height:0;padding:20px;gap:16px;justify-content:flex-start;align-self:stretch}.friendly-dashboard .c-history-card h3{margin:0}.friendly-history-caption{font-size:12px;color:var(--text-secondary,#94a3b8);margin:0 0 8px}.friendly-results{display:grid;gap:10px}.friendly-result{padding:12px;border:1px solid var(--border-color,#334155);border-radius:8px;background:rgba(2,6,23,.18)}.friendly-result-heading{display:flex;justify-content:space-between;gap:8px;align-items:center;font-size:11px;color:var(--text-secondary,#94a3b8)}.friendly-result-score{display:flex;align-items:center;justify-content:space-between;gap:12px;margin-top:10px}.friendly-result-score>div{display:grid;gap:5px;min-width:0}.friendly-result-score strong,.friendly-result-score span{font-size:12px;overflow-wrap:anywhere}.friendly-result-score span{color:var(--text-secondary,#94a3b8)}.friendly-result-score>b{white-space:nowrap;font-size:20px}.friendly-outcome{padding:3px 7px;border-radius:12px;background:#94a3b81a;color:#b9c6d6}.friendly-outcome.is-win{background:#22c55e1a;color:#4ade80}.friendly-outcome.is-loss{background:#ef44441a;color:#fb7185}.friendly-history-footer{margin-top:auto;padding-top:14px;border-top:1px solid var(--border-color,#334155)}.friendly-history-footer p{margin:0 0 12px;font-size:12px;color:var(--text-secondary,#94a3b8)}.friendly-history-footer a{display:block;text-align:center}.friendly-empty{color:var(--text-secondary,#94a3b8);font-size:13px;line-height:1.7}
.friendly-dashboard .c-upcoming-card{grid-area:upcoming;min-width:0;padding:20px}.friendly-dashboard .c-upcoming-card h3{font-size:15px;margin:0 0 16px}.friendly-dashboard .c-table th,.friendly-dashboard .c-table td{font-size:12px;white-space:normal}.friendly-dashboard .c-table td:first-child{min-width:120px}.friendly-agenda-actions{display:flex;gap:6px;flex-wrap:nowrap;align-items:center}.friendly-agenda-actions .c-btn-secondary{font-size:11px;padding:6px 8px}.friendly-agenda-actions form{margin:0}.friendly-delete{color:#fda4af}.friendly-dashboard .c-upcoming-card .c-badge{font-size:10px;white-space:normal}.friendly-dashboard .competition-reviews{margin-bottom:16px;border-left:2px solid #f59e0b;padding-left:12px}.friendly-dashboard .competition-reviews p{font-size:12px;overflow-wrap:anywhere}
@media(max-width:1100px){.friendly-dashboard .c-competition-overview{grid-template-columns:minmax(0,1fr) minmax(260px,.8fr);grid-template-areas:"metrics metrics" "next history" "upcoming history"}.friendly-dashboard .c-competition-metrics{grid-template-columns:repeat(3,minmax(0,1fr))}}
@media(max-width:760px){.friendly-dashboard .c-competition-overview{grid-template-columns:minmax(0,1fr);grid-template-areas:"next" "metrics" "upcoming" "history";gap:12px}.friendly-dashboard .c-competition-metrics{grid-template-columns:minmax(0,1fr)}.friendly-dashboard .c-next-match-card,.friendly-dashboard .c-upcoming-card,.friendly-dashboard .c-history-card{padding:16px}.friendly-dashboard .c-upcoming-card .c-table-wrapper{overflow:visible}.friendly-dashboard .c-upcoming-card table,.friendly-dashboard .c-upcoming-card tbody,.friendly-dashboard .c-upcoming-card tr,.friendly-dashboard .c-upcoming-card td{display:block;width:auto}.friendly-dashboard .c-upcoming-card thead{display:none}.friendly-dashboard .c-upcoming-card tbody>tr{border:1px solid var(--border-color,#334155);border-radius:8px;padding:10px;margin:10px 0}.friendly-dashboard .c-upcoming-card td{border:0;padding:5px 0}.friendly-dashboard .c-next-match-actions{flex-wrap:wrap}.friendly-dashboard .c-next-match-actions>.c-btn-secondary{flex:0 1 180px}}
</style><?php endif; ?>

<?php if(!matchAgendaFree()): ?>
<style>
.football-start-dashboard .c-page-header>div:last-child{display:flex;gap:8px;align-items:center;flex-wrap:wrap}
.football-start-dashboard .c-competition-overview{grid-template-columns:minmax(170px,.6fr) minmax(0,1.35fr) minmax(210px,.75fr);gap:16px}
.football-start-dashboard .c-card,.football-start-dashboard .c-dashboard-card{border-radius:10px;margin:0;min-width:0}
.football-start-dashboard .c-competition-metrics{gap:10px}
.football-start-dashboard .c-dashboard-card{padding:15px}
.football-start-dashboard .c-next-match-card{border-top:2px solid #38bdf8;padding:20px;background:linear-gradient(145deg,#38bdf80d,transparent 70%),var(--bg-card)}
.football-start-dashboard .c-next-match-header h3{margin:0;font-size:16px}
.football-start-dashboard .c-next-match-header p{font-size:12px;line-height:1.6}
.football-start-dashboard .c-next-match-body{grid-template-columns:repeat(2,minmax(0,1fr));gap:10px;margin:18px 0}
.football-start-dashboard .c-next-match-body>div{border-radius:7px;min-width:0}
.football-start-dashboard .c-next-match-body>div:first-child{grid-column:1/-1;text-align:center;background:transparent;border:0}
.football-start-dashboard .c-next-match-body strong{overflow-wrap:anywhere}
.football-start-dashboard .c-next-match-body>div:first-child strong{font-size:18px;line-height:1.5}
.football-start-dashboard .c-next-match-actions{flex-wrap:wrap;gap:8px}
.football-start-dashboard .c-next-match-actions form{margin:0}
.football-start-dashboard .c-history-card{min-height:0;padding:20px;gap:16px}
.football-start-dashboard .c-upcoming-card{padding:20px;min-width:0}
.football-start-dashboard .c-table td{white-space:normal;overflow-wrap:anywhere;font-size:12px}
.football-start-dashboard .c-btn-secondary{border-radius:7px;min-height:36px;display:inline-flex;align-items:center;justify-content:center;box-sizing:border-box}
@media(max-width:1100px){.football-start-dashboard .c-competition-overview{grid-template-columns:minmax(0,1fr) minmax(220px,.65fr)}.football-start-dashboard .c-competition-metrics{grid-column:1/-1;grid-row:auto;grid-template-columns:repeat(3,minmax(0,1fr))}.football-start-dashboard .c-next-match-card{grid-column:1;grid-row:auto}.football-start-dashboard .c-history-card{grid-column:2;grid-row:auto}.football-start-dashboard .c-upcoming-card{grid-column:1/-1;grid-row:auto}}
@media(max-width:700px){.football-start-dashboard .c-competition-overview{display:flex;flex-direction:column}.football-start-dashboard .c-competition-overview>*{width:100%;box-sizing:border-box}.football-start-dashboard .c-next-match-card{order:-1}.football-start-dashboard .c-history-card{order:2}.football-start-dashboard .c-competition-metrics{grid-template-columns:repeat(2,minmax(0,1fr))}.football-start-dashboard .c-next-match-card,.football-start-dashboard .c-upcoming-card,.football-start-dashboard .c-history-card{padding:16px}.football-start-dashboard .c-upcoming-card .c-table-wrapper{overflow:visible}.football-start-dashboard .c-upcoming-card table,.football-start-dashboard .c-upcoming-card tbody,.football-start-dashboard .c-upcoming-card tr,.football-start-dashboard .c-upcoming-card td{display:block;width:auto}.football-start-dashboard .c-upcoming-card thead{display:none}.football-start-dashboard .c-upcoming-card tbody>tr{border:1px solid var(--border-color);border-radius:8px;padding:10px;margin-top:10px}.football-start-dashboard .c-upcoming-card td{border:0;padding:5px 0}.football-start-dashboard .c-btn-secondary{min-height:40px}}
.competition-simple-overview .c-competition-overview{grid-template-columns:minmax(170px,.55fr) minmax(0,1.2fr) minmax(270px,.9fr);grid-template-areas:"metrics scheduled history";align-items:start;gap:16px}.competition-simple-overview .c-competition-metrics{grid-area:metrics}.competition-simple-overview .c-upcoming-card{grid-area:scheduled;margin:0;border-radius:10px;min-width:0}.competition-simple-overview .c-history-card{grid-area:history}.competition-simple-overview .c-upcoming-card>h3{margin-top:0}@media(max-width:1100px){.competition-simple-overview .c-competition-overview{grid-template-columns:minmax(0,1fr) minmax(260px,.8fr);grid-template-areas:"metrics metrics" "scheduled history"}}@media(max-width:760px){.competition-simple-overview .c-competition-overview{display:grid;grid-template-columns:minmax(0,1fr);grid-template-areas:"metrics" "scheduled" "history";gap:12px}.competition-simple-overview .c-competition-overview>*{min-width:0;width:auto}.competition-simple-overview .c-competition-metrics{grid-template-columns:minmax(0,1fr)}}
.competition-next-only{border-top:2px solid #38bdf8}.competition-next-teams{display:block;font-size:19px;line-height:1.5;overflow-wrap:anywhere;margin:22px 0}.competition-next-data{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:12px;margin-bottom:18px}.competition-next-data>div{border:1px solid var(--border-color,#334155);padding:12px;border-radius:8px;min-width:0}.competition-next-data small{display:block;color:var(--text-secondary,#94a3b8);font-size:11px;margin-bottom:8px}.competition-next-data strong{font-size:12px;overflow-wrap:anywhere}@media(max-width:420px){.competition-next-data{grid-template-columns:1fr}}
</style>
<?php endif; ?>
<?php
$content = ob_get_clean();
require APP_PATH . '/views/layout_admin.php';
