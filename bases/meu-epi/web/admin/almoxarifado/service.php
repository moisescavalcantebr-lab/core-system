<?php
declare(strict_types=1);

final class EpiService
{
    public const STATES=['requested'=>'Solicitado','reviewing'=>'Em análise','approved'=>'Aprovado','preparing'=>'Em preparação','ready'=>'Pronto para retirada','delivered'=>'Entregue','rejected'=>'Recusado','cancelled'=>'Cancelado'];
    public const NEXT=['requested'=>['reviewing','approved','rejected'],'reviewing'=>['approved','rejected'],'approved'=>['preparing','rejected'],'preparing'=>['ready','rejected'],'ready'=>['delivered']];
    private const FIELDS='r.id,r.product_id,r.user_id,r.employee_name,r.product_name,r.quantity,r.reason,r.status,r.old_returned,r.return_reason,r.delivered_at,r.created_at,r.updated_at,EXISTS(SELECT 1 FROM epi_request_photos rp WHERE rp.request_id=r.id) AS has_used_photo,COALESCE((SELECT rs.size_label FROM epi_request_sizes rs WHERE rs.request_id=r.id),\'\') AS size_label';
    public function __construct(private PDO $db){}
    public function actor(int $id):array
    {
        $s=$this->db->prepare('SELECT id,name,role,status,must_change_password FROM project_users WHERE id=?'.($this->db->inTransaction()?' FOR UPDATE':''));$s->execute([$id]);$u=$s->fetch(PDO::FETCH_ASSOC);
        if(!$u||$u['status']!=='active'||(int)$u['must_change_password']!==0)throw new DomainException('Acesso indisponível para esta conta.');
        if($u['role']!=='ADMIN'){
            if(!in_array($u['role'],['CLIENT','USER','MEMBER'],true))throw new DomainException('Perfil sem acesso ao almoxarifado.');
            $has=$this->db->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name='participants'")->fetchColumn();
            if($has){$s=$this->db->prepare("SELECT id FROM participants WHERE user_id=? AND status='active'");$s->execute([$id]);if(!$s->fetchColumn())throw new DomainException('O funcionário precisa ter cadastro ativo em Participantes.');}
        }
        return $u;
    }
    private function admin(int $id):array{$u=$this->actor($id);if($u['role']!=='ADMIN')throw new DomainException('Operação exclusiva do administrador.');return $u;}
    private static function text(string $value,int $max,bool $required=true):string{$value=trim($value);if(($required&&$value==='')||mb_strlen($value)>$max)throw new DomainException('Preencha os campos respeitando o limite informado.');return $value;}
    public static function image(string $bytes):string
    {
        if($bytes===''||strlen($bytes)>5*1024*1024)throw new DomainException('Envie uma foto JPEG, PNG ou WebP de até 5 MB.');
        $info=@getimagesizefromstring($bytes);$mime=(new finfo(FILEINFO_MIME_TYPE))->buffer($bytes);
        if(!$info||!in_array($mime,['image/jpeg','image/png','image/webp'],true)||$info[0]<1||$info[1]<1||$info[0]*$info[1]>16000000)throw new DomainException('Imagem inválida ou maior que 16 megapixels.');
        $image=@imagecreatefromstring($bytes);if(!$image)throw new DomainException('Não foi possível ler a imagem.');
        $scale=min(1,1600/max($info[0],$info[1]));$w=max(1,(int)round($info[0]*$scale));$h=max(1,(int)round($info[1]*$scale));$out=imagecreatetruecolor($w,$h);
        try{imagefill($out,0,0,imagecolorallocate($out,255,255,255));imagecopyresampled($out,$image,0,0,0,0,$w,$h,$info[0],$info[1]);ob_start();imagejpeg($out,null,85);$safe=(string)ob_get_clean();if(strlen($safe)>3*1024*1024)throw new DomainException('Imagem muito grande após processamento.');return $safe;}
        finally{imagedestroy($image);imagedestroy($out);}
    }
    private function sizes(int $product):array{$s=$this->db->prepare('SELECT size_label FROM epi_product_sizes WHERE product_id=? ORDER BY display_order,size_label');$s->execute([$product]);return $s->fetchAll(PDO::FETCH_COLUMN);}
    public function product(int $actor,int $id):array{$u=$this->actor($actor);$q=$this->db->prepare('SELECT id,name,description,is_active,(photo IS NOT NULL) AS has_photo FROM epi_products WHERE id=?'.($u['role']==='ADMIN'?'':' AND is_active=1'));$q->execute([$id]);$p=$q->fetch(PDO::FETCH_ASSOC);if(!$p)throw new DomainException('EPI indisponível.');$p['sizes']=$this->sizes($id);return $p;}
    public function catalog(int $actor,string $query='',string $availability='all',string $size='',int $page=1):array
    {
        $u=$this->actor($actor);$query=self::text($query,120,false);$size=self::text($size,30,false);
        if(!in_array($availability,['all','active','inactive'],true))throw new DomainException('Filtro inválido.');
        $where=[];$args=[];
        if($u['role']!=='ADMIN'||$availability==='active')$where[]='p.is_active=1';elseif($availability==='inactive')$where[]='p.is_active=0';
        if($query!==''){$where[]='(LOCATE(?,p.name)>0 OR CAST(p.id AS CHAR)=?)';$args[]=$query;$args[]=$query;}
        if($size!==''){$where[]='EXISTS(SELECT 1 FROM epi_product_sizes sz WHERE sz.product_id=p.id AND sz.size_label=?)';$args[]=$size;}
        $filter=$where?' WHERE '.implode(' AND ',$where):'';$q=$this->db->prepare('SELECT COUNT(*) FROM epi_products p'.$filter);$q->execute($args);$total=(int)$q->fetchColumn();$pages=max(1,(int)ceil($total/25));$page=max(1,min($page,$pages));
        $q=$this->db->prepare('SELECT p.id,p.name,p.description,p.is_active,(p.photo IS NOT NULL) AS has_photo FROM epi_products p'.$filter.' ORDER BY p.name,p.id LIMIT 25 OFFSET '.(($page-1)*25));$q->execute($args);$rows=$q->fetchAll(PDO::FETCH_ASSOC);foreach($rows as&$p)$p['sizes']=$this->sizes((int)$p['id']);unset($p);
        $options=$this->db->query('SELECT DISTINCT s.size_label FROM epi_product_sizes s JOIN epi_products p ON p.id=s.product_id'.($u['role']==='ADMIN'?'':' WHERE p.is_active=1').' ORDER BY s.size_label')->fetchAll(PDO::FETCH_COLUMN);
        return ['rows'=>$rows,'total'=>$total,'page'=>$page,'pages'=>$pages,'sizes'=>$options];
    }
    public function openProducts(int $actor):array
    {
        $u=$this->actor($actor);$s=$this->db->prepare('SELECT r.product_id,r.id,oi.order_id FROM epi_requests r LEFT JOIN epi_order_items oi ON oi.request_id=r.id WHERE r.user_id=? AND r.open_slot=1');$s->execute([$u['id']]);return array_column($s->fetchAll(PDO::FETCH_ASSOC),null,'product_id');
    }
    public const ORDER_STATES=['awaiting_review'=>'Aguardando análise','in_progress'=>'Em atendimento','partial_ready'=>'Parcialmente pronta','ready'=>'Pronta para retirada','partial_delivery'=>'Entrega parcial','delivered'=>'Entregue','rejected'=>'Recusada','cancelled'=>'Cancelada','completed'=>'Concluída'];
    public static function orderState(array $counts):string
    {
        $total=array_sum($counts);$delivered=$counts['delivered']??0;$ready=$counts['ready']??0;$rejected=$counts['rejected']??0;$cancelled=$counts['cancelled']??0;$closed=$delivered+$rejected+$cancelled;
        if($total>0&&$closed===$total){if($delivered===$total)return 'delivered';if($rejected===$total)return 'rejected';if($cancelled===$total)return 'cancelled';return 'completed';}
        if($delivered>0)return 'partial_delivery';if($ready>0)return $ready+$closed===$total?'ready':'partial_ready';if(($counts['approved']??0)+($counts['preparing']??0)>0)return 'in_progress';return 'awaiting_review';
    }
    private function decorateOrder(array $order,array $counts):array{$order['counts']=$counts;$order['state']=self::orderState($counts);$order['total']=array_sum($counts);$order['ready']=(int)($counts['ready']??0);$order['delivered']=(int)($counts['delivered']??0);return $order;}
    public function orders(int $actor,string $query='',string $filter='all',int $page=1):array
    {
        $u=$this->actor($actor);$query=self::text($query,120,false);if(!in_array($filter,['all','open','closed'],true))throw new DomainException('Filtro inválido.');$where=[];$args=[];
        if($u['role']!=='ADMIN'){$where[]='o.user_id=?';$args[]=$actor;}
        if($query!==''){$where[]='(CAST(o.id AS CHAR)=? OR LOCATE(?,o.employee_name)>0 OR LOCATE(?,COALESCE(o.employee_registration,\'\'))>0)';array_push($args,$query,$query,$query);}
        if($filter!=='all')$where[]=($filter==='closed'?'NOT ':'')."EXISTS(SELECT 1 FROM epi_order_items x JOIN epi_requests y ON y.id=x.request_id WHERE x.order_id=o.id AND y.status NOT IN ('delivered','rejected','cancelled'))";
        $where[]='EXISTS(SELECT 1 FROM epi_order_items x WHERE x.order_id=o.id)';$sql=' WHERE '.implode(' AND ',$where);
        $q=$this->db->prepare('SELECT COUNT(*) FROM epi_orders o'.$sql);$q->execute($args);$total=(int)$q->fetchColumn();$pages=max(1,(int)ceil($total/25));$page=max(1,min($page,$pages));
        $q=$this->db->prepare('SELECT o.* FROM epi_orders o'.$sql.' ORDER BY o.id DESC LIMIT 25 OFFSET '.(($page-1)*25));$q->execute($args);$rows=[];
        foreach($q->fetchAll(PDO::FETCH_ASSOC)as$order){$c=$this->db->prepare('SELECT r.status,COUNT(*) AS n FROM epi_order_items i JOIN epi_requests r ON r.id=i.request_id WHERE i.order_id=? GROUP BY r.status');$c->execute([$order['id']]);$counts=[];foreach($c->fetchAll(PDO::FETCH_ASSOC)as$r)$counts[$r['status']]=(int)$r['n'];$rows[]=$this->decorateOrder($order,$counts);}
        return ['rows'=>$rows,'total'=>$total,'page'=>$page,'pages'=>$pages];
    }
    public function order(int $actor,int $id):array
    {
        $u=$this->actor($actor);$q=$this->db->prepare('SELECT * FROM epi_orders WHERE id=?'.($u['role']==='ADMIN'?'':' AND user_id=?').($this->db->inTransaction()?' FOR UPDATE':''));$q->execute($u['role']==='ADMIN'?[$id]:[$id,$actor]);$order=$q->fetch(PDO::FETCH_ASSOC);if(!$order)throw new DomainException('Solicitação indisponível.');
        $q=$this->db->prepare('SELECT '.self::FIELDS.' FROM epi_requests r JOIN epi_order_items i ON i.request_id=r.id WHERE i.order_id=? AND r.user_id=? ORDER BY r.id');$q->execute([$id,$order['user_id']]);$items=$q->fetchAll(PDO::FETCH_ASSOC);if(!$items)throw new DomainException('Solicitação indisponível.');$counts=[];foreach($items as$item)$counts[$item['status']]=($counts[$item['status']]??0)+1;
        foreach($items as&$item){$e=$this->db->prepare('SELECT actor_name,note,created_at FROM epi_request_events WHERE request_id=? ORDER BY id DESC LIMIT 1');$e->execute([$item['id']]);$item['latest_event']=$e->fetch(PDO::FETCH_ASSOC)?:null;$e=$this->db->prepare("SELECT actor_name,note,created_at FROM epi_request_events WHERE request_id=? AND note<>'' AND status NOT IN ('requested','cancelled') ORDER BY id DESC LIMIT 1");$e->execute([$item['id']]);$item['latest_response']=$e->fetch(PDO::FETCH_ASSOC)?:null;}unset($item);
        $order=$this->decorateOrder($order,$counts);$order['items']=$items;return $order;
    }
    public function orderForRequest(int $actor,int $request):?int{$this->find($actor,$request);$q=$this->db->prepare('SELECT order_id FROM epi_order_items WHERE request_id=?');$q->execute([$request]);return ($id=$q->fetchColumn())?(int)$id:null;}
    public function updateOrder(int $actor,int $orderId,array $changes):void
    {
        if(!$changes||count($changes)>10)throw new DomainException('Selecione a nova situação de pelo menos um item (até 10).');
        $this->db->beginTransaction();try{$order=$this->order($actor,$orderId);$allowed=array_column($order['items'],null,'id');ksort($changes,SORT_NUMERIC);
            foreach($changes as$id=>$change){if(!isset($allowed[$id])||!is_array($change))throw new DomainException('Item não pertence a esta solicitação.');foreach(['expected','next','note','return_reason']as$key)if(!is_string($change[$key]??null))throw new DomainException('Atualização inválida.');if(!is_null($change['returned']??null)&&!is_bool($change['returned']))throw new DomainException('Devolução inválida.');if(!is_null($change['photo']??null)&&!is_string($change['photo']))throw new DomainException('Foto inválida.');
                $this->transition($actor,(int)$id,$change['expected'],$change['next'],$change['note'],$change['returned']??null,$change['return_reason'],$change['photo']??null);
            }$this->db->commit();
        }catch(Throwable $e){if($this->db->inTransaction())$this->db->rollBack();throw $e;}
    }
    public function products(int $actor):array{$u=$this->actor($actor);$products=$this->db->query('SELECT id,name,description,is_active,(photo IS NOT NULL) AS has_photo FROM epi_products'.($u['role']==='ADMIN'?'':' WHERE is_active=1').' ORDER BY id DESC')->fetchAll(PDO::FETCH_ASSOC);foreach($products as&$p)$p['sizes']=$this->sizes((int)$p['id']);unset($p);return $products;}
    public static function parseSizes(string $input):array
    {
        if(mb_strlen($input)>2000)throw new DomainException('Informe até 50 tamanhos, com até 30 caracteres cada.');
        $options=[];foreach(preg_split('/[,\r\n]+/u',$input)as$label){$label=trim($label);if($label==='')continue;if(mb_strlen($label)>30||!preg_match('~^[\p{L}\p{N} ./()_-]+$~uD',$label))throw new DomainException('Tamanho inválido. Use letras, números, espaços, hífen, ponto, barra ou parênteses.');$options[mb_strtolower($label,'UTF-8')]=$label;}
        if(count($options)>50)throw new DomainException('Informe no máximo 50 tamanhos.');return array_values($options);
    }
    public function saveProduct(int $actor,int $id,string $name,string $description,bool $active,?string $photo,?string $sizes=null):int
    {
        $name=self::text($name,150);$description=self::text($description,2000,false);$safe=$photo!==null?self::image($photo):null;$options=$sizes!==null?self::parseSizes($sizes):null;
        $this->db->beginTransaction();try{$this->admin($actor);
        if($id){$s=$this->db->prepare('SELECT id FROM epi_products WHERE id=? FOR UPDATE');$s->execute([$id]);if(!$s->fetchColumn())throw new DomainException('Produto não encontrado.');$sql='UPDATE epi_products SET name=?,description=?,is_active=?,updated_at=UTC_TIMESTAMP()'.($safe!==null?',photo=?':'').' WHERE id=?';$args=[$name,$description,(int)$active];if($safe!==null)$args[]=$safe;$args[]=$id;}
        else{$sql='INSERT INTO epi_products(name,description,is_active,photo) VALUES(?,?,?,?)';$args=[$name,$description,(int)$active,$safe];}
        $this->db->prepare($sql)->execute($args);$id=$id?:((int)$this->db->lastInsertId());
        if($options!==null){$this->db->prepare('DELETE FROM epi_product_sizes WHERE product_id=?')->execute([$id]);foreach($options as$order=>$label)$this->db->prepare('INSERT INTO epi_product_sizes(product_id,size_label,display_order) VALUES(?,?,?)')->execute([$id,$label,$order]);}
        $this->db->commit();return $id;
        }catch(Throwable $e){if($this->db->inTransaction())$this->db->rollBack();throw $e;}
    }
    private function event(int $id,array $actor,string $status,string $note):void{$this->db->prepare('INSERT INTO epi_request_events(request_id,actor_user_id,actor_name,status,note) VALUES(?,?,?,?,?)')->execute([$id,$actor['id'],$actor['name'],$status,$note]);}
    public function request(int $actor,int $product,string $reason,?string $usedPhoto=null,string $size=''):int
    {
        return $this->requestBatch($actor,[['product_id'=>$product,'reason'=>$reason,'photo'=>$usedPhoto,'size'=>$size]])['ids'][0];
    }
    public function requestBatch(int $actor,array $items,bool $photoFallback=false):array
    {
        if(!$items||count($items)>10)throw new DomainException('Adicione de 1 a 10 EPIs à solicitação.');
        $prepared=[];$warnings=[];$bytes=0;
        foreach($items as$item){
            if(!is_array($item)||!is_int($item['product_id']??null)||$item['product_id']<1||isset($prepared[$item['product_id']])||!is_string($item['reason']??null)||!is_string($item['size']??null)||(!is_null($item['photo']??null)&&!is_string($item['photo'])))throw new DomainException('Item inválido ou repetido na solicitação.');
            $reason=self::text($item['reason'],1000,false);$safePhoto=null;$photo=$item['photo']??null;
            $bytes+=strlen($photo??'');if($bytes>15*1024*1024)throw new DomainException('Envie menos fotos por solicitação.');
            if($photo!==null){try{$safePhoto=self::image($photo);}catch(DomainException $e){if(!$photoFallback||$reason==='')throw $e;$warnings[]=$item['product_id'];}}
            if($reason===''&&$safePhoto===null)throw new DomainException('Envie uma foto do EPI usado ou descreva o motivo da troca em cada item.');
            $prepared[$item['product_id']]=['reason'=>$reason,'photo'=>$safePhoto,'size'=>trim($item['size'])];
        }
        ksort($prepared,SORT_NUMERIC);$ids=[];$this->db->beginTransaction();
        try{$u=$this->actor($actor);if($u['role']==='ADMIN')throw new DomainException('Use a conta do funcionário para solicitar uma troca.');

          $registration=null;
          $has=$this->db->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name IN ('participants','participant_identifiers')")->fetchColumn();
          if((int)$has===2){$q=$this->db->prepare('SELECT i.registration_number FROM participant_identifiers i JOIN participants p ON p.id=i.participant_id WHERE p.user_id=? LIMIT 1');$q->execute([$actor]);$registration=$q->fetchColumn()?:null;}
          $this->db->prepare('INSERT INTO epi_orders(user_id,employee_name,employee_registration) VALUES(?,?,?)')->execute([$actor,$u['name'],$registration]);$orderId=(int)$this->db->lastInsertId();
          foreach($prepared as$product=>$item){$reason=$item['reason'];$safePhoto=$item['photo'];$size=$item['size'];
            $s=$this->db->prepare('SELECT id,name,is_active FROM epi_products WHERE id=? FOR UPDATE');$s->execute([$product]);$p=$s->fetch(PDO::FETCH_ASSOC);if(!$p||!(int)$p['is_active'])throw new DomainException('EPI indisponível.');
            $options=$this->sizes($product);$size=trim($size);if(($options&&!in_array($size,$options,true))||(!$options&&$size!==''))throw new DomainException('Selecione um tamanho ou numeração disponível para este produto.');
            $s=$this->db->prepare('SELECT id FROM epi_requests WHERE user_id=? AND product_id=? AND open_slot=1');$s->execute([$actor,$product]);if($s->fetchColumn())throw new DomainException('Já existe uma solicitação aberta para este EPI.');
            $this->db->prepare('INSERT INTO epi_requests(product_id,user_id,employee_name,product_name,reason) VALUES(?,?,?,?,?)')->execute([$product,$actor,$u['name'],$p['name'],$reason]);$id=(int)$this->db->lastInsertId();
            if($safePhoto!==null)$this->db->prepare('INSERT INTO epi_request_photos(request_id,photo) VALUES(?,?)')->execute([$id,$safePhoto]);
            if($size!=='')$this->db->prepare('INSERT INTO epi_request_sizes(request_id,size_label) VALUES(?,?)')->execute([$id,$size]);
            $this->db->prepare('INSERT INTO epi_order_items(request_id,order_id) VALUES(?,?)')->execute([$id,$orderId]);$this->event($id,$u,'requested',$reason!==''?$reason:'Foto do EPI usado enviada para análise.');$ids[]=$id;
          }
          $this->db->commit();return ['ids'=>$ids,'photo_warnings'=>$warnings,'order_id'=>$orderId];
        }catch(Throwable $e){if($this->db->inTransaction())$this->db->rollBack();throw $e;}
    }
    public function dashboardSummary(int $actor,?DateTimeImmutable $now=null):array
    {
        $this->admin($actor);
        $zone=new DateTimeZone('America/Sao_Paulo');$utc=new DateTimeZone('UTC');
        $month=($now??new DateTimeImmutable('now',$zone))->setTimezone($zone)->modify('first day of this month')->setTime(0,0);
        $start=$month->setTimezone($utc)->format('Y-m-d H:i:s');$end=$month->modify('+1 month')->setTimezone($utc)->format('Y-m-d H:i:s');
        $s=$this->db->prepare("SELECT COALESCE(SUM(status IN ('requested','reviewing')),0) AS awaiting_review,COALESCE(SUM(status IN ('approved','preparing')),0) AS in_progress,COALESCE(SUM(status='ready'),0) AS ready,COALESCE(SUM(status='delivered' AND delivered_at>=? AND delivered_at<?),0) AS delivered_month FROM epi_requests");
        $s->execute([$start,$end]);$counts=array_map('intval',$s->fetch(PDO::FETCH_ASSOC));
        $oldest=$this->db->query("SELECT r.id,r.employee_name,r.product_name,r.status,r.created_at,i.order_id FROM epi_requests r LEFT JOIN epi_order_items i ON i.request_id=r.id WHERE r.status IN ('requested','reviewing','approved','preparing','ready') ORDER BY r.created_at,r.id LIMIT 5")->fetchAll(PDO::FETCH_ASSOC);
        return ['counts'=>$counts,'oldest'=>$oldest,'month'=>$month->format('m/Y')];
    }
    public function requests(int $actor):array{$u=$this->actor($actor);$s=$this->db->prepare('SELECT '.self::FIELDS.' FROM epi_requests r'.($u['role']==='ADMIN'?'':' WHERE r.user_id=?').' ORDER BY r.id DESC LIMIT 100');$s->execute($u['role']==='ADMIN'?[]:[$actor]);return $s->fetchAll(PDO::FETCH_ASSOC);}
    public function find(int $actor,int $id):array{$u=$this->actor($actor);$s=$this->db->prepare('SELECT '.self::FIELDS.' FROM epi_requests r WHERE r.id=?'.($u['role']==='ADMIN'?'':' AND r.user_id=?').($this->db->inTransaction()?' FOR UPDATE':''));$s->execute($u['role']==='ADMIN'?[$id]:[$id,$actor]);$r=$s->fetch(PDO::FETCH_ASSOC);if(!$r)throw new DomainException('Solicitação indisponível.');return $r;}
    public function events(int $actor,int $id):array{$this->find($actor,$id);$s=$this->db->prepare('SELECT actor_name,status,note,created_at FROM epi_request_events WHERE request_id=? ORDER BY id');$s->execute([$id]);return $s->fetchAll(PDO::FETCH_ASSOC);}
    public function transition(int $actor,int $id,string $expected,string $next,string $note,?bool $returned=null,?string $returnReason=null,?string $photo=null):void
    {
        $note=self::text($note,1000,false);$safe=$next==='delivered'&&$photo!==null?self::image($photo):null;$ownsTransaction=!$this->db->inTransaction();if($ownsTransaction)$this->db->beginTransaction();
        try{$u=$this->actor($actor);$s=$this->db->prepare('SELECT id FROM epi_requests WHERE id=? FOR UPDATE');$s->execute([$id]);$r=$this->find($actor,$id);
            if($r['status']!==$expected)throw new DomainException('O pedido foi atualizado. Confira a situação antes de continuar.');
            $allowed=$u['role']==='ADMIN'?(self::NEXT[$r['status']]??[]):(in_array($r['status'],['requested','reviewing'],true)?['cancelled']:[]);
            if(!in_array($next,$allowed,true))throw new DomainException('Mudança de situação não permitida.');
            if($next==='rejected'&&$note==='')throw new DomainException('Informe o motivo da recusa.');
            if($next==='delivered'&&($safe===null||$returned===null))throw new DomainException('Confirme a devolução e envie uma foto do material entregue.');
            $returnReason=$next==='delivered'?self::text($returnReason??'',1000,$returned===false):null;
            $this->db->prepare('UPDATE epi_requests SET status=?,open_slot=?,old_returned=?,return_reason=?,delivery_photo=?,delivered_by_user_id=?,delivered_at=?,updated_at=UTC_TIMESTAMP() WHERE id=?')->execute([$next,in_array($next,['delivered','rejected','cancelled'],true)?null:1,$next==='delivered'?(int)$returned:null,$returnReason,$safe,$next==='delivered'?$actor:null,$next==='delivered'?gmdate('Y-m-d H:i:s'):null,$id]);
            $this->event($id,$u,$next,$note);if($ownsTransaction)$this->db->commit();
        }catch(Throwable $e){if($ownsTransaction&&$this->db->inTransaction())$this->db->rollBack();throw $e;}
    }
    public function photo(int $actor,string $kind,int $id):string
    {
        $u=$this->actor($actor);
        if($kind==='delivery'){$r=$this->find($actor,$id);if($r['status']!=='delivered')throw new DomainException('Foto indisponível.');$s=$this->db->prepare('SELECT delivery_photo FROM epi_requests WHERE id=?');}
        elseif($kind==='used'){$this->find($actor,$id);$s=$this->db->prepare('SELECT photo FROM epi_request_photos WHERE request_id=?');}
        elseif($kind==='product'){$s=$this->db->prepare('SELECT photo FROM epi_products WHERE id=?'.($u['role']==='ADMIN'?'':' AND is_active=1'));}
        else throw new DomainException('Foto indisponível.');
        $s->execute([$id]);$bytes=$s->fetchColumn();if(!is_string($bytes)||$bytes==='')throw new DomainException('Foto indisponível.');return $bytes;
    }
}
