<?php
require __DIR__ . '/../../bootstrap/bootstrap.php';
csrf_verify();

$authService = new AuthService($pdo);
$authService->logout();

redirect('/public/admin/login.php');