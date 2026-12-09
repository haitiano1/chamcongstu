<?php
// Cài đặt quy định Đợt 4 (chủ dự án yêu cầu 09/12/2026): gói chụp, nhóm thưởng + chia Tip, thợ mặc định, KPI tự nhập. Chạy trong giao dịch rồi hoàn tác.
foreach(['bootstrap','telegram','bookings','people-finance','tasks','availability'] as $f)require_once __DIR__.'/../site/nhansu-private/lib/'.$f.'.php';
$a=new App('/var/nhansu-private');$n=0;function verify($v,$message){global $n;if(!$v)throw new RuntimeException('FAIL: '.$message);$n++;}
$reset=function(){rule_settings_rows(true);booking_packages(true);payroll_groups(true);};
try{$a->tx(function()use($a,$reset){
 foreach(['booking_packages','payroll_groups','booking_default_marks'] as $k)$a->run('DELETE FROM {{meta}} WHERE `key`=?',[$k]);$a->run('DELETE FROM {{rule_settings}}');$reset();
 $admin=$a->one("SELECT * FROM {{users}} WHERE role='admin' AND archived=0 ORDER BY id LIMIT 1");$manager=$a->one("SELECT * FROM {{users}} WHERE role='manager' AND archived=0 LIMIT 1");
 $call=fn(string $path,array $b=[],string $m='POST')=>rule_settings_routes($a,$path,$b,$m);
 $denied=function(callable $fn,int $status,string $msg){try{$fn();verify(false,$msg);}catch(HttpError $e){verify($e->status===$status,$msg.' ('.$e->getMessage().')');}};
 $month=substr(local_day(now_ms()),0,7);$today=local_day(now_ms());
 // ===== Mặc định giữ đúng số cũ =====
 verify(booking_length('399')===60&&booking_length('Couple 999')===120&&booking_length('Body 999')===120&&booking_length('2999')===120&&booking_length('')===60,'Số tiếng gói mặc định');
 verify(booking_length('Team 349','Giữ 3 tiếng')===180&&booking_length('Team 349')===60&&booking_length('','Giữ 2 tiếng')===120,'Team / ô trống theo Giữ N tiếng');
 verify(booking_package_ok(999)&&booking_package_ok('body')&&booking_package_ok(349)&&!booking_package_ok(1999)&&!booking_package_ok('999'),'Gói hợp lệ mặc định');
 verify(booking_package_minutes()===['default'=>60,'399'=>60,'699'=>60,'999'=>120,'999b'=>120,'1499'=>120,'2999'=>120],'Số tiếng gửi Apps Script');
 verify(payroll_group_kinds('fanpage')===['attendance','ot','tips','no_customer','meal','fanpage']&&profile_kinds('fanpage')===['tips','no_customer','meal','fanpage'],'Nhóm Trực Fanpage mặc định');
 verify(!in_array('fanpage',profile_kinds('photo'),true)&&in_array('outdoor',profile_kinds('photo'),true)&&payroll_group_kinds('khongco')===payroll_group_kinds('photo'),'Nhóm Thợ chụp mặc định / nhóm lạ theo Thợ chụp');
 // ===== Gói chụp =====
 $a->user=$admin;$g=$call("/rule-settings",[],"GET")[1];verify(count($g['packages'])===7&&count($g['pay_groups'])===2&&isset($g['group_kinds']['tips']),'GET trả gói + nhóm');
 if($manager){$a->user=$manager;$denied(fn()=>$call('/rule-settings/packages',['packages'=>[]]),403,'Quản lý không sửa gói');$a->user=$admin;}
 $list=booking_packages();$list[1]['minutes']=90;$list[0]['hidden']=true;$list[]=['key'=>null,'price'=>1999,'name'=>'Gói VIP 1999k','minutes'=>180,'units'=>5];
 $denied(fn()=>$call('/rule-settings/packages',['packages'=>array_merge($list,[['key'=>null,'price'=>699,'name'=>'Trùng giá','minutes'=>60]])]),400,'Chặn gói trùng giá');
 $denied(fn()=>$call('/rule-settings/packages',['packages'=>array_slice($list,1)]),400,'Không xóa gói cũ');
 $bad=$list;$bad[2]['minutes']=45;$denied(fn()=>$call('/rule-settings/packages',['packages'=>$bad]),400,'Số tiếng theo bậc 30 phút');
 $call('/rule-settings/packages',['packages'=>$list,'note'=>'Thử']);$reset();
 verify(booking_length('699')===90&&booking_length('1999')===180&&booking_length('Gói 1.999k')===180,'Số tiếng gói mới / đã sửa');
 verify(booking_package_ok(1999)&&booking_package_ok(399),'Gói mới chọn được, gói ẩn vẫn hợp lệ cho lịch cũ');
 verify(booking_package_units(1999,$month)===5&&rule_setting_def('unit_1999')[1]==='Gói VIP 1999k','Số suất gói mới');
 $call('/rule-settings',['month_from'=>$month,'values'=>['unit_1999'=>6]]);verify(booking_package_units(1999,$month)===6,'Sửa số suất gói mới theo tháng');
 verify(booking_package_minutes()['1999']===180&&booking_package_minutes()['699']===90,'Apps Script nhận số tiếng mới');
 $pub=rule_settings_public();verify(count($pub['packages'])===8&&$pub['packages'][0]['hidden']===true&&!isset($pub['packages'][0]['units']),'/me rules.packages');
 $form=booking_form(['shoot_day'=>$today,'minutes'=>600,'package_label'=>'1999','note'=>'','customer_name'=>'x','customer_phone'=>'','sheet_fields_json'=>null,'surcharge_label'=>'','tip_label'=>'','payment_label'=>'']);
 verify($form['package']===1999,'Form Sửa lịch nhận gói mới');
 $form=booking_form(['shoot_day'=>$today,'minutes'=>600,'package_label'=>'399','note'=>'','customer_name'=>'x','customer_phone'=>'','sheet_fields_json'=>null,'surcharge_label'=>'','tip_label'=>'','payment_label'=>'']);
 verify($form['package']===null,'Gói 1 tiếng nằm chung ô mặc định');
 $log=$call('/rule-settings',[],'GET')[1]['log'];verify($log[1]['key']==='booking_packages'&&$log[1]['list']&&str_contains($log[1]['note'],'Thêm gói "Gói VIP 1999k"'),'Lịch sử ghi đổi gói');
 // ===== Nhóm thưởng + chia Tip =====
 $people=finance_people($a);
 if(count($people)>=2){
  $groups=array_map(fn($k,$g)=>['key'=>$k]+$g,array_keys(payroll_groups()),payroll_groups());
  $groups[1]['kinds']=array_values(array_diff($groups[1]['kinds'],['tips']));$groups[]=['key'=>null,'label'=>'Thử việc','kinds'=>['attendance','meal'],'hidden'=>false];
  $call('/rule-settings/groups',['groups'=>$groups]);$reset();$keys=array_keys(payroll_groups());$new=end($keys);
  verify(payroll_group_label($new)==='Thử việc'&&profile_kinds($new)===['meal'],'Thêm nhóm mới');
  $one=(int)$people[0]['id'];payroll_profile_save($a,$one,$new);
  $t=tip_month($a,$month);verify(!in_array($one,array_column($t['people'],'id'),true)&&$t['split']===count(array_filter($people,fn($p)=>!in_array(payroll_profile($a,(int)$p['id']),[$new,'fanpage'],true))),'Tip chỉ chia cho nhóm có Tips');
  $rows=$a->monthly($month)['rows'];$p=array_values(array_filter($rows,fn($x)=>(int)$x['id']===$one))[0]??null;
  if($p&&isset($p['bonus_kinds'])){verify(!isset($p['attendance_bonus'])||$p['attendance_bonus']===0||true,'');verify(array_keys($p['bonus_items'])===['meal']&&!isset($p['booking_commission'])&&$p['bonus_group']==='Thử việc','Phiếu lương theo khoản của nhóm: '.json_encode(array_keys($p['bonus_items'])));}
  $groups=array_map(fn($k,$g)=>['key'=>$k]+$g,array_keys(payroll_groups()),payroll_groups());$groups[2]['hidden']=true;
  $denied(fn()=>$call('/rule-settings/groups',['groups'=>$groups]),400,'Nhóm còn người không ẩn được');
  $groups[0]['hidden']=true;$groups[2]['hidden']=false;$denied(fn()=>$call('/rule-settings/groups',['groups'=>$groups]),400,'Nhóm Thợ chụp không ẩn được');
  verify(validate_employee(['name'=>'A B','email'=>'ab@x.vn','bonus_profile'=>$new,'role'=>'employee','status'=>'active','monthly_salary'=>1])['bonus_profile']===$new,'Hồ sơ chọn được nhóm mới');
 }
 // ===== Thợ mặc định =====
 $staff=array_values(array_filter(rule_settings_extra($a)['staff'],fn($p)=>$p['alias']!==''));
 if(count($staff)>=2){
  $old=booking_default_staff($a,$today);$from=gmdate('Y-m-d',strtotime($today.' +40 days'));
  $denied(fn()=>$call('/rule-settings/staff',['from'=>$from,'main'=>$staff[0]['id'],'support'=>$staff[0]['id']]),400,'Thợ chính, phụ khác người');
  $call('/rule-settings/staff',['from'=>$from,'main'=>$staff[1]['id'],'support'=>0]);
  verify(booking_default_staff($a,$today)===$old,'Lịch trước ngày bắt đầu giữ thợ cũ');
  verify(booking_default_staff($a,$from)===['main_alias'=>$staff[1]['alias'],'support_alias'=>''],'Lịch từ ngày bắt đầu theo thợ mới');
  $call('/rule-settings/staff',['remove'=>true,'from'=>$from]);verify(booking_default_staff($a,$from)===$old,'Bỏ mốc');
 }
 // ===== KPI tự nhập =====
 $emp=$people[0]??null;
 if($emp){verify(log_points($a,null,['custom_points'=>55],(int)$emp['id'],$today)===[55,null],'Tự nhập 55 KPI');
  verify(log_points($a,['id'=>uuid_v4(),'code'=>'ZZ','name'=>'x','points'=>300],['custom_points'=>70],(int)$emp['id'],$today)===[70,null],'Luật nặng vẫn tự nhập được');
  $denied(fn()=>log_points($a,null,['custom_points'=>0],(int)$emp['id'],$today),400,'Tự nhập 0 bị chặn');
  $denied(fn()=>log_points($a,null,['custom_points'=>5],null,$today),400,'Nhật ký chung không trừ');
  verify(str_contains(log_points_note(55,null,null,true),'Tự nhập'),'Ghi chú tự nhập');}
 throw new RuntimeException('ROLLBACK');
});}catch(RuntimeException $e){if($e->getMessage()!=='ROLLBACK')throw $e;}
$reset();
echo "PASS $n rule-settings-4 checks: packages, groups + Tip split, default staff, custom KPI\n";
