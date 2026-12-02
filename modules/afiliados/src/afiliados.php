<?php
declare(strict_types=1);

function affiliateEscape(mixed $value): string {return htmlspecialchars(is_scalar($value)?(string)$value:'',ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
function affiliateRequireAdmin(): array {
    global $project;
    $user=projectUser();
    header('Cache-Control: no-store');
    if(!$user || $user['role']!=='ADMIN' || $user['status']!=='active' || (int)($user['must_change_password']??0)!==0
        || (int)($project['id']??0)<=0 || ($_SESSION['project_login_context']??null)!==(int)$project['id']) {
        http_response_code(403); exit('Entre no projeto para acessar Afiliados. <a href="'.affiliateEscape(PROJECT_URL.'/admin/login.php').'">Entrar no projeto</a>');
    }
    return $user;
}
function affiliateTypes(): array {return ['offer'=>'affiliate_offers','commission'=>'affiliate_commissions','cost'=>'affiliate_costs'];}
function affiliateCurrencies(): array {return ['USD','BRL','EUR','GBP'];}
function affiliateStatuses(string $type): array {
    return match($type) {
        'offer'=>['active'=>'Ativa','paused'=>'Pausada','archived'=>'Arquivada'],
        'commission'=>['pending'=>'Pendente','approved'=>'Aprovada','paid'=>'Recebida','refunded'=>'Estornada'],
        'cost'=>['active'=>'Ativo','voided'=>'Anulado'],
        default=>throw new InvalidArgumentException('Tipo de registro invalido.'),
    };
}
function affiliateId(mixed $value): int {
    if($value===null || $value==='') return 0;
    $id=filter_var($value,FILTER_VALIDATE_INT,['options'=>['min_range'=>0]]);
    if($id===false) throw new InvalidArgumentException('Identificador invalido.'); return $id;
}
function affiliateText(array $input,string $key,int $max,bool $required=false): string {
    $value=$input[$key]??'';
    if(!is_string($value)) throw new InvalidArgumentException('Campo invalido: '.$key);
    $value=trim($value);
    if(($required && $value==='') || mb_strlen($value)>$max) throw new InvalidArgumentException('Confira o campo '.(affiliateLabels()[$key]??$key).' (ate '.$max.' caracteres).');
    return $value;
}
function affiliateToday(): string {return (new DateTimeImmutable('now',new DateTimeZone('America/Sao_Paulo')))->format('Y-m-d');}
function affiliateDate(string $value,bool $required=true,bool $future=false): ?string {
    if($value==='' && !$required) return null;
    $date=DateTimeImmutable::createFromFormat('!Y-m-d',$value,new DateTimeZone('America/Sao_Paulo'));
    if(!$date || $date->format('Y-m-d')!==$value || $value<'2000-01-01' || (!$future && $value>affiliateToday())) throw new InvalidArgumentException('Informe uma data valida, sem data futura para registros realizados.');
    return $value;
}
function affiliateAmount(string $value): string {
    // Exact decimal parsing. No binary floating point and no implicit rounding.
    if(!preg_match('/^(\d{1,10})(?:[.,](\d{1,2}))?$/D',$value,$m)) throw new InvalidArgumentException('Informe um valor positivo com ate duas casas decimais, sem separador de milhar.');
    $integer=ltrim($m[1],'0')?:'0';$fraction=str_pad($m[2]??'',2,'0');
    if($integer==='0' && $fraction==='00') throw new InvalidArgumentException('O valor deve ser maior que zero.');
    return $integer.'.'.$fraction;
}
function affiliateMoney(string $amount,string $currency): string {
    if(!preg_match('/^(-?)(\d+)(?:\.(\d+))?$/D',$amount,$m)) return '—';
    return $currency.' '.$m[1].preg_replace('/\B(?=(\d{3})+(?!\d))/','.', $m[2]).','.str_pad(substr($m[3]??'',0,2),2,'0');
}
function affiliateUrl(string $url,bool $required=true): string {
    if($url==='' && !$required) return '';
    $parts=parse_url($url);
    if(!filter_var($url,FILTER_VALIDATE_URL) || !is_array($parts) || !in_array(strtolower($parts['scheme']??''),['http','https'],true)
        || empty($parts['host']) || isset($parts['user']) || isset($parts['pass']) || preg_match('/[\x00-\x20]/',$url)) throw new InvalidArgumentException('Informe um link HTTP ou HTTPS valido, sem usuario ou senha.');
    return $url;
}
function affiliateFind(PDO $pdo,string $type,int $id,bool $lock=false): ?array {
    $table=affiliateTypes()[$type]??throw new InvalidArgumentException('Tipo invalido.');
    $q=$pdo->prepare('SELECT * FROM '.$table.' WHERE id=?'.($lock?' FOR UPDATE':''));$q->execute([$id]);return $q->fetch(PDO::FETCH_ASSOC)?:null;
}
function affiliateOffers(PDO $pdo): array {return $pdo->query('SELECT * FROM affiliate_offers ORDER BY name,id')->fetchAll(PDO::FETCH_ASSOC);}
function affiliateNew(string $type): array {
    $base=['id'=>0,'create_key'=>bin2hex(random_bytes(16)),'revision'=>0];
    return $base+match($type) {
        'offer'=>['name'=>'','program'=>'','destination_url'=>'','currency'=>'USD','commission_terms'=>'','terms_url'=>'','terms_checked_on'=>'','status'=>'active'],
        'commission'=>['offer_id'=>'','external_reference'=>'','occurred_on'=>affiliateToday(),'amount'=>'','currency'=>'','status'=>'pending','paid_on'=>'','refunded_on'=>'','campaign'=>'','notes'=>''],
        'cost'=>['description'=>'','offer_id'=>'','occurred_on'=>affiliateToday(),'amount'=>'','currency'=>'USD','status'=>'active','campaign'=>'','notes'=>''],
        default=>throw new InvalidArgumentException('Tipo invalido.'),
    };
}
function affiliatePayload(PDO $pdo,string $type,array $input): array {
    if(!is_string($input['status']??null) || !array_key_exists($input['status'],affiliateStatuses($type))) throw new InvalidArgumentException('Status invalido.');
    $status=$input['status'];
    if($type==='offer') {
        $currency=affiliateText($input,'currency',3,true);
        if(!in_array($currency,affiliateCurrencies(),true)) throw new InvalidArgumentException('Moeda nao suportada.');
        return ['name'=>affiliateText($input,'name',160,true),'program'=>affiliateText($input,'program',160,true),
            'destination_url'=>affiliateUrl(affiliateText($input,'destination_url',1000,true)),'currency'=>$currency,
            'commission_terms'=>affiliateText($input,'commission_terms',1000),'terms_url'=>affiliateUrl(affiliateText($input,'terms_url',1000),false),
            'terms_checked_on'=>affiliateDate(affiliateText($input,'terms_checked_on',10),false),'status'=>$status];
    }
    $offerId=affiliateId($input['offer_id']??null);$offer=$offerId?affiliateFind($pdo,'offer',$offerId):null;
    if(($offerId && !$offer) || ($type==='commission' && !$offer)) throw new InvalidArgumentException('Escolha uma oferta deste projeto.');
    $date=affiliateDate(affiliateText($input,'occurred_on',10,true));
    $currency=$type==='commission'?$offer['currency']:affiliateText($input,'currency',3,true);
    if(!in_array($currency,affiliateCurrencies(),true)) throw new InvalidArgumentException('Moeda nao suportada.');
    $data=['offer_id'=>$offerId?:null,'occurred_on'=>$date,'amount'=>affiliateAmount(affiliateText($input,'amount',30,true)),
        'currency'=>$currency,'status'=>$status,'campaign'=>affiliateText($input,'campaign',160),'notes'=>affiliateText($input,'notes',2000)];
    if($type==='cost') return ['description'=>affiliateText($input,'description',180,true)]+$data;
    $paid=affiliateDate(affiliateText($input,'paid_on',10),$status==='paid');
    $refunded=affiliateDate(affiliateText($input,'refunded_on',10),$status==='refunded');
    if(($paid && $paid<$date) || ($refunded && ($refunded<$date || ($paid && $refunded<$paid)))) throw new InvalidArgumentException('Datas de recebimento/estorno devem respeitar a data da comissao.');
    if($paid && !in_array($status,['paid','refunded'],true)) throw new InvalidArgumentException('Remova a data de recebimento ao corrigir para pendente/aprovada.');
    if($refunded && $status!=='refunded') throw new InvalidArgumentException('Data de estorno exige status Estornada.');
    return ['external_reference'=>affiliateText($input,'external_reference',160,true),'paid_on'=>$paid,'refunded_on'=>$refunded]+$data;
}
function affiliateSamePayload(array $row,array $payload): bool {
    foreach($payload as $key=>$value) if(($row[$key]===null?null:(string)$row[$key])!==($value===null?null:(string)$value)) return false;
    return true;
}
function affiliateSave(PDO $pdo,string $type,int $id,array $input,array $actor): int {
    $table=affiliateTypes()[$type]??throw new InvalidArgumentException('Tipo invalido.');
    $payload=affiliatePayload($pdo,$type,$input);
    $reason=affiliateText($input,'change_reason',500,$id>0)?:'Registro manual inicial';
    $revision=affiliateId($input['revision']??null);
    $key=affiliateText($input,'create_key',32,$id===0);
    if(!$id && !preg_match('/^[a-f0-9]{32}$/D',$key)) throw new InvalidArgumentException('Formulario invalido. Reabra a tela.');
    if((int)($actor['id']??0)<=0 || !is_string($actor['name']??null)) throw new InvalidArgumentException('Responsavel invalido.');
    $old=null;
    $pdo->beginTransaction();
    try {
        $old=$id?affiliateFind($pdo,$type,$id,true):null;
        if($id && !$old) throw new OutOfBoundsException('Registro nao encontrado.');
        if($old && (int)$old['revision']!==$revision) throw new DomainException('Registro alterado em outra aba. Reabra antes de salvar.');
        // Lock the referenced offer as well, so its currency cannot change concurrently.
        if($type!=='offer' && $payload['offer_id']) {
            $offer=affiliateFind($pdo,'offer',(int)$payload['offer_id'],true);
            if(!$offer || ($type==='commission' && $offer['currency']!==$payload['currency'])) throw new DomainException('Oferta alterada durante a edicao. Reabra o formulario.');
        }
        if($type==='offer' && $old && $old['currency']!==$payload['currency']) {
            $q=$pdo->prepare('SELECT COUNT(*) FROM affiliate_commissions WHERE offer_id=?');$q->execute([$id]);
            if((int)$q->fetchColumn()>0) throw new InvalidArgumentException('A moeda de uma oferta com comissoes deve ser preservada. Crie outra oferta para outra moeda.');
        }
        if(!$id) {
            $q=$pdo->prepare('SELECT * FROM '.$table.' WHERE create_key=?');$q->execute([$key]);$existing=$q->fetch(PDO::FETCH_ASSOC);
            if($existing) {
                if(!affiliateSamePayload($existing,$payload)) throw new DomainException('Este formulario ja foi utilizado com outros dados. Reabra para criar outro registro.');
                $pdo->commit();return (int)$existing['id'];
            }
        }
        if($id) {
            $q=$pdo->prepare('UPDATE '.$table.' SET '.implode(',',array_map(static fn($field)=>$field.'=?',array_keys($payload))).',revision=revision+1 WHERE id=?');
            $q->execute([...array_values($payload),$id]);
        } else {
            $data=['create_key'=>$key]+$payload;
            $q=$pdo->prepare('INSERT INTO '.$table.' ('.implode(',',array_keys($data)).') VALUES ('.implode(',',array_fill(0,count($data),'?')).')');
            $q->execute(array_values($data));$id=(int)$pdo->lastInsertId();
        }
        $after=affiliateFind($pdo,$type,$id);
        $q=$pdo->prepare('INSERT INTO affiliate_audit(entity_type,entity_id,actor_user_id,actor_name,reason,before_json,after_json,created_at) VALUES(?,?,?,?,?,?,?,UTC_TIMESTAMP())');
        $q->execute([$type,$id,(int)$actor['id'],mb_substr($actor['name'],0,100),$reason,$old?json_encode($old,JSON_THROW_ON_ERROR):null,json_encode($after,JSON_THROW_ON_ERROR)]);
        $pdo->commit();return $id;
    } catch(Throwable $error) {
        if($pdo->inTransaction()) $pdo->rollBack();
        if($error instanceof PDOException && $error->getCode()==='23000') {
            // A simultaneous replay of the same creation is also idempotent.
            if(!$old && $key!=='') {
                $q=$pdo->prepare('SELECT * FROM '.$table.' WHERE create_key=?');$q->execute([$key]);$existing=$q->fetch(PDO::FETCH_ASSOC);
                if($existing && affiliateSamePayload($existing,$payload)) return (int)$existing['id'];
            }
            throw new InvalidArgumentException('Referencia ja cadastrada nesta oferta ou formulario ja utilizado.');
        }
        throw $error;
    }
}
function affiliatePeriod(array $input): array {
    $today=affiliateToday();$from=affiliateDate(affiliateText($input,'from',10)?:substr($today,0,7).'-01',true,true);
    $to=affiliateDate(affiliateText($input,'to',10)?:$today,true,true);
    if($from>$to) throw new InvalidArgumentException('A data inicial deve vir antes da final.');return [$from,$to];
}
function affiliateSummary(PDO $pdo,string $from,string $to): array {
    $q=$pdo->prepare("SELECT currency,SUM(pending) AS pending,SUM(approved) AS approved,SUM(paid) AS paid,SUM(refunded) AS refunded,SUM(cost) AS cost,
        SUM(approved)+SUM(paid) AS eligible,SUM(approved)+SUM(paid)-SUM(cost) AS after_costs FROM (
        SELECT currency,SUM(CASE WHEN status='pending' THEN amount ELSE 0 END) pending,SUM(CASE WHEN status='approved' THEN amount ELSE 0 END) approved,
        SUM(CASE WHEN status='paid' THEN amount ELSE 0 END) paid,SUM(CASE WHEN status='refunded' THEN amount ELSE 0 END) refunded,CAST(0 AS DECIMAL(20,2)) cost
        FROM affiliate_commissions WHERE occurred_on BETWEEN ? AND ? GROUP BY currency
        UNION ALL SELECT currency,0,0,0,0,SUM(CASE WHEN status='active' THEN amount ELSE 0 END) FROM affiliate_costs WHERE occurred_on BETWEEN ? AND ? GROUP BY currency
        ) amounts GROUP BY currency ORDER BY FIELD(currency,'USD','BRL','EUR','GBP')");
    $q->execute([$from,$to,$from,$to]);return $q->fetchAll(PDO::FETCH_ASSOC);
}
function affiliateLabels(): array {
    return ['name'=>'Oferta','program'=>'Programa','destination_url'=>'Link de destino','currency'=>'Moeda','commission_terms'=>'Condicoes de comissao',
        'terms_url'=>'Link dos termos','terms_checked_on'=>'Termos conferidos em','status'=>'Status','offer_id'=>'Oferta','external_reference'=>'Referencia do parceiro',
        'occurred_on'=>'Data do registro','amount'=>'Valor','paid_on'=>'Recebida em','refunded_on'=>'Estornada em','campaign'=>'Campanha','notes'=>'Observacoes','description'=>'Descricao'];
}
