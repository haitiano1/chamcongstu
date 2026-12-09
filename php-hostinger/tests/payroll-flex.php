<?php
// Thưởng linh hoạt, mức Lỗi lần đầu, Bảng chấm công của nhân viên (chủ dự án yêu cầu 01/12/2026). Chạy trong giao dịch rồi hoàn tác.
foreach(['bootstrap','telegram','bookings','people-finance','api'] as $f)require_once __DIR__.'/../site/nhansu-private/lib/'.$f.'.php';
$a=new App('/var/nhansu-private');$n=0;function verify($v,$message){global $n;if(!$v)throw new RuntimeException('FAIL: '.$message);$n++;}
function denied(callable $fn,int $status,string $message){try{$fn();}catch(HttpError $e){verify($e->status===$status,$message.' (mã '.$e->status.': '.$e->getMessage().')');return $e->getMessage();}verify(false,$message.' (không bị chặn)');}
try{$a->tx(function()use($a){
 $a->run('DELETE FROM {{telegram_links}}');$a->config['telegram_token']='';$month=substr(local_day(now_ms()),0,7);
 $admin=$a->one("SELECT * FROM {{users}} WHERE role='admin' AND archived=0 ORDER BY id LIMIT 1");
 $make=function(string $key,string $role)use($a){$a->run("INSERT INTO {{users}}(name,email,password,role,employee_code,notes) VALUES(?,?,'x',?,?,'')",['PF '.$key,'pf.'.$key.'@local.test',$role,'PF-'.strtoupper($key)]);return $a->one('SELECT * FROM {{users}} WHERE email=?',['pf.'.$key.'@local.test']);};
 $huy=$make('huy','employee');$m=$make('quanly','manager');
 $as=function(array $u)use($a){$a->user=$u;};$route=fn(string $path,array $b)=>payroll_bonus_routes($a,$path,$b,'POST');
 $row=function()use($a,$month,$huy){$a->user=$a->user;$r=array_values(array_filter($a->monthly($month)['rows'],fn($p)=>(int)$p['id']===(int)$huy['id']))[0];return $r;};

 // Khoản tự tính sửa tay → dùng số sửa, Về tự tính → bỏ.
 $as($m);$before=$row();$autoMeal=$before['bonus_items']['meal'];
 $route('/payroll/line',['month'=>$month,'user_id'=>(int)$huy['id'],'kind'=>'attendance','amount'=>777000,'note'=>'thưởng thêm']);
 $r=$row();verify($r['attendance_bonus']===777000,'Chuyên cần dùng số sửa tay');verify(($r['bonus_overrides']->attendance['auto']??-1)===($before['attendance_bonus']??0),'Giữ số tự tính để đối chiếu');
 verify($r['bonus_total']===$before['bonus_total']-($before['attendance_bonus']??0)+777000,'Tổng thưởng cộng số sửa');
 verify((bool)$a->one("SELECT 1 FROM {{payroll_bonus_entries}} WHERE user_id=? AND kind='attendance'",[$huy['id']]),'Ghi lịch sử sửa');
 $route('/payroll/line',['month'=>$month,'user_id'=>(int)$huy['id'],'kind'=>'tips','amount'=>0,'note'=>'']);verify(($row()['bonus_items']['tips']??-1)===0,'Xóa khoản Tips về 0');
 $route('/payroll/line',['month'=>$month,'user_id'=>(int)$huy['id'],'kind'=>'attendance','amount'=>null]);$r=$row();verify(($r['attendance_bonus']??0)===($before['attendance_bonus']??0)&&!isset($r['bonus_overrides']->attendance),'Về tự tính');
 // Khoản nhập tay sửa tổng, Ăn uống xóa về 0.
 $route('/payroll/line',['month'=>$month,'user_id'=>(int)$huy['id'],'kind'=>'praise','amount'=>120000]);verify($row()['bonus_items']['praise']===120000,'Sửa Nóng/Khen');
 $route('/payroll/line',['month'=>$month,'user_id'=>(int)$huy['id'],'kind'=>'meal','amount'=>0]);verify($row()['bonus_items']['meal']===0,'Xóa Ăn uống về 0 (mặc định '.$autoMeal.')');
 // Khoản tự thêm.
 $route('/payroll/custom',['month'=>$month,'user_id'=>(int)$huy['id'],'name'=>'Thưởng Tết','amount'=>500000,'note'=>'']);
 $r=$row();$c=$r['custom_bonuses'][0]??null;verify($c&&$c['amount']===500000,'Thêm khoản thưởng');$t=$r['bonus_total'];
 $route('/payroll/custom',['month'=>$month,'user_id'=>(int)$huy['id'],'id'=>$c['id'],'name'=>'Thưởng Tết 2027','amount'=>600000]);$r=$row();verify($r['custom_bonuses'][0]['name']==='Thưởng Tết 2027'&&$r['bonus_total']===$t+100000,'Sửa khoản thưởng');
 $route('/payroll/custom/delete',['id'=>$c['id']]);verify(!$row()['custom_bonuses'],'Xóa khoản thưởng');
 denied(fn()=>$route('/payroll/custom',['month'=>$month,'user_id'=>(int)$huy['id'],'name'=>'X','amount'=>1]),400,'Tên quá ngắn');
 denied(fn()=>$route('/payroll/line',['month'=>$month,'user_id'=>(int)$huy['id'],'kind'=>'abc','amount'=>1]),400,'Khoản lạ');
 $as($huy);denied(fn()=>$route('/payroll/line',['month'=>$month,'user_id'=>(int)$huy['id'],'kind'=>'attendance','amount'=>1]),403,'Nhân viên không sửa');
 $as($m);$route('/payroll/custom',['month'=>$month,'user_id'=>(int)$huy['id'],'name'=>'Thưởng doanh số','amount'=>200000]);
 $as($huy);$mine=$a->monthly($month)['rows'][0];verify(($mine['custom_bonuses'][0]['amount']??0)===200000&&!isset($mine['salary']),'Nhân viên thấy khoản tự thêm, không thấy lương');

 // Event log: lần đầu là Lỗi, nhật ký chung không trừ, offense 0 bị chặn.
 verify(log_points($a,null,[],(int)$huy['id'],local_day(now_ms()))===[20,1],'Không chọn gì là Lỗi 20');
 verify(log_points($a,null,['offense'=>2],(int)$huy['id'],local_day(now_ms()))===[100,2],'Cảnh cáo 100');
 verify(log_points($a,null,[],null,local_day(now_ms()))===[0,null],'Nhật ký chung không trừ');
 verify(log_points($a,null,['offense'=>0],(int)$huy['id'],local_day(now_ms()))===[0,0],'Nhắc nhở chọn tay: 0 điểm');
 verify(late_points(1)===20&&late_points(2)===100&&late_points(5)===300,'Đi muộn lần 1 Lỗi 20');verify(late_points(1,'2026-11')===0,'Tháng 11 giữ thang cũ');

 // Bảng chấm công: nhân viên gọi /report chỉ thấy lượt của mình.
 $a->run("INSERT INTO {{events}}(user_id,type,time,distance,accuracy,shift,work_date,source,reason) VALUES(?,'in',?,0,0,'day_first',?,'manual','test')",[$huy['id'],now_ms()-3600000,local_day(now_ms())]);
 $as($huy);[$code,$rep]=management_routes($a,'/report',[],'GET');verify($code===200&&$rep['events']&&!array_filter($rep['events'],fn($e)=>(int)$e['user_id']!==(int)$huy['id']),'Nhân viên chỉ thấy chấm công của mình');
 throw new RuntimeException('rollback');
});}catch(RuntimeException $e){if($e->getMessage()!=='rollback'){echo $e->getMessage(),"\n";exit(1);}}
echo "OK $n kiểm tra\n";
