<?php
// Hỗ trợ: nhân viên gửi yêu cầu, Admin/Quản lý trả lời, duyệt / từ chối / xong; chạy trong giao dịch rồi hoàn tác.
require_once __DIR__.'/../site/nhansu-private/lib/bootstrap.php';require_once __DIR__.'/../site/nhansu-private/lib/people-finance.php';require_once __DIR__.'/../site/nhansu-private/lib/bookings.php';require_once __DIR__.'/../site/nhansu-private/lib/tasks.php';require_once __DIR__.'/../site/nhansu-private/lib/telegram.php';
$a=new App('/var/nhansu-private');$n=0;function verify($v,$message){global $n;if(!$v)throw new RuntimeException('FAIL: '.$message);$n++;}
try{$a->tx(function()use($a){
 $a->run('DELETE FROM {{telegram_links}}');// không nhắn Telegram thật trong lúc test
 $admin=$a->one("SELECT * FROM {{users}} WHERE role='admin' AND archived=0 LIMIT 1");
 $mk=function(string $name,string $role)use($a){$a->run("INSERT INTO {{users}}(name,email,password,role,employee_code,notes) VALUES(?,?,'x',?,?,'')",[$name,strtolower(str_replace(' ','.',$name)).'@support.test',$role,strtoupper(substr(md5($name),0,8))]);return $a->one('SELECT * FROM {{users}} WHERE id=LAST_INSERT_ID()');};
 $staff=$mk('Support Staff','employee');$other=$mk('Support Other','employee');$manager=$mk('Support Manager','manager');
 $as=function(array $u)use($a){$a->user=$u;};$call=fn(string $path,array $b=[],string $m='POST')=>task_routes($a,$path,$b,$m);
 $fail=function(callable $fn,string $msg){try{$fn();verify(false,$msg.' phải bị chặn');}catch(HttpError $e){verify(true,$msg);return $e->getMessage();}return '';};
 $base=(function()use($a,$admin){$a->user=$admin;return support_pending($a);})();
 // Quản lý / Admin không gửi yêu cầu; nhân viên gửi được, gửi lại cùng id không tạo bản sao.
 $as($manager);$fail(fn()=>$call('/tasks/support',['id'=>uuid_v4(),'category'=>'other','title'=>'Test','body'=>'Nội dung test']),'Quản lý không gửi yêu cầu');
 $as($staff);$id=uuid_v4();
 $fail(fn()=>$call('/tasks/support',['id'=>uuid_v4(),'category'=>'xyz','title'=>'Đèn hỏng','body'=>'Đèn phòng 2 không lên']),'Loại yêu cầu sai');
 $res=$call('/tasks/support',['id'=>$id,'category'=>'equipment','title'=>'Đèn flash hỏng','body'=>'Đèn flash phòng 2 không lên từ sáng.','photos'=>[]]);verify($res[0]===201,'Nhân viên gửi yêu cầu');
 verify(($call('/tasks/support',['id'=>$id,'category'=>'equipment','title'=>'Đèn flash hỏng','body'=>'Đèn flash phòng 2 không lên từ sáng.'])[1]['already_saved']??false)===true,'Gửi lại cùng mã không tạo thêm');
 $list=$call('/tasks/support',[],'GET')[1];verify(count(array_filter($list['rows'],fn($r)=>$r['id']===$id))===1&&$list['can_create']&&!$list['can_manage'],'Nhân viên thấy yêu cầu của mình');
 $as($other);verify(!array_filter($call('/tasks/support',[],'GET')[1]['rows'],fn($r)=>$r['id']===$id),'Nhân viên khác không thấy');$fail(fn()=>$call('/tasks/support/'.$id,[],'GET'),'Nhân viên khác không mở được');
 $fail(fn()=>$call("/tasks/support/$id/reply",['body'=>'Chen vào']),'Nhân viên khác không trả lời được');
 // Quản lý thấy, số chờ tăng; trả lời → nhân viên có cập nhật mới.
 $as($manager);verify(support_pending($a)===$base+1,'Số chờ của Quản lý tăng 1');$row=$call('/tasks/support/'.$id,[],'GET')[1]['request'];verify($row['name']==='Support Staff'&&$row['status']==='pending','Quản lý mở được yêu cầu');
 $call("/tasks/support/$id/reply",['body'=>'Anh kiểm tra pin chưa?']);
 $as($staff);verify(support_pending($a)===1,'Nhân viên có 1 cập nhật chưa xem');$d=$call('/tasks/support/'.$id,[],'GET')[1];verify(count($d['messages'])===1&&!$d['messages'][0]['staff']&&support_pending($a)===0,'Mở yêu cầu thì hết cập nhật mới');
 $call("/tasks/support/$id/reply",['body'=>'Đã thay pin vẫn không lên.']);verify(support_pending($a)===0,'Tự trả lời không tính cập nhật mới');
 $fail(fn()=>$call("/tasks/support/$id/status",['status'=>'done','note'=>'','version'=>1]),'Nhân viên không tự duyệt');
 // Trả lời không đổi trạng thái (chủ dự án yêu cầu 30/12/2026): status, version giữ nguyên, chỉ thêm tin nhắn.
 $as($manager);$st=fn($x)=>$a->one('SELECT status,version FROM {{support_requests}} WHERE id=?',[$x]);$was=$st($id);
 $call("/tasks/support/$id/reply",['body'=>'Đã nhận và cuối tháng họp xem xét']);verify($st($id)==$was&&$was['status']==='pending','Trả lời / trả lời nhanh không đổi trạng thái');
 // Loại khác Đổi ca / nghỉ: chỉ Đã xử lý; Duyệt / Từ chối / Treo bị chặn; sai phiên bản bị chặn; đã xử lý thì đóng.
 $v=(int)$was['version'];
 foreach(['approved','rejected','hold'] as $to)$fail(fn()=>$call("/tasks/support/$id/status",['status'=>$to,'note'=>'Lý do đủ dài','version'=>$v]),"Thiết bị không $to");
 $fail(fn()=>$call("/tasks/support/$id/status",['status'=>'done','note'=>'','version'=>$v+5]),'Sai phiên bản');
 $call("/tasks/support/$id/status",['status'=>'done','note'=>'Chiều nay mua đèn mới','version'=>$v]);verify(support_pending($a)===$base,'Đã xử lý thì hết chờ');
 $call("/tasks/support/$id/reply",['body'=>'Anh mua rồi nhé']);verify($st($id)['status']==='done','Trả lời sau khi xử lý không mở lại / không ghi đè trạng thái');
 $as($staff);verify(support_pending($a)===1,'Đã xử lý thì nhân viên có cập nhật mới');$fail(fn()=>$call("/tasks/support/$id/withdraw"),'Đã xử lý không rút được');
 $as($manager);$fail(fn()=>$call("/tasks/support/$id/status",['status'=>'done','note'=>'','version'=>$v+1]),'Đã xử lý không đổi nữa');
 $d=$call('/tasks/support/'.$id,[],'GET')[1];verify(array_column($d['messages'],'status')===[null,null,null,'done',null]&&$d['request']['status']==='done','Lịch sử trao đổi + trạng thái đủ');
 // Đổi ca / nghỉ: Duyệt hoặc Từ chối (bắt buộc lý do), không Đã xử lý; Đã duyệt không bị trả lời ghi đè.
 $as($staff);$id6=uuid_v4();$call('/tasks/support',['id'=>$id6,'category'=>'shift','title'=>'Xin nghỉ thứ 6','body'=>'Em xin nghỉ ca 2 thứ 6 này.']);
 $as($manager);$fail(fn()=>$call("/tasks/support/$id6/status",['status'=>'done','note'=>'','version'=>1]),'Đổi ca không Đã xử lý');
 $fail(fn()=>$call("/tasks/support/$id6/status",['status'=>'rejected','note'=>'','version'=>1]),'Từ chối không lý do');
 $call("/tasks/support/$id6/status",['status'=>'approved','note'=>'','version'=>1]);$call("/tasks/support/$id6/reply",['body'=>'Nhớ báo bạn trực thay']);
 verify($st($id6)==['status'=>'approved','version'=>2],'Đã duyệt giữ nguyên sau khi trả lời');$fail(fn()=>$call("/tasks/support/$id6/status",['status'=>'rejected','note'=>'Đổi ý rồi nhé','version'=>2]),'Đã duyệt không đổi nữa');
 $as($staff);$id7=uuid_v4();$call('/tasks/support',['id'=>$id7,'category'=>'shift','title'=>'Xin nghỉ thứ 7','body'=>'Em xin nghỉ ca 1 thứ 7.']);
 $as($manager);$call("/tasks/support/$id7/status",['status'=>'rejected','note'=>'Thứ 7 đông khách','version'=>1]);verify($st($id7)['status']==='rejected','Đổi ca bị từ chối');
 // Rút yêu cầu khi còn Chờ xử lý; đã rút không trả lời được.
 $as($staff);$id2=uuid_v4();$call('/tasks/support',['id'=>$id2,'category'=>'shift','title'=>'Xin đổi ca thứ 7','body'=>'Em xin đổi ca 1 sang ca 2 thứ 7 này.']);
 $call("/tasks/support/$id2/withdraw");verify($a->scalar('SELECT status FROM {{support_requests}} WHERE id=?',[$id2])==='withdrawn','Rút yêu cầu');
 $fail(fn()=>$call("/tasks/support/$id2/reply",['body'=>'Thêm']),'Đã rút không trả lời');
 // Ảnh: JPEG hợp lệ lưu được và đọc lại; ảnh sai định dạng bị chặn.
 $img=imagecreatetruecolor(300,200);ob_start();imagejpeg($img,null,80);$jpg='data:image/jpeg;base64,'.base64_encode(ob_get_clean());
 $id3=uuid_v4();$call('/tasks/support',['id'=>$id3,'category'=>'pay','title'=>'Hỏi lương tháng 10','body'=>'Em thấy thiếu 1 ngày công.','photos'=>[$jpg,$jpg]]);
 verify((int)$a->scalar('SELECT COUNT(*) FROM {{support_photos}} WHERE request_id=?',[$id3])===2&&(int)$a->scalar('SELECT photos FROM {{support_requests}} WHERE id=?',[$id3])===2,'Lưu 2 ảnh');
 $fail(fn()=>$call('/tasks/support',['id'=>uuid_v4(),'category'=>'pay','title'=>'Ảnh lỗi','body'=>'Ảnh không hợp lệ','photos'=>['data:image/png;base64,AAAA']]),'Ảnh sai định dạng');
 $fail(fn()=>$call('/tasks/support',['id'=>uuid_v4(),'category'=>'pay','title'=>'Nhiều ảnh','body'=>'Quá nhiều ảnh','photos'=>[$jpg,$jpg,$jpg,$jpg]]),'Quá 3 ảnh');
 // Telegram (giả lập, không gửi thật): gửi yêu cầu → mọi Admin + Quản lý có liên kết; Quản lý trả lời / đổi trạng thái → nhân viên;
 // nhân viên trả lời → Admin + Quản lý (trừ người gửi).
 $a->config['telegram_token']='12345:'.str_repeat('x',30);$sent=[];support_telegram(new Telegram($a,function($method,$b)use(&$sent){$sent[]=$b;return ['ok'=>true,'result'=>['message_id'=>1]];}));
 $admins=array_map('intval',array_column($a->all("SELECT id FROM {{users}} WHERE role IN ('admin','manager') AND archived=0 AND status!='inactive'"),'id'));
 foreach([...$admins,(int)$staff['id'],(int)$other['id']] as $i=>$uid)$a->run('INSERT INTO {{telegram_links}}(user_id,chat_id,linked_at) VALUES(?,?,?)',[$uid,'chat-'.$uid,now_ms()]);
 $chats=function()use(&$sent){return array_values(array_unique(array_column($sent,'chat_id')));};$mgr=array_map(fn($x)=>'chat-'.$x,$admins);sort($mgr);
 $as($staff);$id4=uuid_v4();$x=$call('/tasks/support',['id'=>$id4,'category'=>'other','title'=>'Xin thêm ghế chờ','body'=>'Khách đông, cần thêm 2 ghế chờ.'])[1];
 $c=$chats();sort($c);verify($x['notified']===count($admins)&&$c===$mgr&&str_contains($sent[0]['text'],'Yêu cầu hỗ trợ mới')&&str_contains($sent[0]['text'],'Support Staff')&&str_contains($sent[0]['text'],'Xin thêm ghế chờ'),'Gửi yêu cầu: Telegram báo đủ '.count($admins).' Admin/Quản lý, không báo nhân viên; được '.json_encode($c));
 $sent=[];$as($manager);$call("/tasks/support/$id4/reply",['body'=>'Mai anh mua nhé.']);
 verify($chats()===['chat-'.$staff['id']]&&str_contains($sent[0]['text'],'Support Manager trả lời yêu cầu của bạn')&&str_contains($sent[0]['text'],'Mai anh mua nhé.'),'Quản lý trả lời: chỉ nhân viên gửi nhận tin');
 $sent=[];$as($staff);$call("/tasks/support/$id4/reply",['body'=>'Dạ em cảm ơn.']);
 $c=$chats();sort($c);verify($c===$mgr&&str_contains($sent[0]['text'],'Support Staff trả lời yêu cầu hỗ trợ'),'Nhân viên trả lời: Admin + Quản lý nhận tin');
 $sent=[];$as($manager);$call("/tasks/support/$id4/status",['status'=>'done','note'=>'Đã mua thêm 2 ghế','version'=>1]);
 verify($chats()===['chat-'.$staff['id']]&&str_contains($sent[0]['text'],'Đã xử lý')&&str_contains($sent[0]['text'],'Đã mua thêm 2 ghế'),'Đã xử lý: nhân viên nhận tin kèm ghi chú');
 $btn=$sent[0]['reply_markup']['inline_keyboard'][0][0]['url']??null;verify($btn===null||str_ends_with($btn,'/#support:'.$id4),'Nút Telegram mở đúng yêu cầu');
 // Số trên nút Việc: /tasks/summary trả thêm support.
 $as($manager);verify(($call('/tasks/summary',[],'GET')[1]['support']??null)===support_pending($a),'tasks/summary có số Hỗ trợ');
 // Yêu cầu cũ Đang treo (hold, trước 30/12/2026): tính là Chờ xử lý, không treo được nữa, xử lý / rút như Chờ xử lý.
 $as($staff);$id5=uuid_v4();$call('/tasks/support',['id'=>$id5,'category'=>'other','title'=>'Treo cũ','body'=>'Yêu cầu treo từ bản cũ.']);
 $as($manager);$before=support_pending($a);$a->run("UPDATE {{support_requests}} SET status='hold' WHERE id=?",[$id5]);verify(support_pending($a)===$before,'Đang treo cũ vẫn tính chờ xử lý');
 $fail(fn()=>$call("/tasks/support/$id5/status",['status'=>'hold','note'=>'','version'=>1]),'Không treo được nữa');
 $call("/tasks/support/$id5/status",['status'=>'done','note'=>'','version'=>1]);verify($st($id5)['status']==='done'&&support_pending($a)===$before-1,'Treo cũ → Đã xử lý');
 $as($staff);$id8=uuid_v4();$call('/tasks/support',['id'=>$id8,'category'=>'shift','title'=>'Treo cũ 2','body'=>'Yêu cầu treo từ bản cũ.']);$a->run("UPDATE {{support_requests}} SET status='hold' WHERE id=?",[$id8]);
 $call("/tasks/support/$id8/withdraw");verify($st($id8)['status']==='withdrawn','Treo cũ rút được như Chờ xử lý');
 // Câu trả lời nhanh: mặc định 3 câu, Quản lý sửa được, nhân viên không thấy / không sửa.
 $as($manager);$a->run("DELETE FROM {{meta}} WHERE `key`='support_quick_replies'");
 verify($call('/tasks/support',[],'GET')[1]['quick']===SUPPORT_QUICK_DEFAULT&&!in_array('Không duyệt',SUPPORT_QUICK_DEFAULT,true),'Mặc định 2 câu trả lời nhanh, không có Không duyệt');
 $q=$call('/tasks/support/quick',['replies'=>['Đã nhận',' Không duyệt ','Đã nhận']])[1]['quick'];verify($q===['Đã nhận']&&$call('/tasks/support',[],'GET')[1]['quick']===$q,'Lưu câu trả lời nhanh, bỏ trùng, bỏ Không duyệt');
 $a->meta('support_quick_replies',json_encode(['Đã nhận','Không duyệt'],JSON_UNESCAPED_UNICODE));verify($call('/tasks/support',[],'GET')[1]['quick']===['Đã nhận'],'Danh sách đã lưu cũ cũng ẩn Không duyệt');
 $call('/tasks/support/quick',['replies'=>[]]);verify($call('/tasks/support',[],'GET')[1]['quick']===[],'Xóa hết câu trả lời nhanh');
 $as($staff);verify($call('/tasks/support',[],'GET')[1]['quick']===[],'Nhân viên không nhận câu trả lời nhanh');$fail(fn()=>$call('/tasks/support/quick',['replies'=>['x']]),'Nhân viên không sửa câu trả lời nhanh');
 throw new RuntimeException('ROLLBACK');
});}catch(RuntimeException $e){if($e->getMessage()!=='ROLLBACK')throw $e;}
echo "PASS $n support checks: create, privacy, reply, reply keeps status, shift approve/reject, other done, legacy hold, withdraw, quick replies, photos, counts\n";
