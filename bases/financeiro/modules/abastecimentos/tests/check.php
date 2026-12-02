<?php
declare(strict_types=1);
require dirname(__DIR__).'/web/admin/abastecimentos/helpers.php';
function fuelCheck(bool $condition,string $message): void { if (!$condition) throw new RuntimeException($message); }
function fuelReject(callable $call): void { try { $call(); } catch (InvalidArgumentException $e) { return; } throw new RuntimeException('Entrada inválida aceita.'); }
$input = ['filled_on'=>'2026-10-01','odometer'=>'45000','liters'=>'40','amount'=>'240,00','full_tank'=>'1'];
$first = fuelNormalize($input);
fuelCheck($first['amount']==='240.00' && $first['liters']==='40.000','Conversão decimal.');
fuelCheck(fuelUnits('1.234,56',2)===123456,'Moeda brasileira.');
foreach ([['liters'=>'0'],['liters'=>'1e3'],['amount'=>'-10'],['amount'=>'0'],['amount'=>'2.345'],['filled_on'=>'2026-02-30'],['filled_on'=>'2200-01-01'],['odometer'=>'45.500'],['full_tank'=>[]]] as $bad) fuelReject(static fn()=>fuelNormalize(array_replace($input,$bad)));
$second = array_replace($first,['filled_on'=>'2026-10-10','odometer'=>45500]);
$stats = fuelAnalytics([$second,$first],'2026-10-29');
fuelCheck($stats['last']===12.5 && $stats['total']===48000 && $stats['month']===48000,'Consumo e gastos.');
fuelCheck($stats['rows'][0]['consumption']===null,'Primeiro tanque não calcula consumo.');
$partial = array_replace($first,['filled_on'=>'2026-10-05','odometer'=>45200,'liters'=>'10.000','amount'=>'60.00','full_tank'=>0]);
$end = array_replace($second,['liters'=>'30.000','amount'=>'180.00']);
$stats = fuelAnalytics([$first,$partial,$end],'2026-11-01');
fuelCheck($stats['last']===12.5 && $stats['rows'][1]['consumption']===null && $stats['total']===48000 && $stats['month']===0,'Parciais acumulados e virada do mês.');
fuelCheck(fuelAnalytics([$partial,$end],'2026-10-29')['last']===null,'Exige primeiro tanque cheio.');
$third = array_replace($end,['odometer'=>46100,'filled_on'=>'2026-10-20','liters'=>'60.000']);
fuelCheck(abs(fuelAnalytics([$first,$end,$third],'2026-10-29')['average']-(1100/90))<0.00001,'Média ponderada por litros.');
fuelReject(static fn()=>fuelValidateSequence([$first,array_replace($second,['filled_on'=>'2026-09-30'])]));
fuelReject(static fn()=>fuelValidateSequence([$first,$first]));
fuelCheck(fuelAnalytics([],'2026-10-29')['total']===0,'Estado vazio.');
echo "Abastecimentos: cálculos, parciais, gastos, datas e validações OK.\n";
if (getenv('FUEL_MYSQL_TEST')==='1') {
    $db='fuel_verify_'.bin2hex(random_bytes(5));
    $server=new PDO('mysql:host=app_db;charset=utf8mb4','root','root',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
    $server->exec('CREATE DATABASE '.$db);
    try {
        $pdo=new PDO('mysql:host=app_db;dbname='.$db.';charset=utf8mb4','root','root',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
        $pdo->exec('CREATE TABLE project_users (id INT PRIMARY KEY) ENGINE=InnoDB');
        $pdo->exec('INSERT INTO project_users (id) VALUES (10),(11)');
        fuelEnsureSchema($pdo); fuelEnsureSchema($pdo);
        fuelSave($pdo,10,0,$input,0,str_repeat('a',32));
        fuelSave($pdo,10,0,$input,0,str_repeat('a',32));
        fuelCheck(count(fuelRecords($pdo,10))===1,'Reenvio sem duplicar.');
        fuelReject(static fn()=>fuelSave($pdo,10,0,array_replace($input,['amount'=>'250']),0,str_repeat('a',32)));
        $id=(int)fuelRecords($pdo,10)[0]['id'];
        fuelCheck(fuelRecords($pdo,11)===[],'Leitura isolada por usuário.');
        fuelReject(static fn()=>fuelSave($pdo,11,$id,$input,1,str_repeat('b',32)));
        fuelReject(static fn()=>fuelDelete($pdo,11,$id,1));
        fuelSave($pdo,10,0,$second,0,str_repeat('b',32));
        fuelReject(static fn()=>fuelSave($pdo,10,0,$second,0,str_repeat('c',32)));
        fuelSave($pdo,10,$id,array_replace($input,['amount'=>'250']),1,str_repeat('d',32));
        fuelReject(static fn()=>fuelSave($pdo,10,$id,$input,1,str_repeat('d',32)));
        fuelReject(static fn()=>fuelDelete($pdo,10,$id,1));
        fuelDelete($pdo,10,$id,2);
        fuelCheck(count(fuelRecords($pdo,10))===1 && fuelAnalytics(fuelRecords($pdo,10),'2026-10-29')['last']===null,'Exclusão recalcula consumo.');
        echo "Abastecimentos: esquema idempotente, persistência, isolamento, revisão e exclusão OK.\n";
    } finally { $server->exec('DROP DATABASE '.$db); }
}
