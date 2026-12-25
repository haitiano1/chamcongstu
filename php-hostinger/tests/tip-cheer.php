<?php
// Báo Tip lên box chat nhóm (chủ dự án chọn mẫu 2, 25/12/2026). Giao dịch rồi hoàn tác, Telegram giả lập.
foreach(['bootstrap','telegram','bookings','people-finance','tasks','availability'] as $f)require_once __DIR__.'/../site/nhansu-private/lib/'.$f.'.php';
$a=new App('/var/nhansu-private');$n=0;function verify($v,$m){global $n;if(!$v)throw new RuntimeException('FAIL: '.$m);$n++;}
class FakeTg extends Telegram {public array $sent=[];public function __construct(public App $a){}public function configured(): bool {return true;}public function call(string $method,array $b=[]): mixed {$this->sent[]=$b;return [];}}
try{$a->tx(function()use($a){
 $day=local_day(now_ms());$month=substr($day,0,7);$a->run('UPDATE {{payroll_closures}} SET reopened_at=1 WHERE month=?',[$month]);$a->run("DELETE FROM {{rule_settings}} WHERE skey IN ('tip_cheer','tip_split_staff')");$a->run("DELETE FROM {{meta}} WHERE `key`='payroll_groups'");rule_settings_rows(true);payroll_groups(true);
 $a->run("UPDATE {{users}} SET archived=1 WHERE role='employee'");$a->run("UPDATE {{shoot_bookings}} SET tip_label='' WHERE shoot_day LIKE ?",[$month.'%']);$a->run('DELETE FROM {{telegram_group_outbox}}');$a->config['app_url']='https://example.test/nhansu';
 $make=function(string $name,string $role)use($a){$k=bin2hex(random_bytes(4));$a->run("INSERT INTO {{users}}(name,email,password,role,employee_code,notes) VALUES(?,?,'x',?,?,'')",[$name,$k.'@local.test',$role,'TC-'.$k]);return $a->one('SELECT * FROM {{users}} WHERE id=LAST_INSERT_ID()');};
 $cuong=$make('Nguyễn Hùng Cường','employee');$huy=$make('Nguyễn Sỹ Huy','employee');$tin=$make('Trần Phúc Tín','employee');$m=$make('Quản lý','manager');
 $a->run('INSERT IGNORE INTO {{booking_creators}} SELECT ?,?,?',[$cuong['id'],$m['id'],now_ms()]);
 $book=function(int $min,string $name,string $pkg='699',?string $d=null)use($a,$day){$id=uuid_v4();$a->run("INSERT INTO {{shoot_bookings}}(id,source_sheet,source_tab,source_row,shoot_day,minutes,package_label,customer_name,customer_phone,main_alias,support_alias,note,tip_label,status,created_at,updated_at) VALUES(?,'TC','T',2,?,?,?,?,'','','','','','active',?,?)",[$id,$d??$day,$min,$pkg,$name,now_ms(),now_ms()]);return $id;};
 // Ghi Tip như máy chủ làm khi lưu: đổi cột Tip rồi ghi nhật ký.
 $tip=function(string $id,string $label,string $src='web')use($a,$cuong){$r=$a->one('SELECT * FROM {{shoot_bookings}} WHERE id=?',[$id]);$a->run('UPDATE {{shoot_bookings}} SET tip_label=? WHERE id=?',[$label,$id]);booking_tip_log($a,$r,$r['tip_label'],$label,$src,$src==='web'?(int)$cuong['id']:null);};
 $tg=new FakeTg($a);$late=61000;$tick=function(int $ms=61000)use($a,$tg){$tg->sent=[];tg_group_tick($a,$tg,now_ms()+$ms);return $tg->sent;};$a->user=$m;
 tg_group_set($a,null);$x=$book(960,'Chưa nhóm');$tip($x,'50k');verify(!$a->one('SELECT id FROM {{telegram_group_outbox}}'),'Chưa chọn nhóm thì không gửi');$tip($x,'');
 tg_group_set($a,'-100555','AGS team');
 $b=$book(960,'Minh <VIP>');$tip($b,'150k');verify($tick(0)===[],'Chờ 1 phút');$s=$tick();verify(count($s)===1&&$s[0]['chat_id']==='-100555'&&$s[0]['parse_mode']==='HTML','Gửi 1 tin vào nhóm');$text=$s[0]['text'];if(getenv('SHOW'))echo $text."\n---\n";
 foreach(['KHÁCH TIP 150.000đ','Khách Minh &lt;VIP&gt; · Ca 2 · 16:00 · Gói 699k','mỗi người <b>+50.000đ</b>','<b>150.000đ</b> · mỗi người đã có <b>50.000đ</b>','✍️ Cường nhập · '.substr($day,8,2).'/'.substr($day,5,2)] as $w)verify(str_contains($text,$w),"Có '$w' trong: $text");
 foreach(['Huy','Cường','Tín'] as $w)verify(str_contains($text,$w),'Có tên '.$w);verify(!str_contains($text,'Nguyễn'),'Chỉ tên gọi');verify($tick()===[],'Không gửi lại');
 $tip($b,'200k');$text=$tick()[0]['text'];if(getenv('SHOW'))echo $text."\n---\n";verify(str_contains($text,'Sửa lại Tip: 150.000đ → 200.000đ')&&str_contains($text,'+66.667đ'),'Sửa số thì tin ngắn: '.$text);
 $tip($b,'');verify($tick()===[],'Xóa Tip không báo');$tip($b,'200k');verify($tick()===[],'Nhập lại đúng số cũ không báo lại');
 // Gõ nhầm sửa ngay trong 1 phút: một tin đúng số cuối.
 $c=$book(600,'Lan','Couple 999');$tip($c,'1000k');$tip($c,'100k');$s=$tick();verify(count($s)===1&&str_contains($s[0]['text'],'KHÁCH TIP 100.000đ')&&str_contains($s[0]['text'],'Ca 1 · 10:00 · Gói Couple 999k'),'Sửa ngay thì chỉ 1 tin');
 // Chia 2 người: chỉ ghi tên người được chia, tổng tháng ghi từng người.
 $d=$book(1170,'');$tip($d,'60k');tip_split_save($a,['month'=>$month,'items'=>[['id'=>$d,'users'=>[(int)$cuong['id'],(int)$huy['id']]]]]);$text=$tick()[0]['text'];if(getenv('SHOW'))echo $text."\n---\n";
 $line=explode("\n",$text)[3];verify(str_contains($line,'+30.000đ')&&!str_contains($line,'Tín')&&str_contains($text,'📸 Khách · OT · 19:30')&&str_contains($text,'👥')&&str_contains($text,'Tín <b>100.000đ</b>'),'Chia 2 người: '.$text);
 // Sheet: nhập trên Sheet cũng báo; dòng được cấp mã mới thì không báo lại.
 $e=$book(700,'Khách Hoa');$tip($e,'30','sheet');$text=$tick()[0]['text'];verify(str_contains($text,'📸 Khách Hoa ·')&&str_contains($text,'Nhập trên Google Sheet'),'Nhập trên Sheet: '.$text);
 $a->run("UPDATE {{shoot_bookings}} SET status='missing' WHERE id=?",[$e]);$e2=$book(700,'Khách Hoa');$tip($e2,'30','sheet');verify($tick()===[],'Dòng Sheet đổi mã không báo lại');
 // Khách cũ quá 7 ngày, lịch bị hủy trước khi gửi, tắt công tắc.
 $q=fn()=>(int)$a->scalar('SELECT COUNT(*) FROM {{telegram_group_outbox}}');$n0=$q();$old=$book(700,'Cũ','699',gmdate('Y-m-d',strtotime($day.'T00:00:00Z')-8*86400));$tip($old,'50k');verify($q()===$n0,'Khách quá 7 ngày không báo');
 $g=$book(720,'Hủy');$tip($g,'50k');$a->run("UPDATE {{shoot_bookings}} SET status='cancelled' WHERE id=?",[$g]);verify($tick()===[],'Lịch hủy không báo');
 $a->run("INSERT INTO {{rule_settings}}(skey,month_from,value,updated_by,updated_at) VALUES('tip_cheer','2026-01',0,?,1)",[$m['id']]);rule_settings_rows(true);$n0=$q();$k=$book(730,'Tắt');$tip($k,'50k');verify($q()===$n0,'Tắt thì không báo');
 // Lưu Tip thật qua popup lịch.
 $a->run("DELETE FROM {{rule_settings}} WHERE skey='tip_cheer'");rule_settings_rows(true);$z=$book(0,'Thật');booking_routes($a,'/bookings/tip',['id'=>$z,'tip'=>'80000','users'=>[(int)$tin['id']]],'POST');$text=$tick()[0]['text'];verify(str_contains($text,'KHÁCH TIP 80.000đ')&&str_contains($text,'💰 Tín <b>+80.000đ</b>'),'Nhập ở popup lịch: '.$text);
 throw new RuntimeException('ROLLBACK_OK');
});}catch(RuntimeException $e){if($e->getMessage()!=='ROLLBACK_OK'){fwrite(STDERR,$e->getMessage()."\n".$e->getTraceAsString()."\n");exit(1);}}
echo "OK tip-cheer: $n kiểm tra\n";
