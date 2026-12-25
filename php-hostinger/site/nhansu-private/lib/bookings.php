<?php
declare(strict_types=1);
require_once __DIR__.'/people-finance.php';

function uuid_v4(): string {$b=random_bytes(16);$b[6]=chr((ord($b[6])&15)|64);$b[8]=chr((ord($b[8])&63)|128);$h=bin2hex($b);return substr($h,0,8).'-'.substr($h,8,4).'-'.substr($h,12,4).'-'.substr($h,16,4).'-'.substr($h,20);}
function alias_key(string $name): string {
 $name=trim(preg_replace('/\s+/u',' ',input_text($name,'Tên trên Sheet',1,150)));
 // Locale-independent case folding for Vietnamese; do not remove accents or guess identities.
 $upper='ABCDEFGHIJKLMNOPQRSTUVWXYZÀÁẢÃẠĂẰẮẲẴẶÂẦẤẨẪẬÈÉẺẼẸÊỀẾỂỄỆÌÍỈĨỊÒÓỎÕỌÔỒỐỔỖỘƠỜỚỞỠỢÙÚỦŨỤƯỪỨỬỮỰỲÝỶỸỴĐ';
 $lower='abcdefghijklmnopqrstuvwxyzàáảãạăằắẳẵặâầấẩẫậèéẻẽẹêềếểễệìíỉĩịòóỏõọôồốổỗộơờớởỡợùúủũụưừứửữựỳýỷỹỵđ';
 return strtr($name,array_combine(preg_split('//u',$upper,-1,PREG_SPLIT_NO_EMPTY),preg_split('//u',$lower,-1,PREG_SPLIT_NO_EMPTY)));
}
function booking_shift(int $minutes): ?string {return $minutes>=540&&$minutes<840?'day_first':($minutes>=840&&$minutes<1140?'day_second':null);}
function expected_shift(App $a,int $id,string $day,string $shift,bool $snapshot=true): ?array {
 if(!in_array($shift,['day_first','day_second'],true))return null;
 if($snapshot&&($saved=$a->one('SELECT * FROM {{booking_shift_snapshots}} WHERE user_id=? AND day=? AND shift=?',[$id,$day,$shift])))return $saved['source']==='booking'?['expected_at'=>$saved['expected_at'],'late_after'=>$saved['expected_at']+late_grace_ms(substr($day,0,7)),'source'=>'booking','frozen'=>true,'booking_ids'=>json_decode($saved['booking_ids_json'],true)]:null;
 $range=$shift==='day_first'?[540,840]:[840,1140];
 $rows=$a->all("SELECT b.id,b.minutes FROM {{shoot_bookings}} b JOIN {{booking_staff}} s ON s.booking_id=b.id WHERE s.user_id=? AND b.shoot_day=? AND b.status='active' AND b.minutes>=? AND b.minutes<? ORDER BY b.minutes,b.id",[$id,$day,...$range]);
 if($rows)return ['expected_at'=>day_time($day)+$rows[0]['minutes']*60000,'late_after'=>day_time($day)+$rows[0]['minutes']*60000+late_grace_ms(substr($day,0,7)),'source'=>'booking','frozen'=>false,'booking_ids'=>array_values(array_unique(array_column($rows,'id')))];
 return null;
}
// Derive one roster entry per person/day/regular shift from live booking assignments.
// No writes to manual shift_assignments; Sheet edits/cancellations cannot leave stale copies.
function booking_roster(App $a,string $start,string $end): array {
 $own=$a->user['role']==='employee';$rows=$a->all("SELECT b.id,b.shoot_day,b.minutes,s.user_id,u.name,u.role,u.status,u.archived,u.employee_code FROM {{shoot_bookings}} b JOIN {{booking_staff}} s ON s.booking_id=b.id JOIN {{users}} u ON u.id=s.user_id WHERE b.status='active' AND b.shoot_day>=? AND b.shoot_day<=? AND b.minutes>=540 AND b.minutes<1140 AND u.archived=0 AND u.status!='inactive'".($own?' AND s.user_id=?':'').' ORDER BY b.shoot_day,b.minutes,b.id',[$start,$end,...($own?[$a->user['id']]:[])]);
 $out=[];foreach($rows as $r){$shift=booking_shift($r['minutes']);$k=$r['user_id'].'_'.$r['shoot_day'].'_'.$shift;if(!isset($out[$k]))$out[$k]=['id'=>'booking_'.$k,'user_id'=>$r['user_id'],'day'=>$r['shoot_day'],'shift'=>$shift,'name'=>$r['name'],'role'=>$r['role'],'status'=>$r['status'],'archived'=>$r['archived'],'employee_code'=>$r['employee_code'],'source'=>'booking','from_bookings'=>true,'first_minutes'=>$r['minutes'],'expected_at'=>day_time($r['shoot_day'])+$r['minutes']*60000,'late_after'=>day_time($r['shoot_day'])+$r['minutes']*60000+late_grace_ms(substr($r['shoot_day'],0,7)),'booking_ids'=>[]];$out[$k]['booking_ids'][$r['id']]=true;}
 foreach($out as &$r){$r['booking_ids']=array_keys($r['booking_ids']);$r['booking_count']=count($r['booking_ids']);}unset($r);return $out;
}
// Ca studio có khách (bất kỳ lịch đang hoạt động, không xét thợ) trong tháng: 'YYYY-MM-DD:shift' => true.
// Chủ dự án chốt 01/11/2026: Sheet không có cột Thợ nên tính theo khách của cả studio; ca cả studio không có khách mới không tính công.
function booked_shifts(App $a,string $month): array {
 $out=[];foreach($a->all("SELECT b.shoot_day,b.minutes FROM {{shoot_bookings}} b WHERE b.status='active' AND b.shoot_day>=? AND b.shoot_day<=? AND b.minutes>=540 AND b.minutes<1140",[$month.'-01',$month.'-31']) as $r)if($shift=booking_shift((int)$r['minutes']))$out[$r['shoot_day'].':'.$shift]=true;
 return $out;
}
// Ca cả studio không có khách theo lịch (đồng bộ từ Sheet) trong cả tháng, từ BOOKING_CREDIT_FROM; cách tính giống booked_shifts.
// Chủ dự án yêu cầu 02/11/2026 (VD khách đầu tiên 15h thì Ca 1 là ca không khách) để cuối tháng thưởng trên phiếu lương.
// past: ca đã hết giờ (14:00 / 19:00); upcoming: ca chưa hết giờ, hiện còn trống (Sheet còn có thể thêm khách).
function studio_empty_shifts(App $a,string $month,?int $now=null): ?array {
 $last=gmdate('Y-m-t',strtotime($month.'-01T00:00:00Z'));if($last<BOOKING_CREDIT_FROM)return null;
 $now??=now_ms();$booked=booked_shifts($a,$month);$out=['past'=>[],'upcoming'=>[]];
 for($d=max($month.'-01',BOOKING_CREDIT_FROM);$d<=$last;$d=gmdate('Y-m-d',strtotime($d.'T00:00:00Z')+86400))
  foreach(SHIFTS as $s)if(!isset($booked[$d.':'.$s['id']]))$out[day_time($d,$s['end'])<=$now?'past':'upcoming'][]=$d.':'.$s['id'];
 return $out;
}
// Tiền Tip (chủ dự án yêu cầu 02/11/2026): chụp xong ghi Tip ở Sửa lịch (hoặc cột Tip trên Sheet); tổng Tip của tháng chia đều cho
// mọi Nhân viên đang làm (Huy, Cường, Tín → /3, chủ dự án chốt 02/11/2026, kể cả nhóm Trực Fanpage), tự điền vào khoản "Tiền khách Tips" trên phiếu lương / phiếu thưởng.
// Mỗi lần số Tip của một lịch đổi thì ghi booking_tip_log (ai nhập, lúc nào, web hay Sheet) để xem nhật ký khi bấm vào khoản Tips.
// Số tiền: 100000, 100.000, 100k; số dưới 1.000 coi là nghìn đồng như cách ghi trên Sheet (VD 50 = 50.000đ).
function booking_tip_vnd(?string $label): int {
 $v=preg_replace('/\s+/u','',(string)$label);if($v===''||!preg_match('/^(\d[\d.,]*)(k|đ|d|vnđ|vnd)?$/iuD',$v,$m))return 0;
 $n=preg_match('/^\d+[.,]\d{1,2}$/D',$m[1])?(float)str_replace(',','.',$m[1]):(float)preg_replace('/[.,]/','',$m[1]);
 if(strtolower($m[2]??'')==='k'||$n<1000)$n*=1000;return (int)round($n);
}
function booking_tip_log(App $a,array $row,string $oldLabel,string $label,string $source,?int $actor): void {
 $old=booking_tip_vnd($oldLabel);$new=booking_tip_vnd($label);if($old===$new)return;
 $a->run('INSERT INTO {{booking_tip_log}}(booking_id,shoot_day,minutes,customer_name,old_amount,amount,label,source,actor_id,time) VALUES(?,?,?,?,?,?,?,?,?,?)',[$row['id'],$row['shoot_day'],(int)$row['minutes'],$row['customer_name'],$old,$new,mb_substr($label,0,50),$source,$actor,now_ms()]);
 if($new>0&&function_exists('tg_group_queue')){$today=local_day(now_ms());$log=(int)$a->scalar('SELECT LAST_INSERT_ID()');
  if($row['shoot_day']<=$today&&$row['shoot_day']>=gmdate('Y-m-d',strtotime($today.'T00:00:00Z')-TIP_CHEER_DAYS*86400)&&rule_setting('tip_cheer')===1)tg_group_queue($a,'tip',(string)$log);}
}
// Báo Tip lên box chat nhóm (chủ dự án yêu cầu 25/12/2026, chọn mẫu 2, tạo động lực): ai nhập, web hay Sheet cũng báo; sửa số thì tin ngắn; xóa Tip thì không báo.
// Chỉ khách chụp trong 7 ngày gần nhất để nhập bù tháng cũ không dồn tin.
const TIP_CHEER_DAYS=7;
const TIP_CHEER_LINES=['Khách vui mới tip, cả team làm quá tốt! 🔥','Khách ra về mà cười tươi là biết hôm nay mình làm tốt rồi! 😍','Làm bằng cái tâm, khách cảm được liền. Tiếp tục nhé! 💪','Một chút tận tình, một khoản xứng đáng. Quá đỉnh! 🌟','Khách tip là khách đã thương mình rồi đó. Cảm ơn cả team! ❤️','Team mình hôm nay chất lượng ghê. Giữ phong độ nha! 🚀','Ảnh đẹp, người dễ thương, khách không tip mới lạ! 📸','Từng nụ cười với khách đều đáng giá. Cảm ơn mọi người! 🌷','Lại thêm một khách hài lòng ra về. Tự hào quá! 🏆','Công sức của cả team được khách ghi nhận rồi nè! 👏','Ting ting nghe vui tai ghê. Khách sau mình làm tốt hơn nữa nhé! 🎶','Phục vụ có tâm, niềm vui có thưởng. Cố lên cả nhà! ✨'];
function tip_cheer_text(App $a,int $log): ?array {
 $l=$a->one('SELECT l.*,u.name by_name FROM {{booking_tip_log}} l LEFT JOIN {{users}} u ON u.id=l.actor_id WHERE l.id=?',[$log]);
 if(!$l||rule_setting('tip_cheer')!==1||$a->one('SELECT id FROM {{booking_tip_log}} WHERE booking_id=? AND id>?',[$l['booking_id'],$log]))return null;
 $month=substr($l['shoot_day'],0,7);$t=tip_month($a,$month);$b=array_column($t['items'],null,'id')[$l['booking_id']]??null;if(!$b)return null;
 $h=fn($x)=>htmlspecialchars((string)$x,ENT_NOQUOTES|ENT_SUBSTITUTE,'UTF-8');$vnd=fn($v)=>number_format((float)$v,0,',','.').'đ';$who=trim($b['customer_name']);$who=$who===''?'Khách':(str_starts_with(booking_fold($who),'khach')?$who:'Khách '.$who);
 // Số đã báo của khách này; Sheet cấp mã mới cho dòng cũ (lịch cũ không còn hoạt động) thì vẫn là khách đó.
 $was=$a->scalar("SELECT l.amount FROM {{booking_tip_log}} l JOIN {{telegram_group_outbox}} q ON q.kind='tip' AND q.ref_id=l.id AND q.state='sent' LEFT JOIN {{shoot_bookings}} b ON b.id=l.booking_id WHERE l.id<? AND (l.booking_id=? OR (l.shoot_day=? AND l.minutes=? AND l.customer_name=? AND COALESCE(b.status,'')<>'active')) ORDER BY l.id DESC LIMIT 1",[$log,$l['booking_id'],$l['shoot_day'],$l['minutes'],$l['customer_name']]);
 $was=$was===false||$was===null?null:(int)$was;$sum=(int)$b['amount'];if($was===$sum)return null;
 $last=function(string $n){$w=preg_split('/\s+/u',trim($n));return end($w);};$all=[];foreach($t['people'] as $p)$all[(int)$p['id']]=$p['name'];$short=array_count_values(array_map($last,$all));
 $call=fn(int $u)=>$short[$last($all[$u])]>1?$all[$u]:$last($all[$u]);$n=count($b['users']);if(!$n)return null;$names=implode(', ',array_map($call,$b['users']));
 $each='💰 '.$h($names).($n>1?' mỗi người':'').' <b>+'.$vnd(round($sum/$n)).'</b>';$button=['🎁 Xem phiếu thưởng','/#payroll',null,'HTML'];
 $min=(int)$b['minutes'];$shift=$min<540?'':($min<840?'Ca 1':($min<1140?'Ca 2':'OT'));$pkg=trim($b['package_label']);$known=booking_package_find(booking_package_code($pkg));$pkg=$known['name']??$pkg;
 $info='📸 '.$h($who).($shift!==''?' · '.$shift:'').' · '.booking_hm($min).($pkg!==''?' · Gói '.$h($pkg):'');$d=fn(string $x)=>substr($x,8,2).'/'.substr($x,5,2);
 if($was!==null)return ["✏️ <b>Sửa lại Tip: ".$vnd($was).' → '.$vnd($sum)."</b>\n\n".$info.' · '.$d($l['shoot_day'])."\n".$each,...$button];
 $shares=$t['shares'];$same=count(array_unique($shares))===1;
 $total='📈 Tip tháng '.(int)substr($month,5,2).': <b>'.$vnd($t['total']).'</b>'.($same?' · '.(count($shares)>1?'mỗi người đã có':$h($call(array_key_first($shares))).' đã có').' <b>'.$vnd(reset($shares)).'</b>':"\n👥 ".implode(' · ',array_map(fn($u)=>$h($call($u)).' <b>'.$vnd($shares[$u]).'</b>',array_keys($shares))));
 $day=local_day((int)$l['time']);$by=$l['source']==='sheet'?'Nhập trên Google Sheet':$h($last((string)$l['by_name'])).' nhập';
 return ['🎉💝 <b>TING TING! KHÁCH TIP '.$vnd($sum)."</b> 💝🎉\n\n".$info."\n".$each."\n".$total."\n\n<i>".TIP_CHEER_LINES[$log%count(TIP_CHEER_LINES)]."</i>\n\n✍️ ".$by.' · '.($day===$l['shoot_day']?'':'khách ngày ').$d($l['shoot_day']),...$button];
}
// Tip của tháng: các lịch đang hoạt động có Tip; chia đều cho Nhân viên đang làm thuộc nhóm thưởng có khoản Tips (Đợt 4), làm tròn tới đồng.
// Từng khách chọn được chia cho ai (chủ dự án yêu cầu 24/12/2026: không phải ca nào cũng đủ 3 người): booking_tip_splits; không có dòng = chia đều tất cả.
function tip_people(App $a): array {$profiles=payroll_profiles($a);return array_values(array_filter(finance_people($a),fn($p)=>payroll_group_has($profiles[(int)$p['id']]??'photo','tips')));}
function tip_month(App $a,string $month): array {
 $items=[];$total=0;foreach($a->all("SELECT id,shoot_day,minutes,customer_name,package_label,note,tip_label FROM {{shoot_bookings}} WHERE status='active' AND shoot_day>=? AND shoot_day<=? AND tip_label<>'' ORDER BY shoot_day,minutes,id",[$month.'-01',$month.'-31']) as $r){$v=booking_tip_vnd($r['tip_label']);if($v<=0)continue;$total+=$v;$items[]=$r+['amount'=>$v];}
 $people=tip_people($a);$split=count($people);
 $all=array_map(fn($p)=>(int)$p['id'],$people);$picks=[];foreach($a->all('SELECT s.*,u.name by_name FROM {{booking_tip_splits}} s JOIN {{shoot_bookings}} b ON b.id=s.booking_id LEFT JOIN {{users}} u ON u.id=s.updated_by WHERE b.shoot_day>=? AND b.shoot_day<=?',[$month.'-01',$month.'-31']) as $r)$picks[$r['booking_id']]=$r;
 // Cộng theo số người chia rồi mới chia và làm tròn, để cả tháng chia đều vẫn đúng như cũ.
 $custom=0;$sum=[];foreach($items as &$i){$p=$picks[$i['id']]??null;$users=$p?array_values(array_intersect($all,json_decode($p['users_json'],true)?:[])):[];$i['split_by']=null;
  if($users&&count($users)<$split){$custom++;$i['split_by']=(string)$p['by_name'];}else $users=$all;$i['users']=$users;foreach($users as $u)$sum[$u][count($users)]=($sum[$u][count($users)]??0)+$i['amount'];}unset($i);
 $shares=[];foreach($all as $u){$v=0;foreach($sum[$u]??[] as $n=>$t)$v+=$t/$n;$shares[$u]=(int)round($v);}
 return ['custom'=>$custom,'shares'=>$shares,'total'=>$total,'split'=>$split,'share'=>$split?(int)round($total/$split):0,'people'=>array_map(fn($p)=>['id'=>(int)$p['id'],'name'=>$p['name']],$people),'items'=>$items];
}
// Phần Tip tự chia của một nhân viên trong tháng; null = tháng trước khi áp dụng hoặc người không thuộc danh sách chia.
function tip_share(App $a,string $month,int $user,?array $t=null): ?int {
 if($month<PROGRESS_BONUS_FROM)return null;$t??=tip_month($a,$month);
 return $t['shares'][$user]??null;
}
// Ai có chấm công lúc khách chụp, để gợi ý chia Tip: id lịch => [user_id]; lịch chưa tới giờ thì bỏ qua.
function tip_present(App $a,array $t,int $now): array {
 $rows=array_values(array_filter($t['items'],fn($r)=>day_time($r['shoot_day'])+(int)$r['minutes']*60000<=$now));if(!$rows||!$t['people'])return [];
 $ids=array_column($t['people'],'id');$days=array_column($rows,'shoot_day');$present=attendance_presence($a,$ids,min($days),max($days),$now);$out=[];
 foreach($rows as $r){$from=day_time($r['shoot_day'])+(int)$r['minutes']*60000;$to=$from+booking_length($r['package_label'],$r['note'])*60000;$out[$r['id']]=array_values(array_filter($ids,fn($u)=>credit_present($present[$u]??[],$from,$to)!==null));}
 return $out;
}
// Lưu người được chia Tip của một hoặc nhiều khách: items [{id,users:[id]}]. Đủ mọi người thì bỏ dòng (về chia đều).
function tip_split_save(App $a,array $b): array {
 $a->requireManager();$month=valid_month($b['month']??'');if($month<PROGRESS_BONUS_FROM)fail('Tip tự chia áp dụng từ tháng 11/2026.',409);
 if($a->closure($month))fail('Tháng này đã chốt lương, không sửa chia Tip được.',409);
 $list=$b['items']??null;if(!is_array($list)||!$list||count($list)>500)fail('Chưa chọn khách.');$n=0;
 $a->tx(function()use($a,$month,$list,&$n){$t=tip_month($a,$month);$items=array_column($t['items'],null,'id');$all=array_column($t['people'],'id');
  foreach($list as $x){$i=is_array($x)&&is_string($x['id']??null)?($items[$x['id']]??null):null;if(!$i)fail('Khách này không còn Tip trong tháng. Tải lại rồi thử lại.',409);
   if(tip_split_apply($a,$i['id'],$i['users'],$all,$x['users']??null))$n++;}});
 return ['ok'=>true,'changed'=>$n];
}
function tip_split_apply(App $a,string $id,array $was,array $all,mixed $users): bool {
 if(!is_array($users)||!$users)fail('Tip phải chia cho ít nhất 1 người.');foreach($users as $u)if(!is_int($u)||!in_array($u,$all,true))fail('Người được chia không hợp lệ.');
 $users=array_values(array_intersect($all,$users));if($users===$was)return false;
 if(count($users)===count($all))$a->run('DELETE FROM {{booking_tip_splits}} WHERE booking_id=?',[$id]);
 else $a->run('INSERT INTO {{booking_tip_splits}}(booking_id,users_json,updated_by,updated_at) VALUES(?,?,?,?) ON DUPLICATE KEY UPDATE users_json=VALUES(users_json),updated_by=VALUES(updated_by),updated_at=VALUES(updated_at)',[$id,json_encode($users),$a->user['id'],now_ms()]);
 $a->run('INSERT INTO {{booking_audit}}(booking_id,actor_id,action,before_json,after_json,time) VALUES(?,?,?,?,?,?)',[$id,$a->user['id'],'tip_split',json_encode(['users'=>$was]),json_encode(['users'=>$users]),now_ms()]);return true;
}
// Chọn người chia Tip ngay trong Lịch chụp: Admin/Quản lý, và người có quyền Lên lịch chụp khi bật tip_split_staff.
function tip_split_can(App $a): bool {return in_array($a->user['role'],['admin','manager'],true)||(rule_setting('tip_split_staff')===1&&booking_permissions($a)['can_create']);}
function tip_booking_users(App $a,array $ids,array $all): array {
 $out=[];if($ids)foreach($a->all('SELECT booking_id,users_json FROM {{booking_tip_splits}} WHERE booking_id IN ('.implode(',',array_fill(0,count($ids),'?')).')',$ids) as $r)$out[$r['booking_id']]=array_values(array_intersect($all,json_decode($r['users_json'],true)?:[]))?:$all;return $out;
}
// Người chia gửi kèm khi lưu Tip của một lịch; không đổi thì bỏ qua (kể cả tháng đã chốt).
function tip_booking_split(App $a,string $id,string $day,mixed $users): bool {
 $all=array_map(fn($p)=>(int)$p['id'],tip_people($a));$was=tip_booking_users($a,[$id],$all)[$id]??$all;
 if(is_array($users)&&array_values(array_intersect($all,$users))===$was)return false;
 if(!tip_split_can($a))fail('Chỉ Admin / Quản lý chọn được chia Tip cho ai.',403);$m=substr($day,0,7);
 if($m<PROGRESS_BONUS_FROM)fail('Tip tự chia áp dụng từ tháng 11/2026.',409);if($a->closure($m))fail('Tháng này đã chốt lương, không sửa chia Tip được.',409);
 return tip_split_apply($a,$id,$was,$all,$users);
}
function tip_label_input(mixed $v,string $label='Tip'): string {$v=input_text($v,$label,0,50);if($v!==''&&!preg_match('/^[0-9][0-9., ]*(k|K|đ|d|vnđ|VNĐ)?$/uD',$v))fail($label.' ghi số tiền, VD 100000 hoặc 100k.');return $v;}
// Ngoại cảnh (chủ dự án yêu cầu 02/11/2026): lịch có chữ "ngoại cảnh" (ô Đặc Biệt, Ghi chú, tên khách, gói hoặc ô khác trên Sheet)
// mà Nhân viên nhóm Thợ chụp có chấm công trong giờ chụp (cùng cách tính có mặt như hoa hồng khách) thì +150.000đ mỗi lịch cho người đó.
// Sheet không có cột Thợ nên xét theo chấm công của mọi Nhân viên nhóm Thợ chụp; tự điền khoản Ngoại cảnh, không sửa tay.
const OUTDOOR_BONUS_VND=150000;
function booking_is_outdoor(array $r): bool {
 $text=implode(' ',[$r['customer_name']??'',$r['package_label']??'',$r['note']??'']);
 foreach(json_decode((string)($r['sheet_fields_json']??''),true)?:[] as $f)if(is_array($f))$text.=' '.($f['value']??'');
 return str_contains(booking_fold($text),'ngoai canh');
}
function outdoor_month(App $a,string $month,int $now): array {
 $start=$month.'-01';$end=gmdate('Y-m-t',strtotime($start.'T00:00:00Z'));$today=local_day($now);$minute=intdiv($now-day_time($today),60000);$rows=[];
 foreach($a->all("SELECT id,shoot_day,minutes,customer_name,package_label,note,sheet_fields_json FROM {{shoot_bookings}} WHERE status='active' AND shoot_day>=? AND shoot_day<=? ORDER BY shoot_day,minutes,id",[$start,$end]) as $r)
  if(booking_is_outdoor($r)&&!($r['shoot_day']>$today||($r['shoot_day']===$today&&(int)$r['minutes']>$minute)))$rows[]=$r;
 $profiles=payroll_profiles($a);$people=array_values(array_filter(array_map(fn($p)=>(int)$p['id'],finance_people($a)),fn($id)=>payroll_group_has($profiles[$id]??'photo','outdoor')));$present=$rows?attendance_presence($a,$people,$start,$end,$now):[];$out=[];
 foreach($people as $id)$out[$id]=['count'=>0,'amount'=>0,'days'=>[],'missed'=>[],'excluded'=>[]];$credit=$rows?credit_context($a,$start,$end):[];
 foreach($rows as $r){$from=day_time($r['shoot_day'])+(int)$r['minutes']*60000;$to=$from+booking_length($r['package_label'],$r['note'])*60000;$key=$r['shoot_day'].' '.booking_hm((int)$r['minutes']);
  foreach($people as $id){$in=credit_present($present[$id]??[],$from,$to);
   if($in!==null&&($v=credit_verdict($credit,$id,$r,$in))){$out[$id]['excluded'][]=credit_item($r,$v,1);continue;}
   if($in!==null){$out[$id]['count']++;$out[$id]['amount']+=rule_setting('outdoor_bonus',$month);$out[$id]['days'][]=$key;}else $out[$id]['missed'][]=$key;}}
 return $out;
}
// Full khách ngày (chủ dự án chốt 25/12/2026): đếm khách cả studio từng ngày theo gói (399/699 = 1, 999/Body/1499 = 2, 2999 = 4, Team mỗi người 1;
// sửa ở Cài đặt quy định), đủ full_day_target thì mỗi người có khoản này và có chấm công hôm đó được full_day_vnd. Tự tính từ FULL_DAY_FROM, tháng trước nhập tay.
const FULL_DAY_FROM='2026-12';
// Gói chưa chọn hoặc gói lạ tính 1 khách (khách tới mới chọn 399/699).
function full_day_weight(string $label,string $month): int {$k='full_'.booking_package_price($label);return rule_setting_def($k)?rule_setting($k,$month):1;}
// ngày => ['customers','items']; $shotAt: chỉ tính lịch đã tới giờ chụp (phiếu lương), null = mọi lịch đang hoạt động (Lịch chụp).
function full_day_counts(App $a,string $start,string $end,?int $shotAt=null): array {
 $rows=$a->all("SELECT id,shoot_day,minutes,customer_name,package_label FROM {{shoot_bookings}} WHERE status='active' AND shoot_day>=? AND shoot_day<=? ORDER BY shoot_day,minutes,id",[$start,$end]);
 if($shotAt!==null)$rows=array_values(array_filter($rows,fn($r)=>day_time($r['shoot_day'])+(int)$r['minutes']*60000<=$shotAt));
 $items=booking_customer_items($a,$rows);$out=[];
 foreach($rows as $r){$n=$items[$r['id']]['customers']*full_day_weight($r['package_label'],substr($r['shoot_day'],0,7));$d=$r['shoot_day'];$out[$d]??=['customers'=>0,'items'=>[]];$out[$d]['customers']+=$n;
  if($n)$out[$d]['items'][]=['time'=>booking_hm((int)$r['minutes']),'customer_name'=>$r['customer_name'],'package_label'=>$r['package_label'],'customers'=>$n];}
 return $out;
}
// Các ngày full của tháng: mỗi ngày kèm 'users' = nhân viên có chấm công hôm đó (Ca 1, Ca 2, OT hoặc ngoại cảnh, kể cả chấm hộ).
function full_day_month(App $a,string $month,int $now): array {
 $target=rule_setting('full_day_target',$month);if($month<FULL_DAY_FROM||$target<1)return [];
 $start=$month.'-01';$end=gmdate('Y-m-t',strtotime($start.'T00:00:00Z'));$days=array_filter(full_day_counts($a,$start,$end,$now),fn($d)=>$d['customers']>=$target);if(!$days)return [];$in=[];
 foreach($a->all("SELECT DISTINCT user_id,work_date day FROM {{events}} WHERE type='in' AND work_date>=? AND work_date<=? UNION SELECT DISTINCT user_id,shoot_day FROM {{outdoor_checkins}} WHERE status='active' AND shoot_day>=? AND shoot_day<=?",[$start,$end,$start,$end]) as $r)$in[$r['day']][]=(int)$r['user_id'];
 $out=[];foreach($days as $d=>$x)$out[]=['day'=>$d]+$x+['users'=>$in[$d]??[]];return $out;
}
function expected_shifts(App $a,int $id,string $day): array {$out=[];foreach(['day_first','day_second'] as $shift)if($e=expected_shift($a,$id,$day,$shift))$out[$shift]=$e;return $out;}
function freeze_booking_shift(App $a,int $id,string $day,string $shift): void {
 if($a->one('SELECT user_id FROM {{booking_shift_snapshots}} WHERE user_id=? AND day=? AND shift=?',[$id,$day,$shift]))return;
 $e=expected_shift($a,$id,$day,$shift,false)??['expected_at'=>bounds($day,$shift)['start'],'source'=>'default','booking_ids'=>[]];
 $a->run('INSERT IGNORE INTO {{booking_shift_snapshots}} VALUES(?,?,?,?,?,?,?)',[$id,$day,$shift,$e['expected_at'],$e['source'],json_encode($e['booking_ids'],JSON_THROW_ON_ERROR),now_ms()]);
}
function freeze_existing_booking_day(App $a,string $day): void {
 foreach($a->all("SELECT DISTINCT user_id,shift FROM {{events}} WHERE work_date=? AND type='in' AND shift IN ('day_first','day_second')",[$day]) as $r)freeze_booking_shift($a,$r['user_id'],$day,$r['shift']);
}
// Sheet bỏ trống cả 2 cột thợ: mặc định Huy (chính) - Cường (phụ) như lịch thêm trên web (chủ dự án chốt 30/10/2026).
function relink_booking(App $a,array $row,?array $defaults=null): void {
 $a->run('DELETE FROM {{booking_staff}} WHERE booking_id=?',[$row['id']]);
 if(trim($row['main_alias'])===''&&trim($row['support_alias'])==='')$row=($defaults??booking_default_staff($a,$row['shoot_day']??null))+$row;
 foreach(['main_alias'=>'main','support_alias'=>'support'] as $field=>$role)if($row[$field]!==''){
  $person=$a->one("SELECT u.id FROM {{booking_aliases}} m JOIN {{users}} u ON u.id=m.user_id WHERE m.alias_key=? AND u.archived=0 AND u.status!='inactive'",[alias_key($row[$field])]);
  if($person)$a->run('INSERT IGNORE INTO {{booking_staff}} VALUES(?,?,?)',[$row['id'],$person['id'],$role]);
 }
}
// Thêm lịch trên web (chủ dự án chốt 29/10/2026): mỗi khung giờ 1 khách. Mặc định 399/699 · 1 tiếng (khách tới mới chọn, ô Gói để trống);
// Couple 999, 1499, 2999 phải chọn, chừa 2 tiếng (chụp + make up); Team 349k/người không có số tiếng cố định: chọn giữ chỗ 1–4 tiếng, ghi "Giữ N tiếng".
// Admin, Quản lý và nhân viên được Admin cấp quyền. Lịch mới vào hàng chờ; Apps Script lấy về mỗi phút, chèn dòng vào tab "Tháng N" rồi báo lại.
// Đợt 4 (09/12/2026): danh sách gói, số tiếng sửa ở Cài đặt quy định (booking_packages() trong rules.php).
const BOOKING_TEAM_PRICE=349;
// Body 999k (chủ dự án yêu cầu 05/11/2026): cùng giá Couple 999 nên không phân biệt được bằng số tiền. Web gửi mã 'body', ô Gói ghi "Body 999";
// số tiếng và hệ số hoa hồng vẫn tính theo giá 999 như Couple.
const BOOKING_BODY='body',BOOKING_BODY_LABEL='Body 999';
function booking_package_code(string $label): int|string|null {$price=booking_package_price($label);return $price===999&&str_contains(mb_strtolower($label,'UTF-8'),'body')?BOOKING_BODY:$price;}
// Gói có trong danh sách Cài đặt quy định (cả gói đã ẩn, để sửa lịch cũ không bị chặn). Mã số gửi dạng số, Body dạng 'body'.
function booking_package_ok(mixed $code): bool {return ($code===BOOKING_BODY||is_int($code))&&booking_package_find($code)!==null;}
// Gói hiện riêng ở form Thêm/Sửa lịch: Team và gói có số tiếng khác mặc định (gói 1 tiếng khách tới mới chọn, nằm chung ô mặc định).
function booking_package_listed(array $p): bool {return $p['team']||$p['minutes']!==BOOKING_DEFAULT_MINUTES;}
function booking_package_cell(int|string|null $code): string {return $code===BOOKING_BODY?BOOKING_BODY_LABEL:(string)$code;}
const BOOKING_OPEN_MINUTES=540,BOOKING_CLOSE_MINUTES=1140;
// Lịch thêm trên web mặc định thợ chính Huy, thợ phụ Cường (chủ dự án chốt 29/10/2026); đổi thợ thì sửa trên Sheet.
const BOOKING_DEFAULT_STAFF=['main_alias'=>'huy','support_alias'=>'cuong'];
// Đúng chữ các lựa chọn của cột Makeup và Đặc Biệt (dropdown) trên Sheet; mỗi cột chọn 1, không bắt buộc (chủ dự án chốt 29/10/2026).
const BOOKING_MAKEUP=['nam'=>'Nam','nu'=>'Nữ','toc'=>'Làm Tóc'];
const BOOKING_SPECIAL=['oto'=>'Ô TÔ','ngoai'=>'Ngoại Cảnh','nhom'=>'Nhóm tại Stu','sanpham'=>'Sản Phẩm'];
// Khách trả tiền bằng (chủ dự án yêu cầu 17/11/2026, Sửa lịch → Sau khi chụp, chọn 1 trong 2) để không sót thanh toán; cột Thanh toán trên Sheet.
// Lịch đã qua giờ chụp từ BOOKING_PAYMENT_FROM mà chưa ghi thì thẻ lịch nhắc "Chưa ghi thanh toán" (chỉ người sửa được lịch thấy).
const BOOKING_PAYMENT=['cash'=>'Tiền mặt','transfer'=>'Chuyển khoản'];
const BOOKING_PAYMENT_FROM='2026-11-17';
// Chữ trên Sheet → đúng lựa chọn (TM, CK, cash…); chữ khác giữ nguyên.
function booking_payment_label(string $raw): string {
 $raw=trim($raw);$v=booking_fold($raw);
 if(in_array($v,['tien mat','tm','cash','tienmat'],true))return BOOKING_PAYMENT['cash'];
 if(in_array($v,['chuyen khoan','ck','chuyenkhoan','bank','banking','transfer','stk'],true))return BOOKING_PAYMENT['transfer'];
 return $raw;
}
// Tiền mặt (chủ dự án yêu cầu 02/12/2026): bản đầu bắt chụp ảnh phong bì cho từng lịch Tiền mặt; chủ dự án bỏ, thay bằng Việc hằng ngày
// "chỉ giao khi hôm nay có khách trả tiền mặt" (task_templates.cash_only, cài sẵn cho Cường) chụp 1 lần cuối ngày. Bảng booking_payment_photos giữ ảnh cũ.
const BOOKING_CASH_FROM='2026-12-02';
// Có lịch đang hoạt động trong ngày ghi Tiền mặt (Việc hằng ngày loại tiền mặt mới được giao).
// Khách chụp lại · 0đ (chủ dự án yêu cầu 24/12/2026: khách chụp lại không thu tiền mà vẫn bị đòi ghi thanh toán, khóa chấm ra): không đòi thanh toán, cọc, make up,
// thực nhận; Thu chi tính 0đ (Tip vẫn tính). Hoa hồng VẪN tính như khách thường (chủ dự án chốt) nên vẫn cần chọn gói. id => ['reason','name','time'].
function booking_free(App $a,array $ids): array {
 $ids=array_values(array_unique($ids));if(!$ids)return [];$out=[];
 foreach($a->all('SELECT f.booking_id,f.reason,f.updated_at,u.name FROM {{booking_free}} f LEFT JOIN {{users}} u ON u.id=f.updated_by WHERE f.booking_id IN ('.implode(',',array_fill(0,count($ids),'?')).')',$ids) as $r)$out[$r['booking_id']]=['reason'=>$r['reason'],'name'=>$r['name']??'','time'=>(int)$r['updated_at']];
 return $out;
}
// Cùng quyền Sửa lịch, không chờ duyệt để nhân viên khỏi kẹt chấm công; cron báo Admin + Quản lý. Nhóm Team cùng giờ thì cả nhóm.
function booking_free_save(App $a,array $b): array {
 if(!booking_permissions($a)['can_create'])fail('Bạn chưa được Admin cấp quyền sửa lịch.',403);
 $id=entry_uuid($b['id']??null);$on=$b['on']??null;if(!is_bool($on))fail('Dữ liệu không hợp lệ.');$row=$a->one('SELECT * FROM {{shoot_bookings}} WHERE id=?',[$id]);
 if(!$row||$row['status']==='deleted')fail('Không tìm thấy lịch.',404);if($row['status']!=='active')fail('Lịch đã hủy, không sửa được.',409);
 $reason='';if($on){$reason=is_string($b['reason']??null)?trim($b['reason']):'';if(text_length($reason)<2||text_length($reason)>300)fail('Ghi lý do chụp lại (2–300 ký tự), VD: Ảnh lần trước bị mờ.');if(trim((string)$row['package_label'])==='')fail('Chọn gói khách chụp trước (để tính hoa hồng), rồi đánh dấu chụp lại.',409);}
 $ids=[$id];if(booking_package_price((string)$row['package_label'])===BOOKING_TEAM_PRICE)foreach($a->all("SELECT id,package_label FROM {{shoot_bookings}} WHERE status='active' AND shoot_day=? AND minutes=? AND id!=?",[$row['shoot_day'],$row['minutes'],$id]) as $r)if(booking_package_price((string)$r['package_label'])===BOOKING_TEAM_PRICE)$ids[]=$r['id'];
 $old=booking_free($a,$ids);if(!$on&&!$old)return [200,['ok'=>true]];
 foreach($ids as $x){if($on)$a->run('INSERT INTO {{booking_free}}(booking_id,reason,updated_by,updated_at,notified) VALUES(?,?,?,?,?) ON DUPLICATE KEY UPDATE reason=VALUES(reason),updated_by=VALUES(updated_by),updated_at=VALUES(updated_at)',[$x,$reason,$a->user['id'],now_ms(),$x===$id?0:1]);else $a->run('DELETE FROM {{booking_free}} WHERE booking_id=?',[$x]);
  $a->run('INSERT INTO {{booking_audit}}(booking_id,actor_id,action,before_json,after_json,time) VALUES(?,?,?,?,?,?)',[$x,$a->user['id'],$on?'free_on':'free_off',isset($old[$x])?json_encode(['reason'=>$old[$x]['reason']],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE):null,$on?json_encode(['reason'=>$reason],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE):null,now_ms()]);}
 return [200,['ok'=>true]];
}
function booking_free_tick(App $a,?int $clock=null,?Telegram $tg=null): void {
 if(!class_exists('Telegram'))return;$tg??=new Telegram($a);if(!$tg->configured())return;$now=$clock??now_ms();
 foreach($a->all("SELECT f.booking_id,f.reason,f.updated_by,u.name,b.shoot_day,b.minutes,b.customer_name,b.package_label FROM {{booking_free}} f JOIN {{shoot_bookings}} b ON b.id=f.booking_id LEFT JOIN {{users}} u ON u.id=f.updated_by WHERE f.notified=0 AND f.updated_at>? AND b.status='active' LIMIT 20",[$now-86400000]) as $r){
  if(!$a->run('UPDATE {{booking_free}} SET notified=1 WHERE booking_id=? AND notified=0',[$r['booking_id']])->rowCount())continue;
  $text="🔁 Khách chụp lại · không thu tiền\n".booking_hm((int)$r['minutes']).' '.date('d/m',strtotime($r['shoot_day'])).($r['customer_name']!==''?' · '.$r['customer_name']:'').' · Gói '.$r['package_label']."\n💬 {$r['reason']}\n👤 Ghi bởi ".($r['name']??'')."\nLịch này tính 0đ trong Thu chi, vẫn tính hoa hồng. Sai thì mở lịch bấm Bỏ đánh dấu.";
  foreach($a->all("SELECT l.chat_id FROM {{users}} u JOIN {{telegram_links}} l ON l.user_id=u.id WHERE u.role IN ('admin','manager') AND u.archived=0 AND u.status!='inactive' AND u.id!=?",[$r['updated_by']]) as $m)try{$tg->call('sendMessage',['chat_id'=>$m['chat_id'],'text'=>$text,'disable_web_page_preview'=>true]);}catch(Throwable $x){$a->meta('telegram_error',$x->getMessage());}}
}
function booking_cash_day(App $a,string $day): bool {return (bool)$a->one("SELECT b.id FROM {{shoot_bookings}} b WHERE b.shoot_day=? AND b.status='active' AND b.payment_label=? AND NOT EXISTS(SELECT 1 FROM {{booking_free}} f WHERE f.booking_id=b.id)",[$day,BOOKING_PAYMENT['cash']]);}
// Khóa chấm ra (chủ dự án yêu cầu 02/12/2026): nhân viên được tick Lên lịch chụp không chấm ra Ca 2 (vào OT thì khóa lúc kết thúc OT, như việc hằng ngày)
// khi lịch đang hoạt động hôm nay đã chụp xong (giờ + độ dài gói) mà còn chưa chọn gói hoặc chưa ghi Tiền mặt/Chuyển khoản.
// Vào OT vẫn chấm bình thường. Admin/Quản lý và nhân viên không có quyền Lên lịch chụp không bị khóa.
function booking_checkout_locked_user(App $a): bool {return $a->user['role']==='employee'&&(bool)$a->one('SELECT user_id FROM {{booking_creators}} WHERE user_id=?',[$a->user['id']]);}
// Từ BOOKING_MAKEUP_FROM (chủ dự án yêu cầu 14/12/2026): lịch có make up theo Sheet mà chưa nhập tiền make up (booking_money) cũng khóa chấm ra như thiếu gói / thanh toán.
const BOOKING_MAKEUP_FROM='2026-12-14';
// Từ BOOKING_RECEIVED_FROM (chủ dự án yêu cầu 20/12/2026): đã có gói mà chưa xác nhận số tiền thực nhận (booking_received) cũng khóa chấm ra.
const BOOKING_RECEIVED_FROM='2026-12-20';
// Cọc bắt buộc (chủ dự án yêu cầu 24/12/2026, tính từ ngày cài bản: meta booking_deposit_from): lịch đã chụp xong mà chưa nhập cọc (kể cả bấm Không cọc)
// thì thiếu. Cọc theo cột Sheet là đủ; nhóm Team cùng giờ chỉ cần một lịch có cọc. $rows cần id, shoot_day, minutes, package_label, deposit_label, note; $money = booking_money().
function booking_deposit_due(App $a,array $rows,array $money,int $now): array {
 $from=$a->meta('booking_deposit_from');if(!$from){$from=local_day($now);$a->meta('booking_deposit_from',$from);}
 $today=local_day($now);$min=intdiv($now-day_time($today),60000);$out=[];
 foreach($rows as $r)if(($r['status']??'active')==='active'&&$r['shoot_day']>=$from&&($money[$r['id']]['deposit_source']??'')==='none'&&($r['shoot_day']<$today||$r['shoot_day']===$today&&(int)$r['minutes']+booking_length($r['package_label'],$r['note'])<=$min)){
  if(booking_package_price((string)$r['package_label'])===BOOKING_TEAM_PRICE){
   $mates=array_values(array_filter($a->all("SELECT id,shoot_day,minutes,package_label,deposit_label FROM {{shoot_bookings}} WHERE status='active' AND shoot_day=? AND minutes=?",[$r['shoot_day'],$r['minutes']]),fn($x)=>booking_package_price((string)$x['package_label'])===BOOKING_TEAM_PRICE));
   if(array_intersect(array_column(booking_money($a,$mates),'deposit_source'),['web','sheet']))continue;}
  $out[$r['id']]=true;}
 return $out;
}
function booking_checkout_missing(App $a,string $day,?string $from=null): array {
 $from=max($from??$day,BOOKING_CASH_FROM);if($day<$from)return [];$nowMs=now_ms();$today=local_day($nowMs);if($day>$today)return [];$todayMin=intdiv($nowMs-day_time($today),60000);$out=[];
 $rows=$a->all("SELECT b.id,b.shoot_day,b.minutes,b.customer_name,b.package_label,b.surcharge_label,b.deposit_label,b.payment_label,b.note,b.sheet_fields_json,m.makeup mk FROM {{shoot_bookings}} b LEFT JOIN {{booking_money}} m ON m.booking_id=b.id WHERE b.shoot_day>=? AND b.shoot_day<=? AND b.status='active' ORDER BY b.shoot_day,b.minutes,b.id",[$from,$day]);
 $recv=booking_received($a,array_values(array_filter($rows,fn($r)=>$r['shoot_day']>=BOOKING_RECEIVED_FROM)),$nowMs);$deposit=booking_deposit_due($a,$rows,booking_money($a,$rows),$nowMs);$free=booking_free($a,array_column($rows,'id'));
 foreach($rows as $r){$nowMin=$r['shoot_day']<$today?PHP_INT_MAX:$todayMin;
  if((int)$r['minutes']+booking_length($r['package_label'],$r['note'])>$nowMin)continue;$miss=[];
  if(trim($r['package_label'])==='')$miss[]='package';$isFree=isset($free[$r['id']]);if(!$isFree&&trim($r['payment_label'])==='')$miss[]='payment';
  if(isset($deposit[$r['id']]))$miss[]='deposit';
  if(!$isFree&&$r['shoot_day']>=BOOKING_MAKEUP_FROM&&!(int)($r['mk']??0)&&booking_makeup_label($r)!=='Ko MK')$miss[]='makeup';
  if(($v=$recv[$r['id']]??null)&&$v['state']==='ok'&&!$v['confirmed'])$miss[]='received';
  if($miss)$out[]=['id'=>$r['id'],'day'=>$r['shoot_day'],'minutes'=>(int)$r['minutes'],'customer_name'=>$r['customer_name'],'missing'=>$miss];}
 return $out;
}
function booking_missing_text(array $r): string {return booking_hm($r['minutes']).($r['customer_name']!==''?' '.$r['customer_name']:'').' ('.implode(', ',array_map(fn($m)=>['package'=>'chưa chọn gói','payment'=>'chưa ghi thanh toán','deposit'=>'chưa nhập cọc','makeup'=>'chưa nhập tiền make up','received'=>'chưa xác nhận tiền thực nhận'][$m],$r['missing'])).')';}
function booking_payment_block_checkout(App $a,array $b): void {
 $shift=$b['shift']??'';if(($b['type']??'')!=='out'||!in_array($shift,['day_second','ot'],true)||!booking_checkout_locked_user($a))return;$day=local_day(now_ms());
 if($shift==='ot'){$open=open_ot(pairs($a->events($a->user['id']))['pending'],now_ms());if(!$open||$open['work_date']!==$day)return;}
 $left=booking_checkout_missing($a,$day);
 if($left)fail('Lịch đã chụp xong còn thiếu, cần ghi trước khi chấm ra '.($shift==='ot'?'OT':'ca 2').': '.implode('; ',array_map('booking_missing_text',$left)).'. Vào Lịch chụp, mở lịch để chọn gói / ghi thanh toán / nhập cọc (không có thì bấm Không cọc), tiền make up, tiền thực nhận (💰 ✎ Nhập tiền).',409);
}
// Hôm sau chấm vào (chủ dự án yêu cầu 24/12/2026: khách cuối 18:30 chụp xong sau lúc chấm ra nên lọt khóa chấm ra): ngày trước mình có đi làm mà lịch còn
// thiếu gói / thanh toán / tiền make up / thực nhận thì không chấm vào được tới khi ghi đủ. Cùng người với khóa chấm ra (quyền Lên lịch chụp). Chỉ lịch từ ngày
// cài bản (meta booking_debt_from), 31 ngày gần nhất, bỏ qua tháng đã chốt lương (số Team không sửa được nữa). Bật / tắt: booking_debt_lock.
// Lỗi bất ngờ khi xét thì coi như không thiếu: khóa này không bao giờ được làm nhân viên kẹt chấm công vì lỗi phần mềm.
const BOOKING_DEBT_DAYS=31;
function booking_debt(App $a): array {try{return booking_debt_rows($a);}catch(Throwable $e){error_log('booking_debt: '.$e->getMessage());return [];}}
function booking_debt_rows(App $a): array {
 if(!booking_checkout_locked_user($a))return [];$now=now_ms();$today=local_day($now);$start=$a->meta('booking_debt_from');if(!$start){$start=$today;$a->meta('booking_debt_from',$start);}
 if(rule_setting('booking_debt_lock')!==1)return [];$from=max($start,local_day($now-BOOKING_DEBT_DAYS*86400000));$to=local_day($now-86400000);if($from>$to)return [];
 $worked=array_flip(array_column($a->all('SELECT DISTINCT work_date FROM {{events}} WHERE user_id=? AND work_date>=? AND work_date<=?',[$a->user['id'],$from,$to]),'work_date'));if(!$worked)return [];$closed=[];
 return array_values(array_filter(booking_checkout_missing($a,$to,$from),function($r)use($a,$worked,&$closed){$m=substr($r['day'],0,7);return isset($worked[$r['day']])&&!($closed[$m]??=(bool)$a->closure($m));}));
}
function booking_debt_block_checkin(App $a,array $b): void {
 if(($b['type']??'')!=='in'||!($left=booking_debt($a)))return;
 fail('Chưa chấm vào được, lịch ngày trước còn thiếu: '.implode('; ',array_map(fn($r)=>'ngày '.date('d/m',strtotime($r['day'])).' '.booking_missing_text($r),$left)).'. Vào Lịch chụp, chọn ngày đó, mở lịch ghi đủ rồi chấm vào (khách không tới thì Hủy lịch).',409);
}
// Một lựa chọn hoặc để trống; app cũ còn trong bộ nhớ đệm gửi mảng thì nhận mảng tối đa 1 phần tử.
function booking_pick(mixed $value,array $options,string $label): string {
 if(is_array($value)&&array_is_list($value)&&count($value)<=1)$value=$value[0]??'';
 if($value===null||$value==='')return '';if(!is_string($value)||!isset($options[$value]))fail('Lựa chọn '.$label.' không hợp lệ.');return $options[$value];
}
function booking_default_staff(App $a,?string $day=null): array {
 $out=['main_alias'=>'','support_alias'=>''];
 // Mốc thợ mặc định ở Cài đặt quy định (Đợt 4): mốc gần nhất có ngày bắt đầu ≤ ngày chụp.
 $day??=local_day(now_ms());$mark=null;foreach(booking_default_marks() as $m)if($m['from']<=$day)$mark=$m;
 if($mark){foreach(['main_alias'=>$mark['main'],'support_alias'=>$mark['support']] as $f=>$id)if($id)$out[$f]=(string)($a->scalar("SELECT m.alias_label FROM {{booking_aliases}} m JOIN {{users}} u ON u.id=m.user_id WHERE m.user_id=? AND u.archived=0 AND u.status!='inactive' ORDER BY m.alias_label LIMIT 1",[$id])?:'');return $out;}
 if(!function_exists('task_fold'))return $out;
 $rows=$a->all("SELECT m.alias_label,u.name FROM {{booking_aliases}} m JOIN {{users}} u ON u.id=m.user_id WHERE u.archived=0 AND u.status!='inactive' ORDER BY m.alias_label");
 foreach(BOOKING_DEFAULT_STAFF as $field=>$key){
  foreach($rows as $r)if(task_fold($r['alias_label'])===$key){$out[$field]=$r['alias_label'];break;}
  if($out[$field]==='')foreach($rows as $r){$parts=explode(' ',task_fold($r['name']));if(end($parts)===$key){$out[$field]=$r['alias_label'];break;}}
 }
 return $out;
}
// Gói có số tiếng cố định thì theo gói; Team, ô Gói trống (399/699 chưa chọn) hoặc gói khác: Ghi chú có "Giữ N tiếng" thì N tiếng, không thì 1 tiếng.
function booking_length(string $label,string $note=''): int {
 $p=trim($label)===''?null:booking_package_find(booking_package_code($label));if($p&&!$p['team']&&$p['minutes']>0)return $p['minutes'];
 return preg_match('/gi(?:u|ữ) (?:ch(?:o|ỗ) )?([1-8]) ?(?:tieng|tiếng|h)\b/u',function_exists('task_fold')?task_fold($note):mb_strtolower($note,'UTF-8'),$m)?(int)$m[1]*60:BOOKING_DEFAULT_MINUTES;
}
// Bỏ dấu, chữ thường để so tiêu đề cột / lựa chọn (task_fold có trong tasks.php; file đó chưa nạp thì dùng Normalizer).
function booking_fold(string $s): string {
 if(function_exists('task_fold'))return task_fold($s);$s=mb_strtolower(trim($s),'UTF-8');
 return preg_replace('/\s+/u',' ',str_replace('đ','d',class_exists('Normalizer')?preg_replace('/\p{Mn}/u','',Normalizer::normalize($s,Normalizer::FORM_D)):$s));
}
// Giá trị form Thêm/Sửa lịch rút từ một lịch: gói, giữ chỗ Team, Make up, Đặc biệt (cột Sheet, không có thì đoạn "Make up: …" trong Ghi chú)
// và phần ghi chú còn lại. Gói khác Couple/Body/1499/2999/Team (trống, 399, 699…) là mặc định; không đổi thì giữ nguyên chữ trên Sheet.
function booking_form(array $row): array {
 $price=booking_package_code($row['package_label']);$pk=booking_package_find($price);$package=$pk&&booking_package_listed($pk)?$price:null;
 $code=function(?string $value,array $options){if($value===null)return '';foreach($options as $k=>$label)if(booking_fold($label)===booking_fold($value))return $k;return '';};
 $cells=[];foreach(json_decode($row['sheet_fields_json']??'null',true)?:[] as $f){$l=booking_fold((string)($f['label']??''));if(preg_match('/^(make ?up|trang diem)\b/',$l))$cells['makeup']??=(string)$f['value'];elseif($l==='dac biet')$cells['special']??=(string)$f['value'];}
 $makeup=$cells['makeup']??null;$special=$cells['special']??null;$hold=null;$plain=[];
 foreach(preg_split('/\s*·\s*/u',trim($row['note']),-1,PREG_SPLIT_NO_EMPTY) as $part){$f=booking_fold($part);
  if(preg_match('/^make ?up\s*:/',$f)){$makeup??=trim(substr($part,strpos($part,':')+1));continue;}
  if(preg_match('/^dac biet\s*:/',$f)){$special??=trim(substr($part,strpos($part,':')+1));continue;}
  if($package===BOOKING_TEAM_PRICE&&$hold===null&&preg_match('/^giu (?:cho )?([1-8]) ?(?:tieng|h)$/',$f,$m)){$hold=min(240,(int)$m[1]*60);continue;}
  $plain[]=$part;}
 return ['day'=>$row['shoot_day'],'time'=>booking_hm((int)$row['minutes']),'package'=>$package,'hold'=>$package===BOOKING_TEAM_PRICE?($hold??60):null,'customer_name'=>$row['customer_name'],'customer_phone'=>$row['customer_phone'],'makeup'=>$code($makeup,rule_list('booking_makeup',true)),'special'=>$code($special,rule_list('booking_special',true)),'note'=>implode(' · ',$plain),'surcharge'=>$row['surcharge_label']??'','tip'=>$row['tip_label']??'','payment'=>(string)(array_search($row['payment_label']??'',BOOKING_PAYMENT,true)?:'')];
}
// Thẻ lịch hiện đúng lựa chọn Make up (chủ dự án yêu cầu 01/11/2026): Ko MK / Nam MK / Nữ MK / Làm tóc. Lấy ô Makeup trên Sheet;
// Sheet không có cột Makeup thì đọc "Make up: …" trong Ghi chú (lịch thêm trên web chưa đồng bộ cũng ghi như vậy). Trống hoặc "Không" là Ko MK;
// chữ khác lựa chọn thì hiện nguyên chữ đó.
function booking_makeup_label(array $row): string {
 $raw=null;foreach(json_decode($row['sheet_fields_json']??'null',true)?:[] as $f)if(preg_match('/^(make ?up|trang diem)\b/',booking_fold((string)($f['label']??'')))){$raw=(string)($f['value']??'');break;}
 if($raw===null&&preg_match('/(?:^|·)\s*make ?up\s*:\s*([^·]*)/iu',(string)$row['note'],$m))$raw=$m[1];
 $raw=trim((string)$raw);$v=booking_fold($raw);if($v===''||in_array($v,['khong','không','ko','k','none','no','-','0','x'],true)||preg_match('/^(khong|không) /u',$v))return 'Ko MK';
 $map=['nam'=>'Nam MK','nu'=>'Nữ MK','nữ'=>'Nữ MK','lam toc'=>'Làm tóc','làm tóc'=>'Làm tóc','toc'=>'Làm tóc','tóc'=>'Làm tóc'];
 return implode(', ',array_map(fn($x)=>$map[booking_fold($x)]??mb_substr(trim($x),0,30),preg_split('/\s*[,+\/]\s*/u',$raw,-1,PREG_SPLIT_NO_EMPTY)));
}
// Sửa trên web: cập nhật luôn bản chụp các cột Sheet của lịch để popup và form sửa hiện đúng ngay; lần đồng bộ sau thay bằng dữ liệu thật trên Sheet.
function booking_patch_fields(?string $json,array $set): ?string {
 $fields=json_decode($json??'null',true);if(!is_array($fields))return $json;
 $key=function(string $label){$l=booking_fold($label);foreach(['day'=>['ngay','date'],'time'=>['time','gio','gio chup'],'customer_name'=>['ten khach','khach','khach hang'],'package_label'=>['goi','package'],'customer_phone'=>['sdt','so dien thoai'],'note'=>['ghi chu'],'special'=>['dac biet'],'surcharge'=>['phu thu','phu phi'],'tip'=>['tip','tips','tien tip'],'payment'=>['thanh toan','hinh thuc thanh toan','hinh thuc tt','phuong thuc thanh toan']] as $k=>$names)if(in_array($l,$names,true))return $k;return preg_match('/^(make ?up|trang diem)\b/',$l)?'makeup':null;};
 $out=[];$seen=[];foreach($fields as $f){$k=$key((string)($f['label']??''));if($k===null||!array_key_exists($k,$set)){$out[]=$f;continue;}$seen[$k]=true;if($set[$k]!=='')$out[]=['label'=>$f['label'],'value'=>$set[$k]];}
 foreach(['customer_name'=>'Tên khách','customer_phone'=>'SĐT','package_label'=>'Gói','makeup'=>'Makeup','special'=>'Đặc Biệt','note'=>'Ghi chú','surcharge'=>'Phụ thu','tip'=>'Tip','payment'=>'Thanh toán'] as $k=>$label)if(!isset($seen[$k])&&($set[$k]??'')!=='')$out[]=['label'=>$label,'value'=>$set[$k]];
 return json_encode($out,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
}
// Kiểm tra form Thêm/Sửa lịch. Sửa lịch giữ nguyên ngày cũ thì không giới hạn khoảng ngày (lịch tháng trước vẫn sửa tên, ghi chú được).
// $old: sửa lịch mà tên / SĐT giữ nguyên như trên Sheet (trống tên, SĐT ghi lạ) thì không bắt lỗi, nếu không thì không ghi được thanh toán (24/12/2026).
function booking_input(array $b,?string $keepDay=null,?array $old=null): array {
 $range=booking_web_range();$day=valid_day($b['day']??null);$vn=fn($d)=>implode('/',array_reverse(explode('-',$d)));if($day!==$keepDay&&($day<$range['min']||$day>$range['max']))fail('Chỉ chọn ngày chụp từ '.$vn($range['min']).' đến '.$vn($range['max']).'.');
 $time=$b['time']??'';if(!is_string($time)||!preg_match('/^([01]\d|2[0-3]):([0-5]\d)$/D',$time,$m))fail('Giờ chụp phải dạng HH:mm.');$start=(int)$m[1]*60+(int)$m[2];
 // Không chọn gói = 399/699 (khách tới mới chọn), 1 tiếng. Team: giữ chỗ 1–4 tiếng, mặc định 2.
 $price=$b['package']??null;if($price!==null&&!booking_package_ok($price))fail('Gói không hợp lệ: để mặc định hoặc chọn gói trong danh sách.');
 $team=$price===BOOKING_TEAM_PRICE;$hold=$team?($b['hold']??120):null;if($team&&!in_array($hold,[60,120,180,240],true))fail('Gói Team: giữ chỗ 1–4 tiếng.');
 // Cọc ghi luôn trong tên khách (chủ dự án chốt 29/10/2026), không có ô riêng.
 $same=fn($k)=>$old!==null&&is_string($b[$k]??null)&&trim($b[$k])===trim((string)$old[$k]);$name=$same('customer_name')?(string)$old['customer_name']:input_text($b['customer_name']??null,'Tên khách',1,150);$phone=$same('customer_phone')?(string)$old['customer_phone']:input_text($b['customer_phone']??'','Số điện thoại',0,50);$plain=input_text($b['note']??'','Ghi chú',0,1900);
 if($phone!==''&&!$same('customer_phone')&&!preg_match('/^[0-9 +().-]{8,20}$/D',$phone))fail('Số điện thoại không hợp lệ.');
 $makeup=booking_pick($b['makeup']??'',rule_list('booking_makeup',true),'Make up');$special=booking_pick($b['special']??'',rule_list('booking_special',true),'Đặc biệt');
 // Ghi chú trên Sheet: "Giữ N tiếng" (gói Team) + ghi chú; Make up / Đặc biệt ghi cột Makeup / Đặc Biệt, Sheet không có cột đó thì script ghép vào đầu Ghi chú như trên web.
 $sheetNote=implode(' · ',array_filter([$team?'Giữ '.intdiv($hold,60).' tiếng':'',$plain]));
 return ['day'=>$day,'start'=>$start,'price'=>$price,'team'=>$team,'hold'=>$hold,'customer_name'=>$name,'customer_phone'=>$phone,'plain'=>$plain,'makeup'=>$makeup,'special'=>$special,'sheet_note'=>$sheetNote,
  'note'=>implode(' · ',array_filter([$special!==''?'Đặc biệt: '.$special:'',$makeup!==''?'Make up: '.$makeup:'',$sheetNote]))];
}
// Vướng lịch (chủ dự án yêu cầu 05/11/2026): không chặn hẳn. Lần đầu trả 409 kèm các lịch vướng để web hiện popup; bấm Vẫn đặt lịch thì gửi lại allow_overlap.
// Mọi POST đã khóa write_lock trong giao dịch nên hai người thêm/sửa cùng lúc vẫn thấy lịch của nhau.
function booking_check_slot(App $a,array $b,string $day,int $start,int $end,?string $exclude=null): ?array {
 $from=rule_setting('booking_from');$to=rule_setting('booking_to');if($start<$from||$end>$to)fail('Giờ chụp cần trong khoảng '.hm_label($from).'–'.hm_label($to).'.');
 if(($b['allow_overlap']??false)===true)return null;
 $hit=array_values(array_filter(booking_busy($a,$day),fn($x)=>$x['id']!==$exclude&&$start<$x['end']&&$x['start']<$end));if(!$hit)return null;$x=$hit[0];
 return [409,['error'=>'Khung '.booking_hm($start).'–'.booking_hm($end).' trùng lịch '.booking_hm($x['start']).'–'.booking_hm($x['end']).($x['customer_name']!==''?' của '.$x['customer_name']:'').'. Chọn giờ khác.','conflicts'=>$hit]];
}
function booking_hm(int $minutes): string {return sprintf('%02d:%02d',intdiv($minutes,60),$minutes%60);}
function booking_sheet_tab(string $day): string {return 'Tháng '.(int)substr($day,5,2);}
// Xóa lịch (chủ dự án yêu cầu 12/11/2026): Admin/Quản lý luôn được; Nhân viên cần Admin tick "Xóa lịch chụp" (booking_deleters).
// Admin và Quản lý luôn được lên lịch chụp (thêm, sửa, hủy, chọn gói); Nhân viên cần Admin tick "Lên lịch chụp" trong hồ sơ (chủ dự án chốt 30/10/2026).
function booking_team_editable(App $a,array $row): bool {
 if(booking_permissions($a)['can_create'])return true;
 return $a->user['role']==='employee'&&(bool)$a->one('SELECT 1 FROM {{booking_staff}} WHERE booking_id=? AND user_id=?',[$row['id'],$a->user['id']]);
}
function booking_permissions(App $a): array {
 $full=in_array($a->user['role'],['admin','manager'],true);$granted=$a->user['role']==='employee'&&(bool)$a->one('SELECT user_id FROM {{booking_creators}} WHERE user_id=?',[$a->user['id']]);
 $delete=$full||$a->user['role']==='employee'&&(bool)$a->one('SELECT user_id FROM {{booking_deleters}} WHERE user_id=?',[$a->user['id']]);
 return ['can_create'=>$full||$granted,'can_delete'=>$delete,'can_grant'=>$a->user['role']==='admin'];
}
// Từ đầu tháng trước đến 6 tháng tới: Apps Script đọc đúng các tab trong khoảng này nên tên "Tháng N" không bị nhầm năm.
function booking_web_range(): array {$today=local_day(now_ms());return ['min'=>date('Y-m-d',strtotime(substr($today,0,7).'-01T12:00:00Z -1 month')),'max'=>local_day(day_time($today)+183*86400000)];}
function booking_busy(App $a,string $day): array {
 return array_map(fn($r)=>['id'=>$r['id'],'start'=>(int)$r['minutes'],'end'=>(int)$r['minutes']+booking_length($r['package_label'],$r['note']),'customer_name'=>$r['customer_name'],'package_label'=>$r['package_label']],$a->all("SELECT id,minutes,customer_name,package_label,note FROM {{shoot_bookings}} WHERE shoot_day=? AND status='active' ORDER BY minutes,id",[$day]));
}
function booking_enqueue(App $a,string $booking,string $action,string $tab,array $payload=[]): void {
 $a->run('INSERT INTO {{booking_sheet_queue}}(id,booking_id,action,tab,payload_json,created_by,created_at) VALUES(?,?,?,?,?,?,?)',[uuid_v4(),$booking,$action,$tab,json_encode($payload,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),$a->user['id']??null,now_ms()]);
}
// Sửa lịch: lịch web chưa kịp ghi xuống Sheet thì việc ghi lịch mới tự lấy nội dung mới; còn lại thêm việc "update" chỉ ghi các ô được sửa
// (gộp các ô của lần sửa trước chưa ghi xong). Việc ghi lịch mới chưa xong cũng nhận nội dung mới để lần thử lại ghi đúng.
function booking_enqueue_update(App $a,string $booking,string $tab,array $payload,array $changed): void {
 $create=$a->one("SELECT id,status,sent_at FROM {{booking_sheet_queue}} WHERE booking_id=? AND action='create' AND status IN ('pending','failed') ORDER BY created_at DESC LIMIT 1",[$booking]);
 if($create){$a->run('UPDATE {{booking_sheet_queue}} SET payload_json=? WHERE id=?',[json_encode(array_diff_key($payload,['from_day'=>1]),JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),$create['id']]);if($create['status']==='pending'&&$create['sent_at']===null)return;}
 $first=null;foreach($a->all("SELECT id,payload_json FROM {{booking_sheet_queue}} WHERE booking_id=? AND action='update' AND status IN ('pending','failed') ORDER BY created_at,id",[$booking]) as $q){$old=json_decode($q['payload_json'],true)?:[];$first??=$old['from_day']??null;$changed=array_values(array_unique([...($old['changed']??[]),...$changed]));$a->run("UPDATE {{booking_sheet_queue}} SET status='skipped',done_at=? WHERE id=?",[now_ms(),$q['id']]);}
 booking_enqueue($a,$booking,'update',$tab,['from_day'=>$first??$payload['from_day']??null]+$payload+['changed'=>$changed]);
}
// Việc ghi Sheet chưa xong của từng lịch (chờ hoặc lỗi), để thẻ và popup báo cho người thêm lịch.
function booking_sheet_states(App $a,array $ids): array {
 if(!$ids)return [];$out=[];
 foreach($a->all("SELECT booking_id,action,status,error,created_at FROM {{booking_sheet_queue}} WHERE status IN ('pending','failed') AND booking_id IN (".implode(',',array_fill(0,count($ids),'?')).') ORDER BY created_at',$ids) as $q)$out[$q['booking_id']]=['action'=>$q['action'],'status'=>$q['status'],'error'=>$q['error']];
 return $out;
}
function booking_queue_skip(App $a,string $booking,bool $unsentOnly=false): int {
 return $a->run("UPDATE {{booking_sheet_queue}} SET status='skipped',done_at=? WHERE booking_id=? AND status IN ('pending','failed')".($unsentOnly?" AND action='create' AND sent_at IS NULL":''),[now_ms(),$booking])->rowCount();
}
// Apps Script hỏi việc cần ghi: lịch mới (create), lịch sửa (update: chỉ các ô trong changed), lịch hủy (cancel) và lịch xóa trên web (delete: xóa dòng).
// Số tiếng từng gói gửi Apps Script mỗi lần poll (Đợt 4): script dùng để tô đỏ dòng trùng giờ trên Sheet. Khóa giống agPackageKey_ (Body: 999b).
function booking_package_minutes(): array {$out=['default'=>BOOKING_DEFAULT_MINUTES];foreach(booking_packages() as $p)if(!$p['team']&&$p['minutes']>0)$out[$p['key']===BOOKING_BODY?$p['price'].'b':$p['key']]=$p['minutes'];return $out;}
function booking_queue_poll(App $a): array {
 $out=[];
 foreach($a->all("SELECT * FROM {{booking_sheet_queue}} WHERE status='pending' ORDER BY created_at,id LIMIT 20") as $q){
  $bk=$a->one('SELECT * FROM {{shoot_bookings}} WHERE id=?',[$q['booking_id']]);
  if(!$bk||($bk['status']==='deleted')!==($q['action']==='delete')){$a->run("UPDATE {{booking_sheet_queue}} SET status='skipped',done_at=? WHERE id=?",[now_ms(),$q['id']]);continue;}
  $a->run('UPDATE {{booking_sheet_queue}} SET sent_at=? WHERE id=?',[now_ms(),$q['id']]);$payload=json_decode($q['payload_json'],true)?:[];
  $out[]=['id'=>$q['id'],'booking_id'=>$q['booking_id'],'action'=>$q['action'],'tab'=>$q['action']==='create'?$q['tab']:$bk['source_tab'],'day'=>$bk['shoot_day'],'time'=>booking_hm((int)$bk['minutes']),'length'=>booking_length($bk['package_label'],$bk['note']),
   // Make up, Đặc biệt gửi riêng: Sheet có cột đó thì ghi vào cột, không thì script ghép vào Ghi chú.
   'values'=>['customer_name'=>$bk['customer_name'],'customer_phone'=>$bk['customer_phone'],'package_label'=>$bk['package_label'],'main_alias'=>$bk['main_alias'],'support_alias'=>$bk['support_alias'],'deposit_label'=>$bk['deposit_label'],'surcharge'=>$bk['surcharge_label']??'','tip'=>$bk['tip_label']??'','payment'=>$bk['payment_label']??'','note'=>$payload['note']??$bk['note'],'makeup'=>$payload['makeup']??'','special'=>$payload['special']??'']]+($q['action']==='update'?['changed'=>$payload['changed']??[],'from_day'=>$payload['from_day']??null]:[]);
 }
 return ['queue'=>$out];
}
function booking_queue_ack(App $a,array $acks,string $sheet): array {
 if(!array_is_list($acks)||count($acks)>50)fail('Danh sách xác nhận không hợp lệ.');$done=0;
 foreach($acks as $k){
  if(!is_array($k))fail('Danh sách xác nhận không hợp lệ.');$q=$a->one('SELECT * FROM {{booking_sheet_queue}} WHERE id=?',[entry_uuid($k['id']??null)]);if(!$q||$q['status']!=='pending')continue;
  if(($k['ok']??null)===true){
   $a->run("UPDATE {{booking_sheet_queue}} SET status='done',error='',done_at=? WHERE id=?",[now_ms(),$q['id']]);$done++;
   // Lịch mới, hoặc lịch sửa đổi ngày/giờ làm dòng chuyển chỗ (có thể sang tab tháng khác): lưu tab và dòng mới.
   if(in_array($q['action'],['create','update'],true)){$tab=input_text($k['tab']??$q['tab'],'Tên tab',1,150);$row=is_int($k['row']??null)&&$k['row']>0?$k['row']:0;$a->run("UPDATE {{shoot_bookings}} SET source_sheet=?,source_tab=?,source_row=? WHERE id=? AND source_sheet IN (?,'web')",[$sheet,$tab,$row,$q['booking_id'],$sheet]);}
  }else{$error=trim(preg_replace('/[\x00-\x1F\x7F]+/u',' ',is_string($k['error']??null)&&preg_match('//u',$k['error'])?$k['error']:'Apps Script không ghi được.'));
   // Lịch đã xóa không còn popup để bấm Thử ghi lại: giữ việc xóa dòng ở hàng chờ, script tự thử lại lần sau.
   if($q['action']==='delete')$a->run('UPDATE {{booking_sheet_queue}} SET error=?,sent_at=NULL WHERE id=?',[mb_substr($error,0,300),$q['id']]);
   else $a->run("UPDATE {{booking_sheet_queue}} SET status='failed',error=?,done_at=? WHERE id=?",[mb_substr($error,0,300),now_ms(),$q['id']]);}
 }
 return ['acked'=>count($acks),'done'=>$done];
}
function import_bookings(App $a,array $b,string $sheet,?int $actor): array {
 $rows=$b['rows']??null;$tab=input_text($b['tab']??'','Tên tab',1,150);
 if(!is_array($rows)||!array_is_list($rows)||count($rows)>1000)fail('Mỗi lần đồng bộ tối đa 1.000 lịch.');
 $seen=[];$normalized=[];
 foreach($rows as $i=>$r){if(!is_array($r))fail('Dòng lịch không hợp lệ.');$id=entry_uuid($r['id']??null);if(isset($seen[$id]))fail('Trùng mã lịch trong dữ liệu gửi lên.');$seen[$id]=true;
  $day=valid_day($r['day']??null);if($day<'2020-01-01')fail('Thiếu năm hoặc ngày lịch không hợp lệ.');$time=$r['time']??'';
  if(!is_string($time)||!preg_match('/^([01]\d|2[0-3]):([0-5]\d)$/D',$time,$m))fail('Giờ lịch phải dạng HH:mm.');
  $status=$r['status']??'active';if(!in_array($status,['active','cancelled'],true))fail('Trạng thái lịch không hợp lệ.');
  $row=['id'=>$id,'source_sheet'=>$sheet,'source_tab'=>$tab,'source_row'=>is_int($r['source_row']??null)&&$r['source_row']>0?$r['source_row']:$i+1,'shoot_day'=>$day,'minutes'=>(int)$m[1]*60+(int)$m[2]];
  foreach(['package_label'=>150,'customer_name'=>150,'customer_phone'=>50,'main_alias'=>150,'support_alias'=>150,'note'=>2000,'deposit_label'=>50,'received_label'=>50] as $field=>$max)$row[$field]=input_text($r[$field]??'',$field,0,$max);
  // Phụ thu, Tip: chỉ khi Sheet có cột đó (script mới gửi); Sheet chưa có cột hoặc script cũ thì giữ số đã nhập trên web.
  foreach(['surcharge_label','tip_label'] as $field)if(array_key_exists($field,$r))$row[$field]=input_text($r[$field]??'',$field,0,50);
  if(array_key_exists('payment_label',$r))$row['payment_label']=booking_payment_label(input_text($r['payment_label']??'','payment_label',0,50));
  // Toàn bộ ô có dữ liệu trên dòng Sheet (tiêu đề → giá trị), chỉ Quản lý/Admin xem. Bản Apps Script cũ không gửi thì giữ nguyên dữ liệu đã lưu.
  if(array_key_exists('sheet_fields',$r)){$fields=$r['sheet_fields'];if(!is_array($fields)||!array_is_list($fields)||count($fields)>80)fail('Dữ liệu cột Sheet không hợp lệ.');$clean=[];
   foreach($fields as $f){if(!is_array($f))fail('Dữ liệu cột Sheet không hợp lệ.');$value=input_text($f['value']??'','Giá trị cột Sheet',0,2000);if($value==='')continue;$clean[]=['label'=>input_text($f['label']??'','Tiêu đề cột Sheet',1,100),'value'=>$value];}
   $row['sheet_fields_json']=json_encode($clean,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);}
  $row['status']=$status;$old=$a->one('SELECT * FROM {{shoot_bookings}} WHERE id=?',[$id]);
  // Tab theo tháng: dòng được chuyển sang tab khác của cùng Sheet thì đổi tab theo; lịch thêm trên web khi chưa nối Sheet ('web') nhận Sheet này.
  if($old&&$old['source_sheet']!==$sheet&&$old['source_sheet']!=='web')fail('Mã lịch thuộc Sheet khác. Không thay đổi nguồn của một mã lịch.',409);
  $normalized[]=[$row,$old];
 }
 $pending=[];if($seen)foreach($a->all("SELECT id,booking_id,action FROM {{booking_sheet_queue}} WHERE (status='pending' OR status='failed' AND action='update') AND booking_id IN (".implode(',',array_fill(0,count($seen),'?')).')',array_keys($seen)) as $q)$pending[$q['booking_id']][]=$q;
 $changed=0;$created=0;
 foreach($normalized as [$row,$old]){
  // Lịch Quản lý/Admin đã xóa trên web không được Sheet đồng bộ lại.
  if($old&&$old['status']==='deleted')continue;
  // Dòng đã lên Sheet thì xong việc "create". Hủy/sửa trên web chưa ghi xuống Sheet: giữ dữ liệu web, không để Sheet cũ ghi đè.
  $waiting=false;foreach($pending[$row['id']]??[] as $q){if($q['action']==='create'||$row['status']==='cancelled')$a->run("UPDATE {{booking_sheet_queue}} SET status='done',error='',done_at=? WHERE id=?",[now_ms(),$q['id']]);else $waiting=true;}
  if($waiting)continue;
  if($old){$diff=array_keys(array_filter($row,fn($v,$k)=>$old[$k]!==$v,ARRAY_FILTER_USE_BOTH));if(!$diff)continue;
   // Chèn/xóa dòng phía trên chỉ làm đổi số dòng: cập nhật lặng lẽ, không ghi lịch sử.
   if($diff===['source_row']){$a->run('UPDATE {{shoot_bookings}} SET source_row=? WHERE id=?',[$row['source_row'],$row['id']]);continue;}}
  freeze_existing_booking_day($a,$row['shoot_day']);if($old&&$old['shoot_day']!==$row['shoot_day'])freeze_existing_booking_day($a,$old['shoot_day']);
  if($old){$cols=array_values(array_diff(array_keys($row),['id']));$a->run('UPDATE {{shoot_bookings}} SET '.implode(',',array_map(fn($c)=>$c.'=?',$cols)).',updated_at=? WHERE id=?',[...array_map(fn($c)=>$row[$c],$cols),now_ms(),$row['id']]);$changed++;}
  else{$cols=array_keys($row);$a->run('INSERT INTO {{shoot_bookings}} ('.implode(',',$cols).',created_at,updated_at) VALUES('.implode(',',array_fill(0,count($cols)+2,'?')).')',[...array_values($row),now_ms(),now_ms()]);$created++;}
  if(array_key_exists('tip_label',$row))booking_tip_log($a,$row,$old['tip_label']??'',$row['tip_label'],'sheet',$actor);
  relink_booking($a,$row);$a->run('INSERT INTO {{booking_audit}}(booking_id,actor_id,action,before_json,after_json,time) VALUES(?,?,?,?,?,?)',[$row['id'],$actor,$old?'updated':'created',$old?json_encode($old,JSON_THROW_ON_ERROR):null,json_encode($row,JSON_THROW_ON_ERROR),now_ms()]);
 }
 // Missing rows are deliberately NOT cancelled. Deletion/sorting/partial batches cannot erase history.
 $a->meta('sheet_sync_last',json_encode(['time'=>now_ms(),'sheet'=>$sheet,'tab'=>$tab,'received'=>count($rows),'created'=>$created,'updated'=>$changed],JSON_THROW_ON_ERROR));
 return ['received'=>count($rows),'created'=>$created,'updated'=>$changed];
}
// Không hiện lịch trùng (chủ dự án yêu cầu 02/11/2026): dòng bị xóa trên Sheet, hoặc cắt dán mất ô mã _AG_BOOKING_ID rồi được cấp mã mới,
// trước đây vẫn để lại lịch cũ trên web nên hiện 2 thẻ. Script (bản 02/11/2026) gửi kèm mã mọi dòng của các tab vừa gửi đủ;
// lịch của các tab đó không còn mã trên Sheet thì ẩn (status missing, không tính công / hoa hồng). Dòng có mã đó xuất hiện lại thì tự hiện lại.
// Lịch đang chờ ghi xuống Sheet (thêm / sửa / hủy / xóa trên web chưa xong) không bị ẩn. Script cũ không gửi danh sách thì giữ như trước.
function booking_hide_missing(App $a,string $sheet,mixed $live): int {
 if(!is_array($live)||!is_array($live['tabs']??null)||!array_is_list($live['tabs'])||!is_array($live['ids']??null)||!array_is_list($live['ids'])||count($live['tabs'])>24||count($live['ids'])>40000)fail('Danh sách lịch trên Sheet không hợp lệ.');
 $tabs=[];foreach($live['tabs'] as $t)$tabs[]=input_text($t,'Tên tab',1,150);if(!$tabs)return 0;
 $ids=[];foreach($live['ids'] as $id){if(!is_string($id)||!preg_match('/^[a-f0-9-]{36}$/iD',$id))fail('Mã lịch trên Sheet không hợp lệ.');$ids[strtolower($id)]=true;}
 $rows=$a->all("SELECT b.id,b.shoot_day,b.minutes,b.customer_name,b.status,b.source_tab FROM {{shoot_bookings}} b WHERE b.source_sheet=? AND b.source_tab IN (".implode(',',array_fill(0,count($tabs),'?')).") AND b.status IN ('active','cancelled') AND NOT EXISTS(SELECT 1 FROM {{booking_sheet_queue}} q WHERE q.booking_id=b.id AND q.status<>'done')",[$sheet,...$tabs]);
 $hidden=0;
 foreach($rows as $r){if(isset($ids[strtolower($r['id'])]))continue;
  freeze_existing_booking_day($a,$r['shoot_day']);
  if(!$a->run("UPDATE {{shoot_bookings}} SET status='missing',updated_at=? WHERE id=? AND status IN ('active','cancelled')",[now_ms(),$r['id']])->rowCount())continue;
  $a->run('INSERT INTO {{booking_audit}}(booking_id,actor_id,action,before_json,after_json,time) VALUES(?,?,?,?,?,?)',[$r['id'],null,'missing',json_encode(['status'=>$r['status']],JSON_THROW_ON_ERROR),json_encode(['status'=>'missing','tab'=>$r['source_tab'],'note'=>'Không còn dòng trên Sheet'],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),now_ms()]);
  $hidden++;}
 if($hidden)$a->meta('sheet_sync_hidden',json_encode(['time'=>now_ms(),'count'=>$hidden],JSON_THROW_ON_ERROR));
 return $hidden;
}
function sheet_receiver(App $a,string $path,array $b,string $method): ?array {
 if($path!=='/sheet-sync/receive')return null;if($method!=='POST')fail('Chỉ nhận POST.',405);
 $file=$a->storage.'/sheet-sync-key';if(!is_file($file))fail('Kết nối Sheet chưa bật.',403);$key=trim(file_get_contents($file));
 $timestamp=$_SERVER['HTTP_X_STUDIO_TIME']??'';$nonce=$_SERVER['HTTP_X_STUDIO_NONCE']??'';$signature=$_SERVER['HTTP_X_STUDIO_SIGNATURE']??'';
 if(!ctype_digit($timestamp)||abs(now_ms()-(int)$timestamp)>300000||!preg_match('/^[a-f0-9-]{36}$/iD',$nonce)||!preg_match('/^[a-f0-9]{64}$/D',$signature))fail('Chữ ký đồng bộ không hợp lệ hoặc hết hạn.',403);
 $raw=file_get_contents('php://input');if(!hash_equals(hash_hmac('sha256',$timestamp.'.'.$nonce.'.'.$raw,$key),$signature))fail('Chữ ký đồng bộ không đúng.',403);
 $sheet=$a->meta('sheet_sync_id');if(!$sheet||($b['sheet_id']??null)!==$sheet)fail('Sheet không khớp kết nối đã cấu hình.',403);
 if($a->one('SELECT nonce FROM {{sheet_sync_nonces}} WHERE nonce=?',[$nonce]))fail('Yêu cầu đã được nhận, không xử lý trùng.',409);
 $a->run('DELETE FROM {{sheet_sync_nonces}} WHERE created_at<?',[now_ms()-600000]);$a->run('INSERT INTO {{sheet_sync_nonces}} VALUES(?,?)',[$nonce,now_ms()]);
 if(($b['poll']??null)===true){$hidden=array_key_exists('live',$b)?booking_hide_missing($a,$sheet,$b['live']):0;return [200,booking_queue_poll($a)+['hidden'=>$hidden,'package_minutes'=>booking_package_minutes()]];}
 if(array_key_exists('ack',$b))return [200,booking_queue_ack($a,is_array($b['ack'])?$b['ack']:[],$sheet)];
 return [200,import_bookings($a,$b,$sheet,null)];
}
function attendance_issues(App $a,string $month,?int $person=null): array {
 valid_month($month);$first=$month.'-01';$last=date('Y-m-t',strtotime($first));$end=min($last,local_day(now_ms()));$now=now_ms();$issues=[];
 $people=$a->all("SELECT id,name,role FROM {{users}} WHERE archived=0 AND role='employee'".($person!==null?' AND id=?':''),$person!==null?[$person]:[]);
 foreach($people as $p){$events=$a->events($p['id']);$lates=late_checkins($a,(int)$p['id'],$month,$events);
  for($t=day_time($first);$t<=day_time($end);$t+=86400000){$day=local_day($t);
   foreach(['day_first','day_second'] as $shift){$e=expected_shift($a,$p['id'],$day,$shift);if(!$e||$e['source']==='default')continue;$expected=$e['expected_at'];$w=bounds($day,$shift);
    $own=array_values(array_filter($events,fn($x)=>$x['work_date']===$day&&$x['shift']===$shift));$ins=array_values(array_filter($own,fn($x)=>$x['type']==='in'));$outs=array_values(array_filter($own,fn($x)=>$x['type']==='out'));
    $types=[];$late=$lates[$day.'_'.$shift]??null;if($late)$types[]=['kind'=>'late','late_minutes'=>$late['late_minutes'],'over_30'=>true];
    if($now>$w['end']+checkout_grace_ms(substr($day,0,7))&&(!$ins||!$outs))$types[]=['kind'=>!$ins&&!$outs?'missing_both':'missing_punch','late_minutes'=>0,'over_30'=>false];
    foreach($types as $type){$key=$p['id'].'_'.$day.'_'.$shift.'_'.$type['kind'];$existing=$a->one('SELECT r.id,r.status FROM {{attendance_issue_links}} l JOIN {{event_log}} r ON r.id=l.event_log_id WHERE l.source_key=?',[$key]);$ordinal=null;
     if($type['kind']==='late')$ordinal=$late['ordinal'];
     $deduction=$type['kind']==='late'?($ordinal===null?rule_setting('kpi_tier_1',substr($day,0,7)):late_points($ordinal,substr($day,0,7))):rule_setting('kpi_tier_1',substr($day,0,7));
     $issues[]=$p+['source_key'=>$key,'day'=>$day,'shift'=>$shift,'expected_at'=>$expected,'late_after'=>$expected+late_grace_ms(substr($day,0,7)),'expected_source'=>$e['source'],'frozen'=>$e['frozen'],'actual_in'=>$ins[0]['time']??null,'actual_out'=>$outs[0]['time']??null,'late_ordinal'=>$ordinal,'suggested_deduction'=>$deduction,'event_log_id'=>$existing['id']??null,'event_log_status'=>$existing['status']??null]+$type;
    }
   }
  }
 }
 usort($issues,fn($x,$y)=>[$y['day'],$y['expected_at'],$x['id']]<=>[$x['day'],$x['expected_at'],$y['id']]);return $issues;
}
// Đi muộn (chủ dự án chốt 01/11/2026). Mốc đến = khách đầu tiên được giao trong ca (giữ lúc checkin); checkin quá 30 phút sau mốc là
// đi muộn. Đếm theo tháng. Từ 12/2026 (chủ dự án yêu cầu 01/12/2026, bỏ mức Nhắc nhở): lần 1 Lỗi 20, lần 2 Cảnh cáo 100, từ lần 3 Kỷ luật 300;
// trước đó lần 1 miễn, lần 2 trừ 20, lần 3 trừ 100, từ lần 4 trừ 300 (LATE_STRICT_FROM). Lần có Event log bị hủy/xóa không đếm.
// Cron xử lý mỗi lượt một lần (bảng late_checkins): lượt có điểm thì tự ghi Event log trừ điểm; mọi lần đều báo Telegram cho người đi muộn và Admin/Quản lý.
const LATE_GRACE_MS=1800000;
// Đóng điểm danh (chủ dự án yêu cầu 08/11/2026): chấm vào lần đầu của ca quá 1 tiếng sau khách đầu tiên được giao (VD khách 10:00, 11:01 mới chấm)
// thì không cho chấm công bình thường, ca đó không tính công. Nhân viên vẫn bấm "Ghi có mặt" (ảnh + GPS như thường, events.no_credit=1)
// để có giờ có mặt cho hoa hồng khách; chấm ra như thường. Chỉ role Nhân viên; chấm hộ / duyệt bổ sung công không bị chặn.
const CHECKIN_CLOSE_MS=3600000;
function checkin_closed(App $a,array $user,string $shift,int $now): ?array {
 if($user['role']!=='employee'||!in_array($shift,['day_first','day_second'],true))return null;$day=local_day($now);
 if($a->one('SELECT id FROM {{events}} WHERE user_id=? AND work_date=? AND shift=? LIMIT 1',[$user['id'],$day,$shift]))return null;
 $e=expected_shift($a,(int)$user['id'],$day,$shift);if(!$e||$now<=$e['expected_at']+checkin_close_ms(substr($day,0,7)))return null;
 return ['expected_at'=>(int)$e['expected_at'],'closed_at'=>(int)$e['expected_at']+checkin_close_ms(substr($day,0,7))];
}
function checkin_closed_message(string $shift,array $c): string {return 'Đã đóng điểm danh '.($shift==='day_first'?'Ca 1':'Ca 2').': khách đầu tiên '.late_hm($c['expected_at']).', điểm danh đóng lúc '.late_hm($c['closed_at']).'. Ca này không tính công; bấm Ghi có mặt để vẫn tính hoa hồng khách bạn chụp.';}
const LATE_RULE_CODE='DM-01';
const LATE_AUTO_LABEL='Tự động ghi khi checkin muộn';
const LATE_STRICT_FROM='2026-12';
// Từ 12/2026 điểm từng lần lấy ở Cài đặt quy định (late_1/2/3, chủ dự án yêu cầu 09/12/2026); tháng trước giữ thang cũ.
function late_points(int $ordinal,?string $month=null): int {$month=$month?:substr(local_day(now_ms()),0,7);if($month<LATE_STRICT_FROM)return $ordinal<=1?0:($ordinal===2?20:($ordinal===3?100:300));return rule_setting('late_'.min(3,max(1,$ordinal)),$month);}
function late_level(int $ordinal,?string $month=null): string {$month=$month?:substr(local_day(now_ms()),0,7);if($month<LATE_STRICT_FROM)return $ordinal<=1?'nhắc nhở, miễn trừ điểm':($ordinal===2?'Lỗi, trừ 20 điểm KPI':($ordinal===3?'Cảnh cáo, trừ 100 điểm KPI':'Kỷ luật, trừ 300 điểm KPI'));$p=late_points($ordinal,$month);return ($ordinal<=1?'Lỗi':($ordinal===2?'Cảnh cáo':'Kỷ luật')).($p?', trừ '.$p.' điểm KPI':', không trừ điểm');}
function late_rule_lines(?string $month=null): array {$month=$month?:substr(local_day(now_ms()),0,7);if($month<LATE_STRICT_FROM)return ['Lần 1: nhắc nhở, miễn trừ điểm','Lần 2: Lỗi, trừ 20 điểm KPI','Lần 3: Cảnh cáo, trừ 100 điểm KPI','Từ lần 4 trở đi: Kỷ luật, trừ 300 điểm KPI mỗi lần'];return ['Lần 1: '.late_level(1,$month),'Lần 2: '.late_level(2,$month),'Từ lần 3 trở đi: '.late_level(3,$month).' mỗi lần'];}
function late_rule_text(): string {
 return "Mốc đến của mỗi ca là giờ khách đầu tiên được giao cho bạn trong ca đó, không phải 9:00 / 14:00. Checkin quá ".($g=rule_setting('late_grace_min'))." phút sau mốc là đi muộn. VD khách đầu tiên 9:00: checkin đến ".hm_label(540+$g)." vẫn đúng giờ, từ ".hm_label(541+$g)." là muộn. Ca không có khách được giao thì không tính muộn.\n\n"
  ."Số lần đi muộn đếm theo từng tháng, sang tháng mới đếm lại từ đầu:\n- ".implode("\n- ",late_rule_lines())."\n\n"
  ."Từ lần 2, hệ thống tự ghi Event log và trừ điểm. Mỗi lần đi muộn, Telegram báo cho người đi muộn, Quản lý và Admin. Có lý do chính đáng (VD khách báo dời giờ) thì Quản lý/Admin hủy hoặc xóa Event log của lần đó; lần đó không tính vào số lần.";
}
function late_hm(int $ms): string {return date('H:i',intdiv($ms,1000));}
function late_day_label(string $day): string {$n=(int)date('N',strtotime($day.'T00:00:00Z'));return ($n===7?'Chủ nhật':'Thứ '.($n+1)).' '.date('d/m/Y',strtotime($day.'T00:00:00Z'));}
// Các lượt đi muộn của một người trong tháng (YYYY-MM), khóa 'YYYY-MM-DD_shift', theo thứ tự ngày/ca, kèm lần thứ mấy trong tháng.
function late_checkins(App $a,int $user,string $month,?array $events=null): array {
 $events??=$a->events($user);$first=[];
 foreach($events as $e)if((int)$e['user_id']===$user&&$e['type']==='in'&&in_array($e['shift'],['day_first','day_second'],true)&&str_starts_with((string)$e['work_date'],$month.'-')){$k=$e['work_date'].'_'.$e['shift'];if(!isset($first[$k])||$e['time']<$first[$k]['time'])$first[$k]=$e;}
 if(!$first)return [];ksort($first);$range=[$user,$month.'-01',$month.'-31'];
 $snap=[];foreach($a->all('SELECT day,shift,expected_at,source FROM {{booking_shift_snapshots}} WHERE user_id=? AND day>=? AND day<=?',$range) as $r)$snap[$r['day'].'_'.$r['shift']]=$r['source']==='booking'?(int)$r['expected_at']:null;
 $done=[];foreach($a->all('SELECT day,shift,event_log_id FROM {{late_checkins}} WHERE user_id=? AND day>=? AND day<=?',$range) as $r)$done[$r['day'].'_'.$r['shift']]=$r;
 $out=[];$count=0;
 foreach($first as $k=>$in){
  $expected=array_key_exists($k,$snap)?$snap[$k]:(expected_shift($a,$user,$in['work_date'],$in['shift'],false)['expected_at']??null);
  // Tính theo phút (chủ dự án yêu cầu 09/12/2026): khách 10:00 thì checkin trong phút 10:30 vẫn đúng giờ, từ 10:31 mới muộn.
  if($expected===null||(int)$in['time']<$expected+late_grace_ms(substr((string)$in['work_date'],0,7))+60000)continue;
  $key=$user.'_'.$k.'_late';$log=$a->one('SELECT r.id,r.status FROM {{attendance_issue_links}} l JOIN {{event_log}} r ON r.id=l.event_log_id WHERE l.source_key=?',[$key]);
  if(!$log&&!empty($done[$k]['event_log_id']))$log=$a->one('SELECT id,status FROM {{event_log}} WHERE id=?',[$done[$k]['event_log_id']]);
  $excused=$log!==null&&in_array($log['status'],['void','deleted'],true);$ordinal=$excused?null:++$count;
  $out[$k]=['user_id'=>$user,'day'=>$in['work_date'],'shift'=>$in['shift'],'event_id'=>(int)$in['id'],'expected_at'=>$expected,'checkin_at'=>(int)$in['time'],'late_minutes'=>intdiv((int)$in['time']-$expected,60000),'ordinal'=>$ordinal,'points'=>$ordinal?late_points($ordinal,substr($in['work_date'],0,7)):0,'excused'=>$excused,'source_key'=>$key,'event_log_id'=>$log['id']??null,'event_log_status'=>$log['status']??null,'processed'=>isset($done[$k])];
 }
 return $out;
}
// Gắn thông tin đi muộn vào lượt checkin (nhãn đỏ trên danh sách chấm công). $month: chỉ xét tháng đó.
function with_late_marks(App $a,array $events,?string $month=null): array {
 $groups=[];foreach($events as $e)if($e['type']==='in'&&in_array($e['shift'],['day_first','day_second'],true)&&$e['work_date']&&($month===null||str_starts_with($e['work_date'],$month.'-')))$groups[(int)$e['user_id']][substr($e['work_date'],0,7)]=true;
 $marks=[];foreach($groups as $user=>$months){$own=array_values(array_filter($events,fn($e)=>(int)$e['user_id']===$user));foreach(array_keys($months) as $m)foreach(late_checkins($a,$user,$m,$own) as $l)$marks[$l['event_id']]=$l;}
 foreach($events as &$e)if(isset($marks[$e['id']])){$l=$marks[$e['id']];$e['late']=['minutes'=>$l['late_minutes'],'expected_at'=>$l['expected_at'],'deadline'=>$l['expected_at']+late_grace_ms(substr($l['day'],0,7)),'ordinal'=>$l['ordinal'],'points'=>$l['points'],'level'=>$l['ordinal']?late_level($l['ordinal'],substr($l['day'],0,7)):'','excused'=>$l['excused'],'logged'=>$l['event_log_id']!==null&&!$l['excused']];}unset($e);
 return $events;
}
// Luật Studio DM-01 cài sẵn một lần; Admin sửa/xóa sau đó thì không tạo lại.
function late_rule_seed(App $a): void {
 // 12/2026 bỏ mức Nhắc nhở: sửa đoạn mức phạt trong nội dung DM-01 đã cài (chỉ khi còn đúng chữ cũ), một lần.
 if($a->meta('late_rule_seeded')==='1'&&$a->meta('late_rule_strict')!=='1'){$a->meta('late_rule_strict','1');$old="- Lần 1: nhắc nhở, miễn trừ điểm\n- Lần 2: Lỗi, trừ 20 điểm KPI\n- Lần 3: Cảnh cáo, trừ 100 điểm KPI\n- Từ lần 4 trở đi: Kỷ luật, trừ 300 điểm KPI mỗi lần";
  $r=$a->one('SELECT id,content FROM {{studio_rules}} WHERE code=?',[LATE_RULE_CODE]);if($r&&str_contains((string)$r['content'],$old))$a->run('UPDATE {{studio_rules}} SET content=?,updated_at=? WHERE id=?',[str_replace($old,'- '.implode("\n- ",late_rule_lines()),(string)$r['content']),now_ms(),$r['id']]);}
 if($a->meta('late_rule_seeded')==='1')return;
 $a->tx(function()use($a){if($a->meta('late_rule_seeded')==='1')return;$admin=$a->scalar("SELECT id FROM {{users}} WHERE role='admin' AND archived=0 ORDER BY id LIMIT 1");if(!$admin)return;
  if(!$a->one('SELECT id FROM {{studio_rules}} WHERE code=?',[LATE_RULE_CODE])){$id=uuid_v4();$now=now_ms();$rule=['code'=>LATE_RULE_CODE,'name'=>'Đi muộn quá 30 phút','category'=>'Chuyên cần','content'=>late_rule_text(),'points'=>20];
   $a->run("INSERT INTO {{studio_rules}}(id,code,name,category,content,points,status,created_by,created_at,updated_by,updated_at) VALUES(?,?,?,?,?,?,'active',?,?,?,?)",[$id,$rule['code'],$rule['name'],$rule['category'],$rule['content'],$rule['points'],$admin,$now,$admin,$now]);
   $a->run('INSERT INTO {{studio_rule_audit}}(rule_id,actor_id,action,before_json,after_json,note,time) VALUES(?,?,?,NULL,?,?,?)',[$id,$admin,'created',json_encode($rule,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),'Cài sẵn khi cập nhật: nội quy đi muộn',$now]);}
  $a->meta('late_rule_seeded','1');});
}
function late_summary(array $l): string {return 'Đi muộn '.$l['late_minutes'].' phút · '.($l['shift']==='day_first'?'Ca 1':'Ca 2').' · '.late_day_label($l['day']).' · Khách đầu tiên '.late_hm((int)$l['expected_at']).', checkin '.late_hm((int)$l['checkin_at']);}
function late_auto_log(App $a,array $l): ?string {
 $admin=$a->scalar("SELECT id FROM {{users}} WHERE role='admin' AND archived=0 ORDER BY id LIMIT 1");if(!$admin)return null;
 $rule=$a->one("SELECT id,code,name FROM {{studio_rules}} WHERE code=? AND status='active'",[LATE_RULE_CODE]);$id=uuid_v4();$now=now_ms();
 $a->run("INSERT INTO {{event_log}}(id,user_id,event_date,category,description,source_label,rule_id,rule_code,rule_name,points,status,created_by,created_at,updated_by,updated_at,resolution) VALUES(?,?,?,'late',?,?,?,?,?,?,'confirmed',?,?,?,?,'')",[$id,$l['user_id'],$l['day'],late_summary($l).' · Lần '.$l['ordinal'].' trong tháng: '.late_level($l['ordinal'],substr($l['day'],0,7)).'.',LATE_AUTO_LABEL,$rule['id']??null,$rule['code']??'',$rule['name']??'',-$l['points'],$admin,$now,$admin,$now]);
 $a->run('INSERT IGNORE INTO {{attendance_issue_links}} VALUES(?,?)',[$l['source_key'],$id]);
 $a->run('INSERT INTO {{event_log_audit}}(event_log_id,actor_id,action,note,time) VALUES(?,?,?,?,?)',[$id,$admin,'created','Hệ thống tự ghi: đi muộn lần '.$l['ordinal'].' trong tháng, trừ '.$l['points'].' điểm KPI theo nội quy '.LATE_RULE_CODE.'.',$now]);
 return $id;
}
// Ghi nhận các lượt đi muộn hôm nay, mỗi lượt một lần; lượt có điểm (từ 12/2026: mọi lần) tự ghi Event log (trạng thái Đã xác nhận nên trừ KPI ngay).
function late_checkins_record(App $a,int $now): void {
 $day=local_day($now);$month=substr($day,0,7);
 foreach($a->all("SELECT DISTINCT e.user_id FROM {{events}} e JOIN {{users}} u ON u.id=e.user_id WHERE e.work_date=? AND e.type='in' AND e.shift IN ('day_first','day_second') AND u.archived=0 AND u.role='employee'",[$day]) as $u)
  foreach(late_checkins($a,(int)$u['user_id'],$month) as $l){if($l['day']!==$day||$l['processed']||$l['excused'])continue;
   $a->tx(function()use($a,$l){
    if(!$a->run('INSERT IGNORE INTO {{late_checkins}}(user_id,day,shift,expected_at,checkin_at,late_minutes,ordinal,points,event_log_id,created_at) VALUES(?,?,?,?,?,?,?,?,?,?)',[$l['user_id'],$l['day'],$l['shift'],$l['expected_at'],$l['checkin_at'],$l['late_minutes'],$l['ordinal'],$l['points'],$l['event_log_id'],now_ms()])->rowCount())return;
    if($l['points']>0&&$l['event_log_id']===null&&($log=late_auto_log($a,$l)))$a->run('UPDATE {{late_checkins}} SET event_log_id=? WHERE user_id=? AND day=? AND shift=?',[$log,$l['user_id'],$l['day'],$l['shift']]);
   });}
}
function late_telegram_text(array $l,string $name,bool $self): string {
 $shift=$l['shift']==='day_first'?SHIFTS[0]:SHIFTS[1];$who=$self?'Bạn':$name;$ordinal=(int)$l['ordinal'];$points=(int)$l['points'];
 $lines=['⏰ Anh Gấu Studio · Đi muộn',$who.' checkin muộn '.$l['late_minutes'].' phút',$shift['name'].' ('.$shift['start'].':00–'.$shift['end'].':00) · '.late_day_label($l['day']),
  'Khách đầu tiên '.late_hm((int)$l['expected_at']).' · checkin sau '.late_hm((int)$l['expected_at']+late_grace_ms(substr($l['day'],0,7))).' là muộn · '.($self?'bạn':$name).' checkin lúc '.late_hm((int)$l['checkin_at']),'',
  'Đây là lần đi muộn thứ '.$ordinal.' trong tháng '.substr($l['day'],5,2).'/'.substr($l['day'],0,4).': '.late_level($ordinal,substr($l['day'],0,7)).'.'];
 if($points>0)$lines[]=$l['event_log_id']?'Đã ghi vào Event log, trừ '.$points.' điểm KPI.':'Chưa ghi được Event log, Quản lý/Admin kiểm tra ở Đối soát chấm công.';
 $lines[]='Lần tới (lần '.($ordinal+1).'): '.late_level($ordinal+1,substr($l['day'],0,7)).'.';
 $lines[]='';$lines[]='Nội quy đi muộn ('.LATE_RULE_CODE.'): checkin quá '.rule_setting('late_grace_min',substr($l['day'],0,7)).' phút sau khách đầu tiên của ca. Đếm theo tháng, sang tháng mới đếm lại:';foreach(late_rule_lines(substr($l['day'],0,7)) as $x)$lines[]='• '.$x;
 return implode("\n",$lines);
}
// Cron mỗi phút: ghi nhận đi muộn rồi báo Telegram cho người đi muộn và Admin/Quản lý (mỗi người nhận một lần, telegram_deliveries kind 'late').
function late_telegram_tick(App $a,?int $clock=null,?Telegram $tg=null): void {credit_late_from($a);
 $now=$clock??now_ms();late_rule_seed($a);late_checkins_record($a,$now);
 if(!class_exists('Telegram'))return;$tg??=new Telegram($a);if(!$tg->configured())return;
 $day=local_day($now);$rows=$a->all('SELECT l.*,u.name FROM {{late_checkins}} l JOIN {{users}} u ON u.id=l.user_id WHERE l.day=? ORDER BY l.checkin_at',[$day]);if(!$rows)return;
 $links=[];foreach($a->all("SELECT u.id,u.role,l.chat_id FROM {{users}} u JOIN {{telegram_links}} l ON l.user_id=u.id WHERE u.archived=0 AND u.status!='inactive' ORDER BY u.id") as $r)$links[(int)$r['id']]=$r;
 $sent=0;
 foreach($rows as $r){$person=(int)$r['user_id'];$to=[];if(isset($links[$person]))$to[$person]=true;foreach($links as $id=>$m)if($id!==$person&&in_array($m['role'],['admin','manager'],true))$to[$id]=false;
  foreach($to as $id=>$self){if($sent>=25)return;$slot='late_'.$person.'_'.$r['shift'];
   if(!$a->run("INSERT IGNORE INTO {{telegram_deliveries}}(user_id,day,shift,kind,state,attempted_at) VALUES(?,?,?,'late','pending',?)",[$id,$day,$slot,$now])->rowCount())continue;$sent++;
   try{$tg->call('sendMessage',['chat_id'=>$links[$id]['chat_id'],'text'=>late_telegram_text($r,$r['name'],$self),'disable_web_page_preview'=>true]+$tg->button($self?'Mở chấm công':'Mở Event log',$a->config['app_url'].($self?'/#attendance':'/#eventlog')));
    $a->run("UPDATE {{telegram_deliveries}} SET state='sent',sent_at=?,error=NULL WHERE user_id=? AND day=? AND shift=? AND kind='late'",[$now,$id,$day,$slot]);}
   catch(Throwable $e){$a->run("UPDATE {{telegram_deliveries}} SET state='failed',error=? WHERE user_id=? AND day=? AND shift=? AND kind='late'",[mb_substr($e->getMessage(),0,500),$id,$day,$slot]);$a->meta('telegram_error',$e->getMessage());}
  }
 }
}
// Về khi còn khách / Làm tiếp (chủ dự án yêu cầu 01/11/2026). Chấm ra mà sau giờ đó còn khách được giao thì web cảnh báo (khách đó
// không tính hoa hồng nếu không quay lại); đổi ý thì bấm "Tôi đổi ý, làm tiếp" để chấm vào lại cùng ca (vẫn tính 1 ca, không cộng thêm công). Cron báo Admin/Quản lý cả hai việc.
function day_bookings(App $a,int $user,string $day): array {
 return $a->all("SELECT DISTINCT b.id,b.minutes,b.customer_name,b.package_label FROM {{shoot_bookings}} b JOIN {{booking_staff}} s ON s.booking_id=b.id WHERE s.user_id=? AND b.shoot_day=? AND b.status='active' ORDER BY b.minutes,b.id",[$user,$day]);
}
// Khách còn lại sau $after: ra Ca 1 (không làm cả ngày) chỉ xét khách trước 14:00; ra Ca 2 hoặc đang làm cả ngày thì xét tới hết ngày.
function remaining_bookings(App $a,int $user,string $day,string $shift,int $after,?array $rows=null): array {
 $rows??=day_bookings($a,$user,$day);$limit=$shift==='day_first'&&!$a->one('SELECT 1 FROM {{full_days}} WHERE user_id=? AND work_date=?',[$user,$day])?840:1440;
 return array_values(array_filter($rows,fn($r)=>day_time($day)+$r['minutes']*60000>$after&&$r['minutes']<$limit));
}
function booking_line(array $r): string {return sprintf('%02d:%02d',intdiv((int)$r['minutes'],60),(int)$r['minutes']%60).(trim($r['customer_name'])!==''?' · '.trim($r['customer_name']):'').(trim($r['package_label'])!==''?' · Gói '.trim($r['package_label']):'');}
// Cron: báo Admin/Quản lý (trừ chính người đó) khi nhân viên tự chấm ra mà còn khách sau giờ đó, và khi chấm vào lại làm tiếp.
// Chỉ xét lượt tự chấm trong 3 tiếng gần nhất; mỗi lượt báo một lần (telegram_deliveries kind 'early' / 'resume').
function attendance_alert_tick(App $a,?int $clock=null,?Telegram $tg=null): void {
 if(!class_exists('Telegram'))return;$tg??=new Telegram($a);if(!$tg->configured())return;
 $now=$clock??now_ms();$day=local_day($now);
 $managers=$a->all("SELECT u.id,l.chat_id FROM {{users}} u JOIN {{telegram_links}} l ON l.user_id=u.id WHERE u.role IN ('admin','manager') AND u.archived=0 AND u.status!='inactive' ORDER BY u.id");if(!$managers)return;
 $by=[];foreach($a->all("SELECT e.id,e.user_id,e.type,e.time,e.shift,e.source,e.reason,u.name FROM {{events}} e JOIN {{users}} u ON u.id=e.user_id WHERE e.work_date=? AND e.shift IN ('day_first','day_second') AND u.archived=0 AND u.role='employee' ORDER BY e.user_id,e.time,e.id",[$day]) as $e)$by[(int)$e['user_id']][$e['shift']][]=$e;
 $sent=0;$label=late_day_label($day);
 foreach($by as $uid=>$shifts){$rows=null;
  foreach($shifts as $shift=>$list){$name=$list[0]['name'];$sname=$shift==='day_first'?'Ca 1':'Ca 2';
   foreach($list as $i=>$e){if($e['source']!=='self'||(int)$e['time']<$now-3*3600000)continue;
    $before=array_slice($list,0,$i);$after=array_slice($list,$i+1);$kind=null;$text='';$prev=$before?$before[count($before)-1]:null;
    if($e['type']==='in'&&$prev&&$prev['type']==='out'){$kind='resume';$text="🔁 Anh Gấu Studio · Quay lại làm tiếp\n".$name.' đã chấm ra '.$sname.' lúc '.late_hm((int)$prev['time']).', nay chấm vào lại lúc '.late_hm((int)$e['time']).' · '.$label."\n".$sname.' vẫn tính 1 ca, không cộng thêm công; khách chụp trong lúc '.$name.' có mặt được tính hoa hồng.';}
    elseif($e['type']==='out'&&$e['reason']!==OT_SWITCH_REASON&&!array_filter($after,fn($x)=>$x['type']==='in')){$rows??=day_bookings($a,$uid,$day);$left=remaining_bookings($a,$uid,$day,$shift,(int)$e['time'],$rows);
     if($left){$kind='early';$text="🏃 Anh Gấu Studio · Về khi còn khách\n".$name.' chấm ra '.$sname.' lúc '.late_hm((int)$e['time']).' · '.$label."\nCòn ".count($left)." khách được giao sau giờ này:\n".implode("\n",array_map(fn($r)=>'• '.booking_line($r),$left))."\nCác khách này không tính hoa hồng cho ".$name.' nếu không quay lại làm tiếp. Kiểm tra người thay.'."\nCông ca vẫn tính; muốn cắt thì vào Bảng chấm công tháng, bấm tên → Không tính công ca này.";}}
    if(!$kind)continue;
    foreach($managers as $m){if((int)$m['id']===$uid)continue;if($sent>=25)return;$slot=$kind.'_'.$e['id'];
     if(!$a->run("INSERT IGNORE INTO {{telegram_deliveries}}(user_id,day,shift,kind,state,attempted_at) VALUES(?,?,?,?,'pending',?)",[$m['id'],$day,$slot,$kind,$now])->rowCount())continue;$sent++;
     try{$tg->call('sendMessage',['chat_id'=>$m['chat_id'],'text'=>$text,'disable_web_page_preview'=>true]+$tg->button('Mở Lịch chụp',$a->config['app_url'].'/#bookings'));
      $a->run("UPDATE {{telegram_deliveries}} SET state='sent',sent_at=?,error=NULL WHERE user_id=? AND day=? AND shift=? AND kind=?",[$now,$m['id'],$day,$slot,$kind]);}
     catch(Throwable $x){$a->run("UPDATE {{telegram_deliveries}} SET state='failed',error=? WHERE user_id=? AND day=? AND shift=? AND kind=?",[mb_substr($x->getMessage(),0,500),$m['id'],$day,$slot,$kind]);$a->meta('telegram_error',$x->getMessage());}
    }
   }
  }
 }
}
// Calendar visibility is separate from attendance assignment and edit permissions.
function booking_view_person(App $a): ?int {
 $scope=$_GET['scope']??'all';if(!in_array($scope,['all','mine'],true))fail('Phạm vi lịch không hợp lệ.');
 return $scope==='mine'?$a->user['id']:null;
}
// Lịch đã có trước khi áp thợ mặc định: gán lại một lần (giữ mốc đối soát của ngày đã checkin như khi ghép tên thợ).
function booking_default_staff_once(App $a): void {
 if($a->meta('booking_default_staff')==='1')return;
 $a->tx(function()use($a){if($a->meta('booking_default_staff')==='1')return;$defaults=booking_default_staff($a);$rows=$a->all("SELECT * FROM {{shoot_bookings}} WHERE TRIM(main_alias)='' AND TRIM(support_alias)=''");
  foreach(array_unique(array_column($rows,'shoot_day')) as $day)freeze_existing_booking_day($a,$day);foreach($rows as $row)relink_booking($a,$row,$defaults);$a->meta('booking_default_staff','1');});
}
function booking_routes(App $a,string $path,array $b,string $method): ?array {
 if($r=outdoor_routes($a,$path,$b,$method))return $r;
 if(str_starts_with($path,'/bookings'))booking_default_staff_once($a);
 // Ảnh tiền mặt của lịch: Admin/Quản lý và người sửa được lịch (Lên lịch chụp) xem.
 if(preg_match('~^/bookings/([a-f0-9-]{36})/cash-photo$~D',$path,$m)&&$method==='GET'){
  if(!booking_permissions($a)['can_create'])fail('Bạn không có quyền xem ảnh này.',403);
  $photo=$a->scalar('SELECT photo_jpeg FROM {{booking_payment_photos}} WHERE booking_id=?',[entry_uuid($m[1])]);if(!$photo)fail('Lịch này chưa có ảnh tiền mặt.',404);
  header('Content-Type: image/jpeg');header('Content-Disposition: inline');header('Cache-Control: private, max-age=300');echo $photo;exit;
 }
 if($path==='/attendance-issues'&&$method==='GET'){$a->requireManager();late_rule_seed($a);$month=valid_month($_GET['month']??substr(local_day(now_ms()),0,7));$person=empty($_GET['user_id'])?null:filter_var($_GET['user_id'],FILTER_VALIDATE_INT);if($person===false)fail('Nhân viên không hợp lệ.');$rows=attendance_issues($a,$month,$person);if(!empty($_GET['date'])){$day=valid_day($_GET['date']);$rows=array_values(array_filter($rows,fn($r)=>$r['day']===$day));}return [200,['rows'=>$rows,'month'=>$month,'can_record_log'=>log_permissions($a)['can_manage']]];}
 if($path==='/attendance-issues/log'&&$method==='POST'){
  if(!log_permissions($a)['can_manage'])fail('Bạn chưa được Admin cấp quyền chỉnh sửa Event log.',403);
  $a->requireManager();$key=input_text($b['source_key']??null,'Mã sự việc',5,150);$month=valid_month($b['month']??null);$issue=null;
  foreach(attendance_issues($a,$month) as $r)if($r['source_key']===$key){$issue=$r;break;}if(!$issue)fail('Sự cố không còn trong dữ liệu đối soát. Tải lại.',409);
  if($issue['event_log_id'])return [200,['id'=>$issue['event_log_id'],'already_saved'=>true]];
  $note=input_text($b['description']??null,'Nội dung xác nhận',5,2000);$id=uuid_v4();$result=log_routes($a,'/event-log',['id'=>$id,'user_id'=>$issue['id'],'event_date'=>$issue['day'],'category'=>$issue['kind']==='late'?'late':'missing_punch','description'=>$note,'deduction'=>$b['deduction']??0,'rule_id'=>$b['rule_id']??null,'offense'=>null,'month_mark'=>$b['month_mark']??false],'POST');
  $a->run('INSERT INTO {{attendance_issue_links}} VALUES(?,?)',[$key,$id]);return $result;
 }
 if($path==='/sheet-sync/status'&&$method==='GET'){$a->requireManager();$last=json_decode($a->meta('sheet_sync_last')??'null',true);$aliases=$a->all('SELECT m.*,u.name FROM {{booking_aliases}} m JOIN {{users}} u ON u.id=m.user_id ORDER BY m.alias_label');return [200,['sheet_id'=>$a->meta('sheet_sync_id')??'1JCyjUuLzCJy05yRvjWMKEGmwbvCEAiSjnyi1cNcuZow','configured'=>is_file($a->storage.'/sheet-sync-key'),'last_sync'=>$last,'aliases'=>$aliases,'people'=>finance_people($a),'can_configure'=>$a->user['role']==='admin','creators'=>$a->user['role']==='admin'?array_map('intval',array_column($a->all('SELECT user_id FROM {{booking_creators}}'),'user_id')):[]]];}
 if($path==='/sheet-sync/configure'&&$method==='POST'){
  $a->requireAdmin();$sheet=$b['sheet_id']??'';if(!is_string($sheet)||!preg_match('/^[A-Za-z0-9_-]{20,80}$/D',$sheet))fail('Mã Google Sheet không hợp lệ.');
  $key=bin2hex(random_bytes(32));$file=$a->storage.'/sheet-sync-key';if(file_put_contents($file,$key,LOCK_EX)===false)fail('Không lưu được khóa kết nối.',500);chmod($file,0600);$a->meta('sheet_sync_id',$sheet);$a->audit($a->user['id'],'configure_sheet_sync');return [200,['key'=>$key,'sheet_id'=>$sheet,'endpoint'=>$a->config['app_url'].'/api.php?route=%2Fsheet-sync%2Freceive']];
 }
 if($path==='/booking-aliases'&&$method==='POST'){
  $a->requireManager();$label=input_text($b['alias']??null,'Tên trên Sheet',1,150);$key=alias_key($label);if(!is_int($b['user_id']??null))fail('Chọn nhân viên.');if($a->target($b['user_id'])['role']!=='employee')fail('Chỉ ghép tên thợ với tài khoản Nhân viên.');
  foreach($a->all("SELECT DISTINCT shoot_day FROM {{shoot_bookings}} WHERE status='active'") as $d)freeze_existing_booking_day($a,$d['shoot_day']);
  $a->run('INSERT INTO {{booking_aliases}} VALUES(?,?,?,?,?) ON DUPLICATE KEY UPDATE alias_label=VALUES(alias_label),user_id=VALUES(user_id),updated_by=VALUES(updated_by),updated_at=VALUES(updated_at)',[$key,$label,$b['user_id'],$a->user['id'],now_ms()]);
  foreach($a->all('SELECT * FROM {{shoot_bookings}}') as $row)relink_booking($a,$row);
  $a->run('INSERT INTO {{booking_audit}}(booking_id,actor_id,action,before_json,after_json,time) VALUES(NULL,?,?,NULL,?,?)',[$a->user['id'],'map_alias',json_encode(['alias'=>$label,'user_id'=>$b['user_id']],JSON_THROW_ON_ERROR),now_ms()]);return [200,['ok'=>true]];
 }
 if($path==='/bookings/slots'&&$method==='GET'){
  if(!booking_permissions($a)['can_create'])fail('Bạn chưa được Admin cấp quyền thêm lịch.',403);$day=valid_day($_GET['day']??null);
  return [200,['day'=>$day,'busy'=>booking_busy($a,$day),'packages'=>booking_packages(),'open'=>BOOKING_OPEN_MINUTES,'close'=>BOOKING_CLOSE_MINUTES,'range'=>booking_web_range(),'tab'=>booking_sheet_tab($day),'staff'=>booking_default_staff($a,$day),'makeup'=>BOOKING_MAKEUP,'special'=>BOOKING_SPECIAL,'sheet_connected'=>is_file($a->storage.'/sheet-sync-key')]];
 }
 if($path==='/bookings/create'&&$method==='POST'){
  if(!booking_permissions($a)['can_create'])fail('Bạn chưa được Admin cấp quyền thêm lịch.',403);
  $in=booking_input($b);if($stop=booking_check_slot($a,$b,$in['day'],$in['start'],$in['start']+($in['team']?$in['hold']:booking_length(booking_package_cell($in['price'])))))return $stop;
  $row=['id'=>uuid_v4(),'source_sheet'=>$a->meta('sheet_sync_id')?:'web','source_tab'=>booking_sheet_tab($in['day']),'source_row'=>0,'shoot_day'=>$in['day'],'minutes'=>$in['start'],'package_label'=>booking_package_cell($in['price']),'customer_name'=>$in['customer_name'],'customer_phone'=>$in['customer_phone'],'deposit_label'=>'']+booking_default_staff($a,$in['day'])+['note'=>$in['note'],'received_label'=>'','status'=>'active'];
  freeze_existing_booking_day($a,$in['day']);$cols=array_keys($row);
  $a->run('INSERT INTO {{shoot_bookings}} ('.implode(',',$cols).',created_at,updated_at) VALUES('.implode(',',array_fill(0,count($cols)+2,'?')).')',[...array_values($row),now_ms(),now_ms()]);
  relink_booking($a,$row);booking_enqueue($a,$row['id'],'create',$row['source_tab'],['makeup'=>$in['makeup'],'special'=>$in['special'],'note'=>$in['sheet_note']]);
  $a->run('INSERT INTO {{booking_audit}}(booking_id,actor_id,action,before_json,after_json,time) VALUES(?,?,?,?,?,?)',[$row['id'],$a->user['id'],'created_web',null,json_encode($row,JSON_THROW_ON_ERROR),now_ms()]);
  return [200,['id'=>$row['id'],'tab'=>$row['source_tab'],'sheet_connected'=>is_file($a->storage.'/sheet-sync-key')]];
 }
 // Sửa lịch (chủ dự án yêu cầu 30/10/2026): cùng quyền Thêm/Hủy lịch, cùng form Thêm lịch; chỉ lưu và ghi xuống Sheet những ô thật sự đổi.
 // Thợ không sửa ở đây (đổi thợ sửa trên Sheet).
 if($path==='/bookings/update'&&$method==='POST'){
  if(!booking_permissions($a)['can_create'])fail('Bạn chưa được Admin cấp quyền sửa lịch.',403);
  $id=entry_uuid($b['id']??null);$old=$a->one('SELECT * FROM {{shoot_bookings}} WHERE id=?',[$id]);
  if(!$old||$old['status']==='deleted')fail('Không tìm thấy lịch.',404);if($old['status']!=='active')fail('Lịch đã hủy, không sửa được.',409);
  $was=booking_form($old);$in=booking_input($b,$old['shoot_day'],$old);
  // Phụ thu, Tip (chủ dự án yêu cầu 01/11/2026): chụp xong mới biết nên chỉ có ở Sửa lịch; bản web cũ không gửi thì giữ nguyên.
  $money=[];foreach(['surcharge'=>'Phụ thu','tip'=>'Tip'] as $k=>$label){$money[$k]=array_key_exists($k,$b)?input_text($b[$k],$label,0,50):($old[$k.'_label']??'');if($money[$k]!==''&&!preg_match('/^[0-9][0-9., ]*(k|K|đ|d|vnđ|VNĐ)?$/uD',$money[$k]))fail($label.' ghi số tiền, VD 100000 hoặc 100k.');}
  $payment=array_key_exists('payment',$b)?($b['payment']===''?'':(is_string($b['payment'])&&isset(BOOKING_PAYMENT[$b['payment']])?BOOKING_PAYMENT[$b['payment']]:fail('Khách trả tiền bằng: chọn Tiền mặt hoặc Chuyển khoản.'))):($old['payment_label']??'');
  $changed=array_keys(array_filter(['day'=>$in['day']!==$old['shoot_day'],'time'=>$in['start']!==(int)$old['minutes'],'customer_name'=>$in['customer_name']!==$old['customer_name'],'customer_phone'=>$in['customer_phone']!==$old['customer_phone'],
   'package_label'=>$in['price']!==$was['package'],'makeup'=>$in['makeup']!==(rule_list('booking_makeup',true)[$was['makeup']]??''),'special'=>$in['special']!==(rule_list('booking_special',true)[$was['special']]??''),
   // Ghi chú trên Sheet gồm "Giữ N tiếng" của gói Team: đổi giữ chỗ hoặc đổi sang/khỏi gói Team cũng là sửa Ghi chú.
   'note'=>$in['plain']!==$was['note']||$in['price']!==$was['package']&&in_array(BOOKING_TEAM_PRICE,[$in['price'],$was['package']],true)||$in['team']&&$in['hold']!==$was['hold'],
   'surcharge'=>$money['surcharge']!==($old['surcharge_label']??''),'tip'=>$money['tip']!==($old['tip_label']??''),'payment'=>$payment!==($old['payment_label']??'')]));
  $split=fn()=>array_key_exists('tip_users',$b)&&tip_booking_split($a,$id,$in['day'],$b['tip_users'])?['tip_split']:[];
  if(!$changed)return [200,['ok'=>true,'changed'=>$split(),'sheet_connected'=>is_file($a->storage.'/sheet-sync-key')]];
  $row=['shoot_day'=>$in['day'],'minutes'=>$in['start'],'customer_name'=>$in['customer_name'],'customer_phone'=>$in['customer_phone'],'package_label'=>in_array('package_label',$changed,true)?booking_package_cell($in['price']):$old['package_label'],'note'=>array_intersect($changed,['makeup','special','note'])?$in['note']:$old['note'],'surcharge_label'=>$money['surcharge'],'tip_label'=>$money['tip'],'payment_label'=>$payment];
  // Chỉ kiểm tra khi đổi khung giờ (ngày, giờ, độ dài gói): sửa tên, Phụ thu, Tip… của lịch đang vướng thì không hỏi lại.
  $length=booking_length($row['package_label'],$row['note']);
  if(($row['shoot_day']!==$old['shoot_day']||$row['minutes']!==(int)$old['minutes']||$length!==booking_length($old['package_label'],$old['note']))&&$stop=booking_check_slot($a,$b,$row['shoot_day'],$row['minutes'],$row['minutes']+$length,$id))return $stop;
  $set=['day'=>implode('/',array_slice(array_reverse(explode('-',$in['day'])),0,2)),'time'=>booking_hm($in['start']),'customer_name'=>$in['customer_name'],'customer_phone'=>$in['customer_phone'],'package_label'=>$row['package_label'],'makeup'=>$in['makeup'],'special'=>$in['special'],'note'=>$in['sheet_note'],'surcharge'=>$money['surcharge'],'tip'=>$money['tip'],'payment'=>$payment];
  if($old['sheet_fields_json']!==null)$row['sheet_fields_json']=booking_patch_fields($old['sheet_fields_json'],array_intersect_key($set,array_flip($changed)));
  freeze_existing_booking_day($a,$old['shoot_day']);if($row['shoot_day']!==$old['shoot_day'])freeze_existing_booking_day($a,$row['shoot_day']);
  $a->run('UPDATE {{shoot_bookings}} SET '.implode(',',array_map(fn($c)=>$c.'=?',array_keys($row))).',updated_at=? WHERE id=?',[...array_values($row),now_ms(),$id]);
  booking_enqueue_update($a,$id,$old['source_tab'],['makeup'=>$in['makeup'],'special'=>$in['special'],'note'=>$in['sheet_note'],'from_day'=>$old['shoot_day']],$changed);
  if(in_array('tip',$changed,true))booking_tip_log($a,['id'=>$id]+$row,$old['tip_label']??'',$money['tip'],'web',(int)$a->user['id']);
  $a->run('INSERT INTO {{booking_audit}}(booking_id,actor_id,action,before_json,after_json,time) VALUES(?,?,?,?,?,?)',[$id,$a->user['id'],'updated_web',json_encode($old,JSON_THROW_ON_ERROR),json_encode($row+['changed'=>$changed],JSON_THROW_ON_ERROR),now_ms()]);
  $changed=[...$changed,...$split()];
  return [200,['ok'=>true,'changed'=>$changed,'tab'=>$old['source_tab'],'sheet_connected'=>is_file($a->storage.'/sheet-sync-key')]];
 }
 // Gói khách chụp (chủ dự án yêu cầu 30/10/2026): khách thường tới studio mới chốt gói (399/699 hoặc gói cao hơn). Chọn trong popup lịch, cùng quyền Sửa lịch;
 // chỉ đổi ô Gói trên web và Sheet, không kiểm tra trùng giờ vì khách đã tới chụp. Lịch đã qua cũng chọn được.
 if($path==='/bookings/package'&&$method==='POST'){
  if(!booking_permissions($a)['can_create'])fail('Bạn chưa được Admin cấp quyền sửa lịch.',403);
  $id=entry_uuid($b['id']??null);$old=$a->one('SELECT * FROM {{shoot_bookings}} WHERE id=?',[$id]);
  if(!$old||$old['status']==='deleted')fail('Không tìm thấy lịch.',404);if($old['status']!=='active')fail('Lịch đã hủy, không sửa được.',409);
  $price=$b['package']??null;if(!booking_package_ok($price))fail('Chọn gói khách chụp trong danh sách.');
  if(booking_package_code($old['package_label'])===$price)return [200,['ok'=>true,'changed'=>[]]];
  $label=booking_package_cell($price);$a->run('UPDATE {{shoot_bookings}} SET package_label=?,sheet_fields_json=?,updated_at=? WHERE id=?',[$label,booking_patch_fields($old['sheet_fields_json'],['package_label'=>$label]),now_ms(),$id]);
  // Make up, Đặc biệt, Ghi chú không đổi: gửi lại đúng nội dung của việc ghi Sheet còn chờ (thêm/sửa lịch trước đó) để khi gộp việc không bị mất.
  $wait=$a->scalar("SELECT payload_json FROM {{booking_sheet_queue}} WHERE booking_id=? AND action IN ('create','update') AND status IN ('pending','failed') ORDER BY created_at DESC,id DESC LIMIT 1",[$id]);
  booking_enqueue_update($a,$id,$old['source_tab'],array_intersect_key(json_decode($wait?:'[]',true)?:[],['makeup'=>1,'special'=>1,'note'=>1])+['from_day'=>$old['shoot_day']],['package_label']);
  $a->run('INSERT INTO {{booking_audit}}(booking_id,actor_id,action,before_json,after_json,time) VALUES(?,?,?,?,?,?)',[$id,$a->user['id'],'package_web',json_encode(['package_label'=>$old['package_label']],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),json_encode(['package_label'=>$label],JSON_THROW_ON_ERROR),now_ms()]);
  return [200,['ok'=>true,'changed'=>['package_label'],'tab'=>$old['source_tab'],'sheet_connected'=>is_file($a->storage.'/sheet-sync-key')]];
 }
 // Khách trả bằng Tiền mặt / Chuyển khoản, bấm ngay trong popup lịch (24/12/2026): chỉ đổi ô Thanh toán, không qua form Sửa lịch nên lịch Sheet ghi lạ vẫn ghi được.
 if($path==='/bookings/free'&&$method==='POST')return booking_free_save($a,$b);
 if($path==='/bookings/payment'&&$method==='POST'){
  if(!booking_permissions($a)['can_create'])fail('Bạn chưa được Admin cấp quyền sửa lịch.',403);
  $id=entry_uuid($b['id']??null);$old=$a->one('SELECT * FROM {{shoot_bookings}} WHERE id=?',[$id]);
  if(!$old||$old['status']==='deleted')fail('Không tìm thấy lịch.',404);if($old['status']!=='active')fail('Lịch đã hủy, không sửa được.',409);
  $label=is_string($b['payment']??null)?(BOOKING_PAYMENT[$b['payment']]??null):null;if($label===null)fail('Chọn Tiền mặt hoặc Chuyển khoản.');
  if($label===($old['payment_label']??''))return [200,['ok'=>true,'changed'=>[]]];
  $a->run('UPDATE {{shoot_bookings}} SET payment_label=?,sheet_fields_json=?,updated_at=? WHERE id=?',[$label,booking_patch_fields($old['sheet_fields_json'],['payment'=>$label]),now_ms(),$id]);
  $wait=$a->scalar("SELECT payload_json FROM {{booking_sheet_queue}} WHERE booking_id=? AND action IN ('create','update') AND status IN ('pending','failed') ORDER BY created_at DESC,id DESC LIMIT 1",[$id]);
  booking_enqueue_update($a,$id,$old['source_tab'],array_intersect_key(json_decode($wait?:'[]',true)?:[],['makeup'=>1,'special'=>1,'note'=>1])+['from_day'=>$old['shoot_day']],['payment']);
  $a->run('INSERT INTO {{booking_audit}}(booking_id,actor_id,action,before_json,after_json,time) VALUES(?,?,?,?,?,?)',[$id,$a->user['id'],'payment_web',json_encode(['payment_label'=>$old['payment_label']],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),json_encode(['payment_label'=>$label],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),now_ms()]);
  return [200,['ok'=>true,'changed'=>['payment'],'sheet_connected'=>is_file($a->storage.'/sheet-sync-key')]];
 }
 // Tip và người được chia, sửa ngay trong popup lịch (chủ dự án yêu cầu 24/12/2026); cùng quyền Sửa lịch, ghi cột Tip trên Sheet như Sửa lịch.
 if($path==='/bookings/tip'&&$method==='POST'){
  if(!booking_permissions($a)['can_create'])fail('Bạn chưa được Admin cấp quyền sửa lịch.',403);
  $id=entry_uuid($b['id']??null);$old=$a->one('SELECT * FROM {{shoot_bookings}} WHERE id=?',[$id]);
  if(!$old||$old['status']==='deleted')fail('Không tìm thấy lịch.',404);if($old['status']!=='active')fail('Lịch đã hủy, không sửa được.',409);
  $tip=tip_label_input($b['tip']??'');$changed=[];
  if($tip!==($old['tip_label']??'')){$changed[]='tip';
   $a->run('UPDATE {{shoot_bookings}} SET tip_label=?,sheet_fields_json=?,updated_at=? WHERE id=?',[$tip,$old['sheet_fields_json']!==null?booking_patch_fields($old['sheet_fields_json'],['tip'=>$tip]):null,now_ms(),$id]);
   $wait=$a->scalar("SELECT payload_json FROM {{booking_sheet_queue}} WHERE booking_id=? AND action IN ('create','update') AND status IN ('pending','failed') ORDER BY created_at DESC,id DESC LIMIT 1",[$id]);
   booking_enqueue_update($a,$id,$old['source_tab'],array_intersect_key(json_decode($wait?:'[]',true)?:[],['makeup'=>1,'special'=>1,'note'=>1])+['from_day'=>$old['shoot_day']],['tip']);
   booking_tip_log($a,$old,$old['tip_label']??'',$tip,'web',(int)$a->user['id']);
   $a->run('INSERT INTO {{booking_audit}}(booking_id,actor_id,action,before_json,after_json,time) VALUES(?,?,?,?,?,?)',[$id,$a->user['id'],'tip_web',json_encode(['tip_label'=>$old['tip_label']],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),json_encode(['tip_label'=>$tip],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),now_ms()]);}
  if(array_key_exists('users',$b)&&tip_booking_split($a,$id,$old['shoot_day'],$b['users']))$changed[]='tip_split';
  return [200,['ok'=>true,'changed'=>$changed,'sheet_connected'=>is_file($a->storage.'/sheet-sync-key')]];
 }
 if($path==='/bookings/cancel'&&$method==='POST'){
  if(!booking_permissions($a)['can_create'])fail('Bạn chưa được Admin cấp quyền hủy lịch.',403);
  $id=entry_uuid($b['id']??null);$reason=input_text($b['reason']??'','Lý do hủy',0,300);$old=$a->one('SELECT * FROM {{shoot_bookings}} WHERE id=?',[$id]);
  if(!$old||$old['status']==='deleted')fail('Không tìm thấy lịch.',404);if($old['status']!=='active')fail('Lịch này đã hủy.',409);
  freeze_existing_booking_day($a,$old['shoot_day']);$a->run("UPDATE {{shoot_bookings}} SET status='cancelled',updated_at=? WHERE id=?",[now_ms(),$id]);
  // Lịch web chưa kịp ghi xuống Sheet: bỏ luôn việc ghi, khỏi chèn rồi lại hủy.
  if(!booking_queue_skip($a,$id,true))booking_enqueue($a,$id,'cancel',$old['source_tab'],['reason'=>$reason]);
  $a->run('INSERT INTO {{booking_audit}}(booking_id,actor_id,action,before_json,after_json,time) VALUES(?,?,?,?,?,?)',[$id,$a->user['id'],'cancelled_web',json_encode($old,JSON_THROW_ON_ERROR),json_encode(['status'=>'cancelled','reason'=>$reason],JSON_THROW_ON_ERROR),now_ms()]);
  return [200,['ok'=>true]];
 }
 if($path==='/bookings/sheet-retry'&&$method==='POST'){
  if(!booking_permissions($a)['can_create'])fail('Bạn chưa được Admin cấp quyền thêm lịch.',403);$id=entry_uuid($b['id']??null);
  $n=$a->run("UPDATE {{booking_sheet_queue}} SET status='pending',error='',sent_at=NULL,done_at=NULL WHERE booking_id=? AND status='failed'",[$id])->rowCount();if(!$n)fail('Lịch này không có lỗi ghi Sheet.',409);
  return [200,['ok'=>true]];
 }
 if($path==='/bookings/creators'&&$method==='POST'){
  $a->requireAdmin();if(!is_int($b['user_id']??null)||!is_bool($b['enabled']??null))fail('Quyền thêm lịch không hợp lệ.');
  $target=$a->target($b['user_id']);if($target['role']!=='employee')fail('Admin và Quản lý luôn được thêm lịch.');
  if($b['enabled'])$a->run('INSERT INTO {{booking_creators}} VALUES(?,?,?) ON DUPLICATE KEY UPDATE granted_by=VALUES(granted_by),granted_at=VALUES(granted_at)',[$target['id'],$a->user['id'],now_ms()]);else $a->run('DELETE FROM {{booking_creators}} WHERE user_id=?',[$target['id']]);
  $a->audit($target['id'],$b['enabled']?'grant_booking_create':'revoke_booking_create');return [200,['ok'=>true]];
 }
 if($path==='/bookings/import'&&$method==='POST'){$a->requireManager();$sheet=input_text($b['sheet_id']??'manual','Mã nguồn',1,80);return [200,import_bookings($a,$b,$sheet,$a->user['id'])];}
 if($path==='/bookings/delete'&&$method==='POST'){
  // Xóa mềm: ẩn khỏi lịch, thống kê, đối soát và nhắc Telegram; giữ dòng và nhật ký trước/sau trong database.
  if(!booking_permissions($a)['can_delete'])fail('Bạn chưa được Admin cấp quyền xóa lịch.',403);$id=entry_uuid($b['id']??null);$reason=input_text($b['reason']??'','Lý do xóa',0,300);
  $old=$a->one('SELECT * FROM {{shoot_bookings}} WHERE id=?',[$id]);if(!$old)fail('Không tìm thấy lịch.',404);if($old['status']==='deleted')fail('Lịch này đã bị xóa.',409);
  freeze_existing_booking_day($a,$old['shoot_day']);$a->run("UPDATE {{shoot_bookings}} SET status='deleted',updated_at=? WHERE id=?",[now_ms(),$id]);
  // Xóa luôn dòng trên Google Sheet. Lịch web chưa kịp ghi xuống Sheet thì chỉ bỏ việc ghi.
  if(!booking_queue_skip($a,$id,true)){booking_queue_skip($a,$id);booking_enqueue($a,$id,'delete',$old['source_tab'],['reason'=>$reason]);}
  $a->run('INSERT INTO {{booking_audit}}(booking_id,actor_id,action,before_json,after_json,time) VALUES(?,?,?,?,?,?)',[$id,$a->user['id'],'deleted',json_encode($old,JSON_THROW_ON_ERROR),json_encode(['status'=>'deleted','reason'=>$reason],JSON_THROW_ON_ERROR),now_ms()]);
  return [200,['ok'=>true]];
 }
 if($path==='/bookings/days'&&$method==='GET'){
  $start=valid_day($_GET['start']??'');$end=valid_day($_GET['end']??'');if(day_time($end)<day_time($start)||day_time($end)-day_time($start)>61*86400000)fail('Chỉ xem tối đa 62 ngày mỗi lần.');$person=booking_view_person($a);
  $days=$a->all("SELECT b.shoot_day day,COUNT(*) count FROM {{shoot_bookings}} b WHERE b.status='active' AND b.shoot_day>=? AND b.shoot_day<=?".($person!==null?' AND EXISTS(SELECT 1 FROM {{booking_staff}} own WHERE own.booking_id=b.id AND own.user_id=?)':'').' GROUP BY b.shoot_day ORDER BY b.shoot_day',[$start,$end,...($person!==null?[$person]:[])]);
  return [200,['days'=>$days,'start'=>$start,'end'=>$end]];
 }
 // Thống kê Lịch chụp theo tháng đang xem (chủ dự án yêu cầu 03/11/2026): Tổng lịch tháng, Lịch hôm nay, Lịch sắp tới,
 // Số khách đã chụp (lịch đã qua giờ chụp; Team đã nhập số khách thì tính theo số nhập, cùng cách đếm với phiếu lương), Đã hủy.
 if($path==='/bookings/summary'&&$method==='GET'){
  $today=local_day(now_ms());$minute=(int)date('G')*60+(int)date('i');$person=booking_view_person($a);
  $month=valid_month($_GET['month']??substr($today,0,7));$start=$month.'-01';$end=date('Y-m-t',strtotime($start));
  $rows=$a->all("SELECT b.id,b.status,b.shoot_day,b.minutes,b.package_label,b.payment_label,NOT EXISTS(SELECT 1 FROM {{booking_staff}} assigned WHERE assigned.booking_id=b.id) unassigned FROM {{shoot_bookings}} b WHERE b.status IN ('active','cancelled') AND b.shoot_day>=? AND b.shoot_day<=?".($person!==null?' AND EXISTS(SELECT 1 FROM {{booking_staff}} own WHERE own.booking_id=b.id AND own.user_id=?)':''),[$start,$end,...($person!==null?[$person]:[])]);
  $active=array_values(array_filter($rows,fn($r)=>$r['status']==='active'));$shot=array_values(array_filter($active,fn($r)=>$r['shoot_day']<$today||($r['shoot_day']===$today&&(int)$r['minutes']<=$minute)));
  $items=booking_customer_items($a,$shot);$free=booking_free($a,array_column($shot,'id'));
  return [200,['month'=>$month,'active'=>count($active),'today'=>count(array_filter($active,fn($r)=>$r['shoot_day']===$today)),'upcoming'=>count($active)-count($shot),'shot'=>array_sum(array_column($items,'customers')),'cancelled'=>count($rows)-count($active),'unassigned'=>count(array_filter($active,fn($r)=>(bool)$r['unassigned'])),'unpaid'=>booking_permissions($a)['can_create']?count(array_filter($shot,fn($r)=>$r['payment_label']===''&&!isset($free[$r['id']])&&$r['shoot_day']>=BOOKING_PAYMENT_FROM)):null,'day'=>$today,'scope'=>$person!==null?'my_bookings':'all_synced_bookings']];
 }
 // Lịch Team: chụp xong thợ (người được gán vào lịch), Admin, Quản lý, người được cấp Lên lịch chụp nhập số người (Team 349k/người, từ 04/12/2026).
 if($path==='/bookings/team'&&$method==='POST'){
  $id=entry_uuid($b['id']??null);$old=$a->one('SELECT * FROM {{shoot_bookings}} WHERE id=?',[$id]);
  if(!$old||$old['status']==='deleted'||$old['status']==='missing')fail('Không tìm thấy lịch.',404);if($old['status']!=='active')fail('Lịch đã hủy.',409);
  if(!booking_team_editable($a,$old))fail('Chỉ thợ của lịch này, Quản lý hoặc Admin được nhập số khách.',403);
  if(booking_package_price($old['package_label'])!==BOOKING_TEAM_PRICE)fail('Chỉ lịch Team mới nhập số khách.');
  $now=now_ms();if($old['shoot_day']>local_day($now)||($old['shoot_day']===local_day($now)&&(int)$old['minutes']>intdiv($now-day_time($old['shoot_day']),60000)))fail('Chụp xong mới nhập số khách.');
  if($a->closure(substr($old['shoot_day'],0,7)))fail('Tháng này đã chốt lương, không sửa số khách được.',409);
  $n=$b['count']??(is_array($b['counts']??null)?array_sum(array_map('intval',$b['counts'])):null);if(!is_int($n)||$n<0||$n>200)fail('Số khách Team từ 0 đến 200.');
  // Tổng tiền Team (16/12/2026): null = số người × Giá Team; số khác thì Thu chi / tin tiền mặt dùng số này. Không gửi amount (bản cũ) thì giữ số đã nhập.
  $oldAmount=booking_team_amounts($a,[$id])[$id]??null;$amount=array_key_exists('amount',$b)?$b['amount']:$oldAmount;
  if($amount!==null&&(!is_int($amount)||$amount<0||$amount>1000000000))fail('Tổng tiền Team không hợp lệ (tối đa 1 tỷ).');if(!$n)$amount=null;
  $counts=$n?[BOOKING_TEAM_PRICE=>$n]:[];$before=booking_team_counts($a,[$id])[$id]??[];if($before===$counts&&$amount===$oldAmount)return [200,['ok'=>true,'changed'=>false,'counts'=>$counts,'amount'=>$amount]];
  $a->tx(function()use($a,$id,$counts,$before,$now,$amount,$oldAmount){
   $a->run('DELETE FROM {{booking_team_counts}} WHERE booking_id=?',[$id]);
   foreach($counts as $price=>$n)$a->run('INSERT INTO {{booking_team_counts}}(booking_id,price,count,amount,updated_by,updated_at) VALUES(?,?,?,?,?,?)',[$id,$price,$n,$amount,$a->user['id'],$now]);
   $a->run('INSERT INTO {{booking_audit}}(booking_id,actor_id,action,before_json,after_json,time) VALUES(?,?,?,?,?,?)',[$id,$a->user['id'],'team_count',json_encode($before+($oldAmount!==null?['amount'=>$oldAmount]:[]),JSON_THROW_ON_ERROR),json_encode($counts+($amount!==null?['amount'=>$amount]:[]),JSON_THROW_ON_ERROR),$now]);
  });
  return [200,['ok'=>true,'changed'=>true,'counts'=>$counts,'customers'=>array_sum($counts),'amount'=>$amount]];
 }
 if(($r=credit_routes($a,$path,$b,$method))!==null)return $r;
 if($path==='/bookings'&&$method==='GET'){
  [$start,$end]=finance_range();$where="b.status IN ('active','cancelled') AND b.shoot_day>=? AND b.shoot_day<=?";$params=[$start,$end];
  $person=booking_view_person($a);if($person!==null){$where.=' AND EXISTS(SELECT 1 FROM {{booking_staff}} s WHERE s.booking_id=b.id AND s.user_id=?)';$params[]=$person;}
  $page=finance_page();$total=(int)$a->scalar('SELECT COUNT(*) FROM {{shoot_bookings}} b WHERE '.$where,$params);
  // Mọi role xem đủ thông tin Sheet trong popup; chỉ Quản lý/Admin được xóa lịch.
  $rows=$a->all('SELECT b.* FROM {{shoot_bookings}} b WHERE '.$where.' ORDER BY b.shoot_day,b.minutes,b.id LIMIT 100 OFFSET '.(($page-1)*100),$params);
  $photos=$rows?array_flip(array_column($a->all('SELECT booking_id FROM {{booking_payment_photos}} WHERE booking_id IN ('.implode(',',array_fill(0,count($rows),'?')).')',array_column($rows,'id')),'booking_id')):[];
  $states=booking_sheet_states($a,array_column($rows,'id'));$perms=booking_permissions($a);$cash=function_exists('cashbook_makeup_enter')&&cashbook_makeup_enter($a);$money=$cash?booking_money($a,$rows):[];$teams=booking_team_counts($a,array_column($rows,'id'));$teamAmounts=booking_team_amounts($a,array_keys($teams));$recv=booking_received($a,array_values(array_filter($rows,fn($r)=>$r['status']==='active')));foreach(booking_received_by($a,$recv) as $rid=>$by)$recv[$rid]['by']=$by;$nowMs=now_ms();$todayDay=local_day($nowMs);$nowMin=intdiv($nowMs-day_time($todayDay),60000);$depDue=$cash&&$perms['can_create']?booking_deposit_due($a,$rows,$money,$nowMs):[];
  $credits=in_array($a->user['role'],['admin','manager'],true)?credit_people($a,$rows,$nowMs):[];$closed=[];
  $tipStaff=$rows&&tip_split_can($a)?array_map(fn($p)=>['id'=>(int)$p['id'],'name'=>$p['name']],tip_people($a)):[];$tipAll=array_column($tipStaff,'id');$tipUsers=$tipStaff?tip_booking_users($a,array_column($rows,'id'),$tipAll):[];
  $tipHere=$tipStaff?tip_present($a,['people'=>$tipStaff,'items'=>array_values(array_filter($rows,fn($r)=>$r['status']==='active'))],$nowMs):[];
  $free=booking_free($a,array_column($rows,'id'));foreach($rows as &$row){if(isset($free[$row['id']]))$row['free']=$free[$row['id']];if(!empty($credits[$row['id']])){$m=substr($row['shoot_day'],0,7);$row['credits']=$credits[$row['id']];$row['credits_closed']=$closed[$m]??=(bool)$a->closure($m);}if($perms['can_create']&&$row['status']==='active')$row['edit']=booking_form($row);$row['makeup']=booking_makeup_label($row);$row['outdoor']=booking_is_outdoor($row);$row['sheet_fields']=json_decode($row['sheet_fields_json']??'null',true);unset($row['sheet_fields_json']);$row['sheet_state']=$states[$row['id']]??null;$row['staff']=$a->all('SELECT s.user_id,s.staff_role,u.name FROM {{booking_staff}} s JOIN {{users}} u ON u.id=s.user_id WHERE s.booking_id=?',[$row['id']]);if(booking_package_price($row['package_label'])===BOOKING_TEAM_PRICE){$row['team_counts']=(object)($teams[$row['id']]??[]);$row['team_amount']=$teamAmounts[$row['id']]??null;$row['team_edit']=$row['status']==='active'&&($row['shoot_day']<$todayDay||($row['shoot_day']===$todayDay&&(int)$row['minutes']<=$nowMin))&&($perms['can_create']||($a->user['role']==='employee'&&in_array((int)$a->user['id'],array_map(fn($s)=>(int)$s['user_id'],$row['staff']),true)));}$row['shift']=booking_shift($row['minutes'])??($row['minutes']>=1140?'ot':'outside');
   $row['payment_photo']=isset($photos[$row['id']]);
   if($perms['can_create']&&$row['status']==='active'){$row['tip_shot']=$row['shoot_day']<$todayDay||($row['shoot_day']===$todayDay&&(int)$row['minutes']<=$nowMin);
    if($tipStaff&&substr($row['shoot_day'],0,7)>=PROGRESS_BONUS_FROM){$m=substr($row['shoot_day'],0,7);$row['tip_split']=['users'=>$tipUsers[$row['id']]??$tipAll,'present'=>$tipHere[$row['id']]??null,'closed'=>$closed[$m]??=(bool)$a->closure($m)];}}
   // Thu chi (14/12/2026): người được nhập thu chi thấy / sửa cọc và tiền make up trong popup lịch.
   if($cash&&$row['status']==='active')$row['money']=$money[$row['id']]+['recv'=>$recv[$row['id']]];
   // Thực nhận khác tiền gói (20/12/2026): mọi người thấy "Gói 699 (thực nhận 900)" trên thẻ.
   if($recv[$row['id']]['custom']??false){$row['received']=$recv[$row['id']]['amount'];$row['received_note']=$recv[$row['id']]['note'];$row['received_by']=$recv[$row['id']]['by']??null;}
   if(isset($depDue[$row['id']]))$row['deposit_due']=true;
   if($perms['can_create']&&$row['status']==='active'&&$row['makeup']!=='Ko MK'&&!isset($row['free'])&&$row['shoot_day']>=BOOKING_MAKEUP_FROM&&!($money[$row['id']]['makeup']??0)&&($row['shoot_day']<$todayDay||($row['shoot_day']===$todayDay&&(int)$row['minutes']+booking_length($row['package_label'],$row['note'])<=$nowMin)))$row['makeup_due']=true;
   if($perms['can_create']&&$row['status']==='active'&&$row['shoot_day']>=BOOKING_RECEIVED_FROM&&$recv[$row['id']]['state']==='ok'&&!$recv[$row['id']]['confirmed']&&($row['shoot_day']<$todayDay||($row['shoot_day']===$todayDay&&(int)$row['minutes']+booking_length($row['package_label'],$row['note'])<=$nowMin)))$row['received_due']=true;
   if($perms['can_create']&&$row['status']==='active'&&$row['payment_label']===''&&!isset($row['free'])&&$row['shoot_day']>=BOOKING_PAYMENT_FROM&&($row['shoot_day']<$todayDay||($row['shoot_day']===$todayDay&&(int)$row['minutes']+booking_length($row['package_label'],$row['note'])<=$nowMin)))$row['payment_due']=true;}
  // Lịch của tôi: kèm ca đã Đăng ký ca và ca nghỉ gấp của chính mình trong tháng để hiện trên từng ngày (chủ dự án yêu cầu 31/10/2026; chỉ để xem).
  $mine=$person!==null&&$page===1?['registered'=>array_map(fn($s)=>['day'=>$s['day'],'shift'=>$s['shift']],avail_shifts($a,$start,$end,[$person])),'urgent_cancels'=>$a->all('SELECT day,shift FROM {{shift_cancellations}} WHERE user_id=? AND day>=? AND day<=?',[$person,$start,$end])]:[];
  // Số khách mỗi ngày so với mốc Full khách ngày: luôn tính cả studio, kể cả đang xem Lịch của tôi.
  if($page===1&&$a->user['role']!=='makeup'&&($target=rule_setting('full_day_target',substr($start,0,7)))>0&&substr($start,0,7)>=FULL_DAY_FROM)$mine['full_day']=['target'=>$target,'kpi'=>($pt=rule_setting('kpi_point_vnd',substr($start,0,7)))>0?(int)round(rule_setting('full_day_vnd',substr($start,0,7))/$pt):0,'days'=>(object)array_map(fn($d)=>$d['customers'],full_day_counts($a,$start,$end))];
  return [200,['rows'=>$rows,'total'=>$total,'page'=>$page,'start'=>$start,'end'=>$end,'permissions'=>$perms,'tip_staff'=>$tipStaff,'default_staff'=>booking_default_staff($a)]+$mine];
 }
 return null;
}
// Ca không có khách (chủ dự án yêu cầu 17/11/2026: "muốn off thì về, muốn chấm công phải giúp ích cho stu"). Ca mà cả studio không có lịch
// đang hoạt động (đối chiếu lịch chụp, như booked_shifts) thì nhân viên chấm vào lần đầu phải chọn: Xin off ca đó (không chấm công, không tiền)
// hoặc Ở lại làm cho studio tối thiểu 2 tiếng. Thứ 7, Chủ nhật bắt buộc đi làm: không có Xin off, không có Về trước.
// Chấm ra ca không khách: chưa đủ 2 tiếng (tính từ lượt vào đầu tiên, tối đa tới hết ca) thì chặn, ngày thường được "Về luôn, không tính ca"
// (choice 'early', ca đó không tính khoản Ca làm không có khách); đủ thì bắt ghi công việc đã làm (ghi cho mọi ca không khách hôm đó chưa có ghi chép,
// VD Ca 1 làm cả ngày tự chấm ra 14:00). Ca có khách thêm vào sau thì tự thành ca thường (xét lại lịch lúc chấm ra). Chỉ role Nhân viên tự chấm;
// chấm hộ / duyệt bổ sung công không áp. Cron empty_shift_telegram_tick báo Admin/Quản lý: xin off, về trước, công việc đã làm.
const EMPTY_SHIFT_FROM='2026-11-18';const EMPTY_SHIFT_MIN_MS=7200000;const EMPTY_NOTE_MIN=10;
// Ngày có ca ngoại cảnh thì không được nghỉ (chủ dự án chốt 24/12/2026): Đăng ký ca tự tính cả 2 ca, ca không khách không xin off / về trước.
const OUTDOOR_LOCK_FROM='2026-12-24';
function outdoor_lock_days(App $a,string $from,string $to): array {
 $from=max($from,OUTDOOR_LOCK_FROM);if($from>$to)return [];$out=[];
 foreach($a->all("SELECT shoot_day,customer_name,package_label,note,sheet_fields_json FROM {{shoot_bookings}} WHERE status='active' AND shoot_day>=? AND shoot_day<=? ORDER BY shoot_day",[$from,$to]) as $r)
  if(!isset($out[$r['shoot_day']])&&booking_is_outdoor($r)&&rule_setting('outdoor_lock',substr($r['shoot_day'],0,7))===1)$out[$r['shoot_day']]=true;
 return array_keys($out);
}
// Lý do hôm đó bắt buộc đi làm; '' là ngày thường.
function empty_shift_must(App $a,string $day): string {return empty_shift_weekend($day)?'Thứ 7, Chủ nhật bắt buộc đi làm':(outdoor_lock_days($a,$day,$day)?'Hôm nay có ca ngoại cảnh, không được nghỉ':'');}
function empty_shift_weekend(string $day): bool {return (int)gmdate('N',strtotime($day.'T00:00:00Z'))>=6&&rule_setting('avail_weekend',substr($day,0,7))===1;}
function studio_shift_empty(App $a,string $day,string $shift): bool {
 foreach(SHIFTS as $s)if($s['id']===$shift)return !$a->scalar("SELECT 1 FROM {{shoot_bookings}} WHERE status='active' AND shoot_day=? AND minutes>=? AND minutes<? LIMIT 1",[$day,$s['start']*60,$s['end']*60]);
 return false;
}
function empty_shift_row(App $a,int $user,string $day,string $shift): ?array {return $a->one('SELECT * FROM {{empty_shifts}} WHERE user_id=? AND work_date=? AND shift=?',[$user,$day,$shift]);}
function empty_shift_save(App $a,int $user,string $day,string $shift,array $set,bool $notify): void {
 $now=now_ms();$old=empty_shift_row($a,$user,$day,$shift);$row=array_merge(['choice'=>$old['choice']??'stay','note'=>$old['note']??null,'note_at'=>$old['note_at']??null],$set);
 $a->run('INSERT INTO {{empty_shifts}}(user_id,work_date,shift,choice,note,note_at,notified_at,created_at,updated_at) VALUES(?,?,?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE choice=VALUES(choice),note=VALUES(note),note_at=VALUES(note_at),notified_at=VALUES(notified_at),updated_at=VALUES(updated_at)',
  [$user,$day,$shift,$row['choice'],$row['note'],$row['note_at'],$notify?null:$now,$now,$now]);
}
function empty_shift_applies(array $user,string $day): bool {return $user['role']==='employee'&&$day>=EMPTY_SHIFT_FROM;}
// Hạn được chấm ra: 2 tiếng sau lượt vào đầu tiên của ca, không quá giờ hết ca (14:00 / 19:00).
// Thời gian ở lại tối thiểu của ca không khách (Cài đặt quy định empty_min_minutes): "2 tiếng", "90 phút".
function empty_min_label(?string $month=null): string {$m=rule_setting('empty_min_minutes',$month);return $m%60===0?($m/60).' tiếng':$m.' phút';}
function empty_shift_until(string $day,string $shift,int $firstIn): int {return min($firstIn+rule_setting('empty_min_minutes',substr($day,0,7))*60000,bounds($day,$shift)['end']);}
// Trạng thái hôm nay cho /me: app hỏi trước khi chụp ảnh (máy chủ kiểm tra lại khi chấm).
function empty_shift_status(App $a,array $user,string $day): array {
 $out=['active'=>empty_shift_applies($user,$day),'weekend'=>($why=empty_shift_must($a,$day))!=='','why'=>$why,'minHours'=>rule_setting('empty_min_minutes',substr($day,0,7))/60,'noteMin'=>rule_setting('empty_note_min',substr($day,0,7)),'shifts'=>[]];if(!$out['active'])return $out;
 foreach(SHIFTS as $s){$first=$a->scalar("SELECT MIN(time) FROM {{events}} WHERE user_id=? AND work_date=? AND shift=? AND type='in'",[$user['id'],$day,$s['id']]);$r=empty_shift_row($a,(int)$user['id'],$day,$s['id']);
  $out['shifts'][$s['id']]=['empty'=>studio_shift_empty($a,$day,$s['id']),'first_in'=>$first!==null&&$first!==false?(int)$first:null,'until'=>$first?empty_shift_until($day,$s['id'],(int)$first):null,'choice'=>$r['choice']??null,'note'=>$r['note']??null];}
 return $out;
}
// Gọi trong POST /attendance trước khi ghi lượt (trong giao dịch). Trả mảng phản hồi 409 khi cần nhân viên chọn / ghi việc; null là cho chấm.
function empty_shift_guard(App $a,array $b,string $shift,int $now): ?array {
 $user=$a->user;$type=$b['type']??'';
 if($type==='in'){if(!in_array($shift,['day_first','day_second'],true)||($b['resume']??false)===true||($b['presence_only']??false)===true)return null;$day=local_day($now);if(!empty_shift_applies($user,$day))return null;
  if($a->one('SELECT id FROM {{events}} WHERE user_id=? AND work_date=? AND shift=? LIMIT 1',[$user['id'],$day,$shift]))return null;
  if(!studio_shift_empty($a,$day,$shift)){$a->run("DELETE FROM {{empty_shifts}} WHERE user_id=? AND work_date=? AND shift=? AND choice='off'",[$user['id'],$day,$shift]);return null;}
  if(($b['empty_choice']??null)!=='stay'){$why=empty_shift_must($a,$day);$weekend=$why!=='';return [409,['error'=>'Cả studio không có khách '.($shift==='day_first'?'Ca 1':'Ca 2').' hôm nay. '.($weekend?$why.': chọn Ở lại làm cho studio (tối thiểu '.empty_min_label().').':'Chọn Xin off ca này hoặc Ở lại làm cho studio (tối thiểu '.empty_min_label().').'),'empty_shift'=>['shift'=>$shift,'weekend'=>$weekend]]];}
  empty_shift_save($a,(int)$user['id'],$day,$shift,['choice'=>'stay'],false);return null;}
 if($type!=='out'||!in_array($shift,['day_first','day_second','ot'],true))return null;
 $events=$a->events((int)$user['id']);$day=local_day($now);
 if($shift==='ot'){$open=open_ot(pairs($events)['pending'],$now);if(!$open)return null;$day=$open['work_date'];}
 if(!empty_shift_applies($user,$day))return null;
 $why=empty_shift_must($a,$day);$weekend=$why!=='';$own=fn($s)=>array_values(array_filter($events,fn($e)=>$e['work_date']===$day&&$e['shift']===$s));$leave=false;
 if($shift!=='ot'&&studio_shift_empty($a,$day,$shift)){$ins=array_filter($own($shift),fn($e)=>$e['type']==='in');
  if($ins){$until=empty_shift_until($day,$shift,min(array_column($ins,'time')));
   if($now<$until){if(($b['empty_leave']??false)===true&&!$weekend){empty_shift_save($a,(int)$user['id'],$day,$shift,['choice'=>'early'],true);$leave=true;}
    else return [409,['error'=>'Ca không có khách: ở lại làm tối thiểu '.empty_min_label().', được chấm ra từ '.late_hm($until).'.'.($weekend?' '.$why.'.':' Muốn về ngay thì chọn Về luôn, không tính ca này.'),'empty_checkout'=>['until'=>$until,'can_leave'=>!$weekend]]];}}}
 // Ghi công việc đã làm: ca đang chấm ra (nếu không khách) và ca không khách khác của hôm đó đã kết thúc mà chưa ghi (VD Ca 1 tự chấm ra lúc 14:00).
 $need=[];foreach(SHIFTS as $s){$id=$s['id'];if($leave&&$id===$shift)continue;$list=$own($id);if(!array_filter($list,fn($e)=>$e['type']==='in'&&in_array($e['source'],['self','auto'],true)))continue;
  if($id!==$shift&&end($list)['type']!=='out')continue;if(!studio_shift_empty($a,$day,$id))continue;$r=empty_shift_row($a,(int)$user['id'],$day,$id);if(($r['choice']??'')==='early'||trim((string)($r['note']??''))!=='')continue;$need[]=$id;}
 if(!$need)return null;
 $note=is_string($b['work_note']??null)?trim(preg_replace('/\s+/u',' ',$b['work_note'])):'';
 if(text_length($note)<rule_setting('empty_note_min'))return [409,['error'=>'Ca không có khách: ghi rõ công việc đã làm (ít nhất '.rule_setting('empty_note_min').' ký tự) rồi mới chấm ra.','empty_note'=>['shifts'=>$need]]];
 $note=input_text($note,'Công việc đã làm',rule_setting('empty_note_min'),1000);
 foreach($need as $id)empty_shift_save($a,(int)$user['id'],$day,$id,['note'=>$note,'note_at'=>$now],true);
 return null;
}
// Xin off ca không khách: không ghi lượt chấm công, chỉ ghi lại lựa chọn để Admin/Quản lý biết (Telegram) và hiện trên phiếu lương.
function empty_shift_off(App $a,array $b): array {
 $user=$a->user;$now=now_ms();$day=local_day($now);$shift=$b['shift']??'';
 if(!in_array($shift,['day_first','day_second'],true))fail('Ca làm không hợp lệ.');if($user['role']!=='employee')fail('Chỉ nhân viên xin off ca không có khách.',403);if(!empty_shift_applies($user,$day))fail('Quy định ca không có khách áp dụng từ '.implode('/',array_reverse(explode('-',EMPTY_SHIFT_FROM))).'.',409);
 if(($why=empty_shift_must($a,$day))!=='')fail($why.', không xin off ca được.',409);
 if($now>=bounds($day,$shift)['end'])fail('Ca này đã hết giờ.',409);
 if($a->one('SELECT id FROM {{events}} WHERE user_id=? AND work_date=? AND shift=? LIMIT 1',[$user['id'],$day,$shift]))fail('Bạn đã chấm công ca này hôm nay.',409);
 if(!studio_shift_empty($a,$day,$shift))fail('Ca này đã có khách trên lịch. Hãy chấm công như thường.',409);
 empty_shift_save($a,(int)$user['id'],$day,$shift,['choice'=>'off'],true);
 return ['ok'=>true,'day'=>$day,'shift'=>$shift];
}
// Phiếu lương: các ca xin off, về trước 2 tiếng (không tính) và công việc đã làm, theo từng nhân viên trong tháng.
function empty_shift_marks(App $a,string $month): array {
 $out=[];foreach($a->all('SELECT user_id,work_date,shift,choice,note FROM {{empty_shifts}} WHERE work_date>=? AND work_date<=? ORDER BY work_date,shift',[$month.'-01',$month.'-31']) as $r){$k=$r['work_date'].':'.$r['shift'];$u=(int)$r['user_id'];
  if($r['choice']==='off')$out[$u]['off'][]=$k;elseif($r['choice']==='early')$out[$u]['early'][$k]=true;if(trim((string)$r['note'])!=='')$out[$u]['notes'][$k]=$r['note'];}
 return $out;
}
function empty_shift_telegram_tick(App $a,?Telegram $tg=null): void {
 if(!class_exists('Telegram'))return;$tg??=new Telegram($a);if(!$tg->configured())return;$now=now_ms();
 $rows=$a->all('SELECT x.*,u.name FROM {{empty_shifts}} x JOIN {{users}} u ON u.id=x.user_id WHERE x.notified_at IS NULL AND x.updated_at>=? ORDER BY x.updated_at LIMIT 20',[$now-86400000]);if(!$rows)return;
 $managers=$a->all("SELECT u.id,l.chat_id FROM {{users}} u JOIN {{telegram_links}} l ON l.user_id=u.id WHERE u.role IN ('admin','manager') AND u.archived=0 AND u.status!='inactive' ORDER BY u.id");
 foreach($rows as $r){if(!$a->run('UPDATE {{empty_shifts}} SET notified_at=? WHERE user_id=? AND work_date=? AND shift=? AND notified_at IS NULL',[$now,$r['user_id'],$r['work_date'],$r['shift']])->rowCount())continue;
  $sname=$r['shift']==='day_first'?'Ca 1':'Ca 2';$label=late_day_label($r['work_date']);
  $ev=$a->all('SELECT type,time FROM {{events}} WHERE user_id=? AND work_date=? AND shift=? ORDER BY time,id',[$r['user_id'],$r['work_date'],$r['shift']]);$in=$ev?late_hm((int)$ev[0]['time']):'';$out=$ev&&end($ev)['type']==='out'?late_hm((int)end($ev)['time']):'';
  $text=$r['choice']==='off'?"🏖 Anh Gấu Studio · Xin off ca không khách\n".$r['name'].' xin off '.$sname.' · '.$label."\nCả studio không có khách ca này. Không chấm công, không tính tiền ca."
   :($r['choice']==='early'?"🚪 Anh Gấu Studio · Về trước ".empty_min_label()."\n".$r['name'].' ở lại '.$sname.' không khách '.$in.($out?'–'.$out:'').' · '.$label."\nChưa đủ ".empty_min_label()." nên ca này không tính."
   :"🛠 Anh Gấu Studio · Ca không khách đã làm\n".$r['name'].' ở lại '.$sname.' không khách '.$in.($out?'–'.$out:'').' · '.$label."\nCông việc đã làm: ".trim((string)$r['note']));
  if($r['choice']==='stay'&&trim((string)$r['note'])==='')continue;
  foreach($managers as $m){if((int)$m['id']===(int)$r['user_id'])continue;try{$tg->call('sendMessage',['chat_id'=>$m['chat_id'],'text'=>$text,'disable_web_page_preview'=>true]+$tg->button('Mở Chấm công',$a->config['app_url'].'/#attendance'));}catch(Throwable $x){$a->meta('telegram_error',$x->getMessage());}}
 }
}

// ===== Chấm công ngoại cảnh (chủ dự án yêu cầu 09/12/2026, chọn phương án a) =====
// Lịch có chữ "ngoại cảnh" thường ở ngoài studio, có khi ngoài giờ ca (VD 6h sáng): chấm công thường bị chặn vì giờ ca và bán kính GPS studio.
// Nút Chấm công ngoại cảnh: nhân viên thuộc nhóm thưởng có khoản Ngoại cảnh (hoặc là thợ của lịch) chấm vào / ra quanh giờ chụp
// (outdoor_early_min trước giờ chụp tới cùng số phút sau khi chụp xong), vẫn chụp mặt + GPS nhưng không xét bán kính studio (lưu vị trí, khoảng cách).
// Chỉ ghi có mặt (bảng outdoor_checkins, không phải events): KHÔNG tính công ca, không tính ngày đi làm, không phải OT; chỉ dùng cho
// có mặt trong giờ chụp (attendance_presence) → tự tính Ngoại cảnh + hoa hồng khách. Telegram báo Admin/Quản lý kèm ảnh + bản đồ.
function outdoor_eligible(App $a,int $user,array $booking): bool {
 if($booking['status']!=='active'||!booking_is_outdoor($booking))return false;
 return payroll_group_has(payroll_profile($a,$user),'outdoor')||(bool)$a->one('SELECT booking_id FROM {{booking_staff}} WHERE booking_id=? AND user_id=?',[$booking['id'],$user]);
}
function outdoor_span(array $b): array {$from=day_time($b['shoot_day'])+(int)$b['minutes']*60000;return [$from,$from+booking_length($b['package_label'],$b['note'])*60000];}
function outdoor_open(App $a,int $user): ?array {return $a->one("SELECT id,booking_id,shoot_day,in_time FROM {{outdoor_checkins}} WHERE user_id=? AND status='active' AND out_time IS NULL ORDER BY in_time DESC LIMIT 1",[$user]);}
// Vị trí: kiểm tra như chấm công thường (vị trí mới, sai số) nhưng không chặn theo bán kính studio; trả [lat,lng,sai số,khoảng cách tới studio].
function outdoor_position(App $a,mixed $p,int $now): array {
 foreach(['latitude','longitude','accuracy','timestamp'] as $f)if(!is_array($p)||!isset($p[$f])||!is_numeric($p[$f])||!is_finite((float)$p[$f]))fail('Chưa lấy được vị trí. Bật vị trí chính xác rồi thử lại.');
 if(abs($p['latitude'])>90||abs($p['longitude'])>180||$p['accuracy']<0)fail('Dữ liệu vị trí không hợp lệ.');
 position_fresh($p,$now);
 $max=rule_setting('outdoor_accuracy');if($p['accuracy']>$max)fail('GPS chưa đủ chính xác: sai số khoảng '.ceil($p['accuracy']).' m, mức cho phép '.$max.' m. Ra chỗ thoáng rồi thử lại.');
 $s=$a->one('SELECT latitude,longitude FROM {{settings}} WHERE id=1');$d=null;
 if($s&&$s['latitude']!==null){$lat=deg2rad($p['latitude']-$s['latitude']);$lon=deg2rad($p['longitude']-$s['longitude']);$h=sin($lat/2)**2+cos(deg2rad($s['latitude']))*cos(deg2rad($p['latitude']))*sin($lon/2)**2;$d=(int)round(6371000*2*atan2(sqrt($h),sqrt(max(0,1-$h))));}
 return [(float)$p['latitude'],(float)$p['longitude'],(float)$p['accuracy'],$d];
}
// Lịch ngoại cảnh của người này đang trong khung chấm (hôm qua tới hôm nay), kèm trạng thái; trả trong /me (outdoor).
function outdoor_today(App $a,int $user,?int $now=null): array {
 $now??=now_ms();$today=local_day($now);$yesterday=gmdate('Y-m-d',strtotime($today.'T00:00:00Z')-86400);$early=rule_setting('outdoor_early_min')*60000;$open=outdoor_open($a,$user);$out=[];
 foreach($a->all("SELECT * FROM {{shoot_bookings}} WHERE status='active' AND shoot_day>=? AND shoot_day<=? ORDER BY shoot_day,minutes",[$yesterday,$today]) as $b){
  $mine=$open&&$open['booking_id']===$b['id'];[$from,$to]=outdoor_span($b);
  if(!$mine&&($now<$from-$early||$now>$to+$early))continue;if(!outdoor_eligible($a,$user,$b))continue;
  $last=$a->one("SELECT in_time,out_time FROM {{outdoor_checkins}} WHERE user_id=? AND booking_id=? AND status='active' ORDER BY in_time DESC LIMIT 1",[$user,$b['id']]);
  $out[]=['id'=>$b['id'],'day'=>$b['shoot_day'],'time'=>booking_hm((int)$b['minutes']),'end'=>booking_hm(intdiv($to-day_time($b['shoot_day']),60000)%1440),'customer_name'=>$b['customer_name'],'package_label'=>$b['package_label'],
   'state'=>$mine?'open':($last?'done':'ready'),'in_time'=>$mine?(int)$open['in_time']:($last?(int)$last['in_time']:null),'out_time'=>$mine?null:($last?(int)$last['out_time']:null),'blocked'=>$open&&!$mine];}
 return $out;
}
function outdoor_routes(App $a,string $path,array $b,string $method): ?array {
 if(!str_starts_with($path,'/attendance/outdoor'))return null;$now=now_ms();
 if($path==='/attendance/outdoor'&&$method==='POST'){
  if($a->user['role']!=='employee')fail('Chấm công ngoại cảnh dành cho tài khoản Nhân viên.',403);$uid=(int)$a->user['id'];
  $id=entry_uuid($b['booking_id']??null);$bk=$a->one('SELECT * FROM {{shoot_bookings}} WHERE id=?',[$id]);if(!$bk)fail('Không tìm thấy lịch.',404);
  $photo=normalize_photo($b['photo']??null);[$lat,$lng,$acc,$dist]=outdoor_position($a,$b['position']??null,$now);
  $open=outdoor_open($a,$uid);
  if($open){if($open['booking_id']!==$id)fail('Bạn đang chấm ngoại cảnh cho lịch khác. Chấm ra lịch đó trước.',409);
   if($now-(int)$open['in_time']<30000)fail('Vui lòng đợi 30 giây trước lần chấm tiếp theo.',409);
   $a->run('UPDATE {{outdoor_checkins}} SET out_time=?,out_photo=?,out_lat=?,out_lng=?,out_accuracy=?,out_distance=? WHERE id=?',[$now,base64_decode(substr($photo,strpos($photo,',')+1)),$lat,$lng,$acc,$dist,$open['id']]);
   return [200,['ok'=>true,'type'=>'out','time'=>$now,'id'=>(int)$open['id']]];}
  if(!outdoor_eligible($a,$uid,$bk))fail('Lịch này không phải lịch ngoại cảnh của bạn.',403);
  [$from,$to]=outdoor_span($bk);$early=rule_setting('outdoor_early_min')*60000;
  if($now<$from-$early)fail('Chỉ chấm vào ngoại cảnh từ '.late_hm($from-$early).'.',409);if($now>$to+$early)fail('Đã quá giờ chấm ngoại cảnh của lịch này ('.late_hm($to+$early).'). Gửi Quản lý chấm hộ.',409);
  $a->run('INSERT INTO {{outdoor_checkins}}(user_id,booking_id,shoot_day,in_time,in_photo,in_lat,in_lng,in_accuracy,in_distance) VALUES(?,?,?,?,?,?,?,?,?)',[$uid,$id,$bk['shoot_day'],$now,base64_decode(substr($photo,strpos($photo,',')+1)),$lat,$lng,$acc,$dist]);
  return [201,['ok'=>true,'type'=>'in','time'=>$now,'id'=>(int)$a->scalar('SELECT LAST_INSERT_ID()')]];
 }
 if(preg_match('~^/attendance/outdoor/(\d+)/photo/(in|out)$~D',$path,$m)&&$method==='GET'){
  $row=$a->one('SELECT user_id,'.$m[2].'_photo p FROM {{outdoor_checkins}} WHERE id=?',[(int)$m[1]]);if(!$row||!$row['p'])fail('Không có ảnh.',404);
  if($a->user['role']==='employee'&&(int)$row['user_id']!==(int)$a->user['id'])fail('Bạn không có quyền xem ảnh này.',403);if($a->user['role']==='makeup')fail('Không có quyền.',403);
  header('Content-Type: image/jpeg');header('Content-Disposition: inline');echo $row['p'];exit;
 }
 // Danh sách theo tháng: Admin/Quản lý xem mọi người, nhân viên xem của mình.
 if($path==='/attendance/outdoor'&&$method==='GET'){
  $month=valid_month($_GET['month']??substr(local_day($now),0,7));$staff=$a->user['role']==='employee';if($a->user['role']==='makeup')fail('Không có quyền.',403);
  $rows=$a->all("SELECT o.id,o.user_id,u.name,o.booking_id,o.shoot_day,o.in_time,o.out_time,o.in_lat,o.in_lng,o.in_accuracy,o.in_distance,o.out_lat,o.out_lng,o.out_distance,(o.in_photo IS NOT NULL) has_in,(o.out_photo IS NOT NULL) has_out,b.minutes,b.customer_name,b.package_label FROM {{outdoor_checkins}} o JOIN {{users}} u ON u.id=o.user_id LEFT JOIN {{shoot_bookings}} b ON b.id=o.booking_id WHERE o.status='active' AND o.shoot_day>=? AND o.shoot_day<=?".($staff?' AND o.user_id=?':'').' ORDER BY o.in_time DESC',[$month.'-01',$month.'-31',...($staff?[(int)$a->user['id']]:[])]);
  return [200,['month'=>$month,'rows'=>$rows,'can_delete'=>!$staff,'closed'=>(bool)$a->closure($month)]];
 }
 // Xóa lượt chấm nhầm: Admin/Quản lý, tháng chưa chốt, xóa mềm.
 if(preg_match('~^/attendance/outdoor/(\d+)/delete$~D',$path,$m)&&$method==='POST'){
  if(!in_array($a->user['role'],['admin','manager'],true))fail('Chỉ Admin hoặc Quản lý được xóa.',403);
  $row=$a->one("SELECT * FROM {{outdoor_checkins}} WHERE id=? AND status='active'",[(int)$m[1]]);if(!$row)fail('Không tìm thấy lượt chấm.',404);
  if($a->closure(substr($row['shoot_day'],0,7)))fail('Tháng đã chốt lương, không xóa được.',409);
  $note=input_text($b['note']??'','Lý do',0,500);$a->run("UPDATE {{outdoor_checkins}} SET status='deleted',deleted_by=?,deleted_at=?,delete_note=? WHERE id=?",[$a->user['id'],$now,$note,$row['id']]);
  $a->audit((int)$row['user_id'],'delete_outdoor:'.$row['shoot_day'].':'.$row['id']);return [200,['ok'=>true]];
 }
 return null;
}
// Khoảng có mặt từ chấm công ngoại cảnh: [vào, ra]; chưa chấm ra thì tính tới lúc khách chụp xong (không quá hiện tại).
function outdoor_presence(App $a,array $users,string $from,string $to,int $now): array {
 if(!$users)return [];$out=[];
 foreach($a->all("SELECT o.user_id,o.in_time,o.out_time,b.shoot_day,b.minutes,b.package_label,b.note FROM {{outdoor_checkins}} o LEFT JOIN {{shoot_bookings}} b ON b.id=o.booking_id WHERE o.status='active' AND o.user_id IN (".implode(',',array_fill(0,count($users),'?')).') AND o.shoot_day>=? AND o.shoot_day<=?',[...$users,gmdate('Y-m-d',strtotime($from.'T00:00:00Z')-86400),$to]) as $r){
  $end=$r['out_time']!==null?(int)$r['out_time']:max((int)$r['in_time'],min($now,$r['shoot_day']?outdoor_span($r)[1]:(int)$r['in_time']));
  $out[(int)$r['user_id']][]=[(int)$r['in_time'],$end,'outdoor',null,null];}
 return $out;
}
// Cron: báo Admin/Quản lý mỗi lượt chấm vào / ra ngoại cảnh (kèm ảnh, vị trí). Chỉ xét lượt trong 6 tiếng gần nhất; đánh dấu trước khi gửi để không lặp.
function outdoor_telegram_tick(App $a,?int $clock=null,?Telegram $tg=null): void {
 if(!class_exists('Telegram'))return;$tg??=new Telegram($a);if(!$tg->configured())return;$now=$clock??now_ms();
 $managers=$a->all("SELECT u.id,l.chat_id FROM {{users}} u JOIN {{telegram_links}} l ON l.user_id=u.id WHERE u.role IN ('admin','manager') AND u.archived=0 AND u.status!='inactive' ORDER BY u.id");
 foreach($a->all("SELECT o.*,u.name,b.minutes,b.customer_name,b.package_label,b.note FROM {{outdoor_checkins}} o JOIN {{users}} u ON u.id=o.user_id LEFT JOIN {{shoot_bookings}} b ON b.id=o.booking_id WHERE o.status='active' AND ((o.notified_in=0 AND o.in_time>?) OR (o.notified_out=0 AND o.out_time IS NOT NULL AND o.out_time>?)) ORDER BY o.id LIMIT 10",[$now-6*3600000,$now-6*3600000]) as $o){
  $side=!$o['notified_in']?'in':'out';$a->run('UPDATE {{outdoor_checkins}} SET notified_'.$side.'=1 WHERE id=?',[$o['id']]);if(!$managers)continue;
  $lat=$o[$side.'_lat'];$lng=$o[$side.'_lng'];$dist=$o[$side.'_distance'];
  $text="📍 Anh Gấu Studio · Ngoại cảnh\n".$o['name'].($side==='in'?' chấm vào':' chấm ra').' lúc '.late_hm((int)$o[$side.'_time']).' · '.late_day_label($o['shoot_day'])
   ."\nLịch ".($o['minutes']!==null?booking_line($o):'(đã xóa)')
   .($dist!==null?"\nCách studio ".($dist>=1000?number_format($dist/1000,1,',','.').' km':$dist.' m'):'')
   .($lat!==null?"\nVị trí: https://maps.google.com/?q=".$lat.','.$lng:'')
   ."\nChỉ ghi có mặt để tính Ngoại cảnh + hoa hồng khách, không tính công ca.";
  foreach($managers as $m){if((int)$m['id']===(int)$o['user_id'])continue;
   try{$jpeg=$a->scalar('SELECT '.$side.'_photo FROM {{outdoor_checkins}} WHERE id=?',[$o['id']]);if(!$jpeg||!$tg->photo($m['chat_id'],$jpeg,$text))$tg->call('sendMessage',['chat_id'=>$m['chat_id'],'text'=>$text,'disable_web_page_preview'=>true]);}
   catch(Throwable $x){$a->meta('telegram_error',$x->getMessage());}}
 }
}

// ===== Báo ca ngoại cảnh cho từng nhân viên (yêu cầu 24/12/2026: có ca ngoại cảnh thì không được nghỉ ngày đó) =====
// Nhắn riêng mọi Nhân viên đang làm, 3 lần: (1) lúc có ca mới (thêm lịch, sửa thành ngoại cảnh, dời ngày), (2) trước 1 ngày lúc outdoor_notice_at,
// (3) sau khi tự chấm ra của ngày hôm trước. Ca đã báo mà hủy / xóa / dời ngày / không còn là ngoại cảnh thì báo lại (chủ dự án chốt 24/12/2026). Mỗi lần một tin (telegram_deliveries kind 'outd', day = ngày chụp). Lịch có sẵn lúc cài bản không báo lại lần (1).
function outdoor_notice_tick(App $a,?int $clock=null,?Telegram $tg=null): void {
 if(!class_exists('Telegram')||rule_setting('outdoor_notice')!==1)return;$tg??=new Telegram($a);if(!$tg->configured())return;
 $now=$clock??now_ms();$today=local_day($now);$min=intdiv($now-day_time($today),60000);$next=fn(string $d)=>date('Y-m-d',strtotime($d.'T00:00:00Z')+86400);
 $by=[];$live=[];foreach($a->all("SELECT id,shoot_day,minutes,customer_name,package_label,note,sheet_fields_json FROM {{shoot_bookings}} WHERE status='active' AND shoot_day>=? ORDER BY shoot_day,minutes,id",[$today]) as $r)
  if(booking_is_outdoor($r)){$live[$r['shoot_day']][]=$r;if($r['shoot_day']>$today||(int)$r['minutes']>$min)$by[$r['shoot_day']][]=$r;}
 $people=$a->all("SELECT u.id,l.chat_id FROM {{users}} u LEFT JOIN {{telegram_links}} l ON l.user_id=u.id WHERE u.role='employee' AND u.archived=0 AND u.status!='inactive' ORDER BY u.id");
 $slot=fn(array $r)=>'new_'.substr(sha1($r['id']),0,24);$mark=fn(int $u,string $d,string $s,string $state)=>(bool)$a->run("INSERT IGNORE INTO {{telegram_deliveries}}(user_id,day,shift,kind,state,attempted_at) VALUES(?,?,?,'outd',?,?)",[$u,$d,$s,$state,$now])->rowCount();
 if(!$a->meta('outdoor_notice_from')){foreach($people as $p)foreach($by as $d=>$rows)foreach($rows as $r)$mark((int)$p['id'],$d,$slot($r),'skipped');$a->meta('outdoor_notice_from',(string)$now);}
 // Ca đã báo mà không còn: gỡ dấu (để có lại thì báo lại) và nhắn từng người. Dòng Sheet vừa mất mã chờ 5 phút, tránh báo nhầm lúc đang cắt dán.
 $on=[];foreach($live as $d=>$rows)foreach($rows as $r)$on[$d.'|'.$slot($r)]=true;$gone=[];
 foreach($a->all("SELECT user_id,day,shift,state FROM {{telegram_deliveries}} WHERE kind='outd' AND day>=? AND shift LIKE 'new\\_%' ORDER BY day,user_id",[$today]) as $m)if(!isset($on[$m['day'].'|'.$m['shift']]))$gone[$m['day'].'|'.$m['shift']][(int)$m['user_id']]=$m['state'];
 $chat=array_column($people,'chat_id','id');$off=[];
 foreach($gone as $k=>$users){[$d,$s]=explode('|',$k);$r=$a->one("SELECT * FROM {{shoot_bookings}} WHERE CONCAT('new_',LEFT(SHA1(id),24))=?",[$s]);
  if($r&&$r['status']==='missing'&&(int)$r['updated_at']>$now-300000)continue;$a->run("DELETE FROM {{telegram_deliveries}} WHERE kind='outd' AND day=? AND shift=?",[$d,$s]);
  // Dòng cũ bị thay bằng dòng mới cùng ngày, cùng giờ: vẫn là ca đó, không báo hủy.
  if($r&&array_filter($live[$d]??[],fn($x)=>(int)$x['minutes']===(int)$r['minutes']&&$x['customer_name']===$r['customer_name']))continue;
  $why=!$r||$r['status']!=='active'?'đã hủy':($r['shoot_day']!==$d?'dời sang '.late_day_label($r['shoot_day']):'không còn là ngoại cảnh');
  foreach($users as $u=>$state)if($state!=='failed'&&!empty($chat[$u]))$off[$u][$d][]='• '.($r?booking_line($r):'Ca ngoại cảnh').': '.$why;}
 foreach($off as $u=>$days){$text="🔄 Anh Gấu Studio · Ca ngoại cảnh thay đổi";
  foreach($days as $d=>$lines)$text.="\n".late_day_label($d).":\n".implode("\n",$lines)."\n".(isset($live[$d])?'Ngày này vẫn còn ca ngoại cảnh khác, vẫn không được nghỉ.':(empty_shift_weekend($d)?'Thứ 7, Chủ nhật vẫn đi làm như thường.':'Ngày này không còn bắt buộc đi làm vì ngoại cảnh, theo ca bạn đã đăng ký.'));
  try{$tg->call('sendMessage',['chat_id'=>$chat[$u],'text'=>$text,'disable_web_page_preview'=>true]+$tg->button('Mở Lịch chụp',$a->config['app_url'].'/#bookings'));}catch(Throwable $x){$a->meta('telegram_error',$x->getMessage());}}
 if(!$by)return;
 $list=fn(array $days)=>implode("\n",array_map(fn($d)=>late_day_label($d).":\n".implode("\n",array_map(fn($r)=>'• '.booking_line($r),$days[$d])),array_keys($days)));
 $send=function(array $p,string $text,array $keys)use($a,$tg,$now){$state='sent';$error=null;
  try{$tg->call('sendMessage',['chat_id'=>$p['chat_id'],'text'=>$text,'disable_web_page_preview'=>true]+$tg->button('Mở Lịch chụp',$a->config['app_url'].'/#bookings'));}
  catch(Throwable $x){$state='failed';$error=mb_substr($x->getMessage(),0,500);$a->meta('telegram_error',$x->getMessage());}
  foreach($keys as [$d,$s])$a->run("UPDATE {{telegram_deliveries}} SET state=?,sent_at=?,error=? WHERE user_id=? AND day=? AND shift=? AND kind='outd'",[$state,$state==='sent'?$now:null,$error,$p['id'],$d,$s]);};
 $rule="\nCó ca ngoại cảnh thì không được nghỉ ngày đó. Mọi người sắp xếp đi làm.";$sent=0;
 foreach($people as $p){if(!$p['chat_id'])continue;if($sent>=25)return;$uid=(int)$p['id'];
  // (1) Ca mới: gộp các ca vừa thêm vào một tin.
  $new=[];$keys=[];foreach($by as $d=>$rows)foreach($rows as $r)if($mark($uid,$d,$slot($r),'pending')){$new[$d][]=$r;$keys[]=[$d,$slot($r)];}
  if($new){$send($p,"📍 Anh Gấu Studio · Có ca ngoại cảnh\n".$list($new).$rule,$keys);$sent++;}
  // (2) Trước 1 ngày. Vừa báo ca mới của ngày mai xong thì tính là đã nhắc.
  $d=$next($today);
  if(isset($by[$d])&&$min>=rule_setting('outdoor_notice_at')&&$mark($uid,$d,'before',isset($new[$d])?'skipped':'pending')&&!isset($new[$d])){$send($p,"⏰ Anh Gấu Studio · Ngày mai có ca ngoại cảnh\n".$list([$d=>$by[$d]]).$rule,[[$d,'before']]);$sent++;}
  // (3) Sau khi tự chấm ra: xét lượt mới nhất trong 3 tiếng (đã vào OT hay ca sau thì chờ lượt ra cuối; OT ra sau 0 giờ vẫn tính ngày làm của lượt đó).
  $last=$a->one('SELECT type,time,source,work_date FROM {{events}} WHERE user_id=? AND time<=? ORDER BY time DESC,id DESC LIMIT 1',[$uid,$now]);
  if(!$last||$last['type']!=='out'||$last['source']!=='self'||(int)$last['time']<$now-3*3600000||!$last['work_date'])continue;
  $d=$next($last['work_date']);if(!isset($by[$d])||!$mark($uid,$d,'checkout','pending'))continue;
  $send($p,"👋 Anh Gấu Studio · Nhớ ca ngoại cảnh ".($d===$today?'hôm nay':'ngày mai')."\n".$list([$d=>$by[$d]]).$rule,[[$d,'checkout']]);$sent++;
 }
}

// ===== Tự đóng OT quên kết thúc (chủ dự án yêu cầu 22/12/2026: nhân viên hay quên kết thúc OT, sáng hôm sau không chấm công được) =====
// OT tính tới khi hết khách: mốc = lúc khách cuối cùng của studio hôm đó chụp xong (giờ + booking_length; không có khách sau giờ vào OT thì
// = giờ vào OT). Telegram nhắc nhân viên lúc mốc + ot_remind_min và trước giờ tự đóng 1 tiếng; tới mốc + ot_auto_min (mặc định 2 tiếng) mà
// chưa kết thúc thì hệ thống ghi lượt ra OT lúc mốc (source 'auto', tag "Hệ thống tự đóng"), ghi Event log Nhắc nhở 0 điểm (Quên chấm công),
// báo Telegram nhân viên + Admin/Quản lý. Admin/Quản lý sửa giờ bằng ✎ như lượt thường. Gọi ở cron, /me, /attendance, /dashboard, /overtime.
const OT_AUTO_REASON='Hệ thống tự đóng OT (nhân viên không kết thúc OT)';
const OT_AUTO_LABEL='Tự động ghi khi hệ thống tự đóng OT';
function ot_auto_plan(App $a,array $in): array {
 $day=(string)$in['work_date'];$t=(int)$in['time'];$end=$t;$last=null;
 foreach($a->all("SELECT minutes,package_label,note,customer_name FROM {{shoot_bookings}} WHERE shoot_day=? AND status='active' ORDER BY minutes",[$day]) as $r){$to=day_time($day)+((int)$r['minutes']+booking_length($r['package_label'],$r['note']))*60000;if($to>$end){$end=$to;$last=$r;}}
 $month=substr($day,0,7);$close=$end+rule_setting('ot_auto_min',$month)*60000;$r1=$end+rule_setting('ot_remind_min',$month)*60000;$remind=[$r1];if($close-3600000>$r1+600000)$remind[]=$close-3600000;
 return ['base'=>$end,'close_at'=>$close,'remind'=>$remind,'last'=>$last];
}
// Lượt OT còn mở của nhân viên (7 ngày gần nhất): [[user, lượt vào], …].
// Chỉ xét lượt OT từ ngày cài bản này (meta ot_auto_from, ghi lần đầu chạy) để lúc cập nhật không tự đóng / ghi Nhắc nhở các lượt OT cũ.
function ot_auto_from(App $a): string {$v=$a->meta('ot_auto_from');if(!$v){$v=local_day(now_ms());$a->meta('ot_auto_from',$v);}return $v;}
function ot_open_entries(App $a,?int $user=null,?int $now=null): array {
 $now??=now_ms();$out=[];$from=ot_auto_from($a);
 foreach($a->all("SELECT DISTINCT e.user_id FROM {{events}} e JOIN {{users}} u ON u.id=e.user_id WHERE e.shift='ot' AND e.time>=? AND u.role='employee'".($user!==null?' AND e.user_id=?':''),$user!==null?[$now-7*86400000,$user]:[$now-7*86400000]) as $u)
  foreach(pairs($a->events((int)$u['user_id']))['pending'] as $e)if($e['shift']==='ot'&&(int)$e['time']>=$now-7*86400000&&(int)$e['time']<=$now&&(string)$e['work_date']>=$from)$out[]=[(int)$u['user_id'],$e];
 return $out;
}
function ot_auto_close(App $a,?int $user=null,?int $clock=null): int {
 $now=$clock??now_ms();$done=0;
 foreach(ot_open_entries($a,$user,$now) as [$uid,$in]){$plan=ot_auto_plan($a,$in);if($now<$plan['close_at']||$a->closure(substr((string)$in['work_date'],0,7)))continue;
  $done+=$a->tx(function()use($a,$uid,$in,$plan,$now){
   $still=array_filter(pairs($a->events($uid))['pending'],fn($e)=>(int)$e['id']===(int)$in['id']);if(!$still)return 0;
   $hm=fn($t)=>gmdate('H:i',intdiv((int)$t,1000)+25200);
   $why=OT_AUTO_REASON.': giờ ra '.$hm($plan['base']).' = '.($plan['last']?'lúc khách cuối ('.booking_line($plan['last']).') chụp xong':'giờ vào OT (không có khách sau giờ vào)').'.';
   $a->run('INSERT INTO {{events}}(user_id,type,time,distance,accuracy,shift,work_date,ot_confirmed_at,photo_jpeg,source,recorded_by,recorded_at,reason) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?)',[$uid,'out',$plan['base'],null,null,'ot',$in['work_date'],null,null,'auto',null,$now,$why]);$out=(int)$a->db->lastInsertId();
   ot_auto_log($a,$uid,$in,$plan,$out);return 1;});}
 return $done;
}
// Event log Nhắc nhở 0 điểm (chủ dự án chọn 22/12/2026), loại Quên chấm công; mỗi lượt OT một dòng (source_ref).
function ot_auto_log(App $a,int $uid,array $in,array $plan,int $out): void {
 $admin=$a->scalar("SELECT id FROM {{users}} WHERE role='admin' AND archived=0 ORDER BY id LIMIT 1");if(!$admin)return;$now=now_ms();$id=uuid_v4();$hm=fn($t)=>gmdate('H:i',intdiv((int)$t,1000)+25200);
 $text='Quên kết thúc OT: vào OT '.$hm($in['time']).' ngày '.date('d/m',strtotime((string)$in['work_date'])).', không bấm kết thúc. Hệ thống tự đóng lúc '.$hm($now).', ghi giờ ra '.$hm($plan['base']).($plan['last']?' (khách cuối chụp xong)':' (không có khách sau giờ vào OT)').'.';
 $a->run("INSERT IGNORE INTO {{event_log}}(id,user_id,event_date,category,description,source_ref,source_label,points,offense,status,created_by,created_at,updated_by,updated_at,resolution) VALUES(?,?,?,'missing_punch',?,?,?,0,0,'confirmed',?,?,?,?,'')",[$id,$uid,$in['work_date'],$text,'ot_auto:'.$in['id'],OT_AUTO_LABEL,$admin,$now,$admin,$now]);
 if($a->one('SELECT id FROM {{event_log}} WHERE id=?',[$id]))$a->run('INSERT INTO {{event_log_audit}}(event_log_id,actor_id,action,note,time) VALUES(?,?,?,?,?)',[$id,$admin,'created','Hệ thống tự ghi: quên kết thúc OT, Nhắc nhở 0 điểm.',$now]);
}
function ot_auto_text(array $in,array $plan,string $name,bool $self,string $kind): string {
 $hm=fn($t)=>gmdate('H:i',intdiv((int)$t,1000)+25200);$who=$self?'Bạn':$name;$last=$plan['last']?'Khách cuối ('.booking_line($plan['last']).') chụp xong lúc '.$hm($plan['base']).'.':'Không có khách sau giờ vào OT.';
 if($kind==='remind')return implode("\n",['⏰ Anh Gấu Studio · Nhớ kết thúc OT','Bạn đang mở OT từ '.$hm($in['time']).'. '.$last,'Hết việc thì mở app bấm Kết thúc OT.','Tới '.$hm($plan['close_at']).' chưa kết thúc thì hệ thống tự đóng OT, ghi giờ ra '.$hm($plan['base']).' và ghi Nhắc nhở vào Event log.']);
 return implode("\n",['🤖 Anh Gấu Studio · Hệ thống tự đóng OT',$who.' vào OT '.$hm($in['time']).' ngày '.date('d/m',strtotime((string)$in['work_date'])).' nhưng không bấm kết thúc.',$last,'Hệ thống đã ghi giờ ra OT '.$hm($plan['base']).' (tag "Hệ thống tự đóng") và ghi Nhắc nhở 0 điểm vào Event log.',$self?'Giờ ra sai thì báo Quản lý sửa giờ.':'Giờ ra sai thì sửa ở Lịch sử chấm công / phiếu lương (✎).']);
}
// Cron mỗi phút: tự đóng OT tới giờ, nhắc nhân viên kết thúc OT, báo lượt đã tự đóng (telegram_deliveries kind otr1/otr2/otauto).
function ot_auto_telegram_tick(App $a,?int $clock=null,?Telegram $tg=null): void {
 $now=$clock??now_ms();ot_auto_close($a,null,$now);
 if(!class_exists('Telegram'))return;$tg??=new Telegram($a);if(!$tg->configured())return;
 $links=[];foreach($a->all("SELECT u.id,u.role,u.name,l.chat_id FROM {{users}} u JOIN {{telegram_links}} l ON l.user_id=u.id WHERE u.archived=0 AND u.status!='inactive' ORDER BY u.id") as $r)$links[(int)$r['id']]=$r;if(!$links)return;
 $send=function(int $to,string $day,string $slot,string $kind,string $text,bool $self)use($a,$tg,$links,$now){if(!isset($links[$to]))return;
  if(!$a->run("INSERT IGNORE INTO {{telegram_deliveries}}(user_id,day,shift,kind,state,attempted_at) VALUES(?,?,?,?,'pending',?)",[$to,$day,$slot,$kind,$now])->rowCount())return;
  try{$tg->call('sendMessage',['chat_id'=>$links[$to]['chat_id'],'text'=>$text,'disable_web_page_preview'=>true]+$tg->button($self?'Mở chấm công':'Mở Theo dõi OT',$a->config['app_url'].'/#attendance'));$a->run("UPDATE {{telegram_deliveries}} SET state='sent',sent_at=?,error=NULL WHERE user_id=? AND day=? AND shift=? AND kind=?",[$now,$to,$day,$slot,$kind]);}
  catch(Throwable $e){$a->run("UPDATE {{telegram_deliveries}} SET state='failed',error=? WHERE user_id=? AND day=? AND shift=? AND kind=?",[mb_substr($e->getMessage(),0,500),$to,$day,$slot,$kind]);$a->meta('telegram_error',$e->getMessage());}};
 foreach(ot_open_entries($a,null,$now) as [$uid,$in]){$plan=ot_auto_plan($a,$in);if($now>=$plan['close_at'])continue;
  foreach($plan['remind'] as $i=>$at)if($now>=$at&&$now-$at<3600000)$send($uid,(string)$in['work_date'],'ot_'.$in['id'],'otr'.($i+1),ot_auto_text($in,$plan,'',true,'remind'),true);}
 foreach($a->all("SELECT e.id,e.user_id,e.time,e.work_date,e.recorded_at,u.name FROM {{events}} e JOIN {{users}} u ON u.id=e.user_id WHERE e.shift='ot' AND e.type='out' AND e.source='auto' AND e.recorded_at>=?",[$now-86400000]) as $o){
  $in=$a->one("SELECT id,time,work_date FROM {{events}} WHERE user_id=? AND shift='ot' AND type='in' AND work_date=? AND time<=? ORDER BY time DESC,id DESC LIMIT 1",[$o['user_id'],$o['work_date'],$o['time']]);if(!$in)continue;
  $plan=ot_auto_plan($a,$in);$plan['base']=(int)$o['time'];$uid=(int)$o['user_id'];
  $send($uid,(string)$o['work_date'],'ot_'.$o['id'],'otauto',ot_auto_text($in,$plan,$o['name'],true,'closed'),true);
  foreach($links as $id=>$m)if($id!==$uid&&in_array($m['role'],['admin','manager'],true))$send($id,(string)$o['work_date'],'ot_'.$o['id'],'otauto',ot_auto_text($in,$plan,$o['name'],false,'closed'),false);}
}

// ===== Bỏ hoa hồng từng khách / Off ngang / Tới trễ (chủ dự án yêu cầu 24/12/2026) =====
// Nhân viên vẫn đang chấm công nhưng không chụp khách đó (đi ăn, off ngang) hoặc tới trễ thì không tính hoa hồng khách đó; công ca giữ nguyên.
// Thứ tự: tick tay của Admin/Quản lý (booking_credits: off = bỏ, on = tính) > khoảng Off ngang (credit_breaks, xét giờ khách tới) > chấm vào trễ
// từ credit_late_min phút (31) sau giờ khách, chỉ lịch từ ngày cài bản (meta credit_late_from). Khách OT / ngoại cảnh chỉ áp khi bật credit_ot / credit_outdoor.
function credit_late_from(App $a): string {$v=$a->meta('credit_late_from');if(!$v){$v=local_day(now_ms());$a->meta('credit_late_from',$v);}return $v;}
function credit_context(App $a,string $start,string $end): array {
 $marks=[];foreach($a->all('SELECT c.*,u.name by_name FROM {{booking_credits}} c JOIN {{shoot_bookings}} b ON b.id=c.booking_id LEFT JOIN {{users}} u ON u.id=c.updated_by WHERE b.shoot_day>=? AND b.shoot_day<=?',[$start,$end]) as $r)$marks[$r['booking_id']][(int)$r['user_id']]=['state'=>$r['state'],'note'=>$r['note'],'by'=>(string)$r['by_name']];
 $breaks=[];foreach($a->all('SELECT user_id,day,from_min,to_min,note FROM {{credit_breaks}} WHERE day>=? AND day<=? ORDER BY day,from_min',[$start,$end]) as $r)$breaks[(int)$r['user_id']][$r['day']][]=[(int)$r['from_min'],(int)$r['to_min'],$r['note']];
 return ['marks'=>$marks,'breaks'=>$breaks,'from'=>credit_late_from($a)];
}
// Giờ chấm vào sớm nhất trong các lượt có mặt trùng giờ chụp; null = không có mặt.
function credit_present(array $sessions,int $from,int $to): ?int {$in=null;foreach($sessions as $s)if($s[0]<$to&&$s[1]>$from)$in=$in===null?(int)$s[0]:min($in,(int)$s[0]);return $in;}
function credit_applies(array $r,bool $ot): bool {$m=substr($r['shoot_day'],0,7);return !($ot&&rule_setting('credit_ot',$m)!==1)&&!(booking_is_outdoor($r)&&rule_setting('credit_outdoor',$m)!==1);}
// null = vẫn tính hoa hồng; ngược lại ['why'=>off|break|late,'text'=>lý do].
function credit_verdict(array $c,int $user,array $r,?int $in,bool $ot=false,bool $manual=true): ?array {
 if(!credit_applies($r,$ot))return null;$min=(int)$r['minutes'];$day=$r['shoot_day'];$note=fn($n)=>$n!==''?' · '.$n:'';
 if($manual&&($m=$c['marks'][$r['id']][$user]??null))return $m['state']==='off'?['why'=>'off','text'=>'Không chụp khách này'.$note($m['note'])]:null;
 foreach($c['breaks'][$user][$day]??[] as [$f,$t,$n])if($min>=$f&&$min<$t)return ['why'=>'break','text'=>'Off ngang '.booking_hm($f).'–'.booking_hm($t).$note($n)];
 $limit=rule_setting('credit_late_min',substr($day,0,7));if($limit>0&&$in!==null&&$day>=$c['from']){$late=(int)floor(($in-day_time($day)-$min*60000)/60000);if($late>=$limit)return ['why'=>'late','text'=>'Tới trễ '.$late.' phút (chấm vào '.late_hm($in).')'];}
 return null;
}
function credit_item(array $r,array $v,int $customers): array {return ['day'=>$r['shoot_day'],'time'=>booking_hm((int)$r['minutes']),'customer_name'=>$r['customer_name'],'why'=>$v['why'],'text'=>$v['text'],'customers'=>$customers];}
// Popup lịch của Admin/Quản lý: ai đang được tính hoa hồng khách này. id lịch => [{user_id,name,counted,text,mark,ot,lock}]; lock = absent (không có mặt) | ot | outdoor (chưa bật).
function credit_people(App $a,array $rows,int $now): array {
 $today=local_day($now);$minute=intdiv($now-day_time($today),60000);
 $rows=array_values(array_filter($rows,fn($r)=>$r['status']==='active'&&$r['shoot_day']>=PROGRESS_BONUS_FROM.'-01'&&($r['shoot_day']<$today||($r['shoot_day']===$today&&(int)$r['minutes']<=$minute))));if(!$rows)return [];
 $days=array_column($rows,'shoot_day');$start=min($days);$end=max($days);$rates=booking_rates($a);$profiles=payroll_profiles($a);$people=finance_people($a);
 $present=attendance_presence($a,array_map(fn($p)=>(int)$p['id'],$people),$start,$end,$now);$c=credit_context($a,$start,$end);$staff=[];
 foreach($a->all('SELECT booking_id,user_id FROM {{booking_staff}} WHERE booking_id IN ('.implode(',',array_fill(0,count($rows),'?')).')',array_column($rows,'id')) as $s)$staff[$s['booking_id']][(int)$s['user_id']]=true;
 $out=[];foreach($rows as $r){$from=day_time($r['shoot_day'])+(int)$r['minutes']*60000;$to=$from+booking_length($r['package_label'],$r['note'])*60000;$outdoor=booking_is_outdoor($r);
  foreach($people as $p){$id=(int)$p['id'];$profile=$profiles[$id]??'photo';$ses=$present[$id]??[];$in=credit_present($ses,$from,$to);
   $ot=isset($rates[$id])&&payroll_group_has($profile,'ot')&&credit_present(array_filter($ses,fn($s)=>($s[2]??null)==='ot'),$from,$to)!==null;
   $mine=isset($staff[$r['id']][$id])&&isset($rates[$id])&&payroll_group_has($profile,'booking');
   if(!$ot&&!$mine&&!($outdoor&&$in!==null&&payroll_group_has($profile,'outdoor')))continue;
   $lock=$in===null?'absent':(credit_applies($r,$ot)?null:($outdoor&&rule_setting('credit_outdoor',substr($r['shoot_day'],0,7))!==1?'outdoor':'ot'));
   $v=$lock?null:credit_verdict($c,$id,$r,$in,$ot);$m=$lock?null:($c['marks'][$r['id']][$id]??null);$auto=$lock?null:credit_verdict($c,$id,$r,$in,$ot,false);
   $out[$r['id']][]=['user_id'=>$id,'name'=>$p['name'],'counted'=>$lock!=='absent'&&!$v,'auto'=>$lock!=='absent'&&!$auto,'text'=>$v['text']??($m&&$auto?'Quản lý vẫn tính · '.$auto['text']:''),'by'=>$m['by']??'','ot'=>$ot,'lock'=>$lock];}}
 return $out;
}
function credit_break_input(App $a,array $b): array {
 $user=$b['user_id']??null;$day=valid_day($b['day']??null);$from=$b['from']??null;$to=$b['to']??null;
 if(!is_int($user)||!in_array($user,array_map(fn($p)=>(int)$p['id'],finance_people($a)),true))fail('Chọn nhân viên.');
 if(!is_int($from)||!is_int($to)||$from<0||$to>1440||$from>=$to)fail('Giờ off không hợp lệ: giờ quay lại phải sau giờ off.');
 if($day<PROGRESS_BONUS_FROM.'-01')fail('Chỉ áp dụng từ tháng 11/2026.');if($day>local_day(now_ms()))fail('Ngày off ngang không được sau hôm nay.');
 return [$user,$day,$from,$to];
}
function credit_note(array $b): string {$n=$b['note']??'';if(!is_string($n)||text_length(trim($n))>300)fail('Lý do tối đa 300 ký tự.');return trim($n);}
// Ghi tick / bỏ tick người chụp một khách ($want: user_id => bool), cả nhóm Team cùng giờ; trả số người đổi.
function credit_mark(App $a,array $row,array $want,string $note,int $now): int {
  $id=$row['id'];$people=array_column(credit_people($a,[$row],$now)[$id]??[],null,'user_id');$ids=[$id];
  if(booking_package_price($row['package_label'])===BOOKING_TEAM_PRICE)foreach($a->all("SELECT id,package_label FROM {{shoot_bookings}} WHERE status='active' AND shoot_day=? AND minutes=? AND id<>?",[$row['shoot_day'],$row['minutes'],$id]) as $r)if(booking_package_price($r['package_label'])===BOOKING_TEAM_PRICE)$ids[]=$r['id'];
  return $a->tx(function()use($a,$want,$people,$ids,$note,$now){$n=0;
   foreach($want as $uid=>$on){$p=$people[(int)$uid]??null;if(!is_bool($on)||!$p)fail('Nhân viên không thuộc lịch này.');if($p['counted']===$on)continue;
    if($p['lock']==='absent')fail($p['name'].' không có chấm công trong giờ chụp. Chấm hộ hoặc sửa giờ trước.',409);if($p['lock'])fail(($p['lock']==='ot'?'Khách OT':'Lịch ngoại cảnh').' chưa bật bỏ hoa hồng ở Cài đặt quy định.',409);
    foreach($ids as $bid){
     if($p['auto']===$on)$a->run('DELETE FROM {{booking_credits}} WHERE booking_id=? AND user_id=?',[$bid,(int)$uid]);
     else $a->run('INSERT INTO {{booking_credits}}(booking_id,user_id,state,note,updated_by,updated_at) VALUES(?,?,?,?,?,?) ON DUPLICATE KEY UPDATE state=VALUES(state),note=VALUES(note),updated_by=VALUES(updated_by),updated_at=VALUES(updated_at)',[$bid,(int)$uid,$on?'on':'off',$note,$a->user['id'],$now]);
     $a->run('INSERT INTO {{booking_audit}}(booking_id,actor_id,action,before_json,after_json,time) VALUES(?,?,?,?,?,?)',[$bid,$a->user['id'],'credit',json_encode(['user_id'=>(int)$uid,'counted'=>!$on],JSON_THROW_ON_ERROR),json_encode(['user_id'=>(int)$uid,'counted'=>$on,'note'=>$note],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),$now]);}
    $n++;}
   return $n;});
}
// Off ngang theo ca (chủ dự án yêu cầu 24/12/2026, thay ô giờ off / quay lại): khách của ca hôm đó theo từng nhân viên, tick khách không chụp.
// Khách chụp trúng lượt OT xếp vào OT. Nhóm Team cùng giờ một dòng.
function credit_day_rows(App $a,int $user,string $day,int $now): array {
 $rows=$a->all("SELECT * FROM {{shoot_bookings}} WHERE status='active' AND shoot_day=? ORDER BY minutes,id",[$day]);$people=credit_people($a,$rows,$now);$out=[];$team=[];
 foreach($rows as $r)foreach($people[$r['id']]??[] as $p)if($p['user_id']===$user){$min=(int)$r['minutes'];
  if(booking_package_price((string)$r['package_label'])===BOOKING_TEAM_PRICE){if(isset($team[$min]))continue;$team[$min]=true;}
  $out[$r['id']]=['id'=>$r['id'],'time'=>booking_hm($min),'customer_name'=>$r['customer_name'],'package_label'=>$r['package_label'],'shift'=>$p['ot']||$min>=1140?'ot':($min<840?'day_first':'day_second'),'counted'=>$p['counted'],'lock'=>$p['lock'],'text'=>$p['text']];}
 return $out;
}
function credit_routes(App $a,string $path,array $b,string $method): ?array {
 if(!in_array($path,['/bookings/credit','/bookings/breaks','/bookings/breaks/preview','/bookings/breaks/delete','/bookings/breaks/day','/bookings/breaks/shift'],true))return null;
 $a->requireManager();$now=now_ms();
 // Tick / bỏ tick người chụp một khách. Trùng kết quả tự tính thì xóa dấu tay. Team: áp cho cả nhóm cùng giờ (số khách nằm ở một dòng).
 if($path==='/bookings/credit'&&$method==='POST'){
  $id=entry_uuid($b['id']??null);$row=$a->one("SELECT * FROM {{shoot_bookings}} WHERE id=? AND status='active'",[$id]);if(!$row)fail('Không tìm thấy lịch.',404);
  if($a->closure(substr($row['shoot_day'],0,7)))fail('Tháng này đã chốt lương, không sửa hoa hồng được.',409);
  $want=$b['users']??null;if(!is_array($want)||!$want)fail('Chưa chọn nhân viên.');$changed=credit_mark($a,$row,$want,credit_note($b),$now);
  return [200,['ok'=>true,'changed'=>$changed,'credits'=>credit_people($a,[$row],$now)[$id]??[]]];
 }
 if($path==='/bookings/breaks'&&$method==='GET'){$month=valid_month($_GET['month']??substr(local_day($now),0,7));
  return [200,['month'=>$month,'closed'=>(bool)$a->closure($month),'people'=>array_map(fn($p)=>['id'=>(int)$p['id'],'name'=>$p['name']],finance_people($a)),'rows'=>$a->all('SELECT b.id,b.user_id,u.name,b.day,b.from_min,b.to_min,b.note,c.name by_name FROM {{credit_breaks}} b JOIN {{users}} u ON u.id=b.user_id LEFT JOIN {{users}} c ON c.id=b.created_by WHERE b.day>=? AND b.day<=? ORDER BY b.day DESC,b.from_min DESC',[$month.'-01',$month.'-31']),'marks'=>$a->all("SELECT m.user_id,u.name,b.shoot_day day,b.minutes,MAX(b.customer_name) customer_name FROM {{booking_credits}} m JOIN {{shoot_bookings}} b ON b.id=m.booking_id AND b.status='active' JOIN {{users}} u ON u.id=m.user_id WHERE m.state='off' AND b.shoot_day>=? AND b.shoot_day<=? GROUP BY m.user_id,u.name,b.shoot_day,b.minutes,IF(b.package_label LIKE '%349%','',b.id) ORDER BY b.shoot_day DESC,m.user_id,b.minutes",[$month.'-01',$month.'-31'])]];}
 if($path==='/bookings/breaks/day'&&$method==='GET'){[$user,$day]=credit_break_input($a,['user_id'=>(int)($_GET['user']??0),'day'=>$_GET['day']??null,'from'=>0,'to'=>1]);
  return [200,['closed'=>(bool)$a->closure(substr($day,0,7)),'cuts'=>array_column($a->all('SELECT shift FROM {{shift_cuts}} WHERE user_id=? AND day=?',[$user,$day]),'shift'),'rows'=>array_values(credit_day_rows($a,$user,$day,$now))]];}
 if($path==='/bookings/breaks/shift'&&$method==='POST'){[$user,$day]=credit_break_input($a,array_intersect_key($b,['user_id'=>1,'day'=>1])+['from'=>0,'to'=>1]);$shift=$b['shift']??null;
  $names=['day_first'=>'Ca 1','day_second'=>'Ca 2','ot'=>'OT'];if(!is_string($shift)||!isset($names[$shift]))fail('Chọn ca.');$off=$b['off']??[];$cut=$b['cut']??null;if(!is_array($off)||($cut!==null&&!is_bool($cut)))fail('Dữ liệu không hợp lệ.');if(!$off&&$cut===null)fail('Chưa chọn khách nào.');
  if($a->closure(substr($day,0,7)))fail('Tháng này đã chốt lương, không ghi off ngang được.',409);$note=credit_note($b);
  $n=$a->tx(function()use($a,$user,$day,$shift,$names,$off,$cut,$note,$now){$rows=credit_day_rows($a,$user,$day,$now);$n=0;
   foreach($off as $id=>$x){if(!is_bool($x)||($rows[$id]['shift']??'')!==$shift)fail('Lịch vừa thay đổi. Mở lại rồi chọn lại.',409);
    $n+=credit_mark($a,$a->one("SELECT * FROM {{shoot_bookings}} WHERE id=? AND status='active'",[$id]),[(string)$user=>!$x],$x?mb_substr('Off ngang '.$names[$shift].($note!==''?' · '.$note:''),0,300):$note,$now);}
   if($cut!==null)shift_cut_set($a,$user,$day,$shift,$cut,$note);return $n;});
  return [200,['ok'=>true,'changed'=>$n]];}
 // Khách bị ảnh hưởng trong khoảng off (khách OT / ngoại cảnh chưa bật thì không).
 if($path==='/bookings/breaks/preview'&&$method==='POST'){[$user,$day,$from,$to]=credit_break_input($a,$b);
  $rows=$a->all("SELECT * FROM {{shoot_bookings}} WHERE status='active' AND shoot_day=? AND minutes>=? AND minutes<? ORDER BY minutes,id",[$day,$from,$to]);$people=credit_people($a,$rows,$now);$out=[];
  foreach($rows as $r)foreach($people[$r['id']]??[] as $p)if($p['user_id']===$user&&$p['lock']!=='absent')$out[]=['time'=>booking_hm((int)$r['minutes']),'customer_name'=>$r['customer_name'],'lock'=>$p['lock'],'counted'=>$p['counted']];
  return [200,['rows'=>$out]];}
 if($path==='/bookings/breaks'&&$method==='POST'){[$user,$day,$from,$to]=credit_break_input($a,$b);$note=credit_note($b);$cut=($b['cut']??false)===true;
  if($a->closure(substr($day,0,7)))fail('Tháng này đã chốt lương, không ghi off ngang được.',409);
  $a->tx(function()use($a,$user,$day,$from,$to,$note,$now,$cut){
   if($a->one('SELECT id FROM {{credit_breaks}} WHERE user_id=? AND day=? AND from_min<? AND to_min>?',[$user,$day,$to,$from]))fail('Đã có khoảng off ngang trùng giờ này.',409);
   $a->run('INSERT INTO {{credit_breaks}}(user_id,day,from_min,to_min,note,created_by,created_at) VALUES(?,?,?,?,?,?,?)',[$user,$day,$from,$to,$note,$a->user['id'],$now]);$a->audit($user,'credit_break:'.$day.' '.booking_hm($from).'-'.booking_hm($to));
   // Kèm không tính công ca: ca theo giờ bắt đầu off.
   if($cut){if($from<540||$from>=1140)fail('Giờ off không nằm trong Ca 1 / Ca 2, bỏ tick Không tính công.');shift_cut_set($a,$user,$day,$from<840?'day_first':'day_second',true,$note);}});
  return [200,['ok'=>true]];}
 if($path==='/bookings/breaks/delete'&&$method==='POST'){$r=is_int($b['id']??null)?$a->one('SELECT * FROM {{credit_breaks}} WHERE id=?',[$b['id']]):null;if(!$r)fail('Không tìm thấy khoảng off ngang.',404);
  if($a->closure(substr($r['day'],0,7)))fail('Tháng này đã chốt lương.',409);
  $a->tx(function()use($a,$r){$a->run('DELETE FROM {{credit_breaks}} WHERE id=?',[$r['id']]);$a->audit((int)$r['user_id'],'credit_break_del:'.$r['day'].' '.booking_hm((int)$r['from_min']).'-'.booking_hm((int)$r['to_min']));});
  return [200,['ok'=>true,'cut'=>(bool)$a->one('SELECT 1 FROM {{shift_cuts}} WHERE user_id=? AND day=? AND shift=?',[$r['user_id'],$r['day'],(int)$r['from_min']<840?'day_first':'day_second'])]];}
 return null;
}
