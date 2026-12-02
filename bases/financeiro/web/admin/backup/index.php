<?php
declare(strict_types=1);
require __DIR__.'/../../../app/bootstrap/project_bootstrap.php';requireProjectAdmin();require_once APP_PATH.'/helpers/project_data_manager.php';
header('Cache-Control: no-store');ini_set('display_errors','0');
$state=&$_SESSION['project_data'][hash('sha256',PROJECT_PATH)];$state=is_array($state)?$state:[];
$service=null;$authorized=false;$error=null;$actor=(int)projectUser()['id'];$restore=null;
try{$service=projectDataService($pdo,$project);$service->authorize($actor);$authorized=true;}catch(Throwable $e){$error=$e instanceof DomainException?$e->getMessage():'Não foi possível preparar a proteção dos dados. Tente novamente.';}
if($_SERVER['REQUEST_METHOD']==='POST'){
 csrf_verify();try{
  if(!$service||!$authorized)throw new DomainException($error?:'Serviço indisponível.');
  $service->authorize($actor,is_string($_POST['password']??null)?$_POST['password']:'');$action=(string)($_POST['action']??'');
  if($action==='backup'){$bytes=$service->export();header('Content-Type: application/octet-stream');header('Content-Disposition: attachment; filename="backup-'.basename(PROJECT_PATH).'-'.date('Ymd-His').'.projeto"');header('Content-Length: '.strlen($bytes));echo $bytes;exit;}
  if($action==='inspect'){
   $file=$_FILES['backup']??[];if(($file['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_OK||!is_uploaded_file($file['tmp_name']??'')||filesize($file['tmp_name'])>ProjectDataManager::MAX)throw new DomainException('Escolha um backup .projeto válido dentro do limite de envio do servidor.');
   $bytes=(string)file_get_contents($file['tmp_name']);$restore=$service->decode($bytes);$state['restore']=['bytes'=>$bytes,'expires'=>time()+900,'actor'=>$actor];
  }elseif(in_array($action,['reset','restore'],true)){
   $review=$state['review']??null;if(!$review||($review['expires']??0)<time()||($review['actor']??0)!==$actor||!is_string($_POST['request_key']??null)||!hash_equals($review['key'],$_POST['request_key']))throw new DomainException('A revisão expirou. Reabra a página.');
   if(($_POST['confirmed']??'')!=='1'||($_POST['finance_ack']??'')!=='1'||($_POST['backup_ack']??'')!=='1')throw new DomainException('Confirme os avisos sobre os dados, o financeiro e o backup.');
   $phrase=$action==='reset'?'REINICIAR PROJETO':'RESTAURAR BACKUP';if(trim((string)($_POST['phrase']??''))!==$phrase)throw new DomainException('Digite '.$phrase.' para confirmar.');
   if($action==='restore'){$pending=$state['restore']??null;if(!$pending||$pending['expires']<time()||$pending['actor']!==$actor)throw new DomainException('Envie o backup novamente para conferir.');$restore=$service->decode($pending['bytes']);}
   $service->apply($action,$review['digest'],$review['key'],$restore);$_SESSION['project_data_generation'][hash('sha256',PROJECT_PATH)]=(int)$pdo->query('SELECT COALESCE(MAX(id),0) FROM project_data_audit')->fetchColumn();$_SESSION['_csrf']=bin2hex(random_bytes(32));unset($state['restore'],$state['review']);flash('success',$action==='reset'?'Projeto reiniciado. Administração e carteira do Core preservadas.':'Backup restaurado. Administração atual preservada. Convites antigos foram revogados.');redirect(PROJECT_URL.'/admin/backup/index.php');exit;
  }else throw new DomainException('Ação inválida.');
 }catch(Throwable $e){$error=$e instanceof DomainException?$e->getMessage():'Operação não concluída. Nenhuma alteração parcial foi mantida.';error_log('Project data operation: '.get_class($e));}
}
if(!in_array($_SERVER['REQUEST_METHOD'],['GET','POST'],true)){http_response_code(405);exit;}
$current=null;$summary=null;
if($service&&$authorized){try{$current=$service->snapshot();$summary=$service->summary($current);$state['review']=['digest'=>$service->digest($current),'key'=>bin2hex(random_bytes(32)),'actor'=>$actor,'expires'=>time()+900];}catch(Throwable $e){$current=null;$summary=null;unset($state['review']);$error=$e instanceof DomainException?$e->getMessage():'Não foi possível conferir os dados.';}}
if(!$restore&&isset($state['restore'])&&$state['restore']['expires']>=time()&&$state['restore']['actor']===$actor){try{$restore=$service?->decode($state['restore']['bytes']);}catch(Throwable){unset($state['restore']);}}
$money=static fn($v)=>'R$ '.number_format((float)$v,2,',','.');$title='Backup do projeto';ob_start(); ?>
<div class="c-page project-data-page">
<header class="c-page-header"><div><h1 class="c-page-title">Backup do projeto</h1><p class="pd-subtitle">Proteja e recupere os dados do seu projeto.</p><div class="pd-context"><span><strong>Projeto:</strong> <?= htmlspecialchars((string)($project['name']??basename(PROJECT_PATH))) ?></span><span><strong>Base:</strong> <?= htmlspecialchars($service?->base()??'') ?></span></div></div><a class="c-btn-secondary" href="<?= PROJECT_URL ?>/admin/dashboard.php">Voltar</a></header>
<div class="c-page-content"><?php flash_show(); ?>
<?php if($error): ?><section class="c-card pd-error" role="alert"><?= htmlspecialchars($error) ?></section><?php endif; ?>
<?php if($summary&&$current): ?>
<section class="c-card pd-overview"><h2>O que faz parte deste backup</h2><p>Dados do banco deste projeto, sem informações de outros projetos. Disponível somente ao administrador responsável no Core.</p>
<div class="project-data-grid"><div><span>Módulos instalados</span><strong><?= count($service->modules()) ?></strong></div><div><span>Registros incluídos</span><strong><?= array_sum($summary['counts']) ?></strong></div><div><span>Contas não administrativas</span><strong><?= $summary['counts']['project_users']??0 ?></strong></div></div>
<?php if($service->modules()): ?><div class="pd-module-tags"><?php foreach($service->modules()as$module): ?><span><?= htmlspecialchars($module['name']) ?></span><?php endforeach; ?></div><?php else: ?><p class="pd-muted">Este projeto utiliza os dados básicos da base, sem módulos adicionais instalados.</p><?php endif; ?>
<?php foreach($summary['money']as$key=>$value): ?><p><?= htmlspecialchars($summary['labels'][$key]??$key) ?>: <strong><?= $money($value) ?></strong></p><?php endforeach; ?>
<details class="pd-table-details"><summary>Ver tabelas e quantidades</summary><dl class="pd-table-list"><?php foreach($summary['counts']as$t=>$count): ?><div><dt><?= htmlspecialchars($t) ?></dt><dd><?= $count ?></dd></div><?php endforeach; ?></dl></details>
</section>
<div class="pd-file-notice"><strong>Sobre os arquivos:</strong> anexos armazenados no banco estão incluídos. Fotos e comprovantes guardados em pastas ficam fora deste backup. Esses arquivos permanecem no servidor durante o reset; em outro projeto, podem não estar disponíveis.</div>
<div class="pd-operations">
<section class="c-card pd-operation"><div class="pd-operation-heading"><span class="pd-step" aria-hidden="true">↓</span><div><h2>Fazer backup</h2><p>Salve uma cópia protegida dos dados atuais.</p></div></div><p>O arquivo é criptografado e vinculado ao responsável no Core. Outro administrador não pode restaurá-lo apenas por possuir o arquivo.</p>
<form method="post" class="project-data-form"><?= csrf_field() ?><input type="hidden" name="action" value="backup"><label>Senha atual do admin<input class="c-input" type="password" name="password" autocomplete="current-password" required></label><button class="c-btn-secondary pd-primary">Baixar backup protegido</button></form></section>
<section class="c-card pd-operation"><div class="pd-operation-heading"><span class="pd-step" aria-hidden="true">↑</span><div><h2>Restaurar backup</h2><p>Confira o arquivo antes de substituir os dados.</p></div></div><p>Use um arquivo gerado por este sistema. O responsável precisa ser o mesmo e os módulos devem ser compatíveis. A restauração substitui os dados atuais, sem misturar cadastros ou duplicar valores.</p>
<form method="post" enctype="multipart/form-data" class="project-data-form"><?= csrf_field() ?><input type="hidden" name="action" value="inspect"><label>Backup do projeto<input class="c-input" type="file" name="backup" accept=".projeto" required></label><label>Senha atual do admin<input class="c-input" type="password" name="password" autocomplete="current-password" required></label><button class="c-btn-secondary">Conferir backup antes de restaurar</button></form>
<?php if($restore):$incoming=$service->summary($restore); ?><div class="project-data-incoming"><h3>Backup conferido</h3><p>Projeto de origem: <?= htmlspecialchars($restore['source_slug']) ?> · Criado em <?= htmlspecialchars($restore['created_at']) ?></p><p>Registros no arquivo: <?= array_sum($incoming['counts']) ?> · Módulos compatíveis: <?= count($service->modules()) ?></p><?php foreach($incoming['money']as$key=>$value): ?><p><?= htmlspecialchars($incoming['labels'][$key]??$key) ?>: <?= $money($value) ?></p><?php endforeach; ?><p>O dinheiro real não é transferido pela importação. A conta administrativa e a carteira do destino permanecem.</p><?php $operation='restore';$button='Confirmar restauração';require __DIR__.'/confirmation.php'; ?></div><?php endif; ?>
</section>
</div>
<details class="c-card pd-danger" <?= $error&&($_POST['action']??'')==='reset'?'open':'' ?>><summary><span><strong>Reiniciar projeto completamente</strong><small>Área de atenção · apaga os dados de uso dos módulos</small></span><span class="pd-expand" aria-hidden="true">⌄</span></summary><div class="pd-danger-content"><p>Serão apagados os dados de uso dos módulos listados, seus cadastros, contas não administrativas, históricos e o financeiro do projeto, quando existente. Os padrões iniciais definidos pelos módulos serão recriados.</p><p><strong>Administração, nome e aparência do projeto, vínculo com o Core, plano e carteira entre admin e Core permanecem.</strong></p><p>Apagar registros não devolve dinheiro, não efetua pagamentos e não altera serviços externos. Você decide se deve resolver os valores antes de continuar.</p><?php if($service->mayReset()){$operation='reset';$button='Confirmar reset completo';require __DIR__.'/confirmation.php';}else{echo '<p>Um módulo ainda não permite reinício pelo Sistema.</p>';} ?></div></details>
<?php endif; ?></div></div>
<style>
.project-data-page .c-page-content{display:grid;gap:16px}
.project-data-page .c-page-header{align-items:flex-start;gap:16px}
.project-data-page .c-card{margin:0;min-width:0;overflow-wrap:anywhere;padding:20px;border-radius:12px}
.project-data-page h2{font-size:16px;margin:0 0 8px;line-height:1.4}
.project-data-page h3{font-size:15px}
.project-data-page p{line-height:1.6;font-size:13px;color:var(--text-secondary)}
.project-data-page .pd-subtitle{margin:7px 0 12px}
.pd-context{display:flex;flex-wrap:wrap;gap:8px 20px;font-size:12px;color:var(--text-secondary)}
.pd-context strong{color:var(--text-primary)}
.project-data-grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:12px;margin:18px 0}
.project-data-grid>div{padding:14px 16px;border:1px solid var(--border-color);border-radius:8px;background:var(--bg-main,var(--bg-card))}
.project-data-grid span{font-size:12px;color:var(--text-secondary)}
.project-data-grid strong{display:block;font-size:25px;line-height:1.3;margin-top:6px;color:var(--text-primary)}
.pd-module-tags{display:flex;flex-wrap:wrap;gap:6px;margin-bottom:14px}
.pd-module-tags span{border:1px solid var(--border-color);border-radius:6px;padding:4px 8px;font-size:12px}
.pd-table-details{border-top:1px solid var(--border-color);padding-top:12px}
.pd-table-details summary{cursor:pointer;font-size:12px;color:var(--text-secondary)}
.pd-table-list{margin:12px 0 0;font-size:12px}
.pd-table-list>div{display:flex;justify-content:space-between;gap:16px;padding:7px 0;border-bottom:1px solid var(--border-color)}
.pd-table-list dd{margin:0;flex-shrink:0;font-weight:600}
.pd-file-notice{font-size:12px;line-height:1.7;color:var(--text-secondary);padding:12px 16px;border-left:3px solid var(--primary-color,#3b82f6);background:var(--bg-card);border-radius:0 8px 8px 0}
.pd-file-notice strong{color:var(--text-primary)}
.pd-operations{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:16px;align-items:start}
.pd-operation-heading{display:flex;align-items:center;gap:12px;margin-bottom:14px}
.pd-operation-heading h2{margin-bottom:3px}.pd-operation-heading p{margin:0;font-size:12px}
.pd-step{display:flex;align-items:center;justify-content:center;width:38px;height:38px;flex-shrink:0;border:1px solid var(--border-color);border-radius:10px;color:var(--primary-color,#3b82f6);font-size:22px}
.project-data-form{display:grid;gap:14px;margin-top:18px;max-width:700px}
.project-data-form label{display:grid;gap:7px;font-size:12px;line-height:1.5}
.project-data-form .c-input{width:100%;min-width:0;box-sizing:border-box;min-height:42px;border-radius:7px}
.project-data-form input[type=file]{padding:8px}
.project-data-form .project-data-check{display:flex;gap:10px;align-items:start}
.project-data-check input{flex-shrink:0;width:18px;height:18px;margin:0}
.project-data-page .c-btn-secondary{min-height:42px;white-space:normal;max-width:100%;box-sizing:border-box;border-radius:7px;font-size:12px}
.project-data-page .pd-primary{border-color:var(--primary-color,#3b82f6);color:var(--primary-color,#3b82f6)}
.project-data-incoming{margin-top:20px;border-top:1px solid var(--border-color);padding-top:16px}
.project-data-page .pd-danger{padding:0;border-color:color-mix(in srgb,var(--border-color) 45%,#ef4444)}
.pd-danger>summary{display:flex;justify-content:space-between;align-items:center;gap:16px;cursor:pointer;list-style:none;padding:18px 20px}
.pd-danger>summary::-webkit-details-marker{display:none}.pd-danger>summary strong{font-size:14px;color:var(--text-primary)}
.pd-danger>summary small{display:block;margin-top:5px;font-size:12px;color:var(--text-secondary)}
.pd-expand{font-size:20px;color:var(--text-secondary)}.pd-danger[open] .pd-expand{transform:rotate(180deg)}
.pd-danger-content{padding:0 20px 20px;border-top:1px solid var(--border-color)}
.pd-danger-content button{border-color:#ef4444;color:#ef4444}
.pd-error{border-left:3px solid #ef4444}
.pd-danger>summary:focus-visible,.pd-table-details summary:focus-visible{outline:2px solid var(--primary-color,#3b82f6);outline-offset:3px}
@media(max-width:900px){.pd-operations{grid-template-columns:1fr}}
@media(max-width:540px){.project-data-grid{grid-template-columns:1fr;gap:8px}.project-data-grid>div{display:flex;align-items:center;justify-content:space-between;gap:12px;padding:10px 12px}.project-data-grid strong{font-size:22px;margin:0}.project-data-page .c-card{padding:16px}.project-data-page .pd-danger{padding:0}.pd-danger>summary{padding:16px}.pd-danger-content{padding:0 16px 16px}.project-data-page .c-page-header{flex-wrap:wrap}}
</style>
<?php $content=ob_get_clean();require APP_PATH.'/views/layout_admin.php';
