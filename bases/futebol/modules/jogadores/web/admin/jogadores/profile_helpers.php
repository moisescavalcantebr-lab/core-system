<?php
declare(strict_types=1);

function playerProfileText(array $input,string $key): string
{
    if(isset($input[$key])&&!is_string($input[$key]))throw new DomainException('Dados invalidos. Confira os campos.');
    return trim($input[$key]??'');
}

function playerProfileVersion(array $player,string $section): string
{
    $fields=$section==='personal'?['name','nickname','whatsapp','birth_date','notes','participant_id','user_id']:['position_id','shirt_number','dominant_foot','roster_status','status'];
    $values=[];foreach($fields as $key)$values[$key]=$player[$key]??null;
    return hash('sha256',json_encode($values,JSON_THROW_ON_ERROR));
}

/** Saves only explicitly selected profile fields; credentials and user links are never inputs. */
function playerProfileSave(PDO $pdo,int $id,string $section,array $input): void
{
    if(!in_array($section,['personal','roster'],true))throw new DomainException('Secao invalida.');
    $lock='player_profile_'.substr(hash('sha256',(string)$pdo->query('SELECT DATABASE()')->fetchColumn()),0,40);
    $q=$pdo->prepare('SELECT GET_LOCK(?,0)');$q->execute([$lock]);
    if((int)$q->fetchColumn()!==1)throw new DomainException('Outro cadastro esta sendo salvo. Tente novamente.');
    try{
        $pdo->beginTransaction();
        $q=$pdo->prepare('SELECT * FROM players WHERE id=? FOR UPDATE');$q->execute([$id]);$current=$q->fetch(PDO::FETCH_ASSOC);
        if(!$current)throw new DomainException('Jogador nao encontrado.');
        if(!hash_equals(playerProfileVersion($current,$section),playerProfileText($input,'version')))throw new DomainException('Esta secao foi atualizada em outra janela. Recarregue a ficha antes de salvar.');
        if($section==='personal'){
            $name=playerProfileText($input,'name');$nickname=playerProfileText($input,'nickname');$phone=playerProfileText($input,'whatsapp');$birth=playerProfileText($input,'birth_date');$notes=playerProfileText($input,'notes');
            if($name===''||mb_strlen($name)>120)throw new DomainException('Informe o nome, com ate 120 caracteres.');
            if(($error=playerValidateNickname($nickname))!==null)throw new DomainException($error);
            if(mb_strlen($phone)>30||mb_strlen($notes)>5000)throw new DomainException('Use ate 30 caracteres no contato e 5000 nas observacoes.');
            if($birth!==''){$date=DateTimeImmutable::createFromFormat('!Y-m-d',$birth);if(!$date||$date->format('Y-m-d')!==$birth||$birth>date('Y-m-d'))throw new DomainException('Informe uma data de nascimento valida.');}
            $nickname=playerNicknameValue($nickname,$name);
            $participant=playerSyncParticipant($pdo,$current['participant_id']?(int)$current['participant_id']:null,$current['user_id']?(int)$current['user_id']:null,$name,$nickname,$phone?:null,$birth?:null,$current['status'],$notes?:null);
            if($participant!==null)$pdo->prepare('UPDATE participants SET notes=? WHERE id=?')->execute([$notes?:null,$participant]);
            $pdo->prepare('UPDATE players SET participant_id=?,name=?,nickname=?,whatsapp=?,birth_date=?,notes=? WHERE id=?')->execute([$participant,$name,$nickname,$phone?:null,$birth?:null,$notes?:null,$id]);
            if($current['user_id'])$pdo->prepare("UPDATE project_users SET name=? WHERE id=? AND role IN ('PLAYER','FINANCE')")->execute([$name,$current['user_id']]);
        }else{
            if($current['status']!=='active')throw new DomainException('Reative o jogador para organizar posicao e camisa.');
            $position=filter_var(playerProfileText($input,'position_id'),FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
            $shirt=filter_var(playerProfileText($input,'shirt_number'),FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>99]]);
            if(!$position||!$shirt)throw new DomainException('Selecione uma posicao e uma camisa entre 1 e 99.');
            $q=$pdo->prepare("SELECT id FROM player_positions WHERE id=? AND status='active'");$q->execute([$position]);if(!$q->fetchColumn())throw new DomainException('Posicao indisponivel.');
            if(($error=playerValidateShirtNumber($pdo,$shirt,$id,'active'))!==null)throw new DomainException($error);
            if(($error=playerValidateActiveRoster($pdo,'active',$position,$id))!==null)throw new DomainException($error);
            $foot=playerProfileText($input,'dominant_foot');$roster=playerProfileText($input,'roster_status');
            if(!in_array($foot,['','right','left','both'],true)||!in_array($roster,['titular','reserva'],true))throw new DomainException('Confira o pe dominante e a situacao no elenco.');
            $pdo->prepare('UPDATE players SET position_id=?,shirt_number=?,dominant_foot=?,roster_status=? WHERE id=?')->execute([$position,$shirt,$foot?:null,$roster,$id]);
        }
        $pdo->commit();
    }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
    finally{$q=$pdo->prepare('SELECT RELEASE_LOCK(?)');$q->execute([$lock]);}
}
