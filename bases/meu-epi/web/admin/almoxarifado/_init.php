<?php
declare(strict_types=1);
require dirname(__DIR__,3).'/app/bootstrap/project_bootstrap.php';
requireProjectAuth();require_once __DIR__.'/service.php';
ini_set('display_errors','0');header('Cache-Control: no-store, private');header('X-Content-Type-Options: nosniff');header('Referrer-Policy: same-origin');
$epi=new EpiService($pdo);
try{$epiUser=$epi->actor((int)($_SESSION['project_user_id']??0));}catch(DomainException $e){http_response_code(403);exit('Acesso aos EPIs indisponível para esta conta.');}
$epiAdmin=$epiUser['role']==='ADMIN';$epiUrl=PROJECT_URL.'/admin/almoxarifado';
function epiEscape(mixed $v):string{return htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
function epiId(mixed $v):int{$id=filter_var($v,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);if(!$id)throw new DomainException('Identificador inválido.');return $id;}
function epiWhen(?string $value):string{return $value?(new DateTimeImmutable($value,new DateTimeZone('UTC')))->setTimezone(new DateTimeZone('America/Sao_Paulo'))->format('d/m/Y H:i'):'—';}
function epiUpload(string $field,?int $item=null):?string{
    $f=$_FILES[$field]??null;
    if($item!==null&&is_array($f)){$nested=$f;$f=[];foreach(['error','tmp_name']as$key)$f[$key]=is_array($nested[$key]??null)?($nested[$key][$item]??null):null;}
    if(!$f||($f['error']??UPLOAD_ERR_NO_FILE)===UPLOAD_ERR_NO_FILE)return null;
    if(($f['error']??null)!==UPLOAD_ERR_OK||!is_string($f['tmp_name']??null)||!is_uploaded_file($f['tmp_name'])||filesize($f['tmp_name'])>5*1024*1024)throw new DomainException('Envie uma foto válida de até 5 MB.');
    return (string)file_get_contents($f['tmp_name']);
}
function &epiCart():array{
    global $epiUser;
    $key=hash('sha256',PROJECT_PATH).':'.(int)$epiUser['id'];
    if(!isset($_SESSION['epi_carts'][$key]))$_SESSION['epi_carts'][$key]=[];
    return $_SESSION['epi_carts'][$key];
}
function epiUploadHint():string{
    $limit=ini_get('upload_max_filesize');
    return 'JPEG, PNG ou WebP; até 5 MB e 16 megapixels por foto. Limite atual do servidor por arquivo: '.$limit.'. Se a foto falhar, preencha o motivo.';
}
function epiQuery(string $key,int $max=120):string{$value=$_GET[$key]??'';if(!is_string($value)||mb_strlen($value)>$max){http_response_code(400);exit('Filtro inválido.');}return trim($value);}
function epiPage():int{$p=filter_var($_GET['page']??1,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);if(!$p){http_response_code(400);exit('Página inválida.');}return $p;}
function epiCatalogReturn(mixed $query):string{
    if(!is_string($query)||strlen($query)>1500)return 'index.php';parse_str($query,$input);$safe=[];
    foreach(['q'=>120,'size'=>30]as$key=>$max)if(is_string($input[$key]??null)&&mb_strlen($input[$key])<=$max)$safe[$key]=$input[$key];
    if(in_array($input['availability']??null,['all','active','inactive'],true))$safe['availability']=$input['availability'];
    $page=filter_var($input['page']??1,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);$safe['page']=$page?:1;
    return 'index.php?'.http_build_query($safe);
}
function epiPagination(array $result,string $file,array $filters):void{
    global $epiUrl;
    echo '<nav class="epi-pagination" aria-label="Paginação"><span>'.(int)$result['total'].' registro(s) · Página '.(int)$result['page'].' de '.(int)$result['pages'].'</span>';
    foreach([-1=>'Anterior',1=>'Próxima']as$step=>$label){$page=$result['page']+$step;if($page<1||$page>$result['pages'])continue;$filters['page']=$page;echo '<a class="c-btn-secondary" href="'.epiEscape($epiUrl.'/'.$file.'?'.http_build_query($filters)).'">'.$label.'</a>';}echo '</nav>';
}
