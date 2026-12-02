<?php
declare(strict_types=1);
return static function(array $snapshot):array{
 $cents=static function($value):int{[$a,$b]=array_pad(explode('.',(string)$value,2),2,'');return (int)$a*100+(int)str_pad(substr($b,0,2),2,'0');};$cash=0;
 foreach($snapshot['tables']['finance_entries']??[]as$row)if($row['status']==='paid'&&!in_array($row['source']??'manual',['balance_deposit','balance_usage'],true))$cash+=($row['type']==='income'?1:-1)*$cents($row['amount']);return ['cash'=>number_format($cash/100,2,'.','')];
};
