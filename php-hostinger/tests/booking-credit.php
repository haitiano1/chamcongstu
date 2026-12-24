<?php
// Bỏ hoa hồng từng khách, Off ngang, tới trễ (chủ dự án yêu cầu 24/12/2026). Chạy trong giao dịch rồi hoàn tác.
foreach(['bootstrap','telegram','bookings','people-finance','tasks'] as $f)require_once __DIR__.'/../site/nhansu-private/lib/'.$f.'.php';
$a=new App('/var/nhansu-private');$n=0;function verify($v,$m){global $n;if(!$v)throw new RuntimeException('FAIL: '.$m);$n++;}
function denied(callable $fn,string $want,string $m){try{$fn();}catch(HttpError $e){verify(str_contains($e->getMessage(),$want),$m.' ('.$e->getMessage().')');return;}verify(false,$m.' (không bị chặn)');}
try{$a->tx(function()use($a){
 $a->user=$a->one("SELECT * FROM {{users}} WHERE role='admin' AND archived=0 ORDER BY id LIMIT 1");$day='2026-11-10';$month='2026-11';$now=day_time('2026-11-30',23);
 $a->run('UPDATE {{payroll_closures}} SET reopened_at=1 WHERE month=?',[$month]);$a->run('DELETE FROM {{rule_settings}} WHERE skey LIKE ?',['credit_%']);rule_settings_rows(true);$a->run('DELETE FROM {{booking_rates}}');$a->meta('booking_rates_seeded','1');$a->meta('booking_rate_ot_seeded','1');
 $a->run("UPDATE {{shoot_bookings}} SET status='deleted' WHERE shoot_day LIKE '2026-11%'");$a->run("DELETE FROM {{credit_breaks}}");
 $a->run("INSERT INTO {{users}}(name,email,password,role,employee_code,notes) VALUES('Test Credit','credit@local.test','x','employee','TCR','')");$u=(int)$a->db->lastInsertId();
 $a->run('INSERT INTO {{booking_rates}} VALUES(?,10000,?,1)',[$u,$a->user['id']]);
 $add=function(int $min,string $pkg='699',string $name='Khách')use($a,$day,$u){$id=uuid_v4();$a->run("INSERT INTO {{shoot_bookings}}(id,source_sheet,source_tab,source_row,shoot_day,minutes,package_label,customer_name,customer_phone,main_alias,support_alias,note,status,created_at,updated_at) VALUES(?,'T','credit',2,?,?,?,?,'','','','','active',1,1)",[$id,$day,$min,$pkg,$name]);$a->run("INSERT INTO {{booking_staff}} VALUES(?,?,'main')",[$id,$u]);return $id;};
 $ev=fn(string $type,string $shift,int $min)=>$a->run("INSERT INTO {{events}}(user_id,type,time,shift,work_date,source,reason) VALUES(?,?,?,?,?,'manual','')",[$u,$type,day_time($day)+$min*60000,$shift,$day]);
 $b9=$add(540);$b12=$add(720,'999','Lan');$b16=$add(960);$ot=$add(1170);$out=$add(780,'699','Ngoại cảnh Hồ');$t1=$add(840,'Team 349');$t2=$add(840,'Team 349');$a->run('INSERT INTO {{booking_team_counts}}(booking_id,price,count,updated_by,updated_at) VALUES(?,349,5,?,1)',[$t2,$a->user['id']]);
 $ev('in','day_first',571);$ev('out','day_first',840);$ev('in','day_second',840);$ev('out','day_second',1140);$ev('in','ot',1140);$ev('out','ot',1260);
 $calc=fn()=>booking_month_commissions($a,$month,$now)[$u];$why=fn()=>array_column($calc()['excluded'],'why');
 $a->meta('credit_late_from','2026-12-24');$c=$calc();verify($c['units']===10&&$c['ot']['customers']===1&&!$c['excluded'],'Trước ngày cài: tới trễ vẫn tính '.json_encode([$c['units'],$c['ot']['customers'],$c['excluded']]));
 $a->meta('credit_late_from','2026-11-01');$c=$calc();verify($c['units']===9&&$why()===['late']&&str_contains($c['excluded'][0]['text'],'31 phút'),'Trễ 31 phút: loại khách 9:00');
 $a->run('UPDATE {{events}} SET time=? WHERE user_id=? AND type=? AND shift=?',[day_time($day)+570*60000+59000,$u,'in','day_first']);verify($calc()['units']===10,'9:30:59 vẫn tính');
 $a->run('UPDATE {{events}} SET time=? WHERE user_id=? AND type=? AND shift=?',[day_time($day)+571*60000,$u,'in','day_first']);
 $set=fn($id,$on,$note='')=>booking_routes($a,'/bookings/credit',['id'=>$id,'users'=>[(string)$u=>$on],'note'=>$note],'POST')[1];
 $r=$set($b9,true);verify($r['changed']===1&&$calc()['units']===10,'Tick lại khách tới trễ');$set($b9,false);verify($why()===['late']&&!$a->one('SELECT 1 FROM {{booking_credits}} WHERE booking_id=?',[$b9]),'Bỏ tick lại về tự tính');
 $set($b12,false,'Đi ăn');$c=$calc();verify($c['units']===7&&$why()===['late','off'],'Bỏ tick Couple 999: '.json_encode($c));$set($b12,true);verify($calc()['units']===9,'Tick lại');
 $set($t1,false);verify($calc()['units']===4,'Bỏ tick Team áp cả nhóm cùng giờ');$set($t2,true);verify($calc()['units']===9,'Tick lại Team');
 denied(fn()=>$set($ot,false),'Khách OT chưa bật','OT mặc định khóa');denied(fn()=>$set($out,false),'ngoại cảnh chưa bật','Ngoại cảnh mặc định khóa');
 $br=['user_id'=>$u,'day'=>$day,'from'=>720,'to'=>800,'note'=>'Ăn trưa'];$p=booking_routes($a,'/bookings/breaks/preview',$br,'POST')[1]['rows'];verify(array_column($p,'lock')===[null,'outdoor'],'Xem trước off ngang '.json_encode($p));
 booking_routes($a,'/bookings/breaks',$br,'POST');verify($calc()['units']===7&&$why()===['late','break'],'Off ngang 12:00–13:20, ngoại cảnh giữ');denied(fn()=>booking_routes($a,'/bookings/breaks',$br,'POST'),'trùng','Trùng khoảng');
 $new=$add(750);verify($calc()['units']===7,'Khách thêm sau trong giờ off cũng không tính');$set($new,true);verify($calc()['units']===8,'Tick lại một khách trong giờ off');
 $_GET=['month'=>$month];$rows=booking_routes($a,'/bookings/breaks',[],'GET')[1]['rows'];booking_routes($a,'/bookings/breaks/delete',['id'=>(int)$rows[0]['id']],'POST');verify($calc()['units']===10,'Xóa khoảng off thì tính lại');
 foreach(['credit_ot','credit_outdoor'] as $k)$a->run('INSERT INTO {{rule_settings}} VALUES(?,?,1,?,1)',[$k,$month,$a->user['id']]);rule_settings_rows(true);
 $GLOBALS['toggle']=rule_setting('credit_ot',$month);verify($GLOBALS['toggle']===1,'Bật công tắc');
 $set($ot,false);verify($calc()['ot']['customers']===0&&count($calc()['ot']['excluded'])===1&&$calc()['units']===10,'Bật rồi bỏ được khách OT, không rơi sang hoa hồng thường');
 verify(outdoor_month($a,$month,$now)[$u]['count']===1,'Ngoại cảnh đang tính');$set($out,false);verify(outdoor_month($a,$month,$now)[$u]['count']===0&&$calc()['units']===9,'Bỏ ngoại cảnh: mất cả hai khoản');
 $row=array_values(array_filter(payroll_apply($a,$month,$a->summaries($month)),fn($p)=>(int)$p['id']===$u))[0];verify(count($row['booking_excluded'])===3&&count($row['outdoor_excluded'])===1&&$row['days']===1&&(float)$row['workdays']===1.0,'Phiếu lương có danh sách, công giữ nguyên '.json_encode([$row['booking_excluded'],$row['workdays']]));
 verify(isset(visible_summary(['role'=>'employee'],$row)['booking_excluded']),'Nhân viên thấy lý do');
 $_GET=['date'=>$day];$list=array_column(booking_routes($a,'/bookings',[],'GET')[1]['rows'],null,'id');verify($list[$b9]['credits'][0]['counted']===false&&$list[$b16]['credits'][0]['counted']===true,'Popup trả credits');
 // Off ngang theo ca: chọn ca, tick khách không chụp
 $_GET=['user'=>(string)$u,'day'=>$day];$get=fn()=>array_column(booking_routes($a,'/bookings/breaks/day',[],'GET')[1]['rows'],null,'id');$g=$get();
 verify($g[$b12]['shift']==='day_first'&&$g[$b16]['shift']==='day_second'&&$g[$ot]['shift']==='ot'&&count(array_filter($g,fn($r)=>$r['time']==='14:00'))===1&&!$g[$b9]['counted'],'Khách chia theo ca, Team một dòng');
 $save=fn($x)=>booking_routes($a,'/bookings/breaks/shift',$x+['user_id'=>$u,'day'=>$day,'shift'=>'day_first','note'=>''],'POST')[1];$was=$calc()['units'];
 $save(['off'=>[$b12=>true],'note'=>'đi ăn']);verify($calc()['units']===$was-2&&str_contains($get()[$b12]['text'],'Off ngang Ca 1 · đi ăn'),'Tick khách: mất hoa hồng, ghi lý do');
 $_GET=['month'=>$month];verify(in_array('Lan',array_column(booking_routes($a,'/bookings/breaks',[],'GET')[1]['marks'],'customer_name'),true),'Hiện ở Đã ghi trong tháng');$_GET=['user'=>(string)$u,'day'=>$day];
 $save(['off'=>[$b12=>false]]);verify($calc()['units']===$was&&!$a->one('SELECT 1 FROM {{booking_credits}} WHERE booking_id=?',[$b12]),'Bỏ tick: tính lại');
 denied(fn()=>$save(['off'=>[$b16=>true]]),'thay đổi','Khách khác ca');denied(fn()=>$save([]),'Chưa chọn','Không có gì để lưu');denied(fn()=>$save(['cut'=>true]),'lý do','Cắt công cần lý do');
 $save(['cut'=>true,'note'=>'Bỏ khách cuối']);verify(booking_routes($a,'/bookings/breaks/day',[],'GET')[1]['cuts']===['day_first']&&$calc()['units']===$was,'Chỉ cắt công, hoa hồng giữ');$save(['cut'=>false]);verify(booking_routes($a,'/bookings/breaks/day',[],'GET')[1]['cuts']===[],'Tính công lại');
 $admin=$a->user;$a->user=['id'=>$u,'role'=>'employee']+$admin;denied(fn()=>$set($b12,true),'quyền','Nhân viên không sửa được');verify(!isset(array_column(booking_routes($a,'/bookings',[],'GET')[1]['rows'],null,'id')[$b9]['credits']),'Nhân viên không thấy ô tick');
 throw new RuntimeException('ROLLBACK');
});}catch(RuntimeException $e){if($e->getMessage()!=='ROLLBACK')throw $e;}
echo "PASS $n booking credit checks\n";
