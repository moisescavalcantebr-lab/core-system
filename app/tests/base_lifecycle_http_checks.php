<?php
declare(strict_types=1);
$fixture=$root.'/http';
foreach(['web/admin/bases','app/actions/bases','app/bootstrap','storage']as$dir)mkdir($fixture.'/'.$dir,0700,true);
foreach(['web/admin/bases/index.php','web/admin/bases/lifecycle.php','web/admin/bases/retirements.php','app/actions/bases/lifecycle.php','app/actions/bases/delete.php','app/actions/bases/toggle_protection.php']as$file)copy($source.'/'.$file,$fixture.'/'.$file);
$bootstrap= <<<'PHP'
<?php
if(PHP_SAPI!=='cli-server')exit(1);
$source=getenv('CORE_LIFECYCLE_SOURCE');$test=json_decode(getenv('CORE_LIFECYCLE_DB'),true);
define('ROOT_PATH',$source);define('APP_PATH',$source.'/app');define('PUBLIC_PATH',$source.'/web');define('BASES_PATH',getenv('CORE_LIFECYCLE_BASES'));define('PROJECTS_PATH',BASES_PATH.'/no-projects');define('STORAGE_PATH',getenv('CORE_LIFECYCLE_FIXTURE').'/storage');
require APP_PATH.'/bootstrap/autoload.php';foreach(['csrf','flash','http','ui_helper','url_helper','environment','mail_center','base_manifest']as$helper)require_once APP_PATH.'/helpers/'.$helper.'.php';
$pdo=new PDO($test['dsn'],$test['user'],$test['pass'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$config=['app'=>['environment'=>($_SERVER['HTTP_X_TEST_ENV']??'local')],'app_url'=>'http://localhost'];$theme='dark';$coreSettings=['app_name'=>'Core','theme'=>'dark'];$_SESSION=['_csrf'=>str_repeat('a',64),'core_authenticated_at'=>time()];if(isset($_SERVER['HTTP_X_TEST_ACTOR']))$_SESSION['core_user']=['id'=>(int)$_SERVER['HTTP_X_TEST_ACTOR']];
PHP;
file_put_contents($fixture.'/app/bootstrap/bootstrap.php',$bootstrap);
$socket=stream_socket_server('tcp://127.0.0.1:0');$address=stream_socket_get_name($socket,false);fclose($socket);
$env=array_merge(getenv(),['CORE_LIFECYCLE_FIXTURE'=>$fixture,'CORE_LIFECYCLE_SOURCE'=>$source,'CORE_LIFECYCLE_BASES'=>$root,'CORE_LIFECYCLE_DB'=>json_encode(['dsn'=>'mysql:host='.$d['host'].';dbname='.$database.';charset=utf8mb4','user'=>$d['user'],'pass'=>$d['pass']])]);
$httpServer=proc_open([PHP_BINARY,'-S',$address,__DIR__.'/base_lifecycle.php'],[0=>['pipe','r'],1=>['file',$fixture.'/http.log','a'],2=>['file',$fixture.'/http.log','a']],$pipes,$fixture,$env);fclose($pipes[0]);
try{
    for($i=0;$i<40;$i++){if($socket=@stream_socket_client('tcp://'.$address,$errno,$errstr,.1)){fclose($socket);break;}usleep(100000);}
    $http=static function(string $uri,?int $actor=null,?array $post=null,bool $production=false)use($address):array{
        $curl=curl_init('http://'.$address.$uri);$headers=['X-Test-Env: '.($production?'production':'local')];if($actor)$headers[]='X-Test-Actor: '.$actor;
        curl_setopt_array($curl,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_FOLLOWLOCATION=>false,CURLOPT_TIMEOUT=>10,CURLOPT_HTTPHEADER=>$headers]);if($post!==null){curl_setopt($curl,CURLOPT_POST,true);curl_setopt($curl,CURLOPT_POSTFIELDS,http_build_query($post));}$html=curl_exec($curl);$status=curl_getinfo($curl,CURLINFO_HTTP_CODE);curl_close($curl);return[$status,(string)$html];
    };
    $uri='/web/admin/bases/lifecycle.php?id='.$child;
    checkLife($http($uri)[0]===302,'Anonymous lifecycle access');checkLife($http($uri,$user)[0]===403,'USER lifecycle access');
    foreach([false,true]as$production){foreach([$uri,'/web/admin/bases/index.php','/web/admin/bases/retirements.php']as$url){[$status,$html]=$http($url,$super,null,$production);checkLife($status===200&&!preg_match('/Fatal error|Warning:|Deprecated:/',$html),'UI render failed: '.$url.' '.strip_tags(substr($html,0,400)));}}
    checkLife($http('/app/actions/bases/lifecycle.php',$super)[0]===405,'Lifecycle GET mutation allowed');
    checkLife($http('/app/actions/bases/lifecycle.php',$super,['base_id'=>$child,'operation'=>'testing'])[0]===403,'Missing CSRF accepted');
    $post=['_csrf'=>str_repeat('a',64),'base_id'=>$child,'operation'=>'testing'];checkLife($http('/app/actions/bases/lifecycle.php',$admin,$post)[0]===303,'Preparation HTTP failed');
    checkLife($p->query('SELECT publication_status FROM bases WHERE id='.$child)->fetchColumn()==='published','HTTP preparation unpublished base');
    checkLife($http('/app/actions/bases/toggle_protection.php',$super,['_csrf'=>str_repeat('a',64),'id'=>$child])[0]===303,'Legacy toggle failed');
    checkLife($p->query('SELECT publication_status FROM bases WHERE id='.$child)->fetchColumn()==='published','Legacy toggle bypassed publication');
    $http('/app/actions/bases/delete.php',$super,['_csrf'=>str_repeat('a',64),'id'=>$child,'base_id'=>$child,'confirm_slug'=>'fixture-child']);checkLife((int)$p->query('SELECT COUNT(*) FROM bases WHERE id='.$child)->fetchColumn()===1,'Legacy delete bypassed publication');
    $post=['_csrf'=>str_repeat('a',64),'base_id'=>$child,'operation'=>'discontinue'];$http('/app/actions/bases/lifecycle.php',$admin,$post,true);checkLife($p->query('SELECT server_status FROM bases WHERE id='.$child)->fetchColumn()==='published','ADMIN production mutation');
    $http('/app/actions/bases/lifecycle.php',$super,$post,true);checkLife($p->query('SELECT server_status FROM bases WHERE id='.$child)->fetchColumn()==='discontinued','Production HTTP discontinuation failed');
}finally{if(is_resource($httpServer)){proc_terminate($httpServer);proc_close($httpServer);}}
