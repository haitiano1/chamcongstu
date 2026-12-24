<?php
// Cọc bắt buộc chọn sau khi chụp (24/12/2026), tính từ ngày cài bản.
foreach(['bootstrap','telegram','bookings','people-finance','tasks','availability'] as $f)require_once __DIR__.'/../site/nhansu-private/lib/'.$f.'.php';
$a=new App('/var/nhansu-private');$n=0;function verify($v,$m){global $n;if(!$v)throw new RuntimeException('FAIL: '.$m);$n++;}
try{$a->tx(function()use($a){
 $now=now_ms();$today=local_day($now);$y=local_day($now-86400000);$admin=$a->one("SELECT * FROM {{users}} WHERE role='admin' AND archived=0 ORDER BY id LIMIT 1");$a->user=$admin;
 $a->run("UPDATE {{shoot_bookings}} SET status='cancelled' WHERE shoot_day IN (?,?)",[$y,$today]);$a->run("DELETE FROM {{meta}} WHERE `key`='booking_deposit_from'");
 $add=function($day,$min,$pkg='699',$dep='')use($a){$b=uuid_v4();$a->run("INSERT INTO {{shoot_bookings}}(id,source_sheet,source_tab,source_row,shoot_day,minutes,package_label,customer_name,customer_phone,main_alias,support_alias,note,deposit_label,payment_label,status,created_at,updated_at) VALUES(?,'t','t',1,?,?,?,'K','','','','',?,'Tiền mặt','active',1,1)",[$b,$day,$min,$pkg,$dep]);return $b;};
 $has=fn($id)=>in_array('deposit',(array_column(booking_checkout_missing($a,$today,$y),null,'id')[$id]['missing']??[]),true);$set=fn($id,$v)=>cashbook_routes($a,'/cashbook/booking',['id'=>$id,'deposit'=>$v],'POST');
 $old=$add($y,600);verify(!$has($old)&&$a->meta('booking_deposit_from')===$today,'Lịch trước ngày cài bản không bắt');
 $a->meta('booking_deposit_from',$y);verify($has($old),'Từ ngày áp dụng, đã chụp mà chưa nhập cọc thì thiếu');
 $_GET=['month'=>substr($y,0,7)];$card=fn($id)=>array_column(booking_routes($a,'/bookings',[],'GET')[1]['rows'],null,'id')[$id];verify(!empty($card($old)['deposit_due']),'Thẻ lịch báo chưa nhập cọc');
 $set($old,0);verify(!$has($old)&&empty($card($old)['deposit_due']),'Bấm Không cọc là đủ');$set($old,null);verify($has($old),'Xóa trống thì lại thiếu');$set($old,200000);verify(!$has($old),'Nhập 200k là đủ');
 $s=$add($y,700,'699','100k');verify(!$has($s),'Sheet có cọc thì không hỏi lại');
 $f=$add($today,min(1439,intdiv($now-day_time($today),60000)+5));verify(!$has($f),'Chưa chụp xong thì chưa bắt');
 $t=[$add($y,800,'Team 349'),$add($y,800,'Team 349')];sort($t);verify($has($t[0])&&!$has($t[1]),'Team: chỉ hỏi một lịch của nhóm');
 $set($t[0],300000);verify(!$has($t[0])&&!$has($t[1]),'Team đã nhập cọc');booking_routes($a,'/bookings/team',['id'=>$t[1],'count'=>5],'POST');verify(!$has($t[0])&&!$has($t[1]),'Nhập số người ở lịch kia thì không hỏi lại cọc');
 $bk=array_column(cashbook_bookings($a,$y,$y,$now),null,'id');verify($bk[$s]['deposit_due']===false,'Thu chi trả deposit_due');
 throw new RuntimeException('ROLLBACK');});}catch(RuntimeException $e){if($e->getMessage()!=='ROLLBACK')throw $e;}
echo "PASS $n booking deposit checks\n";
