<?php
$competition = $competition ?? [];
$formAction = $formAction ?? PROJECT_URL . '/admin/competicoes/store.php';
$submitLabel = $submitLabel ?? 'Salvar Competicao';
$championshipMode = !empty($championshipMode);

$context = (string)($competition['context'] ?? 'external');
$type = (string)($competition['type'] ?? 'tournament');
$status = (string)($competition['status'] ?? 'active');
$isChampionship=$championshipMode||$type==='championship';
$isCreating=empty($competition['id']);
$trackingStart=(string)($competition['tracking_start']??'beginning');
$limitedEdit = !empty($hasRelatedData);

$externalTypes = [
    'championship' => 'Campeonato',
    'cup' => 'Copa',
    'league' => 'Liga',
    'tournament' => 'Torneio',
    'friendly' => 'Amistoso',
    'challenge' => 'Desafio',
    'ranking' => 'Ranking',
    'other' => 'Outro',
];

$allowedExternalTypes = projectPlanList('external_competition_types', array_keys($externalTypes));
if(competitionFreeFriendlyOnly()){$allowedExternalTypes=['friendly'];$championshipMode=false;}
$externalTypes = array_intersect_key($externalTypes, array_flip($allowedExternalTypes));

$internalTypes = [
    'training' => 'Treino',
];

if (competitionFreeFriendlyOnly()||(!competitionTrainingAvailable($pdo) && empty($competition['id']))) {
    $internalTypes = [];
}

$hasInternalOption = !empty($internalTypes);

if (!$hasInternalOption && $context === 'internal') {
    $context = 'external';
}

if ($context === 'external' && !array_key_exists($type, $externalTypes)) {
    $type = array_key_first($externalTypes) ?: 'friendly';
}

$seasonTypes = ['championship', 'cup', 'league', 'tournament', 'challenge', 'ranking', 'other'];
?>

<form action="<?= htmlspecialchars($formAction) ?>" method="POST" class="c-card football-form <?= !competitionFreeFriendlyOnly()?'football-start-competition-form':'' ?>">
    <?= csrf_field(); ?>

    <header class="football-form-section-title"><h2>Dados da competição</h2><p>Identificação e período dos jogos.</p></header>

    <div class="c-form-grid">
        <div class="c-form-group">
            <label>Nome</label>
            <input type="text" name="name" class="c-input" value="<?= htmlspecialchars((string)($competition['name'] ?? '')) ?>" required>
        </div>

        <input type="hidden" name="context" id="competitionContext" value="<?= $type==='training'?'internal':'external' ?>">
        <?php if ($championshipMode): ?><input type="hidden" name="type" value="championship"><?php if($isCreating): ?><input type="hidden" name="status" value="<?= htmlspecialchars($status) ?>"><?php endif; ?><?php endif; ?>

        <?php if (!$championshipMode): ?>
            <div class="c-form-group">
                <label>Tipo</label>
                <select name="type" class="c-input" id="competitionType" <?= $limitedEdit ? 'disabled' : '' ?>>
                    <?php foreach ($externalTypes as $value => $label): ?>
                        <option
                            value="<?= htmlspecialchars($value) ?>"
                            data-context="external"
                            data-season="<?= in_array($value, $seasonTypes, true) ? '1' : '0' ?>"
                            <?= $context === 'external' && $type === $value ? 'selected' : '' ?>
                        >
                            <?= htmlspecialchars($label) ?>
                        </option>
                    <?php endforeach; ?>
                    <?php foreach ($internalTypes as $value => $label): ?>
                        <option
                            value="<?= htmlspecialchars($value) ?>"
                            data-context="internal"
                            data-season="0"
                            <?= $context === 'internal' && $type === $value ? 'selected' : '' ?>
                        >
                            <?= htmlspecialchars($label) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <?php if ($limitedEdit): ?>
                    <input type="hidden" name="type" value="<?= htmlspecialchars($type) ?>">
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </div>

    <div class="c-form-grid">
        <input type="hidden" name="season" value="<?= htmlspecialchars((string)($competition['season']??'')) ?>">
        <?php if($isChampionship): ?>
        <?php if($isCreating): ?><div class="c-form-group"><label for="tracking-start">Como iniciar o campeonato?</label><select id="tracking-start" name="tracking_start" class="c-input"><option value="beginning">Desde o início</option><option value="in_progress">Campeonato em andamento</option></select></div><?php else: ?><div class="c-form-group"><label>Ponto de partida</label><p><?= $trackingStart==='in_progress'?'Campeonato em andamento':'Desde o início' ?> · <?= (int)($competition['initial_points']??0) ?> ponto(s) iniciais</p></div><?php endif; ?>
        <div class="c-form-group"><label for="official-position"><?= $isCreating?'Posição inicial do time':'Posição oficial do meu time' ?></label><input id="official-position" type="number" name="official_position" class="c-input" min="1" max="9999" step="1" value="<?= $isCreating?'1':htmlspecialchars((string)($competition['official_position']??'')) ?>" <?= $isCreating?'readonly required':'' ?>></div>
        <?php if($isCreating): ?><div class="c-form-group"><label for="initial-points">Pontuação inicial</label><input id="initial-points" name="initial_points" class="c-input" type="number" min="0" max="99999" step="1" value="0" readonly required><small>Os pontos das partidas conferidas serão somados a esse valor.</small></div><?php endif; ?>
        <?php endif; ?>

        <div class="c-form-group">
            <label>Início</label>
            <input type="date" name="starts_at" class="c-input" value="<?= htmlspecialchars((string)($competition['starts_at'] ?? '')) ?>" <?= $limitedEdit ? 'disabled' : '' ?>>
            <?php if ($limitedEdit): ?>
                <input type="hidden" name="starts_at" value="<?= htmlspecialchars((string)($competition['starts_at'] ?? '')) ?>">
            <?php endif; ?>
        </div>

        <div class="c-form-group">
            <label>Fim</label>
            <input type="date" name="ends_at" class="c-input" value="<?= htmlspecialchars((string)($competition['ends_at'] ?? '')) ?>" <?= $limitedEdit ? 'disabled' : '' ?>>
            <?php if ($limitedEdit): ?>
                <input type="hidden" name="ends_at" value="<?= htmlspecialchars((string)($competition['ends_at'] ?? '')) ?>">
            <?php endif; ?>
        </div>

        <?php if (!$championshipMode || !$isCreating): ?>
            <div class="c-form-group">
                <label>Status</label>
                <select name="status" class="c-input" <?= $limitedEdit ? 'disabled' : '' ?>>
                    <option value="active" <?= $status === 'active' ? 'selected' : '' ?>>Ativa</option>
                    <option value="draft" <?= $status === 'draft' ? 'selected' : '' ?>>Rascunho</option>
                    <option value="finished" <?= $status === 'finished' ? 'selected' : '' ?>>Finalizada</option>
                    <option value="canceled" <?= $status === 'canceled' ? 'selected' : '' ?>>Cancelada</option>
                </select>
                <?php if ($limitedEdit): ?>
                    <input type="hidden" name="status" value="<?= htmlspecialchars($status) ?>">
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </div>

    <?php if ($championshipMode): ?>
        <div class="c-competition-context-note">
            O campeonato usa o Meu Time como base da escalação e permite manter uma agenda separada do Amistoso.
        </div>
    <?php else: ?>
        <div class="c-competition-context-note" id="externalNote">
            Competição externa direciona o fluxo para jogos do Meu Time contra outros times.
        </div>

        <div class="c-competition-context-note" id="internalNote" style="display:none;">
            Competição interna direciona o fluxo para disputas entre jogadores ou equipes internas.
        </div>
    <?php endif; ?>

    <div class="c-form-group">
        <label>Observações</label>
        <textarea name="notes" class="c-input" rows="3" <?= $limitedEdit ? 'disabled' : '' ?>><?= htmlspecialchars((string)($competition['notes'] ?? '')) ?></textarea>
        <?php if ($limitedEdit): ?>
            <input type="hidden" name="notes" value="<?= htmlspecialchars((string)($competition['notes'] ?? '')) ?>">
        <?php endif; ?>
    </div>

    <button class="c-btn-secondary"><?= htmlspecialchars($submitLabel) ?></button>
