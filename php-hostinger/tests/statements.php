<?php
// Tường trình gắn Event log + Sự việc liên quan ở Biên bản họp (24/12/2026). Chạy trong giao dịch rồi hoàn tác; Telegram giả lập.
foreach(['bootstrap','telegram','bookings','tasks','studio-rules','statements','meetings','people-finance'] as $f)require_once __DIR__.'/../site/nhansu-private/lib/'.$f.'.php';
$a=new App('/var/nhansu-private');$n=0;function verify($v,$m){global $n;if(!$v)throw new RuntimeException('FAIL: '.$m);$n++;}
function denied(callable $fn,int $s,string $m){try{$fn();}catch(HttpError $e){verify($e->status===$s,$m.' ('.$e->status.' '.$e->getMessage().')');return;}verify(false,$m.' (không bị chặn)');}
try{$a->tx(function()use($a){
 foreach(['telegram_links','statements','statement_photos','statement_submissions'] as $t)$a->run('DELETE FROM {{'.$t.'}}');$a->config['telegram_token']='12345:'.str_repeat('x',30);$a->config['app_url']='https://example.test/nhansu';
 $sent=[];$tg=new Telegram($a,function($m,$b)use(&$sent){$sent[]=[$m,$b];return ['ok'=>true,'result'=>[]];});
 $mk=function($k,$role)use($a){$a->run("INSERT INTO {{users}}(name,email,password,role,employee_code,notes) VALUES(?,?,'x',?,?,'')",[$k,"st.$k@local.test",$role,'ST'.$k]);$u=$a->one('SELECT * FROM {{users}} WHERE id=LAST_INSERT_ID()');$a->run('INSERT INTO {{telegram_links}} VALUES(?,?,1)',[$u['id'],'c-'.$k]);return $u;};
 $q=$mk('ql','manager');$h=$mk('huy','employee');$c=$mk('cuong','employee');$other=$mk('tin','employee');
 $a->run("UPDATE {{users}} SET archived=1 WHERE role='admin'");
 $go=function(array $u,string $p,array $b=[],string $m='POST')use($a){$a->user=$u;return (statement_routes($a,$p,$b,$m)??meeting_routes($a,$p,$b,$m)??log_routes($a,$p,$b,$m))[1];};
 $im=imagecreatetruecolor(1400,1900);imagefill($im,0,0,imagecolorallocate($im,250,250,250));ob_start();imagejpeg($im,null,80);$jpg='data:image/jpeg;base64,'.base64_encode(ob_get_clean());
 $today=local_day(now_ms());$month=substr($today,0,7);
 $log=function(array $x=[])use($go,$q,$h,$today){$id=uuid_v4();$go($q,'/event-log',$x+['id'=>$id,'user_id'=>(int)$h['id'],'event_date'=>$today,'category'=>'absence','description'=>'Quên khóa cửa studio','offense'=>1]);return $id;};
 $st=fn(string $l,array $u)=>$a->one('SELECT * FROM {{statements}} WHERE event_log_id=? AND user_id=?',[$l,$u['id']]);
 $sub=fn(array $u,array $x=[])=>$go($u,'/statements/submit',$x+['key'=>uuid_v4(),'body'=>'','photos'=>[$jpg]]);

 // Người ghi log up luôn bản giấy khi tạo log.
 $l=$log(['statement'=>['photos'=>[$jpg,$jpg],'body'=>'Bản giấy']]);$s=$st($l,$h);$x=$go($q,'/statements/'.$s['id'],[],'GET');verify($s['status']==='accepted'&&$x['statement']['proxy_name']==='ql'&&$x['statement']['photos']===2,'Tạo log kèm tường trình: Đã nhận luôn');
 statement_telegram_tick($a,null,$tg);statement_telegram_tick($a,null,$tg);verify(count($sent)===1&&$sent[0][1]['chat_id']==='c-huy'&&str_contains($sent[0][1]['text'],'ql đã đưa bản tường trình của bạn')&&str_contains(json_encode($sent[0][1]),'#statement:'),'Báo nhân viên đúng một tin');
 denied(fn()=>$log(['user_id'=>null,'offense'=>0,'statement'=>['photos'=>[$jpg]]]),400,'Log chung phải chọn người');denied(fn()=>$log(['statement'=>['photos'=>[]]]),400,'Phải có ảnh');
 $plain=$log(['need_statement'=>true]);verify(!$st($plain,$h)&&!statement_pending_for($a,(int)$h['id']),'Tạo log không kèm ảnh thì không đòi, không nhắc');denied(fn()=>$go($q,'/statements/request',['event_log_id'=>$plain,'user_ids'=>[(int)$h['id']]]),404,'Không còn yêu cầu nộp');
 // Thêm vào log đã có.
 $for=fn($u,$lg,$w,$k=null)=>$go($u,'/statements/submit',['key'=>$k??uuid_v4(),'event_log_id'=>$lg,'for_user'=>(int)$w['id'],'photos'=>[$jpg]]);
 $for($q,$plain,$c);verify($st($plain,$c)['status']==='accepted','Thêm tường trình người khác vào log đã có');denied(fn()=>$for($q,$l,$h),409,'Đã có bản thì không up nữa');denied(fn()=>$for($other,$l,$c),403,'Nhân viên thường không up hộ');
 $a->run('INSERT INTO {{event_log_recorders}}(user_id,granted_by,granted_at) VALUES(?,?,1)',[$other['id'],$q['id']]);$sent=[];$k=uuid_v4();foreach([1,2] as $_)$for($other,$l,$c,$k);verify($st($l,$c)['status']==='submitted'&&(int)$st($l,$c)['round']===1,'Người được Viết Event Log up: chờ Quản lý xem, bấm lại không nhân đôi');
 $a->run("UPDATE {{statements}} SET notify='' WHERE event_log_id=?",[$plain]);statement_telegram_tick($a,null,$tg);$t=json_encode($sent,JSON_UNESCAPED_UNICODE);verify(str_contains($t,'tin nộp hộ tường trình của cuong')&&str_contains($t,'tin đã đưa bản tường trình của bạn'),'Báo Quản lý và nhân viên');
 $a->run('DELETE FROM {{event_log_recorders}} WHERE user_id=?',[$other['id']]);foreach([[$l,$h],[$l,$c],[$plain,$c]] as [$x,$u]){$v0=$st($x,$u);$go($q,'/statements/'.$v0['id'].'/cancel',['version'=>(int)$v0['version']]);}

 // Nhân viên tự nộp vào log về mình.
 denied(fn()=>$sub($h,['event_log_id'=>$l,'photos'=>[]]),400,'Phải có ảnh');denied(fn()=>$sub($h,['event_log_id'=>$l,'photos'=>array_fill(0,7,$jpg)]),400,'Quá số ảnh');denied(fn()=>$sub($h,['event_log_id'=>$l,'photos'=>['data:image/jpeg;base64,'.base64_encode('khong phai anh')]]),400,'Ảnh giả bị chặn');
 denied(fn()=>$sub($q,['event_log_id'=>$l]),403,'Quản lý nộp thì phải chọn người');denied(fn()=>$sub($other,['event_log_id'=>$l]),403,'Log về người khác');
 $a->run('DELETE FROM {{statement_photos}}');$a->run('DELETE FROM {{statement_submissions}}');$a->run('DELETE FROM {{statement_proxies}}');$a->run('DELETE FROM {{statements}}');
 $k=uuid_v4();$sub($h,['event_log_id'=>$l,'key'=>$k,'photos'=>[$jpg,$jpg],'body'=>'Em quên']);$sub($h,['event_log_id'=>$l,'key'=>$k]);$s=$st($l,$h);verify($s['status']==='submitted'&&(int)$s['round']===1,'Nộp xong, gửi lại không nhân đôi');denied(fn()=>$sub($c,['id'=>$s['id']]),403,'Không nộp vào bản của người khác');
 verify((int)$a->scalar('SELECT COUNT(*) FROM {{statement_photos}} WHERE statement_id=?',[$s['id']])===2,'Lưu đủ ảnh');
 $sent=[];statement_telegram_tick($a,null,$tg);$to=array_values(array_filter($sent,fn($x)=>($x[1]['chat_id']??'')==='c-ql'));verify($to[0][0]==='sendMediaGroup'&&$to[0][1]['count']===2&&str_contains($to[0][1]['media'][0]['caption'],'huy đã nộp')&&str_contains($to[0][1]['media'][0]['caption'],'Em quên'),'Gửi Quản lý kèm album ảnh');

 // Xem xét.
 $r=$go($other,'/statements/'.$s['id'],[],'GET');verify($r['statement']['photos']===2&&$r['can_review']===false,'Cả studio xem được');
 denied(fn()=>$go($h,'/statements/'.$s['id'].'/review',['decision'=>'accept','version'=>$s['version']]),403,'Nhân viên không tự nhận');denied(fn()=>$go($q,'/statements/'.$s['id'].'/review',['decision'=>'redo','note'=>'','version'=>$s['version']]),400,'Viết lại phải có lý do');denied(fn()=>$go($q,'/statements/'.$s['id'].'/review',['decision'=>'accept','version'=>$s['version']-1]),409,'Bản cũ bị chặn');
 $go($q,'/statements/'.$s['id'].'/review',['decision'=>'redo','note'=>'Ghi rõ giờ rời studio','version'=>$s['version']]);$s=$st($l,$h);verify($s['status']==='redo'&&count(statement_pending_for($a,(int)$h['id']))===1,'Viết lại thì phải nộp tiếp');
 $sent=[];statement_telegram_tick($a,null,$tg);verify(count($sent)===1&&str_contains($sent[0][1]['text'],'Ghi rõ giờ rời studio'),'Nhắn lý do viết lại');
 $sent=[];statement_telegram_tick($a,now_ms()+86000000,$tg);verify(!$sent,'Không nhắc lại hằng ngày');
 $for($q,$l,$c);
 $sub($h,['id'=>$s['id'],'body'=>'Em rời lúc 19:10']);$s=$st($l,$h);verify((int)$s['round']===2&&count($go($q,'/statements/'.$s['id'],[],'GET')['rounds'])===2,'Giữ cả bản nộp trước');
 $go($q,'/statements/'.$s['id'].'/review',['decision'=>'accept','version'=>$s['version']]);denied(fn()=>$sub($h,['id'=>$s['id']]),409,'Đã nhận thì không nộp lại');

 // Event log trả kèm tường trình; khung đầu trang.
 $_GET=['period'=>'all','user_id'=>(string)$h['id']];$r=$go($q,'/event-log',[],'GET');$x=array_column($r['rows'],null,'id')[$l];verify(count($x['statements'])===2&&!$r['statements']['missing']&&!$r['statements']['review'],'Danh sách log có tường trình');
 $r=$go($c,'/event-log',[],'GET');verify($r['statements']['mine']===[]&&$r['statements']['missing']===[],'Nhân viên không bị đòi gì');

 // Tự nộp khi chưa có log, rồi gắn.
 denied(fn()=>$sub($c,['title'=>'Khách tới trễ','incident_day'=>'2099-01-01']),400,'Ngày tương lai');
 $id=$sub($c,['title'=>'Khách phàn nàn chờ lâu','incident_day'=>$today])['id'];$r=$go($q,'/statements/'.$id,[],'GET');verify($r['statement']['event_log_id']===null&&is_array($r['logs']),'Bản chưa gắn log');
 $v=fn($i)=>(int)$a->scalar('SELECT version FROM {{statements}} WHERE id=?',[$i]);denied(fn()=>$go($q,"/statements/$id/link",['event_log_id'=>$l,'version'=>$v($id)]),400,'Không gắn vào log của người khác');
 $general=$log(['user_id'=>null,'offense'=>0,'description'=>'Khách phàn nàn']);$go($q,"/statements/$id/link",['event_log_id'=>$general,'version'=>$v($id)]);verify($st($general,$c)['id']===$id&&$st($general,$c)['status']==='submitted','Gắn vào log chung');
 $id2=$sub($c,['title'=>'Làm vỡ đèn flash','incident_day'=>$today])['id'];$l2=$log(['user_id'=>(int)$c['id'],'statement_id'=>$id2]);verify($st($l2,$c)['id']===$id2,'Tạo log mới từ tường trình');
 $id3=$sub($c,['title'=>'Nộp nhầm bản này','incident_day'=>$today])['id'];$go($c,"/statements/$id3/cancel",['version'=>$v($id3)]);denied(fn()=>$go($c,"/statements/$id3",[],'GET'),404,'Tự rút bản chưa gắn log');denied(fn()=>$go($c,"/statements/$id2/cancel",['version'=>$v($id2)]),403,'Đã gắn log thì nhân viên không bỏ được');
 $_GET=['month'=>$month];verify(count($go($h,'/statements',[],'GET')['rows'])===4,'Danh sách theo tháng, cả studio xem');

 // Biên bản họp: chọn sự việc liên quan.
 $p=['title'=>'Họp cuối tháng','meeting_day'=>$today,'start'=>'09:00','end'=>'10:00','purpose'=>'Rà lỗi','conclusion'=>'Nhắc khóa cửa','actions'=>[],'attendees'=>[['user_id'=>(int)$h['id'],'present'=>true]],'publish'=>true];
 verify(in_array($l,array_column($go($q,'/meetings/logs',[],'GET')['rows'],'id'),true),'Danh sách log để chọn');denied(fn()=>$go($h,'/meetings/logs',[],'GET'),403,'Nhân viên không có quyền thì không chọn');
 $m=$go($q,'/meetings',$p+['log_ids'=>[$l,$l]])['id'];$get=fn()=>array_column($go($h,'/meetings',[],'GET')['rows'],null,'id')[$m];$x=$get();verify(count($x['logs'])===1&&count($x['logs'][0]['statements'])===2&&$x['logs'][0]['statements'][1]['photos']===1,'Biên bản hiện sự việc + tường trình cho mọi người');
 $go($q,"/meetings/$m/edit",['version'=>$x['version'],'publish'=>false,'title'=>'Họp cuối tháng 12']+$p);verify(count($get()['logs'])===1,'Giao diện cũ không gửi log_ids thì giữ nguyên');
 $r=$go($q,"/meetings/$m/edit",['version'=>$get()['version'],'title'=>'Họp cuối tháng 12','log_ids'=>[$l,$l2]]+$p);verify($r['reset']===true&&count($get()['logs'])===2,'Đổi sự việc liên quan thì xác nhận lại');
 denied(fn()=>$go($q,"/meetings/$m/edit",['version'=>$get()['version'],'title'=>'Họp cuối tháng 12','log_ids'=>[$l,$l2]]+$p),400,'Không đổi gì thì báo');denied(fn()=>$go($q,'/meetings',$p+['log_ids'=>[uuid_v4()]]),400,'Log không có thật');

 // Xóa log: tường trình và sự việc trong biên bản ẩn theo.
 $go($q,"/event-log/$l/delete",['version'=>(int)$a->scalar('SELECT version FROM {{event_log}} WHERE id=?',[$l]),'note'=>'Ghi nhầm log']);verify(!statement_pending_for($a,(int)$c['id'])&&count($get()['logs'])===1,'Xóa log thì ẩn');denied(fn()=>$go($q,'/statements/'.$s['id'],[],'GET'),404,'Tường trình của log đã xóa');
 throw new RuntimeException('ROLLBACK');
});}catch(RuntimeException $e){if($e->getMessage()!=='ROLLBACK')throw $e;}
echo "PASS $n statement checks\n";
