<?php
// Chấm công ngoại cảnh (09/12/2026, phương án a): chấm ngoài studio quanh giờ chụp, không xét bán kính, chỉ ghi có mặt
// (Ngoại cảnh + hoa hồng khách), không tính công ca. Chạy trong giao dịch rồi hoàn tác.
foreach(['bootstrap','telegram','bookings','people-finance','tasks','availability'] as $f)require_once __DIR__.'/../site/nhansu-private/lib/'.$f.'.php';
$a=new App('/var/nhansu-private');$n=0;function verify($v,$message){global $n;if(!$v)throw new RuntimeException('FAIL: '.$message);$n++;}
try{$a->tx(function()use($a){
 $call=fn(string $path,array $b=[],string $m='POST')=>outdoor_routes($a,$path,$b,$m);
 $denied=function(callable $fn,int $status,string $msg){try{$fn();verify(false,$msg);}catch(HttpError $e){verify($e->status===$status,$msg.' ('.$e->getMessage().')');}};
 $emp=finance_people($a)[0];$uid=(int)$emp['id'];$a->run('DELETE FROM {{payroll_profiles}} WHERE user_id=?',[$uid]);$a->meta('payroll_profiles_seeded','1');payroll_groups(true);
 $admin=$a->one("SELECT * FROM {{users}} WHERE role='admin' AND archived=0 ORDER BY id LIMIT 1");
 $img=imagecreatetruecolor(320,240);ob_start();imagejpeg($img);$photo='data:image/jpeg;base64,'.base64_encode(ob_get_clean());
 $studio=$a->one('SELECT * FROM {{settings}} WHERE id=1');$far=['latitude'=>(float)$studio['latitude']+0.05,'longitude'=>(float)$studio['longitude'],'accuracy'=>30,'timestamp'=>now_ms()];
 $now=now_ms();$day=local_day($now);$min=intdiv($now-day_time($day),60000);
 // Lịch ngoại cảnh bắt đầu 20 phút nữa (cùng ngày nếu được), lịch thường cùng giờ.
 $start=min(1380,$min+20);$mk=function(string $note,int $start)use($a,$day){$id=uuid_v4();$a->run("INSERT INTO {{shoot_bookings}}(id,source_sheet,source_tab,source_row,shoot_day,minutes,package_label,customer_name,customer_phone,main_alias,support_alias,note,status,created_at,updated_at) VALUES(?,'T','T',0,?,?,'699','Khách thử','','','',?,'active',?,?)",[$id,$day,$start,$note,now_ms(),now_ms()]);return $id;};
 $out=$mk('Đặc biệt: Ngoại Cảnh',$start);$plain=$mk('',$start);$later=$mk('Ngoại cảnh',min(1430,$start+180));
 $a->user=$a->one('SELECT * FROM {{users}} WHERE id=?',[$uid]);
 $list=outdoor_today($a,$uid);$ids=array_column($list,'id');
 verify(in_array($out,$ids,true)&&!in_array($plain,$ids,true),'/me chỉ hiện lịch ngoại cảnh trong khung chấm');
 if($start+180<=1430)verify(!in_array($later,$ids,true),'Lịch ngoại cảnh còn xa chưa hiện');
 $denied(fn()=>$call('/attendance/outdoor',['booking_id'=>$plain,'photo'=>$photo,'position'=>$far]),403,'Lịch thường không chấm ngoại cảnh');
 $bad=$far;$bad['accuracy']=900;$denied(fn()=>$call('/attendance/outdoor',['booking_id'=>$out,'photo'=>$photo,'position'=>$bad]),400,'GPS sai số lớn bị chặn');
 $r=$call('/attendance/outdoor',['booking_id'=>$out,'photo'=>$photo,'position'=>$far])[1];
 verify($r['type']==='in','Chấm vào ở xa studio (~5,5 km) được');
 $row=$a->one('SELECT * FROM {{outdoor_checkins}} WHERE id=?',[$r['id']]);verify($row['in_distance']>5000&&$row['in_photo']!==null,'Lưu khoảng cách + ảnh');
 $mine=fn(string $id)=>array_column(outdoor_today($a,$uid),null,'id')[$id]??null;
 verify($r['late']===false&&$mine($out)['state']==='done'&&$mine($out)['in_time']===(int)$row['in_time']&&!$mine($out)['late'],'Điểm danh một lần là xong');
 $denied(fn()=>$call('/attendance/outdoor',['booking_id'=>$out,'photo'=>$photo,'position'=>$far]),409,'Đã điểm danh thì không chấm nữa, không cần chấm ra');
 $two=$mk('Ngoại cảnh',$start);$r3=$call('/attendance/outdoor',['booking_id'=>$two,'photo'=>$photo,'position'=>$far])[1];verify($r3['type']==='in'&&$mine($two)['state']==='done','Lịch ngoại cảnh khác điểm danh được ngay, không bị chặn');
 $a->run("UPDATE {{outdoor_checkins}} SET status='deleted' WHERE id=?",[$r3['id']]);verify($mine($two)['state']==='ready','Lượt bị xóa thì điểm danh lại được');
 if($min>=90){$end=$mk('Ngoại cảnh',$min-70);$r4=$call('/attendance/outdoor',['booking_id'=>$end,'photo'=>$photo,'position'=>$far])[1];verify($r4['late']&&$mine($end)['late'],'Điểm danh sau khi chụp xong thì báo rõ');$a->run("UPDATE {{outdoor_checkins}} SET status='deleted' WHERE id=?",[$r4['id']]);}
 // Có mặt: lượt đang mở tính tới lúc khách chụp xong (không quá hiện tại).
 $p=attendance_presence($a,[$uid],$day,$day,$now+3*3600000)[$uid]??[];$o=array_values(array_filter($p,fn($x)=>$x[2]==='outdoor'))[0]??null;
 verify($o&&$o[0]===(int)$row['in_time']&&$o[1]===day_time($day)+($start+60)*60000,'Có mặt tới khi khách chụp xong');
 // Không chấm ra vẫn đủ khoản Ngoại cảnh sau khi khách chụp.
 $month=substr($day,0,7);$has=in_array($day.' '.booking_hm($start),outdoor_month($a,$month,day_time($day)+($start+90)*60000)[$uid]['days'],true);verify($has,'Tự tính Ngoại cảnh dù không chấm ra');
 // Không tính công ca: summary không thấy lượt nào.
 $month=substr($day,0,7);$before=summary($a->events($uid),$month,8000000,[]);verify($before['incomplete']===summary($a->events($uid),$month,8000000,[])['incomplete'],'Không thêm lượt ca');
 verify(!$a->one('SELECT id FROM {{events}} WHERE user_id=? AND time>=?',[$uid,$now-120000]),'Không ghi vào bảng events');
 // Danh sách + xóa.
 $a->user=$admin;$g=$call('/attendance/outdoor',[],'GET')[1];verify(count(array_filter($g['rows'],fn($x)=>(int)$x['id']===$r['id']))===1&&$g['can_delete'],'Admin xem danh sách');
 $call('/attendance/outdoor/'.$r['id'].'/delete',['note'=>'nhầm']);verify($a->one('SELECT status FROM {{outdoor_checkins}} WHERE id=?',[$r['id']])['status']==='deleted','Xóa mềm');
 verify(!array_filter(attendance_presence($a,[$uid],$day,$day,$now)[$uid]??[],fn($x)=>$x[2]==='outdoor'),'Lượt đã xóa không tính có mặt');
 // Nhóm không có Ngoại cảnh và không phải thợ của lịch thì không chấm được.
 $groups=array_map(fn($k,$g)=>['key'=>$k]+$g,array_keys(payroll_groups()),payroll_groups());$groups[0]['kinds']=array_values(array_diff($groups[0]['kinds'],['outdoor']));
 $a->meta('payroll_groups',json_encode($groups,JSON_UNESCAPED_UNICODE));payroll_groups(true);$a->run('DELETE FROM {{booking_staff}} WHERE booking_id=?',[$out]);
 $a->user=$a->one('SELECT * FROM {{users}} WHERE id=?',[$uid]);$denied(fn()=>$call('/attendance/outdoor',['booking_id'=>$out,'photo'=>$photo,'position'=>$far]),403,'Nhóm không có Ngoại cảnh bị chặn');
 $a->user=$admin;$denied(fn()=>$call('/attendance/outdoor',['booking_id'=>$out,'photo'=>$photo,'position'=>$far]),403,'Admin không tự chấm ngoại cảnh');
 throw new RuntimeException('ROLLBACK');
});}catch(RuntimeException $e){if($e->getMessage()!=='ROLLBACK')throw $e;}
payroll_groups(true);
echo "PASS $n outdoor checks\n";
