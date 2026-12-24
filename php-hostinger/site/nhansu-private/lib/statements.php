<?php
declare(strict_types=1);
// Tường trình (chủ dự án yêu cầu 24/12/2026: viết tay ra giấy rồi chụp lên app), gắn vào Event log.
// Người ghi log up luôn bản tường trình của nhân viên khi tạo log, hoặc thêm vào log đã có (chụp hoặc chọn từ thư viện, nhiều trang). Không có yêu cầu / nhắc nộp (chủ dự án bỏ 24/12/2026).
// Nhân viên cũng tự nộp được, kể cả khi chưa có log; Admin/Quản lý bấm Đã nhận hoặc Viết lại (bắt buộc lý do), gắn vào log sau.
// Cả studio xem được, không khóa chấm công. Mỗi lần nộp là một lượt (round), lượt cũ vẫn giữ.
const STATEMENT_OPEN=['requested','redo'];
const STATEMENT_PHOTO_MAX=700000;

function statement_manager(App $a): bool {return in_array($a->user['role'],['admin','manager'],true);}
// Ảnh trang giấy cần đọc được chữ viết tay nên cho lớn hơn ảnh bằng chứng việc (≤ 2000px, ≤ 700 KB).
function statement_photo(mixed $v): string {
 if(!is_string($v)||strlen($v)>960000||!preg_match('~^data:image/jpeg;base64,([A-Za-z0-9+/]+={0,2})$~D',$v,$m))fail('Ảnh tường trình cần là JPEG dưới 700 KB.');
 $bytes=base64_decode($m[1],true);if($bytes===false||strlen($bytes)>STATEMENT_PHOTO_MAX)fail('Ảnh tường trình quá lớn hoặc không hợp lệ.');
 $size=@getimagesizefromstring($bytes);if(!$size||$size[2]!==IMAGETYPE_JPEG||min($size[0],$size[1])<120||max($size[0],$size[1])>2000)fail('Ảnh tường trình không hợp lệ. Hãy chọn hoặc chụp lại.');
 $image=@imagecreatefromstring($bytes);if(!$image)fail('Không đọc được ảnh tường trình.');
 ob_start();imagejpeg($image,null,82);$clean=ob_get_clean();imagedestroy($image);return $clean;
}
function statement_find(App $a,mixed $id): array {
 $s=$a->one("SELECT s.*,u.name,r.status log_status FROM {{statements}} s JOIN {{users}} u ON u.id=s.user_id LEFT JOIN {{event_log}} r ON r.id=s.event_log_id WHERE s.id=? AND s.status<>'cancelled'",[entry_uuid($id)]);
 if(!$s||$s['log_status']==='deleted')fail('Không tìm thấy tường trình hoặc đã bị bỏ.',404);return $s;
}
function statement_rows(App $a,string $where,array $params,string $tail='ORDER BY s.updated_at DESC LIMIT 300'): array {
 $rows=$a->all("SELECT s.id,s.event_log_id,s.user_id,u.name,s.incident_day,s.title,s.status,s.round,s.requested_at,s.submitted_at,s.reviewed_at,s.review_note,s.version,p.body,COALESCE(p.photos,0) photos,r.event_date log_day,r.description log_text,(SELECT name FROM {{users}} WHERE id=s.requested_by) requester_name,(SELECT x.name FROM {{statement_proxies}} v JOIN {{users}} x ON x.id=v.user_id WHERE v.statement_id=s.id AND v.round=s.round) proxy_name,(SELECT name FROM {{users}} WHERE id=s.reviewed_by) reviewer_name FROM {{statements}} s JOIN {{users}} u ON u.id=s.user_id LEFT JOIN {{statement_submissions}} p ON p.statement_id=s.id AND p.round=s.round LEFT JOIN {{event_log}} r ON r.id=s.event_log_id WHERE s.status<>'cancelled' AND s.round>0 AND (s.event_log_id IS NULL OR r.status<>'deleted') AND ".$where.' '.$tail,$params);
 foreach($rows as &$r){foreach(['user_id','round','photos','version'] as $k)$r[$k]=(int)$r[$k];foreach(['requested_at','submitted_at','reviewed_at'] as $k)$r[$k]=$r[$k]===null?null:(int)$r[$k];$r['body']=(string)$r['body'];
  $r['day']=$r['log_day']??$r['incident_day'];$r['subject']=mb_substr(trim(preg_replace('/\s+/u',' ',(string)($r['log_text']??$r['title']))),0,200,'UTF-8');unset($r['log_day'],$r['log_text']);}
 unset($r);return $rows;
}
function statements_by_log(App $a,array $ids): array {
 $out=[];if($ids)foreach(statement_rows($a,'s.event_log_id IN ('.implode(',',array_fill(0,count($ids),'?')).')',array_values($ids),'ORDER BY u.name') as $s)$out[$s['event_log_id']][]=$s;return $out;
}
// Bản bị yêu cầu viết lại mà nhân viên này chưa nộp lại (hiện ở Chấm công và đầu trang Event log).
function statement_pending_for(App $a,int $user): array {return statement_rows($a,"s.user_id=? AND s.status='redo' AND COALESCE(r.status,'')<>'void'",[$user],'ORDER BY s.reviewed_at LIMIT 20');}
// Khung Tường trình đầu trang Event log: Admin/Quản lý thấy bản chờ xem + bản đang chờ viết lại; nhân viên thấy bản của mình còn dở.
function statement_box(App $a): array {
 $manager=statement_manager($a);$me=(int)$a->user['id'];
 return ['can_review'=>$manager,'can_submit'=>$a->user['role']==='employee','max'=>rule_setting('statement_max_photos'),
  'review'=>$manager?statement_rows($a,"s.status='submitted' AND COALESCE(r.status,'')<>'void'",[],'ORDER BY s.submitted_at LIMIT 100'):[],
  'missing'=>$manager?statement_rows($a,"s.status='redo' AND COALESCE(r.status,'')<>'void'",[],'ORDER BY s.reviewed_at LIMIT 100'):[],
  'mine'=>$manager?[]:[...statement_pending_for($a,$me),...statement_rows($a,"s.user_id=? AND s.status='submitted'",[$me],'ORDER BY s.submitted_at DESC LIMIT 20')]];
}
// Báo Telegram qua cron: redo / ok / for (nộp hộ) cho nhân viên, new cho Admin + Quản lý (kèm ảnh). Chỉ giữ tin mới nhất của mỗi tường trình.
function statement_touch(App $a,string $id,array $set,string $notify=''): void {
 $set+=['notify'=>$notify,'notify_at'=>now_ms(),'updated_at'=>now_ms()];
 $a->run('UPDATE {{statements}} SET '.implode(',',array_map(fn($k)=>$k.'=?',array_keys($set))).',version=version+1 WHERE id=?',[...array_values($set),$id]);
}
function statement_log(App $a,?string $log,string $action,string $note): void {if($log!==null)finance_audit($a,'log',$log,$action,$note);}
// Dòng tường trình của một người ở một log, chưa có (hoặc đã bỏ) thì tạo để lưu lượt nộp mới.
function statement_open(App $a,string $log,int $user): array {
 $row=$a->one('SELECT * FROM {{event_log}} WHERE id=?',[$log]);if(!$row||in_array($row['status'],['deleted','void'],true))fail('Sự việc không còn hiệu lực.',404);
 if(!$a->one("SELECT id FROM {{users}} WHERE id=? AND role='employee' AND archived=0 AND status!='inactive'",[$user]))fail('Chỉ thêm tường trình của Nhân viên đang làm.');
 $find=fn()=>$a->one('SELECT * FROM {{statements}} WHERE event_log_id=? AND user_id=? FOR UPDATE',[$log,$user]);$old=$find();if($old)return $old;
 $now=now_ms();$a->run("INSERT INTO {{statements}}(id,event_log_id,user_id,incident_day,title,status,review_note,created_at,updated_at) VALUES(?,?,?,?,'','requested','',?,?)",[uuid_v4(),$log,$user,strlen((string)$row['event_date'])===10?$row['event_date']:local_day($now),$now,$now]);return $find();
}
// Gắn bản nhân viên tự nộp vào một log. Log đã có yêu cầu chưa nộp của người đó thì bản này thay vào.
function statement_link(App $a,mixed $id,string $log): void {
 $s=statement_find($a,$id);if($s['event_log_id']!==null)fail('Tường trình này đã gắn vào một sự việc.',409);
 $row=$a->one('SELECT id,user_id,status FROM {{event_log}} WHERE id=?',[entry_uuid($log)]);if(!$row||in_array($row['status'],['deleted','void'],true))fail('Không tìm thấy sự việc.',404);
 if($row['user_id']!==null&&(int)$row['user_id']!==(int)$s['user_id'])fail('Sự việc này ghi về người khác. Chọn sự việc của '.$s['name'].' hoặc nhật ký chung.');
 $old=$a->one('SELECT id,status,round FROM {{statements}} WHERE event_log_id=? AND user_id=? FOR UPDATE',[$row['id'],$s['user_id']]);
 if($old){if((int)$old['round']>0&&$old['status']!=='cancelled')fail('Sự việc này đã có tường trình của '.$s['name'].'.',409);
  if((int)$old['round']>0)$a->run('UPDATE {{statements}} SET event_log_id=NULL WHERE id=?',[$old['id']]);else $a->run('DELETE FROM {{statements}} WHERE id=?',[$old['id']]);}
 $a->run('UPDATE {{statements}} SET event_log_id=?,updated_at=?,version=version+1 WHERE id=?',[$row['id'],now_ms(),$s['id']]);
 statement_log($a,$row['id'],'statement_link','Gắn tường trình '.$s['name'].' đã nộp.');
}
function statement_input(array $b): array {
 $list=$b['photos']??null;$max=rule_setting('statement_max_photos');$body=input_text($b['body']??'','Nội dung viết thêm',0,3000);
 if(!is_array($list)||!array_is_list($list)||!$list)fail('Cần ít nhất 1 ảnh bản tường trình.');if(count($list)>$max)fail('Tối đa '.$max.' ảnh mỗi lần nộp.');
 return [$body,array_map('statement_photo',$list)];
}
// Lưu một lượt nộp. Nộp hộ (chủ dự án yêu cầu 24/12/2026): Admin/Quản lý đã cầm bản giấy nên thành Đã nhận luôn; người được Viết Event Log nộp hộ thì vẫn chờ xem.
function statement_store(App $a,array $s,string $key,string $body,array $photos,bool $proxy=false): void {
 $now=now_ms();$round=(int)$s['round']+1;$a->run('INSERT INTO {{statement_submissions}}(statement_id,round,client_key,body,photos,submitted_at) VALUES(?,?,?,?,?,?)',[$s['id'],$round,$key,$body,count($photos),$now]);
 foreach($photos as $i=>$jpeg)$a->run('INSERT INTO {{statement_photos}}(statement_id,round,idx,photo_jpeg) VALUES(?,?,?,?)',[$s['id'],$round,$i+1,$jpeg]);
 if($proxy)$a->run('INSERT INTO {{statement_proxies}}(statement_id,round,user_id) VALUES(?,?,?)',[$s['id'],$round,$a->user['id']]);
 $done=$proxy&&statement_manager($a);
 statement_touch($a,$s['id'],['status'=>$done?'accepted':'submitted','round'=>$round,'submitted_at'=>$now]+($done?['reviewed_by'=>$a->user['id'],'reviewed_at'=>$now,'review_note'=>'']:[]),$done?'for':'new');
 statement_log($a,$s['event_log_id'],'statement_in',($proxy?'Nộp hộ tường trình của '.$a->scalar('SELECT name FROM {{users}} WHERE id=?',[$s['user_id']]):'Nộp tường trình').($round>1?' lần '.$round:'').' · '.count($photos).' ảnh.');
}
// Người ghi log nộp luôn bản của nhân viên liên quan.
function statement_proxy(App $a,string $log,int $user,array $b,?string $key=null): string {
 if(!log_permissions($a)['can_manage'])fail('Bạn chưa được cấp quyền Event log.',403);
 [$body,$photos]=statement_input($b);$s=statement_open($a,$log,$user);
 if(!in_array($s['status'],[...STATEMENT_OPEN,'cancelled'],true))fail('Người này đã có tường trình ở sự việc này.',409);if((int)$s['round']>=20)fail('Đã nộp quá nhiều lần. Bỏ bản này rồi nộp lại.',409);
 statement_store($a,$s,$key??uuid_v4(),$body,$photos,$user!==(int)$a->user['id']);return $s['id'];
}
function statement_routes(App $a,string $path,array $b,string $method): ?array {
 if($path!=='/statements'&&!str_starts_with($path,'/statements/'))return null;
 $me=(int)$a->user['id'];$manager=statement_manager($a);$now=now_ms();
 if($path==='/statements'&&$method==='GET'){$month=valid_month($_GET['month']??null);
  return [200,['month'=>$month,'rows'=>statement_rows($a,"LEFT(COALESCE(NULLIF(r.event_date,''),s.incident_day),7)=?",[$month],"ORDER BY COALESCE(NULLIF(r.event_date,''),s.incident_day) DESC,u.name LIMIT 500")]];}
 if($path==='/statements/submit'&&$method==='POST'){
  $key=entry_uuid($b['key']??null);$sid=$a->scalar('SELECT statement_id FROM {{statement_submissions}} WHERE client_key=?',[$key]);if($sid)return [200,['ok'=>true,'id'=>$sid,'already_saved'=>true]];
  if(($b['for_user']??null)!==null&&$b['for_user']!==$me){if(!is_int($b['for_user']))fail('Nhân viên không hợp lệ.');return [201,['ok'=>true,'id'=>statement_proxy($a,entry_uuid($b['event_log_id']??null),$b['for_user'],$b,$key)]];}
  if($a->user['role']!=='employee')fail('Chỉ Nhân viên nộp tường trình của mình. Nộp hộ thì mở sự việc trong Event log.',403);
  [$body,$photos]=statement_input($b);
  $id=$b['id']??null;$log=$b['event_log_id']??null;$s=null;
  if($id!==null){$s=statement_find($a,$id);if((int)$s['user_id']!==$me)fail('Đây không phải tường trình của bạn.',403);}
  elseif($log!==null){$row=$a->one('SELECT * FROM {{event_log}} WHERE id=?',[entry_uuid($log)]);if(!$row||in_array($row['status'],['deleted','void'],true))fail('Sự việc không còn hiệu lực.',404);
   $s=$a->one('SELECT * FROM {{statements}} WHERE event_log_id=? AND user_id=? FOR UPDATE',[$row['id'],$me]);
   if(!$s&&$row['user_id']!==null&&(int)$row['user_id']!==$me)fail('Sự việc này không ghi về bạn.',403);}
  if($s&&$s['status']==='accepted')fail('Tường trình này đã được nhận, không nộp lại được.',409);if($s&&(int)$s['round']>=20)fail('Đã nộp quá nhiều lần. Nhờ Quản lý bỏ bản này rồi nộp lại.',409);
  if(!$s){
   if($log===null){$title=input_text($b['title']??null,'Tóm tắt sự việc',5,300);$day=valid_day($b['incident_day']??null);if($day>local_day($now)||$day<'2020-01-01')fail('Ngày sự việc không được ở tương lai.');}
   else{$title='';$day=strlen((string)$row['event_date'])===10?$row['event_date']:local_day($now);}
   $s=['id'=>uuid_v4(),'round'=>0,'event_log_id'=>$log===null?null:$row['id']];
   $a->run("INSERT INTO {{statements}}(id,event_log_id,user_id,incident_day,title,status,review_note,created_at,updated_at) VALUES(?,?,?,?,?,'submitted','',?,?)",[$s['id'],$s['event_log_id'],$me,$day,$title,$now,$now]);
  }
  statement_store($a,$s+['user_id'=>$me],$key,$body,$photos);
  return [201,['ok'=>true,'id'=>$s['id']]];
 }
 if(preg_match('~^/statements/([a-f0-9-]{36})/photo/(\d{1,2})/(\d{1,2})$~D',$path,$m)&&$method==='GET'){
  $s=statement_find($a,$m[1]);$photo=$a->scalar('SELECT photo_jpeg FROM {{statement_photos}} WHERE statement_id=? AND round=? AND idx=?',[$s['id'],(int)$m[2],(int)$m[3]]);if(!$photo)fail('Không có ảnh.',404);
  header('Content-Type: image/jpeg');header('Content-Disposition: inline');header('Cache-Control: private, max-age=86400');echo $photo;exit;
 }
 if(!preg_match('~^/statements/([a-f0-9-]{36})(?:/(review|link|cancel))?$~D',$path,$m))fail('Không tìm thấy chức năng Tường trình.',404);
 $s=statement_find($a,$m[1]);$action=$m[2]??'';$own=(int)$s['user_id']===$me;
 if($action===''&&$method==='GET'){
  $logs=$manager&&$s['event_log_id']===null?array_map(fn($r)=>['id'=>$r['id'],'day'=>$r['event_date'],'name'=>$r['name'],'text'=>mb_substr(trim(preg_replace('/\s+/u',' ',$r['description'])),0,120,'UTF-8')],$a->all("SELECT r.id,r.event_date,r.description,u.name FROM {{event_log}} r LEFT JOIN {{users}} u ON u.id=r.user_id WHERE (r.user_id=? OR r.user_id IS NULL) AND r.status NOT IN ('deleted','void') AND r.date_precision='day' AND r.event_date>=? ORDER BY r.event_date DESC,r.created_at DESC LIMIT 60",[$s['user_id'],local_day($now-90*86400000)])):[];
  return [200,['statement'=>statement_rows($a,'s.id=?',[$s['id']])[0],'rounds'=>array_map(fn($r)=>['round'=>(int)$r['round'],'body'=>$r['body'],'photos'=>(int)$r['photos'],'submitted_at'=>(int)$r['submitted_at']],$a->all('SELECT round,body,photos,submitted_at FROM {{statement_submissions}} WHERE statement_id=? ORDER BY round DESC',[$s['id']])),'logs'=>$logs,'can_review'=>$manager,'can_proxy'=>!$own&&$s['event_log_id']!==null&&in_array($s['status'],STATEMENT_OPEN,true)&&log_permissions($a)['can_manage'],'mine'=>$own,'max'=>rule_setting('statement_max_photos')]];
 }
 if($method!=='POST')fail('Không tìm thấy chức năng Tường trình.',404);
 if($action==='cancel'){
  if(!$manager&&!($own&&$s['event_log_id']===null&&$s['status']==='submitted'))fail('Chỉ Admin hoặc Quản lý bỏ được tường trình này.',403);
  entry_version($b,$s);statement_touch($a,$s['id'],['status'=>'cancelled']);statement_log($a,$s['event_log_id'],'statement_off','Bỏ tường trình của '.$s['name'].'.');return [200,['ok'=>true]];
 }
 if(!$manager)fail('Chỉ Admin hoặc Quản lý xử lý tường trình.',403);
 if($action==='link'){entry_version($b,$s);statement_link($a,$s['id'],(string)($b['event_log_id']??''));return [200,['ok'=>true]];}
 if($action==='review'){
  $d=$b['decision']??'';if(!in_array($d,['accept','redo'],true))fail('Thao tác không hợp lệ.');entry_version($b,$s);
  if(!($s['status']==='submitted'||$d==='redo'&&$s['status']==='accepted'))fail('Tường trình chưa nộp hoặc đã được xử lý.',409);
  $note=input_text($b['note']??'',$d==='redo'?'Lý do viết lại':'Ghi chú',$d==='redo'?5:0,1000);
  statement_touch($a,$s['id'],['status'=>$d==='accept'?'accepted':'redo','reviewed_by'=>$me,'reviewed_at'=>$now,'review_note'=>$note],$d==='accept'?'ok':'redo');
  statement_log($a,$s['event_log_id'],$d==='accept'?'statement_ok':'statement_redo',($d==='accept'?'Đã nhận tường trình của ':'Yêu cầu viết lại, ').$s['name'].($note!==''?': '.$note:'.'));return [200,['ok'=>true]];
 }
 fail('Không tìm thấy chức năng Tường trình.',404);
}
// Cron mỗi phút: gửi tin đang chờ, mỗi tin một lần, không nhắc lại.
function statement_telegram_tick(App $a,?int $clock=null,?Telegram $tg=null): void {
 $now=$clock??now_ms();
 $a->run("UPDATE {{statements}} SET notify='' WHERE notify<>'' AND notify_at<?",[$now-86400000]);
 if(!class_exists('Telegram'))return;$tg??=new Telegram($a);if(!$tg->configured())return;
 $app=$a->config['app_url'].'/#statement:';$day=fn($d)=>implode('/',array_reverse(explode('-',(string)$d)));
 foreach($a->all("SELECT id,notify FROM {{statements}} WHERE notify<>'' ORDER BY notify_at LIMIT 15") as $q){
  if(!$a->run("UPDATE {{statements}} SET notify='' WHERE id=? AND notify=?",[$q['id'],$q['notify']])->rowCount())continue;
  $s=statement_rows($a,"s.id=? AND COALESCE(r.status,'')<>'void'",[$q['id']])[0]??null;if(!$s)continue;
  $about="\n🗓 ".$day($s['day']).' · '.$s['subject'];$how="\n\nViết tay ra giấy rồi chụp, hoặc chọn ảnh có sẵn trong máy. Nhiều trang thì gửi nhiều ảnh.";
  try{
   if($q['notify']==='new'){
    $text='📄 '.($s['proxy_name']!==null?$s['proxy_name'].' nộp hộ tường trình của '.$s['name']:$s['name'].' đã nộp tường trình').($s['round']>1?' (lần '.$s['round'].')':'').$about.($s['event_log_id']===null?"\n⚠ Chưa gắn vào Event log":'').($s['body']!==''?"\n💬 ".mb_substr($s['body'],0,500,'UTF-8'):'');
    $photos=array_column($a->all('SELECT photo_jpeg FROM {{statement_photos}} WHERE statement_id=? AND round=? ORDER BY idx',[$s['id'],$s['round']]),'photo_jpeg');
    foreach($a->all("SELECT l.chat_id FROM {{telegram_links}} l JOIN {{users}} u ON u.id=l.user_id WHERE u.role IN ('admin','manager') AND u.archived=0 AND u.status!='inactive' ORDER BY u.id") as $m)
     try{$ok=$photos&&$tg->photos((string)$m['chat_id'],$photos,$text);$tg->call('sendMessage',['chat_id'=>$m['chat_id'],'text'=>$ok?'Mở app để bấm Đã nhận hoặc Viết lại.':$text."\n(Telegram chưa nhận được ảnh, xem trong app)",'disable_web_page_preview'=>true]+$tg->button('Xem tường trình',$app.$s['id']));}catch(Throwable $e){$a->meta('telegram_error','Tường trình: '.$e->getMessage());}
    if($s['proxy_name']===null)continue;$q['notify']='for';
   }
   if(!in_array($q['notify'],['redo','ok','for'],true)||$q['notify']==='redo'&&$s['status']!=='redo')continue;
   $chat=$a->scalar('SELECT chat_id FROM {{telegram_links}} WHERE user_id=?',[$s['user_id']]);if(!$chat)continue;
   $redo=$s['status']==='redo'&&$s['review_note']!==''?"\n📌 Cần viết lại: ".$s['review_note']:'';
   $text=match($q['notify']){'for'=>'📄 '.($s['proxy_name']??'Quản lý').' đã đưa bản tường trình của bạn lên app'.$about."\nMở xem, có gì sai thì báo lại.",'redo'=>'📄 Tường trình cần viết lại'.$about.$redo.$how,default=>'✅ Tường trình của bạn đã được nhận'.$about.($s['review_note']!==''?"\n💬 ".$s['review_note']:'')};
   $tg->call('sendMessage',['chat_id'=>$chat,'text'=>$text,'disable_web_page_preview'=>true]+$tg->button(in_array($q['notify'],['ok','for'],true)?'Xem tường trình':'Nộp lại',$app.$s['id']));
  }catch(Throwable $e){$a->meta('telegram_error','Tường trình: '.$e->getMessage());}
 }
}
// Sự việc đưa ra họp (Biên bản họp → Sự việc liên quan): tóm tắt log kèm tường trình mới nhất.
function meeting_log_briefs(App $a,array $ids): array {
 if(!$ids)return [];$ids=array_values(array_unique($ids));$st=statements_by_log($a,$ids);$out=[];
 foreach($a->all("SELECT r.id,r.event_date,r.date_precision,r.description,r.category,r.rule_code,r.status,u.name FROM {{event_log}} r LEFT JOIN {{users}} u ON u.id=r.user_id WHERE r.status<>'deleted' AND r.id IN (".implode(',',array_fill(0,count($ids),'?')).') ORDER BY r.event_date,r.created_at',$ids) as $r)$out[$r['id']]=['id'=>$r['id'],'day'=>$r['event_date'],'name'=>$r['name']??'Chung studio','text'=>$r['description'],'rule_code'=>$r['rule_code'],'status'=>$r['status'],'statements'=>$st[$r['id']]??[]];
 return $out;
}
