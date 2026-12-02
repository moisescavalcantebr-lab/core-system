<?php
copy($root.'/modules/financeiro/dashboard.php',$fixture.'/modules/financeiro/dashboard.php');
mkdir($fixture.'/modules/financeiro_futebol/database',0700,true);
copy($root.'/modules/financeiro_futebol/database/schema.sql',$fixture.'/modules/financeiro_futebol/database/schema.sql');
file_put_contents($routes.'test-finance-dashboard.php','<?php require __DIR__."/../../app/bootstrap/project_bootstrap.php";requireProjectAdmin();$panels=require PROJECT_PATH."/modules/meu_time/dashboard.php";$content="";foreach($panels as$panel)if(($panel["group"]??"")==="financeiro")$content.=$panel["html"];$panel=require PROJECT_PATH."/modules/financeiro/dashboard.php";$content.=$panel["html"];$content="<div class=dash-panel-grid>".$content."</div>";require APP_PATH."/views/layout_admin.php";');
$financeRecords=$pdo->query('SELECT * FROM finance_entries ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
foreach(['Start','Gratis']as$dashboardPlan){
    file_put_contents($fixture.'/test-plan','Plano '.$dashboardPlan);
    file_put_contents($fixture.'/project.json',json_encode(['plan_name'=>'Plano '.$dashboardPlan,'billing_cycle'=>$dashboardPlan==='Gratis'?'free':'monthly']));
    $page=trackingRoute($routes.'test-finance-dashboard.php');
    trackingCheck(str_contains($page,'football-finance-dashboard')&&str_contains($page,'football-finance-dashboard-appearance')&&str_contains($page,'Caixa do time'),'Financeiro sem visual compartilhado');
    trackingCheck(str_contains($page,'R$ 150,00')&&str_contains($page,'R$ 20,00'),'Financeiro perdeu entradas ou saidas');
    trackingCheck(str_contains($page,'data-finance-chart-tab="m6"')&&str_contains($page,'data-finance-chart-tab="m12"'),'Financeiro perdeu periodos comuns');
    if($dashboardPlan==='Start'){
        trackingCheck(str_contains($page,'data-start-money="cash">R$ 130,00')&&str_contains($page,'data-start-money="reserved">R$ 100,00'),'Start perdeu saldo e creditos');
        trackingCheck(str_contains($page,'data-finance-chart-tab="year"')&&!str_contains($page,'Ver upgrade'),'Start perdeu categorias avancadas ou mostra upgrade');
    }else{
        trackingCheck(!str_contains($page,'data-start-money=')&&!str_contains($page,'data-finance-chart-tab="year"')&&str_contains($page,'Ver upgrade'),'Gratis recebeu dados ou periodos exclusivos do Start');
        trackingCheck(str_contains($page,'R$ 130,00'),'Gratis perdeu saldo atual');
    }
    trackingCheck($financeRecords===$pdo->query('SELECT * FROM finance_entries ORDER BY id')->fetchAll(PDO::FETCH_ASSOC),'Visual alterou lancamentos financeiros');
    file_put_contents($root.'/_deploy/football-finance-dashboard-'.strtolower($dashboardPlan).'-preview.html',$page);
}
unlink($fixture.'/test-plan');
file_put_contents($fixture.'/project.json',json_encode(['plan_name'=>'Plano Start','billing_cycle'=>'monthly']));
echo "PASS: Financeiro Gratis/Start com estilo compartilhado, valores preservados, periodos e recursos por plano.\n";
