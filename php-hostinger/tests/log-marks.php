<?php
// Lưu ý cuối tháng trên Event log (24/12/2026). Chạy trong giao dịch rồi hoàn tác.
foreach(['bootstrap','telegram','bookings','studio-rules','people-finance'] as $f)if(is_file($p=__DIR__.'/../site/nhansu-private/lib/'.$f.'.php'))require_once $p;
$a=new App('/var/nhansu-private');$n=0;function verify($v,$m){global $n;if(!$v)throw new RuntimeException('FAIL: '.$m);$n++;}
function denied(callable $fn,int $s,string $m){try{$fn();}catch(HttpError $e){verify($e->status===$s,$m.' ('.$e->getMessage().')');return;}verify(false,$m.' (không bị chặn)');}
try{$a->tx(function()use($a){
 $mk=function($k,$role)use($a){$a->run("INSERT INTO {{users}}(name,email,password,role,employee_code,notes) VALUES(?,?,'x',?,?,'')",[$k,"lm.$k@local.test",$role,'LM'.$k]);return $a->one('SELECT * FROM {{users}} WHERE id=LAST_INSERT_ID()');};
 $q=$mk('ql','manager');$h=$mk('huy','employee');$w=$mk('viet','employee');$a->run('INSERT INTO {{event_log_recorders}} VALUES(?,?,1)',[$w['id'],$q['id']]);
 $go=function(array $u,string $p,array $b=[],string $m='POST')use($a){$a->user=$u;return log_routes($a,$p,$b,$m)[1];};
 $new=function(array $u,?array $about,bool $mark,string $day='2025-05-03')use($go){$id=uuid_v4();$go($u,'/event-log',['id'=>$id,'user_id'=>$about?(int)$about['id']:null,'event_date'=>$day,'category'=>'absence','description'=>'Off ca đột xuất '.$id,'offense'=>1]+($mark?['month_mark'=>true]:[])+($about?[]:['offense'=>0]));return $id;};
 $list=function(array $u,string $m='2025-05')use($go){$_GET=['month'=>$m];return $go($u,'/event-log/marks',[],'GET');};
 $a1=$new($q,$h,true);$a2=$new($q,$h,false,'2025-05-20');$old=$new($q,$h,true,'2025-04-02');$r=$list($q);verify(array_column($r['rows'],'id')===[$a1],'Chỉ ra log đã tick');verify($r['other']===[['month'=>'2025-04','n'=>1]]||(int)$r['other'][0]['n']===1,'Báo tháng khác còn sót');
 $pts=(int)$a->scalar('SELECT points FROM {{event_log}} WHERE id=?',[$a1]);$go($q,"/event-log/$a2/mark",['on'=>true]);verify(count($list($q)['rows'])===2,'Tick sau khi ghi');$go($q,"/event-log/$a2/mark",['on'=>false]);verify(count($list($q)['rows'])===1,'Bỏ tick');
 $go($q,"/event-log/$a1/mark-done",['on'=>true,'note'=>'Đã nhắc']);$x=$list($q)['rows'][0];verify($x['mark_done_name']==='ql'&&$x['mark_done_note']==='Đã nhắc','Đã xem xét');verify((int)$a->scalar('SELECT points FROM {{event_log}} WHERE id=?',[$a1])===$pts,'Không đổi điểm');
 $go($q,"/event-log/$a1/mark-done",['on'=>false]);verify($list($q)['rows'][0]['mark_done_at']===null,'Mở lại');
 denied(fn()=>$list($h),403,'Nhân viên thường không xem');denied(fn()=>$go($h,"/event-log/$a1/mark",['on'=>false]),403,'Nhân viên thường không gỡ');denied(fn()=>$go($w,"/event-log/$a1/mark-done",['on'=>true]),403,'Người ghi log không duyệt xem xét');
 $me=$new($q,$w,true);denied(fn()=>$go($w,"/event-log/$me/mark",['on'=>false]),403,'Không gỡ log về mình');
 $_GET=['period'=>'month','month'=>'2025-05'];$r=$go($q,'/event-log',[],'GET');verify(is_array($r['marks'])&&array_column($r['rows'],'marked_at','id')[$a1]!==null,'Danh sách có cờ');$r=$go($h,'/event-log',[],'GET');verify($r['marks']===null&&!array_key_exists('marked_at',$r['rows'][0]),'Nhân viên không thấy cờ');
 $v=(int)$a->scalar('SELECT version FROM {{event_log}} WHERE id=?',[$a1]);$go($q,"/event-log/$a1/delete",['version'=>$v,'note'=>'Ghi nhầm']);verify(!in_array($a1,array_column($list($q)['rows'],'id'),true),'Log xóa thì mất khỏi tổng hợp');
 throw new RuntimeException('ROLLBACK');
});}catch(RuntimeException $e){if($e->getMessage()!=='ROLLBACK')throw $e;}
echo "PASS $n log mark checks\n";
