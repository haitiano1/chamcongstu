<?php
// Cài đặt quy định (chủ dự án yêu cầu 09/12/2026): giá trị theo tháng áp dụng, chỉ Admin sửa, tháng đã chốt khóa, Event log / lương dùng số mới.
// Chạy trong giao dịch rồi hoàn tác.
foreach(['bootstrap','telegram','bookings','people-finance','tasks','availability'] as $f)require_once __DIR__.'/../site/nhansu-private/lib/'.$f.'.php';
$a=new App('/var/nhansu-private');$n=0;function verify($v,$message){global $n;if(!$v)throw new RuntimeException('FAIL: '.$message);$n++;}
try{$a->tx(function()use($a){
 $a->run('DELETE FROM {{rule_settings}}');rule_settings_rows(true);
 $admin=$a->one("SELECT * FROM {{users}} WHERE role='admin' AND archived=0 ORDER BY id LIMIT 1");$manager=$a->one("SELECT * FROM {{users}} WHERE role='manager' AND archived=0 LIMIT 1");
 $emp=$a->one("SELECT * FROM {{users}} WHERE role='employee' AND archived=0 AND status!='inactive' ORDER BY id LIMIT 1");
 $call=fn(string $path,array $b=[],string $m='POST')=>rule_settings_routes($a,$path,$b,$m);
 $denied=function(callable $fn,int $status,string $msg){try{$fn();verify(false,$msg);}catch(HttpError $e){verify($e->status===$status,$msg.' ('.$e->getMessage().')');}};
 $month=substr(local_day(now_ms()),0,7);$next=gmdate('Y-m',strtotime($month.'-01T00:00:00Z +1 month'));
 // Mặc định đúng số đã chốt.
 verify(kpi_tiers($month)===[0,20,100,300]&&rule_setting('kpi_fixed_min')===100&&rule_setting('attendance_bonus')===500000&&attendance_target('2027-02')===26&&attendance_target($month)===28,'Mặc định giữ đúng số cũ');
 verify(booking_package_units(999,$month)===2&&booking_package_units(2999,$month)===8&&booking_package_units(123,$month)===0,'Hệ số gói mặc định');
 if($manager){$a->user=$manager;$g=$call('/rule-settings',[],'GET')[1];verify(!$g['can_edit']&&count($g['items'])===count(RULE_SETTINGS),'Quản lý xem được, không sửa');
  $denied(fn()=>$call('/rule-settings',['month_from'=>$month,'values'=>['kpi_tier_1'=>30]]),403,'Quản lý không sửa được');}
 $a->user=$emp;$denied(fn()=>$call('/rule-settings',[],'GET'),403,'Nhân viên không xem cài đặt');
 // Admin đổi từ tháng này: Lỗi 30, luật nặng từ 200, chuyên cần 700k; từ tháng sau Lỗi 40.
 $a->user=$admin;
 $denied(fn()=>$call('/rule-settings',['month_from'=>$month,'values'=>['kpi_tier_1'=>-5]]),400,'Số âm bị chặn');
 $denied(fn()=>$call('/rule-settings',['month_from'=>$month,'values'=>['khong_co'=>1]]),400,'Mục lạ bị chặn');
 $r=$call('/rule-settings',['month_from'=>$month,'values'=>['kpi_tier_1'=>30,'kpi_fixed_min'=>200,'attendance_bonus'=>700000,'kpi_point_vnd'=>1000,'unit_999'=>3],'note'=>'Thử'])[1];
 verify($r['changed']===['kpi_tier_1','kpi_fixed_min','attendance_bonus','unit_999'],'Chỉ lưu mục thật sự đổi');
 $call('/rule-settings',['month_from'=>$next,'values'=>['kpi_tier_1'=>40]]);
 verify(kpi_tiers($month)[1]===30&&kpi_tiers($next)[1]===40&&kpi_tiers('2026-01')[1]===20,'Mỗi tháng dùng mốc gần nhất');
 verify(booking_package_units(999,$month)===3,'Hệ số gói theo cài đặt');
 $day=local_day(now_ms());
 verify(log_points($a,null,['offense'=>1],(int)$emp['id'],$day)===[30,1],'Event log Lỗi dùng số mới');
 $heavy=['id'=>uuid_v4(),'code'=>'ZZ','name'=>'x','points'=>150];
 verify(log_points($a,$heavy,[],(int)$emp['id'],$day)===[30,1],'Luật 150 điểm không còn là luật nặng khi ngưỡng 200: tính theo số lần');
 verify(log_points($a,['id'=>uuid_v4(),'code'=>'ZY','name'=>'y','points'=>250],[],(int)$emp['id'],$day)===[250,null],'Luật 250 vẫn là luật nặng');
 $rows=$a->monthly($month)['rows'];$p=array_values(array_filter($rows,fn($x)=>(int)$x['id']===(int)$emp['id']))[0]??null;
 if($p&&isset($p['attendance_bonus_vnd']))verify($p['attendance_bonus_vnd']===700000,'Phiếu lương: chuyên cần theo số mới');
 $g=$call('/rule-settings',[],'GET')[1];$item=array_values(array_filter($g['items'],fn($i)=>$i['key']==='kpi_tier_1'))[0];
 verify($item['value']===30&&count($item['marks'])===2&&$g['log'][0]['key']==='kpi_tier_1'&&$g['log'][0]['new']===40,'GET trả mốc + lịch sử');
 verify(rule_settings_public()['tiers'][1]===30,'/me rules dùng tháng hiện tại');
 // Xóa mốc tháng sau → quay về mốc tháng này.
 $call('/rule-settings/delete',['key'=>'kpi_tier_1','month_from'=>$next]);verify(kpi_tiers($next)[1]===30,'Xóa mốc');
 // Tháng đã chốt lương thì khóa.
 $a->run('INSERT INTO {{payroll_closures}}(month,closed_by,closed_at,rows_json,commissions_json) VALUES(?,?,?,?,?)',['2026-03',$admin['id'],now_ms(),'[]','[]']);
 $denied(fn()=>$call('/rule-settings',['month_from'=>'2026-03','values'=>['kpi_tier_1'=>50]]),409,'Tháng đã chốt bị khóa');
 // Đi muộn theo cài đặt (từ 12/2026).
 $call('/rule-settings',['month_from'=>'2026-12','values'=>['late_1'=>0,'late_2'=>50]]);
 verify(late_points(1,'2026-12')===0&&late_points(2,'2026-12')===50&&late_points(5,'2026-12')===300&&late_points(2,'2026-11')===20,'Đi muộn theo cài đặt, tháng cũ giữ thang cũ');
 verify(str_contains(late_level(1,'2026-12'),'không trừ điểm'),'Nhãn đi muộn 0 điểm');
 // Đợt 2: chấm công, đăng ký ca.
 verify(checkout_grace_ms()===1800000&&late_grace_ms()===1800000&&checkin_close_ms()===3600000&&rule_setting('ot_open')===1130&&avail_forced('2026-12-12'),'Đợt 2 mặc định giữ số cũ');
 $call('/rule-settings',['month_from'=>$month,'values'=>['checkout_grace_min'=>45,'late_grace_min'=>15,'ot_open'=>1140,'avail_weekend'=>0,'avail_min'=>8]]);
 verify(checkout_grace_ms()===2700000&&late_grace_ms()===900000&&rule_setting('avail_min')===8,'Đợt 2 đổi số');
 verify(!avail_forced($month.'-12')||(int)gmdate('N',strtotime($month.'-12T00:00:00Z'))<6,'Tắt T7/CN bắt buộc');
 $ev=[['id'=>1,'type'=>'in','time'=>day_time($day)+9*3600000,'shift'=>'day_first','work_date'=>$day]];
 verify(attendance_decision($ev,'day_first',day_time($day)+14*3600000+40*60000)['type']==='out','Hạn chấm ra 45 phút: 14:40 vẫn chấm ra được');
 try{attendance_decision($ev,'day_first',day_time($day)+14*3600000+50*60000);verify(false,'14:50 phải quá hạn');}catch(HttpError $e){verify(str_contains($e->getMessage(),'14:45'),'Quá hạn báo 14:45: '.$e->getMessage());}
 try{attendance_decision([],'ot',day_time($day)+18*3600000+55*60000);verify(false,'OT 18:55 phải chặn khi mở 19:00');}catch(HttpError $e){verify(str_contains($e->getMessage(),'19:00'),'Mở OT 19:00');}
 // Đợt 3: danh sách lựa chọn.
 verify(rule_list('booking_makeup')===['nam'=>'Nam','nu'=>'Nữ','toc'=>'Làm Tóc'],'Make up mặc định');
 $items=rule_list_items('booking_makeup');$items[2]['label']='Làm tóc + MK';$items[0]['hidden']=true;$items[]=['key'=>null,'label'=>'Nail','hidden'=>false];
 $call('/rule-settings/list',['list'=>'booking_makeup','items'=>$items]);
 $mk=rule_list('booking_makeup');verify(!isset($mk['nam'])&&$mk['toc']==='Làm tóc + MK'&&in_array('Nail',$mk,true),'Sửa / ẩn / thêm Make up: '.json_encode($mk,JSON_UNESCAPED_UNICODE));
 verify(rule_list('booking_makeup',true)['nam']==='Nam','Mục ẩn vẫn có tên');
 try{$call('/rule-settings/list',['list'=>'log_categories','items'=>[['key'=>'other','label'=>'Khác','hidden'=>false]]]);verify(false,'Xóa mục hệ thống phải bị chặn');}catch(HttpError $e){verify(str_contains($e->getMessage(),'hệ thống'),'Chặn xóa mục hệ thống');}
 verify(isset(rule_settings_public()['lists']['support_categories']['all']['equipment']),'/me có lists');
 throw new RuntimeException('ROLLBACK');
});}catch(RuntimeException $e){if($e->getMessage()!=='ROLLBACK')throw $e;}
rule_settings_rows(true);
echo "PASS $n rule-settings checks: defaults, per-month marks, admin only, closed month, Event log, payroll, late\n";
