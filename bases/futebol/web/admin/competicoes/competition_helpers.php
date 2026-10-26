<?php
declare(strict_types=1);

function competitionFreeFriendlyOnly(): bool
{
    return function_exists('footballPlanIsFree')&&footballPlanIsFree();
}

function competitionEnsureTrackingSchema(PDO $pdo): void
{
    $columns = $pdo->query('SHOW COLUMNS FROM competitions')->fetchAll(PDO::FETCH_COLUMN);
    if (!in_array('official_position', $columns, true)) {
        $pdo->exec('ALTER TABLE competitions ADD COLUMN official_position INT UNSIGNED NULL');
    }
    foreach(['cards_enabled'=>'TINYINT(1) NULL DEFAULT NULL','finished_at'=>'DATETIME NULL','closed_snapshot'=>'JSON NULL','tracking_start'=>"ENUM('beginning','in_progress') NOT NULL DEFAULT 'beginning'",'initial_points'=>'INT UNSIGNED NOT NULL DEFAULT 0'] as $column=>$definition)if(!in_array($column,$columns,true))$pdo->exec('ALTER TABLE competitions ADD COLUMN '.$column.' '.$definition);
}

function competitionTrainingAvailable(PDO $pdo): bool
{
    try {
        $helper = __DIR__.'/../meu_time/formations_helpers.php';
        if (!is_file($helper)) return false;
        require_once $helper;
        if (!teamSecondFormationAllowed()) return false;
        return (int)$pdo->query('SELECT formations_count FROM team_profile WHERE id=1')->fetchColumn() === 2
            && is_file(__DIR__.'/../meu_time/lineup_helpers.php');
    } catch (Throwable $e) {
        return false;
    }
}

function competitionOfficialPosition(mixed $value): ?int
{
    if ($value === null || $value === '') return null;
    if (!is_scalar($value) || !preg_match('/^[1-9][0-9]{0,3}$/', (string)$value)) {
        throw new InvalidArgumentException('Informe uma posicao de 1 a 9999 ou deixe vazio.');
    }
    return (int)$value;
}

if (!function_exists('competitionIsDefaultFriendly')) {
    function competitionIsDefaultFriendly(array $competition): bool
    {
        return strtolower(trim((string)($competition['name'] ?? ''))) === 'amistoso'
            && (string)($competition['type'] ?? '') === 'friendly';
    }
}

/** Friendly/training are permanent team workspaces, not open championship slots. */
function competitionOpenCount(PDO $pdo): int
{
    return (int)$pdo->query("SELECT COUNT(*) FROM competitions WHERE status IN ('draft','active') AND NOT (context='external' AND type='friendly') AND NOT (context='internal' AND type='training')")->fetchColumn();
}

function competitionStartingState(array $input): array
{
    $mode=$input['tracking_start']??'beginning';
    if(!is_string($mode)||!in_array($mode,['beginning','in_progress'],true))throw new InvalidArgumentException('Escolha como deseja iniciar o acompanhamento.');
    if($mode==='beginning')return ['tracking_start'=>$mode,'initial_points'=>0,'official_position'=>1];
    $points=$input['initial_points']??null;
    if(!is_scalar($points)||!preg_match('/^(0|[1-9][0-9]{0,4})$/D',(string)$points))throw new InvalidArgumentException('Informe os pontos atuais entre 0 e 99999.');
    $position=competitionOfficialPosition($input['official_position']??null);
    if($position===null)throw new InvalidArgumentException('Informe a posicao atual do time.');
    return ['tracking_start'=>$mode,'initial_points'=>(int)$points,'official_position'=>$position];
}

function competitionRequireMutable(PDO $pdo,int $id): void
{
    $q=$pdo->prepare('SELECT type,status FROM competitions WHERE id=?');$q->execute([$id]);$competition=$q->fetch(PDO::FETCH_ASSOC);
    if(!$competition){http_response_code(404);exit('Competicao nao encontrada.');}
    if($competition['type']==='championship'&&$competition['status']==='finished'){
        flash('error','Campeonato finalizado fica preservado para consulta.');redirect(PROJECT_URL.'/admin/competicoes/view.php?id='.$id);
    }
}

function competitionCardsEnabled(array $competition): bool
{
    if(array_key_exists('cards_enabled',$competition)&&$competition['cards_enabled']!==null)return (int)$competition['cards_enabled']===1;
    if(!empty($competition['id']))return false; // Legacy competition stays off until explicitly enabled.
    return function_exists('getSetting')&&getSetting('friendly_cards_enabled','0')==='1';
}
