<?php
declare(strict_types=1);
require __DIR__.'/../../../app/bootstrap/project_bootstrap.php';require __DIR__.'/access.php';
$player=playerAreaRequire($pdo);
if($_SERVER['REQUEST_METHOD']!=='POST'){http_response_code(405);exit('Método inválido.');}csrf_verify();
$userId=(int)$_SESSION['project_user_id'];$password=(string)($_POST['password']??'');$avatar=null;$savedFile=null;
try{
    $q=$pdo->prepare('SELECT password FROM project_users WHERE id=? AND status=\'active\'');$q->execute([$userId]);$hash=$q->fetchColumn();
    if($password!==''&&(!is_string($hash)||!password_verify((string)($_POST['current_password']??''),$hash)))throw new DomainException('Informe a senha atual corretamente.');
    if($password!==''&&(strlen($password)<6||$password!==($_POST['confirm_password']??'')))throw new DomainException('Confirme uma nova senha com pelo menos 6 caracteres.');
    $file=$_FILES['avatar']??null;
    if($file&&($file['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_NO_FILE){
        if($file['error']!==UPLOAD_ERR_OK||($file['size']??0)>2*1024*1024||!is_uploaded_file($file['tmp_name']))throw new DomainException('Envie uma foto válida de até 2 MB.');
        $mime=(new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);$extension=['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp'][$mime]??null;
        if(!$extension||@getimagesize($file['tmp_name'])===false)throw new DomainException('A foto deve ser JPG, PNG ou WebP.');
        $directory=PROJECT_PATH.'/web/storage/uploads/avatars';if(!is_dir($directory)&&!mkdir($directory,0755,true))throw new RuntimeException('Upload indisponível.');
        $name='player-'.bin2hex(random_bytes(16)).'.'.$extension;$savedFile=$directory.'/'.$name;
        if(!move_uploaded_file($file['tmp_name'],$savedFile))throw new RuntimeException('Falha no upload.');$avatar='storage/uploads/avatars/'.$name;
    }
    if($password===''&&$avatar===null)throw new DomainException('Escolha uma foto ou informe uma nova senha.');
    $pdo->beginTransaction();$q=$pdo->prepare("SELECT id,status,role FROM project_users WHERE id=? FOR UPDATE");$q->execute([$userId]);$current=$q->fetch(PDO::FETCH_ASSOC);
    if(!$current||$current['status']!=='active'||!in_array($current['role'],['PLAYER','FINANCE'],true))throw new DomainException('Acesso indisponível.');
    if($avatar!==null){
        $pdo->prepare('UPDATE project_users SET avatar=? WHERE id=?')->execute([$avatar,$userId]);
        $q=$pdo->prepare("UPDATE players SET avatar=? WHERE id=? AND user_id=? AND status='active'");$q->execute([$avatar,$player['id'],$userId]);
        if($q->rowCount()!==1)throw new DomainException('O vínculo do jogador mudou. Reabra o perfil.');
    }
    if($password!=='')$pdo->prepare('UPDATE project_users SET password=? WHERE id=?')->execute([password_hash($password,PASSWORD_DEFAULT),$userId]);
    $pdo->commit();flash('success','Perfil atualizado.');
}catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();if($savedFile&&is_file($savedFile))unlink($savedFile);flash('error',$e instanceof DomainException?$e->getMessage():'Não foi possível atualizar o perfil.');}
redirect(PROJECT_URL.'/admin/player/profile.php');
