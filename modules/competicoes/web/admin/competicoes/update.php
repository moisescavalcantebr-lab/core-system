<?php
declare(strict_types=1);
ini_set('display_errors', 1);
error_reporting(E_ALL);

require __DIR__ . '/../../../app/bootstrap/project_bootstrap.php';
require __DIR__ . '/competition_helpers.php';

requireProjectAdmin();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit('Metodo invalido');
}

csrf_verify();
competitionEnsureTrackingSchema($pdo);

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

$id = (int)($_GET['id'] ?? 0);
$name = trim((string)($_POST['name'] ?? ''));
$context = in_array($_POST['context'] ?? '', ['external', 'internal'], true) ? $_POST['context'] : 'external';
$type = in_array($_POST['type'] ?? '', ['championship','cup','league','tournament','friendly','training','challenge','ranking','other'], true) ? $_POST['type'] : 'tournament';
$context=$type==='training'?'internal':'external';
$status = in_array($_POST['status'] ?? '', ['draft','active','finished','canceled'], true) ? $_POST['status'] : 'active';
$startsAt = trim((string)($_POST['starts_at'] ?? '')) ?: null;
$endsAt = trim((string)($_POST['ends_at'] ?? '')) ?: null;
$notes = trim((string)($_POST['notes'] ?? '')) ?: null;
if(competitionFreeFriendlyOnly()&&($context!=='external'||$type!=='friendly')){
    flash('error','O Plano Gratis permite apenas Amistoso.');redirect(PROJECT_URL.'/admin/competicoes/index.php');
}

if ($id <= 0 || $name === '') {
    flash('error', 'Dados invalidos.');
    redirect(PROJECT_URL . '/admin/competicoes/index.php');
}

if ($context === 'internal') {
    $type = 'training';
} elseif ($type === 'training') {
    $type = 'tournament';
}

$stmt = $pdo->prepare("SELECT * FROM competitions WHERE id = ? LIMIT 1");
$stmt->execute([$id]);
$competition = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$competition) {
    flash('error', 'Competicao nao encontrada.');
    redirect(PROJECT_URL . '/admin/competicoes/index.php');
}
if(competitionFreeFriendlyOnly()&&(($competition['context']??'')!=='external'||($competition['type']??'')!=='friendly')){
    flash('error','O Plano Gratis permite apenas Amistoso.');redirect(PROJECT_URL.'/admin/competicoes/index.php');
}

if(in_array($competition['type']??'',['championship','training','friendly'],true)&&$competition['status']==='finished'){flash('error','Competicao finalizada fica preservada para consulta.');redirect(PROJECT_URL.'/admin/competicoes/view.php?id='.$id);}
if(in_array($competition['type']??'',['championship','training','friendly'],true)&&$status==='finished'){redirect(PROJECT_URL.'/admin/competicoes/finish.php?id='.$id);}

if($type==='friendly'&&($competition['type']??'')!=='friendly'){flash('error','Crie um amistoso separado para manter os registros de cada modalidade.');redirect(PROJECT_URL.'/admin/competicoes/index.php');}
$hasRelatedData = competitionRelatedCount($pdo, $id) > 0;
if(in_array($competition['type']??'', ['friendly','training','championship'], true)||in_array($type, ['friendly','training','championship'], true))$endsAt=$competition['ends_at']??null;
// A friendly workspace keeps its category and lifecycle when renamed.
if(($competition['type']??'')==='friendly')$hasRelatedData=true;
if(!$hasRelatedData&&$type==='training'&&in_array($status,['draft','active'],true)){
    $q=$pdo->prepare("SELECT COUNT(*) FROM competitions WHERE context='internal' AND type='training' AND status IN ('draft','active') AND id<>?");$q->execute([$id]);
    if((int)$q->fetchColumn()){flash('error','Ja existe um treino aberto. Finalize ou cancele o treino atual antes de abrir outro.');redirect(PROJECT_URL.'/admin/competicoes/index.php');}
}
if (!$hasRelatedData && $context === 'internal' && ($competition['context'] ?? '') !== 'internal' && !competitionTrainingAvailable($pdo)) {
    flash('error', 'Ative os dois times em Meu Time para criar um treino.');
    redirect(PROJECT_URL . '/admin/competicoes/index.php');
}
try {
    $officialPosition = $competition['official_position'] ?? null; // Preserve legacy data; manual position is no longer accepted.
} catch (InvalidArgumentException $e) {
    flash('error', $e->getMessage());
    redirect(PROJECT_URL . '/admin/competicoes/edit.php?id=' . $id);
}

if ($hasRelatedData) {
    $stmt = $pdo->prepare("
        UPDATE competitions
        SET name = ?, season = ?, official_position = ?
        WHERE id = ? AND (type <> 'friendly' OR status NOT IN ('finished','canceled'))
    ");
    $stmt->execute([
        $name,
        $competition['season']??null,
        ($competition['type'] ?? '') === 'championship' ? $officialPosition : null,
        $id,
    ]);
} else {
    $stmt = $pdo->prepare("
        UPDATE competitions
        SET name = ?, context = ?, type = ?, season = ?, status = ?, starts_at = ?, ends_at = ?, notes = ?, official_position = ?
        WHERE id = ? AND (type <> 'friendly' OR status NOT IN ('finished','canceled'))
    ");
    $stmt->execute([
        $name,
        $context,
        $type,
        $competition['season']??null,
        $status,
        $startsAt,
        $endsAt,
        $notes,
        $context === 'external' && $type === 'championship' ? $officialPosition : null,
        $id,
    ]);
}

if(($competition['type']??'')==='championship'&&isset($_POST['cards_enabled'])){$pdo->prepare('UPDATE competitions SET cards_enabled=? WHERE id=?')->execute([(int)($_POST['cards_enabled']==='1'),$id]);}
flash('success', 'Competicao atualizada.');
redirect(PROJECT_URL . '/admin/competicoes/index.php');
