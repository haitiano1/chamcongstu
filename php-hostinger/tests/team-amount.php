<?php
// Tổng tiền Team sửa được (chủ dự án yêu cầu 16/12/2026: team 7 người chụp đơn giản chỉ thu 1tr2, không set cứng số người × giá).
// Chạy trong giao dịch rồi hoàn tác.
foreach(['bootstrap','telegram','bookings','people-finance','tasks'] as $f)require_once __DIR__.'/../site/nhansu-private/lib/'.$f.'.php';
$a=new App('/var/nhansu-private');$n=0;function verify($v,$message){global $n;if(!$v)throw new RuntimeException('FAIL: '.$message);$n++;}
function denied(callable $fn,string $want,string $message){try{$fn();}catch(HttpError $e){verify(str_contains($e->getMessage(),$want),$message.' ('.$e->getMessage().')');return;}verify(false,$message.' (không bị chặn)');}
try{$a->tx(function()use($a){
 $admin=$a->one("SELECT * FROM {{users}} WHERE role='admin' AND archived=0 ORDER BY id LIMIT 1");$a->user=$admin;$day='2025-03-05';
 $add=function(int $min,string $pkg)use($a,$day){$id=uuid_v4();$a->run("INSERT INTO {{shoot_bookings}}(id,source_sheet,source_tab,source_row,shoot_day,minutes,package_label,customer_name,customer_phone,main_alias,support_alias,note,payment_label,status,created_at,updated_at) VALUES(?,'T','team-amount',2,?,?,?,'Team ZOA','','HUY','CƯỜNG','','Tiền mặt','active',?,?)",[$id,$day,$min,$pkg,now_ms(),now_ms()]);return $id;};
 $a->run("UPDATE {{shoot_bookings}} SET status='deleted' WHERE shoot_day=?",[$day]);
 $t=$add(1080,'349');$t2=$add(1080,'349');
 $pkg=function()use($a,$t,$t2){$b=array_column(cashbook_bookings($a,'2025-03-05','2025-03-05',now_ms()),null,'id');return [$b[$t]['package'],$b[$t2]['package'],$b[$t]['team_custom']];};
 $r=booking_routes($a,'/bookings/team',['id'=>$t,'count'=>7],'POST')[1];verify($r['customers']===7&&$r['amount']===null,'7 người, chưa sửa tiền');
 verify($pkg()===[7*349000,0,false],'Tự tính 7 × 349k: '.json_encode($pkg()));
 $r=booking_routes($a,'/bookings/team',['id'=>$t,'count'=>7,'amount'=>1200000],'POST')[1];verify($r['changed']&&$r['amount']===1200000,'Sửa tổng tiền 1.200.000');
 verify($pkg()===[1200000,0,true],'Thu chi dùng tiền đã sửa: '.json_encode($pkg()));
 [$lines,$total]=task_cash_lines($a,$day);verify($total===1200000&&count($lines)===1&&str_contains($lines[0],'1.200.000đ'),'Tin tiền mặt dùng tiền đã sửa: '.json_encode($lines));
 verify(booking_customer_items($a,$a->all("SELECT * FROM {{shoot_bookings}} WHERE id=?",[$t]))[$t]['customers']===7,'Số khách / hoa hồng vẫn 7');
 $_GET=['date'=>$day];$row=array_values(array_filter(booking_routes($a,'/bookings',[],'GET')[1]['rows'],fn($x)=>$x['id']===$t))[0];verify($row['team_amount']===1200000,'Danh sách lịch trả team_amount');
 verify(booking_routes($a,'/bookings/team',['id'=>$t,'count'=>7,'amount'=>1200000],'POST')[1]['changed']===false,'Lưu lại không đổi');
 $r=booking_routes($a,'/bookings/team',['id'=>$t,'count'=>8],'POST')[1];verify($r['amount']===1200000&&$pkg()[0]===1200000,'Bản cũ không gửi amount thì giữ tiền đã sửa');
 denied(fn()=>booking_routes($a,'/bookings/team',['id'=>$t,'count'=>8,'amount'=>-5],'POST'),'Tổng tiền Team','Số âm bị chặn');
 $r=booking_routes($a,'/bookings/team',['id'=>$t,'count'=>8,'amount'=>null],'POST')[1];verify($r['changed']&&$r['amount']===null&&$pkg()===[8*349000,0,false],'Về tự tính');
 booking_routes($a,'/bookings/team',['id'=>$t,'count'=>7,'amount'=>900000],'POST');$r=booking_routes($a,'/bookings/team',['id'=>$t,'count'=>0,'amount'=>900000],'POST')[1];
 verify($r['amount']===null&&$pkg()===[349000,349000,false],'Xóa số người thì bỏ luôn tiền sửa');
 // Bỏ cọc mặc định (16/12/2026): lịch đến 16/12/2026 vẫn 100k mặc định, từ 17/12/2026 chưa nhập là chưa nhập cọc; nhập 200k / 0 linh hoạt.
 $ins=function(string $d)use($a){$id=uuid_v4();$a->run("INSERT INTO {{shoot_bookings}}(id,source_sheet,source_tab,source_row,shoot_day,minutes,package_label,customer_name,customer_phone,main_alias,support_alias,note,status,created_at,updated_at) VALUES(?,'T','coc',2,?,600,'699','Khách cọc','','HUY','CƯỜNG','','active',?,?)",[$id,$d,now_ms(),now_ms()]);return $a->one('SELECT * FROM {{shoot_bookings}} WHERE id=?',[$id]);};
 $old=$ins('2026-12-16');$new=$ins('2026-12-17');$m=booking_money($a,[$old,$new]);
 verify($m[$old['id']]['deposit']===100000&&$m[$old['id']]['deposit_source']==='default','Lịch 16/12 giữ cọc mặc định 100k');
 verify($m[$new['id']]['deposit']===0&&$m[$new['id']]['deposit_source']==='none','Lịch 17/12 chưa nhập cọc');
 $r=cashbook_routes($a,'/cashbook/booking',['id'=>$new['id'],'deposit'=>200000],'POST')[1];verify($r['deposit']===200000&&$r['deposit_source']==='web','Nhập cọc 200k');
 $r=cashbook_routes($a,'/cashbook/booking',['id'=>$new['id'],'deposit'=>0],'POST')[1];verify($r['deposit']===0&&$r['deposit_source']==='web','Không cọc = 0');
 $r=cashbook_routes($a,'/cashbook/booking',['id'=>$new['id'],'deposit'=>null],'POST')[1];verify($r['deposit_source']==='none','Xóa trống về chưa nhập cọc');
 verify(rule_setting_def('deposit_default')===null,'Bỏ mục Cọc mặc định ở Cài đặt quy định');
 throw new RuntimeException('ROLLBACK');
});}catch(RuntimeException $e){if($e->getMessage()!=='ROLLBACK')throw $e;}
echo "PASS $n team amount checks: editable Team total for cashbook and cash message\n";
