<?php
declare(strict_types=1);
require __DIR__.'/../app/bootstrap/project_bootstrap.php'; require PROJECT_PATH.'/modules/blog/src/blog.php';
header('Cache-Control: no-store'); header('X-Content-Type-Options: nosniff');
try {$post=projectBlogPost($pdo,projectBlogId($_GET['id']??null));} catch(InvalidArgumentException $e) {$post=null;}
if (!$post || ($post['status']!=='published' && !projectBlogAdmin()) || !preg_match('#^storage/blog/images/[a-f0-9]{32}\.png$#D',$post['cover_path'])) {http_response_code(404); exit;}
$path=PROJECT_PATH.'/'.$post['cover_path'];
if(!is_file($path)) {http_response_code(404); exit;}
header('Content-Type: image/png'); readfile($path);
