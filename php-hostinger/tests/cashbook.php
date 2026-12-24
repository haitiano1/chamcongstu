<?php
// Thu chi (chủ dự án yêu cầu 14/12/2026): tiền khách theo lịch, cọc / make up, khoản thu khác / chi, quyền Nhập thu chi. Chạy trong giao dịch rồi hoàn tác.
foreach(['bootstrap','telegram','bookings','people-finance','tasks','availability','meetings'] as $f)require_once __DIR__.'/../site/nhansu-private/lib/'.$f.'.php';
$a=new App('/var/nhansu-private');$n=0;function verify($v,$message){global $n;if(!$v)throw new RuntimeException('FAIL: '.$message);$n++;}
try{$a->tx(function()use($a){
 $a->meta('booking_deposit_from','2099-01-01'); // cọc bắt buộc thử ở booking-deposit.php
 $a->run('DELETE FROM {{rule_settings}}');rule_settings_rows(true);$a->run("DELETE FROM {{meta}} WHERE `key` IN ('list_cash_in','list_cash_out')");rule_list_items('',true);
 $admin=$a->one("SELECT * FROM {{users}} WHERE role='admin' AND archived=0 ORDER BY id LIMIT 1");
 $staff=$a->one("SELECT * FROM {{users}} WHERE role='employee' AND archived=0 AND status!='inactive' ORDER BY id LIMIT 1");
 $a->run('DELETE FROM {{cashbook_editors}}');
 $call=fn(string $path,array $b=[],string $m='POST')=>cashbook_routes($a,$path,$b,$m);
 $denied=function(callable $fn,int $status,string $msg){try{$fn();verify(false,$msg);}catch(HttpError $e){verify($e->status===$status,$msg.' ('.$e->getMessage().')');}};
 $month='2026-09';$_GET['month']=$month;
 $a->run("DELETE FROM {{shoot_bookings}} WHERE shoot_day>='2026-09-01' AND shoot_day<='2026-09-30'");$a->run("DELETE FROM {{cashbook_entries}} WHERE day LIKE '2026-09%'");
 $add=function(string $day,int $min,string $pkg,string $name,array $x=[])use($a){$id=uuid_v4();$a->run("INSERT INTO {{shoot_bookings}}(id,source_sheet,source_tab,source_row,shoot_day,minutes,package_label,customer_name,customer_phone,main_alias,support_alias,note,deposit_label,surcharge_label,tip_label,payment_label,status,created_at,updated_at) VALUES(?,'test','test',0,?,?,?,?,'','','',?,?,?,?,?,'active',0,0)",[$id,$day,$min,$pkg,$name,$x['note']??'',$x['deposit']??'',$x['surcharge']??'',$x['tip']??'',$x['pay']??'']);return $id;};
 $b1=$add('2026-09-05',600,'399','Khách 1',['surcharge'=>'100','tip'=>'50k','pay'=>'Tiền mặt','note'=>'Make up: Nữ']);
 $b2=$add('2026-09-05',720,'699','Khách 2',['deposit'=>'200','note'=>'Make up: Nam']);
 $t1=$add('2026-09-06',900,'Team 349','Team A',['pay'=>'CK']);$t2=$add('2026-09-06',900,'Team 349','Team A2',['pay'=>'Chuyển khoản']);
 $b4=$add('2026-09-07',600,'','Khách 4');
 $a->run('INSERT INTO {{booking_team_counts}}(booking_id,price,count,updated_by,updated_at) VALUES(?,349,3,?,0)',[$t1,$admin['id']]);
 // Nhân viên chưa có quyền: chặn mọi đường /cashbook.
 $a->user=$staff;verify(cashbook_access($a)===['view'=>false,'enter'=>false],'Nhân viên chưa được cấp quyền');
 $denied(fn()=>$call('/cashbook',[],'GET'),403,'Chưa có quyền xem trang');
 // Admin nhập cọc / make up.
 $a->user=$admin;verify(cashbook_access($a)===['view'=>true,'enter'=>true],'Admin xem và nhập');
 $r=$call('/cashbook/booking',['id'=>$b1,'deposit'=>100000,'makeup'=>150000])[1];verify($r['changed']&&$r['deposit']===100000&&$r['makeup']===150000,'Lưu cọc + make up');
 verify($call('/cashbook/booking',['id'=>$b1,'deposit'=>100000,'makeup'=>150000])[1]['changed']===false,'Không đổi thì không ghi');
 $call('/cashbook/booking',['id'=>$b4,'deposit'=>300000]);
 $denied(fn()=>$call('/cashbook/booking',['id'=>$b1,'deposit'=>-5]),400,'Số âm bị chặn');
 verify((int)$a->scalar("SELECT COUNT(*) FROM {{booking_audit}} WHERE booking_id=? AND action='money'",[$b1])===1,'Ghi nhật ký lịch');
 // Khoản thu / chi.
 $out=$call('/cashbook/entry',['kind'=>'out','day'=>'2026-09-10','category'=>'utility','title'=>'Tiền điện','amount'=>500000,'method'=>'cash','note'=>''])[1]['id'];
 $call('/cashbook/entry',['kind'=>'in','day'=>'2026-09-11','category'=>'product','title'=>'Bán khung ảnh','amount'=>200000,'method'=>'transfer']);
 $denied(fn()=>$call('/cashbook/entry',['kind'=>'out','day'=>'2026-09-10','category'=>'product','title'=>'Sai danh mục','amount'=>1,'method'=>'cash']),400,'Danh mục phải đúng loại');
 $denied(fn()=>$call('/cashbook/entry',['kind'=>'out','day'=>'2099-01-01','category'=>'other','title'=>'Tương lai','amount'=>1,'method'=>'cash']),400,'Ngày chưa tới bị chặn');
 $denied(fn()=>$call('/cashbook/entry',['kind'=>'out','day'=>'2026-09-10','category'=>'other','title'=>'Không tiền','amount'=>0,'method'=>'cash']),400,'Số tiền 0 bị chặn');
 // Tổng tháng.
 $g=$call('/cashbook',[],'GET')[1];$s=$g['summary'];
 verify($s['in']===2795000,'Tổng thu = 549k (make up không tính) + 699k + 1.047k + 300k + thu khác 200k: '.$s['in']);
 verify($s['kinds']===['package'=>2445000,'surcharge'=>100000,'tip'=>50000,'other_in'=>200000],'Theo khoản '.json_encode($s['kinds']));
 verify($s['received']===['cash'=>449000,'transfer'=>1147000,'other'=>0,'deposit'=>700000],'Theo cách nhận '.json_encode($s['received']));
 verify($s['unpaid']===499000&&count($s['unpaid_rows'])===2,'Chưa thu 499k (Khách 2 trừ cọc Sheet); Khách 4 chưa chọn gói, cọc đủ');
 verify($s['received_total']+$s['unpaid']===$s['in'],'Đã nhận + Chưa thu = Tổng thu');
 verify($s['no_package']===1&&$s['shot']===5,'Đếm lịch chưa chọn gói / đã chụp');
 verify($s['out']['total']===500000&&$s['out']['cash']===500000&&$s['out']['by_category'][0]['category']==='utility','Chi theo danh mục');
 $mt=array_column($s['makeup']['by_type'],null,'type');verify($s['makeup']['total']===150000&&$s['makeup']['count']===2&&$s['makeup']['missing']===1&&$mt['Nữ MK']['amount']===150000&&$mt['Nam MK']['missing']===1&&$s['makeup']['paid_out']===0,'Thống kê make up tháng '.json_encode($s['makeup']));
 verify($s['net']===2795000-500000-$s['salary']['total'],'Còn lại = thu − chi − lương');
 $bk=array_column($g['bookings'],null,'id');verify($bk[$t1]['deposit']===100000&&$bk[$t1]['deposit_source']==='default'&&$bk[$t2]['deposit']===0&&$bk[$t2]['deposit_source']==='team'&&$bk[$b1]['deposit_source']==='web','Cọc mặc định 100k, nhóm Team chỉ tính một lần ở lịch đã nhập số người');
 $bk=array_column($g['bookings'],null,'id');verify($bk[$t1]['team_people']===3&&$bk[$t2]['team_people']===0&&$bk[$b2]['deposit_sheet']===true&&$bk[$b1]['makeup_type']==='Nữ MK','Team gộp nhóm, cọc Sheet, loại make up');
 // Cấp quyền Nhập thu chi cho nhân viên.
 save_user_grants($a,(int)$staff['id'],'employee',['cashbook'=>true]);verify((bool)$a->one('SELECT 1 FROM {{cashbook_editors}} WHERE user_id=?',[$staff['id']]),'Admin tick quyền');
 $a->user=$staff;verify(cashbook_access($a)===['view'=>false,'enter'=>true],'Nhân viên được nhập, không xem tổng');
 $g=$call('/cashbook',[],'GET')[1];verify(!isset($g['summary'])&&!$g['view']&&!$g['entries']&&!array_key_exists('total',$g['bookings'][0])&&!array_key_exists('tip',$g['bookings'][0]),'Nhân viên không thấy tổng, tiền lịch, khoản người khác');
 $mine=$call('/cashbook/entry',['kind'=>'out','day'=>'2026-09-12','category'=>'makeup','title'=>'Trả thợ make up','amount'=>120000,'method'=>'cash'])[1]['id'];
 $g=$call('/cashbook',[],'GET')[1];verify(count($g['entries'])===1&&$g['entries'][0]['id']===$mine,'Chỉ thấy khoản mình ghi');
 $denied(fn()=>$call('/cashbook/entry',['id'=>$out,'version'=>1,'kind'=>'out','day'=>'2026-09-10','category'=>'utility','title'=>'Sửa','amount'=>1,'method'=>'cash']),403,'Không sửa khoản người khác');
 $denied(fn()=>$call('/cashbook/entry/delete',['id'=>$out,'version'=>1]),403,'Không xóa khoản người khác');
 $call('/cashbook/entry',['id'=>$mine,'version'=>1,'kind'=>'out','day'=>'2026-09-12','category'=>'makeup','title'=>'Trả thợ make up chị A','amount'=>150000,'method'=>'transfer']);
 $denied(fn()=>$call('/cashbook/entry',['id'=>$mine,'version'=>1,'kind'=>'out','day'=>'2026-09-12','category'=>'makeup','title'=>'Cũ','amount'=>1,'method'=>'cash']),409,'Bản cũ bị chặn');
 $denied(fn()=>$call('/cashbook/booking',['id'=>$b4,'makeup'=>100000]),409,'Lịch Ko MK (theo Sheet) không nhận tiền make up');verify($call('/cashbook/booking',['id'=>$b4,'deposit'=>50000,'makeup'=>null])[1]['changed'],'Lịch Ko MK vẫn nhập cọc');$r=$call('/cashbook/booking',['id'=>$b4,'deposit'=>null])[1];verify($r['deposit']===100000&&$r['deposit_source']==='default','Xóa cọc web thì về cọc mặc định');$r=$call('/cashbook/booking',['id'=>$b4,'deposit'=>0])[1];verify($r['changed']&&$r['deposit']===0&&$r['deposit_source']==='web','Nhập 0 = khách không cọc');
 $r=$call('/cashbook/booking',['id'=>$b2,'makeup'=>100000])[1];verify($r['makeup']===100000&&$r['deposit']===200000&&$r['deposit_sheet'],'Nhân viên nhập make up, cọc vẫn lấy Sheet');
 $call('/cashbook/entry/delete',['id'=>$mine,'version'=>2,'note'=>'nhập nhầm']);verify($a->scalar('SELECT status FROM {{cashbook_entries}} WHERE id=?',[$mine])==='deleted','Xóa mềm');
 verify((int)$a->scalar('SELECT COUNT(*) FROM {{cashbook_audit}} WHERE entry_id=?',[$mine])===3,'Nhật ký tạo / sửa / xóa');
 // Popup lịch: người được nhập thấy tiền cọc / make up, người khác không.
 $rows=booking_routes($a,'/bookings',[],'GET')[1]['rows'];$hit=array_values(array_filter($rows,fn($x)=>$x['id']===$b2));verify($hit&&$hit[0]['money']['makeup']===100000,'Popup lịch có tiền cọc / make up');
 save_user_grants($a,(int)$staff['id'],'employee',['cashbook'=>false]);
 $rows=booking_routes($a,'/bookings',[],'GET')[1]['rows'];verify(!array_filter($rows,fn($x)=>isset($x['money'])),'Bỏ quyền thì không thấy');
 $denied(fn()=>$call('/cashbook',[],'GET'),403,'Bỏ quyền thì chặn');
 // Lên lịch chụp (không có Nhập thu chi): chỉ nhập tiền make up; thiếu tiền make up của lịch hôm nay đã chụp thì khóa chấm ra ca 2.
 $today=local_day(now_ms());$tm=$add($today,30,'699','Khách MK hôm nay',['note'=>'Make up: Nữ','pay'=>'Tiền mặt']);$tn=$add($today,90,'399','Khách không MK',['pay'=>'Tiền mặt']);
 $a->run('DELETE FROM {{booking_creators}} WHERE user_id=?',[$staff['id']]);$a->run('INSERT INTO {{booking_creators}}(user_id,granted_by,granted_at) VALUES(?,?,0)',[$staff['id'],$admin['id']]);
 $a->user=$staff;verify(cashbook_makeup_enter($a)&&!cashbook_can_enter($a),'Lên lịch chụp: nhập cọc / make up ở popup lịch, không vào trang Thu chi');
 $denied(fn()=>$call('/cashbook',[],'GET'),403,'Không mở trang Thu chi');$r=$call('/cashbook/booking',['id'=>$tm,'deposit'=>200000])[1];verify($r['changed']&&$r['deposit']===200000&&$r['deposit_source']==='web','Lên lịch chụp sửa được cọc');$denied(fn()=>$call('/cashbook/entry',['kind'=>'out','day'=>$today,'category'=>'other','title'=>'Thử','amount'=>1000,'method'=>'cash']),403,'Không ghi khoản thu / chi');
 if(intdiv(now_ms()-day_time($today),60000)>=150){
  $miss=array_column(booking_checkout_missing($a,$today),'missing','id');verify(($miss[$tm]??[])===['makeup','received']&&($miss[$tn]??[])===['received'],'Thiếu tiền make up / thực nhận thì vào danh sách khóa '.json_encode($miss[$tm]??null));
  $_GET['month']=substr($today,0,7);$rows=booking_routes($a,'/bookings',[],'GET')[1]['rows'];$_GET['month']=$month;$hit=array_values(array_filter($rows,fn($x)=>$x['id']===$tm));verify($hit&&!empty($hit[0]['makeup_due'])&&!empty($hit[0]['received_due'])&&$hit[0]['money']['deposit']===200000,'Thẻ lịch nhắc chưa nhập MK, popup có cọc');
  $call('/cashbook/booking',['id'=>$tm,'makeup'=>150000]);verify((array_column(booking_checkout_missing($a,$today),'missing','id')[$tm]??[])===['received'],'Còn thiếu thực nhận');
  $denied(fn()=>booking_payment_block_checkout($a,['type'=>'out','shift'=>'day_second']),409,'Khóa chấm ra Ca 2');
  $call('/cashbook/booking',['id'=>$tm,'received'=>699000,'expected'=>699000]);$call('/cashbook/booking',['id'=>$tn,'received'=>500000,'expected'=>399000,'note'=>'Khách chọn 2 gói Pre']);verify(!array_intersect([$tm,$tn],array_column(booking_checkout_missing($a,$today),'id')),'Xác nhận đúng hoặc số khác đều hết khóa');verify(!isset(array_column(booking_checkout_missing($a,$today),'missing','id')[$tm]),'Nhập tiền make up xong thì hết khóa');
 }
 // Quản lý xem tổng; đổi role thì bỏ quyền riêng.
 $mgr=$a->one("SELECT * FROM {{users}} WHERE role='manager' AND archived=0 LIMIT 1");if($mgr){$a->user=$mgr;verify(cashbook_access($a)['view'],'Quản lý xem tổng');}
 verify(isset(RULE_LISTS['cash_in'],RULE_LISTS['cash_out'])&&rule_list('cash_out')['utility']==='Điện, nước, internet','Danh mục nằm trong Cài đặt quy định');
 throw new RuntimeException('rollback');
});}catch(RuntimeException $e){if($e->getMessage()!=='rollback')throw $e;}
echo "OK $n checks\n";
