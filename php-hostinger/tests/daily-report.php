<?php
// Việc hằng ngày: chọn nguồn ảnh (camera / thư viện) và gửi báo cáo kèm ảnh qua Telegram (24/12/2026).
foreach(['bootstrap','telegram','bookings','people-finance','tasks'] as $f)require_once __DIR__.'/../site/nhansu-private/lib/'.$f.'.php';
$a=new App('/var/nhansu-private');$n=0;function verify($v,$m){global $n;if(!$v)throw new RuntimeException('FAIL: '.$m);$n++;}
$img=imagecreatetruecolor(400,300);ob_start();imagejpeg($img,null,80);$jpeg='data:image/jpeg;base64,'.base64_encode(ob_get_clean());
try{$a->tx(function()use($a,$jpeg){
 $admin=$a->one("SELECT * FROM {{users}} WHERE role='admin' AND archived=0 ORDER BY id LIMIT 1");$a->user=$admin;$today=local_day(now_ms());
 $a->run("INSERT INTO {{users}}(name,email,password,role,employee_code,notes) VALUES('DR Nhan Vien','dr@rep.test','x','employee','DR-1','')");$emp=$a->one('SELECT * FROM {{users}} WHERE id=LAST_INSERT_ID()');$uid=(int)$emp['id'];
 $a->run('DELETE FROM {{telegram_links}}');$a->run('INSERT INTO {{telegram_links}}(user_id,chat_id,linked_at) VALUES(?,?,?)',[$admin['id'],'sep',1]);$a->run('INSERT INTO {{telegram_links}}(user_id,chat_id,linked_at) VALUES(?,?,?)',[$uid,'nv',1]);
 $a->config['telegram_token']='12345:'.str_repeat('x',30);$sent=[];$okPhoto=true;$tg=new Telegram($a,function($m,$b)use(&$sent,&$okPhoto){$sent[]=['method'=>$m]+$b;return ['ok'=>$m==='sendMessage'||$okPhoto,'result'=>['message_id'=>1]];});support_telegram($tg);
 $tick=function(int $plus=0)use($a,$tg,&$sent){$sent=[];daily_report_telegram_tick($a,now_ms()+$plus,$tg);return $sent;};
 $mk=fn($t,$x)=>task_routes($a,'/tasks/templates',['user_id'=>$uid,'title'=>$t,'require_photo'=>3]+$x,'POST')[1]['id'];
 $list=fn($id)=>array_column(task_routes($a,'/tasks',[],'GET')[1]['templates'],null,'id')[$id];$task=fn($id)=>$a->scalar('SELECT id FROM {{tasks}} WHERE template_id=? AND task_day=?',[$id,$today]);
 $done=function($tid,$count,$note='')use($a,$emp,$admin,$jpeg){$a->user=$emp;task_routes($a,'/tasks/'.$tid.'/done',['note'=>$note,'photos'=>array_fill(0,$count,$jpeg)],'POST');$a->user=$admin;};
 $old=$mk('Việc kiểu cũ',[]);verify((int)$list($old)['photo_library']===0&&(int)$list($old)['tele_report']===0,'Không chọn gì: camera như cũ, không gửi Telegram');
 $d=$mk('Dọn phòng chụp',['photo_library'=>true,'tele_report'=>true]);verify((int)$list($d)['photo_library']===1&&(int)$list($d)['tele_report']===1,'Lưu 2 tùy chọn');
 $a->user=$emp;$r=array_column(task_routes($a,'/tasks',[],'GET')[1]['rows'],null,'id')[$task($d)];$a->user=$admin;verify((int)$r['photo_library']===1&&(int)$r['tele_report']===1,'Nhân viên nhận tùy chọn khi báo xong');
 verify($tick()===[],'Chưa xong thì không gửi');$done($task($old),3);verify($tick()===[],'Không tick thì không gửi');
 $done($task($d),3,'Thiếu 1 bóng đèn');$s=$tick();verify(count($s)===1&&$s[0]['method']==='sendMediaGroup'&&$s[0]['chat_id']==='sep'&&$s[0]['count']===3,'Gửi Admin một album đủ 3 ảnh, không gửi nhân viên');
 $c=$s[0]['media'][0]['caption'];verify(str_contains($c,'DR Nhan Vien đã xong')&&str_contains($c,'Dọn phòng chụp')&&str_contains($c,'Thiếu 1 bóng đèn')&&str_contains($c,'3 ảnh')&&!isset($s[0]['media'][1]['caption']),'Nội dung: '.$c);
 verify($tick()===[],'Không gửi lặp');
 $a->user=$emp;task_routes($a,'/tasks/'.$task($d).'/undo',[],'POST');$a->user=$admin;$done($task($d),4);$s=$tick();verify(count($s)===1&&$s[0]['count']===4,'Hoàn tác rồi báo lại thì gửi lại');
 $v=$list($d);task_routes($a,'/tasks/templates/'.$d.'/edit',['version'=>$v['version'],'title'=>$v['title'],'require_photo'=>2],'POST');verify((int)$list($d)['photo_library']===1&&(int)$list($d)['tele_report']===1,'Đổi nhanh số ảnh thì giữ tùy chọn');
 $v=$list($old);task_routes($a,'/tasks/templates/'.$old.'/edit',['version'=>$v['version'],'title'=>$v['title'],'require_photo'=>3,'tele_report'=>true],'POST');$a->run('UPDATE {{task_recipients}} SET done_at=done_at-5000 WHERE task_id=?',[$task($old)]);verify($tick()===[],'Tick sau khi đã xong thì không gửi việc cũ');
 $e=$mk('Ảnh lỗi',['tele_report'=>true]);$done($task($e),3);$okPhoto=false;$s=$tick();verify(end($s)['method']==='sendMessage'&&str_contains(end($s)['text'],'Ảnh lỗi'),'Gửi ảnh lỗi thì vẫn báo bằng chữ');$okPhoto=true;
 $z=task_routes($a,'/tasks/templates',['user_id'=>$uid,'title'=>'Không cần ảnh','require_photo'=>0,'tele_report'=>true],'POST')[1]['id'];$done($task($z),0);$s=$tick();verify(count($s)===1&&$s[0]['method']==='sendMessage','Không ảnh thì gửi chữ');
 $o=$mk('Một ảnh',['tele_report'=>true]);$a->run('UPDATE {{tasks}} SET require_photo=1 WHERE id=?',[$task($o)]);$done($task($o),1);$s=$tick();verify(count($s)===1&&$s[0]['method']==='sendPhoto','Một ảnh thì gửi ảnh đơn');
 $l=$mk('Trễ quá',['tele_report'=>true]);$done($task($l),3);verify($tick(4*3600000)===[],'Quá 3 tiếng không gửi dồn');
 task_routes($a,'/tasks/templates/'.$e.'/delete',['version'=>$list($e)['version']],'POST');verify(!$a->one('SELECT 1 FROM {{task_template_options}} WHERE template_id=?',[$e]),'Xóa việc thì xóa tùy chọn');
 // Cần ảnh, số lượng tùy nhân viên.
 $any=task_routes($a,'/tasks/templates',['user_id'=>$uid,'title'=>'Mấy ảnh cũng được','require_photo'=>1,'photo_any'=>true,'tele_report'=>true],'POST')[1]['id'];verify((int)$list($any)['photo_any']===1&&(int)$list($any)['require_photo']===1,'Lưu Cần ảnh không định số');
 $err='';try{$done($task($any),0);}catch(HttpError $x){$err=$x->getMessage();$a->user=$admin;}verify(str_contains($err,'bắt buộc'),'Không có ảnh thì chưa báo xong được');
 $err='';try{$done($task($any),21);}catch(HttpError $x){$err=$x->getMessage();$a->user=$admin;}verify(str_contains($err,'tối đa 20'),'Tối đa 20 ảnh');
 $tick();$done($task($any),13);$s=$tick();verify(array_column($s,'count')===[10,3],'13 ảnh: nhận hết, Telegram đủ 2 album ('.json_encode(array_column($s,'count')).')');
 $v=$list($any);task_routes($a,'/tasks/templates/'.$any.'/edit',['version'=>$v['version'],'title'=>$v['title'],'require_photo'=>3],'POST');verify((int)$list($any)['photo_any']===0&&(int)$list($any)['require_photo']===3,'Đổi sang 3 ảnh thì về kiểu đếm số');
 throw new RuntimeException('ROLLBACK');});}catch(RuntimeException $e){if($e->getMessage()!=='ROLLBACK')throw $e;}
echo "PASS $n daily report checks\n";
