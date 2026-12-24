<?php
// Tự đóng OT quên kết thúc (chủ dự án yêu cầu 22/12/2026): giờ ra = lúc khách cuối chụp xong, tự đóng sau 2 tiếng, Telegram nhắc trước,
// ghi Event log Nhắc nhở 0 điểm, tag "Hệ thống tự đóng". Chạy trong giao dịch rồi hoàn tác.
foreach(['bootstrap','telegram','workflows','bookings','people-finance','tasks','api'] as $f)require_once __DIR__.'/../site/nhansu-private/lib/'.$f.'.php';
$a=new App('/var/nhansu-private');$n=0;function verify($v,$message){global $n;if(!$v)throw new RuntimeException('FAIL: '.$message);$n++;}
try{$a->tx(function()use($a){
 $day=local_day(now_ms()-86400000);$at=fn($hm,$plus=0)=>day_time($day)+$plus*86400000+((int)substr($hm,0,2)*60+(int)substr($hm,3,2))*60000;
 $a->run("INSERT INTO {{users}}(name,email,password,role,employee_code,notes) VALUES('OTA','ota@local.test','x','employee','OTA','')");$e=$a->one('SELECT * FROM {{users}} WHERE id=LAST_INSERT_ID()');$id=(int)$e['id'];
 $a->meta('ot_auto_from',$day);
 $a->run("UPDATE {{shoot_bookings}} SET status='deleted' WHERE shoot_day=?",[$day]);
 $bk=function($min,$pkg='699',$name='Khach OTA')use($a,$day){$b=uuid_v4();$a->run("INSERT INTO {{shoot_bookings}}(id,source_sheet,source_tab,source_row,shoot_day,minutes,package_label,customer_name,customer_phone,main_alias,support_alias,note,status,created_at,updated_at) VALUES(?,'test','test',1,?,?,?,?,'','','','','active',?,?)",[$b,$day,$min,$pkg,$name,now_ms(),now_ms()]);return $b;};
 $bk(18*60);$bk(20*60,'999','Khach cuoi'); // 999 = 2 tiếng → xong 22:00
 $a->run("INSERT INTO {{events}}(user_id,type,time,shift,work_date,source,reason,ot_confirmed_at) VALUES(?,'in',?,'ot',?,'self','',?)",[$id,$at('19:00'),$day,$at('19:00')]);
 $in=$a->one("SELECT * FROM {{events}} WHERE user_id=? AND shift='ot'",[$id]);
 $plan=ot_auto_plan($a,$in);verify($plan['base']===$at('22:00')&&$plan['close_at']===$at('00:00',1),'Mốc = khách cuối xong 22:00, tự đóng 00:00');
 verify($plan['remind']===[$at('22:15'),$at('23:00')],'Nhắc 22:15 và 23:00');
 // Telegram nhắc.
 foreach(['telegram_links','telegram_deliveries'] as $t)$a->run('DELETE FROM {{'.$t.'}}');$a->run('INSERT INTO {{telegram_links}} VALUES(?,?,?)',[$id,'emp',now_ms()]);
 $admin=$a->one("SELECT * FROM {{users}} WHERE role='admin' AND archived=0 ORDER BY id LIMIT 1");$a->run('INSERT INTO {{telegram_links}} VALUES(?,?,?)',[$admin['id'],'adm',now_ms()]);
 $a->config['telegram_token']='12345:'.str_repeat('x',30);$a->config['app_url']='https://example.test/nhansu';
 $sent=[];$tg=new Telegram($a,function($m,$p)use(&$sent){$sent[]=[$p['chat_id'],$p['text']??''];return ['ok'=>true,'result'=>['message_id'=>1]];});
 ot_auto_telegram_tick($a,$at('22:10'),$tg);verify(!$sent,'22:10 chưa nhắc');
 ot_auto_telegram_tick($a,$at('22:16'),$tg);verify(count($sent)===1&&$sent[0][0]==='emp'&&str_contains($sent[0][1],'Nhớ kết thúc OT')&&str_contains($sent[0][1],'00:00'),'22:16 nhắc nhân viên lần 1');
 ot_auto_telegram_tick($a,$at('22:30'),$tg);verify(count($sent)===1,'Không nhắc lặp');
 ot_auto_telegram_tick($a,$at('23:01'),$tg);verify(count($sent)===2,'23:01 nhắc lần 2');
 verify(!$a->one("SELECT id FROM {{events}} WHERE user_id=? AND type='out'",[$id]),'Chưa tới giờ thì chưa đóng');
 // Tới giờ: tự đóng, giờ ra = 22:00.
 $sent=[];ot_auto_telegram_tick($a,$at('00:01',1),$tg);
 $out=$a->one("SELECT * FROM {{events}} WHERE user_id=? AND type='out' AND shift='ot'",[$id]);
 verify($out&&(int)$out['time']===$at('22:00')&&$out['source']==='auto'&&$out['work_date']===$day&&str_contains($out['reason'],'Hệ thống tự đóng'),'Tự ghi ra OT 22:00, nguồn auto');
 $log=$a->one("SELECT * FROM {{event_log}} WHERE source_ref=?",['ot_auto:'.$in['id']]);verify($log&&(int)$log['points']===0&&(int)$log['offense']===0&&$log['category']==='missing_punch'&&$log['status']==='confirmed','Event log Nhắc nhở 0 điểm');
 verify(count(array_filter($sent,fn($x)=>str_contains($x[1],'Hệ thống tự đóng OT')))===2,'Báo nhân viên + Admin');
 ot_auto_telegram_tick($a,$at('00:05',1),$tg);verify(count($sent)===2,'Không báo lặp');
 verify(ot_auto_close($a,$id,$at('00:10',1))===0,'Không đóng lần 2');
 $s=summary($a->events($id),substr($day,0,7),3000000,[]);verify($s['otSessions']===1&&$s['otIncomplete']===0&&abs($s['otHours']-3)<0.01,'Bảng công: 1 lượt OT 3 giờ');
 // Sáng hôm sau chấm Ca 1 bình thường.
 $d=attendance_decision($a->events($id),'day_first',$at('09:05',1));verify($d['type']==='in','Sáng hôm sau chấm Ca 1 được');
 // Phiếu lương gắn tag.
 $a->user=$admin;$o=booking_month_ot($a,[$id=>10000],$day,$day,now_ms());verify(!empty(array_filter($o[$id]['sessions']??[],fn($x)=>$x['auto'])),'Phiếu lương: lượt OT có tag tự đóng');
 // Không có khách sau giờ vào OT: giờ ra = giờ vào.
 $a->run('DELETE FROM {{events}} WHERE user_id=?',[$id]);$a->run("UPDATE {{shoot_bookings}} SET status='deleted' WHERE shoot_day=?",[$day]);
 $a->run("INSERT INTO {{events}}(user_id,type,time,shift,work_date,source,reason) VALUES(?,'in',?,'ot',?,'self','')",[$id,$at('19:30'),$day]);
 verify(ot_auto_close($a,$id,$at('21:29'))===0,'21:29 chưa đóng');verify(ot_auto_close($a,$id,$at('21:31'))===1,'Không khách: 21:30 tự đóng');
 $out=$a->one("SELECT time FROM {{events}} WHERE user_id=? AND type='out'",[$id]);verify((int)$out['time']===$at('19:30'),'Giờ ra = giờ vào (0 giờ OT)');
 // Tháng đã chốt lương thì không tự đóng.
 $a->run('DELETE FROM {{events}} WHERE user_id=?',[$id]);$a->run("INSERT INTO {{events}}(user_id,type,time,shift,work_date,source,reason) VALUES(?,'in',?,'ot',?,'self','')",[$id,$at('19:30'),$day]);
 $a->run("INSERT INTO {{payroll_closures}}(month,rows_json,commissions_json,closed_by,closed_at) VALUES(?,'[]','[]',?,?)",[substr($day,0,7),$admin['id'],now_ms()]);
 verify(ot_auto_close($a,$id,$at('23:00'))===0,'Tháng đã chốt thì không tự đóng');
 verify(count(ot_open_entries($a,$id,$at('23:00')))===1,'Lượt OT mở được xét');
 // Lượt OT trước ngày cài bản này thì không tự đóng.
 $a->meta('ot_auto_from',local_day(now_ms()));verify(ot_open_entries($a,$id,$at('21:31'))===[],'Lượt OT cũ không xét');$a->meta('ot_auto_from',$day);
 throw new RuntimeException('ROLLBACK');
});}catch(RuntimeException $e){if($e->getMessage()!=='ROLLBACK'){echo $e->getMessage(),"\n";exit(1);}}
echo "OK $n\n";
