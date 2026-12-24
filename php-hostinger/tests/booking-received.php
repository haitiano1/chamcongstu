<?php
// Số tiền thực nhận từng lịch (chủ dự án yêu cầu 20/12/2026). Chạy trong giao dịch rồi hoàn tác.
foreach(['bootstrap','telegram','bookings','people-finance','tasks'] as $f)require_once __DIR__.'/../site/nhansu-private/lib/'.$f.'.php';
$a=new App('/var/nhansu-private');$n=0;function verify($v,$message){global $n;if(!$v)throw new RuntimeException('FAIL: '.$message);$n++;}
function denied(callable $fn,string $want,string $message){try{$fn();}catch(HttpError $e){verify(str_contains($e->getMessage(),$want),$message.' ('.$e->getMessage().')');return;}verify(false,$message.' (không bị chặn)');}
try{$a->tx(function()use($a){
 $admin=$a->one("SELECT * FROM {{users}} WHERE role='admin' AND archived=0 ORDER BY id LIMIT 1");$a->user=$admin;$day='2025-03-05';
 $a->run("UPDATE {{shoot_bookings}} SET status='deleted' WHERE shoot_day=?",[$day]);
 $add=function(int $min,string $pkg,string $sur='',?string $d=null)use($a,$day){$id=uuid_v4();$a->run("INSERT INTO {{shoot_bookings}}(id,source_sheet,source_tab,source_row,shoot_day,minutes,package_label,customer_name,customer_phone,main_alias,support_alias,note,surcharge_label,payment_label,status,created_at,updated_at) VALUES(?,'T','recv',2,?,?,?,'Khách','','HUY','CƯỜNG','',?,'Tiền mặt','active',?,?)",[$id,$d??$day,$min,$pkg,$sur,now_ms(),now_ms()]);return $id;};
 $b=$add(600,'699');$s=$add(660,'399','100');$none=$add(720,'');$t=$add(780,'349');$t2=$add(780,'349');$up=$add(600,'699','','2099-01-01');
 $post=fn(array $x)=>cashbook_routes($a,'/cashbook/booking',$x+(isset($x['received'])?['note'=>'Khách chọn 2 gói Pre']:[]),'POST')[1];
 $row=function(string $id)use($a,$day){$_GET=['date'=>$day];return array_column(booking_routes($a,'/bookings',[],'GET')[1]['rows'],null,'id')[$id];};
 $cb=fn(string $id)=>array_column(cashbook_bookings($a,'2025-03-05','2025-03-05',now_ms()),null,'id')[$id];
 $v=$row($b)['money']['recv'];verify($v['state']==='ok'&&$v['shot']&&$v['list']===699000&&!$v['confirmed'],'Chưa xác nhận');verify(!isset($row($b)['received']),'Thẻ ghi như cũ');
 $r=$post(['id'=>$b,'received'=>699000,'expected'=>699000]);verify($r['recv']['confirmed']&&!$r['recv']['custom']&&!isset($row($b)['received']),'Đúng 699 thì thẻ như cũ');
 $r=$post(['id'=>$b,'received'=>900000,'expected'=>699000]);verify($r['recv']['custom']&&$row($b)['received']===900000,'Thực nhận 900 hiện trên thẻ');
 denied(fn()=>$post(['id'=>$b,'received'=>950000,'expected'=>699000,'note'=>' ']),'Ghi lý do','Thiếu lý do bị chặn');
 verify($row($b)['received_note']==='Khách chọn 2 gói Pre'&&$r['recv']['note']==='Khách chọn 2 gói Pre','Lưu lý do');$post(['id'=>$b,'received'=>900000,'note'=>'Đổi lý do']);verify($row($b)['received_note']==='Đổi lý do','Sửa riêng lý do');$post(['id'=>$b,'received'=>900000]);
 verify($cb($b)['package']===900000&&$cb($b)['total']===900000,'Thu chi theo thực nhận');
 $r=$post(['id'=>$b,'makeup'=>null,'deposit'=>200000]);verify($r['recv']['amount']===900000&&$r['deposit']===200000,'Sửa cọc không mất thực nhận');
 $r=$post(['id'=>$b,'deposit'=>null]);verify((int)$a->scalar('SELECT received FROM {{booking_money}} WHERE booking_id=?',[$b])===900000,'Bỏ cọc vẫn giữ thực nhận');
 verify($post(['id'=>$b,'received'=>900000,'expected'=>699000])['changed']===false,'Lưu lại không đổi');
 denied(fn()=>$post(['id'=>$b,'received'=>50000,'expected'=>699000]),'đã gồm cọc','Nhỏ hơn cọc bị chặn');
 denied(fn()=>$post(['id'=>$b,'received'=>900000,'expected'=>399000]),'vừa đổi','Gói đổi thì bắt xác nhận lại');
 denied(fn()=>$post(['id'=>$b,'received'=>-1]),'không hợp lệ','Số âm');
 $a->run("UPDATE {{shoot_bookings}} SET package_label='Couple 999' WHERE id=?",[$b]);verify($row($b)['received']===900000,'Đổi gói giữ số nhập tay');
 [$lines,$total]=task_cash_lines($a,$day);verify(str_contains(implode($lines),'(thực nhận: Khách chọn 2 gói Pre) = 900.000đ')&&$total===900000+499000+698000,'Tin tiền mặt '.$total.json_encode($lines,JSON_UNESCAPED_UNICODE));
 // Phụ thu: số theo gói gồm phụ thu; đã xác nhận đúng mà đổi gói thì phải xác nhận lại, tiền theo gói mới.
 verify($row($s)['money']['recv']['list']===499000,'399 + phụ thu 100');$post(['id'=>$s,'received'=>499000,'expected'=>499000]);
 $a->run("UPDATE {{shoot_bookings}} SET package_label='699' WHERE id=?",[$s]);$v=$row($s)['money']['recv'];verify(!$v['confirmed']&&!$v['custom']&&$v['amount']===799000,'Đổi gói sau khi xác nhận đúng');
 $post(['id'=>$s,'received'=>700000,'expected'=>799000]);verify($cb($s)['surcharge']===100000&&$cb($s)['package']===600000&&$cb($s)['total']===700000,'Tổng thu không cộng phụ thu 2 lần');
 $post(['id'=>$s,'received'=>799000,'expected'=>799000]);verify(!isset($row($s)['received']),'Về đúng gói');
 denied(fn()=>$post(['id'=>$none,'received'=>399000]),'Chọn gói','Chưa chọn gói');denied(fn()=>$post(['id'=>$up,'received'=>699000]),'chụp xong','Chưa tới giờ chụp');
 // Team: một con số chung với Tổng tiền Team.
 booking_routes($a,'/bookings/team',['id'=>$t,'count'=>7],'POST');verify($row($t)['money']['recv']['list']===2443000&&$row($t2)['money']['recv']['state']==='team','Team 7 người');
 $post(['id'=>$t,'received'=>2443000,'expected'=>2443000]);verify($row($t)['money']['recv']['confirmed']&&$row($t)['team_amount']===null,'Team đúng số tiền');verify(!isset($row($t)['received'])&&isset($row($t)['money']['recv']['by']),'Team đúng số người × giá: thẻ không hiện, popup vẫn ghi người xác nhận');
 $r=$post(['id'=>$t,'received'=>1200000,'expected'=>2443000]);verify($r['recv']['custom']&&$row($t)['team_amount']===1200000&&$cb($t)['package']===1200000&&$row($t)['received']===1200000,'Team thực nhận 1tr2 = tổng tiền Team');
 booking_routes($a,'/bookings/team',['id'=>$t,'count'=>7,'amount'=>1500000],'POST');verify($row($t)['money']['recv']['amount']===1500000,'Sửa ở khung Team thì popup tiền theo');
 $r=$post(['id'=>$t,'received'=>1200000,'expected'=>2443000]);verify($r['changed']&&$row($t)['team_amount']===1200000,'Nhập lại số cũ vẫn ghi');
 $post(['id'=>$t,'received'=>2443000,'expected'=>2443000]);verify($row($t)['team_amount']===null,'Về tự tính');
 denied(fn()=>$post(['id'=>$t2,'received'=>349000]),'Nhóm Team','Dòng khác của nhóm');
 verify(booking_customer_items($a,$a->all('SELECT * FROM {{shoot_bookings}} WHERE id=?',[$b]))[$b]['units']===2,'Hoa hồng vẫn theo gói');
 // Ghi bởi ai, lúc nào: giữ người xác nhận dù sau đó người khác sửa cọc.
 $boss=$a->user;$post(['id'=>$b,'received'=>850000,'expected'=>999000,'note'=>'Giảm giá khách quen']);$by=$row($b)['received_by'];verify($by['name']===$boss['name']&&abs($by['time']-now_ms())<60000,'Ghi bởi người xác nhận');
 $other=$a->one("SELECT * FROM {{users}} WHERE role IN ('admin','manager') AND archived=0 AND id!=? ORDER BY id LIMIT 1",[$boss['id']]);if(!$other){$a->run("INSERT INTO {{users}}(name,email,password,role,employee_code,notes) VALUES('BR Quan Ly','br@rep.test','x','manager','BR-1','')");$other=$a->one('SELECT * FROM {{users}} WHERE id=LAST_INSERT_ID()');}
 $a->user=$other;$post(['id'=>$b,'deposit'=>200000]);verify($row($b)['received_by']['name']===$boss['name'],'Sửa cọc không đổi người xác nhận');
 $post(['id'=>$s,'received'=>780000,'expected'=>799000,'note'=>'Bớt 19k']);$post(['id'=>$s,'received'=>799000,'expected'=>799000]);verify($row($s)['money']['recv']['by']['name']===$other['name']&&!isset($row($s)['received']),'Đúng tiền gói cũng ghi người xác nhận');
 booking_routes($a,'/bookings/team',['id'=>$t,'count'=>7,'amount'=>1300000],'POST');verify($row($t)['received_by']['name']===$other['name'],'Sửa ở khung Team: người sửa khung Team');$a->user=$boss;
 verify(!isset($row($none)['money']['recv']['by']),'Chưa xác nhận thì không có tên');
 // Nhân viên không có quyền nhập tiền: thấy nhãn, không thấy ô sửa.
 $post(['id'=>$b,'received'=>900000,'expected'=>999000]);$staff=$a->one("SELECT * FROM {{users}} WHERE role='employee' AND archived=0 AND status!='inactive' ORDER BY id LIMIT 1");
 $a->run('DELETE FROM {{cashbook_editors}}');$a->run('DELETE FROM {{booking_creators}}');$a->user=$staff;$x=$row($b);verify($x['received']===900000&&!isset($x['money']),'Nhân viên thấy nhãn');
 denied(fn()=>$post(['id'=>$b,'received'=>1]),'quyền','Không sửa được');
 throw new RuntimeException('ROLLBACK');
});}catch(RuntimeException $e){if($e->getMessage()!=='ROLLBACK')throw $e;}
echo "PASS $n booking received checks\n";
