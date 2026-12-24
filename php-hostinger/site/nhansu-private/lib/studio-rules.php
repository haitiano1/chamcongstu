<?php
declare(strict_types=1);
// Luật Studio: mọi người xem; chỉ Admin tạo/sửa/ngừng áp dụng; Admin và Quản lý xóa được.
// Xóa là xóa mềm (status=deleted): ẩn với mọi người, giữ dòng và lịch sử trước/sau; Event log cũ vẫn giữ mã/tên đã lưu.
// Điểm là điểm KPI trừ, không tự quy đổi thành tiền.
function studio_rule_input(array $b): array {
 $code=strtoupper(trim((string)($b['code']??'')));if(!preg_match('/^[A-Z0-9][A-Z0-9._-]{1,29}$/D',$code))fail('Mã lỗi gồm 2–30 ký tự: chữ không dấu, số, dấu gạch. Ví dụ NG-01.');
 $points=$b['points']??null;if(!is_int($points)||$points<0||$points>10000)fail('Điểm KPI trừ là số từ 0 đến 10000.');
 return ['code'=>$code,'name'=>input_text($b['name']??null,'Tên lỗi',2,200),'category'=>input_text($b['category']??null,'Loại luật',2,100),'content'=>input_text($b['content']??'','Nội dung',0,5000),'points'=>$points];
}
// Chọn luật khi ghi Event log: điểm lấy đúng theo luật (luật đang áp dụng), lưu kèm mã và tên lúc ghi.
function studio_rule_pick(App $a,array $b): ?array {
 $id=$b['rule_id']??null;if($id===null||$id==='')return null;
 $r=$a->one("SELECT id,code,name,points FROM {{studio_rules}} WHERE id=? AND status='active'",[entry_uuid($id)]);if(!$r)fail('Luật đã chọn không còn áp dụng. Tải lại.',409);return $r;
}
function studio_rule_free_code(App $a,string $code,?string $except=null): void {
 $hit=$a->one('SELECT id,status FROM {{studio_rules}} WHERE code=?'.($except?' AND id<>?':''),$except?[$code,$except]:[$code]);if(!$hit)return;
 if($hit['status']!=='deleted')fail('Mã lỗi '.$code.' đã có. Mỗi lỗi cần một mã riêng.',409);
 $a->run('UPDATE {{studio_rules}} SET code=? WHERE id=?',[substr($code,0,21).'~'.substr($hit['id'],0,8),$hit['id']]);
}
function studio_rule_audit(App $a,string $id,string $action,?array $before,?array $after,string $note=''): void {
 $a->run('INSERT INTO {{studio_rule_audit}}(rule_id,actor_id,action,before_json,after_json,note,time) VALUES(?,?,?,?,?,?,?)',[$id,$a->user['id'],$action,$before===null?null:json_encode($before,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),$after===null?null:json_encode($after,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),$note,now_ms()]);
}
// Vai trò trong Studio (chủ dự án yêu cầu 24/12/2026): chức vụ (users.job_title, chung với hồ sơ) + các công việc chính của từng nhân viên. Chỉ để xem, không tick,
// không khóa chấm công, không KPI. Nhân viên chỉ thấy của mình; Admin, Quản lý và nhân viên được Admin tick Sửa vai trò
// (role_editors, hồ sơ → Cấp quyền) thấy và sửa mọi Nhân viên.
// Ai xem được (Quản lý studio, meta role_view): own = chỉ bản thân (mặc định), studio = nhân viên xem được của mọi Nhân viên; quyền sửa không đổi.
function role_can_edit(App $a): bool {return in_array($a->user['role'],['admin','manager'],true)||$a->user['role']==='employee'&&(bool)$a->one('SELECT user_id FROM {{role_editors}} WHERE user_id=?',[$a->user['id']]);}
// Cho /me: tab Studio → Vai trò chỉ hiện khi edit; nhân viên xem vai trò của mình ở popup avatar. unseen = vừa được người khác ghi / sửa mà chưa mở xem
// (chấm đỏ trên avatar + khung nhắc ở Chấm công).
function role_duty_me(App $a): array {
 $me=(int)$a->user['id'];$out=['edit'=>role_can_edit($a),'studio'=>$a->meta('role_view')==='studio','title'=>(string)($a->user['job_title']??''),'duties'=>[],'version'=>0,'unseen'=>false];if($a->user['role']!=='employee')return $out;
 $d=$a->one('SELECT duties,version,updated_by FROM {{role_duties}} WHERE user_id=?',[$me]);if(!$d)return $out;$out['duties']=json_decode($d['duties'],true)?:[];$out['version']=(int)$d['version'];
 $out['unseen']=$out['duties']&&(int)$d['updated_by']!==$me&&(int)$a->scalar('SELECT version FROM {{role_seen}} WHERE user_id=?',[$me])<$out['version'];return $out;
}
function role_duty_routes(App $a,string $path,array $b,string $method): array {
 $manager=role_can_edit($a);$view=$a->meta('role_view')==='studio'?'studio':'own';$all=$manager||$view==='studio';
 if($path==='/role-duties/view'&&$method==='POST'){$a->requireAdmin();$v=$b['view']??null;if(!in_array($v,['own','studio'],true))fail('Chọn ai xem được vai trò.');$a->meta('role_view',$v);$a->audit($a->user['id'],'role_view:'.$v);return [200,['view'=>$v]];}
 if($path==='/role-duties/seen'&&$method==='POST'){$v=$b['version']??null;if(!is_int($v)||$v<1)fail('Phiên bản không hợp lệ.');$a->run('INSERT INTO {{role_seen}} VALUES(?,?,?) ON DUPLICATE KEY UPDATE version=GREATEST(version,VALUES(version)),seen_at=VALUES(seen_at)',[$a->user['id'],$v,now_ms()]);return [200,['ok'=>true]];}
 if($path==='/role-duties'&&$method==='GET'){
  $rows=$a->all("SELECT u.id,u.name,u.job_title,COALESCE(d.duties,'[]') duties,COALESCE(d.version,0) version,d.updated_at FROM {{users}} u LEFT JOIN {{role_duties}} d ON d.user_id=u.id WHERE u.role='employee' AND u.archived=0 AND u.status!='inactive'".($all?'':' AND u.id=?').' ORDER BY '.($manager?'':'u.id=? DESC,').'u.name',$manager?[]:($all?[$a->user['id']]:[$a->user['id'],$a->user['id']]));
  foreach($rows as &$r)$r['duties']=json_decode($r['duties'],true)?:[];unset($r);return [200,['rows'=>$rows,'can_edit'=>$manager,'view'=>$view]];
 }
 if(preg_match('~^/role-duties/(\d+)$~D',$path,$m)&&$method==='POST'){
  if(!$manager)fail('Bạn chưa được cấp quyền Sửa vai trò.',403);$uid=(int)$m[1];$u=$a->one("SELECT id,job_title FROM {{users}} WHERE id=? AND role='employee' AND archived=0 AND status!='inactive'",[$uid]);if(!$u)fail('Chọn nhân viên đang làm.',404);
  $title=input_text($b['job_title']??'','Chức vụ',0,150);$list=$b['duties']??null;if(!is_array($list)||!array_is_list($list)||count($list)>50)fail('Tối đa 50 công việc chính.');
  $list=array_values(array_filter(array_map(fn($x)=>input_text($x,'Công việc chính',0,300),$list),fn($x)=>$x!==''));
  $old=$a->one('SELECT duties,version FROM {{role_duties}} WHERE user_id=?',[$uid]);if(($b['version']??null)!==(int)($old['version']??0))fail('Vai trò này vừa được người khác sửa. Tải lại rồi sửa tiếp.',409);
  if($title===$u['job_title']&&$list===(json_decode($old['duties']??'[]',true)?:[]))fail('Chưa có thay đổi nào.');
  $a->run('UPDATE {{users}} SET job_title=? WHERE id=?',[$title,$uid]);$a->run('INSERT INTO {{role_duties}}(user_id,duties,version,updated_by,updated_at) VALUES(?,?,1,?,?) ON DUPLICATE KEY UPDATE duties=VALUES(duties),version=version+1,updated_by=VALUES(updated_by),updated_at=VALUES(updated_at)',[$uid,json_encode($list,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),$a->user['id'],now_ms()]);
  $a->audit($uid,'role_duties');return [200,['ok'=>true]];
 }
 fail('Không tìm thấy chức năng Vai trò.',404);
}
function studio_rule_routes(App $a,string $path,array $b,string $method): ?array {
 if($path==='/role-duties'||str_starts_with($path,'/role-duties/'))return role_duty_routes($a,$path,$b,$method);
 if($path!=='/studio-rules'&&!str_starts_with($path,'/studio-rules/'))return null;
 $admin=$a->user['role']==='admin';
 if($path==='/studio-rules'&&$method==='GET'){
  if(function_exists('late_rule_seed'))late_rule_seed($a);
  $rows=$a->all('SELECT r.id,r.code,r.name,r.category,r.content,r.points,r.status,r.created_at,r.updated_at,r.version,(SELECT name FROM {{users}} WHERE id=r.updated_by) updater_name FROM {{studio_rules}} r'.($admin?" WHERE r.status!='deleted'":" WHERE r.status='active'").' ORDER BY r.category,r.code');
  return [200,['rows'=>$rows,'categories'=>array_values(array_unique(array_column($rows,'category'))),'can_edit'=>$admin,'can_delete'=>$admin||$a->user['role']==='manager']];
 }
 if(preg_match('~^/studio-rules/([a-f0-9-]{36})/audit$~D',$path,$m)&&$method==='GET'){
  $a->requireAdmin();return [200,['rows'=>$a->all('SELECT x.action,x.before_json,x.after_json,x.note,x.time,u.name actor_name FROM {{studio_rule_audit}} x JOIN {{users}} u ON u.id=x.actor_id WHERE x.rule_id=? ORDER BY x.id DESC',[entry_uuid($m[1])])]];
 }
 if(preg_match('~^/studio-rules/([a-f0-9-]{36})/delete$~D',$path,$m)&&$method==='POST'){
  $a->requireManager();$old=$a->one('SELECT * FROM {{studio_rules}} WHERE id=?',[entry_uuid($m[1])]);if(!$old||$old['status']==='deleted')fail('Không tìm thấy luật hoặc luật đã bị xóa.',404);entry_version($b,$old);
  $a->run("UPDATE {{studio_rules}} SET status='deleted',updated_by=?,updated_at=?,version=version+1 WHERE id=?",[$a->user['id'],now_ms(),$old['id']]);
  studio_rule_audit($a,$old['id'],'deleted',array_intersect_key($old,array_flip(['code','name','category','content','points','status'])),['status'=>'deleted'],input_text($b['note']??'','Lý do xóa',0,500));return [200,['ok'=>true]];
 }
 $a->requireAdmin();
 if($path==='/studio-rules'&&$method==='POST'){
  $r=studio_rule_input($b);studio_rule_free_code($a,$r['code']);
  $id=uuid_v4();$now=now_ms();
  $a->run("INSERT INTO {{studio_rules}}(id,code,name,category,content,points,status,created_by,created_at,updated_by,updated_at) VALUES(?,?,?,?,?,?,'active',?,?,?,?)",[$id,$r['code'],$r['name'],$r['category'],$r['content'],$r['points'],$a->user['id'],$now,$a->user['id'],$now]);
  studio_rule_audit($a,$id,'created',null,$r);return [201,['id'=>$id]];
 }
 if(preg_match('~^/studio-rules/([a-f0-9-]{36})/(edit|archive|restore)$~D',$path,$m)&&$method==='POST'){
  $old=$a->one('SELECT * FROM {{studio_rules}} WHERE id=?',[entry_uuid($m[1])]);if(!$old||$old['status']==='deleted')fail('Không tìm thấy luật.',404);entry_version($b,$old);
  $before=array_intersect_key($old,array_flip(['code','name','category','content','points','status']));
  if($m[2]==='edit'){
   $r=studio_rule_input($b);if($r['code']!==$old['code'])studio_rule_free_code($a,$r['code'],$old['id']);
   if($r===array_intersect_key($before,$r))fail('Chưa có thay đổi nào.');
   $a->run('UPDATE {{studio_rules}} SET code=?,name=?,category=?,content=?,points=?,updated_by=?,updated_at=?,version=version+1 WHERE id=?',[$r['code'],$r['name'],$r['category'],$r['content'],$r['points'],$a->user['id'],now_ms(),$old['id']]);
   studio_rule_audit($a,$old['id'],'edited',$before,$r+['status'=>$old['status']],input_text($b['note']??'','Ghi chú',0,500));return [200,['ok'=>true]];
  }
  $status=$m[2]==='archive'?'archived':'active';if($old['status']===$status)fail('Luật đã ở trạng thái này.',409);
  $a->run('UPDATE {{studio_rules}} SET status=?,updated_by=?,updated_at=?,version=version+1 WHERE id=?',[$status,$a->user['id'],now_ms(),$old['id']]);
  studio_rule_audit($a,$old['id'],$m[2]==='archive'?'archived':'restored',['status'=>$old['status']],['status'=>$status],input_text($b['note']??'','Ghi chú',0,500));return [200,['ok'=>true]];
 }
 fail('Không tìm thấy chức năng Luật Studio.',404);
}
