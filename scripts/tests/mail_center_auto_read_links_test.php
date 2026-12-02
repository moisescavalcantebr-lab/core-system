<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(1);
$root=dirname(__DIR__,2);require $root.'/vendor/autoload.php';require $root.'/app/services/mail/MailHtmlRenderer.php';
$checks=0;function readingCheck(bool$ok,string$message):void{global$checks;$checks++;if(!$ok)throw new RuntimeException($message);}
$html=MailHtmlRenderer::render('<p>Olá</p><a href="https://example.test/a?x=1&amp;y=2" target="_top" ping="https://tracker.test">Abrir</a><a href="//example.test/b">Outro</a><a href="/app/actions/evil.php">Relativo</a><a href="javascript:alert(1)">Script</a><a href="data:text/html,bad">Dados</a><script>window.bad=1</script><img src="https://tracker.test/pixel"><form action="https://tracker.test"><input></form>');
$dom=new DOMDocument();@$dom->loadHTML($html);$active=0;
foreach($dom->getElementsByTagName('a')as$a)if($a->hasAttribute('href')){readingCheck(str_starts_with($a->getAttribute('href'),'https://example.test/'),'Invalid link survived');readingCheck($a->getAttribute('target')==='_blank','Link replaces Central');readingCheck($a->getAttribute('rel')==='noopener noreferrer','Opener/referrer protection absent');$active++;}
readingCheck($active===2,'Expected web links missing');readingCheck(!preg_match('/<script|<img|<form|<input|ping=|javascript:|data:text|tracker\.test/i',$html),'Active or tracking content survived');
$text=MailHtmlRenderer::text("Veja (https://example.test/a?x=1&y=2).\nwww.example.test/b\n<img src=x onerror=bad()> javascript:bad()");@$dom->loadHTML($text);
readingCheck($dom->getElementsByTagName('a')->length===2,'Plain text URLs not linked');readingCheck($dom->getElementsByTagName('img')->length===0,'Plain text became executable HTML');readingCheck(str_contains($text,'</a>).'),'Trailing punctuation included in URL');
$document=MailHtmlRenderer::document('<a href="https://example.test/html">Acessar link HTML</a><script>window.bad=1</script><img src="https://tracker.test/pixel">');
readingCheck(str_contains($document,'Content-Security-Policy')&&str_contains($document,"script-src &#039;none&#039;")&&str_contains($document,"img-src &#039;none&#039;"),'Protected document policy absent');
readingCheck(!str_contains(MailHtmlRenderer::FRAME_SANDBOX,'allow-scripts')&&!str_contains(MailHtmlRenderer::FRAME_SANDBOX,'allow-same-origin'),'Frame isolation weakened');
function mailCenterEscape(string$value):string{return htmlspecialchars($value,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
function csrf_field():string{return '<input type="hidden" name="_csrf" value="synthetic-csrf">';}
function mailCenterFolderKind(string$provider,string$id,string$name):?string{return null;}
$directory=$root.'/_deploy';if(!is_dir($directory))mkdir($directory);
$mailOwner=1;$message=['id'=>42,'is_unread'=>1,'subject'=>'Mensagem de teste','sender'=>'Remetente sintético','recipients'=>'{"to":"fixture@example.test"}'];$account=['id'=>1,'provider_code'=>'gmail','email'=>'fixture@example.test'];$attachments=[];$readingFolder=0;$readingMark='all';$_GET=['preview'=>'1','source'=>'unified'];
$runtime=['organization'=>new class{public function available(int$id):bool{return true;}public function destinations(int$id):array{return [];}public function isInTrash(int$id):bool{return false;}}];
foreach(['plain','html','readonly']as$state){
 $config=['mail_center'=>['remote_organization_enabled'=>$state!=='readonly']];
 $parts=['text'=>$state==='html'?'':"Corpo sintético. https://example.test/text?x=1&y=2.",'html'=>$state==='html'?'<p>Conteúdo HTML</p><a href="https://example.test/html">Acessar link HTML</a><script>window.bad=1</script><img src="https://tracker.test/pixel">':''];
 ob_start();require $root.'/web/admin/central_contas/_message_content.php';$preview=ob_get_clean();file_put_contents($directory.'/mail-auto-'.$state.'.html',$preview);
 readingCheck(str_contains($preview,'data-mail-auto-read')===($state!=='readonly'),'Unauthorized auto read exposed');
 if($state==='html')readingCheck(str_contains($preview,'srcdoc=')&&!str_contains($preview,'src="message_body.php'),'HTML body refetched after opening');
}
echo 'PASS: '.$checks.' verificações; URLs de texto/HTML, isolamento, rastreadores bloqueados e controles condicionados à permissão. Sem banco ou provedor real.'.PHP_EOL;
