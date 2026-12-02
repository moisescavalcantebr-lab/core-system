<?php
declare(strict_types=1);
ini_set('display_errors', 1);
error_reporting(E_ALL);

require __DIR__ . '/../../../app/bootstrap/project_bootstrap.php';

requireProjectAdmin();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit('Metodo invalido');
}

csrf_verify();

function teamEnsureBaseSchema(PDO $pdo): void
{
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS team_profile (
            id INT AUTO_INCREMENT PRIMARY KEY,
            name VARCHAR(150) NOT NULL DEFAULT 'Meu Time',
            short_name VARCHAR(80) NULL,
            team_type ENUM('futsal','society','beach','field','other','custom') DEFAULT 'field',
            starters_count INT DEFAULT 11,
            reserves_count INT DEFAULT 7,
            custom_slots_json JSON NULL,
            city VARCHAR(100) NULL,
            venue VARCHAR(150) NULL,
            primary_color VARCHAR(20) NULL,
            secondary_color VARCHAR(20) NULL,
            responsible_name VARCHAR(150) NULL,
            notes TEXT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP NULL ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    $pdo->exec("INSERT INTO team_profile (id, name) VALUES (1, 'Meu Time') ON DUPLICATE KEY UPDATE id = id");
}

function teamEnsureCustomSchema(PDO $pdo): void
{
    teamEnsureBaseSchema($pdo);

    $columns = $pdo->query("SHOW COLUMNS FROM team_profile")->fetchAll(PDO::FETCH_COLUMN);

    if (!in_array('custom_slots_json', $columns, true)) {
        $pdo->exec("ALTER TABLE team_profile ADD COLUMN custom_slots_json JSON NULL AFTER reserves_count");
    }

    $pdo->exec("ALTER TABLE team_profile MODIFY COLUMN team_type ENUM('futsal','society','beach','field','other','custom') DEFAULT 'field'");
}

teamEnsureCustomSchema($pdo);
require_once __DIR__ . '/formations_helpers.php';
teamEnsureFormationsSchema($pdo);

$currentTeam = $pdo->query("SELECT * FROM team_profile WHERE id = 1 LIMIT 1")->fetch(PDO::FETCH_ASSOC) ?: [];
$formationNames = [];
foreach (['time_1', 'time_2'] as $key) {
    $value = $_POST[$key.'_name'] ?? teamFormationName($currentTeam, $key);
    if (!is_string($value) || !preg_match('/^.{0,80}$/us', trim($value))) {
        flash('error', 'O nome de cada time deve ter no maximo 80 caracteres.');
        redirect(PROJECT_URL . '/admin/meu_time/config.php');
    }
    $formationNames[$key] = trim($value) ?: ($key === 'time_1' ? 'Time 1' : 'Time 2');
}
$currentCustomSlotsJson = $currentTeam['custom_slots_json'] ?? null;
$teamType = 'custom';
$setupByType = [
    'field' => ['starters' => 11, 'reserves' => 8],
    'society' => ['starters' => 7, 'reserves' => 7],
    'futsal' => ['starters' => 5, 'reserves' => 7],
    'beach' => ['starters' => 5, 'reserves' => 7],
    'custom' => ['starters' => 11, 'reserves' => 8],
];
$teamSetup = $setupByType[$teamType] ?? $setupByType['field'];
$startersCount = (int)($_POST['starters_count'] ?? $teamSetup['starters']);
$reservesCount = (int)($_POST['reserves_count'] ?? $teamSetup['reserves']);
$startersCount = max(1, min(11, $startersCount));
$friendlyCardsEnabled = ($_POST['friendly_cards_enabled'] ?? '0') === '0' ? '0' : '1';
$customSlotsInput = is_array($_POST['custom_slots'] ?? null) ? $_POST['custom_slots'] : [];
$customSlots = [];

foreach (['GO', 'ZC1', 'ZC2', 'LE', 'LD', 'VOL1', 'VOL2', 'MAT1', 'MAT2', 'PTE', 'PTD', 'CA1', 'CA2'] as $code) {
    if (count($customSlots) >= $startersCount) {
        break;
    }

    if (!empty($customSlotsInput[$code])) {
        $customSlots[$code] = 1;
    }
}

$currentCustomSlotsJson = $customSlots ? json_encode($customSlots, JSON_UNESCAPED_UNICODE) : $currentCustomSlotsJson;

$startersCount = max(1, min(11, $startersCount));
$reservesCount = max(0, min(8, $reservesCount));

$pdo->beginTransaction();
$currentTeam = $pdo->query('SELECT * FROM team_profile WHERE id=1 FOR UPDATE')->fetch(PDO::FETCH_ASSOC);
$pdo->query("SELECT id FROM team_roster WHERE status='active' ORDER BY id FOR UPDATE")->fetchAll();
require_once __DIR__.'/configuration_helpers.php';
// An older form may omit positions: still honor a reduced starter count.
if (!$customSlots) {
    $existingSlots=teamNormalizeCustomSlots(json_decode((string)$currentCustomSlotsJson,true)?:[]);
    if (!$existingSlots) foreach(teamFormationSlots($currentTeam)as$slot)$existingSlots[$slot['code']]=1;
    $currentCustomSlotsJson=json_encode(array_slice($existingSlots,0,$startersCount,true),JSON_THROW_ON_ERROR);
}
$nextTeam=array_replace($currentTeam,['team_type'=>$teamType,'starters_count'=>$startersCount,'reserves_count'=>$reservesCount,'custom_slots_json'=>$currentCustomSlotsJson,'time_1_name'=>$formationNames['time_1'],'time_2_name'=>$formationNames['time_2']]);
$roster=teamLoadFormationRoster($pdo);
$rosterPlan=teamConfigurationRosterPlan($roster,$currentTeam,$nextTeam);
$confirmationDigest=hash_hmac('sha256',json_encode([$nextTeam,$roster],JSON_THROW_ON_ERROR),(string)$_SESSION['_csrf']);
if ($rosterPlan['removed'] && (!is_string($_POST['roster_adjustment_confirmation']??null)||!hash_equals($confirmationDigest,$_POST['roster_adjustment_confirmation']))) {
    $pdo->rollBack();
    require __DIR__.'/configuration_confirmation.php';
    exit;
}
$releaseSelection=$pdo->prepare("UPDATE team_roster SET status='inactive',selection_role='starter',slot_group=NULL,slot_index=NULL,field_position_code=NULL WHERE id=?");
foreach($rosterPlan['removed']as$member)$releaseSelection->execute([$member['id']]);
$retainSelection=$pdo->prepare('UPDATE team_roster SET slot_group=?,slot_index=?,field_position_code=? WHERE id=?');
foreach($rosterPlan['retained']as$member)$retainSelection->execute([$member['group'],$member['index'],$member['code'],$member['id']]);

$stmt = $pdo->prepare("
    UPDATE team_profile
    SET name = ?, short_name = ?, team_type = ?, starters_count = ?, reserves_count = ?, custom_slots_json = ?, city = ?, venue = ?, responsible_name = ?, time_1_name = ?, time_2_name = ?
    WHERE id = 1
");
$stmt->execute([
    trim((string)($_POST['name'] ?? 'Meu Time')) ?: 'Meu Time',
    trim((string)($_POST['short_name'] ?? '')) ?: null,
    $teamType,
    $startersCount,
    $reservesCount,
    $currentCustomSlotsJson,
    trim((string)($_POST['city'] ?? '')) ?: null,
    trim((string)($_POST['venue'] ?? '')) ?: null,
    trim((string)($_POST['responsible_name'] ?? '')) ?: null,
    $formationNames['time_1'],
    $formationNames['time_2'],
]);
$pdo->commit();

if (teamFriendlyCardsAllowed() && function_exists('setSetting')) {
    setSetting('friendly_cards_enabled', $friendlyCardsEnabled, 'meu_time');
}

flash('success', 'Time atualizado.'.($rosterPlan['removed']?' '.count($rosterPlan['removed']).' jogador(es) voltaram aos disponíveis.':''));
redirect(PROJECT_URL . '/admin/meu_time/index.php');
