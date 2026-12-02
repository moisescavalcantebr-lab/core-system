<?php
declare(strict_types=1);
ini_set('display_errors', 1);
error_reporting(E_ALL);

require __DIR__ . '/../../../app/bootstrap/project_bootstrap.php';
require __DIR__ . '/plan_fallback.php';
require_once __DIR__ . '/competition_helpers.php';

requireProjectAdmin();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit('Metodo invalido');
}

csrf_verify();
competitionEnsureTrackingSchema($pdo);
try {
    $starting=($_POST['type']??'')==='championship'?competitionStartingState($_POST):['tracking_start'=>'beginning','initial_points'=>0,'official_position'=>null];
    $officialPosition=$starting['official_position'];
} catch (InvalidArgumentException $e) {
    flash('error', $e->getMessage());
    redirect(PROJECT_URL . '/admin/competicoes/index.php');
}

function competitionStoreProjectPlanIsStart(PDO $pdo): bool
{
    if(function_exists('footballPlanIsFree'))return !footballPlanIsFree();
    if (function_exists('projectPlanName')) {
        $planName = strtolower(projectPlanName());
        if (!str_contains($planName, 'gratis')) {
            return true;
        }
    }

    if (defined('PROJECT_PATH')) {
        $projectSlug = basename((string)PROJECT_PATH);
        try {
            $stmt = $pdo->prepare("
                SELECT pl.name
                FROM core.projects pr
                INNER JOIN core.plans pl ON pl.id = pr.plan_id
                WHERE pr.slug = ?
                LIMIT 1
            ");
            $stmt->execute([$projectSlug]);
            $planName = strtolower((string)$stmt->fetchColumn());

            if ($planName !== '' && !str_contains($planName, 'gratis')) {
                return true;
            }
        } catch (Throwable $e) {
            // Projetos sem Core seguem as regras do helper do plano.
        }
    }

    return false;
}

$name = trim((string)($_POST['name'] ?? ''));
$context = in_array($_POST['context'] ?? '', ['external', 'internal'], true) ? $_POST['context'] : 'external';
$type = in_array($_POST['type'] ?? '', ['championship','cup','league','tournament','friendly','training','challenge','ranking','other'], true) ? $_POST['type'] : 'tournament';
$context=$type==='training'?'internal':'external';
$status = in_array($_POST['status'] ?? '', ['draft','active','finished','canceled'], true) ? $_POST['status'] : 'active';
$startsAt = trim((string)($_POST['starts_at'] ?? '')) ?: null;
$endsAt = in_array($type, ['friendly','training','championship'], true) ? null : (trim((string)($_POST['ends_at'] ?? '')) ?: null);
$notes = trim((string)($_POST['notes'] ?? '')) ?: null;
if(competitionFreeFriendlyOnly()&&($context!=='external'||$type!=='friendly')){
    flash('error','O Plano Gratis permite apenas Amistoso.');redirect(PROJECT_URL.'/admin/competicoes/index.php');
}

if ($name === '') {
    flash('error', 'Nome obrigatorio.');
    redirect(PROJECT_URL . '/admin/competicoes/index.php');
}

if ($context === 'internal') {
    if (!competitionTrainingAvailable($pdo)) {
        flash('error', 'Ative os dois times em Meu Time para criar um treino.');
        redirect(PROJECT_URL . '/admin/competicoes/index.php');
    }

    $type = 'training';
} elseif ($type === 'training') {
    $type = 'tournament';
}

if ($context === 'external') {
    $allowedTypes = projectPlanList('external_competition_types', ['friendly','championship','cup','league','tournament']);

    if (!in_array($type, $allowedTypes, true)) {
        flash('error', projectPlanName() . ' permite apenas os tipos de competicao liberados no plano.');
        redirect(PROJECT_URL . '/admin/competicoes/index.php');
    }
}

if ($context === 'external' && $type === 'championship') {
    if (!competitionStoreProjectPlanIsStart($pdo)) {
        flash('error', 'Campeonato esta disponivel a partir do Plano Start.');
        redirect(PROJECT_URL . '/admin/competicoes/index.php');
    }

    $status = 'active';
    $stmt = $pdo->prepare("
        SELECT COUNT(*)
        FROM competitions
        WHERE context = 'external'
          AND type = 'championship'
          AND status IN ('draft', 'active')
    ");
    $stmt->execute();

    if ((int)$stmt->fetchColumn() > 0) {
        flash('error', 'Ja existe um campeonato aberto. Finalize ou cancele o campeonato atual antes de criar outro.');
        redirect(PROJECT_URL . '/admin/competicoes/index.php');
    }
}

if(in_array($type,['training','friendly'],true)){
    $status='active';
    if((int)$pdo->query("SELECT COUNT(*) FROM competitions WHERE type='$type' AND status IN ('draft','active')")->fetchColumn()){
        flash('error',$type==='friendly'?'Ja existe um amistoso aberto. Finalize o amistoso atual antes de criar outro.':'Ja existe um treino aberto. Finalize ou cancele o treino atual antes de criar outro.');redirect(PROJECT_URL.'/admin/competicoes/index.php');
    }
}
if ($type!=='friendly' && in_array($status, ['draft', 'active'], true)) {
    $openLimit = projectPlanLimit('competitions_open', 3);
    if (competitionOpenCount($pdo) >= $openLimit) {
        flash('error', 'Limite de ' . $openLimit . ' competicao aberta atingido neste plano. Finalize ou cancele uma competicao para criar outra.');
        redirect(PROJECT_URL . '/admin/competicoes/index.php');
    }
}

$cardsEnabled=$type==='championship'?(int)(($_POST['cards_enabled']??(function_exists('getSetting')?getSetting('friendly_cards_enabled','0'):'0'))==='1'):null;
$classificationFields=null;
if($type==='championship'&&($_POST['create_classification']??'')==='1'){
    if(!is_file(PROJECT_PATH.'/modules/classificacao/module.json')||!is_file(__DIR__.'/../classificacao/fields.php')){flash('error','Instale Classificacao para adicionar a tabela.');redirect(PROJECT_URL.'/admin/competicoes/index.php');}
    require_once __DIR__.'/../classificacao/fields.php';
    $submitted=$_POST['classification_fields']??[];
    if(!is_array($submitted)){http_response_code(422);exit('Colunas invalidas.');}
    $allowed=array_keys(classificationFieldsForCompetition(['context'=>'external','type'=>'championship','cards_enabled'=>$cardsEnabled]));
    $classificationFields=array_values(array_unique(array_merge(['name'],array_intersect($allowed,$submitted))));
}
try{
$pdo->beginTransaction();
if(in_array($type,['training','friendly'],true)){
    $pdo->query('SELECT id FROM team_profile WHERE id=1 FOR UPDATE')->fetchColumn();
    if((int)$pdo->query("SELECT COUNT(*) FROM competitions WHERE type='$type' AND status IN ('draft','active')")->fetchColumn())throw new DomainException($type==='friendly'?'Ja existe um amistoso aberto.':'Ja existe um treino aberto.');
}
$stmt = $pdo->prepare("
    INSERT INTO competitions (name, context, type, season, status, starts_at, ends_at, notes, official_position, tracking_start, initial_points, cards_enabled)
    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
");
$stmt->execute([
    $name,
    $context,
    $type,
    null,
    $status,
    $startsAt,
    $endsAt,
    $notes,
    $context === 'external' && $type === 'championship' ? $officialPosition : null,
    $starting['tracking_start'],
    $starting['initial_points'],
    $cardsEnabled,
]);

$newCompetitionId=(int)$pdo->lastInsertId();
if($classificationFields!==null){$q=$pdo->prepare("INSERT INTO classification_tables(competition_id,name,active_fields,sort_field,sort_direction,status) VALUES(?,?,?,'points','desc','active')");$q->execute([$newCompetitionId,$name,json_encode($classificationFields)]);}
$pdo->commit();
}catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();flash('error',$e instanceof DomainException?$e->getMessage():'Nao foi possivel criar a competicao. Nenhum cadastro foi concluido.');redirect(PROJECT_URL.'/admin/competicoes/index.php');}
flash('success', 'Competicao criada com sucesso.');
redirect(PROJECT_URL.'/admin/competicoes/view.php?id='.$newCompetitionId);
