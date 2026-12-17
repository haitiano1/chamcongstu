<?php
// Nhắc việc có hạn sau khi chấm vào (09/12/2026): /me deadlineTasks + Telegram một lần mỗi ngày sau lượt tự chấm vào đầu tiên. Chạy trong giao dịch rồi hoàn tác.
foreach(['bootstrap','telegram','tasks','bookings','people-finance'] as $f)require_once __DIR__.'/../site/nhansu-private/lib/'.$f.'.php';
$a=new App('/var/nhansu-private');$n=0;function verify($v,$m){global $n;if(!$v)throw new RuntimeException('FAIL: '.$m);$n++;}
class FakeTg extends Telegram {public array $sent=[];public function __construct(){}public function configured(): bool {return true;}public function call(string $method,array $b=[]): mixed {$this->sent[]=$b;return [];}}
class Rollback extends Exception {}
try{$a->tx(function()use($a){
 $emp=finance_people($a)[0];$uid=(int)$emp['id'];$now=now_ms();$admin=(int)$a->scalar("SELECT id FROM {{users}} WHERE role='admin' ORDER BY id LIMIT 1");
 $a->run('UPDATE {{task_recipients}} SET done_at=? WHERE user_id=? AND done_at IS NULL',[$now,$uid]);$a->run('UPDATE {{task_recipients}} SET seen_at=? WHERE user_id=? AND seen_at IS NULL',[$now,$uid]);
 $mk=function(string $kind,string $title,?int $due)use($a,$uid,$admin,$now){$id=uuid_v4();$a->run("INSERT INTO {{tasks}}(id,kind,title,body,due_at,audience,cancel_reason,created_by,created_at,updated_by,updated_at) VALUES(?,?,?,'',?,'users','',?,?,?,?)",[$id,$kind,$title,$due,$admin,$now,$admin,$now]);
  $a->run("INSERT INTO {{task_recipients}}(task_id,user_id,done_note) VALUES(?,?,'')",[$id,$uid]);return $id;};
 $later=$mk('task','Chỉnh ảnh album cưới',$now+3*86400000);$over=$mk('reminder','Nộp báo cáo',$now-2*86400000);$mk('task','Không hạn',null);$done=$mk('task','Đã xong',$now+86400000);
 $a->run('UPDATE {{task_recipients}} SET done_at=? WHERE task_id=?',[$now,$done]);
 $list=task_deadlines($a,$uid);$ids=array_column($list,'id');
 verify($ids===[$over,$later],'Chỉ việc có hạn chưa xong, xếp theo hạn: '.json_encode(array_column($list,'title')));
 verify(str_contains(task_deadline_line($list[1],$now),'còn 3 ngày')&&str_contains(task_deadline_line($list[0],$now),'QUÁ HẠN 2 ngày'),'Ghi còn / quá hạn');
 $tg=new FakeTg();$chat=$a->scalar('SELECT chat_id FROM {{telegram_links}} WHERE user_id=?',[$uid]);
 if(!$chat){$a->run("INSERT INTO {{telegram_links}}(user_id,chat_id,linked_at) VALUES(?,?,?)",[$uid,'999',$now]);}
 $a->run("DELETE FROM {{telegram_deliveries}} WHERE user_id=? AND kind='taskdl'",[$uid]);
 task_deadline_telegram_tick($a,$now,$tg);$mine=array_filter($tg->sent,fn($b)=>str_contains($b['text'],'Chỉnh ảnh album cưới'));
 $hasIn=(bool)$a->one("SELECT id FROM {{events}} WHERE user_id=? AND type='in' AND source='self' AND time>=?",[$uid,day_time(local_day($now))]);
 if(!$hasIn){verify(!$mine,'Chưa chấm vào thì không nhắn');
  $a->run("INSERT INTO {{events}}(user_id,type,time,shift,work_date,source,recorded_by,recorded_at,reason) VALUES(?,'in',?,'day_first',?,'self',?,?,'')",[$uid,$now-60000,local_day($now),$uid,$now]);
  task_deadline_telegram_tick($a,$now,$tg);$mine=array_filter($tg->sent,fn($b)=>str_contains($b['text'],'Chỉnh ảnh album cưới'));}
 verify(count($mine)===1,'Chấm vào rồi thì nhắn 1 lần');
 task_deadline_telegram_tick($a,$now+60000,$tg);verify(count(array_filter($tg->sent,fn($b)=>str_contains($b['text'],'Chỉnh ảnh album cưới')))===1,'Không nhắn lặp trong ngày');
 throw new Rollback();
});}catch(Rollback){}
echo "PASS $n task deadline remind checks\n";
