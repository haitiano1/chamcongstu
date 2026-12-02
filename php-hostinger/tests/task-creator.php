<?php
// Quyền Tạo Task / Nhắc nhở cho nhân viên (chủ dự án yêu cầu 02/12/2026). Chạy trong giao dịch rồi hoàn tác.
foreach(['bootstrap','telegram','bookings','people-finance','tasks'] as $f)require_once __DIR__.'/../site/nhansu-private/lib/'.$f.'.php';
$a=new App('/var/nhansu-private');$n=0;function verify($v,$message){global $n;if(!$v)throw new RuntimeException('FAIL: '.$message);$n++;}
function denied(callable $fn,string $want,string $message){try{$fn();}catch(HttpError $e){verify(str_contains($e->getMessage(),$want),$message.' ('.$e->getMessage().')');return;}verify(false,$message.' (không bị chặn)');}
try{$a->tx(function()use($a){
 $admin=$a->one("SELECT * FROM {{users}} WHERE role='admin' AND archived=0 ORDER BY id LIMIT 1");
 $emps=$a->all("SELECT * FROM {{users}} WHERE role='employee' AND archived=0 AND status!='inactive' ORDER BY id LIMIT 3");verify(count($emps)>=3,'Cần 3 nhân viên');[$giver,$other,$third]=$emps;
 $a->run('DELETE FROM {{task_creators}}');$a->user=$admin;
 // Cấp quyền trong hồ sơ.
 save_user_grants($a,(int)$giver['id'],'employee',['tasks'=>true]);verify(isset(user_grants($a)['tasks'][(int)$giver['id']]),'Admin cấp quyền Tạo Task');
 $adminTask=task_routes($a,'/tasks',['kind'=>'task','title'=>'Việc Admin giao','audience'=>'people','user_ids'=>[(int)$other['id']]],'POST')[1]['id'];
 // Chưa có quyền.
 $a->user=$other;denied(fn()=>task_routes($a,'/tasks',['kind'=>'task','title'=>'Thử giao','audience'=>'people','user_ids'=>[(int)$third['id']]],'POST'),'chưa được Admin cấp quyền','Chưa cấp quyền thì không giao được');
 $list=task_routes($a,'/tasks',[],'GET')[1];verify(!$list['can_give']&&$list['people']===[],'Chưa có quyền: không có danh sách người nhận');
 // Có quyền.
 $a->user=$giver;$list=task_routes($a,'/tasks',[],'GET')[1];verify($list['can_give']&&count($list['people'])>0,'Có quyền: có danh sách người nhận');
 $id=task_routes($a,'/tasks',['kind'=>'task','title'=>'Dọn phòng chụp','audience'=>'people','user_ids'=>[(int)$other['id']],'require_review'=>true],'POST')[1]['id'];
 $nid=task_routes($a,'/tasks',['kind'=>'notice','title'=>'Mai họp 8h30','audience'=>'all'],'POST')[1]['id'];
 $recips=array_map('intval',array_column($a->all('SELECT user_id FROM {{task_recipients}} WHERE task_id=?',[$nid]),'user_id'));verify(!in_array((int)$giver['id'],$recips,true)&&in_array((int)$other['id'],$recips,true),'@all không gồm người giao');
 $rows=array_column(task_routes($a,'/tasks',[],'GET')[1]['rows'],null,'id');
 verify(isset($rows[$id])&&$rows[$id]['own']&&$rows[$id]['recipients']===[$other['name']]&&$rows[$id]['total']==1,'Thấy việc mình giao kèm tiến độ');
 verify(!isset($rows[$adminTask]),'Không thấy việc Admin giao cho người khác');
 $detail=task_routes($a,'/tasks/'.$id,[],'GET')[1];verify($detail['can_manage']&&count($detail['audit'])>0,'Chi tiết việc mình giao: quản lý được');
 denied(fn()=>task_routes($a,'/tasks/'.$adminTask,[],'GET'),'không có quyền xem','Không xem việc người khác giao');
 denied(fn()=>task_routes($a,'/tasks/'.$adminTask.'/cancel',['reason'=>'x','version'=>1],'POST'),'người giao việc','Không hủy việc người khác giao');
 // Sửa hạn, duyệt, xóa việc của mình.
 $t=$a->one('SELECT * FROM {{tasks}} WHERE id=?',[$id]);task_routes($a,'/tasks/'.$id.'/due',['due_at'=>now_ms()+86400000,'version'=>(int)$t['version']],'POST');verify($a->scalar('SELECT due_at FROM {{tasks}} WHERE id=?',[$id])!==null,'Chỉnh hạn việc mình giao');
 $a->user=$other;task_routes($a,'/tasks/'.$id.'/done',['note'=>''],'POST');
 $a->user=$giver;task_routes($a,'/tasks/'.$id.'/review',['user_id'=>(int)$other['id'],'decision'=>'approve'],'POST');verify($a->scalar('SELECT review_state FROM {{task_recipients}} WHERE task_id=? AND user_id=?',[$id,$other['id']])==='approved','Người giao duyệt việc mình giao');
 $t=$a->one('SELECT * FROM {{tasks}} WHERE id=?',[$nid]);task_routes($a,'/tasks/'.$nid.'/delete',['version'=>(int)$t['version']],'POST');verify($a->scalar('SELECT status FROM {{tasks}} WHERE id=?',[$nid])==='deleted','Xóa việc mình giao');
 // Không có Việc hằng ngày.
 denied(fn()=>task_routes($a,'/tasks/templates',['title'=>'abc','require_photo'=>0,'user_id'=>(int)$other['id']],'POST'),'','Nhân viên không tạo Việc hằng ngày');
 // Bỏ quyền: không quản lý việc cũ nữa.
 $a->user=$admin;save_user_grants($a,(int)$giver['id'],'employee',['tasks'=>false]);$a->user=$giver;
 denied(fn()=>task_routes($a,'/tasks/'.$id,[],'GET'),'không có quyền xem','Bỏ quyền thì không xem việc đã giao');
 throw new RuntimeException('ROLLBACK');
});}catch(RuntimeException $e){if($e->getMessage()!=='ROLLBACK')throw $e;}
echo "PASS $n task creator checks: grant, create, own list, edit/review/delete own, no others\n";
