<?php
// Sửa lỗi nhân viên không chấm công được (22/12/2026): OT quên kết thúc quá 12 tiếng không chặn chấm ca; Ca 1 quên chấm ra đã quá hạn
// không chặn vào OT; vị trí kiểm tra theo tuổi đo trên điện thoại (điện thoại chạy sai giờ vẫn chấm được); ghi nhật ký chấm công lỗi.
// Chạy trong giao dịch rồi hoàn tác.
foreach(['bootstrap','telegram','workflows','bookings','people-finance','tasks','api'] as $f)require_once __DIR__.'/../site/nhansu-private/lib/'.$f.'.php';
$a=new App('/var/nhansu-private');$n=0;function verify($v,$message){global $n;if(!$v)throw new RuntimeException('FAIL: '.$message);$n++;}
function denied(callable $fn,string $want,string $message){try{$fn();}catch(HttpError $e){verify(str_contains($e->getMessage(),$want),$message.' ('.$e->getMessage().')');return;}verify(false,$message.' (không bị chặn)');}
try{$a->tx(function()use($a){
 $day='2025-03-05';$next='2025-03-06';$at=fn($d,$hm)=>day_time($d)+((int)substr($hm,0,2)*60+(int)substr($hm,3,2))*60000;
 $a->run("INSERT INTO {{users}}(name,email,password,role,employee_code,notes) VALUES('STK','stk@local.test','x','employee','STK','')");$e=$a->one('SELECT * FROM {{users}} WHERE id=LAST_INSERT_ID()');$id=(int)$e['id'];$a->user=$e;
 $ins=fn($type,$t,$shift,$wd)=>$a->run("INSERT INTO {{events}}(user_id,type,time,shift,work_date,source,reason) VALUES(?,?,?,?,?,'self','')",[$id,$type,$t,$shift,$wd]);
 // OT quên kết thúc từ tối hôm trước.
 $ins('in',$at($day,'19:00'),'ot',$day);
 denied(fn()=>attendance_decision($a->events($id),'day_first',$at($day,'23:00')),'kết thúc lượt OT','Trong 12 tiếng vẫn phải kết thúc OT trước');
 $d=attendance_decision($a->events($id),'ot',$at($next,'06:59'));verify($d['type']==='out'&&$d['workDate']===$day,'Trong 12 tiếng: kết thúc OT bình thường');
 $d=attendance_decision($a->events($id),'day_first',$at($next,'09:05'));verify($d['type']==='in','Quá 12 tiếng: chấm vào Ca 1 được');
 verify(stale_ot($a->events($id),$at($next,'09:05'))!==null,'Lượt OT treo được nhận ra');
 $ins('in',$at($next,'09:05'),'day_first',$next);$ins('out',$at($next,'14:00'),'day_first',$next);
 // OT mới hôm sau: vào rồi kết thúc đúng lượt mới.
 $d=attendance_decision($a->events($id),'ot',$at($next,'19:00'));verify($d['type']==='in','Vào OT mới dù OT cũ treo');
 $ins('in',$at($next,'19:00'),'ot',$next);
 $d=attendance_decision($a->events($id),'ot',$at($next,'21:00'));verify($d['type']==='out'&&$d['workDate']===$next,'Kết thúc đúng lượt OT mới');
 $open=open_ot(pairs($a->events($id))['pending'],$at($next,'21:00'));verify($open&&$open['work_date']===$next,'open_ot lấy lượt mới');
 // Ca 1 quên chấm ra (quá 14:30) không chặn vào OT; Ca 1 còn trong hạn thì vẫn chặn.
 $a->run('DELETE FROM {{events}} WHERE user_id=?',[$id]);$ins('in',$at($day,'09:00'),'day_first',$day);
 $d=attendance_decision($a->events($id),'ot',$at($day,'19:00'));verify($d['type']==='in'&&$d['close']===[],'Ca 1 quá hạn không chặn OT');
 denied(fn()=>attendance_decision($a->events($id),'ot',$at($day,'14:20')),'18:50','Chưa tới giờ OT');
 $ins('in',$at($day,'14:05'),'day_second',$day);
 $d=attendance_decision($a->events($id),'ot',$at($day,'19:10'));verify($d['close']===['day_second'],'Ca 2 mở thì vẫn tự chấm ra Ca 2');
 // Vị trí: age đo trên điện thoại.
 $now=$at($day,'10:00');
 position_fresh(['timestamp'=>$now+300000,'age'=>1500],$now);verify(true,'Điện thoại nhanh 5 phút, age 1,5 giây: được');
 position_fresh(['timestamp'=>$now-600000,'age'=>2000],$now);verify(true,'Điện thoại chậm 10 phút: được');
 denied(fn()=>position_fresh(['timestamp'=>$now,'age'=>61000],$now),'đã cũ','age quá 60 giây bị chặn');
 denied(fn()=>position_fresh(['timestamp'=>$now+300000],$now),'Ngày giờ tự động','App cũ không gửi age vẫn so như trước, gợi ý sửa giờ');
 position_fresh(['timestamp'=>$now-5000],$now);verify(true,'App cũ, giờ đúng: được');
 // Nhật ký chấm công lỗi.
 $a->run('DELETE FROM {{attendance_failures}} WHERE user_id=?',[$id]);
 attendance_failure_log($a,'/attendance',['shift'=>'day_second','type'=>'out'],409,'Đã quá hạn checkout 19:30.');
 $r=main_routes($a,'/attendance/fail',['stage'=>'gps','message'=>'Chưa lấy được vị trí sau 20 giây.','shift'=>'day_first','type'=>'in'],'POST');verify($r[0]===200,'App gửi lỗi GPS');
 $rows=$a->all('SELECT * FROM {{attendance_failures}} WHERE user_id=? ORDER BY id',[$id]);verify(count($rows)===2&&$rows[0]['status']==409&&$rows[0]['stage']==='server'&&$rows[1]['stage']==='gps','Ghi 2 lượt lỗi');
 denied(fn()=>main_routes($a,'/attendance/failures',[],'GET'),'quyền','Nhân viên không xem nhật ký lỗi');
 $a->user=$a->one("SELECT * FROM {{users}} WHERE role='admin' AND archived=0 ORDER BY id LIMIT 1");
 $r=main_routes($a,'/attendance/failures',[],'GET');verify(count(array_filter($r[1]['rows'],fn($x)=>(int)$x['user_id']===$id))===2,'Admin xem được');
 for($i=0;$i<50;$i++){$a->user=$e;attendance_failure_log($a,'/attendance',[],409,'x'.$i);}
 verify((int)$a->scalar('SELECT COUNT(*) FROM {{attendance_failures}} WHERE user_id=?',[$id])===40,'Tối đa 40 dòng / người / ngày');
 throw new RuntimeException('ROLLBACK');
});}catch(RuntimeException $e){if($e->getMessage()!=='ROLLBACK'){echo $e->getMessage(),"\n";exit(1);}}
echo "OK $n\n";
