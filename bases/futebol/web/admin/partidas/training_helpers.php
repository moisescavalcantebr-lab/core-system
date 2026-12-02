<?php
declare(strict_types=1);

/** Called inside the preparation transaction; a player occupies only one saved place. */
function trainingAssignPlayer(PDO $pdo, array $match, int $playerId, string $team, string $selection, ?int $positionId): string
{
    if (!matchAgendaTraining($match) || !in_array($team,['team_1','team_2'],true)) throw new DomainException('Time invalido para este treino.');
    $id=(int)$match['id'];
    if ($selection==='reserve') {
        $limit=max(0,min(8,(int)$pdo->query('SELECT reserves_count FROM team_profile WHERE id=1')->fetchColumn()));
        $q=$pdo->prepare("SELECT COUNT(*) FROM match_lineup WHERE match_id=? AND lineup_team=? AND status='reserve' AND player_id<>?");$q->execute([$id,$team,$playerId]);
        if ((int)$q->fetchColumn()>=$limit) throw new DomainException('O banco deste time esta completo.');
        matchLineupSavePlayer($pdo,$id,$playerId,'reserve',null,null,null,$team);
        return 'reserve';
    }
    $setup=matchLineupFieldSetupForMatch($pdo,$match);
    if ($positionId!==null) {
        $q=$pdo->prepare("SELECT code position_code FROM player_positions WHERE id=? AND status='active' AND COALESCE(group_key,'')<>'reserva' AND COALESCE(code,'') NOT LIKE 'RES%'");$q->execute([$positionId]);
        $position=$q->fetch(PDO::FETCH_ASSOC);
        if (!$position) throw new DomainException('Escolha uma posicao de campo valida.');
    } else {
        $q=$pdo->prepare("SELECT pp.code position_code,pp.name position_name,pp.group_key FROM players p LEFT JOIN player_positions pp ON pp.id=p.position_id WHERE p.id=?");$q->execute([$playerId]);
        $position=$q->fetch(PDO::FETCH_ASSOC)?:[];
    }
    // The selected/current position must actually exist in this match's saved field.
    $code=preg_replace('/\d+$/','',(string)($position['position_code']??''));$candidates=[];
    if($code!==''&&!str_starts_with($code,'RES'))foreach($setup['slots']as$group=>$slots)foreach($slots as$index=>$slot)if(($slot['label']??'')===$code)$candidates[]=[$group,(int)$index];
    $q=$pdo->prepare("SELECT slot_group,slot_index FROM match_lineup WHERE match_id=? AND lineup_team=? AND status='starter' AND player_id<>? FOR UPDATE");$q->execute([$id,$team,$playerId]);
    $occupied=[];foreach($q->fetchAll(PDO::FETCH_ASSOC)as$row)$occupied[$row['slot_group'].':'.$row['slot_index']]=true;
    foreach($candidates as[$group,$index]){
        if(isset($setup['slots'][$group][$index])&&!isset($occupied[$group.':'.$index])){
            matchLineupSavePlayer($pdo,$id,$playerId,'starter',$group,(int)$index,$positionId,$team);
            return 'starter';
        }
    }
    throw new DomainException('Nao ha vaga disponivel nessa posicao e nesse time. O jogador foi mantido como estava.');
}
