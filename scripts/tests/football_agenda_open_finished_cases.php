<?php
// Isolated routes/database from football_tracking_test.php.
file_put_contents($fixture.'/test-plan','Plano Start');
$project=['plan_name'=>'Plano Start','billing_cycle'=>'monthly'];
mkdir($routes.'agenda',0700,true);
foreach(glob($root.'/modules/agenda_futebol/web/admin/agenda/*.php')as$file)copy($file,$routes.'agenda/'.basename($file));
$agendaCases=[];
foreach(['friendly','training','championship']as$type){
    foreach(['active','draft','finished','canceled']as$state){
        $marker='Agenda ciclo '.$type.' '.$state;
        $pdo->prepare('INSERT INTO competitions(name,context,type,status) VALUES(?,?,?,?)')->execute([$marker,$type==='training'?'internal':'external',$type,$state]);
        $competition=(int)$pdo->lastInsertId();
        $pdo->prepare("INSERT INTO matches(competition_id,participant_a,participant_b,status,score_a,score_b) VALUES(?,'Meu Time',?,'finished',2,1)")->execute([$competition,$marker]);
        $agendaCases[]=[$competition,$type,$state,$marker];
    }
}
$finishedRoute=$routes.'agenda/index.php';
foreach($agendaCases as[$competition,$type,$state,$marker]){
    $page=trackingRoute($finishedRoute,[],['status'=>'finished','competition_id'=>$competition]);
    $visible=in_array($state,['active','draft'],true);
    trackingCheck(str_contains($page,$marker)===$visible,'Agenda exibiu incorretamente '.$type.' '.$state);
    trackingCheck(str_contains($page,'Finalizadas <span>'.($visible?'1':'0').'</span>'),'Contador incorreto para '.$type.' '.$state);
    trackingCheck(str_contains($page,'<small>'.($visible?'1':'0').' registro(s)</small>'),'Paginacao conta competicao encerrada');
    $scheduledPage=trackingRoute($finishedRoute,[],['status'=>'scheduled','competition_id'=>$competition]);
    trackingCheck(str_contains($scheduledPage,'Finalizadas <span>'.($visible?'1':'0').'</span>'),'Contador muda ao trocar de aba');
}
$readAllPages=static function(array $filters)use($finishedRoute):string{
    $html=trackingRoute($finishedRoute,[],['status'=>'finished',...$filters]);
    preg_match('/Página 1 de (\d+)/u',$html,$pagination);
    for($number=2;$number<=(int)($pagination[1]??1);$number++)$html.=trackingRoute($finishedRoute,[],['status'=>'finished',...$filters,'page'=>$number]);
    return $html;
};
$all=$readAllPages([]);
foreach($agendaCases as[$competition,$type,$state,$marker])trackingCheck(str_contains($all,$marker)===in_array($state,['active','draft'],true),'Agenda geral nao respeita ciclo');
foreach(['friendly','training','championship']as$type){
    $filtered=$readAllPages(['competition_type'=>$type]);
    trackingCheck(str_contains($filtered,'history.php?type='.$type),'Link do historico nao acompanha filtro');
    foreach($agendaCases as[$competition,$caseType,$state,$marker])trackingCheck(str_contains($filtered,$marker)===($caseType===$type&&in_array($state,['active','draft'],true)),'Filtro do tipo mostra arquivo ou outra modalidade');
}
[$openFriendly]=$agendaCases[0];
$preserved=$pdo->query('SELECT * FROM matches WHERE competition_id='.$openFriendly)->fetchAll(PDO::FETCH_ASSOC);
trackingRoute($routes.'competicoes/finish.php',['_csrf'=>'test','confirm_finish'=>'1'],['id'=>$openFriendly]);
$after=trackingRoute($finishedRoute,[],['status'=>'finished','competition_id'=>$openFriendly]);
trackingCheck(!str_contains($after,'Agenda ciclo friendly active')&&str_contains($after,'Finalizadas <span>0</span>'),'Finalizar nao limpou agenda');
$history=trackingRoute($routes.'competicoes/history.php',[],['type'=>'friendly']);
trackingCheck(str_contains($history,'Agenda ciclo friendly active'),'Encerrado sumiu do historico');
trackingCheck($preserved===$pdo->query('SELECT * FROM matches WHERE competition_id='.$openFriendly)->fetchAll(PDO::FETCH_ASSOC),'Filtro alterou resultados');
file_put_contents($root.'/_deploy/agenda-open-finished-preview.html',$all);
file_put_contents($fixture.'/test-plan','Plano Gratis');
$project=['plan_name'=>'Plano Gratis','billing_cycle'=>'free'];
$free=trackingRoute($finishedRoute,[],['status'=>'finished']);
trackingCheck(!str_contains($free,'Agenda ciclo training')&&!str_contains($free,'Agenda ciclo championship'),'Agenda Gratis mostrou Start');
trackingCheck(str_contains($free,'Ver histórico de competições'),'Agenda sem acesso ao historico');
file_put_contents($fixture.'/test-plan','Plano Start');
$project=['plan_name'=>'Plano Start','billing_cycle'=>'monthly'];
echo "PASS: Agenda Finalizadas somente de competicoes abertas, contagem, filtros, historico e resultados preservados.\n";
