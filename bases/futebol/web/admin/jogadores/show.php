<?php
declare(strict_types=1);
require __DIR__.'/../../../app/bootstrap/project_bootstrap.php';
require __DIR__.'/positions_helper.php';
require __DIR__.'/card_helpers.php';
require __DIR__.'/profile_helpers.php';
requireProjectAdmin();
ini_set('display_errors','0');
header('Cache-Control: no-store');
$id=filter_var($_GET['id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
if(!$id){http_response_code(404);exit('Jogador nao encontrado.');}
$q=$pdo->prepare('SELECT p.*,u.username,u.email,u.name AS user_name,u.role AS user_role,u.status AS user_status,COALESCE(p.avatar,u.avatar) AS display_avatar,pp.name AS position_name,pp.code AS position_code FROM players p LEFT JOIN project_users u ON u.id=p.user_id LEFT JOIN player_positions pp ON pp.id=p.position_id WHERE p.id=? LIMIT 1');
$q->execute([$id]);$player=$q->fetch(PDO::FETCH_ASSOC);
if(!$player){http_response_code(404);exit('Jogador nao encontrado.');}
if($player['status']==='archived'){
    $title='Cadastro encerrado';
    $content='<div class="c-page"><section class="c-card"><h1>Cadastro encerrado</h1><h2>'.htmlspecialchars($player['name'],ENT_QUOTES,'UTF-8').'</h2><p>Este ciclo foi encerrado. O histórico esportivo e financeiro permanece vinculado ao cadastro antigo, apenas para consulta administrativa.</p><a class="c-btn-secondary" href="'.PROJECT_URL.'/admin/jogadores/index.php">Voltar ao elenco</a></section></div>';
    require APP_PATH.'/views/layout_admin.php';exit;
}
$error=null;$edit=in_array($_GET['edit']??'',['personal','roster'],true)?$_GET['edit']:'';
if(($_SERVER['REQUEST_METHOD']??'GET')==='POST'){
    csrf_verify();
    try{
        $edit=playerProfileText($_POST,'section');
        playerProfileSave($pdo,$id,$edit,$_POST);
        flash('success','Dados do jogador atualizados.');
        header('Location: '.PROJECT_URL.'/admin/jogadores/show.php?id='.$id.'#profile-'.$edit,true,303);exit;
    }catch(DomainException $e){$error=$e->getMessage();}
    catch(Throwable $e){$error='Nao foi possivel salvar. Nenhuma alteracao foi concluida. Tente novamente.';}
}
$esc=static fn($value)=>htmlspecialchars((string)$value,ENT_QUOTES,'UTF-8');
$value=static function(string $key,string $section)use($player,$edit,$error){return $error&&$edit===$section&&isset($_POST[$key])&&is_string($_POST[$key])?$_POST[$key]:($player[$key]??'');};
$positions=playerAvailablePositions($pdo,$id);$shirts=playerAvailableShirtNumbers($pdo,$id);
$formationState=playerCardFormationState($pdo);$formations=$formationState['labels']??null;$rosterLabel=$player['status']==='active'?($formationState['roles'][$id]??'Disponível'):'Inativo';$formation=$formations===null?'Sem formação definida':($formations[$id]??'Disponível para escalação');
$name=(string)$player['name'];$nickname=playerDisplayName($player['nickname']??null,$name);
$parts=preg_split('/\s+/',trim($name));$initials=mb_strtoupper(mb_substr($parts[0]??'J',0,1).mb_substr($parts[1]??'',0,1));
$active=$player['status']==='active';$position=playerCardPosition($player);$footLabels=['right'=>'Direito','left'=>'Esquerdo','both'=>'Ambidestro'];
$accessAvailable=playerAccessFeatureEnabled();$accessActive=!empty($player['user_id'])&&($player['user_status']??'')==='active';
$title='Perfil de '.$nickname;$rightSidebarEnabled=false;
ob_start();
?>
<div class="c-page player-profile-page">
 <div class="c-page-header"><div><h1 class="c-page-title">Perfil do jogador</h1><p class="c-page-subtitle">Dados pessoais e organização do elenco</p></div><div class="player-profile-actions"><a class="c-btn-secondary" href="<?= PROJECT_URL ?>/admin/jogadores/index.php">Voltar ao elenco</a><a class="c-btn-secondary" href="<?= PROJECT_URL ?>/admin/jogadores/edit.php?id=<?= $id ?>">Foto e outras opções</a><form method="post" action="<?= PROJECT_URL ?>/admin/jogadores/toggle.php?id=<?= $id ?>" onsubmit="return confirm('<?= $active?'Desativar este jogador e liberar sua posicao e camisa?':'Iniciar a reativacao deste jogador?' ?>');"><?= csrf_field() ?><button class="c-btn-secondary" type="submit"><?= $active?'Desativar jogador':'Reativar jogador' ?></button></form></div></div>
 <?php flash_show(); ?>
 <?php if($error&&!in_array($edit,['personal','roster'],true)): ?><p class="c-alert c-alert--error" role="alert"><?= $esc($error) ?></p><?php endif; ?>
 <section class="c-card player-profile-hero" aria-label="Identificacao do jogador">
  <?php if(!empty($player['display_avatar'])): ?><img class="player-profile-avatar" src="<?= $esc(PROJECT_URL.'/'.ltrim($player['display_avatar'],'/')) ?>" alt="Foto de <?= $esc($nickname) ?>"><?php else: ?><div class="player-profile-avatar" aria-label="Iniciais de <?= $esc($name) ?>"><?= $esc($initials) ?></div><?php endif; ?>
  <div class="player-profile-identity"><span class="c-badge <?= $active?'c-badge--success':'c-badge--neutral' ?>"><?= $active?'Ativo':'Inativo' ?></span><h2><?= $esc($nickname) ?></h2><p><?= $esc($name) ?></p><div class="player-profile-meta"><span><?= $esc($formation) ?></span><span><?= $esc($position) ?></span></div></div>
  <div class="player-profile-shirt"><span>Camisa</span><strong><?= $player['shirt_number']!==null?$esc($player['shirt_number']):'—' ?></strong></div>
 </section>
 <div class="player-profile-grid">
  <section class="c-card player-profile-section" id="profile-personal"><h2>Dados pessoais</h2>
   <details class="player-profile-editor" <?= $edit==='personal'?'open':'' ?>><summary class="c-btn-secondary">Editar dados</summary>
    <form method="post" action="<?= PROJECT_URL ?>/admin/jogadores/show.php?id=<?= $id ?>#profile-personal">
     <?= csrf_field() ?><input type="hidden" name="section" value="personal"><input type="hidden" name="version" value="<?= $esc(playerProfileVersion($player,'personal')) ?>">
     <?php if($error&&$edit==='personal'): ?><p class="c-alert c-alert--error" role="alert"><?= $esc($error) ?></p><?php endif; ?>
     <div class="player-profile-fields"><label>Nome completo<input name="name" class="c-input" maxlength="120" required value="<?= $esc($value('name','personal')) ?>"></label><label>Apelido no elenco<input name="nickname" class="c-input" maxlength="14" value="<?= $esc($value('nickname','personal')) ?>"></label><label>WhatsApp<input name="whatsapp" type="tel" class="c-input" maxlength="30" value="<?= $esc($value('whatsapp','personal')) ?>"></label><label>Nascimento<input name="birth_date" type="date" class="c-input" max="<?= date('Y-m-d') ?>" value="<?= $esc($value('birth_date','personal')) ?>"></label></div>
     <label>Observações<textarea name="notes" class="c-input" maxlength="5000" rows="3"><?= $esc($value('notes','personal')) ?></textarea></label>
     <div class="player-profile-actions"><button type="submit" class="c-btn-secondary">Salvar dados</button><button type="button" class="c-btn-secondary" data-profile-cancel>Cancelar</button></div>
    </form>
   </details>
   <dl class="player-profile-values"><div><dt>Nome completo</dt><dd><?= $esc($name) ?></dd></div><div><dt>Apelido no elenco</dt><dd><?= $esc($nickname) ?></dd></div><div><dt>WhatsApp</dt><dd><?= $esc($player['whatsapp']?:'Não informado') ?></dd></div><div><dt>Nascimento</dt><dd><?= $player['birth_date']?$esc(date('d/m/Y',strtotime($player['birth_date']))):'Não informado' ?></dd></div><div class="player-profile-wide"><dt>Observações</dt><dd><?= nl2br($esc($player['notes']?:'Nenhuma observação.')) ?></dd></div></dl>
  </section>
  <section class="c-card player-profile-section" id="profile-roster"><h2>Elenco</h2>
   <?php if($active): ?><details class="player-profile-editor" <?= $edit==='roster'?'open':'' ?>><summary class="c-btn-secondary">Editar elenco</summary>
    <form method="post" action="<?= PROJECT_URL ?>/admin/jogadores/show.php?id=<?= $id ?>#profile-roster">
     <?= csrf_field() ?><input type="hidden" name="section" value="roster"><input type="hidden" name="version" value="<?= $esc(playerProfileVersion($player,'roster')) ?>">
     <?php if($error&&$edit==='roster'): ?><p class="c-alert c-alert--error" role="alert"><?= $esc($error) ?></p><?php endif; ?>
     <div class="player-profile-fields"><label>Posição<select name="position_id" class="c-input" required><option value="">Selecione</option><?php foreach($positions as $option): ?><option value="<?= (int)$option['id'] ?>" <?= (string)$value('position_id','roster')===(string)$option['id']?'selected':'' ?>><?= $esc($option['name'].' · '.$option['code']) ?></option><?php endforeach; ?></select></label><label>Camisa<select name="shirt_number" class="c-input" required><option value="">Selecione</option><?php foreach($shirts as $shirt): ?><option value="<?= $shirt ?>" <?= (string)$value('shirt_number','roster')===(string)$shirt?'selected':'' ?>><?= $shirt ?></option><?php endforeach; ?></select></label><label>Pé dominante<select name="dominant_foot" class="c-input"><option value="">Não informado</option><?php foreach($footLabels as $key=>$label): ?><option value="<?= $key ?>" <?= $value('dominant_foot','roster')===$key?'selected':'' ?>><?= $label ?></option><?php endforeach; ?></select></label><p>O jogador ficará disponível. Titulares e banco são definidos em Meu Time.</p></div>
     <p class="player-profile-muted">A distribuição entre os times é ajustada em Meu Time.</p><div class="player-profile-actions"><button type="submit" class="c-btn-secondary">Salvar elenco</button><button type="button" class="c-btn-secondary" data-profile-cancel>Cancelar</button></div>
    </form></details><?php endif; ?>
   <dl class="player-profile-values"><div><dt>Posição</dt><dd><?= $esc($position) ?></dd></div><div><dt>Camisa</dt><dd><?= $player['shirt_number']!==null?$esc($player['shirt_number']):'Não definida' ?></dd></div><div><dt>Pé dominante</dt><dd><?= $esc($footLabels[$player['dominant_foot']??'']??'Não informado') ?></dd></div><div><dt>Situação no elenco</dt><dd><?= $esc($rosterLabel) ?></dd></div><div class="player-profile-wide"><dt>Time</dt><dd><?= $esc($formation) ?></dd></div></dl>
  </section>
  <section class="c-card player-profile-access"><h2>Acesso do jogador</h2><?php if(!$accessAvailable): ?><p>Gerenciado pelo administrador.</p><p class="player-profile-muted">Neste plano, o jogador participa do elenco sem precisar de login. O acesso individual está disponível a partir do Start.</p><?php elseif(!$player['user_id']): ?><p>Sem login vinculado.</p><p class="player-profile-muted">O cadastro e o histórico do elenco continuam disponíveis ao administrador.</p><?php else: ?><dl class="player-profile-values"><div><dt>Usuario</dt><dd><?= $esc($player['username']?:'Não informado') ?></dd></div><div><dt>Status do acesso</dt><dd><?= $accessActive?'Liberado':'Bloqueado' ?></dd></div><div><dt>Email</dt><dd><?= $esc($player['email']?:'Não informado') ?></dd></div><div><dt>Permissao</dt><dd><?= $esc(['FINANCE'=>'Financeiro','ADMIN'=>'Administrador','PLAYER'=>'Jogador'][$player['user_role']]??'Jogador') ?></dd></div></dl><?php endif; ?></section>
 </div>
 <p class="player-profile-muted player-profile-audit">Cadastrado em <?= $esc(date('d/m/Y',strtotime($player['created_at']))) ?></p>
</div>
<style>
.player-profile-page{min-width:0}.player-profile-actions{display:flex;flex-wrap:wrap;align-items:center;gap:8px}.player-profile-actions form{margin:0}.player-profile-hero{display:flex;align-items:center;gap:20px;margin-bottom:16px}.player-profile-avatar{display:grid;place-items:center;flex:none;width:92px;height:92px;border-radius:50%;object-fit:cover;background:color-mix(in srgb,var(--color-success,#22c55e) 15%,var(--bg-card,#111827));font-size:30px;font-weight:600}.player-profile-identity{flex:1;min-width:0}.player-profile-identity h2{margin:8px 0 4px;font-size:26px;overflow-wrap:anywhere}.player-profile-identity p{margin:0;color:var(--text-secondary)}.player-profile-meta{display:flex;flex-wrap:wrap;gap:8px;margin-top:12px}.player-profile-meta span{padding:5px 9px;border:1px solid var(--border-color,#555);border-radius:6px;font-size:12px;overflow-wrap:anywhere}.player-profile-shirt{flex:none;display:grid;text-align:center;min-width:60px;color:var(--text-secondary)}.player-profile-shirt strong{font-size:38px;line-height:1.2;color:var(--text-primary)}.player-profile-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:16px;align-items:start}.player-profile-section,.player-profile-access{min-width:0;position:relative}.player-profile-grid h2{margin:0 0 16px;font-size:17px}.player-profile-section>h2{padding-right:120px}.player-profile-editor>summary{position:absolute;top:16px;right:16px;cursor:pointer;list-style:none}.player-profile-editor>summary::-webkit-details-marker{display:none}.player-profile-editor form{display:grid;gap:14px}.player-profile-editor[open]+.player-profile-values{display:none}.player-profile-values{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:16px;margin:0}.player-profile-values>div{min-width:0}.player-profile-values dt{font-size:12px;color:var(--text-secondary);margin-bottom:5px}.player-profile-values dd{margin:0;overflow-wrap:anywhere;line-height:1.5}.player-profile-wide,.player-profile-access{grid-column:1/-1}.player-profile-fields{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:14px}.player-profile-editor label{display:grid;gap:6px;min-width:0;font-size:13px}.player-profile-editor .c-input{width:100%;max-width:100%;min-width:0;box-sizing:border-box}.player-profile-muted{font-size:12px;color:var(--text-secondary);line-height:1.6}.player-profile-audit{margin-top:14px}.player-profile-access p{margin:6px 0}
@media(max-width:760px){.player-profile-grid{grid-template-columns:1fr}.player-profile-hero{gap:12px;flex-wrap:wrap}.player-profile-avatar{width:72px;height:72px;font-size:25px}.player-profile-shirt strong{font-size:30px}.player-profile-identity h2{font-size:22px}.player-profile-shirt{min-width:42px}.player-profile-fields{grid-template-columns:1fr}.player-profile-section>h2{font-size:16px;padding-right:110px}.player-profile-values{gap:14px}}
</style>
<script>
document.querySelectorAll('[data-profile-cancel]').forEach(button=>button.addEventListener('click',()=>{const editor=button.closest('details');button.form.reset();editor.open=false;editor.querySelector('summary').focus();}));
</script>
<?php $content=ob_get_clean();require APP_PATH.'/views/layout_admin.php';
