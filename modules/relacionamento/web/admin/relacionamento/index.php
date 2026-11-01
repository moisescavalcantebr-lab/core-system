<?php
declare(strict_types=1);
require __DIR__.'/../../../app/bootstrap/project_bootstrap.php';require __DIR__.'/helpers.php';$actor=relationshipAdmin();$error='';
if($_SERVER['REQUEST_METHOD']==='POST'){relationshipCsrf();try{
    $action=relationshipText($_POST,'action',20,true);
    if($action==='settings')relationshipSaveSettings($pdo,$_POST);
    elseif($action==='step')relationshipSaveStep($pdo,$_POST);
    elseif($action==='suppress')relationshipSuppress($pdo,(int)($_POST['contact_id']??0),relationshipText($_POST,'reason',500,true),$actor);
    elseif($action==='preview')relationshipProcessQueue($pdo,new RelationshipPreviewSender());
    else throw new InvalidArgumentException('Acao invalida.');
    header('Location: '.PROJECT_URL.'/admin/relacionamento/index.php?saved=1',true,303);exit;
}catch(InvalidArgumentException|DomainException|OutOfBoundsException $e){http_response_code($e instanceof DomainException?409:422);$error=$e->getMessage();}}
$settings=relationshipSettings($pdo);$steps=$pdo->query('SELECT * FROM relationship_steps ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
$contacts=$pdo->query('SELECT * FROM relationship_contacts ORDER BY id DESC LIMIT 50')->fetchAll(PDO::FETCH_ASSOC);
$jobs=$pdo->query('SELECT o.*,c.email FROM relationship_outbox o JOIN relationship_contacts c ON c.id=o.contact_id ORDER BY o.id DESC LIMIT 30')->fetchAll(PDO::FETCH_ASSOC);
$events=$pdo->query('SELECT e.*,c.email FROM relationship_consent_events e JOIN relationship_contacts c ON c.id=e.contact_id ORDER BY e.id DESC LIMIT 30')->fetchAll(PDO::FETCH_ASSOC);
$publicBase=relationshipBase();$title='Relacionamento';ob_start(); ?>
<link rel="stylesheet" href="<?= PROJECT_URL ?>/assets/relacionamento/style.css">
<div class="relationship">
<div class="c-page-header"><div><h1>Relacionamento</h1><p>Inscrições confirmadas e sequência de acompanhamento.</p></div><a class="c-btn-secondary" href="<?= PROJECT_URL ?>/relationship-signup.php">Abrir inscrição</a></div>
<section class="c-card relationship-notice"><strong>Modo de prévia local</strong><p>Nenhum e-mail é enviado. Confirmações e mensagens ficam nesta área para teste. O envio depende de um provedor compatível e de validação antes da ativação.</p></section>
<?php if($error): ?><p role="alert" class="c-card"><?= relationshipEscape($error) ?></p><?php elseif(isset($_GET['saved'])): ?><p role="status">Alteração salva.</p><?php endif; ?>
<nav class="relationship-nav" aria-label="Relacionamento"><a href="#inscricoes">Inscrições</a><a href="#sequencia">Sequência</a><a href="#contatos">Contatos</a><a href="#mensagens">Prévias</a><a href="#historico">Histórico</a></nav>
<section class="c-card" id="inscricoes"><h2>Inscrições</h2><p>A escolha é opcional nas landings. Leads já cadastrados não entram na lista automaticamente.</p>
<form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="settings"><input type="hidden" name="revision" value="<?= (int)$settings['revision'] ?>">
<label>Receber inscrições para teste<select class="c-input" name="enabled"><option value="0" <?= !$settings['enabled']?'selected':'' ?>>Pausado</option><option value="1" <?= $settings['enabled']?'selected':'' ?>>Ativo em modo de prévia</option></select></label>
<label>Texto da autorização<textarea class="c-input" name="consent_text" maxlength="1000" required><?= relationshipEscape($settings['consent_text']) ?></textarea></label><button class="c-btn-primary">Salvar inscrições</button></form></section>
<section class="c-card" id="sequencia"><h2>Sequência após confirmação</h2><p>Horas a partir da confirmação. Use {nome} no texto para personalizar. O descadastro é acrescentado automaticamente. Alterações valem para novas confirmações; mensagens já preparadas preservam sua versão.</p>
<?php foreach($steps as $step): ?><form class="relationship-step" method="post"><?= csrf_field() ?><input type="hidden" name="action" value="step"><input type="hidden" name="id" value="<?= (int)$step['id'] ?>"><input type="hidden" name="revision" value="<?= (int)$step['revision'] ?>"><h3>Mensagem <?= (int)$step['id'] ?></h3>
<label>Preparar mensagem<select class="c-input" name="enabled"><option value="0" <?= !$step['enabled']?'selected':'' ?>>Não</option><option value="1" <?= $step['enabled']?'selected':'' ?>>Sim</option></select></label>
<label>Espera em horas<input class="c-input" name="delay_hours" type="number" min="0" max="720" value="<?= (int)$step['delay_hours'] ?>" required></label>
<label>Assunto<input class="c-input" name="subject" maxlength="180" value="<?= relationshipEscape($step['subject']) ?>" required></label>
<label>Texto<textarea class="c-input" name="body" maxlength="20000" required><?= relationshipEscape($step['body']) ?></textarea></label><button class="c-btn-secondary">Salvar mensagem <?= (int)$step['id'] ?></button></form><?php endforeach; ?></section>
<section class="c-card" id="contatos"><h2>Contatos recentes</h2><?php if(!$contacts): ?><p>Ainda não há inscrições.</p><?php endif; ?>
<div class="relationship-table"><table><thead><tr><th>Contato</th><th>Estado</th><th>Solicitação / confirmação (UTC)</th><th>Ação</th></tr></thead><tbody>
<?php foreach($contacts as $contact): ?><tr><td><?= relationshipEscape($contact['name']) ?><br><?= relationshipEscape($contact['email']) ?></td><td><?= relationshipStatus($contact['status']) ?></td><td><?= relationshipEscape($contact['consent_at']) ?><br><?= relationshipEscape($contact['confirmed_at']??'—') ?></td><td><?php if($contact['status']!=='suppressed'): ?><form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="suppress"><input type="hidden" name="contact_id" value="<?= (int)$contact['id'] ?>"><label>Motivo do bloqueio<input class="c-input" name="reason" maxlength="500" required></label><button class="c-btn-secondary">Bloquear contato</button></form><?php else: ?>Bloqueio preservado<?php endif; ?></td></tr><?php endforeach; ?>
</tbody></table></div></section>
<section class="c-card" id="mensagens"><h2>Mensagens e prévias</h2><p>Mostra as últimas 30 mensagens. Prévia não representa envio nem entrega. Apenas mensagens cujo horário chegou são processadas.</p><form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="preview"><button class="c-btn-primary">Gerar prévias locais</button></form>
<?php if(!$jobs): ?><p>Nenhuma mensagem preparada.</p><?php endif; ?>
<?php foreach($jobs as $job): ?><details class="relationship-step"><summary><?= relationshipEscape($job['subject']) ?> · <?= relationshipStatus($job['status']) ?></summary><p><?= relationshipEscape($job['email']) ?> · Programada para <?= relationshipEscape($job['scheduled_at']) ?> UTC</p><pre><?= relationshipEscape($job['body']) ?></pre>
<?php preg_match_all('~'.preg_quote($publicBase,'~').'/relationship-(?:confirm|unsubscribe)\.php#[a-f0-9]{64}~',$job['body'],$links);foreach($links[0]as$link): ?><p><a class="c-btn-secondary" href="<?= relationshipEscape($link) ?>"><?= str_contains($link,'-confirm.php')?'Abrir confirmação de teste':'Abrir descadastro de teste' ?></a></p><?php endforeach; ?></details><?php endforeach; ?></section>
<section class="c-card" id="historico"><h2>Histórico de consentimento</h2><div class="relationship-table"><table><thead><tr><th>Contato</th><th>Ação</th><th>Responsável / motivo</th><th>Data (UTC)</th></tr></thead><tbody>
<?php foreach($events as$event): ?><tr><td><?= relationshipEscape($event['email']) ?></td><td><?= ['requested'=>'Solicitada','confirmed'=>'Confirmada','revoked'=>'Descadastrada','suppressed'=>'Bloqueada'][$event['action']] ?></td><td><?= relationshipEscape(['visitor'=>'Visitante','subscriber'=>'Inscrito'][$event['actor']]??$event['actor']) ?><br><?= relationshipEscape($event['reason']) ?></td><td><?= relationshipEscape($event['created_at']) ?></td></tr><?php endforeach; ?></tbody></table></div></section>
</div>
<?php $content=ob_get_clean();require APP_PATH.'/views/layout_admin.php';
