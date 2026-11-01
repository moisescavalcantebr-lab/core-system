<?php
declare(strict_types=1);
require_once PROJECT_PATH.'/modules/relacionamento/src/relacionamento.php';
function relationshipCsrf():void{if(!is_string($_POST['_csrf']??null)){http_response_code(403);exit('CSRF invalido.');}csrf_verify();}
function relationshipStatus(string $status):string{return ['pending'=>'Aguardando confirmação','active'=>'Inscrito','unsubscribed'=>'Descadastrado','suppressed'=>'Bloqueado','queued'=>'Programada','previewed'=>'Prévia local','sending'=>'Em processamento','accepted'=>'Aceita pelo provedor','unknown'=>'Resultado incerto','failed'=>'Falhou','cancelled'=>'Cancelada'][$status]??$status;}
