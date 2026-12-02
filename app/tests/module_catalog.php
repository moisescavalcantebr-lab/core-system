<?php
declare(strict_types=1);
require dirname(__DIR__).'/helpers/module_catalog.php';
$checks=0;
function catalogCheck(bool $ok,string $message):void{global$checks;if(!$ok)throw new RuntimeException($message);$checks++;}
function catalogFixture(string $slug,string $kind='main',array $parents=[],bool $installed=false,string $status='draft'):array{return ['slug'=>$slug,'label'=>$slug,'description'=>'','tags'=>[],'kind'=>$kind,'attach_to'=>$parents,'installed'=>$installed,'status'=>$status,'category'=>'Teste','segments'=>['teste'],'display_order'=>0,'recommended_bases'=>['outra-base']];}
$items=[catalogFixture('principal','main',[],true),catalogFixture('outro'),catalogFixture('addon','addon',['principal','outro']),catalogFixture('neto','addon',['addon']),catalogFixture('antigo','addon',['principal'],false,'deprecated'),catalogFixture('orfao','addon',['ausente'])];
$all=baseModuleCatalog($items,true,[]);
catalogCheck(count($all['modules'])===6,'Catálogo ocultou módulo não recomendado.');
catalogCheck($all['children']['principal']===['addon'],'Addon não foi agrupado.');
catalogCheck($all['children']['addon']===['neto'],'Addon encadeado foi perdido.');
catalogCheck($all['legacy']===['antigo'],'Descontinuado misturado ao catálogo ativo.');
catalogCheck(in_array('orfao',$all['roots'],true),'Addon sem pai conhecido desapareceu.');
$search=baseModuleCatalog($items,true,['search'=>'neto']);
catalogCheck(array_column($search['modules'],'slug')===['principal','addon','neto'],'Busca perdeu os ancestrais.');
catalogCheck(isset($search['context']['principal'],$search['context']['addon']),'Busca não identificou contexto.');
$state=baseModuleCatalog($items,true,['state'=>'available']);
catalogCheck(isset($state['context']['principal'])&&$state['children']['principal']===['addon'],'Filtro de situação perdeu pai instalado.');
catalogCheck(count(baseModuleCatalog($items,false,[])['modules'])===1,'Modo instalado expôs catálogo completo.');
$incomplete=baseModuleCatalog([catalogFixture('pai'),catalogFixture('filho','addon',['pai'],true)],false,[]);
catalogCheck(array_column($incomplete['modules'],'slug')===['filho'],'Modo protegido expôs pai não instalado.');
catalogCheck(baseModuleCatalog($items,true,['search'=>'inexistente'])['modules']===[],'Busca sem resultado mostrou módulos.');
$cycle=baseModuleCatalog([catalogFixture('a','addon',['b']),catalogFixture('b','addon',['a'])],true,[]);
catalogCheck(count($cycle['modules'])===2&&count($cycle['roots'])>0,'Ciclo ocultou módulos.');
$root=dirname(__DIR__,2);$actual=[];
foreach(glob($root.'/modules/*/module.json')?:[]as$file){$m=json_decode((string)file_get_contents($file),true,512,JSON_THROW_ON_ERROR);$slug=basename(dirname($file));if($slug==='planos')continue;$actual[]=array_replace(catalogFixture($slug),$m,['slug'=>$slug,'installed'=>false,'display_order'=>0]);}
$real=baseModuleCatalog($actual,true,[]);
catalogCheck(count($real['modules'])===count($actual),'Catálogo real perdeu itens.');
catalogCheck(in_array('meu_time',$real['roots'],true)&&in_array('crypto_dca_manager',$real['roots'],true),'Catálogo real continuou limitado ao segmento.');
catalogCheck(in_array('categorias',$real['children']['financeiro']??[],true),'Addon financeiro não agrupado.');
catalogCheck(in_array('treino',$real['legacy'],true),'Addon descontinuado não separado.');
echo 'PASS: '.$checks.' verificações de catálogo completo, relações, dependências múltiplas, busca, contexto, ciclos e legados. Sem banco ou instalação.'.PHP_EOL;
