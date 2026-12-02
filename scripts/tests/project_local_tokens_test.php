<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') exit(1);
$root=dirname(__DIR__,2);
require $root.'/app/bootstrap/bootstrap.php';
require $root.'/app/services/projects/ProjectProvisioner.php';
require $root.'/app/services/projects/templates/project_local_tokens.php';
if (!coreIsLocal() || !in_array($config['db']['host'],['db','localhost','127.0.0.1'],true)) throw new RuntimeException('Somente MySQL local.');
function ptAssert(bool $ok,string $message): void {if(!$ok) throw new RuntimeException($message);}
$canonical=hash_file('sha256',$root.'/app/services/projects/templates/project_local_tokens.php');
foreach(glob($root.'/bases/*/web/create-password.php') as $page){
    $base=dirname($page,2);$source=file_get_contents($page);
    ptAssert(hash_file('sha256',$base.'/app/helpers/project_local_tokens.php')===$canonical,'Helper divergente: '.basename($base));
    ptAssert(strpos($source,'projectLocalTokenBridge($project)')<strpos($source,'/web/api/validate-token.php'),'Fluxo local ausente: '.basename($base));
}
echo "PASS: sete bases com helper identico e fluxo local antes da chamada HTTP.\n";
class ProjectTokenFailingPDO extends PDO {
    public function prepare(string $query,array $options=[]): PDOStatement|false {
        if(str_starts_with($query,'UPDATE project_access_tokens SET used=1')) throw new PDOException('synthetic rollback check');
        return parent::prepare($query,$options);
    }
}
foreach(['futebol','financeiro','cripto','marketing'] as $baseSlug){
    $stmt=$pdo->prepare('SELECT id FROM bases WHERE slug=?');$stmt->execute([$baseSlug]);$baseId=(int)$stmt->fetchColumn();
    ptAssert($baseId>0,'Base ausente.');
    $slug='access-check-'.bin2hex(random_bytes(5));$fixture=null;$curl=null;
    try {
        $fixture=ProjectProvisioner::createFreeProject($pdo,['name'=>'Teste temporario acesso','slug'=>$slug,'owner_name'=>'Teste local','owner_email'=>'access-check@example.invalid','base_id'=>$baseId]);
        $db=require $root.'/projects/'.$slug.'/app/config/database.php';
        $projectPdo=new PDO('mysql:host='.$db['host'].';dbname='.$db['name'].';charset=utf8mb4',$db['user'],$db['pass'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
        ptAssert(hash_file('sha256',$root.'/projects/'.$slug.'/app/helpers/project_local_tokens.php')===$canonical,'Provisionamento nao copiou helper.');
        $insert=$pdo->prepare('INSERT INTO project_access_tokens(project_id,email,token,expires_at,used) VALUES(?,?,?,DATE_ADD(NOW(),INTERVAL ? SECOND),?)');
        $valid=bin2hex(random_bytes(32));$expired=bin2hex(random_bytes(32));$used=bin2hex(random_bytes(32));$wrongOwner=bin2hex(random_bytes(32));
        foreach([[$valid,3600,0,$fixture['owner_email']],[$expired,-3600,0,$fixture['owner_email']],[$used,3600,1,$fixture['owner_email']],[$wrongOwner,3600,0,'other@example.invalid']] as [$token,$seconds,$consumed,$email]) $insert->execute([$fixture['project_id'],$email,$token,$seconds,$consumed]);
        $bridgeConfig=CoreDatabaseRoles::bridgeConfig($config,$root.'/projects/'.$slug);
        $bridgePdo=CoreDatabaseRoles::connect($bridgeConfig);
        $bridge=new ProjectLocalAccessTokens($bridgePdo,(int)$fixture['project_id'],$slug,$fixture['db_name'],$baseSlug);
        foreach([$expired,$used,$wrongOwner,'invalid-token'] as $token){
            try {$bridge->validate($token);throw new LogicException('Token invalido aceito.');}catch(InvalidArgumentException $e){}
        }
        foreach([[(int)$fixture['project_id']+100000,$baseSlug],[(int)$fixture['project_id'],'wrong-base']] as [$pid,$base]){
            try {(new ProjectLocalAccessTokens($pdo,$pid,$slug,$fixture['db_name'],$base))->validate($valid);throw new LogicException('Outro projeto/base aceito.');}catch(InvalidArgumentException $e){}
        }
        try {new ProjectLocalAccessTokens($pdo,(int)$fixture['project_id'],$slug,'project_other',$baseSlug);throw new LogicException('Outro banco aceito.');}catch(RuntimeException $e){ptAssert(!($e instanceof LogicException),'Outro banco aceito.');}
        $d=$bridgeConfig;$fail=new ProjectTokenFailingPDO('mysql:host='.$d['host'].';dbname='.$d['name'].';charset=utf8mb4',$d['user'],$d['pass'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
        try {(new ProjectLocalAccessTokens($fail,(int)$fixture['project_id'],$slug,$fixture['db_name'],$baseSlug))->setPassword($valid,'synthetic-test-password');throw new LogicException('Falha nao simulada.');}catch(PDOException $e){}
        ptAssert((int)$projectPdo->query('SELECT COUNT(*) FROM project_users')->fetchColumn()===0,'Senha escrita sem consumo atomico.');$bridge->validate($valid);
        $curl=curl_init();
        curl_setopt_array($curl,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_SSL_VERIFYPEER=>false,CURLOPT_SSL_VERIFYHOST=>0,CURLOPT_HTTPHEADER=>['Host: localhost:8443'],CURLOPT_COOKIEFILE=>'',CURLOPT_TIMEOUT=>15,CURLOPT_FOLLOWLOCATION=>false]);
        $request=static function(string $token,?array $form=null)use($curl,$slug):array{
            curl_setopt($curl,CURLOPT_URL,'https://127.0.0.1/projects/'.$slug.'/web/create-password.php?'.http_build_query(['token'=>$token]));
            if($form!==null){curl_setopt($curl,CURLOPT_POST,true);curl_setopt($curl,CURLOPT_POSTFIELDS,http_build_query($form));}else{curl_setopt($curl,CURLOPT_HTTPGET,true);}
            $body=curl_exec($curl);$code=curl_getinfo($curl,CURLINFO_RESPONSE_CODE);
            ptAssert(is_string($body)&&!str_contains($body,'Warning')&&!str_contains($body,'Connection refused'),'Falha HTTP: status '.(int)$code.'; transporte '.curl_errno($curl).'; permissao '.(is_string($body)&&str_contains($body,'Permission denied')?'negada':'sem indicio').'.');
            return [$code,$body];
        };
        foreach([$expired,$used,'invalid-token'] as $token) ptAssert($request($token)[0]===403,'Token HTTP indevido.');
        [$code,$html]=$request($valid);ptAssert($code===200&&str_contains($html,'confirm_password'),'Formulario nao abriu.');
        preg_match('/name="_csrf" value="([a-f0-9]+)"/',$html,$matches);$csrf=$matches[1]??'';ptAssert($csrf!=='','CSRF ausente.');
        ptAssert($request($valid,['_csrf'=>'wrong','password'=>'synthetic-password','confirm_password'=>'synthetic-password'])[0]===403,'CSRF nao protegido.');
        [$code,$body]=$request($valid,['_csrf'=>$csrf,'password'=>'synthetic-password','confirm_password'=>'different-password']);ptAssert($code===200&&str_contains($body,'Confirme a mesma senha'),'Confirmacao nao validada.');
        $password=bin2hex(random_bytes(24));
        ptAssert($request($valid,['_csrf'=>$csrf,'password'=>$password,'confirm_password'=>$password])[0]===303,'Criacao de senha falhou.');
        $user=$projectPdo->query('SELECT role,password FROM project_users')->fetch(PDO::FETCH_ASSOC);ptAssert($user['role']==='ADMIN'&&password_verify($password,$user['password']),'Senha/administrador incorretos.');
        ptAssert($request($valid)[0]===403,'Reutilizacao de token permitida.');
        echo 'PASS: '.$baseSlug.' criado pelo instalador; formulario, CSRF, senha, expiracao, isolamento, rollback e uso unico.' . "\n";
    } finally {
        if($curl)curl_close($curl);
        if($fixture){
            ptAssert((bool)preg_match('/^access-check-[a-f0-9]{10}$/D',$slug)&&$fixture['db_name']===ProjectProvisioner::projectDatabaseName($slug),'Alvo de limpeza invalido.');
            $projectCredentials=ProjectDatabaseConfig::load($root.'/projects/'.$slug.'/app/config/database.php',$root.'/projects');
            ProjectDatabaseService::fromConfig($config)->remove($fixture['db_name'],$projectCredentials,is_file($root.'/projects/'.$slug.'/app/config/core_bridge.php')?CoreDatabaseRoles::privateConfig($root.'/projects/'.$slug.'/app/config/core_bridge.php'):null);
            $pdo->prepare('DELETE FROM project_access_tokens WHERE project_id=?')->execute([$fixture['project_id']]);
            $pdo->prepare('DELETE FROM project_logs WHERE project_id=?')->execute([$fixture['project_id']]);
            $pdo->prepare('DELETE FROM projects WHERE id=? AND slug=?')->execute([$fixture['project_id'],$slug]);
            $folder=realpath($root.'/projects/'.$slug);ptAssert($folder!==false&&str_starts_with($folder,realpath($root.'/projects').DIRECTORY_SEPARATOR),'Pasta fora de projects.');
            foreach(new RecursiveIteratorIterator(new RecursiveDirectoryIterator($folder,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST) as $item){ptAssert(!$item->isLink(),'Link inesperado.');$item->isDir()?rmdir($item->getPathname()):unlink($item->getPathname());}rmdir($folder);
        }
    }
}
echo "PASS: fixtures removidas; sem envio de e-mail ou alteracao dos projetos reais.\n";
