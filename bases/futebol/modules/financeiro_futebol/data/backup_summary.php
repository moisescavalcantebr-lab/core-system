<?php
declare(strict_types=1);
return static function(array $snapshot):array{
  $t=$snapshot['tables'];$counts=[];foreach($t as$name=>$rows)$counts[$name]=count($rows);
  $cents=static function($v):int{$v=(string)$v;$negative=str_starts_with($v,'-');$v=ltrim($v,'-');[$w,$f]=array_pad(explode('.',$v,2),2,'');return ($negative?-1:1)*((int)$w*100+(int)str_pad(substr($f,0,2),2,'0'));};
  $cash=0;$credit=0;$charges=0;$withdrawals=0;$entries=[];$received=[];
  foreach($t['finance_entries']??[]as$e){$entries[(int)$e['id']]=$e;if($e['status']==='paid'&&!in_array($e['source']??'manual',['balance_deposit','balance_usage'],true))$cash+=($e['type']==='income'?1:-1)*$cents($e['amount']);}
  foreach($t['finance_team_openings']??[]as$o)$cash+=$cents($o['amount']);
  foreach($t['finance_team_credit_movements']??[]as$v)if($v['status']==='active'){if(!$v['entry_id']||($entries[(int)$v['entry_id']]['status']??'')==='paid')$credit+=($v['kind']==='deposit'?1:-1)*$cents($v['amount']);if($v['kind']==='use')$received[(int)$v['charge_id']]=($received[(int)$v['charge_id']]??0)+$cents($v['amount']);}
  foreach($t['finance_team_charge_payments']??[]as$pay)if(($entries[(int)$pay['entry_id']]['status']??'')==='paid')$received[(int)$pay['charge_id']]=($received[(int)$pay['charge_id']]??0)+$cents($entries[(int)$pay['entry_id']]['amount']);
  foreach($t['finance_team_charges']??[]as$c)if($c['status']==='open')$charges+=max(0,$cents($c['total_amount'])-($received[(int)$c['id']]??0));
  foreach($t['finance_team_withdrawals']??[]as$w)if(in_array($w['status'],['pending','approved'],true))$withdrawals+=$cents($w['amount']);
  $money=[];foreach(compact('cash','credit','charges','withdrawals')as$key=>$v)$money[$key]=number_format($v/100,2,'.','');return $money;
 };
