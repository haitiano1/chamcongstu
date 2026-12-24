<?php
// Tiền mặt kèm ảnh phong bì + khóa chấm ra Ca 2 / kết thúc OT khi lịch đã chụp xong còn thiếu gói / thanh toán (chủ dự án yêu cầu 02/12/2026).
// Chạy trong giao dịch rồi hoàn tác.
foreach(['bootstrap','telegram','bookings','people-finance','tasks'] as $f)require_once __DIR__.'/../site/nhansu-private/lib/'.$f.'.php';
$a=new App('/var/nhansu-private');$n=0;function verify($v,$message){global $n;if(!$v)throw new RuntimeException('FAIL: '.$message);$n++;}
function denied(callable $fn,string $want,string $message){try{$fn();}catch(HttpError $e){verify(str_contains($e->getMessage(),$want),$message.' ('.$e->getMessage().')');return;}verify(false,$message.' (không bị chặn)');}
$img=imagecreatetruecolor(400,300);ob_start();imagejpeg($img,null,80);$jpeg='data:image/jpeg;base64,'.base64_encode(ob_get_clean());
try{$a->tx(function()use($a,$jpeg){
 $a->meta('booking_deposit_from','2099-01-01'); // cọc bắt buộc thử ở booking-deposit.php
 $admin=$a->one("SELECT * FROM {{users}} WHERE role='admin' AND archived=0 ORDER BY id LIMIT 1");$a->user=$admin;$today=local_day(now_ms());
 $add=function(string $day,int $min,string $pkg,string $pay='')use($a){$id=uuid_v4();$a->run("INSERT INTO {{shoot_bookings}}(id,source_sheet,source_tab,source_row,shoot_day,minutes,package_label,customer_name,customer_phone,main_alias,support_alias,note,payment_label,status,created_at,updated_at) VALUES(?,'T','Tháng 12',2,?,?,?,'Chị Lan','','HUY','CƯỜNG','',?,'active',?,?)",[$id,$day,$min,$pkg,$pay,now_ms(),now_ms()]);return $id;};
 $save=function(string $id,array $extra)use($a){$e=booking_form($a->one('SELECT * FROM {{shoot_bookings}} WHERE id=?',[$id]));return booking_routes($a,'/bookings/update',['id'=>$id,'day'=>$e['day'],'time'=>$e['time'],'package'=>$e['package'],'customer_name'=>$e['customer_name'],'customer_phone'=>$e['customer_phone'],'makeup'=>'','special'=>'','note'=>$e['note']]+$extra,'POST')[1];};
 $a->run("UPDATE {{shoot_bookings}} SET status='deleted' WHERE shoot_day=?",[$today]);
 // Tiền mặt không cần ảnh nữa (chuyển sang Việc hằng ngày cuối ngày).
 $id=$add('2026-12-01',600,'699');
 $r=$save($id,['payment'=>'cash']);verify($r['changed']==['payment'],'Chọn Tiền mặt không cần ảnh');
 $r=$save($id,['payment'=>'transfer']);verify($r['changed']==['payment'],'Chuyển khoản như cũ');
 // Khóa chấm ra: nhân viên có quyền Lên lịch chụp.
 $emp=$a->one("SELECT * FROM {{users}} WHERE role='employee' AND archived=0 AND status!='inactive' ORDER BY id LIMIT 1");
 $a->run('DELETE FROM {{booking_creators}} WHERE user_id=?',[$emp['id']]);$a->user=$emp;
 $nowMin=intdiv(now_ms()-day_time($today),60000);verify($nowMin>=60,'Cần chạy sau 01:00');
 $done=$add($today,0,'');$future=$add($today,min(1430,$nowMin+30),'');
 booking_payment_block_checkout($a,['type'=>'out','shift'=>'day_second']);verify(true,'Không có quyền Lên lịch chụp thì không khóa');
 $a->run('INSERT INTO {{booking_creators}}(user_id,granted_by,granted_at) VALUES(?,?,?)',[$emp['id'],$admin['id'],now_ms()]);
 verify(booking_checkout_locked_user($a),'Có quyền thì bị khóa');
 $miss=booking_checkout_missing($a,$today);verify(count($miss)===1&&$miss[0]['id']===$done&&$miss[0]['missing']==['package','payment'],'Chỉ lịch đã chụp xong: '.json_encode($miss));
 denied(fn()=>booking_payment_block_checkout($a,['type'=>'out','shift'=>'day_second']),'chưa chọn gói, chưa ghi thanh toán','Chặn chấm ra Ca 2');
 booking_payment_block_checkout($a,['type'=>'out','shift'=>'day_first']);booking_payment_block_checkout($a,['type'=>'in','shift'=>'ot']);verify(true,'Ca 1 và vào OT không khóa');
 $a->user=$admin;booking_routes($a,'/bookings/package',['id'=>$done,'package'=>699],'POST');$save($done,['payment'=>'cash']);
 $a->run("UPDATE {{shoot_bookings}} SET payment_label='Tiền mặt' WHERE id=?",[$future]);
 $a->user=$emp;denied(fn()=>booking_payment_block_checkout($a,['type'=>'out','shift'=>'day_second']),'(chưa xác nhận tiền thực nhận)','Đủ gói + thanh toán, còn thiếu thực nhận thì vẫn khóa');
 cashbook_routes($a,'/cashbook/booking',['id'=>$done,'received'=>699000,'expected'=>699000],'POST');
 verify(booking_checkout_missing($a,$today)===[],'Đủ gói + thanh toán + thực nhận thì mở khóa');
 booking_payment_block_checkout($a,['type'=>'out','shift'=>'day_second']);
 throw new RuntimeException('ROLLBACK');
});}catch(RuntimeException $e){if($e->getMessage()!=='ROLLBACK')throw $e;}
echo "PASS $n booking cash checks: cash without photo, checkout lock for booking creators\n";
