<?php
declare(strict_types=1);
/** Trusted installed-module contracts, never declarations supplied by an uploaded backup. */
final class ProjectDataRegistry
{
 private array $allowed=['project_users','project_settings'];private array $modules=[];private array $schemas=[];private array $prefixes=[];private array $groups=[];private array $keys=[];private array $defaults=[];private array $providers=[];private array $labels=[];
 const PROTECTED=['activity_logs','password_resets','project_data_audit','football_data_audit','project_access_tokens','project_wallet_requests','project_wallet_movements'];
 const SETTINGS=['site_name','theme','logo','favicon','participant_context','participant_label','participant_label_plural','core_project_id','core_api_key'];
 public function __construct(private string $moduleRoot){
  $base=dirname($moduleRoot).'/app/database/schema.sql';if(is_file($base))$this->discover((string)file_get_contents($base));
  $manifests=[];foreach(glob($moduleRoot.'/*/module.json')?:[]as$file){$dir=realpath(dirname($file));$parent=realpath($moduleRoot);if(!$dir||!$parent||!str_starts_with($dir,$parent.DIRECTORY_SEPARATOR)||is_link(dirname($file)))throw new DomainException('Módulo fora da pasta do projeto.');$m=json_decode((string)file_get_contents($file),true,64,JSON_THROW_ON_ERROR);if(!is_array($m))throw new DomainException('Módulo sem contrato de dados válido.');$manifests[basename($dir)]=[$dir,$m];}
  $states=[];$visit=function(string $slug)use(&$visit,&$states,$manifests):void{
   if(($states[$slug]??0)===2)return;if(($states[$slug]??0)===1)throw new DomainException('Dependência circular entre módulos.');$states[$slug]=1;[$dir,$m]=$manifests[$slug];
   foreach($m['attach_to']??[]as$parent)if(isset($manifests[$parent]))$visit($parent);
   $policy=$m['data_policy']??['version'=>1,'backup'=>true,'reset'=>true];if(($policy['version']??0)!==1||($policy['backup']??true)!==true)throw new DomainException('O módulo '.($m['label']??$slug).' ainda não permite backup pelo Sistema.');
   $tables=$m['database']['tables']??[];foreach($tables as$table)$this->allow((string)$table);
   $files=glob($dir.'/database/*.sql')?:[];foreach($files as$file){$real=realpath($file);if(!$real||!str_starts_with($real,$dir.DIRECTORY_SEPARATOR)||is_link($file))throw new DomainException('Estrutura de módulo inválida.');$found=$this->discover((string)file_get_contents($real));$tables=array_merge($tables,$found);}
   $schema=$m['database']['schema']??null;if(is_string($schema)&&$schema!==''){$real=realpath($dir.'/'.$schema);if(!$real||!str_starts_with($real,$dir.DIRECTORY_SEPARATOR))throw new DomainException('Schema de módulo inválido.');$this->schemas[$slug]=$real;}
   $this->prefixes=array_merge($this->prefixes,[$slug.'_'],$policy['settings_prefixes']??[]);$this->groups=array_merge($this->groups,[$slug],$policy['settings_groups']??[]);$this->keys=array_merge($this->keys,$policy['settings_keys']??[]);
   foreach($policy['settings_defaults']??[]as$default){if(!is_array($default)||!isset($default['key'],$default['value'],$default['group']))throw new DomainException('Padrões do módulo inválidos.');$this->defaults[]=$default;}
   if(isset($policy['summary_provider'])){$provider=realpath($dir.'/'.$policy['summary_provider']);if(!$provider||!str_starts_with($provider,$dir.DIRECTORY_SEPARATOR)||!is_file($provider))throw new DomainException('Resumo do módulo inválido.');$this->providers[]=$provider;$this->labels=array_replace($this->labels,$policy['summary_labels']??[]);}
   $this->modules[$slug]=['slug'=>$slug,'name'=>(string)($m['label']??$slug),'version'=>(string)($m['version']??'0'),'policy_version'=>1,'reset'=>($policy['reset']??true)===true,'tables'=>array_values(array_unique(array_filter($tables,fn($t)=>!$this->protected((string)$t))))];$states[$slug]=2;
  };foreach(array_keys($manifests)as$slug)$visit($slug);
  $this->allowed=array_values(array_unique(array_filter($this->allowed,fn($t)=>!$this->protected($t))));
 }
 private function allow(string $table):void{if(!preg_match('/^[a-z][a-z0-9_]{0,63}$/D',$table))throw new DomainException('Identificador de dados inválido.');$this->allowed[]=$table;}
 private function discover(string $sql):array{preg_match_all('/CREATE TABLE(?: IF NOT EXISTS)?\s+`?([a-z][a-z0-9_]*)`?/i',$sql,$m);foreach($m[1]as$table)$this->allow($table);return $m[1];}
 public function protected(string $table):bool{return in_array($table,self::PROTECTED,true)||str_ends_with($table,'_mutex');}
 public function tables():array{return $this->allowed;}
 public function modules():array{return array_values($this->modules);}
 public function descriptor():array{$out=[];foreach($this->modules as$slug=>$m){$tables=$m['tables'];sort($tables);$out[$slug]=[$m['version'],$m['policy_version'],$tables];}ksort($out);return $out;}
 public function summaries(array $data):array{$values=[];foreach($this->providers as$file){$provider=require $file;if(!is_callable($provider))throw new DomainException('Resumo de módulo indisponível.');$values=array_replace($values,$provider($data));}return $values;}
 public function summaryLabels():array{return $this->labels;}
 public function schemas():array{return $this->schemas;}
 public function mayReset():bool{foreach($this->modules as$m)if(!$m['reset'])return false;return true;}
 public function filter(PDO $pdo,string $table):string{
  if($table==='project_users')return "role<>'ADMIN'";
  if($table==='finance_settings')return "setting_key<>'finance_mode'";
  if($table!=='project_settings')return '1=1';
  $conditions=[];foreach(array_unique($this->prefixes)as$prefix){if(!preg_match('/^[a-z0-9_]+$/D',$prefix))throw new DomainException('Prefixo do módulo inválido.');$conditions[]='LEFT(setting_key,'.strlen($prefix).')='.$pdo->quote($prefix);}
  foreach(array_unique($this->groups)as$group)$conditions[]='setting_group='.$pdo->quote($group);foreach(array_unique($this->keys)as$key)$conditions[]='setting_key='.$pdo->quote($key);
  return '('.($conditions?implode(' OR ',$conditions):'0').') AND setting_key NOT IN ('.implode(',',array_map([$pdo,'quote'],self::SETTINGS)).") AND LEFT(setting_key,5)<>'core_'";
 }
 public function settingAllowed(array $row):bool{if(in_array($row['setting_key'],self::SETTINGS,true)||str_starts_with($row['setting_key'],'core_'))return false;if(in_array($row['setting_group'],$this->groups,true)||in_array($row['setting_key'],$this->keys,true))return true;foreach($this->prefixes as$p)if(str_starts_with($row['setting_key'],$p))return true;return false;}
 public function seed(PDO $pdo):void{
  foreach($this->schemas as$file){preg_match_all('/^INSERT\s[\s\S]*?;/m',(string)file_get_contents($file),$matches);foreach($matches[0]as$sql){if(!preg_match('/^INSERT(?: IGNORE)? INTO `?([a-z_]+)`?/',$sql,$m))continue;$table=$m[1];if(!in_array($table,$this->allowed,true)||in_array($table,['project_users','project_settings','finance_settings'],true))continue;$pdo->exec($sql);}}
  foreach($this->defaults as$row){if(!$this->settingAllowed(['setting_key'=>$row['key'],'setting_group'=>$row['group']]))throw new DomainException('Módulo tentou redefinir configuração do Sistema.');$pdo->prepare('INSERT INTO project_settings(setting_key,setting_value,setting_group) VALUES(?,?,?) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value),setting_group=VALUES(setting_group)')->execute([$row['key'],$row['value'],$row['group']]);}
 }
}
