<?php
declare(strict_types=1);
require_once dirname(__DIR__,2).'/app/tests/database_config.php';
if (PHP_SAPI !== 'cli') exit(1);
$root=dirname(__DIR__,2);
require $root.'/modules/jogadores/web/admin/jogadores/participation_helpers.php';
$free=true;
function footballPlanIsFree():bool { return $GLOBALS['free']; }
function rankingCheck(bool $ok,string $message):void { if(!$ok) throw new RuntimeException($message); }
$db=(coreTestConfig($root))['db'];
$pdo=new PDO('mysql:host='.$db['host'].';charset=utf8mb4',$db['user'],$db['pass'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$database='test_football_participation_'.bin2hex(random_bytes(5));
$pdo->exec('CREATE DATABASE `'.$database.'`');
try {
 $pdo->exec('USE `'.$database.'`');
 rankingCheck(playerParticipationRanking($pdo)===null,'Modulo de partidas ausente deve ser opcional');
 $pdo->exec("CREATE TABLE players(id INT PRIMARY KEY,status VARCHAR(20)); INSERT INTO players VALUES(1,'active'),(2,'active'),(3,'active'),(4,'active'),(5,'inactive'),(6,'active')");
 $pdo->exec("CREATE TABLE competitions(id INT PRIMARY KEY,type VARCHAR(20),context VARCHAR(20)); INSERT INTO competitions VALUES(1,'friendly','external'),(2,'championship','external'),(3,'training','internal')");
 $pdo->exec("CREATE TABLE matches(id INT PRIMARY KEY,competition_id INT,status VARCHAR(20)); INSERT INTO matches VALUES(1,1,'finished'),(2,1,'finished'),(3,1,'review'),(4,1,'live'),(5,1,'scheduled'),(6,1,'canceled'),(7,2,'finished'),(8,3,'finished'),(9,NULL,'finished')");
 $pdo->exec("CREATE TABLE match_attendance(match_id INT,player_id INT,status VARCHAR(20)); INSERT INTO match_attendance VALUES(1,1,'present'),(2,1,'present'),(1,2,'present'),(2,2,'present'),(1,3,'present'),(2,3,'no_response'),(3,4,'present'),(4,4,'present'),(5,4,'present'),(6,4,'present'),(7,4,'present'),(8,4,'present'),(1,5,'present'),(9,4,'present'),(9,4,'present')");
 $ranking=playerParticipationRanking($pdo);
 rankingCheck($ranking===[4=>['count'=>3,'position'=>1],1=>['count'=>2,'position'=>2],2=>['count'=>2,'position'=>2],3=>['count'=>1,'position'=>4],6=>['count'=>0,'position'=>null]],'Contagem, empates, inativos ou filtros incorretos');
 $pdo->exec("UPDATE matches SET status='review' WHERE id=2");
 $ranking=playerParticipationRanking($pdo);
 rankingCheck($ranking[1]['count']===1&&$ranking[2]['position']===2&&$ranking[3]['position']===2,'Ranking nao refletiu alteracao de status');
 $free=false;rankingCheck(playerParticipationRanking($pdo)===$ranking,'Ranking deve ser igual em todos os planos');
 $pdo->exec('DROP TABLE competitions');rankingCheck(playerParticipationRanking($pdo)===$ranking,'Ranking de participacao depende de classificacao ou competicao');
 echo "PASS: participacoes confirmadas, empates, exclusao de jogos pendentes/cancelados, jogadores inativos, modulo opcional, amistosos/competicoes/treinos, contagem unica por jogo e planos unificados.\n";
} finally { $pdo->exec('DROP DATABASE `'.$database.'`'); }