</form>

<style>
.c-competition-context-note {
    margin: 0 0 14px;
    padding: 10px;
    border: 1px solid var(--border-color, rgba(255,255,255,.15));
    background: rgba(255,255,255,.03);
    font-size: 12px;
    opacity: .86;
}
</style>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const context=document.getElementById('competitionContext'),type=document.getElementById('competitionType');
    const externalNote=document.getElementById('externalNote'),internalNote=document.getElementById('internalNote');
    const syncContext=()=>{const internal=type?type.value==='training':context?.value==='internal';if(context)context.value=internal?'internal':'external';if(externalNote)externalNote.style.display=internal?'none':'';if(internalNote)internalNote.style.display=internal?'':'none';};
    type?.addEventListener('change',syncContext);syncContext();
    const mode=document.getElementById('tracking-start'),position=document.getElementById('official-position'),points=document.getElementById('initial-points');
    if(mode&&position&&points){const drafts={position:'',points:''};const syncStart=()=>{const ongoing=mode.value==='in_progress';position.readOnly=!ongoing;points.readOnly=!ongoing;if(ongoing){position.value=drafts.position;points.value=drafts.points;}else{position.value='1';points.value='0';}};mode.addEventListener('change',syncStart);position.addEventListener('input',()=>{if(mode.value==='in_progress')drafts.position=position.value;});points.addEventListener('input',()=>{if(mode.value==='in_progress')drafts.points=points.value;});syncStart();}
});
</script>

<style>
.football-start-competition-form{display:grid;gap:18px;border-radius:10px;padding:20px}
.football-start-competition-form .c-form-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,240px),1fr));gap:16px}
.football-start-competition-form .c-form-group{display:grid;gap:7px;min-width:0}
.football-start-competition-form .c-input{width:100%;box-sizing:border-box;min-width:0;min-height:42px;border-radius:7px}
.football-start-competition-form label{font-size:12px;color:var(--text-secondary)}
.football-start-competition-form .c-btn-secondary{min-height:42px;border-radius:7px;justify-self:start}
@media(max-width:600px){.football-start-competition-form{padding:16px}}
</style>
