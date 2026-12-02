<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(1);
// Render real view bodies with synthetic values. No bootstrap, DB, account or payment access.
$root=dirname(__DIR__,2);$out=$root.'/_deploy/system-pages-preview';if(!is_dir($out))mkdir($out,0755,true);
define('PROJECT_URL','/projects/visual-preview/web');
function flash_show():void{}
function csrf_field():string{return '<input type="hidden" name="_csrf" value="visual-fixture">';}
function media(string$p):string{return '/preview.svg';}
function upgradeRank(string$name):int{return str_contains($name,'Plus')?2:(str_contains($name,'Start')?1:0);}
function upgradeMoney(float$value):string{return 'R$ '.number_format($value,2,',','.');}
function upgradeCycleLabel(string$cycle):string{return $cycle==='annual'?'Anual':'Mensal';}
function upgradePlanFeatures(?string$json,string$base,string$name):array{return ['Organização do projeto e acesso aos recursos do plano','Controle das atividades e acompanhamento do histórico','Configurações e identidade do projeto'];}
function upgradePlanDiscountPercent(?string$json):float{return (float)(json_decode($json?:'{}',true)['discount']??0);}
function upgradeAutoModules(array$modules):array{return $modules;}
function upgradeModulePriceForCycle(array$m,string$c):float{return $c==='annual'?49.0:4.9;}
function upgradeTotalForCycle(array$p,array$modules):float{return (float)$p['effective_price']+array_sum(array_map(fn($m)=>upgradeModulePriceForCycle($m,$p['billing_cycle']),$modules));}
$targets=[];
foreach(['bases','projects']as$group)foreach(glob($root.'/'.$group.'/*',GLOB_ONLYDIR)?:[]as$dir){if(is_file($dir.'/web/admin/profile/index.php'))$targets[$group.'-'.basename($dir)]=$group.'/'.basename($dir);}
$pages=['profile'=>'profile/index.php','settings'=>'settings/index.php','upgrade'=>'upgrade/index.php','checkout'=>'upgrade/checkout.php'];
$themes=['dark','light','sunset'];$count=0;
foreach($targets as$target=>$relative)foreach($themes as$theme)foreach($pages as$page=>$file)foreach($page==='checkout'?['funded','low']:['normal']as$state){
    $source=(string)file_get_contents($root.'/'.$relative.'/web/admin/'.$file);
    preg_match('~ob_start\(\);\s*\?>~',$source,$start,PREG_OFFSET_CAPTURE);preg_match('~<\?php\s*\$content\s*=\s*ob_get_clean\(\);~',$source,$end,PREG_OFFSET_CAPTURE);
    $offset=$start[0][1]+strlen($start[0][0]);$body=substr($source,$offset,$end[0][1]-$offset);
    $user=['name'=>'Marina da Silva','email'=>'marina@example.test','avatar'=>'preview.svg'];
    $siteName='Projeto de demonstração';$logo='preview.svg';$favicon='preview.svg';$error=null;
    $coreProject=['id'=>10,'base_id'=>1,'base_slug'=>'futebol','plan_id'=>1,'plan_name'=>'Plano Grátis'];
    $currentPlanName='Plano Grátis';$currentRank=0;$walletBalance=$state==='low'?0.0:200.0;$walletText=upgradeMoney($walletBalance);
    $availablePlans=[['id'=>1,'name'=>'Plano Grátis','billing_cycle'=>'free','starting_price'=>0,'limits_json'=>'{}'],['id'=>2,'name'=>'Plano Start','billing_cycle'=>'monthly','starting_price'=>29.9,'limits_json'=>'{}'],['id'=>3,'name'=>'Plano Plus','billing_cycle'=>'annual','starting_price'=>299.9,'limits_json'=>'{"discount":10}']];
    $availableModules=[['label'=>'Agenda','price'=>4.9]];$autoModules=$availableModules;
    $requests=[['plan_name'=>'Plano Start','billing_cycle'=>'monthly','reviewed_at'=>'2026-10-29 10:00:00','created_at'=>'2026-10-28 10:00:00','status'=>'approved','amount'=>34.8],['plan_name'=>'Plano Plus','billing_cycle'=>'annual','reviewed_at'=>null,'created_at'=>'2026-10-30 10:00:00','status'=>'pending','amount'=>348.9]];
    $planId=2;$plan=$availablePlans[1];$selectedPrice=['base_plan_price_id'=>22,'billing_cycle'=>'monthly','effective_price'=>29.9];$prices=[$selectedPrice,['base_plan_price_id'=>23,'billing_cycle'=>'annual','effective_price'=>299.9]];$checkoutTotal=upgradeTotalForCycle($selectedPrice,$autoModules);
    ob_start();eval('?>'.$body);$content=ob_get_clean();
    $title=['profile'=>'Meu Perfil','settings'=>'Configurações','upgrade'=>'Upgrade','checkout'=>'Confirmar Upgrade'][$page];
    $nav='';foreach(['profile'=>'Perfil','upgrade'=>'Upgrade','settings'=>'Configurações']as$key=>$label)$nav.='<a class="c-sidebar-link '.($page===$key||($page==='checkout'&&$key==='upgrade')?'active':'').'" href="#">'.$label.'</a>';
    $asset='/assets/'.$target.'/css/';
    $html='<!doctype html><html lang="pt-br"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>'.$title.'</title><link rel="stylesheet" href="'.$asset.'core_admin.css"><link rel="stylesheet" href="'.$asset.'themes/'.$theme.'.css"></head><body class="c-app"><header class="c-header"><div class="c-header-inner"><span class="c-header-title">Projeto de demonstração</span><span class="c-user-name">Marina</span></div></header><div class="c-layout"><aside class="c-sidebar"><nav class="c-sidebar-nav"><div class="c-sidebar-section"><div class="c-sidebar-title">Sistema</div>'.$nav.'</div></nav></aside><main class="c-content">'.$content.'</main></div></body></html>';
    file_put_contents($out.'/'.$target.'-'.$page.'-'.$theme.'-'.$state.'.html',$html);$count++;
}
file_put_contents($out.'/targets.json',json_encode($targets,JSON_THROW_ON_ERROR));
echo 'PASS: '.$count.' prévias reais das páginas com dados fictícios; '.count($targets).' bases/projetos; nenhum banco ou serviço externo acessado.'.PHP_EOL;
