<?php
// Việc hằng ngày loại tiền mặt (chủ dự án yêu cầu 02/12/2026): chỉ giao khi hôm nay có lịch ghi Tiền mặt. Chạy trong giao dịch rồi hoàn tác.
foreach(['bootstrap','telegram','bookings','people-finance','tasks'] as $f)require_once __DIR__.'/../site/nhansu-private/lib/'.$f.'.php';
$a=new App('/var/nhansu-private');$n=0;function verify($v,$message){global $n;if(!$v)throw new RuntimeException('FAIL: '.$message);$n++;}
function denied(callable $fn,string $want,string $message){try{$fn();}catch(HttpError $e){verify(str_contains($e->getMessage(),$want),$message.' ('.$e->getMessage().')');return;}verify(false,$message.' (không bị chặn)');}
try{$a->tx(function()use($a){
 $admin=$a->one("SELECT * FROM {{users}} WHERE role='admin' AND archived=0 ORDER BY id LIMIT 1");$a->user=$admin;$today=local_day(now_ms());
 $emp=$a->one("SELECT * FROM {{users}} WHERE role='employee' AND archived=0 AND status!='inactive' ORDER BY id LIMIT 1");$uid=(int)$emp['id'];
 $a->run("UPDATE {{shoot_bookings}} SET status='deleted' WHERE shoot_day=?",[$today]);$a->run('UPDATE {{task_templates}} SET active=0 WHERE user_id=?',[$uid]);
 $tid=task_routes($a,'/tasks/templates',['user_id'=>$uid,'title'=>'Chụp phong bì tiền mặt cuối ngày','require_photo'=>1,'cash_only'=>true],'POST')[1]['id'];
 verify((int)$a->scalar('SELECT cash_only FROM {{task_templates}} WHERE id=?',[$tid])===1,'Lưu ô chỉ khi có tiền mặt');
 $mine=fn()=>array_column(daily_tasks_today($a,$uid),'title');
 verify(!in_array('Chụp phong bì tiền mặt cuối ngày',$mine(),true),'Chưa có khách tiền mặt: không giao');
 $bid=uuid_v4();$a->run("INSERT INTO {{shoot_bookings}}(id,source_sheet,source_tab,source_row,shoot_day,minutes,package_label,customer_name,customer_phone,main_alias,support_alias,note,payment_label,status,created_at,updated_at) VALUES(?,'T','Tháng 12',2,?,600,'699','Khách','','HUY','CƯỜNG','','Chuyển khoản','active',0,0)",[$bid,$today]);
 verify(!in_array('Chụp phong bì tiền mặt cuối ngày',$mine(),true),'Toàn chuyển khoản: không giao');
 $a->run("UPDATE {{shoot_bookings}} SET payment_label='Tiền mặt' WHERE id=?",[$bid]);
 verify(in_array('Chụp phong bì tiền mặt cuối ngày',$mine(),true),'Có khách tiền mặt: giao việc');
 $a->user=$emp;denied(fn()=>daily_tasks_block_checkout($a,['type'=>'out','shift'=>'day_second']),'Chụp phong bì','Chưa chụp thì khóa chấm ra Ca 2');
 $a->run("UPDATE {{shoot_bookings}} SET payment_label='Chuyển khoản' WHERE id=?",[$bid]);
 verify(!in_array('Chụp phong bì tiền mặt cuối ngày',$mine(),true),'Đổi hết sang chuyển khoản: ẩn việc');
 daily_tasks_block_checkout($a,['type'=>'out','shift'=>'day_second']);verify(true,'Ẩn rồi thì không khóa');
 $a->run("UPDATE {{shoot_bookings}} SET payment_label='Tiền mặt' WHERE id=?",[$bid]);
 verify(in_array('Chụp phong bì tiền mặt cuối ngày',$mine(),true),'Có tiền mặt lại: mở lại việc');
 verify((int)$a->scalar("SELECT COUNT(*) FROM {{tasks}} WHERE template_id=? AND task_day=?",[$tid,$today])===1,'Không tạo trùng');
 // Báo xong: bắt nhập số tiền, Telegram Admin + Quản lý kèm ảnh, số tiền, ghi chú, danh sách khách tiền mặt.
 $a->run('DELETE FROM {{telegram_links}}');$a->config['telegram_token']='12345:'.str_repeat('x',30);
 $sent=[];support_telegram(new Telegram($a,function($method,$b)use(&$sent){$sent[]=['method'=>$method]+$b;return ['ok'=>true,'result'=>['message_id'=>1]];}));
 $admins=array_map('intval',array_column($a->all("SELECT id FROM {{users}} WHERE role IN ('admin','manager') AND archived=0 AND status!='inactive'"),'id'));
 foreach([...$admins,$uid] as $x)$a->run('INSERT INTO {{telegram_links}}(user_id,chat_id,linked_at) VALUES(?,?,?)',[$x,'chat-'.$x,now_ms()]);
 $task=$a->scalar("SELECT id FROM {{tasks}} WHERE template_id=? AND task_day=?",[$tid,$today]);
 $img=imagecreatetruecolor(300,200);ob_start();imagejpeg($img,null,80);$jpg='data:image/jpeg;base64,'.base64_encode(ob_get_clean());
 $a->user=$emp;denied(fn()=>task_routes($a,'/tasks/'.$task.'/done',['note'=>'','photos'=>[$jpg]],'POST'),'Nhập tổng số tiền mặt','Thiếu số tiền thì chặn');
 task_routes($a,'/tasks/'.$task.'/done',['note'=>'Thiếu 50k khách Lan trả sau','photos'=>[$jpg],'cash_amount'=>1500000],'POST');
 verify((int)$a->scalar('SELECT cash_amount FROM {{task_recipients}} WHERE task_id=? AND user_id=?',[$task,$uid])===1500000,'Lưu số tiền');
 $photos=array_values(array_filter($sent,fn($x)=>$x['method']==='sendPhoto'));verify(count($photos)===count($admins),'Gửi ảnh cho '.count($admins).' Admin/Quản lý: '.count($photos));
 $cap=$photos[0]['caption']??'';verify(str_contains($cap,'1.500.000đ')&&str_contains($cap,'Thiếu 50k')&&str_contains($cap,'10:00 Khách')&&str_contains($cap,$emp['name']),'Nội dung tin: '.$cap);
 verify(!in_array('chat-'.$uid,array_column($sent,'chat_id'),true),'Không gửi cho người làm');
 $row=array_values(array_filter(task_routes($a,'/tasks',[],'GET')[1]['rows'],fn($r)=>$r['id']===$task))[0];verify((int)$row['cash_only']===1&&(int)$row['my_cash_amount']===1500000,'Danh sách việc có cờ tiền mặt + số tiền');
 task_routes($a,'/tasks/'.$task.'/undo',[],'POST');verify($a->scalar('SELECT cash_amount FROM {{task_recipients}} WHERE task_id=? AND user_id=?',[$task,$uid])===null,'Hoàn tác thì xóa số tiền');
 // Tắt ô tiền mặt thì giao mọi ngày.
 $a->user=$admin;$v=(int)$a->scalar('SELECT version FROM {{task_templates}} WHERE id=?',[$tid]);
 task_routes($a,'/tasks/templates/'.$tid.'/edit',['version'=>$v,'title'=>'Chụp phong bì tiền mặt cuối ngày','require_photo'=>1,'cash_only'=>false],'POST');
 $a->run("UPDATE {{shoot_bookings}} SET payment_label='Chuyển khoản' WHERE id=?",[$bid]);
 verify(in_array('Chụp phong bì tiền mặt cuối ngày',$mine(),true),'Bỏ tick tiền mặt: giao như việc thường');
 // Cài sẵn cho Cường.
 $a->run("DELETE FROM {{meta}} WHERE `key`='cash_task_seeded'");daily_tasks_cash_seed($a);
 $c=array_values(array_filter($a->all("SELECT id,name FROM {{users}} WHERE archived=0 AND status!='inactive' AND role='employee'"),fn($p)=>str_ends_with(task_fold($p['name']),'cuong')));
 if(count($c)===1)verify((int)$a->scalar('SELECT cash_only FROM {{task_templates}} WHERE user_id=? AND title=?',[$c[0]['id'],TASK_CASH_SEED[1]])===1,'Cài sẵn việc tiền mặt cho Cường');
 throw new RuntimeException('ROLLBACK');
});}catch(RuntimeException $e){if($e->getMessage()!=='ROLLBACK')throw $e;}
echo "PASS $n daily cash task checks: only on cash days, hide/reopen, checkout lock, amount + Telegram, seed\n";
