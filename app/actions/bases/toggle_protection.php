<?php
declare(strict_types=1);
require dirname(__DIR__,3).'/app/bootstrap/bootstrap.php';require APP_PATH.'/helpers/auth.php';requireAdmin();
if($_SERVER['REQUEST_METHOD']!=='POST'){http_response_code(405);header('Allow: POST');exit;}
if(!is_string($_POST['_csrf']??null)){http_response_code(403);exit;}csrf_verify();
flash('warning','Preparação e publicação são controles separados. Utilize a tela de preparação e publicação.');
$id=filter_var($_POST['id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
header('Location: '.($id?'/web/admin/bases/lifecycle.php?id='.$id:'/web/admin/bases/index.php'),true,303);exit;
