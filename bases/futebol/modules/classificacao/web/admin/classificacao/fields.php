<?php
require_once __DIR__.'/training_fields.php';

function classificationAvailableFields(): array
{
    return [
        'name' => ['label' => 'Jogador', 'type' => 'text'],
        'position' => ['label' => 'Posicao', 'type' => 'number'],
        'group_name' => ['label' => 'Grupo', 'type' => 'text'],
        'category' => ['label' => 'Categoria', 'type' => 'text'],
        'played' => ['label' => 'Jogos', 'type' => 'number'],
        'presences' => ['label' => 'Presencas', 'type' => 'number'],
        'presence_points' => ['label' => 'Pontos Presenca', 'type' => 'number'],
        'wins' => ['label' => 'Vitorias', 'type' => 'number'],
        'draws' => ['label' => 'Empates', 'type' => 'number'],
        'losses' => ['label' => 'Derrotas', 'type' => 'number'],
        'goals_for' => ['label' => 'Gols Pro', 'type' => 'number'],
        'goals_against' => ['label' => 'Gols Contra', 'type' => 'number'],
        'balance' => ['label' => 'Saldo', 'type' => 'number'],
        'points' => ['label' => 'Pontos', 'type' => 'number'],
        'score' => ['label' => 'Score', 'type' => 'number'],
        'percent' => ['label' => 'Aproveitamento', 'type' => 'number'],
        'attendance_percent' => ['label' => '% Presenca', 'type' => 'number'],
        'last_presence' => ['label' => 'Ultima Presenca', 'type' => 'text'],
        'yellow_cards'=>['label'=>'Amarelos','type'=>'number'],
        'red_cards'=>['label'=>'Vermelhos','type'=>'number'],
        'notes' => ['label' => 'Observacoes', 'type' => 'text'],
    ];
}

function classificationDefaultFields(?string $context = null): array
{
    if ($context === 'internal') {
        return ['position', 'name', 'field_position', 'played', 'points', 'wins', 'draws', 'losses', 'goals'];
    }

    return ['position', 'played', 'wins', 'draws', 'losses', 'balance', 'points'];
}

function classificationDecodeFields(?string $json): array
{
    $fields = json_decode((string)$json, true);

    if (!is_array($fields)) {
        return classificationDefaultFields();
    }

    return array_values(array_filter($fields, 'is_string'));
}

function classificationFieldValue(array $rowData, string $field): string
{
    $value = $rowData[$field] ?? '';

    if ($value === null || $value === '') {
        return '-';
    }

    return (string)$value;
}

