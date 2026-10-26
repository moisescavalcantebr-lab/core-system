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

    <?php if($isChampionship): ?><div class="c-form-group"><label for="championship-cards">Cartões neste campeonato</label><select class="c-input" id="championship-cards" name="cards_enabled"><option value="0" <?= !competitionCardsEnabled($competition)?'selected':'' ?>>Desativados</option><option value="1" <?= competitionCardsEnabled($competition)?'selected':'' ?>>Registrar cartões do Meu Time</option></select><small>Esta escolha vale somente para este campeonato. Cada cartão fica vinculado ao jogador e conta uma vez no total do time.</small></div><?php endif; ?>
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

    <?php if($isCreating&&!competitionFreeFriendlyOnly()&&is_file(PROJECT_PATH.'/modules/classificacao/module.json')&&is_file(__DIR__.'/../classificacao/fields.php')): require_once __DIR__.'/../classificacao/fields.php'; ?>
    <section class="championship-table-setup" id="championshipTableSetup" <?= !$isChampionship?'hidden':'' ?>>
      <header class="football-form-section-title"><h2>Classificação do Meu Time</h2><p>A tabela acompanha somente o seu time neste campeonato. Os resultados vêm das partidas conferidas.</p></header>
      <label class="classification-choice"><input type="checkbox" name="create_classification" value="1" id="createClassification"> Adicionar tabela de classificação</label>
      <fieldset id="classificationInitialFields" hidden disabled><legend>Colunas da tabela</legend><div class="classification-column-options">
      <?php foreach(classificationFieldsForCompetition(['context'=>'external','type'=>'championship','cards_enabled'=>1])as$key=>$field):if(in_array($key,['group_name','notes'],true))continue; ?><label <?= in_array($key,['yellow_cards','red_cards'],true)?'data-classification-card-column':'' ?>><input type="checkbox" name="classification_fields[]" value="<?= $key ?>" <?= in_array($key,['name','position','points','played','wins','draws','losses','goals_for','goals_against','balance'],true)?'checked':'' ?> <?= $key==='name'?'disabled':'' ?>> <?= htmlspecialchars($field['label']) ?></label><?php endforeach; ?>
      </div><p>Sem resultados, os indicadores aparecem como “—”. Depois da primeira partida conferida, zero indica que não houve ocorrências.</p></fieldset>
    </section>
    <style>.championship-table-setup{border:1px solid var(--border-color,#334155);border-radius:10px;padding:16px}.championship-table-setup[hidden]{display:none}.classification-column-options{display:grid;grid-template-columns:repeat(auto-fit,minmax(140px,1fr));gap:12px}.classification-choice,.classification-column-options label{display:flex;gap:8px;align-items:center}.championship-table-setup fieldset{border:0;margin:16px 0 0;padding:0}.championship-table-setup legend{margin-bottom:12px}.championship-table-setup p{font-size:12px;color:var(--text-secondary,#94a3b8)}</style>
    <script>document.addEventListener('DOMContentLoaded',()=>{const section=document.getElementById('championshipTableSetup'),toggle=document.getElementById('createClassification'),fields=document.getElementById('classificationInitialFields'),type=document.getElementById('competitionType');const sync=()=>{const available=!type||type.value==='championship';section.hidden=!available;fields.hidden=!available||!toggle.checked;fields.disabled=!available||!toggle.checked;toggle.disabled=!available;};toggle.addEventListener('change',sync);type?.addEventListener('change',sync);const cards=document.getElementById('championship-cards');const syncCards=()=>section.querySelectorAll('[data-classification-card-column]').forEach(label=>{const enabled=cards?.value==='1';label.hidden=!enabled;label.style.display=enabled?'':'none';label.querySelector('input').disabled=!enabled;});cards?.addEventListener('change',syncCards);sync();syncCards();});</script>
    <?php endif; ?>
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
