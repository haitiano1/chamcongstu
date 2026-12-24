<?php
// Báo ca ngoại cảnh cho từng nhân viên: lúc có ca, trước 1 ngày, sau khi chấm ra hôm trước (24/12/2026). Chạy trong giao dịch rồi hoàn tác.
foreach(['bootstrap','telegram','bookings','people-finance','tasks','availability'] as $f)require_once __DIR__.'/../site/nhansu-private/lib/'.$f.'.php';
class FakeTg extends Telegram {public array $sent=[];public function __construct(){}public function configured(): bool {return true;}public function button(string $t,string $u): array {return [];}public function call(string $method,array $b=[]): mixed {$this->sent[]=$b;return [];}}
$a=new App('/var/nhansu-private');$n=0;function verify($v,$m){global $n;if(!$v)throw new RuntimeException('FAIL: '.$m);$n++;}
try{$a->tx(function()use($a){
 $a->run("DELETE FROM {{telegram_deliveries}} WHERE kind='outd'");$a->run("DELETE FROM {{meta}} WHERE `key`='outdoor_notice_from'");$a->run("DELETE FROM {{rule_settings}} WHERE skey LIKE 'outdoor_notice%'");rule_settings_rows(true);$a->run("UPDATE {{users}} SET archived=1 WHERE role='employee'");
 $mk=function($k,$role)use($a){$a->run("INSERT INTO {{users}}(name,email,password,role,employee_code,notes) VALUES(?,?,'x',?,?,'')",[$k,"on.$k@local.test",$role,'ON'.$k]);$id=(int)$a->scalar('SELECT LAST_INSERT_ID()');$cols=array_column($a->all('SHOW COLUMNS FROM {{telegram_links}}'),'Field');$v=['user_id'=>$id,'chat_id'=>'c'.$k];foreach($cols as $c)$v[$c]??=in_array($c,['username','telegram_name'],true)?'':1;$a->run('INSERT INTO {{telegram_links}}('.implode(',',array_keys($v)).') VALUES('.implode(',',array_fill(0,count($v),'?')).')',array_values($v));return $id;};
 $huy=$mk('huy','employee');$tin=$mk('tin','employee');$mk('ql','manager');
 $at=fn($d,$h,$m=0)=>day_time($d)+($h*60+$m)*60000;
 $book=function(string $day,int $min,string $note,string $name)use($a){$id=uuid_v4();$a->run("INSERT INTO {{shoot_bookings}}(id,source_sheet,source_tab,source_row,shoot_day,minutes,package_label,customer_name,customer_phone,main_alias,support_alias,note,status,created_at,updated_at) VALUES(?,'t','t',1,?,?,'699',?,'','','',?,'active',1,1)",[$id,$day,$min,$name,$note]);return $id;};
 $tick=function(int $now)use($a){$t=new FakeTg();outdoor_notice_tick($a,$now,$t);return $t->sent;};
 $punch=fn($u,$type,$t,$shift,$wd,$src='self')=>$a->run("INSERT INTO {{events}}(user_id,type,time,shift,work_date,source,reason) VALUES(?,?,?,?,?,?,'')",[$u,$type,$t,$shift,$wd,$src]);
 $book('2027-03-20',600,'Ngoại cảnh Đà Lạt','Cũ');verify(!$tick($at('2027-03-10',10)),'Lịch có sẵn lúc cài không báo lại');
 $book('2027-03-15',600,'chụp trong studio','Thường');verify(!$tick($at('2027-03-10',10,1)),'Lịch thường không báo');
 $id=$book('2027-03-12',600,'Ngoại Cảnh công viên','Lan');$s=$tick($at('2027-03-10',10,2));verify(array_column($s,'chat_id')===['chuy','ctin']&&str_contains($s[0]['text'],'Lan')&&str_contains($s[0]['text'],'không được nghỉ'),'Ca mới: báo riêng từng nhân viên, không báo quản lý');
 verify(!$tick($at('2027-03-10',10,3)),'Không báo lặp');
 // Dời sang ngày khác: báo lại.
 $a->run("UPDATE {{shoot_bookings}} SET shoot_day='2027-03-13' WHERE id=?",[$id]);$s=$tick($at('2027-03-10',10,4));verify(count($s)===4&&str_contains($s[0]['text'],'dời sang')&&str_contains($s[2]['text'],'Có ca ngoại cảnh'),'Dời ngày: báo dời + ca mới');verify(!$tick($at('2027-03-10',10,5)),'Dời không báo lặp');
 // Trước 1 ngày.
 verify(!$tick($at('2027-03-12',8,59)),'Chưa tới giờ nhắc');$s=$tick($at('2027-03-12',9));verify(count($s)===2&&str_contains($s[0]['text'],'Ngày mai'),'Nhắc trước 1 ngày');verify(!$tick($at('2027-03-12',9,1)),'Nhắc 1 lần');
 // Sau chấm ra hôm trước: vào OT thì chờ kết thúc OT; chấm hộ không báo.
 $punch($huy,'in',$at('2027-03-12',14),'day_second','2027-03-12');$punch($huy,'out',$at('2027-03-12',18,55),'day_second','2027-03-12');$punch($huy,'in',$at('2027-03-12',18,55),'ot','2027-03-12');verify(!$tick($at('2027-03-12',18,56)),'Đang OT thì chưa báo');
 $punch($tin,'in',$at('2027-03-12',14),'day_second','2027-03-12');$punch($tin,'out',$at('2027-03-12',19),'day_second','2027-03-12');$s=$tick($at('2027-03-12',19,1));verify(array_column($s,'chat_id')===['ctin']&&str_contains($s[0]['text'],'ngày mai'),'Báo sau khi chấm ra');
 $punch($huy,'out',$at('2027-03-13',0,20),'ot','2027-03-12');$s=$tick($at('2027-03-13',0,21));verify(array_column($s,'chat_id')===['chuy']&&str_contains($s[0]['text'],'hôm nay'),'OT qua nửa đêm vẫn báo đúng ngày');verify(!$tick($at('2027-03-13',0,22)),'Không lặp');
 // Thêm ca cho ngày mai sau giờ nhắc: chỉ một tin.
 $book('2027-03-15',900,'ngoai canh','Mai');verify(count($tick($at('2027-03-14',11)))===2,'Ca gấp ngày mai: 1 tin mỗi người');verify(!$tick($at('2027-03-14',11,1)),'Không nhắc đôi');
 $a->run("UPDATE {{shoot_bookings}} SET status='cancelled' WHERE shoot_day='2027-03-20'");$s=$tick($at('2027-03-19',10));verify(count($s)===2&&str_contains($s[0]['text'],'đã hủy')&&str_contains($s[0]['text'],'Cũ'),'Lịch hủy báo lại, không nhắc đi làm');verify(!$tick($at('2027-03-19',10,1)),'Hủy báo 1 lần');
 // Sheet mất mã: chờ 5 phút; có lại thì thôi, mất hẳn thì báo.
 $x=$book('2027-03-24',600,'ngoại cảnh','Sheet');$tick($at('2027-03-19',11));$a->run("UPDATE {{shoot_bookings}} SET status='missing',updated_at=? WHERE id=?",[$at('2027-03-19',11,1),$x]);verify(!$tick($at('2027-03-19',11,3)),'Vừa mất mã thì chờ');verify(count($tick($at('2027-03-19',11,7)))===2,'Quá 5 phút thì báo hủy');
 // Ngày chụp đã qua giờ vẫn còn lịch: không báo hủy.
 $y=$book('2027-03-19',900,'ngoại cảnh','Hôm nay');$tick($at('2027-03-19',12));verify(!$tick($at('2027-03-19',16)),'Qua giờ chụp không báo hủy');
 // Chặn nghỉ ngày có ca ngoại cảnh (ngày thường).
 $wed='2027-03-31';verify((int)date('N',strtotime($wed))===3&&!avail_locked($a,$wed,$wed),'Ngày thường không khóa');$z=$book($wed,600,'ngoại cảnh','Khóa');verify(avail_locked($a,$wed,$wed)===[$wed=>'outdoor']&&count(avail_shifts($a,$wed,$wed,[$huy]))===2,'Có ngoại cảnh: tự tính 2 ca');
 $today=local_day(now_ms());$next=date('Y-m-d',strtotime(avail_this_week(now_ms()).'T00:00:00Z')+9*86400);$book($next,600,'ngoại cảnh','Tuần tới');$a->user=$a->one('SELECT * FROM {{users}} WHERE id=?',[$huy]);
 $no=function(callable $fn,string $m){try{$fn();}catch(HttpError $e){verify($e->status===409&&str_contains($e->getMessage(),'ngoại cảnh'),$m.' ('.$e->getMessage().')');return;}verify(false,$m);};
 $no(fn()=>availability_routes($a,'/availability/toggle',['day'=>$next,'shift'=>'day_first','on'=>false,'confirm_urgent'=>true,'reason'=>'Tôi bận việc'],'POST'),'Không bỏ ca, không nghỉ gấp');
 $a->run("UPDATE {{shoot_bookings}} SET status='cancelled' WHERE shoot_day=?",[$today]);$book($today,1430,'ngoại cảnh','Off');if(now_ms()<bounds($today,'day_second')['end']&&(int)date('N',strtotime($today))<6)$no(fn()=>empty_shift_off($a,['shift'=>'day_second']),'Không xin off ca trống');verify(empty_shift_must($a,$today)!=='','Bắt buộc đi làm hôm nay');
 $a->run("INSERT INTO {{rule_settings}} VALUES('outdoor_lock','2026-01',0,1,1)");rule_settings_rows(true);verify(!avail_locked($a,$wed,$wed),'Tắt công tắc thì không khóa');
 $a->run("INSERT INTO {{rule_settings}} VALUES('outdoor_notice','2026-01',0,1,1)");rule_settings_rows(true);$book('2027-03-25',600,'ngoại cảnh','Tắt');verify(!$tick($at('2027-03-19',10,1)),'Tắt công tắc');
 throw new RuntimeException('ROLLBACK');
});}catch(RuntimeException $e){if($e->getMessage()!=='ROLLBACK')throw $e;}
echo "PASS $n outdoor notice checks\n";
