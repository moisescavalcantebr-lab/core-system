<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'||!isset($database,$pdo,$cipher,$api,$accounts,$providers))exit(1);
if(!preg_match('/^test_mail_pilot_[a-f0-9]{12}$/D',$database))throw new RuntimeException('Somente banco descartável.');
    $pdo->exec('UPDATE core_mail_messages SET is_unread=0');$unreadAccounts=[];
    foreach(['gmail','zoho','outlook']as$provider){
        $box=$accounts->save(['provider_id'=>$providers[$provider],'email'=>'unread-fixture-'.$provider.'@'.($provider==='gmail'?'gmail.com':'example.test'),'label'=>'Unread fixture '.$provider]);$unreadAccounts[]=$box;
        $pdo->prepare("UPDATE core_mail_accounts SET connection_status='connected' WHERE id=? AND owner_user_id=1")->execute([$box]);
        $pdo->prepare('INSERT INTO core_mail_connections(owner_user_id,account_id,remote_identity,scopes,token_envelope) VALUES(1,?,?,?,?)')->execute([$box,'fixture@example.test','synthetic','synthetic-not-a-token']);
        $labels=$provider==='gmail'?['INBOX'=>'Inbox','SPAM'=>'Spam','TRASH'=>'Trash','SENT'=>'Sent','DRAFT'=>'Drafts']:['unread-inbox'=>'Inbox','unread-spam'=>'Spam','unread-trash'=>'Trash','unread-sent'=>'Sent','unread-draft'=>'Drafts'];
        foreach($labels as$remote=>$name)$pdo->prepare('INSERT INTO core_mail_folders(owner_user_id,account_id,remote_id,name) VALUES(1,?,?,?)')->execute([$box,$remote,$name]);
        $storeUnread=new MailMessageService($pdo,1,$cipher,$box);
        foreach(array_keys($labels)as$i=>$folder){$fixtureUnread=$api->message('synthetic','unread-counter-'.$i,true);$fixtureUnread['labelIds']=['UNREAD',$folder];$storeUnread->remember($box,$fixtureUnread);}
        $fixtureUnread=$api->message('synthetic','unread-counter-read',true);$fixtureUnread['labelIds']=[array_key_first($labels)];$storeUnread->remember($box,$fixtureUnread);
        $fixtureUnread['id']='unread-counter-missing';$fixtureUnread['labelIds'][]='UNREAD';$storeUnread->remember($box,$fixtureUnread);$storeUnread->missing($box,$fixtureUnread['id']);
    }
    pilotExpect(mailCenterUnreadCount($pdo,1)===3,'Contador incluiu lidas, removidas, spam, lixeira, enviados ou rascunhos.');
    pilotExpect(mailCenterUnreadCount($pdo,999999)===0,'Contador atravessou proprietário.');
    $pdo->prepare('UPDATE core_mail_accounts SET is_active=0 WHERE id=?')->execute([$unreadAccounts[0]]);
    pilotExpect(mailCenterUnreadCount($pdo,1)===2,'Contador incluiu conta desativada.');
    $pdo->prepare("UPDATE core_mail_connections SET status='disconnected' WHERE account_id=?")->execute([$unreadAccounts[1]]);
    pilotExpect(mailCenterUnreadCount($pdo,1)===1,'Contador incluiu conexão encerrada.');
    $pdo->prepare('UPDATE core_mail_connections SET token_envelope=NULL WHERE account_id=?')->execute([$unreadAccounts[2]]);
    pilotExpect(mailCenterUnreadCount($pdo,1)===0,'Contador incluiu conta sem credencial conectada.');
    echo 'Contador de não lidos: 5 verificações sintéticas aprovadas; três provedores, sem conexão externa.'.PHP_EOL;
