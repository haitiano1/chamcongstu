<?php
// Dung lượng ảnh chấm công theo tháng, xóa ảnh cả tháng (chủ dự án yêu cầu 24/12/2026). Chạy trong giao dịch rồi hoàn tác.
foreach(['bootstrap','telegram','workflows','bookings','people-finance','tasks','api'] as $f)require_once __DIR__.'/../site/nhansu-private/lib/'.$f.'.php';
$a=new App('/var/nhansu-private');$n=0;function verify($v,$m){global $n;if(!$v)throw new RuntimeException('FAIL: '.$m);$n++;}
function denied(callable $fn,int $s,string $m){try{$fn();}catch(HttpError $e){verify($e->status===$s,$m.' ('.$e->getMessage().')');return;}verify(false,$m.' (không bị chặn)');}
try{$a->tx(function()use($a){
 $mk=function($r)use($a){$a->run("INSERT INTO {{users}}(name,email,password,role,employee_code,notes) VALUES(?,?,'x',?,?,'')",['PS '.$r,"ps.$r@local.test",$r,'PS'.$r]);return $a->one('SELECT * FROM {{users}} WHERE id=LAST_INSERT_ID()');};
 $e=$mk('employee');$q=$mk('manager');$ad=$mk('admin');
 $ev=function(int $t)use($a,$e){$a->run("INSERT INTO {{events}}(user_id,type,time,shift,work_date,photo_jpeg,source,reason) VALUES(?,'in',?,'day_first',?,?,'self','')",[$e['id'],$t,local_day($t),str_repeat('x',1000)]);return (int)$a->scalar('SELECT LAST_INSERT_ID()');};
 // Biên tháng theo giờ Việt Nam: 00:00 ngày 1 và 23:59:59 ngày cuối.
 $first=$ev(day_time('2025-03-01'));$last=$ev(day_time('2025-04-01')-1000);$next=$ev(day_time('2025-04-01'));$now=$ev(now_ms());
 $a->run("INSERT INTO {{outdoor_checkins}}(user_id,booking_id,shoot_day,in_time,in_photo,out_time,out_photo) VALUES(?,?,'2025-03-31',?,?,?,?)",[$e['id'],uuid_v4(),day_time('2025-03-31'),'abc',day_time('2025-04-01'),'abc']);
 $a->user=$ad;$by=fn()=>array_column(attendance_photo_storage($a)['months'],null,'month');$m=$by();verify($m['2025-03']['count']===3&&$m['2025-03']['bytes']===2003&&$m['2025-04']['count']===2,'Đếm đúng tháng');
 $a->user=$q;denied(fn()=>attendance_photo_purge($a,'2025-03'),403,'Quản lý không xóa được');denied(fn()=>attendance_photo_storage_routes($a,'/attendance-photos/storage',[],'GET'),403,'Quản lý không xem');
 $a->user=$ad;denied(fn()=>attendance_photo_purge($a,substr(local_day(now_ms()),0,7)),400,'Không xóa tháng này');
 // Mọi cột trừ ảnh phải y nguyên sau khi xóa (chủ dự án: data chấm công để lại đối soát).
 $snap=fn()=>md5(json_encode([array_map(fn($r)=>array_diff_key($r,['photo_jpeg'=>1]),$a->all('SELECT * FROM {{events}} ORDER BY id')),array_map(fn($r)=>array_diff_key($r,['in_photo'=>1,'out_photo'=>1]),$a->all('SELECT * FROM {{outdoor_checkins}} ORDER BY id')),$a->summaries('2025-03')],JSON_THROW_ON_ERROR));$before=$snap();
 $rows=(int)$a->scalar('SELECT COUNT(*) FROM {{events}}');$r=attendance_photo_purge($a,'2025-03');verify($r===['count'=>3,'bytes'=>2003],'Xóa đủ');
 $has=fn($id)=>(int)$a->scalar('SELECT photo_jpeg IS NOT NULL FROM {{events}} WHERE id=?',[$id]);verify(!$has($first)&&!$has($last)&&$has($next)&&$has($now),'Chỉ ảnh trong tháng');
 verify($rows===(int)$a->scalar('SELECT COUNT(*) FROM {{events}}'),'Lượt chấm công giữ nguyên');verify($before===$snap(),'Dữ liệu và bảng công y nguyên');$m=$by();verify(!isset($m['2025-03'])&&$m['2025-04']['count']===2,'Tháng khác giữ nguyên');
 verify(attendance_photo_storage($a)['purges'][0]['month']==='2025-03','Ghi lịch sử');denied(fn()=>attendance_photo_purge($a,'2025-03'),404,'Không xóa 2 lần');
 throw new RuntimeException('ROLLBACK');
});}catch(RuntimeException $e){if($e->getMessage()!=='ROLLBACK')throw $e;}
echo "PASS $n photo storage checks\n";
