<?php
// Lịch hôm trước còn thiếu thanh toán / thực nhận thì hôm sau không chấm vào được (24/12/2026).
foreach(['bootstrap','telegram','bookings','people-finance','tasks','availability','workflows','api'] as $f)require_once __DIR__.'/../site/nhansu-private/lib/'.$f.'.php';
$a=new App('/var/nhansu-private');$n=0;function verify($v,$m){global $n;if(!$v)throw new RuntimeException('FAIL: '.$m);$n++;}
try{$a->tx(function()use($a){
 $a->meta('booking_deposit_from','2099-01-01'); // cọc bắt buộc thử ở booking-deposit.php
 $now=now_ms();$today=local_day($now);$y=local_day($now-86400000);$y2=local_day($now-2*86400000);$admin=$a->one("SELECT * FROM {{users}} WHERE role='admin' AND archived=0 ORDER BY id LIMIT 1");
 $a->run('DELETE FROM {{payroll_closures}}');$a->run("UPDATE {{shoot_bookings}} SET status='cancelled' WHERE shoot_day>=? AND shoot_day<=?",[$y2,$today]);$a->meta('booking_debt_from',$y2);
 $a->run("INSERT INTO {{users}}(name,email,password,role,employee_code,notes) VALUES('BD Nhan Vien','bd@debt.test','x','employee','BD-1','')");$emp=$a->one('SELECT * FROM {{users}} WHERE id=LAST_INSERT_ID()');$id=(int)$emp['id'];
 $add=function($day)use($a){$b=uuid_v4();$a->run("INSERT INTO {{shoot_bookings}}(id,source_sheet,source_tab,source_row,shoot_day,minutes,package_label,customer_name,customer_phone,main_alias,support_alias,note,status,created_at,updated_at) VALUES(?,'t','t',1,?,1110,'699','Bảo Lê','','','','','active',1,1)",[$b,$day]);return $b;};
 $bk=$add($y);$ev=fn($t,$d,$h,$m)=>$a->run("INSERT INTO {{events}}(user_id,type,time,shift,work_date,source,reason) VALUES(?,?,?,'day_second',?,'self','')",[$id,$t,day_time($d,$h)+$m*60000,$d]);
 $post=function(string $shift,string $type='in')use($a){try{main_routes($a,'/attendance',['type'=>$type,'shift'=>$shift,'full_day_confirmed'=>true,'ot_confirmed'=>true],'POST');}catch(HttpError $e){return $e->getMessage();}return '';};
 $blocked=fn($s,$t='in')=>str_contains($post($s,$t),'lịch ngày trước còn thiếu');
 $a->user=$emp;$ev('in',$y,14,0);$ev('out',$y,19,10);verify(booking_debt($a)===[],'Không có quyền Lên lịch chụp thì không khóa');
 $a->run('INSERT INTO {{booking_creators}}(user_id,granted_by,granted_at) VALUES(?,?,?)',[$id,$admin['id'],$now]);
 $l=booking_debt($a);$want=['payment'];if($y>=BOOKING_RECEIVED_FROM)$want[]='received';verify(count($l)===1&&$l[0]['day']===$y&&$l[0]['id']===$bk&&$l[0]['missing']===$want,'Ra lúc 19:10, khách 18:30 bị lọt nay bắt được: '.json_encode($l));
 foreach(['day_first','day_second','ot','full_day'] as $s)verify($blocked($s),'Chặn chấm vào '.$s);verify(!$blocked('day_second','out'),'Không chặn chấm ra');
 $m=$post('day_second');verify(str_contains($m,date('d/m',strtotime($y)).' 18:30 Bảo Lê')&&str_contains($m,'chưa ghi thanh toán'),'Báo rõ ngày, giờ, khách: '.$m);
 $me=main_routes($a,'/me',[],'GET')[1];verify(count($me['bookingsDebt'])===1,'/me trả cho popup');
 $old=$add($y2);verify(count(booking_debt($a))===1,'Ngày mình không đi làm thì không tính');$ev('in',$y2,14,0);$ev('out',$y2,19,10);verify(count(booking_debt($a))===2,'Ngày có đi làm thì tính');
 $a->meta('booking_debt_from',$y);verify(count(booking_debt($a))===1,'Không dồn lịch trước ngày cài bản');
 $a->user=$admin;rule_settings_routes($a,'/rule-settings',['month_from'=>substr($today,0,7),'values'=>['booking_debt_lock'=>0]],'POST');$a->user=$emp;verify(!$blocked('day_second'),'Tắt ở Cài đặt quy định thì thôi');
 $a->user=$admin;rule_settings_routes($a,'/rule-settings',['month_from'=>substr($today,0,7),'values'=>['booking_debt_lock'=>1]],'POST');$a->user=$emp;verify($blocked('day_second'),'Bật lại');
 $a->run("UPDATE {{shoot_bookings}} SET payment_label='Tiền mặt' WHERE id=?",[$bk]);if($y>=BOOKING_RECEIVED_FROM){verify($blocked('day_second'),'Còn thiếu thực nhận vẫn chặn');$a->run('INSERT INTO {{booking_money}}(booking_id,received,received_base,received_note,updated_by,updated_at) VALUES(?,699000,699000,\'\',?,?)',[$bk,$id,$now]);}
 verify(booking_debt($a)===[]&&!$blocked('day_second'),'Ghi đủ thì chấm vào được');
 throw new RuntimeException('ROLLBACK');});}catch(RuntimeException $e){if($e->getMessage()!=='ROLLBACK')throw $e;}
echo "PASS $n booking debt checks\n";
