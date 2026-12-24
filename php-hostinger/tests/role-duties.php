<?php
// Vai trò trong Studio (24/12/2026): Admin / Quản lý ghi, nhân viên chỉ xem của mình.
foreach(['bootstrap','bookings','people-finance','tasks','studio-rules'] as $f)if(is_file($p=__DIR__.'/../site/nhansu-private/lib/'.$f.'.php'))require_once $p;
$a=new App('/var/nhansu-private');$n=0;function verify($v,$m){global $n;if(!$v)throw new RuntimeException('FAIL: '.$m);$n++;}
function denied(callable $fn,string $want){try{$fn();}catch(HttpError $e){verify(str_contains($e->getMessage(),$want),$want.' / '.$e->getMessage());return;}verify(false,'không chặn: '.$want);}
try{$a->tx(function()use($a){
 $admin=$a->one("SELECT * FROM {{users}} WHERE role='admin' AND archived=0 ORDER BY id LIMIT 1");$ids=[];foreach(['A','B'] as $x){$a->run("INSERT INTO {{users}}(name,email,password,role,employee_code,notes) VALUES(?,?,'x','employee',?,'')",['RD '.$x,"rd$x@rep.test",'RD-'.$x]);$ids[$x]=(int)$a->scalar('SELECT LAST_INSERT_ID()');}
 $as=function($id)use($a){$a->user=$a->one('SELECT * FROM {{users}} WHERE id=?',[$id]);};$get=fn()=>studio_rule_routes($a,'/role-duties',[],'GET')[1];$post=fn($id,$b)=>studio_rule_routes($a,'/role-duties/'.$id,$b,'POST');
 $a->meta('role_view','own');
 $as($admin['id']);$post($ids['A'],['version'=>0,'job_title'=>'Thợ chụp','duties'=>['Chụp hình','  ','Set up đèn']]);$r=array_column($get()['rows'],null,'id');
 verify($r[$ids['A']]['duties']===['Chụp hình','Set up đèn']&&$r[$ids['A']]['job_title']==='Thợ chụp'&&$r[$ids['A']]['version']===1,'Lưu, bỏ dòng trống');verify($r[$ids['B']]['duties']===[]&&$get()['can_edit'],'Admin thấy mọi nhân viên');verify(!isset($r[(int)$admin['id']]),'Không liệt kê Admin');
 denied(fn()=>$post($ids['A'],['version'=>0,'job_title'=>'X','duties'=>[]]),'vừa được người khác sửa');denied(fn()=>$post($ids['A'],['version'=>1,'job_title'=>'Thợ chụp','duties'=>['Chụp hình','Set up đèn']]),'Chưa có thay đổi');denied(fn()=>$post($admin['id'],['version'=>0,'job_title'=>'','duties'=>[]]),'Chọn nhân viên');
 $post($ids['A'],['version'=>1,'job_title'=>'Thợ chụp','duties'=>['Quay video']]);
 $as($ids['A']);$x=$get();verify(count($x['rows'])===1&&$x['rows'][0]['duties']===['Quay video']&&!$x['can_edit'],'Nhân viên chỉ thấy của mình');$as($ids['B']);$x=$get();verify(count($x['rows'])===1&&$x['rows'][0]['id']===$ids['B'],'Không thấy của người khác');
 $blocked=false;try{$post($ids['B'],['version'=>0,'job_title'=>'Sếp','duties'=>[]]);}catch(HttpError){$blocked=true;}verify($blocked,'Nhân viên không tự sửa');
 // Cấp quyền Sửa vai trò: thấy, sửa, xóa của mọi nhân viên; bỏ tick thì hết.
 $as($admin['id']);$a->run('INSERT INTO {{role_editors}} VALUES(?,?,?)',[$ids['B'],$admin['id'],now_ms()]);verify(isset(user_grants($a)['roles'][$ids['B']]),'Hồ sơ hiện ô đã tick');
 $as($ids['B']);$r=array_column($get()['rows'],null,'id');verify($get()['can_edit']&&isset($r[$ids['A']]),'Được tick thì thấy mọi người');$post($ids['A'],['version'=>2,'job_title'=>'Thợ chụp','duties'=>[]]);$r=array_column($get()['rows'],null,'id');verify($r[$ids['A']]['duties']===[]&&$r[$ids['A']]['job_title']==='Thợ chụp','Xóa công việc chính, giữ chức vụ');
 $a->run('DELETE FROM {{role_editors}} WHERE user_id=?',[$ids['B']]);verify(!$get()['can_edit'],'Bỏ tick thì hết quyền');
 // Ai xem được: cả studio thì thấy mọi Nhân viên nhưng không sửa được.
 $blocked=false;try{studio_rule_routes($a,'/role-duties/view',['view'=>'studio'],'POST');}catch(HttpError){$blocked=true;}verify($blocked,'Nhân viên không đổi được cài đặt');
 $as($admin['id']);studio_rule_routes($a,'/role-duties/view',['view'=>'studio'],'POST');$as($ids['B']);$x=$get();$r=array_column($x['rows'],null,'id');verify(isset($r[$ids['A']])&&$x['rows'][0]['id']===$ids['B']&&!$x['can_edit']&&!isset($r[(int)$admin['id']]),'Cả studio: thấy mọi nhân viên, mình ở đầu, không sửa');denied(fn()=>$post($ids['A'],['version'=>3,'job_title'=>'X','duties'=>[]]),'chưa được cấp quyền');
 $as($admin['id']);studio_rule_routes($a,'/role-duties/view',['view'=>'own'],'POST');$as($ids['B']);verify(count($get()['rows'])===1,'Về chỉ bản thân');
 // Báo có vai trò mới: người khác sửa thì báo, xem rồi thôi, sửa lại thì báo lại; tự sửa của mình không báo.
 $as($ids['A']);$v=(int)$a->scalar('SELECT version FROM {{role_duties}} WHERE user_id=?',[$ids['A']]);verify(!role_duty_me($a)['unseen'],'Không có việc nào thì không báo');
 $as($admin['id']);$post($ids['A'],['version'=>$v,'job_title'=>'Thợ chụp','duties'=>['Chụp hình']]);$as($ids['A']);$m=role_duty_me($a);verify($m['unseen']&&!$m['edit']&&$m['title']==='Thợ chụp'&&$m['duties']===['Chụp hình'],'Có vai trò mới thì báo');
 studio_rule_routes($a,'/role-duties/seen',['version'=>$m['version']],'POST');verify(!role_duty_me($a)['unseen'],'Xem rồi thì thôi');
 $as($admin['id']);$post($ids['A'],['version'=>$v+1,'job_title'=>'Thợ chụp','duties'=>['Quay video']]);verify(role_duty_me($a)['edit']&&!role_duty_me($a)['unseen'],'Admin sửa được, không bị báo');$as($ids['A']);verify(role_duty_me($a)['unseen'],'Sửa lại thì báo lại');
 $a->run('INSERT INTO {{role_editors}} VALUES(?,?,?)',[$ids['A'],1,1]);$post($ids['A'],['version'=>$v+2,'job_title'=>'Thợ chụp','duties'=>['Set up đèn']]);verify(role_duty_me($a)['edit']&&!role_duty_me($a)['unseen'],'Tự sửa của mình thì không báo');
 throw new RuntimeException('ROLLBACK');});}catch(RuntimeException $e){if($e->getMessage()!=='ROLLBACK')throw $e;}
echo "PASS $n role duties checks\n";
