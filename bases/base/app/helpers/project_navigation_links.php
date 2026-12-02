<?php
declare(strict_types=1);
/** Private navigation aliases. These records never grant access or accept arbitrary destinations. */
function projectNavigationRecordValid(mixed $record):bool{
 return is_array($record)&&isset($record['project'],$record['token'])&&is_string($record['project'])&&preg_match('/^[a-z0-9][a-z0-9-]{2,59}$/D',$record['project'])&&is_string($record['token'])&&strlen($record['token'])<=512&&preg_match('/^[A-Za-z0-9_-]+\.[a-f0-9]{64}$/D',$record['token']);
}
function projectNavigationDirectory(string $root,bool $create=false):string{
 $real=realpath($root);if(!$real||is_link($root))throw new DomainException('Não foi possível preparar os links curtos.');$path=$real;
 foreach(['storage','private','project_links']as$part){$path.='/'.$part;if(is_link($path))throw new DomainException('Armazenamento de links indisponível.');if(!is_dir($path)&&$create&&!@mkdir($path,0700)&&!is_dir($path))throw new DomainException('Armazenamento de links indisponível.');if(is_dir($path)&&!str_starts_with((string)realpath($path),$real.DIRECTORY_SEPARATOR))throw new DomainException('Armazenamento de links inválido.');}
 if($create){$deny=$path.'/.htaccess';if(is_link($deny)||(!is_file($deny)&&file_put_contents($deny,"Require all denied\n",LOCK_EX)===false))throw new DomainException('Proteção de links indisponível.');}
 return $path;
}
function projectNavigationRead(string $root,string $code):?array{
 if(!preg_match('/^[A-Za-z0-9_-]{22}$/D',$code))return null;
 try{$file=projectNavigationDirectory($root).'/'.$code.'.json';if(!is_file($file)||is_link($file)||filesize($file)>2048)return null;$record=json_decode((string)file_get_contents($file),true,8,JSON_THROW_ON_ERROR);return projectNavigationRecordValid($record)?$record:null;}catch(Throwable){return null;}
}
function projectNavigationRegister(string $root,string $project,string $token,string $key):string{
 $record=['project'=>$project,'token'=>$token];if(!projectNavigationRecordValid($record)||!preg_match('/^[a-f0-9]{64}$/D',$key))throw new DomainException('Não foi possível preparar o link deste jogador.');
 $code=rtrim(strtr(base64_encode(substr(hash_hmac('sha256','project-short-v1:'.$project.':'.$token,$key,true),0,16)),'+/','-_'),'=');$dir=projectNavigationDirectory($root,true);$path=$dir.'/'.$code.'.json';$lockPath=$dir.'/.registry.lock';if(is_link($lockPath)||is_link($path))throw new DomainException('Armazenamento de links indisponível.');$lock=@fopen($lockPath,'c+b');if(!$lock)throw new DomainException('Não foi possível preparar os links curtos.');@chmod($lockPath,0600);$tmp=null;
 try{
  if(!flock($lock,LOCK_EX))throw new DomainException('Tente gerar a lista novamente.');
  if(is_file($path)){if(projectNavigationRead($root,$code)!==$record)throw new DomainException('Não foi possível reutilizar o link deste jogador.');return $code;}
  $tmp=tempnam($dir,'.link-');$json=json_encode($record,JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES);if(!$tmp||file_put_contents($tmp,$json)!==strlen($json)||!chmod($tmp,0600)||!rename($tmp,$path))throw new DomainException('Não foi possível salvar os links curtos.');$tmp=null;return $code;
 }finally{if($tmp&&is_file($tmp))unlink($tmp);flock($lock,LOCK_UN);fclose($lock);}
}
function projectNavigationDestination(string $root,string $kind,string $code):?string{
 if(!in_array($kind,['p','a'],true)||!($record=projectNavigationRead($root,$code)))return null;
 $project=realpath($root.'/projects/'.$record['project']);$projects=realpath($root.'/projects');if(!$project||!$projects||is_link($root.'/projects/'.$record['project'])||!str_starts_with($project,$projects.DIRECTORY_SEPARATOR))return null;
 $route=$kind==='p'?'presenca.php':'solicitar-acesso.php';$file=$project.'/web/'.$route;if(!is_file($file)||is_link($file))return null;
 return '/projects/'.$record['project'].'/web/'.$route.'?t='.rawurlencode($record['token']);
}
