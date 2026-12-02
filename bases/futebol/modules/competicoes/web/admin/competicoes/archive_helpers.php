<?php
declare(strict_types=1);
function competitionColumnExists(PDO $pdo,string $table,string $column): bool
{
    $q=$pdo->prepare('SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? AND COLUMN_NAME=?');$q->execute([$table,$column]);return (bool)$q->fetchColumn();
}
function competitionDeleteRelations(): array
{
    return [
        ['match_attendance','match_id','matches'],['match_lineup','match_id','matches'],
        ['match_confirmation_logs','match_id','matches'],['live_match_events','match_id','matches'],
        ['match_lifecycle_logs','match_id','matches'],['match_confirmations','match_id','matches'],
        ['match_availability_responses','match_id','matches'],['match_availability_settings','match_id','matches'],
        ['finance_team_match_contributions','match_id','matches'],
        ['statistic_records','match_id','matches'],['lineup_sheets','match_id','matches'],
        ['scoreboards','match_id','matches'],['result_sets','match_id','matches'],
        ['classification_rows','table_id','classification_tables'],
        ['competition_rules','competition_id',null],['competition_participants','competition_id',null],
        ['statistic_records','competition_id',null],['classification_tables','competition_id',null],['matches','competition_id',null],
    ];
}
function competitionRelationWhere(string $column,?string $parent): string
{
    return $parent===null?"`$column`=?":"`$column` IN (SELECT id FROM `$parent` WHERE competition_id=?)";
}
function competitionDeletionCounts(PDO $pdo,int $id): array
{
    $counts=[];
    foreach(competitionDeleteRelations()as[$table,$column,$parent]){
        if(!competitionColumnExists($pdo,$table,$column))continue;
        $q=$pdo->prepare("SELECT COUNT(*) FROM `$table` WHERE ".competitionRelationWhere($column,$parent));$q->execute([$id]);$counts[$table]=($counts[$table]??0)+(int)$q->fetchColumn();
    }
    return $counts;
}
function competitionDeletionBlockers(PDO $pdo,int $id): array
{
    require_once __DIR__.'/../partidas/deletion_helpers.php';
    $q=$pdo->prepare('SELECT * FROM matches WHERE competition_id=? ORDER BY id');$q->execute([$id]);$issues=[];
    foreach($q->fetchAll(PDO::FETCH_ASSOC)as$match)foreach(matchDeletionBlockers($pdo,$match)as$issue){$issue['message']='Partida #'.$match['id'].' — '.$match['participant_a'].' × '.($match['participant_b']??'Adversário').': '.$issue['message'];$issues[]=$issue;}
    return $issues;
}
/** Legacy callers now ask about unresolved blockers, not the existence of old references. */
function competitionHasFinance(PDO $pdo,int $id): bool{return (bool)competitionDeletionBlockers($pdo,$id);}
function competitionPendingMatches(PDO $pdo,int $id): array
{
    $q=$pdo->prepare("SELECT status,COUNT(*) total FROM matches WHERE competition_id=? AND status NOT IN ('finished','canceled') GROUP BY status");$q->execute([$id]);return array_column($q->fetchAll(PDO::FETCH_ASSOC),'total','status');
}
function competitionArchiveSnapshot(PDO $pdo,array $competition): array
{
    $name=competitionColumnExists($pdo,'team_profile','name')?($pdo->query('SELECT name FROM team_profile WHERE id=1')->fetchColumn()?:'Meu Time'):'Meu Time';
    $snapshot=['version'=>1,'team_name'=>$name,'cards_enabled'=>competitionCardsEnabled($competition),'competition_name'=>$competition['name'],'closed_at'=>(new DateTimeImmutable('now',new DateTimeZone('America/Sao_Paulo')))->format('Y-m-d H:i:s')];
    $fields=__DIR__.'/../classificacao/fields.php';
    if(is_file($fields)&&($competition['type']??'')==='championship'){
        require_once $fields;$snapshot['classification_data']=classificationChampionshipData($pdo,$competition);
        $snapshot['version'] = 2;
        $snapshot['classification_evolution'] = classificationChampionshipEvolution($pdo, $competition);
        if(competitionColumnExists($pdo,'classification_tables','competition_id')){$q=$pdo->prepare('SELECT active_fields,sort_field,sort_direction,status FROM classification_tables WHERE competition_id=? ORDER BY id DESC LIMIT 1');$q->execute([$competition['id']]);$snapshot['classification_config']=$q->fetch(PDO::FETCH_ASSOC)?:null;}
    }
    if(($competition['type']??'')==='training'&&competitionColumnExists($pdo,'classification_tables','competition_id')){
        if(is_file($fields)){require_once $fields;classificationRebuildInternalCompetition($pdo,(int)$competition['id']);}
        $q=$pdo->prepare('SELECT id,active_fields,sort_field,sort_direction,status FROM classification_tables WHERE competition_id=? ORDER BY id DESC LIMIT 1');$q->execute([$competition['id']]);$config=$q->fetch(PDO::FETCH_ASSOC)?:null;
        $snapshot['classification_config']=$config;
        if(is_file($fields)){require_once $fields;if($config)$snapshot['classification_config']=classificationTrainingTable($config,$competition);$snapshot['classification_fields']=classificationFieldsForCompetition($competition);}
        if($config){$q=$pdo->prepare('SELECT name,data_json FROM classification_rows WHERE table_id=? ORDER BY id');$q->execute([$config['id']]);$snapshot['classification_rows']=$q->fetchAll(PDO::FETCH_ASSOC);}
    }
    return $snapshot;
}
function competitionFinishArchive(PDO $pdo,int $id): void
{
    matchAgendaLock($pdo);
    try{
        $q=$pdo->prepare('SELECT * FROM competitions WHERE id=? FOR UPDATE');$q->execute([$id]);$competition=$q->fetch(PDO::FETCH_ASSOC);
        if(!$competition)throw new DomainException('Competicao nao encontrada.');
        if($competition['status']==='finished'){$pdo->commit();return;}
        if($competition['status']==='canceled')throw new DomainException('Competicao cancelada nao pode ser finalizada.');
        $q=$pdo->prepare('SELECT id FROM matches WHERE competition_id=? FOR UPDATE');$q->execute([$id]);$q->fetchAll();
        if(competitionPendingMatches($pdo,$id))throw new DomainException('Resolva as partidas agendadas, em andamento ou em revisao antes de finalizar.');
        $snapshot=competitionArchiveSnapshot($pdo,$competition);
        $endsAt=in_array($competition['type'],['friendly','training','championship'],true)?substr($snapshot['closed_at'],0,10):($competition['ends_at']??null);
        $q=$pdo->prepare("UPDATE competitions SET status='finished',finished_at=?,ends_at=?,closed_snapshot=? WHERE id=?");$q->execute([$snapshot['closed_at'],$endsAt,json_encode($snapshot,JSON_UNESCAPED_UNICODE),$id]);$pdo->commit();
    }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
}