function classificationRebuildInternalCompetition(PDO $pdo, int $competitionId, bool $refreshArchive = false): void
{
    if ($competitionId <= 0) {
        return;
    }

    $stmt = $pdo->prepare("SELECT id, context, type, status FROM competitions WHERE id = ? LIMIT 1");
    $stmt->execute([$competitionId]);
    $competition = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$competition || ($competition['context'] ?? '') !== 'internal' || (($competition['status']??'')==='finished' && !$refreshArchive)) {
        return;
    }

    $stmt = $pdo->prepare("SELECT * FROM classification_tables WHERE competition_id = ? AND status = 'active' ORDER BY id DESC LIMIT 1");
    $stmt->execute([$competitionId]);
    $trainingTable = $stmt->fetch(PDO::FETCH_ASSOC)?:[];
    $tableId = (int)($trainingTable['id']??0);

    if ($tableId <= 0) {
        return;
    }

    $matchesStmt = $pdo->prepare("
        SELECT id, score_a, score_b, match_date, created_at
        FROM matches
        WHERE competition_id = ?
          AND status = 'finished'
          AND score_a IS NOT NULL
          AND score_b IS NOT NULL
        ORDER BY COALESCE(match_date, created_at) ASC, id ASC
    ");
    $matchesStmt->execute([$competitionId]);
    $matches = $matchesStmt->fetchAll(PDO::FETCH_ASSOC);
    $totalMatches = count($matches);

    $players = [];
    $training=classificationIsTraining($competition);
    $eventQuery=null;
    if($training&&$pdo->query("SHOW TABLES LIKE 'live_match_events'")->fetchColumn())$eventQuery=$pdo->prepare("SELECT player_id,event_type,COUNT(*) total FROM live_match_events WHERE match_id=? AND revoked_at IS NULL GROUP BY player_id,event_type");

    foreach ($matches as $match) {
        $matchId = (int)$match['id'];
        $scoreA = (int)$match['score_a'];
        $scoreB = (int)$match['score_b'];
        $matchDate = (string)($match['match_date'] ?? $match['created_at'] ?? '');
        $playerEvents=[];if($eventQuery){$eventQuery->execute([$matchId]);foreach($eventQuery->fetchAll(PDO::FETCH_ASSOC)as$event)$playerEvents[(int)$event['player_id']][$event['event_type']]=(int)$event['total'];}

        $participantsStmt = $pdo->prepare("
            SELECT
                p.id AS player_id,
                ml.lineup_team,
                ml.status AS lineup_status,
                ma.status AS attendance_status,
                ma.points AS attendance_points,
                p.name,
                pp.code AS position_code,
                pp.name AS position_name
            FROM players p
            LEFT JOIN match_lineup ml ON ml.match_id = ? AND ml.player_id = p.id
            LEFT JOIN match_attendance ma ON ma.match_id = ? AND ma.player_id = p.id
            LEFT JOIN player_positions pp ON pp.id = p.position_id
            WHERE ml.player_id IS NOT NULL
               OR ma.player_id IS NOT NULL
            ORDER BY p.name ASC
        ");
        $participantsStmt->execute([$matchId, $matchId]);
        $participants = $participantsStmt->fetchAll(PDO::FETCH_ASSOC);

        if (empty($participants)) {
            $fallbackStmt = $pdo->prepare("
            SELECT
                mc.player_id,
                NULL AS lineup_team,
                NULL AS lineup_status,
                NULL AS attendance_status,
                NULL AS attendance_points,
                p.name,
                pp.code AS position_code,
                pp.name AS position_name
                FROM match_confirmations mc
                INNER JOIN players p ON p.id = mc.player_id
                LEFT JOIN player_positions pp ON pp.id = p.position_id
                WHERE mc.match_id = ?
                  AND mc.status = 'confirmed'
                ORDER BY p.name ASC
            ");
            $fallbackStmt->execute([$matchId]);
            $participants = $fallbackStmt->fetchAll(PDO::FETCH_ASSOC);
        }

        $seen = [];

        foreach ($participants as $participant) {
            $playerId = (int)$participant['player_id'];

            if ($playerId <= 0 || isset($seen[$playerId])) {
                continue;
            }

            $lineupTeam = (string)($participant['lineup_team'] ?? '');
            $attendanceStatus = (string)($participant['attendance_status'] ?? '');
            $attendancePoints = $participant['attendance_points'];
            $hasAttendance = $attendanceStatus !== '';
            $isPresent = $hasAttendance ? $attendanceStatus === 'present' : in_array($lineupTeam, ['team_1', 'team_2'], true);
            $points = $hasAttendance ? (float)$attendancePoints : ($isPresent ? 1.0 : 0.0);

            if ($points === 0.0 && !$isPresent && $attendanceStatus === 'no_response' && !in_array($lineupTeam, ['team_1', 'team_2'], true)) {
                continue;
            }

            $seen[$playerId] = true;

            if (!isset($players[$playerId])) {
                $players[$playerId] = [
                    'player_id' => $playerId,
                    'name' => (string)($participant['name'] ?? '-'),
                    'group_name' => trim((string)($participant['position_code'] ?? '')),
                    'category' => (string)($participant['position_name'] ?? ''),
                    'played' => 0,
                    'presences' => 0,
                    'presence_points' => 0,
                    'wins' => 0,
                    'draws' => 0,
                    'losses' => 0,
                    'goals_for' => 0,
                    'goals_against' => 0,
                    'balance' => 0,
                    'points' => 0,
                    'score' => 0,
                    'percent' => 0,
                    'attendance_percent' => 0,
                    'last_presence' => '',
                    'notes' => '',
                    'field_position' => preg_replace('/\d+$/','',(string)($participant['position_code']??'')),
                    'goals' => 0,
                    'yellow_cards' => 0,
                    'red_cards' => 0,
                ];
            }

            if ($isPresent) {
                $events=$playerEvents[$playerId]??[];
                $players[$playerId]['goals']+=(int)($events['goal']??0);
                $players[$playerId]['yellow_cards']+=(int)($events['yellow_card']??0);
                $players[$playerId]['red_cards']+=(int)($events['red_card']??0);
                $players[$playerId]['presences']++;
                $players[$playerId]['last_presence'] = $matchDate;
            }

            $players[$playerId]['presence_points'] += $points;

            if ($isPresent && in_array($lineupTeam, ['team_1', 'team_2'], true)) {
                $players[$playerId]['played']++;

                $goalsFor = $lineupTeam === 'team_1' ? $scoreA : $scoreB;
                $goalsAgainst = $lineupTeam === 'team_1' ? $scoreB : $scoreA;
                $resultPoints = 0;

                $players[$playerId]['goals_for'] += $goalsFor;
                $players[$playerId]['goals_against'] += $goalsAgainst;
                $players[$playerId]['balance'] += ($goalsFor - $goalsAgainst);

                if ($goalsFor > $goalsAgainst) {
                    $players[$playerId]['wins']++;
                    $resultPoints = 3;
                } elseif ($goalsFor < $goalsAgainst) {
                    $players[$playerId]['losses']++;
                } else {
                    $players[$playerId]['draws']++;
                    $resultPoints = 1;
                }

                $players[$playerId]['points'] += $resultPoints;
                $players[$playerId]['score'] += $resultPoints;
            }
        }
    }

    foreach ($players as &$player) {
        $percent = (int)$player['played'] > 0 ? round(((float)$player['points'] / ((int)$player['played'] * 3)) * 100, 1) : 0;
        $player['percent'] = $percent;
        $player['attendance_percent'] = $totalMatches > 0 ? round(((int)$player['presences'] / $totalMatches) * 100, 1) : 0;
        $player['points'] = round((float)$player['points'], 1);
        $player['presence_points'] = round((float)$player['presence_points'], 1);
        $player['score'] = round((float)$player['score'], 1);
    }
    unset($player);

    if($training)usort($players,static fn($a,$b)=>classificationTrainingCompare($a,$b,$trainingTable['sort_field']??'points',$trainingTable['sort_direction']??'desc'));
    else usort($players, static function (array $a, array $b): int {
        return ((int)$b['points'] <=> (int)$a['points'])
            ?: ((float)$b['attendance_percent'] <=> (float)$a['attendance_percent'])
            ?: strcmp((string)$a['name'], (string)$b['name']);
    });

    $ownsTransaction=!$pdo->inTransaction();
    if($ownsTransaction)$pdo->beginTransaction();

    try {
        $delete = $pdo->prepare("DELETE FROM classification_rows WHERE table_id = ?");
        $delete->execute([$tableId]);

        $insert = $pdo->prepare("
            INSERT INTO classification_rows (table_id, name, data_json)
            VALUES (?, ?, ?)
        ");

        $position = 1;
        foreach ($players as $player) {
            $player['position'] = $position++;
            $insert->execute([
                $tableId,
                (string)$player['name'],
                json_encode($player, JSON_UNESCAPED_UNICODE),
            ]);
        }

        if($ownsTransaction)$pdo->commit();
    } catch (Throwable $e) {
        if($ownsTransaction&&$pdo->inTransaction())$pdo->rollBack();
        if(!$ownsTransaction)throw $e;
    }
}

function classificationCompetition(PDO $pdo, array $table): array
{
    $q=$pdo->prepare('SELECT * FROM competitions WHERE id=?');
    $q->execute([(int)($table['competition_id']??0)]);
    return $q->fetch(PDO::FETCH_ASSOC)?:[];
}
function classificationIsChampionship(array $competition): bool
{
    return ($competition['context']??'')==='external'&&($competition['type']??'')==='championship';
}
function classificationFieldsForCompetition(array $competition): array
{
    if(classificationIsTraining($competition))return classificationTrainingFields($competition);
    $fields=classificationAvailableFields();
    if(!classificationIsChampionship($competition)){unset($fields['yellow_cards'],$fields['red_cards']);return $fields;}
    $fields['name']['label']='Time';
    $cards=isset($competition['cards_enabled'])?(int)$competition['cards_enabled']===1:(empty($competition['id'])&&function_exists('getSetting')&&getSetting('friendly_cards_enabled','0')==='1');
    $archived=json_decode($competition['closed_snapshot']??'null',true)?:[];if(($competition['status']??'')==='finished'&&!empty($archived['classification_config']['active_fields']))$cards=$cards||count(array_intersect(['yellow_cards','red_cards'],json_decode($archived['classification_config']['active_fields'],true)?:[]))>0;
    if(!$cards)unset($fields['yellow_cards'],$fields['red_cards']);
    return array_intersect_key($fields,array_flip(['name','played','wins','draws','losses','goals_for','goals_against','balance','points','percent','yellow_cards','red_cards']));
}
function classificationCompetitionHome(int $competitionId): string
{
    return PROJECT_URL.'/admin/competicoes/view.php?id='.$competitionId.'#classificacao';
}

/** Derive the own-team table from reviewed championship matches; never rewrite legacy rows. */
function classificationChampionshipData(PDO $pdo,array $competition): array
{
    $archive=json_decode($competition['closed_snapshot']??'null',true);if(($competition['status']??'')==='finished'&&is_array($archive['classification_data']??null))return $archive['classification_data'];
    $team=$pdo->query('SELECT name FROM team_profile WHERE id=1')->fetchColumn()?:'Meu Time';
    $q=$pdo->prepare("SELECT score_a,score_b,yellow_cards_a,red_cards_a FROM matches WHERE competition_id=? AND status='finished' AND score_a IS NOT NULL AND score_b IS NOT NULL");$q->execute([(int)$competition['id']]);$games=$q->fetchAll(PDO::FETCH_ASSOC);
    return classificationChampionshipTotals($competition, $team, $games);
}

function classificationChampionshipTotals(array $competition, string $team, array $games): array
{
    $data=array_fill_keys(['position','played','wins','draws','losses','goals_for','goals_against','balance','points','percent','yellow_cards','red_cards'],null);$data['name']=$team;
    $initial=(int)($competition['initial_points']??0);
    if($initial>0)$data['points']=$initial;
    if($games){
        foreach(['wins','draws','losses','goals_for','goals_against','yellow_cards','red_cards']as$field)$data[$field]=0;
        foreach($games as$game){$a=(int)$game['score_a'];$b=(int)$game['score_b'];$data['yellow_cards']+=(int)$game['yellow_cards_a'];$data['red_cards']+=(int)$game['red_cards_a'];$data['goals_for']+=$a;$data['goals_against']+=$b;$data[$a>$b?'wins':($a<$b?'losses':'draws')]++;}
        $data['played']=count($games);$data['balance']=$data['goals_for']-$data['goals_against'];$earned=$data['wins']*3+$data['draws'];$data['points']=$initial+$earned;$data['percent']=round($earned/(count($games)*3)*100,1);
    }
    return $data;
}

/** Chronological cumulative performance from reviewed own-team results. */
function classificationChampionshipEvolution(PDO $pdo, array $competition): array
{
    $archive = json_decode($competition['closed_snapshot'] ?? 'null', true);
    if (($competition['status'] ?? '') === 'finished' && is_array($archive['classification_evolution'] ?? null)) {
        return $archive['classification_evolution'];
    }
    $team = $archive['team_name'] ?? ($pdo->query('SELECT name FROM team_profile WHERE id=1')->fetchColumn() ?: 'Meu Time');
    $query = $pdo->prepare("SELECT id, match_date, created_at, participant_b, round_name, score_a, score_b, yellow_cards_a, red_cards_a
        FROM matches WHERE competition_id=? AND status='finished' AND score_a IS NOT NULL AND score_b IS NOT NULL
        ORDER BY COALESCE(match_date, created_at) ASC, id ASC");
    $query->execute([(int)$competition['id']]);
    $totals = classificationChampionshipTotals($competition, $team, []);
    $evolution = [];
    foreach ($query->fetchAll(PDO::FETCH_ASSOC) as $index => $game) {
        foreach (['played', 'wins', 'draws', 'losses', 'goals_for', 'goals_against', 'yellow_cards', 'red_cards'] as $field) {
            $totals[$field] ??= 0;
        }
        $a = (int)$game['score_a'];
        $b = (int)$game['score_b'];
        $totals['played']++;
        $totals[$a > $b ? 'wins' : ($a < $b ? 'losses' : 'draws')]++;
        $totals['goals_for'] += $a;
        $totals['goals_against'] += $b;
        $totals['yellow_cards'] += (int)$game['yellow_cards_a'];
        $totals['red_cards'] += (int)$game['red_cards_a'];
        $totals['balance'] = $totals['goals_for'] - $totals['goals_against'];
        $earned = $totals['wins'] * 3 + $totals['draws'];
        $totals['points'] = (int)($competition['initial_points'] ?? 0) + $earned;
        $totals['percent'] = round($earned / ($totals['played'] * 3) * 100, 1);
        $totals['position'] = null;
        $evolution[] = ['number' => $index + 1, 'match' => $game, 'data' => $totals];
    }
    return $evolution;
}
function classificationPopulatedColumns(PDO $pdo,array $table,array $competition): array
{
    $data=classificationIsChampionship($competition)?[classificationChampionshipData($pdo,$competition)]:[];
    $q=$pdo->prepare('SELECT data_json FROM classification_rows WHERE table_id=?');$q->execute([(int)$table['id']]);foreach($q->fetchAll(PDO::FETCH_COLUMN)as$json)$data[]=json_decode($json,true)?:[];
    $populated=[];foreach($data as$row)foreach($row as$field=>$value)if($value!==null&&$value!=='')$populated[$field]=true;
    return array_keys($populated);
}

function classificationRequireOpenCompetition(array $competition): void
{
    if((classificationIsChampionship($competition)||($competition['type']??'')==='training')&&($competition['status']??'')==='finished'){
        flash('error','A classificacao finalizada esta preservada para consulta.');
        redirect(classificationCompetitionHome((int)$competition['id']));
    }
}
