<?php
declare(strict_types=1);

/** Additive migration, always before the financial transaction (DDL commits implicitly). */
function playerCycleEnsureSchema(PDO $pdo): void
{
    $column=$pdo->query("SHOW COLUMNS FROM players LIKE 'status'")->fetch(PDO::FETCH_ASSOC);
    if(!$column)throw new RuntimeException('Cadastro de jogadores indisponível.');
    if(str_starts_with($column['Type'],'enum(')&&!str_contains($column['Type'],"'archived'")){
        $pdo->exec("ALTER TABLE players MODIFY status ENUM('active','inactive','archived') DEFAULT 'inactive'");
    }
    $pdo->exec((string)file_get_contents(PROJECT_PATH.'/modules/jogadores/database/lifecycle.sql'));
}

/** No money is canceled, transferred or erased when a player's cycle ends. */
function playerCycleClose(PDO $pdo,int $id,int $actor): void
{
    if($id<=0||$actor<=0)throw new DomainException('Jogador ou administrador inválido.');
    // Same order for all profile/registration operations, then the shared finance mutex.
    $lock=playerRegistrationLock($pdo);
    try{
        playerCycleEnsureSchema($pdo);
        $finance=is_file(__DIR__.'/../financeiro/time_helpers.php');
        if($finance){require_once __DIR__.'/../financeiro/time_deletion_helpers.php';require_once __DIR__.'/../financeiro/time_match_cancellation_helpers.php';require_once __DIR__.'/../financeiro/time_helpers.php';financeTeamEnsureSchema($pdo);financeTeamTransaction($pdo);}
        else {
            if($pdo->query("SHOW TABLES LIKE 'finance_team_charges'")->fetchColumn())throw new DomainException('Sincronize o módulo financeiro antes de encerrar o cadastro.');
            $pdo->beginTransaction();
        }
        $q=$pdo->prepare("SELECT id FROM project_users WHERE id=? AND role='ADMIN' AND status='active' FOR UPDATE");$q->execute([$actor]);
        if(!$q->fetchColumn())throw new DomainException('Acesso administrativo indisponível.');
        $q=$pdo->prepare('SELECT * FROM players WHERE id=? FOR UPDATE');$q->execute([$id]);$player=$q->fetch(PDO::FETCH_ASSOC);
        if(!$player)throw new DomainException('Jogador não encontrado.');
        if($player['status']==='archived'){$pdo->commit();return;}
        if($player['status']!=='inactive')throw new DomainException('Inative o jogador antes de encerrar o cadastro.');
        $user=null;
        if($player['user_id']){
            $q=$pdo->prepare('SELECT * FROM project_users WHERE id=? FOR UPDATE');$q->execute([$player['user_id']]);$user=$q->fetch(PDO::FETCH_ASSOC);
            if($user&&!in_array($user['role'],['PLAYER','FINANCE'],true))throw new DomainException('Este jogador possui uma conta administrativa. Separe esse acesso antes de encerrar o cadastro.');
            $q=$pdo->prepare('SELECT id FROM players WHERE user_id=? AND id<>? LIMIT 1');$q->execute([$player['user_id'],$id]);
            if($q->fetchColumn())throw new DomainException('A conta está vinculada a outro jogador. Regularize os vínculos antes de excluir.');
        }
        $issues=playerCycleBlockers($pdo,$id);
        if($issues)throw new DomainException('Exclusão bloqueada: '.implode('; ',array_column($issues,'message')).'. Resolva os registros indicados antes de encerrar o cadastro.');
        $tables=$pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
        if($user){
            // Preserve user_id for audited receipts, but free login and revoke old credentials.
            $alias='closed_'.bin2hex(random_bytes(10));
            $pdo->prepare("UPDATE project_users SET username=?,email=?,password=?,status='inactive',avatar=NULL WHERE id=?")
                ->execute([$alias,$alias.'@closed.invalid',password_hash(bin2hex(random_bytes(32)),PASSWORD_DEFAULT),$user['id']]);
        }
        $pdo->prepare("UPDATE players SET status='archived',whatsapp=NULL,birth_date=NULL,avatar=NULL,notes=NULL,position_id=NULL,secondary_position_id=NULL,position=NULL,shirt_number=NULL,roster_status=NULL WHERE id=?")->execute([$id]);
        if($player['participant_id']&&in_array('participants',$tables,true)){
            $pdo->prepare("UPDATE participants SET status='inactive',whatsapp=NULL,birth_date=NULL,notes=NULL WHERE id=?")->execute([$player['participant_id']]);
        }
        if(in_array('player_registration_invitations',$tables,true))$pdo->prepare('UPDATE player_registration_invitations SET revoked_at=? WHERE player_id=? AND revoked_at IS NULL')->execute([playerRegistrationNow(),$id]);
        $pdo->prepare('INSERT INTO player_cycle_closures(player_id,actor_user_id,closed_at,player_name) VALUES(?,?,?,?)')->execute([$id,$actor,playerRegistrationNow(),$player['name']]);
        $pdo->commit();
    }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
    finally{$pdo->prepare('SELECT RELEASE_LOCK(?)')->execute([$lock]);}
}

/** Read-only review; shared by the confirmation page and the locked closure. */
function playerCycleBlockers(PDO $pdo,int $id):array{
 $q=$pdo->prepare('SELECT status,user_id FROM players WHERE id=?');$q->execute([$id]);$player=$q->fetch(PDO::FETCH_ASSOC);if(!$player)return [['message'=>'Jogador não encontrado.','path'=>'/admin/jogadores/index.php']];
 if($player['status']==='archived')return [];
 $issues=[];if($player['status']!=='inactive')$issues[]=['message'=>'Inative o jogador antes de encerrar o cadastro.','path'=>'/admin/jogadores/index.php'];
 $tables=$pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
 if(in_array('finance_team_charges',$tables,true)){
  $file=__DIR__.'/../financeiro/time_helpers.php';if(!is_file($file))return [['message'=>'Sincronize o financeiro antes de encerrar o cadastro.','path'=>'/admin/jogadores/inativos.php']];require_once $file;
  return array_merge($issues,financeTeamDeletionPlayerBlockers($pdo,$id));
 }
 if($player['user_id']&&in_array('finance_wallet_requests',$tables,true)){$q=$pdo->prepare("SELECT id FROM finance_wallet_requests WHERE user_id=? AND status='pending'");$q->execute([$player['user_id']]);foreach($q->fetchAll(PDO::FETCH_COLUMN)as$request)$issues[]=['message'=>'depósito aguardando análise #'.$request,'path'=>'/admin/financeiro/wallet_requests.php'];}
 return $issues;
}
