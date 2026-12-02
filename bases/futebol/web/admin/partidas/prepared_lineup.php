<?php
if (!isset($nextMatch, $pdo) || !matchAgendaApplies($nextMatch)) return;
require_once __DIR__.'/lineup_field.php';
$preparedSetup = matchLineupFieldSetupForMatch($pdo, $nextMatch);
$preparedSlots = $preparedSetup['slots'];
$preparedQuery = $pdo->prepare("SELECT ml.*, COALESCE(NULLIF(p.nickname,''),p.name) AS player_name,
    COALESCE(p.avatar,u.avatar) AS avatar, COALESCE(opp.name,pp.name) AS position_name
    FROM match_lineup ml JOIN players p ON p.id=ml.player_id
    LEFT JOIN project_users u ON u.id=p.user_id
    LEFT JOIN player_positions pp ON pp.id=p.position_id
    LEFT JOIN player_positions opp ON opp.id=ml.override_position_id
    WHERE ml.match_id=? AND ml.status IN ('starter','reserve')
    ORDER BY p.name,ml.id");
$preparedQuery->execute([(int)$nextMatch['id']]);
$preparedStarters=[]; $preparedReserves=[];
foreach ($preparedQuery->fetchAll(PDO::FETCH_ASSOC) as $member) {
    if ($member['status']==='starter') {
        $slot=$preparedSlots[$member['slot_group']][(int)$member['slot_index']]??null;
        if ($slot) $member += ['x'=>$slot['x'],'y'=>$slot['y']];
        $preparedStarters[]=$member;
    } else $preparedReserves[]=$member;
}
?>
<?php if(matchAgendaTraining($nextMatch)): ?>
<?php $trainingMatch=$nextMatch;$trainingEditable=false;require __DIR__.'/training_fields.php'; ?>
<?php if(empty($liveLineup)): ?><a class="c-btn-secondary" href="<?= PROJECT_URL ?>/admin/partidas/lineup.php?id=<?= (int)$nextMatch['id'] ?>">Revisar escalação</a><?php endif; ?>
<?php else: ?>
<section class="prepared-lineup" aria-labelledby="prepared-lineup-title">
    <header class="prepared-lineup-heading">
        <div><h2 id="prepared-lineup-title"><?= !empty($liveLineup)?'Escalação da partida':'Escalação confirmada' ?></h2><p><?= !empty($liveLineup)?'Selecione um jogador no campo ou entre os reservas.':'Confira os titulares e reservas antes de iniciar.' ?></p></div>
        <?php if(empty($liveLineup)): ?><a class="c-btn-secondary" href="<?= PROJECT_URL ?>/admin/partidas/lineup.php?id=<?= (int)$nextMatch['id'] ?>">Revisar escalação</a><?php endif; ?>
    </header>
    <div class="prepared-lineup-grid">
        <section class="prepared-lineup-starters" aria-label="Titulares">
            <h3>Titulares <span><?= count($preparedStarters) ?></span></h3>
            <?php renderMatchLineupField($preparedSlots,array_values(array_filter($preparedStarters,static fn($p)=>isset($p['x'],$p['y']))),false,!empty($liveLineup)); ?>
            <?php foreach ($preparedStarters as $member): if (isset($member['x'])) continue; ?>
                <p><?= htmlspecialchars($member['player_name']) ?> · Posição a revisar</p>
            <?php endforeach; ?>
        </section>
        <section class="prepared-lineup-reserves" aria-label="Reservas">
            <h3>Reservas <span><?= count($preparedReserves) ?></span></h3>
            <?php if (!$preparedReserves): ?><p class="prepared-lineup-empty">Nenhum reserva escalado.</p><?php endif; ?>
            <div class="prepared-reserve-grid">
                <?php foreach ($preparedReserves as $member): ?>
                    <<?= !empty($liveLineup)?'button type="button"':'div' ?> class="prepared-reserve-player" <?php if(!empty($liveLineup)): ?>data-field-player="<?= (int)$member['player_id'] ?>" data-player-name="<?= htmlspecialchars($member['player_name']) ?>"<?php endif; ?>>
                        <?= matchLineupAvatar($member['avatar']??null,$member['player_name'],'prepared-reserve-avatar') ?>
                        <div><strong><?= htmlspecialchars($member['player_name']) ?></strong><small><?= htmlspecialchars($member['position_name']??'Reserva') ?></small></div>
                        <span>Reserva</span>
                    </<?= !empty($liveLineup)?'button':'div' ?>>
                <?php endforeach; ?>
            </div>
            <?php if(!empty($liveLineup)&&friendlyCardsEnabled($nextMatch)): ?><div class="friendly-team-card-totals" aria-label="Cartões do Meu Time"><?php foreach(['yellow'=>'Amarelos','red'=>'Vermelhos']as$color=>$label): ?><div><i aria-hidden="true"></i><small><?= $label ?></small><b data-live-total="<?= $color ?>_cards_a"><?= (int)($nextMatch[$color.'_cards_a']??0) ?></b></div><?php endforeach; ?></div><?php endif; ?>
        </section>
    </div>
</section>
<?php endif; ?>
<style>
.prepared-lineup .c-lineup-field { position: relative; width: min(100%, 286px); aspect-ratio: 3 / 4; margin: 0; overflow: hidden; border: 1px solid rgba(255,255,255,.34); background: #116132; background-image: radial-gradient(circle at 50% 50%, rgba(255,255,255,.08) 0 1px, transparent 2px), linear-gradient(rgba(255,255,255,.06) 1px, transparent 1px), linear-gradient(90deg, rgba(255,255,255,.06) 1px, transparent 1px); background-size: 34px 34px; }
.prepared-lineup .c-field-line { position:absolute; left:0; right:0; height:1px; background:rgba(255,255,255,.45); }
.prepared-lineup .c-field-mid { top:50%; }
.prepared-lineup .c-field-circle { position:absolute; border:1px solid rgba(255,255,255,.48); border-radius:50%; pointer-events:none; }
.prepared-lineup .c-field-circle-center { width:86px; height:86px; left:50%; top:50%; transform:translate(-50%,-50%); }
.prepared-lineup .c-field-spot { position:absolute; width:4px; height:4px; border-radius:50%; background:rgba(255,255,255,.55); transform:translate(-50%,-50%); }
.prepared-lineup .c-field-spot-center { left:50%; top:50%; }
.prepared-lineup .c-field-spot-top { left:50%; top:20%; }
.prepared-lineup .c-field-spot-bottom { left:50%; top:80%; }
.prepared-lineup .c-field-box { position:absolute; left:30%; width:40%; height:16%; border:1px solid rgba(255,255,255,.55); }
.prepared-lineup .c-field-box-top { top:-1px; }
.prepared-lineup .c-field-box-bottom { bottom:-1px; }
.prepared-lineup .c-field-goal { position:absolute; left:43%; width:14%; height:18px; border:1px solid rgba(255,255,255,.55); }
.prepared-lineup .c-field-goal-top { top:-1px; }
.prepared-lineup .c-field-goal-bottom { bottom:-1px; }
.prepared-lineup .c-lineup-position-slot { position:absolute; transform:translate(-50%,-50%); width:48px; height:48px; display:grid; place-items:center; border:1px dashed rgba(255,255,255,.34); border-radius:50%; color:rgba(255,255,255,.46); font-size:10px; font-weight:800; pointer-events:none; }
.prepared-lineup .c-lineup-token { position: absolute; transform: translate(-50%, -44%); display: grid; justify-items: center; width: 72px; text-align: center; }
.prepared-lineup .c-lineup-token-avatar { width: 42px; height: 42px; display: grid; place-items: center; border-radius: 50%; object-fit: cover; background: linear-gradient(135deg,#f8fafc,#34d399); color:#0f172a; border: 2px solid rgba(255,255,255,.9); font-weight:800; }
.prepared-lineup .c-lineup-token strong, .prepared-lineup .c-lineup-token small { width: 100%; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; text-shadow: 0 1px 2px rgba(0,0,0,.8); }
.prepared-lineup .c-lineup-token strong { font-size: 9px; }
.prepared-lineup .c-lineup-token small { font-size: 8px; }
.prepared-lineup .c-lineup-field { height: var(--team-pitch-height, 400px); width: calc(var(--team-pitch-height, 400px) * .75); max-width: 100%; min-height: 0; margin: 0 auto; align-self: center; container-type: inline-size; border: 1px solid #8bc49d99; border-radius: 9px; background-color: #18643d; background-image: radial-gradient(ellipse at 50% 25%, #75c77528, transparent 72%), repeating-linear-gradient(0deg, #ffffff09 0 12.5%, #00000008 12.5% 25%); background-size: auto; box-shadow: inset 0 0 26px #062b3044, 0 5px 18px #0002; }
.prepared-lineup .c-lineup-field::after { content: ''; position: absolute; inset: 9px; border: 1px solid #e8ffedb8; border-radius: 2px; pointer-events: none; }
.prepared-lineup .c-lineup-field--futsal { background-color: #315f78; }
.prepared-lineup .c-lineup-field--beach { background-color: #ad925f; }
.prepared-lineup .c-lineup-field--society { background-color: #1b724a; }
.prepared-lineup .c-field-line { left: 9px; right: 9px; background: #e8ffedb8; }
.prepared-lineup .c-field-circle { width: 24%; height: auto; aspect-ratio: 1; border-color: #e8ffedb8; }
.prepared-lineup .c-field-spot { width: 4px; height: 4px; background: #effff2; }
.prepared-lineup .c-field-box { left: 27%; width: 46%; height: 16%; border-color: #e8ffedb8; }
.prepared-lineup .c-field-box-top, .prepared-lineup .c-field-goal-top { top: 9px; }
.prepared-lineup .c-field-box-bottom, .prepared-lineup .c-field-goal-bottom { bottom: 9px; }
.prepared-lineup .c-field-goal { height: 2.5%; border-color: #f4fff8d9; background: repeating-linear-gradient(90deg, transparent 0 4px, #fff4 4px 5px); }
.prepared-lineup .c-lineup-small-box { position: absolute; left: 38%; width: 24%; height: 6%; border: 1px solid #e8ffedb8; pointer-events: none; }
.prepared-lineup .c-lineup-small-box--top { top: 9px; border-top: 0; }
.prepared-lineup .c-lineup-small-box--bottom { bottom: 9px; border-bottom: 0; }
.prepared-lineup .c-lineup-penalty-arc { position: absolute; left: 50%; width: 24%; height: 12%; border: 1px solid #e8ffed8f; border-radius: 50%; transform: translateX(-50%); pointer-events: none; }
.prepared-lineup .c-lineup-penalty-arc--top { top: calc(16% - 9px); clip-path: inset(50% 0 0); }
.prepared-lineup .c-lineup-penalty-arc--bottom { bottom: calc(16% - 9px); clip-path: inset(0 0 50%); }
.prepared-lineup .c-lineup-token { width: clamp(46px, 19cqw, 76px); transform: translate(-50%, -50%); gap: 1px; }
.prepared-lineup .c-lineup-token-avatar { width: var(--team-avatar-size); height: var(--team-avatar-size); max-width: none; border: 2px solid #e1ffea; color: #174a32; background: linear-gradient(145deg, #edfff3, #9fd9b8); box-shadow: 0 2px 7px #001b2670; font-size: 12px !important; margin: 0; }
.prepared-lineup .c-lineup-token strong { width: 100%; max-width: 100%; margin-top: 2px; padding: 2px 4px; background: #082b23d9; border-radius: 4px; font-size: clamp(9px, 3cqw, 12px); line-height: 1.1; }
.prepared-lineup .c-lineup-token > small { position: absolute; top: calc(var(--team-avatar-size) - 8px); left: calc(50% + var(--team-avatar-size) / 2 - 4px); transform: translateX(-50%); padding: 1px 3px; margin: 0; border: 1px solid #a9e4ba88; background: #082b23f2; border-radius: 3px; color: #ddf9e5; font-size: 8px; line-height: 1.1; opacity: 1; }
.prepared-lineup .c-lineup-position-slot { width: var(--team-avatar-size); height: var(--team-avatar-size); font-size: 10px; color: #e5ffedaa; border-color: #e5ffed66; background: #09362633; box-shadow: none; }

.prepared-lineup{--team-avatar-size:32px;border:1px solid var(--border-color);border-radius:10px;padding:18px;background:var(--bg-card);margin-top:16px}
.prepared-lineup-heading{display:flex;justify-content:space-between;align-items:center;gap:12px;margin-bottom:16px}
.prepared-lineup h2{font-size:16px;margin:0 0 6px}.prepared-lineup-heading p{margin:0;font-size:12px;color:var(--text-secondary)}
.prepared-lineup-grid{display:grid;grid-template-columns:minmax(260px,.85fr) minmax(0,1.15fr);gap:24px;align-items:start}
.prepared-lineup h3{font-size:13px;margin:0 0 12px;display:flex;gap:8px;align-items:center}.prepared-lineup h3>span{font-size:11px;border:1px solid var(--border-color);border-radius:12px;padding:2px 7px;color:var(--text-secondary)}
.prepared-lineup .c-lineup-field{width:min(100%,calc(clamp(320px,100dvh - 250px,420px)*.75));height:auto;aspect-ratio:3/4;position:relative;overflow:hidden}
.prepared-lineup .c-lineup-token{z-index:1}.prepared-lineup .c-lineup-token-avatar{box-sizing:border-box}.prepared-lineup .c-lineup-token strong{box-sizing:border-box}.prepared-lineup .c-lineup-token>small{width:auto;max-width:none}
.prepared-reserve-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:8px}
.prepared-reserve-player{display:flex;gap:10px;align-items:center;padding:10px;border:1px solid var(--border-color);border-radius:8px;min-width:0}
.prepared-reserve-player>div{display:grid;gap:4px;min-width:0;flex:1}.prepared-reserve-player strong{font-size:12px;overflow-wrap:anywhere}.prepared-reserve-player small{font-size:11px;color:var(--text-secondary)}
.prepared-reserve-player>span:not(.prepared-reserve-avatar){font-size:10px;color:#fbbf24;background:#fbbf2415;padding:3px 5px;border-radius:4px}
.prepared-reserve-avatar{display:grid;place-items:center;width:32px;height:32px;flex:none;border-radius:50%;object-fit:cover;color:#174a32;background:linear-gradient(145deg,#edfff3,#9fd9b8);font-size:12px;font-weight:700}
.prepared-lineup-empty{font-size:13px;color:var(--text-secondary)}
@media(max-width:760px){.prepared-lineup{padding:14px}.prepared-lineup-heading{align-items:flex-start;flex-wrap:wrap}.prepared-lineup-grid{grid-template-columns:minmax(0,1fr);gap:18px}.prepared-lineup .c-lineup-field{width:min(100%,280px)}.prepared-reserve-grid{grid-template-columns:minmax(0,1fr)}.prepared-lineup .c-btn-secondary{min-height:40px}}
@media(max-width:620px){.free-prepared-match-page .c-next-match-card{gap:8px}.free-prepared-match-page .c-next-match-info{grid-template-columns:repeat(2,minmax(0,1fr));gap:8px}.free-prepared-match-page .c-next-match-info>div:first-child{grid-column:1/-1}.free-prepared-match-page .c-next-match-info>div{padding:8px;min-width:0;overflow-wrap:anywhere}.free-prepared-match-page .c-next-match-action{padding:0;border:0;background:transparent}.free-prepared-match-page .c-next-match-action button{min-height:42px}}
</style>
