<?php
// Cài đặt quy định đợt 5 (chủ dự án yêu cầu 10/12/2026): giá Team, khung giờ đặt lịch, hạn duyệt ứng lương, giờ nhắc Telegram,
// số ảnh tối đa, sai số GPS ở studio. Chạy trong giao dịch rồi hoàn tác.
foreach(['bootstrap','telegram','bookings','people-finance','tasks','availability','meetings'] as $f)require_once __DIR__.'/../site/nhansu-private/lib/'.$f.'.php';
$a=new App('/var/nhansu-private');$n=0;function verify($v,$message){global $n;if(!$v)throw new RuntimeException('FAIL: '.$message);$n++;}
try{$a->tx(function()use($a){
 $a->run('DELETE FROM {{rule_settings}}');rule_settings_rows(true);
 $admin=$a->one("SELECT * FROM {{users}} WHERE role='admin' AND archived=0 ORDER BY id LIMIT 1");$a->user=$admin;
 $call=fn(string $path,array $b=[],string $m='POST')=>rule_settings_routes($a,$path,$b,$m);
 $denied=function(callable $fn,int $status,string $msg){try{$fn();verify(false,$msg);}catch(HttpError $e){verify($e->status===$status,$msg.' ('.$e->getMessage().')');}};
 $month=substr(local_day(now_ms()),0,7);$day=local_day(now_ms());$now=now_ms();
 // Mặc định giữ đúng số cũ.
 verify(rule_setting('team_price')===349000&&rule_setting('booking_from')===420&&rule_setting('booking_to')===1320&&rule_setting('advance_review_hours')===24,'Mặc định Team, giờ đặt lịch, ứng lương');
 verify(rule_setting('tg_checkin_min')===10&&rule_setting('tg_checkout_min')===5&&rule_setting('meeting_remind_min')===10&&avail_remind_minutes()===[540,1200],'Mặc định giờ nhắc');
 verify(rule_setting('support_max_photos')===3&&rule_setting('task_max_photos')===10&&rule_setting('gps_accuracy')===100,'Mặc định ảnh, GPS');
 $pub=rule_settings_public();foreach(['team_price','booking_from','booking_to','advance_hours','support_photos','task_photos','meeting_remind'] as $k)verify(array_key_exists($k,$pub),'/me trả '.$k);
 $g=$call('/rule-settings',[],'GET')[1];verify(isset($g['groups']['book'],$g['groups']['other']),'Có nhóm Lịch chụp, Ứng lương · Telegram · ảnh');
 // Khung giờ đặt lịch.
 $ok=fn(int $s,int $e)=>booking_check_slot($a,['allow_overlap'=>true],$day,$s,$e);
 verify($ok(420,480)===null,'07:00 đặt được theo mặc định');
 $denied(fn()=>$ok(400,460),400,'Trước 07:00 bị chặn');
 $call('/rule-settings',['month_from'=>$month,'values'=>['booking_from'=>480,'booking_to'=>1260]]);
 $denied(fn()=>$ok(420,480),400,'Đổi sang 08:00: 07:00 bị chặn');
 try{$ok(420,480);}catch(HttpError $e){verify(str_contains($e->getMessage(),'08:00–21:00'),'Thông báo theo giờ mới');}
 verify($ok(1200,1260)===null,'Chụp xong 21:00 vẫn được');
 $denied(fn()=>$call('/rule-settings',['month_from'=>$month,'values'=>['booking_from'=>1230]]),400,'Khung giờ sai bị chặn');
 $a->run("UPDATE {{rule_settings}} SET value=480 WHERE skey='booking_from'");rule_settings_rows(true);// trên web cả lượt lưu được hoàn tác (giao dịch)
 // GPS ở studio.
 $studio=['latitude'=>10.0,'longitude'=>106.0,'radius'=>300];$pos=fn(float $acc)=>['latitude'=>10.0,'longitude'=>106.0,'accuracy'=>$acc,'timestamp'=>$now];
 $denied(fn()=>position_distance($pos(150),$studio,$now),400,'Sai số 150 m bị chặn theo mặc định 100 m');
 $call('/rule-settings',['month_from'=>$month,'values'=>['gps_accuracy'=>200]]);
 verify(position_distance($pos(150),$studio,$now)===0,'Đổi 200 m: sai số 150 m chấm được');
 $denied(fn()=>position_distance($pos(150),['radius'=>100]+$studio,$now),400,'Vẫn không vượt bán kính studio');
 // Nhắc Telegram chấm vào / ra.
 $start=day_time($day)+9*3600000;$schedule=['enabled'=>true,'shifts'=>['day_first'],'starts'=>['day_first'=>$start]];
 $kinds=fn(int $t)=>array_column(due_reminders($schedule,[],$t),'kind');
 verify($kinds($start+11*60000)===['in']&&$kinds($start+9*60000)===[],'Nhắc chấm vào sau 10 phút (mặc định)');
 $call('/rule-settings',['month_from'=>$month,'values'=>['tg_checkin_min'=>30,'tg_checkout_min'=>20]]);
 verify($kinds($start+11*60000)===[]&&$kinds($start+31*60000)===['in'],'Đổi 30 phút');
 $in=['shift'=>'day_first','work_date'=>$day,'type'=>'in','time'=>$start];$end=day_time($day)+14*3600000;
 $out=fn(int $t)=>array_column(due_reminders(['enabled'=>false],[$in],$t),'kind');
 verify($out($end+10*60000)===[]&&$out($end+21*60000)===['out'],'Nhắc chấm ra sau 20 phút');
 // Nhắc chốt ca.
 $call('/rule-settings',['month_from'=>$month,'values'=>['avail_remind_1'=>510,'avail_remind_2'=>1290]]);
 verify(avail_remind_minutes()===[510,1290],'Giờ nhắc chốt ca 08:30, 21:30');
 // Ứng lương.
 $call('/rule-settings',['month_from'=>$month,'values'=>['advance_review_hours'=>48]]);
 $text=advance_request_text('A',$day,500000,'x',$now);verify(str_contains($text,'trong 48 giờ tới (trước '.gmdate('H:i d/m',intdiv($now,1000)+48*3600+7*3600)),'Hạn duyệt ứng lương 48 giờ');
 // Số ảnh.
 verify(task_photo_count(10)===10,'10 ảnh bắt buộc theo mặc định');
 $denied(fn()=>task_photo_count(12),400,'12 ảnh bị chặn theo mặc định');
 $call('/rule-settings',['month_from'=>$month,'values'=>['task_max_photos'=>15,'support_max_photos'=>5]]);
 verify(task_photo_count(15)===15,'Đổi 15 ảnh');
 // Giá Team trong tin tiền mặt.
 $call('/rule-settings',['month_from'=>$month,'values'=>['team_price'=>399000]]);
 $id=uuid_v4();$a->run("INSERT INTO {{shoot_bookings}}(id,source_sheet,source_tab,source_row,shoot_day,minutes,package_label,customer_name,customer_phone,main_alias,support_alias,note,payment_label,status,created_at,updated_at) VALUES(?,'test','test',0,?,600,'Team 349','Team thử','','','','','Tiền mặt','active',?,?)",[$id,$day,$now,$now]);
 [$lines,$total]=task_cash_lines($a,$day);$hit=array_values(array_filter($lines,fn($l)=>str_contains($l,'Team thử')));
 verify($hit&&str_contains($hit[0],'× 399k')&&str_contains($hit[0],'399.000đ'),'Tin tiền mặt Team theo giá mới: '.($hit[0]??''));
 throw new RuntimeException('rollback');
});}catch(RuntimeException $e){if($e->getMessage()!=='rollback')throw $e;}
echo "OK $n checks\n";
