<?php
// Không tính công một ca (24/12/2026): mất lương cứng ca đó, hoa hồng khách đã chụp vẫn tính, bật lại được.
foreach(['bootstrap','telegram','bookings','people-finance','tasks','availability','workflows','api'] as $f)require_once __DIR__.'/../site/nhansu-private/lib/'.$f.'.php';
$a=new App('/var/nhansu-private');$n=0;function verify($v,$m){global $n;if(!$v)throw new RuntimeException('FAIL: '.$m);$n++;}
try{$a->tx(function()use($a){
 $day='2026-11-18';$month='2026-11';$a->run('DELETE FROM {{payroll_closures}} WHERE month=?',[$month]);$a->run("UPDATE {{shoot_bookings}} SET status='cancelled' WHERE shoot_day=?",[$day]);
 $admin=$a->one("SELECT * FROM {{users}} WHERE role='admin' AND archived=0 ORDER BY id LIMIT 1");$a->user=$admin;
 $a->run("INSERT INTO {{users}}(name,email,password,role,employee_code,notes) VALUES('SC Nhan Vien','sc@cut.test','x','employee','SC-1','')");$emp=$a->one('SELECT * FROM {{users}} WHERE id=LAST_INSERT_ID()');$id=(int)$emp['id'];
 $a->run('INSERT INTO {{salaries}}(user_id,monthly_salary) VALUES(?,3000000) ON DUPLICATE KEY UPDATE monthly_salary=3000000',[$id]);booking_rate_save($a,$id,15000);
 $at=fn($h,$m=0)=>day_time($day)+($h*60+$m)*60000;$ev=fn($t,$time,$s)=>$a->run("INSERT INTO {{events}}(user_id,type,time,shift,work_date,source,reason) VALUES(?,?,?,?,?,'self','')",[$id,$t,$time,$s,$day]);
 foreach([570,630,690,750,810] as $i=>$min){$b=uuid_v4();$a->run("INSERT INTO {{shoot_bookings}}(id,source_sheet,source_tab,source_row,shoot_day,minutes,package_label,customer_name,customer_phone,main_alias,support_alias,note,status,created_at,updated_at) VALUES(?,'t','t',1,?,?,'699',?,'','','','','active',1,1)",[$b,$day,$min,'K'.$i]);$a->run("INSERT INTO {{booking_staff}}(booking_id,user_id,staff_role) VALUES(?,?,'main')",[$b,$id]);}
 $b=uuid_v4();$a->run("INSERT INTO {{shoot_bookings}}(id,source_sheet,source_tab,source_row,shoot_day,minutes,package_label,customer_name,customer_phone,main_alias,support_alias,note,status,created_at,updated_at) VALUES(?,'t','t',1,?,900,'699','Chiều','','','','','active',1,1)",[$b,$day]);$a->run("INSERT INTO {{booking_staff}}(booking_id,user_id,staff_role) VALUES(?,?,'main')",[$b,$id]);
 // Ca 1: 5 khách, về lúc 13:20 trước khách cuối 13:30. Ca 2 làm đủ.
 $ev('in',$at(9,20),'day_first');$ev('out',$at(13,20),'day_first');$ev('in',$at(14,35),'day_second');$ev('out',$at(19),'day_second');
 $row=fn()=>array_values(array_filter($a->monthly($month)['rows'],fn($p)=>(int)$p['id']===$id))[0];
 $set=fn($b)=>payroll_bonus_routes($a,'/payroll/shift-cut',$b+['user_id'=>$id,'day'=>$day,'shift'=>'day_first'],'POST');
 $bad=function(callable $f,string $m){try{$f();}catch(HttpError $e){verify(true,$m);return;}verify(false,$m);};
 $r=$row();verify((float)$r['workdays']===1.0&&$r['base_salary']===100000&&$r['booking_customers']===5&&$r['booking_absent']+count($r['booking_excluded'])===1,'Trước khi cắt: 1 công, 4 khách sáng + 1 chiều, khách cuối sáng tự mất: '.json_encode([$r['booking_customers'],$r['booking_absent'],$r['booking_excluded']]));$commission=$r['booking_commission'];
 $bad(fn()=>$set(['on'=>true,'note'=>'']),'Bắt buộc lý do');$bad(fn()=>$set(['on'=>true,'note'=>'off ngang','shift'=>'ot']),'Không áp OT');
 $set(['on'=>true,'note'=>'Off khách cuối']);$r=$row();
 verify((float)$r['workdays']===0.5&&$r['base_salary']===50000,'Mất lương cứng Ca 1, Ca 2 giữ nguyên');verify($r['booking_customers']===5&&$r['booking_commission']===$commission&&$commission>0,'Hoa hồng khách đã chụp vẫn tính');
 verify($r['cutShifts']===1&&$r['shiftCuts'][0]['note']==='Off khách cuối'&&$r['unbookedShifts']===0&&$r['days']===1,'Phiếu lương ghi ca và lý do, không thành ca không khách');
 $bad(fn()=>$set(['on'=>true,'note'=>'lần nữa']),'Không ghi hai lần');
 $e=array_values(array_filter(with_shift_cuts($a,$a->events($id)),fn($e)=>isset($e['cut'])));verify(count($e)===1&&$e[0]['shift']==='day_first','Nhãn gắn đúng lượt vào Ca 1');
 $set(['on'=>true,'note'=>'Cả ngày','shift'=>'day_second']);$r=$row();verify((float)$r['workdays']===0.0&&$r['days']===0,'Cắt cả 2 ca thì ngày đó không tính ngày đi làm');$set(['on'=>false,'shift'=>'day_second']);
 $a->user=$emp;$bad(fn()=>$set(['on'=>false]),'Nhân viên không tự bật lại');$s=$row();verify($s['cutShifts']===1&&!isset($s['base_salary']),'Nhân viên thấy ca bị cắt, không thấy lương');$a->user=$admin;
 $set(['on'=>false]);verify((float)$row()['workdays']===1.0,'Bật lại thì đủ công');$bad(fn()=>$set(['on'=>false]),'Đang tính công thì không bật lại');
 // Off ngang kèm không tính công: ca theo giờ bắt đầu off.
 $br=fn($b)=>credit_routes($a,'/bookings/breaks',$b+['user_id'=>$id,'day'=>$day],'POST');$bad(fn()=>$br(['from'=>900,'to'=>960,'cut'=>true,'note'=>'']),'Off kèm cắt công phải có lý do');$a->run('DELETE FROM {{credit_breaks}} WHERE user_id=?',[$id]);/* api.php hoàn tác cả lượt, test thì cùng giao dịch */
 $br(['from'=>740,'to'=>800,'cut'=>true,'note'=>'Đi chơi']);$r=$row();verify((float)$r['workdays']===0.5&&$r['booking_customers']===4&&$r['shiftCuts'][0]['key']===$day.':day_first','Off ngang cắt Ca 1 và bỏ khách trong khoảng');
 $bid=(int)$a->scalar('SELECT id FROM {{credit_breaks}} WHERE user_id=?',[$id]);verify(credit_routes($a,'/bookings/breaks/delete',['id'=>$bid],'POST')[1]['cut']===true&&(float)$row()['workdays']===0.5,'Xóa off ngang thì báo ca vẫn không tính công');
 workflow_routes($a,'/events/shift/delete',['user_id'=>$id,'day'=>$day,'shift'=>'day_first','note'=>''],'POST');verify(!$a->one('SELECT 1 FROM {{shift_cuts}} WHERE user_id=?',[$id]),'Xóa ca thì xóa luôn dấu');
 $bad(fn()=>$set(['on'=>true,'note'=>'không có ca']),'Không có chấm công thì không cắt được');
 $a->run("INSERT INTO {{payroll_closures}}(month,rows_json,commissions_json,closed_by,closed_at) VALUES(?,'[]','[]',?,?)",[$month,$admin['id'],now_ms()]);$bad(fn()=>$set(['on'=>true,'note'=>'đã chốt','shift'=>'day_second']),'Tháng đã chốt thì khóa');
 throw new RuntimeException('ROLLBACK');});}catch(RuntimeException $e){if($e->getMessage()!=='ROLLBACK')throw $e;}
echo "PASS $n shift cut checks\n";
