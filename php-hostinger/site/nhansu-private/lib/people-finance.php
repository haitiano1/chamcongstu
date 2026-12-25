<?php
declare(strict_types=1);

const LOG_CATEGORIES=['missing_punch','late','early_out','absence','customer','task','other'];
// Điểm KPI theo số lần mắc cùng một lỗi trong tháng: lần 1 Lỗi 20, lần 2 Cảnh cáo 100, lần 3 trở đi Kỷ luật 300.
// Luật nặng có điểm riêng từ kpi_fixed_min (Cài đặt quy định) trở lên luôn trừ đúng điểm đó. Đi muộn DM-01 do hệ thống tự tính (late_points).
// Mức 0 Nhắc nhở (chủ dự án yêu cầu 09/12/2026): chọn tay trên web, không trừ điểm, không tính vào số lần mắc lỗi trong tháng.
const LOG_TIER_POINTS=[0=>0,1=>20,2=>100,3=>300];
const LOG_TIER_NAMES=[0=>'Nhắc nhở',1=>'Lỗi',2=>'Cảnh cáo',3=>'Kỷ luật'];
const LOG_FIXED_POINTS=100;
function input_text(mixed $value,string $label,int $min=0,int $max=1000): string {
 if(!is_string($value)||!preg_match('//u',$value))fail($label.' không hợp lệ.');
 $value=trim($value);$length=text_length($value);
 if($length<$min||$length>$max)fail($label.' cần từ '.$min.'–'.$max.' ký tự.');
 return $value;
}
function entry_uuid(mixed $id): string {
 if(!is_string($id)||!preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{12}$/iD',$id))fail('Mã yêu cầu không hợp lệ.');
 return strtolower($id);
}
function finance_range(): array {
 $month=valid_month($_GET['month']??substr(local_day(now_ms()),0,7));
 $start=$month.'-01';$end=date('Y-m-t',strtotime($start));
 if(!empty($_GET['date']))$start=$end=valid_day($_GET['date']);
 return [$start,$end];
}
// Điểm KPI: mỗi nhân viên có 2000 điểm mỗi tháng, trừ theo Event log đã xác nhận/đã xử lý trong tháng.
// Lọc tháng giống hệt trang Event log để hai nơi cùng một con số.
// Tiền: 1 điểm bị trừ = 1.000đ, trừ vào Tổng thưởng (hiện là hoa hồng mỗi khách hệ thống tính), tối đa bằng Tổng thưởng,
// không trừ vào lương theo công. Lương cuối = lương theo công + Tổng thưởng − trừ KPI.
const KPI_MONTHLY_POINTS=2000;
const KPI_POINT_VND=1000;
function kpi_month_deductions(App $a,string $month): array {
 $start=valid_month($month).'-01';$end=date('Y-m-t',strtotime($start));
 $rows=$a->all("SELECT r.user_id,COALESCE(SUM(-r.points),0) deducted FROM {{event_log}} r WHERE r.user_id IS NOT NULL AND r.status IN ('confirmed','resolved') AND ((r.date_precision='day' AND r.event_date>=? AND r.event_date<=?) OR (r.date_precision='day_range' AND r.event_date<=? AND r.end_date>=?) OR (r.date_precision IN ('month','range') AND r.event_date<=? AND (CASE WHEN r.end_month='' THEN r.event_date ELSE r.end_month END)>=?)) GROUP BY r.user_id",[$start,$end,$end,$start,$month,$month]);
 $out=[];foreach($rows as $r)$out[(int)$r['user_id']]=(int)$r['deducted'];return $out;
}
// Thưởng tiến độ (chủ dự án chốt 29/10/2026), áp dụng từ tháng 11/2026:
// - Chuyên cần: Nhân viên đi làm đủ 28 ngày/tháng (tháng 2: 26) được cộng 500.000đ vào thưởng.
// - Hoa hồng lịch khách: mỗi khách đã chụp (thợ chính hoặc phụ) = mức của người đó × hệ số gói.
const PROGRESS_BONUS_FROM='2026-11';
const ATTENDANCE_BONUS_VND=500000;
// Team 349 tính như 399 (mỗi dòng/người), Couple 999 ×2 (chủ dự án chốt 29/10/2026). Body 999 cùng giá nên cũng ×2.
const BOOKING_RATE_SEED=[['huy',17500],['cuong',15000]];
// Hoa hồng khách OT (chủ dự án yêu cầu 08/11/2026, từ tháng 11/2026 thay cho đơn giá × lượt OT): lịch có giờ chụp trùng một lượt OT
// của người đó (09/11/2026: không bắt lịch bắt đầu từ 19:00, khách 18:30 chụp lúc đã vào OT cũng tính) thì 1 lịch = 1 khách
// (không nhân hệ số gói) × mức hoa hồng × 2. Huy 17.500, Cường 15.000, Tín 10.000.
// Tín (Trực Fanpage) chỉ có hoa hồng khách OT, không có hoa hồng khách ca thường. Lịch OT không tính thêm vào hoa hồng thường.
const BOOKING_OT_FACTOR=2;const BOOKING_RATE_SEED_OT=[['tin',10000]];
// Số suất hoa hồng theo gói (Cài đặt quy định unit_*); gói không có trong danh sách: 0 (báo gói chưa có mức).
function booking_package_units(?int $price,string $month): int {if($price===null)return 0;foreach(booking_packages() as $p)if($p['price']===$price)return rule_setting('unit_'.$price,$month);return 0;}
function attendance_target(string $month): int {return rule_setting(substr($month,5,2)==='02'?'attendance_days_feb':'attendance_days',$month);}
// "399", "1.499", "1499k", "1.499.000", "Gói 699 + ..." → 399 / 1499 / 699; chỉ ghi chữ "Couple" hoặc "Body" → 999, "Team" → 349.
// Lịch Team (chủ dự án yêu cầu 03/11/2026): chụp xong thợ nhập số khách, bảng booking_team_counts, chỉ lưu trên web.
// Từ 04/12/2026 chủ dự án chốt Team luôn 349k/người (bỏ nhập theo từng gói): chỉ một số người, lưu price=349; dữ liệu cũ theo gói
// khác cộng lại thành số người, mỗi người 1 suất. Lịch Team đã nhập thì cả nhóm Team cùng ngày, cùng giờ tính theo số đã nhập
// (các dòng Team khác cùng giờ trên Sheet không đếm thêm); chưa nhập thì mỗi dòng Team vẫn là 1 khách như trước.
function booking_team_counts(App $a,array $ids): array {
 $ids=array_values(array_unique($ids));if(!$ids)return [];$out=[];
 foreach($a->all('SELECT booking_id,price,count FROM {{booking_team_counts}} WHERE count>0 AND booking_id IN ('.implode(',',array_fill(0,count($ids),'?')).') ORDER BY price',$ids) as $r)$out[$r['booking_id']][(int)$r['price']]=(int)$r['count'];
 return $out;
}
// Tổng tiền Team nhập tay (chủ dự án yêu cầu 16/12/2026: team chụp đơn giản 7 người chỉ thu 1tr2, không set cứng số người × giá).
// id => số tiền; không có dòng là tính theo số người × Giá Team. Chỉ ảnh hưởng tiền (Thu chi, tin tiền mặt), không đổi số khách / hoa hồng.
function booking_team_amounts(App $a,array $ids): array {
 $ids=array_values(array_unique($ids));if(!$ids)return [];$out=[];
 foreach($a->all('SELECT booking_id,MAX(amount) amount FROM {{booking_team_counts}} WHERE count>0 AND amount IS NOT NULL AND booking_id IN ('.implode(',',array_fill(0,count($ids),'?')).') GROUP BY booking_id',$ids) as $r)$out[$r['booking_id']]=(int)$r['amount'];
 return $out;
}
// Số khách và số suất hoa hồng của từng lịch (id => customers, units, unpriced). Dùng chung cho phiếu lương và thống kê Lịch chụp.
function booking_customer_items(App $a,array $rows): array {
 $team=[];foreach($rows as $r)if(booking_package_price($r['package_label'])===BOOKING_TEAM_PRICE)$team[$r['id']]=$r['shoot_day'].'|'.$r['minutes'];
 $counts=booking_team_counts($a,array_keys($team));$entered=[];foreach($counts as $id=>$c)$entered[$team[$id]]=true;$out=[];
 foreach($rows as $r){$id=$r['id'];if(isset($out[$id]))continue;
  if(isset($counts[$id])){$n=array_sum($counts[$id]);$out[$id]=['customers'=>$n,'units'=>$n,'unpriced'=>false,'team'=>$counts[$id]];continue;}
  if(isset($team[$id])&&isset($entered[$team[$id]])){$out[$id]=['customers'=>0,'units'=>0,'unpriced'=>false,'team'=>null];continue;}
  $units=booking_package_units(booking_package_price($r['package_label']),substr($r['shoot_day'],0,7));$out[$id]=['customers'=>1,'units'=>$units,'unpriced'=>!$units,'team'=>null];}
 return $out;
}
function booking_package_price(string $label): ?int {
 if(!preg_match('/\d{1,3}(?:[.,]\d{3})+|\d+/',$label,$m)){$text=mb_strtolower($label,'UTF-8');return str_contains($text,'couple')||str_contains($text,'body')?999:(str_contains($text,'team')?349:null);}
 $n=(int)preg_replace('/\D/','',$m[0]);return $n>=10000?intdiv($n,1000):$n;
}
function booking_rates_seed(App $a): void {
 if(!$a->meta('booking_rate_ot_seeded')){$a->meta('booking_rate_ot_seeded','1');booking_rates_seed_list($a,BOOKING_RATE_SEED_OT);}
 if($a->meta('booking_rates_seeded'))return;$a->meta('booking_rates_seeded','1');booking_rates_seed_list($a,BOOKING_RATE_SEED);
}
function booking_rates_seed_list(App $a,array $seed): void {
 $admin=$a->scalar("SELECT id FROM {{users}} WHERE role='admin' AND archived=0 ORDER BY id LIMIT 1");if(!$admin||!function_exists('task_fold'))return;
 $people=$a->all("SELECT id,name FROM {{users}} WHERE archived=0 AND status!='inactive'");
 foreach($seed as [$key,$rate]){
  // Chỉ gán khi tên gọi khớp đúng một người; trùng hoặc không có thì Admin tự nhập trong hồ sơ nhân viên.
  $hits=array_values(array_filter($people,fn($p)=>(explode(' ',task_fold($p['name']))[substr_count(task_fold($p['name']),' ')]??'')===$key));
  if(count($hits)===1)$a->run('INSERT IGNORE INTO {{booking_rates}} VALUES(?,?,?,?)',[$hits[0]['id'],$rate,$admin,now_ms()]);
 }
}
function booking_rate_save(App $a,int $user,int $rate): void {
 $old=(int)($a->scalar('SELECT rate FROM {{booking_rates}} WHERE user_id=?',[$user])?:0);if($old===$rate)return;
 $a->run('INSERT INTO {{booking_rates}} VALUES(?,?,?,?) ON DUPLICATE KEY UPDATE rate=VALUES(rate),updated_by=VALUES(updated_by),updated_at=VALUES(updated_at)',[$user,$rate,$a->user['id'],now_ms()]);$a->audit($user,'booking_rate');
}
function booking_rates(App $a): array {
 booking_rates_seed($a);$out=[];foreach($a->all('SELECT user_id,rate FROM {{booking_rates}} WHERE rate>0') as $r)$out[(int)$r['user_id']]=(int)$r['rate'];return $out;
}
// Khoảng thời gian có mặt theo chấm công của từng người: [giờ chấm vào, giờ chấm ra] thật, không cắt theo khung ca.
// Ca quên chấm ra coi như có mặt tới hạn checkout (14:30 / 19:30); OT đang mở tính tới hiện tại.
function attendance_presence(App $a,array $users,string $from,string $to,int $now): array {
 if(!$users)return [];$by=[];$out=[];
 foreach($a->all('SELECT id,user_id,type,time,shift,work_date FROM {{events}} WHERE user_id IN ('.implode(',',array_fill(0,count($users),'?')).') AND time>=? AND time<?',[...$users,day_time($from)-86400000,day_time($to)+2*86400000]) as $e)$by[(int)$e['user_id']][]=['id'=>(int)$e['id'],'time'=>(int)$e['time']]+$e;
 // Chấm công ngoại cảnh (outdoor_checkins) cũng là có mặt trong giờ chụp, không phải OT.
 if(function_exists('outdoor_presence'))foreach(outdoor_presence($a,$users,$from,$to,$now) as $id=>$list)foreach($list as $s)$out[$id][]=$s;
 foreach($by as $id=>$events){$p=pairs($events);
  foreach($p['pairs'] as $s)$out[$id][]=[(int)$s['entry']['time'],(int)$s['exit']['time'],$s['entry']['shift']??null,(int)$s['entry']['id'],(int)$s['exit']['id']];
  foreach($p['pending'] as $e){$w=$e['shift']==='ot'?null:bounds($e['work_date']??local_day($e['time']),$e['shift']??null);$out[$id][]=[$e['time'],$w?max($e['time'],$w['end']+checkout_grace_ms(substr((string)($e['work_date']??local_day($e['time'])),0,7))):($e['shift']==='ot'?$now:$e['time']),$e['shift']??null,(int)$e['id'],null];}
 }
 return $out;
}
// Khách đã chụp trong tháng (lịch đang hoạt động, đã qua giờ chụp) của người có mức hoa hồng.
// Chỉ tính khi thợ có mặt trong giờ chụp: chấm vào trước khi khách chụp xong và chưa chấm ra trước giờ khách tới. Đã chấm ra
// (VD làm cả ngày, về 17h thì khách 18h, 19h) hoặc không chấm công hôm đó thì khách không tính, đếm vào 'absent' (chủ dự án chốt 31/10/2026).
function booking_month_commissions(App $a,string $month,int $now): array {
 $rates=booking_rates($a);if(!$rates)return [];
 $start=valid_month($month).'-01';$end=date('Y-m-t',strtotime($start));$today=local_day($now);$minute=intdiv($now-day_time($today),60000);$out=[];$rows=[];
 foreach($a->all("SELECT DISTINCT s.user_id,b.id,b.shoot_day,b.minutes,b.package_label,b.note,b.customer_name,b.sheet_fields_json FROM {{shoot_bookings}} b JOIN {{booking_staff}} s ON s.booking_id=b.id WHERE b.status='active' AND b.shoot_day>=? AND b.shoot_day<=? ORDER BY b.shoot_day,b.minutes,b.id",[$start,$end]) as $r)
  if(isset($rates[(int)$r['user_id']])&&!($r['shoot_day']>$today||($r['shoot_day']===$today&&(int)$r['minutes']>$minute)))$rows[]=$r;
 $present=attendance_presence($a,array_values(array_unique(array_map(fn($r)=>(int)$r['user_id'],$rows))),$start,$end,$now);
 $credit=credit_context($a,$start,$end);$ot=booking_month_ot($a,$rates,$start,$end,$now,$credit);
 foreach($rates as $id=>$rate)$out[$id]=['customers'=>0,'units'=>0,'unpriced'=>0,'unpriced_list'=>[],'absent'=>0,'excluded'=>[],'rate'=>$rate,'ot'=>$ot[$id]];
 $items=booking_customer_items($a,$rows);
 foreach($rows as $r){$id=(int)$r['user_id'];if(isset($ot[$id]['ids'][$r['id']]))continue;
  $from=day_time($r['shoot_day'])+(int)$r['minutes']*60000;$to=$from+booking_length($r['package_label'],$r['note'])*60000;
  $it=$items[$r['id']];if(!$it['customers'])continue;
  $in=credit_present($present[$id]??[],$from,$to);
  if($in===null){$out[$id]['absent']+=$it['customers'];continue;}
  if($v=credit_verdict($credit,$id,$r,$in)){$out[$id]['excluded'][]=credit_item($r,$v,$it['customers']);continue;}
  $out[$id]['customers']+=$it['customers'];$out[$id]['units']+=$it['units'];if($it['unpriced']){$out[$id]['unpriced']++;
   // Ghi rõ lịch nào chưa có mức (chủ dự án hỏi 02/11/2026): ô Gói trống (khách tới mới chọn) hoặc gói không thuộc 349/399/699/999/1499/2999.
   $out[$id]['unpriced_list'][]=['day'=>$r['shoot_day'],'time'=>booking_hm((int)$r['minutes']),'customer_name'=>$r['customer_name'],'package_label'=>$r['package_label']];}
 }
 return $out;
}
// Các khoản thưởng tháng Admin/Quản lý nhập trong phiếu lương (chủ dự án yêu cầu 31/10/2026; sau này nối thêm từ Google Sheet, cột source).
// ot_rate là đơn giá mỗi lượt OT: thưởng OT = số lượt OT hoàn tất × đơn giá. Các khoản còn lại là số tiền.
// Khoản tự tính, khóa không sửa tay từ PROGRESS_BONUS_FROM (chủ dự án chốt 02/11/2026, "để nó set cứng"): Tiền khách Tips (Tip tháng chia đều),
// Ngoại cảnh (150k/lịch có chấm công), Ca làm không có khách (số ca × lương 1/2 ngày), Trực Fanpage (2.000.000đ/tháng).
const PAYROLL_AUTO_KINDS=['tips','outdoor','no_customer','fanpage'];
// Full khách ngày tự tính từ tháng FULL_DAY_FROM (12/2026, bookings.php); tháng trước vẫn nhập tay.
function payroll_auto_kinds(string $month): array {return $month<PROGRESS_BONUS_FROM?[]:($month<FULL_DAY_FROM?PAYROLL_AUTO_KINDS:[...PAYROLL_AUTO_KINDS,'full_day']);}
const PAYROLL_AUTO_WHY=['full_day'=>'tự tính từ số khách mỗi ngày ở Lịch chụp','tips'=>'tự chia từ Tip của lịch khách','outdoor'=>'tự tính từ lịch ngoại cảnh có chấm công','no_customer'=>'tự tính: số ca × lương 1/2 ngày','fanpage'=>'cố định 2.000.000đ/tháng'];
// Nhóm thưởng (chủ dự án chốt 02/11/2026): Thợ chụp (Huy, Cường) có mọi khoản thưởng; Trực Fanpage (Tín) chỉ có Chuyên cần,
// Ca làm không có khách, Tiền khách Tips (Tip chia 3), Ăn uống 300.000đ (thêm 03/11/2026) và Thưởng trực Fanpage 2.000.000đ (không Ngoại cảnh, Chỉnh ảnh, OT, hoa hồng khách…).
// Chọn trong hồ sơ nhân viên (bảng payroll_profiles, mặc định Thợ chụp); lần đầu tự đặt Tín là Trực Fanpage.
const FANPAGE_BONUS_VND=2000000;
// Khoản thưởng (PAYROLL_BONUS_KINDS, trừ đơn giá OT) của nhóm; nhóm sửa ở Cài đặt quy định (payroll_groups() trong rules.php, Đợt 4).
function profile_kinds(string $profile): array {$k=payroll_group_kinds($profile);return array_values(array_filter(array_keys(array_slice(PAYROLL_BONUS_KINDS,1,null,true)),fn($x)=>in_array($x,$k,true)));}
function payroll_profiles_seed(App $a): void {
 if(!function_exists('task_fold')||$a->meta('payroll_profiles_seeded'))return;$a->meta('payroll_profiles_seeded','1');
 $admin=$a->scalar("SELECT id FROM {{users}} WHERE role='admin' AND archived=0 ORDER BY id LIMIT 1");if(!$admin)return;
 $hits=array_values(array_filter(finance_people($a),fn($p)=>(explode(' ',task_fold($p['name']))[substr_count(task_fold($p['name']),' ')]??'')==='tin'));
 if(count($hits)===1)$a->run("INSERT IGNORE INTO {{payroll_profiles}} VALUES(?,'fanpage',?,?)",[$hits[0]['id'],$admin,now_ms()]);
}
function payroll_profiles(App $a): array {payroll_profiles_seed($a);$out=[];foreach($a->all('SELECT user_id,profile FROM {{payroll_profiles}}') as $r)$out[(int)$r['user_id']]=$r['profile'];return $out;}
function payroll_profile(App $a,int $user): string {return payroll_profiles($a)[$user]??'photo';}
function payroll_profile_save(App $a,int $user,string $profile): void {
 $old=(string)($a->scalar('SELECT profile FROM {{payroll_profiles}} WHERE user_id=?',[$user])?:'photo');if($old===$profile)return;
 $a->run('INSERT INTO {{payroll_profiles}} VALUES(?,?,?,?) ON DUPLICATE KEY UPDATE profile=VALUES(profile),updated_by=VALUES(updated_by),updated_at=VALUES(updated_at)',[$user,$profile,$a->user['id'],now_ms()]);$a->audit($user,'bonus_profile:'.$old.'>'.$profile);
}
// Chỉnh ảnh (chủ dự án yêu cầu 02/11/2026): cuối tháng nhập số ảnh đã chỉnh trên phiếu lương, tự nhân 2.000đ/ảnh thành khoản Chỉnh ảnh.
// Số ảnh lưu ở payroll_bonuses kind retouch_count (là số ảnh, không phải tiền, như ot_rate là đơn giá).
const RETOUCH_PHOTO_VND=2000;
const PAYROLL_COUNT_KINDS=['retouch_count'=>'Số ảnh chỉnh'];
// Ăn uống (chủ dự án yêu cầu 02/11/2026): mặc định 300.000đ/tháng cho mỗi Nhân viên, đi ăn thì Trừ bớt (Nhập thưởng hoặc sửa trên phiếu lương).
// payroll_bonuses kind meal lưu phần cộng/trừ so với mức mặc định (có thể âm); tổng nhân viên thấy = mặc định + phần đó, không dưới 0.
const MEAL_DEFAULT_VND=300000;
function bonus_base(string $kind,string $month): int {return $kind==='meal'&&$month>=PROGRESS_BONUS_FROM?rule_setting('meal_vnd',$month):0;}
const PAYROLL_BONUS_KINDS=['ot_rate'=>'Đơn giá OT','tips'=>'Tiền khách Tips','praise'=>'Nóng / Khen','referral'=>'Giới thiệu khách','outdoor'=>'Ngoại cảnh','full_day'=>'Full khách ngày','retouch'=>'Chỉnh ảnh','no_customer'=>'Ca làm không có khách','meal'=>'Ăn uống','fanpage'=>'Trực Fanpage'];
function payroll_bonuses(App $a,string $month): array {
 $out=[];foreach($a->all('SELECT b.user_id,b.kind,b.amount,b.updated_at,u.name FROM {{payroll_bonuses}} b LEFT JOIN {{users}} u ON u.id=b.updated_by WHERE b.month=?',[$month]) as $r){
  $id=(int)$r['user_id'];if(!isset(PAYROLL_BONUS_KINDS[$r['kind']])&&!isset(PAYROLL_COUNT_KINDS[$r['kind']]))continue;$out[$id]['items'][$r['kind']]=(int)$r['amount'];
  if((int)$r['updated_at']>($out[$id]['at']??0))$out[$id]=['at'=>(int)$r['updated_at'],'by'=>(string)$r['name']]+$out[$id];}
 return $out;
}
// Quyền Nhập thưởng (chủ dự án yêu cầu 02/11/2026): Admin, Quản lý luôn có; Nhân viên cần Admin tick "Nhập thưởng" (payroll_bonus_editors)
// trong hồ sơ, VD Tín nhập thưởng cho nhân viên mỗi ngày. Nhân viên được cấp quyền không tự nhập thưởng cho chính mình.
function bonus_can_enter(App $a): bool {
 if(in_array($a->user['role'],['admin','manager'],true))return true;
 return $a->user['role']==='employee'&&(bool)$a->one('SELECT user_id FROM {{payroll_bonus_editors}} WHERE user_id=?',[$a->user['id']]);
}
function bonus_target(App $a,mixed $id): int {
 if(!is_int($id)||!$a->one("SELECT id FROM {{users}} WHERE id=? AND role='employee' AND archived=0 AND status!='inactive'",[$id]))fail('Nhân viên không tồn tại hoặc đã nghỉ.');
 if($a->user['role']==='employee'&&$id===(int)$a->user['id'])fail('Không tự nhập thưởng cho chính mình. Quản lý hoặc Admin nhập khoản này.',403);
 return $id;
}
// Mỗi lần thay đổi thưởng lưu một dòng payroll_bonus_entries (cộng thêm theo ngày, hoặc chênh lệch khi sửa tổng trên phiếu lương)
// để nhân viên xem được lịch sử trong Phiếu thưởng.
function bonus_entry_add(App $a,string $id,string $month,string $day,int $user,string $kind,int $amount,string $note): void {
 $a->run('INSERT INTO {{payroll_bonus_entries}}(id,month,day,user_id,kind,amount,note,created_by,created_at) VALUES(?,?,?,?,?,?,?,?,?)',[$id,$month,$day,$user,$kind,$amount,$note,$a->user['id'],now_ms()]);
}
function bonus_set(App $a,string $month,int $user,string $kind,int $amount): void {
 if($amount)$a->run("INSERT INTO {{payroll_bonuses}} VALUES(?,?,?,?,'web',?,?) ON DUPLICATE KEY UPDATE amount=VALUES(amount),source='web',updated_by=VALUES(updated_by),updated_at=VALUES(updated_at)",[$month,$user,$kind,$amount,$a->user['id'],now_ms()]);
 else $a->run('DELETE FROM {{payroll_bonuses}} WHERE month=? AND user_id=? AND kind=?',[$month,$user,$kind]);
}
// Nhân viên tự ghi thưởng (chủ dự án yêu cầu 24/12/2026: gửi yêu cầu rồi duyệt quá phiền): mỗi lần một dòng ngày + số tiền + lý do, cộng ngay, không duyệt;
// cuối tháng Admin/Quản lý rà từng dòng, sai thì xóa. Xóa là trừ lại khỏi tổng tháng, dòng vẫn còn trong lịch sử (gạch ngang, ai xóa).
// Full khách ngày bỏ khỏi tự ghi từ 25/12/2026 vì đã tự tính; dòng đã ghi trước đó vẫn còn trong lịch sử.
const BONUS_SELF_KINDS=['praise','referral'];
// Bật / tắt ở Cài đặt quy định → Nhân viên tự ghi thưởng (chủ dự án yêu cầu 24/12/2026: linh hoạt, không viết cứng), meta 'bonus_self':
// {on, items:[{key,label,hidden,off:[user_id bị tắt]}]}. Mặc định bật, 3 khoản, mọi nhân viên.
function bonus_self_config(App $a): array {
 $items=array_map(fn($k)=>['key'=>$k,'label'=>PAYROLL_BONUS_KINDS[$k],'hidden'=>false,'off'=>[]],BONUS_SELF_KINDS);$s=json_decode((string)$a->meta('bonus_self'),true);
 if(is_array($s)&&is_array($s['items']??null)&&$s['items'])$items=array_map(fn($x)=>['key'=>(string)$x['key'],'label'=>(string)$x['label'],'hidden'=>!empty($x['hidden']),'off'=>array_map('intval',$x['off']??[])],array_values(array_filter($s['items'],fn($x)=>($x['key']??'')!=='full_day')));
 return ['on'=>!is_array($s)||!empty($s['on']),'items'=>$items];
}
function bonus_self_kinds(App $a,int $user): array {
 $c=bonus_self_config($a);$out=[];if($c['on'])foreach($c['items'] as $i)if(!$i['hidden']&&!in_array($user,$i['off'],true))$out[$i['key']]=$i['label'];return $out;
}
// Các dòng tự ghi còn hiệu lực trong tháng: ['kind'=>user => khoản => dòng] hiện dưới khoản của nhóm; ['own'=>user => dòng riêng trên phiếu, cộng vào Tổng thưởng].
function bonus_self_month(App $a,string $month): array {
 $out=['kind'=>[],'own'=>[]];$labels=array_column(bonus_self_config($a)['items'],'label','key');
 foreach($a->all('SELECT e.user_id,e.kind,e.day,e.amount,e.note,e.created_at,s.own FROM {{payroll_bonus_entries}} e JOIN {{bonus_self_lines}} s ON s.entry_id=e.id WHERE e.month=? AND s.deleted_at IS NULL ORDER BY e.day,e.created_at',[$month]) as $r){
  $u=(int)$r['user_id'];$k=$r['kind'];$line=['day'=>$r['day'],'amount'=>(int)$r['amount'],'note'=>$r['note']];
  if(!(int)$r['own']){$out['kind'][$u][$k][]=$line;continue;}
  $out['own'][$u][$k]??=['id'=>'self-'.$k,'name'=>$labels[$k]??PAYROLL_BONUS_KINDS[$k]??$k,'amount'=>0,'note'=>'','by'=>'','at'=>0,'self'=>true,'lines'=>[]];$out['own'][$u][$k]['amount']+=$line['amount'];$out['own'][$u][$k]['at']=(int)$r['created_at'];$out['own'][$u][$k]['lines'][]=$line;}
 return $out;
}
function bonus_self_routes(App $a,string $path,array $b,string $method): ?array {
 if($method!=='POST')return null;$me=(int)$a->user['id'];
 if($path==='/payroll/bonuses/self'){
  if($a->user['role']!=='employee')fail('Chỉ nhân viên tự ghi thưởng của mình.',403);
  $id=entry_uuid($b['id']??null);if($a->one('SELECT id FROM {{payroll_bonus_entries}} WHERE id=?',[$id]))return [200,['ok'=>true,'already_saved'=>true]];
  $day=valid_day($b['day']??null);if($day>local_day(now_ms())||$day<'2026-01-01')fail('Ngày thưởng phải từ hôm nay trở về trước.');$month=substr($day,0,7);
  if(!bonus_self_config($a)['on'])fail('Mục tự ghi thưởng đang tắt. Báo Quản lý nhập giúp.',403);
  if($a->closure($month))fail('Tháng này đã chốt lương, không ghi thêm thưởng được.',409);
  $kinds=bonus_self_kinds($a,$me);$kind=$b['kind']??'';if(!is_string($kind)||!isset($kinds[$kind]))fail('Khoản này đang tắt với bạn. Bấm ↻ để tải lại, hoặc báo Quản lý.');
  $own=!in_array($kind,BONUS_SELF_KINDS,true)||($month>=PROGRESS_BONUS_FROM&&!in_array($kind,profile_kinds(payroll_profile($a,$me)),true));
  $max=rule_setting('bonus_self_max',$month);$amount=$b['amount']??null;if(!is_int($amount)||$amount<1000||$amount>$max)fail('Số tiền mỗi dòng từ 1.000đ đến '.number_format($max,0,',','.').'đ. Khoản lớn hơn báo Quản lý nhập.');
  $note=input_text($b['note']??'','Lý do',2,300);
  $total=$a->tx(function()use($a,$id,$month,$day,$me,$kind,$amount,$note,$own){
   if($own){bonus_entry_add($a,$id,$month,$day,$me,$kind,$amount,$note);$a->run('INSERT INTO {{bonus_self_lines}}(entry_id,own) VALUES(?,1)',[$id]);$a->audit($me,'bonus_self:'.$month.':'.$kind.':+'.$amount);return $amount;}
   $old=(int)($a->scalar('SELECT amount FROM {{payroll_bonuses}} WHERE month=? AND user_id=? AND kind=? FOR UPDATE',[$month,$me,$kind])?:0);$new=$old+$amount;
   if($new>100000000)fail('Tổng '.PAYROLL_BONUS_KINDS[$kind].' trong tháng không quá 100.000.000đ.');
   bonus_set($a,$month,$me,$kind,$new);bonus_entry_add($a,$id,$month,$day,$me,$kind,$amount,$note);$a->run('INSERT INTO {{bonus_self_lines}}(entry_id) VALUES(?)',[$id]);
   $a->audit($me,'bonus_self:'.$month.':'.$kind.':'.$old.'>'.$new);return $new;});
  return [201,['ok'=>true,'total'=>$total]];
 }
 // Xóa một dòng tự ghi: nhân viên xóa dòng của mình, Admin/Quản lý xóa mọi dòng.
 if($path==='/payroll/bonuses/self/delete'){
  $id=entry_uuid($b['id']??null);$row=$a->one('SELECT e.*,s.own,s.deleted_at FROM {{payroll_bonus_entries}} e JOIN {{bonus_self_lines}} s ON s.entry_id=e.id WHERE e.id=?',[$id]);
  $manager=in_array($a->user['role'],['admin','manager'],true);if(!$row||(!$manager&&(int)$row['user_id']!==$me))fail('Không tìm thấy dòng thưởng.',404);if($row['deleted_at']!==null)fail('Dòng này đã xóa rồi.',409);
  if($a->closure($row['month']))fail('Tháng này đã chốt lương, không xóa được.',409);$note=input_text($b['note']??'','Lý do',0,300);
  $a->tx(function()use($a,$row,$id,$note,$me){$user=(int)$row['user_id'];
   if(!$a->run('UPDATE {{bonus_self_lines}} SET deleted_by=?,deleted_at=?,delete_note=? WHERE entry_id=? AND deleted_at IS NULL',[$me,now_ms(),$note,$id])->rowCount())fail('Dòng này đã xóa rồi.',409);
   if((int)$row['own']){$a->audit($user,'bonus_self_del:'.$row['month'].':'.$row['kind'].':-'.$row['amount']);return;}
   $old=(int)($a->scalar('SELECT amount FROM {{payroll_bonuses}} WHERE month=? AND user_id=? AND kind=? FOR UPDATE',[$row['month'],$user,$row['kind']])?:0);$new=max(0,$old-(int)$row['amount']);
   bonus_set($a,$row['month'],$user,$row['kind'],$new);$a->audit($user,'bonus_self_del:'.$row['month'].':'.$row['kind'].':'.$old.'>'.$new);});
  return [200,['ok'=>true]];
 }
 return null;
}
// Chúc mừng nhận thưởng trên Telegram (chủ dự án yêu cầu 24/12/2026): Nhập thưởng có ô 🎉, lời chúc sửa được; đã chọn box chat nhóm
// thì gửi vào nhóm, chưa có thì nhắn riêng từng người được thưởng. Chỉ khi Cộng thêm. cheer = {icon,wish,show_amount}.
const BONUS_CHEER_ICONS=['🎉','🌟','🤝','🔥','🍜','🎄','🧧','🎂','🌷','🥮','💝','🎃','🏮'];
function bonus_cheer_queue(App $a,array $b,string $id,array $users): void {
 $c=$b['cheer']??null;if($c===null||($b['amount']??0)<=0||!function_exists('tg_group_queue'))return;
 if(!is_array($c)||!is_bool($c['show_amount']??null)||!in_array($c['icon']??null,BONUS_CHEER_ICONS,true))fail('Lời chúc mừng không hợp lệ.');
 $wish=input_text($c['wish']??'','Lời chúc',0,500);
 if(!$a->run('INSERT IGNORE INTO {{bonus_cheers}}(id,users_json,kind,amount,show_amount,day,note,icon,wish,created_by,created_at) VALUES(?,?,?,?,?,?,?,?,?,?,?)',[$id,json_encode(['users'=>$users,'name'=>$b['kind']==='custom'?$b['kind_name']:''],JSON_UNESCAPED_UNICODE),$b['kind'],$b['amount'],(int)$c['show_amount'],$b['day'],input_text($b['note']??'','Ghi chú',0,300),$c['icon'],$wish,$a->user['id'],now_ms()])->rowCount())return;
 if(tg_group_chat($a))tg_group_queue($a,'cheer',$id);else foreach($users as $u)tg_dm_queue($a,'cheerdm',$id.':'.$u);
}
function bonus_cheer_text(App $a,string $ref): ?array {
 [$id,$only]=explode(':',$ref)+[1=>null];$c=$a->one('SELECT c.*,u.name by_name FROM {{bonus_cheers}} c LEFT JOIN {{users}} u ON u.id=c.created_by WHERE c.id=?',[$id]);if(!$c)return null;
 $to=json_decode($c['users_json'],true);$to=array_is_list($to)?['users'=>$to,'name'=>'']:$to;$users=$only!==null?[(int)$only]:$to['users'];$names=[];foreach($users as $u)if($n=$a->scalar('SELECT name FROM {{users}} WHERE id=? AND archived=0',[$u])){$w=preg_split('/\s+/u',trim($n));$names[]=end($w);}
 if(!$names)return null;$h=fn($x)=>htmlspecialchars((string)$x,ENT_NOQUOTES|ENT_SUBSTITUTE,'UTF-8');$i=$c['icon'];
 $text=$i.' <b>CHÚC MỪNG '.$h(mb_strtoupper(implode(', ',$names),'UTF-8')).'!</b> '.$i."\n\n🎁 ".$h($to['name']!==''?$to['name']:(PAYROLL_BONUS_KINDS[$c['kind']]??'Thưởng')).((int)$c['show_amount']?': <b>+'.number_format((int)$c['amount'],0,',','.').'đ</b>'.(count($names)>1?' mỗi người':''):'')
  .($c['note']!==''?"\n📌 ".$h($c['note']):'').($c['wish']!==''?"\n\n<i>".$h($c['wish']).'</i>':'')."\n\n✍️ Nhập bởi ".$h($c['by_name']).' · '.implode('/',array_reverse(explode('-',$c['day'])));
 return [$text,'🎁 Xem phiếu thưởng','/#payroll',$only===null?null:(int)$only,'HTML'];
}
// Nhập thưởng cho Tất cả (chủ dự án yêu cầu 24/12/2026): mỗi người cùng số tiền, một người lỗi thì không ghi ai.
// Khoản mà nhóm thưởng của người đó không có (VD Nóng / Khen của nhóm Trực Fanpage) thì ghi thành khoản riêng cùng tên ở payroll_custom_bonuses.
// Khoản tự nhập tên (chủ dự án yêu cầu 24/12/2026, không set cứng danh sách khoản): kind 'custom' + kind_name, cộng dồn theo tên trong tháng.
// Gõ trùng tên khoản có sẵn (VD "ăn uống") thì tính vào khoản đó.
function bonus_custom_kind(array $b): array {
 if(($b['kind']??'')!=='custom')return $b;
 $name=preg_replace('/\s+/u',' ',input_text($b['kind_name']??'','Tên khoản thưởng',2,60));$b['kind_name']=$name;
 foreach(PAYROLL_BONUS_KINDS as $k=>$l)if(mb_strtolower($l,'UTF-8')===mb_strtolower($name,'UTF-8'))$b['kind']=$k;
 return $b;
}
// Tên khoản tự nhập đã dùng từ tháng trước-trước tới nay, mới nhất trước.
function bonus_custom_names(App $a): array {
 $out=[];$known=array_map(fn($l)=>mb_strtolower($l,'UTF-8'),PAYROLL_BONUS_KINDS);
 foreach($a->all('SELECT name FROM {{payroll_custom_bonuses}} WHERE month>=? ORDER BY updated_at DESC LIMIT 200',[date('Y-m',strtotime(substr(local_day(now_ms()),0,7).'-01 -2 months'))]) as $r){$k=mb_strtolower($r['name'],'UTF-8');if(!in_array($k,$known,true)&&text_length($r['name'])<=60)$out[$k]??=$r['name'];}
 return array_slice(array_values($out),0,12);
}
function bonus_add_all(App $a,array $b): array {
 $b=bonus_custom_kind($b);
 $items=$b['items']??null;if(!is_array($items)||!array_is_list($items)||!$items||count($items)>50)fail('Chọn nhân viên nhận thưởng.');
 $users=[];foreach($items as $i){if(!is_array($i)||!is_int($i['user_id']??null)||isset($users[$i['user_id']]))fail('Danh sách nhân viên không hợp lệ.');$users[$i['user_id']]=entry_uuid($i['id']??null);}
 $src=$b;unset($b['items'],$b['cheer']);
 return $a->tx(function()use($a,$b,$users,$src){
  foreach($users as $user=>$id){
   $one=['id'=>$id,'user_id'=>$user]+$b;
   try{bonus_target($a,$user);if(bonus_kind_own($a,$b,$user))bonus_add_own($a,$one);else payroll_bonus_routes($a,'/payroll/bonuses/add',$one,'POST');}
   catch(HttpError $e){$name=(string)$a->scalar('SELECT name FROM {{users}} WHERE id=?',[$user]);fail(($name!==''?$name.': ':'').$e->getMessage().' Chưa ghi cho ai.',$e->status);}
  }
  bonus_cheer_queue($a,$src,reset($users),array_keys($users));
  return [201,['ok'=>true,'count'=>count($users)]];
 });
}
function bonus_kind_own(App $a,array $b,int $user): bool {
 $kind=$b['kind']??'';if($kind==='custom')return true;if(!is_string($kind)||!isset(PAYROLL_BONUS_KINDS[$kind])||$kind==='ot_rate'||$kind==='retouch'||in_array($kind,PAYROLL_AUTO_KINDS,true))return false;
 $month=substr(valid_day($b['day']??null),0,7);if(in_array($kind,payroll_auto_kinds($month),true))return false;
 return $month>=PROGRESS_BONUS_FROM&&!in_array($kind,profile_kinds(payroll_profile($a,$user)),true);
}
function bonus_add_own(App $a,array $b): void {
 $user=$b['user_id'];if($a->one('SELECT id FROM {{payroll_bonus_entries}} WHERE id=?',[$b['id']]))return;
 $day=valid_day($b['day']??null);if($day>local_day(now_ms())||$day<'2026-01-01')fail('Ngày thưởng phải từ hôm nay trở về trước.');$month=substr($day,0,7);
 if($a->closure($month))fail('Tháng này đã chốt lương. Admin cần mở lại trước khi nhập thưởng.',409);
 $amount=$b['amount']??null;if(!is_int($amount)||$amount===0||abs($amount)>100000000)fail('Số tiền cần khác 0 và không quá 100.000.000đ.');
 $note=input_text($b['note']??'','Ghi chú',0,300);$name=$b['kind']==='custom'?$b['kind_name']:PAYROLL_BONUS_KINDS[$b['kind']];$now=now_ms();$by=$a->user['id'];
 $old=null;foreach($a->all('SELECT id,name,amount FROM {{payroll_custom_bonuses}} WHERE month=? AND user_id=? ORDER BY created_at FOR UPDATE',[$month,$user]) as $x)if(mb_strtolower($x['name'],'UTF-8')===mb_strtolower($name,'UTF-8')){$old=$x;break;}$had=(int)($old['amount']??0);$new=$had+$amount;
 if($new<0)fail($name.' tháng này mới có '.number_format($had,0,',','.').'đ, không trừ bớt quá số đó.');
 if($new>100000000)fail('Tổng '.$name.' trong tháng không quá 100.000.000đ.');
 if(!$old)$a->run('INSERT INTO {{payroll_custom_bonuses}}(id,month,user_id,name,amount,note,created_by,created_at,updated_by,updated_at) VALUES(?,?,?,?,?,?,?,?,?,?)',[uuid_v4(),$month,$user,$name,$new,'',$by,$now,$by,$now]);
 elseif($new===0)$a->run('DELETE FROM {{payroll_custom_bonuses}} WHERE id=?',[$old['id']]);
 else $a->run('UPDATE {{payroll_custom_bonuses}} SET amount=?,updated_by=?,updated_at=? WHERE id=?',[$new,$by,$now,$old['id']]);
 bonus_entry_add($a,$b['id'],$month,$day,$user,'custom',$amount,mb_substr($name.($note!==''?' · '.$note:''),0,300));
 $a->audit($user,'bonus_custom:'.$month.':'.$name.':'.$had.'>'.$new);
}
function payroll_bonus_routes(App $a,string $path,array $b,string $method): ?array {
 if(($r=bonus_self_routes($a,$path,$b,$method))!==null)return $r;
 if(($r=payroll_line_routes($a,$path,$b,$method))!==null)return $r;
 if($path==='/payroll/bonus-entries'&&$method==='GET'){
  $month=valid_month($_GET['month']??'');$can=bonus_can_enter($a);$me=(int)$a->user['id'];$staff=$a->user['role']==='employee';
  $where='e.month=?';$params=[$month];if(!$can){$where.=' AND e.user_id=?';$params[]=$me;}
  $entries=$a->all('SELECT e.id,e.day,e.user_id,e.kind,e.amount,e.note,e.created_at,u.name,c.name created_by_name,(s.entry_id IS NOT NULL) self,s.deleted_at,s.delete_note,x.name deleted_by_name FROM {{payroll_bonus_entries}} e JOIN {{users}} u ON u.id=e.user_id LEFT JOIN {{users}} c ON c.id=e.created_by LEFT JOIN {{bonus_self_lines}} s ON s.entry_id=e.id LEFT JOIN {{users}} x ON x.id=s.deleted_by WHERE '.$where.' ORDER BY e.day DESC,e.created_at DESC LIMIT 1000',$params);
  $labels=array_column(bonus_self_config($a)['items'],'label','key');foreach($entries as &$e)if((int)$e['self'])$e['label']=$labels[$e['kind']]??PAYROLL_BONUS_KINDS[$e['kind']]??$e['kind'];unset($e);
  $mine=$staff?bonus_self_kinds($a,$me):[];$self=$mine?['kinds'=>(object)$mine,'max'=>rule_setting('bonus_self_max',$month)]:null;
  $people=[];
  if($can){$totals=payroll_bonuses($a,$month);$custom=payroll_custom($a,$month);
   $tips=$month>=PROGRESS_BONUS_FROM?tip_month($a,$month):null;$outdoor=$tips?outdoor_month($a,$month,now_ms()):[];$profiles=$tips?payroll_profiles($a):[];$auto=[...payroll_auto_kinds($month),'retouch'];
   foreach(finance_people($a) as $u){if($staff&&(int)$u['id']===$me)continue;$items=$totals[(int)$u['id']]['items']??[];unset($items['ot_rate']);
    if($tips&&($share=tip_share($a,$month,(int)$u['id'],$tips))!==null)$items['tips']=$share;
    if(isset($outdoor[(int)$u['id']]))$items['outdoor']=$outdoor[(int)$u['id']]['amount'];
    $photos=$items['retouch_count']??0;unset($items['retouch_count']);$kinds=null;
    if($tips){$items['retouch']=$photos*rule_setting('retouch_vnd',$month);$items['meal']=max(0,rule_setting('meal_vnd',$month)+($items['meal']??0));$profile=$profiles[(int)$u['id']]??'photo';$kinds=array_values(array_diff(profile_kinds($profile),$auto));
     // Khung Nhập thưởng chỉ hiện các khoản nhập tay được theo nhóm; khoản tự tính (Tips, Ngoại cảnh, Chỉnh ảnh, Ca không khách, Trực Fanpage) xem trên phiếu.
     $items=array_intersect_key($items,array_flip($kinds));}
    if($sum=array_sum(array_column($custom[(int)$u['id']]??[],'amount')))$items['custom']=$sum;
    $people[]=['id'=>(int)$u['id'],'name'=>$u['name'],'items'=>$items,'total'=>array_sum($items),'kinds'=>$kinds,'custom'=>array_map(fn($c)=>['name'=>$c['name'],'amount'=>$c['amount']],$custom[(int)$u['id']]??[])];}}
  return [200,['month'=>$month,'can_enter'=>$can,'closed'=>(bool)$a->closure($month),'kinds'=>array_diff_key(array_slice(PAYROLL_BONUS_KINDS,1,null,true),$month>=PROGRESS_BONUS_FROM?array_flip([...payroll_auto_kinds($month),'retouch']):[]),'people'=>$people,'custom_names'=>$can?bonus_custom_names($a):[],'cheer'=>$can?['group'=>function_exists('tg_group_chat')&&tg_group_chat($a)!==null,'linked'=>array_map('intval',array_column($a->all('SELECT user_id FROM {{telegram_links}}'),'user_id')),'by'=>$a->user['name']]:null,'entries'=>$entries,'me'=>$me,'self'=>$self]];
 }
 // Nhật ký Tip (chủ dự án yêu cầu 02/11/2026): bấm "Tiền khách Tips" trên phiếu lương / phiếu thưởng xem tổng Tip tháng,
 // Tip từng khách (ngày, ca, giờ) và ai nhập, lúc nào. Mọi role xem lịch khách đầy đủ nên cùng xem được nhật ký này.
 if($path==='/payroll/tips/split'&&$method==='POST')return [200,tip_split_save($a,$b)];
 if($path==='/payroll/tips'&&$method==='GET'){
  $month=valid_month($_GET['month']??'');$t=tip_month($a,$month);$edit=in_array($a->user['role'],['admin','manager'],true)&&$month>=PROGRESS_BONUS_FROM&&!$a->closure($month);$here=$edit?tip_present($a,$t,now_ms()):[];$ids=array_column($t['items'],'id');
  $log=$a->all('SELECT l.id,l.booking_id,l.shoot_day,l.minutes,l.customer_name,l.old_amount,l.amount,l.label,l.source,l.time,u.name actor_name FROM {{booking_tip_log}} l LEFT JOIN {{users}} u ON u.id=l.actor_id WHERE l.shoot_day>=? AND l.shoot_day<=? ORDER BY l.time DESC,l.id DESC LIMIT 1000',[$month.'-01',$month.'-31']);
  $last=[];$count=[];foreach($log as $l){$count[$l['booking_id']]=($count[$l['booking_id']]??0)+1;$last[$l['booking_id']]??=$l;}
  $shift=fn(int $m)=>$m<840?($m<540?'Trước Ca 1':'Ca 1'):($m<1140?'Ca 2':'OT');
  $items=array_map(fn($r)=>['id'=>$r['id'],'day'=>$r['shoot_day'],'time'=>booking_hm((int)$r['minutes']),'shift'=>$shift((int)$r['minutes']),'customer_name'=>$r['customer_name'],'package_label'=>$r['package_label'],'label'=>$r['tip_label'],'amount'=>$r['amount'],'users'=>$r['users'],'split_by'=>$r['split_by'],'present'=>$here[$r['id']]??null,
   'entered_by'=>isset($last[$r['id']])?($last[$r['id']]['source']==='sheet'&&!$last[$r['id']]['actor_name']?'Google Sheet':(string)$last[$r['id']]['actor_name']):null,'entered_at'=>isset($last[$r['id']])?(int)$last[$r['id']]['time']:null,'edits'=>$count[$r['id']]??0],$t['items']);
  $log=array_map(fn($l)=>['day'=>$l['shoot_day'],'time'=>booking_hm((int)$l['minutes']),'shift'=>$shift((int)$l['minutes']),'customer_name'=>$l['customer_name'],'old_amount'=>(int)$l['old_amount'],'amount'=>(int)$l['amount'],'source'=>$l['source'],'by'=>$l['source']==='sheet'&&!$l['actor_name']?'Google Sheet':(string)$l['actor_name'],'at'=>(int)$l['time'],'live'=>in_array($l['booking_id'],$ids,true)],$log);
  return [200,['month'=>$month,'applies'=>$month>=PROGRESS_BONUS_FROM,'total'=>$t['total'],'split'=>$t['split'],'share'=>$t['share'],'custom'=>$t['custom'],'can_edit'=>$edit,'staff'=>array_map(fn($p)=>$p+['share'=>$t['shares'][$p['id']]],$t['people']),'people'=>array_column($t['people'],'name'),'items'=>$items,'log'=>$log]];
 }
 if($path==='/payroll/bonuses/add'&&$method==='POST'){
  if(!bonus_can_enter($a))fail('Bạn chưa được Admin cấp quyền Nhập thưởng.',403);
  if(($b['kind']??'')==='custom'&&!isset($b['items']))$b['items']=[['id'=>$b['id']??null,'user_id'=>$b['user_id']??null]];
  if(isset($b['items']))return bonus_add_all($a,$b);
  $id=entry_uuid($b['id']??null);
  if($a->one('SELECT id FROM {{payroll_bonus_entries}} WHERE id=?',[$id]))return [200,['ok'=>true,'already_saved'=>true]];
  $day=valid_day($b['day']??null);if($day>local_day(now_ms())||$day<'2026-01-01')fail('Ngày thưởng phải từ hôm nay trở về trước.');$month=substr($day,0,7);
  if($a->closure($month))fail('Tháng này đã chốt lương. Admin cần mở lại trước khi nhập thưởng.',409);
  $user=bonus_target($a,$b['user_id']??null);$kind=$b['kind']??'';
  if(!is_string($kind)||$kind==='ot_rate'||!isset(PAYROLL_BONUS_KINDS[$kind]))fail('Khoản thưởng không hợp lệ.');
  if(in_array($kind,payroll_auto_kinds($month),true))fail(PAYROLL_BONUS_KINDS[$kind].' '.PAYROLL_AUTO_WHY[$kind].', không nhập tay.');
  if($month>=PROGRESS_BONUS_FROM&&!in_array($kind,profile_kinds(payroll_profile($a,$user)),true))fail(PAYROLL_BONUS_KINDS[$kind].' không áp dụng cho nhóm '.payroll_group_label(payroll_profile($a,$user)).'.');
  if($kind==='retouch'&&$month>=PROGRESS_BONUS_FROM)fail('Chỉnh ảnh: cuối tháng Quản lý / Admin nhập số ảnh đã chỉnh trên phiếu lương (2.000đ/ảnh).');
  $amount=$b['amount']??null;if(!is_int($amount)||$amount===0||abs($amount)>100000000)fail('Số tiền cần khác 0 và không quá 100.000.000đ.');
  $note=input_text($b['note']??'','Ghi chú',0,300);
  $total=$a->tx(function()use($a,$b,$id,$month,$day,$user,$kind,$amount,$note){
   $old=(int)($a->scalar('SELECT amount FROM {{payroll_bonuses}} WHERE month=? AND user_id=? AND kind=? FOR UPDATE',[$month,$user,$kind])?:0);$new=$old+$amount;
   $base=bonus_base($kind,$month);
   if($base+$new<0)fail(PAYROLL_BONUS_KINDS[$kind].' tháng này mới có '.number_format(max(0,$base+$old),0,',','.').'đ, không trừ bớt quá số đó.');
   if($base+$new>100000000)fail('Tổng '.PAYROLL_BONUS_KINDS[$kind].' trong tháng không quá 100.000.000đ.');
   bonus_set($a,$month,$user,$kind,$new);bonus_entry_add($a,$id,$month,$day,$user,$kind,$amount,$note);
   $a->audit($user,'bonus:'.$month.':'.$kind.':'.$old.'>'.$new);bonus_cheer_queue($a,$b,$id,[$user]);return $new;
  });
  return [201,['ok'=>true,'total'=>$total]];
 }
 // Bổ sung công (chủ dự án yêu cầu 06/11/2026): ca không khách của một nhân viên được tính công như ca có khách, VD khách cuối 13:30 chụp lấn sang Ca 2.
 if($path==='/payroll/shift-cut'&&$method==='POST'){
  $a->requireManager();$user=$b['user_id']??null;$on=$b['on']??null;if(!is_int($user)||!is_bool($on))fail('Dữ liệu không hợp lệ.');if($a->target($user,true)['role']!=='employee')fail('Chỉ áp cho tài khoản Nhân viên.');
  shift_cut_set($a,$user,valid_day($b['day']??null),(string)($b['shift']??''),$on,trim((string)($b['note']??'')));return [200,['ok'=>true]];
 }
 if($path==='/payroll/shift-credit'&&$method==='POST'){
  $a->requireManager();$day=valid_day($b['day']??null);$shift=$b['shift']??'';$user=$b['user_id']??null;$on=$b['on']??null;
  if(!in_array($shift,['day_first','day_second'],true)||!is_int($user)||!is_bool($on))fail('Dữ liệu không hợp lệ.');
  if($a->closure(substr($day,0,7)))fail('Tháng này đã chốt lương. Admin cần mở lại trước khi bổ sung công.',409);
  $row=array_values(array_filter($a->summaries(substr($day,0,7)),fn($p)=>(int)$p['id']===$user))[0]??null;if(!$row)fail('Nhân viên không tồn tại hoặc đã nghỉ.');
  $label=$day.':'.$shift;
  if($on){
   if(!in_array($label,$row['unbookedDays'],true))fail('Ca này không còn là ca không khách. Tải lại.',409);
   $note=trim((string)($b['note']??''));if(mb_strlen($note)>300)fail('Ghi chú tối đa 300 ký tự.');
   $a->run('INSERT INTO {{shift_credits}}(user_id,day,shift,note,created_by,created_at) VALUES(?,?,?,?,?,?)',[$user,$day,$shift,$note,$a->user['id'],now_ms()]);
  }elseif(!$a->run('DELETE FROM {{shift_credits}} WHERE user_id=? AND day=? AND shift=?',[$user,$day,$shift])->rowCount())fail('Ca này không còn được bổ sung công. Tải lại.',409);
  $a->audit($user,'shift_credit:'.($on?'add':'remove').':'.$label);return [200,['ok'=>true]];
 }
 if($path!=='/payroll/bonuses'||$method!=='POST')return null;
 $a->requireManager();$month=valid_month($b['month']??'');
 if($a->closure($month))fail('Tháng này đã chốt lương. Admin cần mở lại trước khi sửa thưởng.',409);
 if(!is_int($b['user_id']??null)||!$a->one("SELECT id FROM {{users}} WHERE id=? AND role='employee' AND archived=0 AND status!='inactive'",[$b['user_id']]))fail('Nhân viên không tồn tại hoặc đã nghỉ.');
 if(!is_array($b['items']??null)||!$b['items'])fail('Chưa có khoản thưởng nào.');
 foreach($b['items'] as $kind=>$amount)if(isset(PAYROLL_COUNT_KINDS[$kind])){if(!is_int($amount)||$amount<0||$amount>100000)fail(PAYROLL_COUNT_KINDS[$kind].' cần là số từ 0 đến 100.000.');}elseif(!isset(PAYROLL_BONUS_KINDS[$kind])||!is_int($amount)||$amount<0||$amount>100000000)fail((PAYROLL_BONUS_KINDS[$kind]??'Khoản thưởng').' cần là số tiền từ 0 đến 100.000.000đ.');
 $a->tx(function()use($a,$b,$month){
  $groupKinds=profile_kinds(payroll_profile($a,$b['user_id']));
  $today=local_day(now_ms());$day=$month===substr($today,0,7)?$today:($month<substr($today,0,7)?date('Y-m-t',strtotime($month.'-01T00:00:00Z')):$month.'-01');
  foreach($b['items'] as $kind=>$amount){
   // Tiền khách Tips, Ngoại cảnh tự tính từ lịch khách, khóa không sửa (chủ dự án chốt 02/11/2026: "để nó set cứng").
   if($month>=PROGRESS_BONUS_FROM&&(in_array($kind,[...payroll_auto_kinds($month),'retouch'],true)||(!isset(PAYROLL_COUNT_KINDS[$kind])&&!in_array($kind,$groupKinds,true))))continue;
   $old=(int)($a->scalar('SELECT amount FROM {{payroll_bonuses}} WHERE month=? AND user_id=? AND kind=?',[$month,$b['user_id'],$kind])?:0);
   // Ăn uống: ô trên phiếu là tổng (mặc định 300.000đ ± phần đã cộng/trừ), lưu phần chênh với mặc định.
   if($base=bonus_base($kind,$month)){$shown=max(0,$base+$old);if($amount===$shown)continue;bonus_set($a,$month,$b['user_id'],$kind,$amount-$base);
    bonus_entry_add($a,uuid_v4(),$month,$day,$b['user_id'],$kind,$amount-$shown,'Sửa tổng trên phiếu lương: '.number_format($shown,0,',','.').'đ → '.number_format($amount,0,',','.').'đ');$a->audit($b['user_id'],'bonus:'.$month.':'.$kind.':'.$old.'>'.($amount-$base));continue;}
   if($old===$amount)continue;
   bonus_set($a,$month,$b['user_id'],$kind,$amount);
   if($kind==='retouch_count'){if($month>=PROGRESS_BONUS_FROM)bonus_entry_add($a,uuid_v4(),$month,$day,$b['user_id'],'retouch',($amount-$old)*rule_setting('retouch_vnd',$month),'Số ảnh chỉnh: '.number_format($old,0,',','.').' → '.number_format($amount,0,',','.').' ảnh × '.number_format(RETOUCH_PHOTO_VND,0,',','.').'đ');$a->audit($b['user_id'],'bonus:'.$month.':'.$kind.':'.$old.'>'.$amount);continue;}
   if($kind!=='ot_rate')bonus_entry_add($a,uuid_v4(),$month,$day,$b['user_id'],$kind,$amount-$old,'Sửa tổng trên phiếu lương: '.number_format($old,0,',','.').'đ → '.number_format($amount,0,',','.').'đ');
   $a->audit($b['user_id'],'bonus:'.$month.':'.$kind.':'.$old.'>'.$amount);}
 });
 return [200,['ok'=>true]];
}
// Ca không khách được Admin/Quản lý bổ sung công trong tháng, theo từng nhân viên.
// Khách OT của từng người có mức hoa hồng: lịch đang hoạt động, đã qua giờ chụp, giờ chụp trùng một lượt OT của người đó.
// Xét theo chấm OT (tự chấm hoặc chấm hộ), không theo thợ trên lịch (Sheet không có cột Thợ, Tín không được gán lịch).
// 'sessions' là các lượt OT trong tháng (giờ vào–ra) để phiếu lương đối chiếu khi không thấy khách.
function booking_month_ot(App $a,array $rates,string $start,string $end,int $now,?array $credit=null): array {
 $credit??=credit_context($a,$start,$end);
 $out=[];foreach($rates as $id=>$rate)$out[$id]=['customers'=>0,'excluded'=>[],'base'=>$rate,'rate'=>$rate*rule_setting('ot_factor',substr($start,0,7)),'list'=>[],'ids'=>[],'sessions'=>[]];if(!$rates)return $out;
 $today=local_day($now);$minute=intdiv($now-day_time($today),60000);$present=attendance_presence($a,array_keys($rates),$start,$end,$now);
 $lo=day_time($start);$hi=day_time($end)+86400000;$ots=[];foreach($present as $id=>$list)foreach($list as $s)if(($s[2]??null)==='ot'&&$s[1]>$lo&&$s[0]<$hi){$ots[$id][]=$s;$out[$id]['sessions'][]=['in'=>(int)$s[0],'out'=>(int)$s[1],'in_id'=>$s[3]??null,'out_id'=>$s[4]??null];}
 // Lượt OT hệ thống tự đóng (22/12/2026): phiếu lương gắn tag "Hệ thống tự đóng".
 $outIds=[];foreach($out as $o)foreach($o['sessions'] as $x)if($x['out_id'])$outIds[]=(int)$x['out_id'];
 if($outIds){$auto=array_flip(array_map('intval',array_column($a->all("SELECT id FROM {{events}} WHERE source='auto' AND shift='ot' AND id IN (".implode(',',array_fill(0,count($outIds),'?')).")",$outIds),'id')));foreach($out as &$o)foreach($o['sessions'] as &$x)$x['auto']=$x['out_id']&&isset($auto[(int)$x['out_id']]);unset($o,$x);}
 if(!$ots)return $out;
 $rows=array_values(array_filter($a->all("SELECT id,shoot_day,minutes,package_label,note,customer_name,sheet_fields_json FROM {{shoot_bookings}} WHERE status='active' AND shoot_day>=? AND shoot_day<=? ORDER BY shoot_day,minutes",[$start,$end]),fn($r)=>!($r['shoot_day']>$today||($r['shoot_day']===$today&&(int)$r['minutes']>$minute))));
 foreach($rows as $r){$from=day_time($r['shoot_day'])+(int)$r['minutes']*60000;$to=$from+booking_length($r['package_label'],$r['note'])*60000;
  foreach($ots as $id=>$list){$here=false;foreach($list as $s)if($s[0]<$to&&$s[1]>$from){$here=true;break;}if(!$here)continue;
   $out[$id]['ids'][$r['id']]=true;if($v=credit_verdict($credit,(int)$id,$r,credit_present($present[$id],$from,$to),true)){$out[$id]['excluded'][]=credit_item($r,$v,1)+['ot'=>true];continue;}
   $out[$id]['customers']++;$out[$id]['list'][]=['day'=>$r['shoot_day'],'time'=>booking_hm((int)$r['minutes']),'customer_name'=>$r['customer_name'],'package_label'=>$r['package_label']];}}
 return $out;
}
// Không tính công một ca (chủ dự án chọn 24/12/2026, bấm tay từng trường hợp: VD off ngang bỏ khách cuối): mất lương cứng ca đó, giờ có mặt giữ nguyên
// nên hoa hồng các khách đã chụp vẫn tự tính. shift_cuts; bật lại thì xóa dòng.
function shift_cuts(App $a,string $month): array {
 $out=[];foreach($a->all('SELECT c.user_id,c.day,c.shift,c.note,c.created_at,u.name by_name FROM {{shift_cuts}} c LEFT JOIN {{users}} u ON u.id=c.created_by WHERE c.day>=? AND c.day<=? ORDER BY c.day,c.shift',[$month.'-01',$month.'-31']) as $r)$out[(int)$r['user_id']][]=['key'=>$r['day'].':'.$r['shift'],'note'=>$r['note'],'by'=>$r['by_name']??'','at'=>(int)$r['created_at']];
 return $out;
}
function shift_cut_set(App $a,int $user,string $day,string $shift,bool $on,string $note): void {
 if(!in_array($shift,['day_first','day_second'],true))fail('Chỉ áp cho Ca 1 / Ca 2.');if($user===(int)$a->user['id'])fail('Không tự sửa công của mình.',403);
 if($a->closure(substr($day,0,7)))fail('Tháng này đã chốt lương. Admin cần mở lại trước.',409);
 $have=(bool)$a->one('SELECT 1 FROM {{shift_cuts}} WHERE user_id=? AND day=? AND shift=?',[$user,$day,$shift]);
 if($on){$name=$shift==='day_first'?'Ca 1':'Ca 2';if($have)fail($name.' này đã được ghi không tính công.',409);if(mb_strlen($note)<3||mb_strlen($note)>300)fail('Ghi lý do không tính công (3–300 ký tự).');
  $ev=$a->one("SELECT MAX(no_credit) closed FROM {{events}} WHERE user_id=? AND work_date=? AND shift=? AND type='in' HAVING COUNT(*)>0",[$user,$day,$shift]);
  if(!$ev)fail('Nhân viên không có chấm công '.$name.' ngày '.date('d/m',strtotime($day)).'.',409);if((int)$ev['closed'])fail($name.' này đóng điểm danh, vốn đã không tính công.',409);
  $a->run('INSERT INTO {{shift_cuts}}(user_id,day,shift,note,created_by,created_at) VALUES(?,?,?,?,?,?)',[$user,$day,$shift,$note,$a->user['id'],now_ms()]);
 }else{if(!$have)fail('Ca này đang tính công rồi. Tải lại.',409);$a->run('DELETE FROM {{shift_cuts}} WHERE user_id=? AND day=? AND shift=?',[$user,$day,$shift]);}
 $a->audit($user,'shift_cut:'.($on?'add':'remove').':'.$day.':'.$shift.($on?':'.mb_substr($note,0,60):''));
}
// Gắn dấu không tính công vào lượt vào của /report, /history để Bảng chấm công và lịch sử hiện nhãn.
function with_shift_cuts(App $a,array $events): array {
 $days=array_filter(array_column($events,'work_date'));if(!$days)return $events;$map=[];
 foreach($a->all('SELECT c.user_id,c.day,c.shift,c.note,u.name by_name FROM {{shift_cuts}} c LEFT JOIN {{users}} u ON u.id=c.created_by WHERE c.day>=? AND c.day<=?',[min($days),max($days)]) as $r)$map[$r['user_id'].'|'.$r['day'].'|'.$r['shift']]=['note'=>$r['note'],'by'=>$r['by_name']??''];
 foreach($events as &$e)if($e['type']==='in'&&($c=$map[$e['user_id'].'|'.$e['work_date'].'|'.$e['shift']]??null))$e['cut']=$c;unset($e);return $events;
}
function shift_credits(App $a,string $month): array {
 $out=[];foreach($a->all('SELECT c.user_id,c.day,c.shift,c.note,c.created_at,u.name by_name FROM {{shift_credits}} c LEFT JOIN {{users}} u ON u.id=c.created_by WHERE c.day>=? AND c.day<=? ORDER BY c.day,c.shift',[$month.'-01',$month.'-31']) as $r)$out[(int)$r['user_id']][]=['key'=>$r['day'].':'.$r['shift'],'note'=>$r['note'],'by'=>$r['by_name']??'','at'=>(int)$r['created_at']];
 return $out;
}
// Gắn KPI vào từng dòng bảng lương. $money=false: tháng đã chốt từ trước khi có KPI, chỉ thêm điểm, giữ nguyên tiền đã chốt.
function payroll_apply(App $a,string $month,array $rows,bool $money=true): array {
 $kpi=kpi_month_deductions($a,$month);
 $progress=$month>=PROGRESS_BONUS_FROM;$bookings=$progress?booking_month_commissions($a,$month,now_ms()):[];$bonuses=$money?payroll_bonuses($a,$month):[];$tips=$money&&$progress?tip_month($a,$month):null;$outdoor=$tips?outdoor_month($a,$month,now_ms()):[];$full=$money&&$month>=FULL_DAY_FROM?full_day_month($a,$month,now_ms()):null;$profiles=$progress?payroll_profiles($a):[];$overrides=$money?payroll_overrides($a,$month):[];$custom=$money?payroll_custom($a,$month):[];$lines=$money?bonus_self_month($a,$month):[];foreach($lines['own']??[] as $u=>$own)$custom[$u]=[...($custom[$u]??[]),...array_values($own)];
 foreach($rows as &$p){$used=$kpi[$p['id']]??0;$p['kpi_quota']=rule_setting('kpi_monthly',$month);$p['kpi_deducted']=$used;$p['kpi_left']=$p['kpi_quota']-$used;$profile=$progress?($profiles[(int)$p['id']]??'photo'):null;
  if($progress&&$p['role']==='employee'&&payroll_group_has($profile,'attendance')){$p['attendance_target']=attendance_target($month);$p['attendance_bonus_vnd']=rule_setting('attendance_bonus',$month);$p['attendance_bonus']=$p['days']>=$p['attendance_target']?$p['attendance_bonus_vnd']:0;}
  // Nhóm không có khoản Hoa hồng khách chụp (VD Trực Fanpage) thì không tính.
  if((!$progress||payroll_group_has($profile,'booking'))&&($b=$bookings[$p['id']]??null)){$p['booking_customers']=$b['customers'];$p['booking_units']=$b['units'];$p['booking_rate']=$b['rate'];$p['booking_unpriced']=$b['unpriced'];$p['booking_unpriced_list']=$b['unpriced_list'];$p['booking_absent']=$b['absent'];$p['booking_excluded']=$b['excluded'];$p['booking_commission']=$b['rate']*$b['units'];}
  if($progress&&$p['role']==='employee'&&payroll_group_has($profile,'ot')&&($o=$bookings[$p['id']]['ot']??null)){$p['ot_booking_customers']=$o['customers'];$p['ot_booking_rate']=$o['rate'];$p['ot_booking_base']=$o['base'];$p['ot_booking_list']=$o['list'];$p['ot_sessions']=$o['sessions'];if($o['excluded'])$p['booking_excluded']=[...($p['booking_excluded']??[]),...$o['excluded']];}
  if(!$money)continue;if(isset($lines['kind'][(int)$p['id']]))$p['bonus_lines']=$lines['kind'][(int)$p['id']];$extra=$bonuses[$p['id']]??[];$items=$extra['items']??[];$p['ot_rate']=$items['ot_rate']??0;unset($items['ot_rate']);$photos=$items['retouch_count']??0;unset($items['retouch_count']);
  if($progress){$p['bonus_profile']=$profile;$p['bonus_group']=payroll_group_label($profile);$p['bonus_kinds']=profile_kinds($profile);$p['bonus_all_kinds']=payroll_group_kinds($profile);
   // Ca làm không có khách (chủ dự án chốt 02/11/2026): số ca × lương 1/2 ngày (lương cứng / số ngày của tháng / 2).
   $empty=(int)round(($p['monthly_salary']??0)*($p['unbookedShifts']??0)*rule_setting('empty_shift_pct',$month)/(100*max(1,(int)($p['monthDays']??30))));
   // Tips chia đều cho Nhân viên thuộc nhóm có khoản Tips (mặc định cả Thợ chụp và Trực Fanpage, tức "Tip chia 3").
   $p['tip_total']=$tips['total'];$p['tip_split']=$tips['split'];$p['tip_custom']=$tips['custom'];$share=tip_share($a,$month,(int)$p['id'],$tips);if($share!==null)$p['tip_share']=$share;
   // Trực Fanpage cũng có Ăn uống 300.000đ/tháng như Thợ chụp (chủ dự án yêu cầu 03/11/2026).
   $meal=rule_setting('meal_vnd',$month);$retouch=rule_setting('retouch_vnd',$month);
   // Đợt 4: tính mọi khoản rồi giữ đúng các khoản nhóm được hưởng (trước đây Trực Fanpage / Thợ chụp viết cứng).
   $p['meal_base']=$meal;$p['meal_adjust']=$items['meal']??0;$items['meal']=max(0,$meal+$p['meal_adjust']);$items['no_customer']=$empty;
   if(in_array('retouch',$p['bonus_kinds'],true)){$p['retouch_count']=$photos;$p['retouch_rate']=$retouch;$items['retouch']=$photos*$retouch;}
   if($share!==null)$items['tips']=$share;else unset($items['tips']);
   if($o=$outdoor[(int)$p['id']]??null){$items['outdoor']=$o['amount'];$p['outdoor_count']=$o['count'];$p['outdoor_days']=$o['days'];$p['outdoor_missed']=$o['missed'];$p['outdoor_excluded']=$o['excluded'];$p['outdoor_rate']=rule_setting('outdoor_bonus',$month);}else unset($items['outdoor']);
   // Full khách ngày tự tính: số nhập tay cũ trong tháng chỉ hiện để đối chiếu, không cộng thêm.
   if($full!==null&&in_array('full_day',$p['bonus_kinds'],true)){$p['full_day_manual']=$items['full_day']??0;$p['full_day_target']=rule_setting('full_day_target',$month);$p['full_day_rate']=rule_setting('full_day_vnd',$month);
    $p['full_day_days']=array_map(fn($d)=>['day'=>$d['day'],'customers'=>$d['customers'],'items'=>$d['items'],'present'=>in_array((int)$p['id'],$d['users'],true)],$full);$p['full_day_count']=count(array_filter($p['full_day_days'],fn($d)=>$d['present']));$items['full_day']=$p['full_day_count']*$p['full_day_rate'];}
   $items['fanpage']=rule_setting('fanpage_vnd',$month);$keep=[];foreach($p['bonus_kinds'] as $k)if(array_key_exists($k,$items))$keep[$k]=$items[$k];$items=$keep;}
  // Từ 11/2026 thưởng OT = hoa hồng khách OT (cả nhóm Trực Fanpage); tháng trước giữ lượt OT × đơn giá nhập tay.
  $p['ot_bonus']=$progress?($p['ot_booking_customers']??0)*($p['ot_booking_rate']??0):$p['otSessions']*$p['ot_rate'];if($progress)$p['ot_rate']=0;
  // Điều chỉnh tay từng khoản (chủ dự án yêu cầu 01/12/2026: thưởng không set cứng) và khoản thưởng tự thêm.
  [$p,$items]=payroll_line_apply($p,$items,$overrides[(int)$p['id']]??[],$custom[(int)$p['id']]??[]);$p['bonus_items']=$items;$p['bonus_updated_at']=$extra['at']??null;$p['bonus_updated_by']=$extra['by']??null;
  $p['bonus_total']=(int)$p['commission']+($p['booking_commission']??0)+($p['attendance_bonus']??0)+$p['ot_bonus']+array_sum($items)+array_sum(array_column($p['custom_bonuses'],'amount'));$p['kpi_money']=$used*rule_setting('kpi_point_vnd',$month);$p['kpi_applied']=max(0,min($p['kpi_money'],$p['bonus_total']));
  $p['gross_salary']=(int)$p['base_salary']+$p['bonus_total'];$p['salary']=$p['gross_salary']-$p['kpi_applied'];}
 unset($p);return $rows;
}
// Thưởng linh hoạt (chủ dự án yêu cầu 01/12/2026: "mỗi mục Thưởng tôi có thể thêm sửa xoá tuỳ ý, chứ không được set cứng").
// Khoản tự tính (Chuyên cần, Hoa hồng khách chụp, Hoa hồng khách OT, Tips, Ngoại cảnh, Ca không khách, Trực Fanpage, Chỉnh ảnh) giữ cách tính cũ làm
// mặc định; Admin/Quản lý sửa số tiền trên phiếu lương thì lưu payroll_overrides (0 = xóa khoản), Về tự tính thì bỏ dòng đó.
// Khoản nhập tay (Nóng/Khen, Giới thiệu khách, Full khách ngày, Ăn uống, số ảnh chỉnh, đơn giá OT cũ) sửa thẳng tổng ở payroll_bonuses như trước.
// Khoản tự thêm (tên tùy ý) ở payroll_custom_bonuses. Mỗi lần đổi ghi payroll_bonus_entries để nhân viên xem lịch sử.
const PAYROLL_OVERRIDE_KINDS=['attendance'=>'Chuyên cần','booking'=>'Hoa hồng khách chụp','ot'=>'Hoa hồng khách OT','tips'=>'Tiền khách Tips','outdoor'=>'Ngoại cảnh','retouch'=>'Chỉnh ảnh','no_customer'=>'Ca làm không có khách','fanpage'=>'Trực Fanpage','full_day'=>'Full khách ngày'];
const PAYROLL_LINE_MANUAL=['praise','referral','full_day','meal','ot_rate','retouch_count'];
function payroll_overrides(App $a,string $month): array {
 $out=[];foreach($a->all('SELECT o.user_id,o.kind,o.amount,o.note,o.updated_at,u.name FROM {{payroll_overrides}} o LEFT JOIN {{users}} u ON u.id=o.updated_by WHERE o.month=?',[$month]) as $r)$out[(int)$r['user_id']][$r['kind']]=['amount'=>(int)$r['amount'],'note'=>$r['note'],'by'=>(string)$r['name'],'at'=>(int)$r['updated_at']];
 return $out;
}
function payroll_custom(App $a,string $month): array {
 $out=[];foreach($a->all('SELECT c.id,c.user_id,c.name,c.amount,c.note,c.updated_at,u.name by_name FROM {{payroll_custom_bonuses}} c LEFT JOIN {{users}} u ON u.id=c.updated_by WHERE c.month=? ORDER BY c.created_at',[$month]) as $r)$out[(int)$r['user_id']][]=['id'=>$r['id'],'name'=>$r['name'],'amount'=>(int)$r['amount'],'note'=>$r['note'],'by'=>(string)$r['by_name'],'at'=>(int)$r['updated_at']];
 return $out;
}
function payroll_line_apply(array $p,array $items,array $ov,array $custom): array {
 $done=[];foreach($ov as $k=>$o){
  if($k==='attendance'){$auto=(int)($p['attendance_bonus']??0);$p['attendance_bonus']=$o['amount'];}
  elseif($k==='booking'){$auto=(int)($p['booking_commission']??0);$p['booking_commission']=$o['amount'];}
  elseif($k==='ot'){$auto=(int)$p['ot_bonus'];$p['ot_bonus']=$o['amount'];}
  elseif(isset(PAYROLL_OVERRIDE_KINDS[$k])){$auto=(int)($items[$k]??0);$items[$k]=$o['amount'];}
  else continue;
  $done[$k]=$o+['auto'=>$auto];}
 $p['bonus_overrides']=(object)$done;$p['custom_bonuses']=$custom;return [$p,$items];
}
// Giá trị một khoản trên phiếu lương lúc này (để ghi lịch sử chênh lệch khi sửa).
function payroll_line_value(App $a,string $month,int $user,string $kind): int {
 $row=array_values(array_filter(payroll_apply($a,$month,$a->summaries($month)),fn($p)=>(int)$p['id']===$user))[0]??null;if(!$row)fail('Nhân viên không tồn tại hoặc đã nghỉ.');
 return (int)match($kind){'attendance'=>$row['attendance_bonus']??0,'booking'=>$row['booking_commission']??0,'ot'=>$row['ot_bonus']??0,default=>$row['bonus_items'][$kind]??0};
}
function payroll_entry_day(string $month): string {$today=local_day(now_ms());return $month===substr($today,0,7)?$today:($month<substr($today,0,7)?date('Y-m-t',strtotime($month.'-01T00:00:00Z')):$month.'-01');}
function payroll_line_routes(App $a,string $path,array $b,string $method): ?array {
 if(!in_array($path,['/payroll/line','/payroll/custom','/payroll/custom/delete'],true)||$method!=='POST')return null;
 $a->requireManager();
 if($path==='/payroll/custom/delete'){
  $row=$a->one('SELECT * FROM {{payroll_custom_bonuses}} WHERE id=?',[entry_uuid($b['id']??null)]);if(!$row)fail('Khoản thưởng không còn. Tải lại.',404);
  if($a->closure($row['month']))fail('Tháng này đã chốt lương. Admin cần mở lại trước khi sửa thưởng.',409);
  $a->tx(function()use($a,$row){$a->run('DELETE FROM {{payroll_custom_bonuses}} WHERE id=?',[$row['id']]);
   bonus_entry_add($a,uuid_v4(),$row['month'],payroll_entry_day($row['month']),(int)$row['user_id'],'custom',-(int)$row['amount'],'Xóa khoản "'.$row['name'].'"');$a->audit((int)$row['user_id'],'bonus_custom:'.$row['month'].':delete:'.$row['name']);});
  return [200,['ok'=>true]];
 }
 $month=valid_month($b['month']??'');if($a->closure($month))fail('Tháng này đã chốt lương. Admin cần mở lại trước khi sửa thưởng.',409);
 $user=$b['user_id']??null;if(!is_int($user)||!$a->one("SELECT id FROM {{users}} WHERE id=? AND role='employee' AND archived=0 AND status!='inactive'",[$user]))fail('Nhân viên không tồn tại hoặc đã nghỉ.');
 $note=trim((string)($b['note']??''));if(mb_strlen($note)>300)fail('Ghi chú tối đa 300 ký tự.');
 $amount=$b['amount']??null;if($amount!==null&&(!is_int($amount)||$amount<0||$amount>100000000))fail('Số tiền cần từ 0 đến 100.000.000đ.');
 if($path==='/payroll/custom'){
  $name=trim((string)($b['name']??''));if(mb_strlen($name)<2||mb_strlen($name)>100)fail('Tên khoản thưởng cần 2–100 ký tự.');if($amount===null)fail('Nhập số tiền.');
  $id=$b['id']??null;$now=now_ms();$day=payroll_entry_day($month);
  $a->tx(function()use($a,$id,$month,$user,$name,$amount,$note,$now,$day){
   if($id!==null){$old=$a->one('SELECT * FROM {{payroll_custom_bonuses}} WHERE id=? FOR UPDATE',[entry_uuid($id)]);if(!$old||$old['month']!==$month||(int)$old['user_id']!==$user)fail('Khoản thưởng không còn. Tải lại.',404);
    $a->run('UPDATE {{payroll_custom_bonuses}} SET name=?,amount=?,note=?,updated_by=?,updated_at=? WHERE id=?',[$name,$amount,$note,$a->user['id'],$now,$old['id']]);
    if((int)$old['amount']!==$amount||$old['name']!==$name)bonus_entry_add($a,uuid_v4(),$month,$day,$user,'custom',$amount-(int)$old['amount'],'Sửa khoản "'.$name.'": '.number_format((int)$old['amount'],0,',','.').'đ → '.number_format($amount,0,',','.').'đ'.($note!==''?' · '.$note:''));}
   else{$a->run('INSERT INTO {{payroll_custom_bonuses}}(id,month,user_id,name,amount,note,created_by,created_at,updated_by,updated_at) VALUES(?,?,?,?,?,?,?,?,?,?)',[uuid_v4(),$month,$user,$name,$amount,$note,$a->user['id'],$now,$a->user['id'],$now]);
    bonus_entry_add($a,uuid_v4(),$month,$day,$user,'custom',$amount,'Thêm khoản "'.$name.'"'.($note!==''?' · '.$note:''));}
   $a->audit($user,'bonus_custom:'.$month.':'.$name.':'.$amount);});
  return [200,['ok'=>true]];
 }
 $kind=$b['kind']??'';
 if(in_array($kind,PAYROLL_LINE_MANUAL,true)&&!in_array($kind,payroll_auto_kinds($month),true)){if($amount===null)$amount=0;return payroll_bonus_routes($a,'/payroll/bonuses',['month'=>$month,'user_id'=>$user,'items'=>[$kind=>$amount]],'POST');}
 if(!is_string($kind)||!isset(PAYROLL_OVERRIDE_KINDS[$kind]))fail('Khoản thưởng không hợp lệ.');
 $before=payroll_line_value($a,$month,$user,$kind);
 $a->tx(function()use($a,$month,$user,$kind,$amount,$note){
  if($amount===null)$a->run('DELETE FROM {{payroll_overrides}} WHERE month=? AND user_id=? AND kind=?',[$month,$user,$kind]);
  else $a->run('INSERT INTO {{payroll_overrides}}(month,user_id,kind,amount,note,updated_by,updated_at) VALUES(?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE amount=VALUES(amount),note=VALUES(note),updated_by=VALUES(updated_by),updated_at=VALUES(updated_at)',[$month,$user,$kind,$amount,$note,$a->user['id'],now_ms()]);});
 $after=payroll_line_value($a,$month,$user,$kind);$label=PAYROLL_OVERRIDE_KINDS[$kind];
 if($after!==$before)bonus_entry_add($a,uuid_v4(),$month,payroll_entry_day($month),$user,$kind,$after-$before,($amount===null?'Về tự tính ':($amount===0?'Xóa khoản ':'Sửa ')).$label.': '.number_format($before,0,',','.').'đ → '.number_format($after,0,',','.').'đ'.($note!==''?' · '.$note:''));
 $a->audit($user,'bonus_override:'.$month.':'.$kind.':'.$before.'>'.$after);
 return [200,['ok'=>true]];
}
// Ứng lương trên phiếu lương (chủ dự án yêu cầu 04/11/2026): phiếu Đã chi có ngày chi trong tháng trừ vào Tổng tiền cuối cùng.
// Tính trực tiếp từ mục Ứng lương (cả tháng đã chốt), nên Sửa ngày phiếu ứng thì phiếu lương tháng đó đổi theo.
// Phiếu chờ duyệt / đã duyệt chưa chi (theo ngày đề nghị) chỉ nhắc, chưa trừ. Chỉ Admin/Quản lý thấy.
function advance_payroll(App $a,string $month,array $rows): array {
 $start=$month.'-01';$end=date('Y-m-t',strtotime($start));$paid=[];$open=[];
 foreach($a->all("SELECT id,user_id,requested_date,paid_date,amount,reason FROM {{salary_advances}} WHERE status='paid' AND paid_date>=? AND paid_date<=? ORDER BY paid_date,created_at",[$start,$end]) as $r)$paid[(int)$r['user_id']][]=['id'=>$r['id'],'paid_date'=>$r['paid_date'],'requested_date'=>$r['requested_date'],'amount'=>(int)$r['amount'],'reason'=>mb_substr($r['reason'],0,80)];
 foreach($a->all("SELECT user_id,COUNT(*) n,SUM(amount) total FROM {{salary_advances}} WHERE status IN ('pending','approved') AND requested_date>=? AND requested_date<=? GROUP BY user_id",[$start,$end]) as $r)$open[(int)$r['user_id']]=['count'=>(int)$r['n'],'total'=>(int)$r['total']];
 foreach($rows as &$p){$items=$paid[(int)$p['id']]??[];$p['advance_items']=$items;$p['advance_total']=array_sum(array_column($items,'amount'));
  $p['advance_open_count']=$open[(int)$p['id']]['count']??0;$p['advance_open_total']=$open[(int)$p['id']]['total']??0;$p['payout']=(int)($p['salary']??0)-$p['advance_total'];}
 unset($p);return $rows;
}
function entry_version(array $body,array $row): void {
 if(!is_int($body['version']??null)||$body['version']!==$row['version'])fail('Dữ liệu đã thay đổi. Tải lại trước khi xử lý.',409);
}
function finance_audit(App $a,string $kind,string $id,string $action,string $note): void {
 $table=$kind==='advance'?'advance_audit':'event_log_audit';$column=$kind==='advance'?'advance_id':'event_log_id';
 $a->run('INSERT INTO {{'.$table.'}}('.$column.',actor_id,action,note,time) VALUES(?,?,?,?,?)',[$id,$a->user['id'],$action,$note,now_ms()]);
}
// Danh sách người để chọn / lọc (chủ dự án yêu cầu 02/11/2026): chỉ tài khoản Nhân viên; Admin, Quản lý, Makeup không ghi tên vào.
function finance_people(App $a,bool $all=false): array {
 return $a->all("SELECT id,name,employee_code,role,archived,status FROM {{users}} WHERE role='employee'".($all?'':" AND archived=0 AND status!='inactive'").' ORDER BY name');
}
function finance_page(): int {
 $p=filter_var($_GET['page']??1,FILTER_VALIDATE_INT);if(!$p||$p<1||$p>100000)fail('Trang không hợp lệ.');return $p;
}
// Ứng lương (chủ dự án yêu cầu 02/11/2026): không ứng gấp. Nhân viên tạo phiếu lúc nào cũng được (kể cả ngày ứng là hôm nay),
// nhưng không được duyệt liền: Telegram báo ngay Admin và Quản lý (trừ người gửi), họ duyệt trong 24 giờ tới.
function advance_request_text(string $name,string $day,int $amount,string $reason,int $now): string {
 $weekday=['CN','T2','T3','T4','T5','T6','T7'][(int)date('w',strtotime($day.'T00:00:00Z'))];
 return "💰 Anh Gấu Studio · Yêu cầu ứng lương\n".$name.' xin ứng '.number_format($amount,0,',','.')."đ\nNgày muốn nhận: ".$weekday.' '.date('d/m/Y',strtotime($day.'T00:00:00Z'))."\nLý do: ".$reason
  ."\n\nVui lòng duyệt trong ".($h=rule_setting('advance_review_hours'))." giờ tới (trước ".gmdate('H:i d/m',(int)floor($now/1000)+$h*3600+7*3600).'). Vào mục Ứng lương để Duyệt hoặc Từ chối.';
}
function advance_notify_managers(App $a,string $text,?Telegram $tg=null): int {
 if(!class_exists('Telegram'))return 0;$tg??=new Telegram($a);if(!$tg->configured())return 0;$sent=0;
 foreach($a->all("SELECT l.chat_id FROM {{telegram_links}} l JOIN {{users}} u ON u.id=l.user_id WHERE u.role IN ('admin','manager') AND u.archived=0 AND u.status!='inactive' AND u.id!=? ORDER BY u.id",[$a->user['id']]) as $m){
  try{$tg->call('sendMessage',['chat_id'=>$m['chat_id'],'text'=>$text,'disable_web_page_preview'=>true]+$tg->button('Mở Ứng lương',$a->config['app_url'].'/#advances'));$sent++;}catch(Throwable $e){$a->meta('telegram_error',$e->getMessage());}
 }
 return $sent;
}
function advance_routes(App $a,string $path,array $b,string $method): ?array {
 if($path!=='/advances'&&!str_starts_with($path,'/advances/'))return null;
 $manager=$a->user['role']!=='employee';
 if($path==='/advances'&&$method==='POST'){
  $id=entry_uuid($b['id']??null);$day=valid_day($b['requested_date']??null);
  if($day<'2020-01-01'||day_time($day)>now_ms()+366*86400000)fail('Ngày ứng không hợp lệ.');
  if(!is_int($b['amount']??null)||$b['amount']<1||$b['amount']>100000000)fail('Số tiền ứng cần là số nguyên từ 1 đến 100.000.000đ.');
  $reason=input_text($b['reason']??null,'Lý do ứng',5,1000);
  $existing=$a->one('SELECT * FROM {{salary_advances}} WHERE id=?',[$id]);
  if($existing){if($existing['user_id']===$a->user['id']&&$existing['requested_date']===$day&&$existing['amount']===$b['amount']&&$existing['reason']===$reason)return [200,['id'=>$id,'already_saved'=>true]];fail('Mã yêu cầu đã được sử dụng.',409);}
  $a->run("INSERT INTO {{salary_advances}}(id,user_id,requested_date,amount,reason,created_at,review_note,payment_note) VALUES(?,?,?,?,?,?,'','')",[$id,$a->user['id'],$day,$b['amount'],$reason,now_ms()]);
  finance_audit($a,'advance',$id,'created',$reason);
  $sent=advance_notify_managers($a,advance_request_text($a->user['name'],$day,$b['amount'],$reason,now_ms()));
  return [201,['id'=>$id,'notified'=>$sent]];
 }
 if($path==='/advances'&&$method==='GET'){
  [$start,$end]=finance_range();$basis=$_GET['basis']??'requested';if(!in_array($basis,['requested','paid'],true))fail('Loại ngày không hợp lệ.');
  $column=$basis==='paid'?'r.paid_date':'r.requested_date';$where=$column.'>=? AND '.$column.'<=?';$params=[$start,$end];
  $scope=$_GET['scope']??'all';if(!in_array($scope,['all','mine'],true))fail('Phạm vi không hợp lệ.');
  if(!$manager||$scope==='mine'){$where.=' AND r.user_id=?';$params[]=$a->user['id'];}
  if(!empty($_GET['user_id'])){if(!ctype_digit((string)$_GET['user_id']))fail('Nhân viên không hợp lệ.');$where.=' AND r.user_id=?';$params[]=(int)$_GET['user_id'];}
  // Số phiếu theo từng trạng thái (nút lọc trạng thái), cùng tháng / nhân viên / phạm vi nhưng không lọc trạng thái.
  $counts=['all'=>0];foreach($a->all('SELECT r.status,COUNT(*) n FROM {{salary_advances}} r WHERE '.$where.' GROUP BY r.status',$params) as $c){$counts[$c['status']]=(int)$c['n'];$counts['all']+=(int)$c['n'];}
  $status=$_GET['status']??'';if($status!==''){if(!in_array($status,['pending','approved','paid','rejected','cancelled'],true))fail('Trạng thái không hợp lệ.');$where.=' AND r.status=?';$params[]=$status;}
  $sum="COUNT(*) requests,COALESCE(SUM(r.amount),0) requested_total,COALESCE(SUM(CASE WHEN r.status='pending' THEN r.amount ELSE 0 END),0) pending_total,COALESCE(SUM(CASE WHEN r.status='approved' THEN r.amount ELSE 0 END),0) approved_total,COALESCE(SUM(CASE WHEN r.status='paid' THEN r.amount ELSE 0 END),0) paid_total";
  $summary=$a->one('SELECT '.$sum.' FROM {{salary_advances}} r WHERE '.$where,$params);
  $people=$manager?finance_people($a,true):[];$page=finance_page();
  $rows=$a->all('SELECT r.*,u.name,u.employee_code,u.role,(SELECT name FROM {{users}} WHERE id=r.reviewed_by) reviewer_name,(SELECT name FROM {{users}} WHERE id=r.paid_by) payer_name FROM {{salary_advances}} r JOIN {{users}} u ON u.id=r.user_id WHERE '.$where.' ORDER BY '.$column.' DESC,r.created_at DESC,r.id LIMIT 100 OFFSET '.(($page-1)*100),$params);
  $byPerson=$a->all('SELECT r.user_id,u.name,'.$sum.' FROM {{salary_advances}} r JOIN {{users}} u ON u.id=r.user_id WHERE '.$where.' GROUP BY r.user_id,u.name ORDER BY u.name',$params);
  $byDay=$a->all('SELECT '.$column.' day,'.$sum.' FROM {{salary_advances}} r WHERE '.$where.' GROUP BY '.$column.' ORDER BY '.$column.' DESC',$params);
  return [200,['rows'=>$rows,'summary'=>$summary,'by_person'=>$byPerson,'by_day'=>$byDay,'people'=>$people,'page'=>$page,'total'=>(int)$summary['requests'],'start'=>$start,'end'=>$end,'basis'=>$basis,'status_counts'=>$counts]];
 }
 if(preg_match('~^/advances/([a-f0-9-]{36})/(review|pay|cancel|audit|date)$~D',$path,$m)){
  $id=entry_uuid($m[1]);$row=$a->one('SELECT * FROM {{salary_advances}} WHERE id=?',[$id]);if(!$row)fail('Không tìm thấy yêu cầu ứng lương.',404);
  if(!$manager&&$row['user_id']!==$a->user['id'])fail('Bạn không có quyền xem yêu cầu này.',403);
  if($m[2]==='audit'&&$method==='GET')return [200,['rows'=>$a->all('SELECT h.*,u.name actor_name FROM {{advance_audit}} h JOIN {{users}} u ON u.id=h.actor_id WHERE advance_id=? ORDER BY h.time,h.id',[$id])]];
  if($method!=='POST')fail('Không tìm thấy chức năng.',404);
  if($m[2]==='cancel'){
   if($row['user_id']!==$a->user['id'])fail('Chỉ được hủy yêu cầu của chính mình.',403);
   entry_version($b,$row);if($row['status']!=='pending')fail('Chỉ hủy được yêu cầu đang chờ duyệt.',409);
   $a->run("UPDATE {{salary_advances}} SET status='cancelled',version=version+1 WHERE id=?",[$id]);finance_audit($a,'advance',$id,'cancelled','Nhân viên hủy yêu cầu.');return [200,['ok'=>true]];
  }
  $a->requireManager();if($row['user_id']===$a->user['id'])fail('Không được tự duyệt, xác nhận chi hoặc sửa ngày yêu cầu của mình.',403);$a->target($row['user_id'],true);entry_version($b,$row);
  // Sửa ngày (chủ dự án yêu cầu 04/11/2026): trả lương xong thì chuyển các phiếu ứng thuộc kỳ lương trước về tháng trước,
  // để danh sách và thống kê tháng mới bắt đầu lại. Đổi ngày đề nghị, phiếu đã chi đổi cả ngày đã chi; lịch sử giữ ngày cũ.
  if($m[2]==='date'){
   $req=valid_day($b['requested_date']??null);if($req<'2020-01-01'||day_time($req)>now_ms()+366*86400000)fail('Ngày đề nghị không hợp lệ.');
   $paid=$row['paid_date'];
   if($row['status']==='paid'){$paid=valid_day($b['paid_date']??null);if($paid<'2020-01-01'||$paid>local_day(now_ms()))fail('Ngày đã chi phải từ 2020 đến hôm nay.');}
   if($req===$row['requested_date']&&$paid===$row['paid_date'])fail('Ngày chưa thay đổi.');
   $note=input_text($b['note']??'','Lý do đổi ngày',0,500);$dmy=fn($d)=>$d?implode('/',array_reverse(explode('-',$d))):'—';$parts=[];
   if($req!==$row['requested_date'])$parts[]='Ngày đề nghị '.$dmy($row['requested_date']).' → '.$dmy($req);
   if($paid!==$row['paid_date'])$parts[]='Ngày đã chi '.$dmy($row['paid_date']).' → '.$dmy($paid);
   $a->run('UPDATE {{salary_advances}} SET requested_date=?,paid_date=?,version=version+1 WHERE id=?',[$req,$paid,$id]);
   finance_audit($a,'advance',$id,'date_changed',implode(' · ',$parts).($note!==''?' · '.$note:''));
   return [200,['ok'=>true,'requested_date'=>$req,'paid_date'=>$paid]];
  }
  if($m[2]==='review'){
   if($row['status']!=='pending')fail('Yêu cầu đã được xử lý.',409);
   $status=$b['status']??'';if(!in_array($status,['approved','rejected'],true))fail('Kết quả duyệt không hợp lệ.');
   $note=input_text($b['note']??'','Ghi chú',$status==='rejected'?5:0,1000);
   $a->run('UPDATE {{salary_advances}} SET status=?,reviewed_by=?,reviewed_at=?,review_note=?,version=version+1 WHERE id=?',[$status,$a->user['id'],now_ms(),$note,$id]);finance_audit($a,'advance',$id,$status,$note);return [200,['ok'=>true]];
  }
  if($m[2]==='pay'){
   if($row['status']!=='approved')fail('Chỉ xác nhận chi yêu cầu đã được duyệt và chưa chi.',409);
   if(($b['confirmed']??false)!==true)fail('Cần xác nhận đã thực sự giao/chuyển tiền.');
   $day=valid_day($b['paid_date']??null);if($day<'2020-01-01'||$day>local_day(now_ms())||$day<local_day($row['created_at']))fail('Ngày đã chi phải từ ngày tạo yêu cầu đến hôm nay.');
   $note=input_text($b['note']??'','Ghi chú chi tiền',0,1000);
   $a->run("UPDATE {{salary_advances}} SET status='paid',paid_date=?,paid_by=?,paid_at=?,payment_note=?,version=version+1 WHERE id=?",[$day,$a->user['id'],now_ms(),$note,$id]);finance_audit($a,'advance',$id,'paid',$day.' · '.$note);return [200,['ok'=>true]];
  }
 }
 fail('Không tìm thấy chức năng ứng lương.',404);
}
// Admin và Quản lý luôn được ghi, sửa, xử lý Event log; Nhân viên cần Admin tick "Viết Event Log" trong hồ sơ (chủ dự án chốt 30/10/2026).
// Xóa log chỉ Admin và Quản lý (chủ dự án yêu cầu 30/10/2026).
function log_permissions(App $a): array {
 $full=in_array($a->user['role'],['admin','manager'],true);$delegated=$a->user['role']==='employee'&&(bool)$a->one('SELECT user_id FROM {{event_log_recorders}} WHERE user_id=?',[$a->user['id']]);
 return ['can_record'=>$full||$delegated,'can_manage'=>$full||$delegated,'can_delete'=>$full,'can_grant'=>$a->user['role']==='admin','delegated'=>$delegated];
}
// Điểm KPI khi ghi Event log: [điểm trừ, lần mắc lỗi trong tháng hoặc null]. Luật nặng: điểm cố định của luật.
// Từ 01/12/2026 bỏ mức Nhắc nhở (chủ dự án yêu cầu): offense 1/2/3 → Lỗi 20 / Cảnh cáo 100 / Kỷ luật 300, vi phạm lần đầu là Lỗi.
// 09/12/2026 thêm lại Nhắc nhở dạng chọn tay (offense 0, 0 điểm); không tự gợi ý, không tính vào số lần.
// 09/12/2026 luật nặng cũng linh hoạt: gửi offense 0–3 thì theo mức chọn; không gửi (ô "Theo luật") thì trừ điểm cố định của luật.
// Không gửi offense mà chọn luật thường thì tự đếm số lần trong tháng; không chọn luật, không ghi điểm thì là Lỗi 20.
// Nhật ký chung studio (không gắn nhân viên) không trừ điểm.
function log_points(App $a,?array $rule,array $b,?int $subject,string $day,?string $except=null): array {
 $n=$b['offense']??null;
 $m=substr($day,0,7);$tiers=kpi_tiers($m);
 // Tự nhập số KPI (chủ dự án yêu cầu 09/12/2026): ô "Tự nhập" trong Mức vi phạm gửi custom_points, trừ đúng số đó.
 if(array_key_exists('custom_points',$b)){$c=$b['custom_points'];if(!is_int($c)||$c<1||$c>10000)fail('Số KPI tự nhập cần từ 1 đến 10.000.');if($subject===null)fail('Nhật ký chung studio không trừ điểm. Chọn nhân viên liên quan.');return [$c,null];}
 if($n!==null){if(!is_int($n)||$n<0||$n>3)fail('Chọn mức: Nhắc nhở, Lỗi, Cảnh cáo hoặc Kỷ luật.');return [$tiers[$n],$n];}
 if($rule&&(int)$rule['points']>=rule_setting('kpi_fixed_min',$m))return [(int)$rule['points'],null];
 if($subject===null)return [0,null];
 $d=$b['deduction']??0;
 if($rule&&$d===0){$n=min(3,log_offense_count($a,$subject,$rule['id'],$day,$except)+1);return [$tiers[$n],$n];}
 if($d===0)return [$tiers[1],1];
 if(!is_int($d)||$d<1||$d>10000)fail('Điểm KPI cần là số từ 1 đến 10.000.');
 return [$d,null];
}
// Số lần người này đã bị ghi cùng luật trong tháng của $day (log chờ xác nhận, đã xác nhận, đã xử lý; không tính log đã hủy / đã xóa).
function log_offense_count(App $a,int $user,string $rule,string $day,?string $except=null): int {
 $m=substr($day,0,7);
 return (int)$a->scalar("SELECT COUNT(*) FROM {{event_log}} WHERE user_id=? AND rule_id=? AND event_date>=? AND event_date<=? AND status IN ('pending','confirmed','resolved') AND (offense IS NULL OR offense<>0)".($except?' AND id<>?':''),[$user,$rule,$m.'-01',$m.'-31',...($except?[$except]:[])]);
}
function log_points_note(int $deduction,?int $offense,?array $rule,bool $custom=false): string {
 if($custom)return ' Tự nhập: trừ '.$deduction.' điểm KPI.';
 if($offense===0)return ' Mức Nhắc nhở, không trừ điểm KPI.';
 if($rule&&(int)$rule['points']>=rule_setting('kpi_fixed_min'))return ' Luật nặng '.$rule['code'].': trừ cố định '.$deduction.' điểm KPI.';
 return $offense?' Lần '.$offense.' trong tháng ('.LOG_TIER_NAMES[$offense].'), trừ '.$deduction.' điểm KPI.':'';
}
// Cấp quyền trong hồ sơ nhân viên (chủ dự án yêu cầu 30/10/2026): Viết Event Log, Lên lịch chụp; thêm Sửa Biên bản họp (02/11/2026). Chỉ Admin tick;
// Admin và Quản lý luôn có đủ các quyền nên không giữ dòng cấp quyền cho họ; Makeup không được cấp quyền nào.
const USER_GRANTS=['event_log'=>['event_log_recorders','grant_event_log','revoke_event_log'],'bookings'=>['booking_creators','grant_booking_create','revoke_booking_create'],'meetings'=>['meeting_editors','grant_meeting_edit','revoke_meeting_edit'],'bonus'=>['payroll_bonus_editors','grant_bonus_entry','revoke_bonus_entry'],'booking_delete'=>['booking_deleters','grant_booking_delete','revoke_booking_delete'],'tasks'=>['task_creators','grant_task_create','revoke_task_create'],'cashbook'=>['cashbook_editors','grant_cashbook','revoke_cashbook'],'roles'=>['role_editors','grant_role_edit','revoke_role_edit']];
function user_grants(App $a): array {$out=[];foreach(USER_GRANTS as $k=>[$table])$out[$k]=array_fill_keys(array_map('intval',array_column($a->all('SELECT user_id FROM {{'.$table.'}}'),'user_id')),true);return $out;}
function save_user_grants(App $a,int $id,string $role,mixed $grants): void {
 if(!is_array($grants))fail('Cấp quyền không hợp lệ.');
 foreach(USER_GRANTS as $k=>[$table,$grant,$revoke]){
  // Giao diện cũ (chưa có ô mới) không gửi khóa này: giữ nguyên quyền đang có, trừ khi không còn là Nhân viên.
  if(!array_key_exists($k,$grants)&&$role==='employee')continue;
  if(array_key_exists($k,$grants)&&!is_bool($grants[$k]))fail('Cấp quyền không hợp lệ.');
  $had=(bool)$a->one('SELECT user_id FROM {{'.$table.'}} WHERE user_id=?',[$id]);$want=$role==='employee'&&($grants[$k]??false);if($want===$had)continue;
  if($want)$a->run('INSERT INTO {{'.$table.'}} VALUES(?,?,?)',[$id,$a->user['id'],now_ms()]);else $a->run('DELETE FROM {{'.$table.'}} WHERE user_id=?',[$id]);
  if($role==='employee')$a->audit($id,$want?$grant:$revoke);
 }
}
// Người được cấp quyền (không phải Admin) sửa, bổ sung, xử lý hoặc hủy log ghi về chính mình: không áp dụng ngay,
// tạo yêu cầu kèm nội dung trước/sau; Quản lý hoặc Admin khác duyệt mới áp dụng (chủ dự án chốt 29/10/2026).
const LOG_STATUS_LABELS=['pending'=>'Chờ xác nhận','confirmed'=>'Đã xác nhận','resolved'=>'Đã xử lý','void'=>'Đã hủy','historical'=>'Log lưu trữ','deleted'=>'Đã xóa'];
const LOG_CATEGORY_LABELS=['missing_punch'=>'Quên chấm công','late'=>'Đi trễ','early_out'=>'Về sớm','absence'=>'Vắng ca','customer'=>'Khách hàng','task'=>'Công việc','other'=>'Khác'];
const LOG_CHANGE_LABELS=['edit'=>'Chỉnh sửa nội dung','classify'=>'Bổ sung ngày / nhân viên','resolve'=>'Xử lý / hủy log','delete'=>'Xóa log'];
function log_needs_approval(App $a,array $row): bool {return $a->user['role']!=='admin'&&$row['user_id']!==null&&(int)$row['user_id']===(int)$a->user['id'];}
function log_person(App $a,?int $id): string {return $id?(string)$a->scalar('SELECT name FROM {{users}} WHERE id=?',[$id]):'Chưa gắn nhân viên';}
function log_change_text(array $fields): string {return implode('; ',array_map(fn($k,$v)=>$k.': '.$v,array_keys($fields),$fields));}
function log_request_change(App $a,array $row,string $action,array $b,array $before,array $after): array {
 if($a->one("SELECT id FROM {{event_log_change_requests}} WHERE event_log_id=? AND status='pending'",[$row['id']]))fail('Log này đã có yêu cầu đang chờ Quản lý duyệt.',409);
 $id=uuid_v4();unset($b['version']);
 $a->run("INSERT INTO {{event_log_change_requests}}(id,event_log_id,action,payload_json,before_json,after_json,base_version,requested_by,requested_at,status,review_note) VALUES(?,?,?,?,?,?,?,?,?,'pending','')",[$id,$row['id'],$action,json_encode($b,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),json_encode($before,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),json_encode($after,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),$row['version'],$a->user['id'],now_ms()]);
 finance_audit($a,'log',$row['id'],'change_requested',LOG_CHANGE_LABELS[$action].' · chờ Quản lý duyệt | Trước: '.log_change_text($before).' | Sau: '.log_change_text($after));
 return [202,['pending_approval'=>true,'request_id'=>$id]];
}
function log_change_routes(App $a,string $path,array $b,string $method): ?array {
 if(!preg_match('~^/event-log/requests/([a-f0-9-]{36})/(approve|reject|cancel)$~D',$path,$m)||$method!=='POST')return null;
 $req=$a->one('SELECT * FROM {{event_log_change_requests}} WHERE id=?',[entry_uuid($m[1])]);if(!$req)fail('Không tìm thấy yêu cầu.',404);if($req['status']!=='pending')fail('Yêu cầu đã được xử lý.',409);
 $note=input_text($b['note']??'','Ghi chú',$m[2]==='reject'?5:0,1000);$label=LOG_CHANGE_LABELS[$req['action']]??$req['action'];
 $close=fn(string $status)=>$a->run('UPDATE {{event_log_change_requests}} SET status=?,reviewed_by=?,reviewed_at=?,review_note=? WHERE id=?',[$status,$a->user['id'],now_ms(),$note,$req['id']]);
 if($m[2]==='cancel'){if($req['requested_by']!==$a->user['id'])fail('Chỉ người gửi được rút yêu cầu.',403);$close('cancelled');finance_audit($a,'log',$req['event_log_id'],'change_cancelled','Rút yêu cầu '.$label.($note!==''?' | '.$note:''));return [200,['ok'=>true]];}
 if(!in_array($a->user['role'],['admin','manager'],true))fail('Chỉ Quản lý hoặc Admin được duyệt yêu cầu sửa/hủy log.',403);
 if($req['requested_by']===$a->user['id'])fail('Không được tự duyệt yêu cầu của mình.',403);
 if($m[2]==='reject'){$close('rejected');finance_audit($a,'log',$req['event_log_id'],'change_rejected','Từ chối '.$label.' | '.$note);return [200,['ok'=>true]];}
 $row=$a->one('SELECT * FROM {{event_log}} WHERE id=?',[$req['event_log_id']]);if(!$row)fail('Không tìm thấy sự việc.',404);
 if($row['version']!==$req['base_version'])fail('Log đã thay đổi sau khi gửi yêu cầu. Hãy từ chối để người gửi tạo lại.',409);
 $requester=$a->one("SELECT * FROM {{users}} WHERE id=? AND archived=0 AND status!='inactive'",[$req['requested_by']]);if(!$requester)fail('Người gửi đã nghỉ. Hãy từ chối yêu cầu.',409);
 // Áp dụng đúng thao tác người gửi đã yêu cầu (vẫn kiểm tra quyền và dữ liệu của họ), rồi ghi người duyệt.
 $approver=$a->user;$a->user=$requester;
 try{log_routes($a,'/event-log/'.$row['id'].'/'.$req['action'],json_decode($req['payload_json'],true,32,JSON_THROW_ON_ERROR)+['version'=>$req['base_version']],'POST',true);}finally{$a->user=$approver;}
 $close('approved');finance_audit($a,'log',$req['event_log_id'],'change_approved','Duyệt '.$label.' của '.$requester['name'].($note!==''?' | '.$note:''));
 return [200,['ok'=>true]];
}
function log_change_requests(App $a): array {
 $approver=in_array($a->user['role'],['admin','manager'],true);
 $rows=$a->all("SELECT c.id,c.event_log_id,c.action,c.before_json,c.after_json,c.requested_by,c.requested_at,u.name requester_name,l.description,l.event_date,(SELECT name FROM {{users}} WHERE id=l.user_id) subject_name FROM {{event_log_change_requests}} c JOIN {{users}} u ON u.id=c.requested_by JOIN {{event_log}} l ON l.id=c.event_log_id WHERE c.status='pending'".($approver?'':' AND c.requested_by=?').' ORDER BY c.requested_at',$approver?[]:[$a->user['id']]);
 foreach($rows as &$r){$r['before']=json_decode($r['before_json'],true);$r['after']=json_decode($r['after_json'],true);unset($r['before_json'],$r['after_json']);$r['can_review']=$approver&&$r['requested_by']!==$a->user['id'];}unset($r);
 return $rows;
}
// ===== Lưu ý cuối tháng (yêu cầu 24/12/2026): tick log cần xem xét, cuối tháng bấm Tổng hợp thì ra đúng các log đó =====
// Người ghi được log thì tick được; nhân viên được cấp quyền không gỡ tick log ghi về chính mình; chỉ Admin/Quản lý đánh dấu đã xem xét. Không đổi điểm KPI.
function log_mark(App $a,string $id,bool $on): void {
 if($on){if($a->run('INSERT IGNORE INTO {{event_log_marks}}(event_log_id,marked_by,marked_at) VALUES(?,?,?)',[$id,$a->user['id'],now_ms()])->rowCount())finance_audit($a,'log',$id,'marked','Lưu ý cuối tháng');}
 elseif($a->run('DELETE FROM {{event_log_marks}} WHERE event_log_id=?',[$id])->rowCount())finance_audit($a,'log',$id,'unmarked','Bỏ lưu ý cuối tháng');
}
function log_mark_open(App $a): array {
 $month=substr(local_day(now_ms()),0,7);$r=$a->one("SELECT COALESCE(SUM(LEFT(r.event_date,7)=?),0) month,COALESCE(SUM(LEFT(r.event_date,7)<?),0) old FROM {{event_log_marks}} k JOIN {{event_log}} r ON r.id=k.event_log_id WHERE k.done_at IS NULL AND r.status NOT IN ('deleted','void')",[$month,$month]);
 return ['month'=>(int)$r['month'],'old'=>(int)$r['old']];
}
function log_mark_routes(App $a,string $path,array $b,string $method,array $perms): ?array {
 $full=in_array($a->user['role'],['admin','manager'],true);
 if($path==='/event-log/marks'&&$method==='GET'){
  if(!$perms['can_manage'])fail('Bạn chưa được cấp quyền Event log.',403);$month=valid_month($_GET['month']??null);
  $rows=$a->all("SELECT r.*,u.name,u.employee_code,u.role,k.marked_at,k.done_at mark_done_at,k.done_note mark_done_note,(SELECT name FROM {{users}} WHERE id=k.done_by) mark_done_name,(SELECT name FROM {{users}} WHERE id=k.marked_by) marked_name,(SELECT name FROM {{users}} WHERE id=r.created_by) creator_name,(SELECT name FROM {{users}} WHERE id=r.updated_by) updater_name FROM {{event_log_marks}} k JOIN {{event_log}} r ON r.id=k.event_log_id LEFT JOIN {{users}} u ON u.id=r.user_id WHERE r.status!='deleted' AND LEFT(r.event_date,7)=? ORDER BY r.event_date,r.created_at,r.id",[$month]);
  // Tháng khác còn log chưa xem xét, để không bỏ sót.
  $other=$a->all("SELECT LEFT(r.event_date,7) month,COUNT(*) n FROM {{event_log_marks}} k JOIN {{event_log}} r ON r.id=k.event_log_id WHERE k.done_at IS NULL AND r.status NOT IN ('deleted','void') AND LENGTH(r.event_date)>=7 AND LEFT(r.event_date,7)<>? GROUP BY month ORDER BY month",[$month]);
  return [200,['month'=>$month,'rows'=>$rows,'other'=>$other,'can_review'=>$full]];
 }
 if(preg_match('~^/event-log/([a-f0-9-]{36})/(mark|mark-done)$~D',$path,$m)&&$method==='POST'){
  if(!$perms['can_manage'])fail('Bạn chưa được cấp quyền chỉnh sửa Event log.',403);$on=$b['on']??null;if(!is_bool($on))fail('Thao tác không hợp lệ.');
  $row=$a->one('SELECT id,user_id,status FROM {{event_log}} WHERE id=?',[entry_uuid($m[1])]);if(!$row||$row['status']==='deleted')fail('Không tìm thấy sự việc.',404);
  if($m[2]==='mark'){if(!$on&&!$full&&(int)$row['user_id']===(int)$a->user['id'])fail('Log ghi về bạn: chỉ Quản lý hoặc Admin bỏ lưu ý được.',403);log_mark($a,$row['id'],$on);return [200,['ok'=>true]];}
  if(!$full)fail('Chỉ Admin hoặc Quản lý đánh dấu đã xem xét.',403);$note=input_text($b['note']??'','Kết quả xem xét',0,500);
  if(!$a->one('SELECT event_log_id FROM {{event_log_marks}} WHERE event_log_id=?',[$row['id']]))fail('Log này không còn lưu ý cuối tháng.',409);
  $a->run('UPDATE {{event_log_marks}} SET done_by=?,done_at=?,done_note=? WHERE event_log_id=?',$on?[$a->user['id'],now_ms(),$note,$row['id']]:[null,null,'',$row['id']]);
  finance_audit($a,'log',$row['id'],$on?'mark_done':'mark_reopen',$on?($note!==''?$note:'Đã xem xét'):'Mở lại để xem xét');return [200,['ok'=>true]];
 }
 return null;
}
function log_routes(App $a,string $path,array $b,string $method,bool $approved=false): ?array {
 if($path!=='/event-log'&&!str_starts_with($path,'/event-log/'))return null;
 if($r=log_change_routes($a,$path,$b,$method))return $r;
 $perms=log_permissions($a);$manage=$perms['can_manage'];if($r=log_mark_routes($a,$path,$b,$method,$perms))return $r;
 if($path==='/event-log/source'&&$method==='GET'){$file=__DIR__.'/legacy-event-log.pdf';if(!is_file($file))fail('Chưa có PDF gốc.',404);header('Content-Type: application/pdf');header('Content-Disposition: inline; filename="EVENT-LOG-STUDIO.pdf"');readfile($file);exit;}
 if(preg_match('~^/event-log/([a-f0-9-]{36})/classify$~D',$path,$m)&&$method==='POST'){
  if(!$manage)fail('Chỉ Admin, Quản lý hoặc nhân viên được Admin cấp quyền mới được chỉnh sửa Event log.',403);$row=$a->one('SELECT * FROM {{event_log}} WHERE id=?',[$m[1]]);if(!$row||$row['status']==='deleted')fail('Không tìm thấy log.',404);entry_version($b,$row);if(!in_array($row['status'],['pending','historical'],true))fail('Chỉ bổ sung thông tin cho log chưa xác nhận hoặc log lưu trữ.',409);
  $subject=$b['user_id']??null;if($subject!==null){if(!is_int($subject))fail('Nhân viên không hợp lệ.');if(!$a->one("SELECT id FROM {{users}} WHERE id=? AND role='employee'",[$subject]))fail('Chỉ gắn log cho tài khoản Nhân viên.');}
  $precision=$b['date_precision']??'';if(!in_array($precision,['day','month','unknown'],true))fail('Độ chính xác ngày không hợp lệ.');
  $day=$precision==='day'?valid_day($b['event_date']??null):($precision==='month'?valid_month($b['event_date']??null):'');if($day&&$day>local_day(now_ms()))fail('Ngày không được ở tương lai.');
  $note=input_text($b['note']??null,'Lý do bổ sung',5,1000);
  if(!$approved&&log_needs_approval($a,$row))return log_request_change($a,$row,'classify',$b,['Ngày'=>$row['event_date']?:'Chưa xác định','Nhân viên'=>log_person($a,$row['user_id'])],['Ngày'=>$day?:'Chưa xác định','Nhân viên'=>log_person($a,$subject),'Lý do'=>$note]);
  $a->run("UPDATE {{event_log}} SET user_id=?,event_date=?,date_precision=?,end_month='',updated_by=?,updated_at=?,version=version+1 WHERE id=?",[$subject,$day,$precision,$a->user['id'],now_ms(),$row['id']]);
  $beforeName=$row['user_id']?$a->scalar('SELECT name FROM {{users}} WHERE id=?',[$row['user_id']]):'Chưa gắn nhân viên';$afterName=$subject?$a->scalar('SELECT name FROM {{users}} WHERE id=?',[$subject]):'Chưa gắn nhân viên';finance_audit($a,'log',$row['id'],'classified','Ngày: '.($row['event_date']?:'Chưa xác định').' → '.($day?:'Chưa xác định').' | Nhân viên: '.$beforeName.' → '.$afterName.' | '.$note);return [200,['ok'=>true]];
 }
 if($path==='/event-log/recorders'&&$method==='POST'){
  $a->requireAdmin();if(!is_int($b['user_id']??null)||!is_bool($b['enabled']??null))fail('Quyền ghi Event log không hợp lệ.');
  $target=$a->target($b['user_id']);if($target['role']!=='employee')fail('Admin và Quản lý luôn có quyền chỉnh sửa Event log.');
  if($b['enabled'])$a->run('INSERT INTO {{event_log_recorders}} VALUES(?,?,?) ON DUPLICATE KEY UPDATE granted_by=VALUES(granted_by),granted_at=VALUES(granted_at)',[$target['id'],$a->user['id'],now_ms()]);else $a->run('DELETE FROM {{event_log_recorders}} WHERE user_id=?',[$target['id']]);
  $a->audit($target['id'],$b['enabled']?'grant_event_log':'revoke_event_log');return [200,['ok'=>true]];
 }
 if($path==='/event-log'&&$method==='POST'){
  if(!$perms['can_record'])fail('Bạn chưa được cấp quyền ghi Event log.',403);
  $id=entry_uuid($b['id']??null);$day=valid_day($b['event_date']??null);if($day<'2020-01-01'||$day>local_day(now_ms()))fail('Ngày sự việc không được ở tương lai.');
  $subject=$b['user_id']??null;if($subject!==null){if(!is_int($subject))fail('Nhân viên không hợp lệ.');$target=$a->one("SELECT id,role FROM {{users}} WHERE id=? AND archived=0 AND status!='inactive' AND role='employee'",[$subject]);if(!$target)fail('Chỉ ghi Event log cho tài khoản Nhân viên đang làm.');}
  $rule=function_exists('studio_rule_pick')?studio_rule_pick($a,$b):null;
  [$deduction,$offense]=log_points($a,$rule,$b,$subject,$day);if($subject===null&&$deduction!==0)fail($rule?'Nhật ký chung studio không trừ điểm. Chọn nhân viên liên quan để áp luật '.$rule['code'].'.':'Nhật ký chung studio chỉ ghi nhận, không trừ điểm.');
  $category=$b['category']??'';if(!is_string($category)||!isset(rule_list('log_categories')[$category]))fail('Loại sự việc không hợp lệ.');
  $description=input_text($b['description']??null,'Nội dung sự việc',5,2000);$existing=$a->one('SELECT * FROM {{event_log}} WHERE id=?',[$id]);
  if($existing){if($existing['created_by']===$a->user['id']&&$existing['user_id']===$subject&&$existing['event_date']===$day&&$existing['category']===$category&&$existing['points']===-$deduction&&$existing['description']===$description)return [200,['id'=>$id,'already_saved'=>true]];fail('Mã sự việc đã được sử dụng.',409);}
  $status=$manage?'confirmed':'pending';$a->run("INSERT INTO {{event_log}}(id,user_id,event_date,category,description,rule_id,rule_code,rule_name,points,offense,status,created_by,created_at,updated_by,updated_at,resolution) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,'')",[$id,$subject,$day,$category,$description,$rule['id']??null,$rule['code']??'',$rule['name']??'',-$deduction,$offense,$status,$a->user['id'],now_ms(),$a->user['id'],now_ms()]);
  if(function_exists('tg_notify_group')){if(tg_notify_group($b))tg_group_queue($a,'log',$id);if($subject!==null)tg_dm_queue($a,'logdm',$id);}
  finance_audit($a,'log',$id,'created','Ghi nhận bởi người được cấp quyền chỉnh sửa Event log.'.log_points_note($deduction,$offense,$rule,array_key_exists('custom_points',$b)));if(($b['month_mark']??false)===true)log_mark($a,$id,true);
  // Tường trình: gắn bản nhân viên tự nộp vào log vừa tạo, hoặc người ghi log up luôn bản giấy của nhân viên liên quan.
  if(($b['statement_id']??null)!==null){$a->requireManager();statement_link($a,$b['statement_id'],$id);}
  elseif(($b['statement']??null)!==null){if(!is_array($b['statement']))fail('Tường trình không hợp lệ.');if($subject===null)fail('Chọn nhân viên liên quan để kèm bản tường trình.');statement_proxy($a,$id,$subject,$b['statement']);}
  return [201,['id'=>$id,'status'=>$status]];
 }
 // Gợi ý ô Lần mắc lỗi khi chọn nhân viên + luật trên form ghi Event log: đã bị ghi luật này bao nhiêu lần trong tháng.
 if($path==='/event-log/offenses'&&$method==='GET'){
  if(!$perms['can_record'])fail('Bạn chưa được cấp quyền ghi Event log.',403);
  if(!ctype_digit((string)($_GET['user_id']??'')))fail('Nhân viên không hợp lệ.');
  $rule=studio_rule_pick($a,['rule_id'=>(string)($_GET['rule_id']??'')]);if(!$rule)fail('Chọn luật.');
  $day=valid_day(($_GET['day']??'')?:local_day(now_ms()));
  return [200,['count'=>log_offense_count($a,(int)$_GET['user_id'],$rule['id'],$day),'month'=>substr($day,0,7),'fixed'=>(int)$rule['points']>=rule_setting('kpi_fixed_min',substr($day,0,7))]];
 }
 if($path==='/event-log'&&$method==='GET'){
  [$start,$end]=finance_range();$period=$_GET['period']??'month';if(!in_array($period,['all','month','unknown'],true))fail('Khoảng lịch sử không hợp lệ.');$params=[];$where="r.status!='deleted'";if($period==='unknown')$where.=" AND r.date_precision='unknown'";elseif($period==='month'){if(!empty($_GET['date'])){$where.=" AND ((r.date_precision='day' AND r.event_date=?) OR (r.date_precision='day_range' AND r.event_date<=? AND r.end_date>=?))";$params=[$start,$start,$start];}else{$month=substr($start,0,7);$where.=" AND ((r.date_precision='day' AND r.event_date>=? AND r.event_date<=?) OR (r.date_precision='day_range' AND r.event_date<=? AND r.end_date>=?) OR (r.date_precision IN ('month','range') AND r.event_date<=? AND (CASE WHEN r.end_month='' THEN r.event_date ELSE r.end_month END)>=?))";$params=[$start,$end,$end,$start,$month,$month];}}
  if(!empty($_GET['user_id'])){if(!ctype_digit((string)$_GET['user_id']))fail('Nhân viên không hợp lệ.');$where.=' AND r.user_id=?';$params[]=(int)$_GET['user_id'];}
  $status=$_GET['status']??'';if($status!==''){if(!in_array($status,['pending','confirmed','resolved','void','historical'],true))fail('Trạng thái không hợp lệ.');$where.=' AND r.status=?';$params[]=$status;}
  $q=input_text($_GET['q']??'','Từ khóa',0,200);if($q!==''){$where.=' AND (r.description LIKE ? OR r.related_names LIKE ? OR r.source_label LIKE ? OR EXISTS(SELECT 1 FROM {{users}} person WHERE person.id=r.user_id AND person.name LIKE ?))';$params=[...$params,'%'.$q.'%','%'.$q.'%','%'.$q.'%','%'.$q.'%'];}
  $page=finance_page();$per=(int)($_GET['per_page']??100);if(!in_array($per,[10,20,50,100],true))fail('Số dòng mỗi trang không hợp lệ.');$summary=$a->one("SELECT COUNT(*) total,COALESCE(SUM(CASE WHEN r.status='pending' THEN 1 ELSE 0 END),0) pending,COALESCE(SUM(CASE WHEN r.status IN ('confirmed','resolved') THEN -r.points ELSE 0 END),0) deduction_points FROM {{event_log}} r WHERE ".$where,$params);
  $rows=$a->all('SELECT r.*,u.name,u.employee_code,u.role,(SELECT name FROM {{users}} WHERE id=r.created_by) creator_name,(SELECT name FROM {{users}} WHERE id=r.updated_by) updater_name,(SELECT c.action FROM {{event_log_change_requests}} c WHERE c.event_log_id=r.id AND c.status=\'pending\' LIMIT 1) pending_change'.($manage?',k.marked_at,k.done_at mark_done_at':'').' FROM {{event_log}} r LEFT JOIN {{users}} u ON u.id=r.user_id LEFT JOIN {{event_log_marks}} k ON k.event_log_id=r.id WHERE '.$where.' ORDER BY r.event_date DESC,r.created_at DESC,r.id LIMIT '.$per.' OFFSET '.(($page-1)*$per),$params);
  if(function_exists('statements_by_log')){$st=statements_by_log($a,array_column($rows,'id'));foreach($rows as &$x)$x['statements']=$st[$x['id']]??[];unset($x);}
  $byPerson=$a->all("SELECT r.user_id,u.name,COUNT(*) total,COALESCE(SUM(CASE WHEN r.status IN ('confirmed','resolved') THEN -r.points ELSE 0 END),0) deduction_points FROM {{event_log}} r LEFT JOIN {{users}} u ON u.id=r.user_id WHERE ".$where.' GROUP BY r.user_id,u.name ORDER BY u.name',$params);
  $people=finance_people($a,true);
  $recorders=$perms['can_grant']?array_column($a->all('SELECT user_id FROM {{event_log_recorders}}'),'user_id'):[];
  return [200,['rows'=>$rows,'summary'=>$summary,'by_person'=>$byPerson,'people'=>$people,'recorders'=>$recorders,'change_requests'=>log_change_requests($a),'marks'=>$manage?log_mark_open($a):null,'statements'=>function_exists('statement_box')?statement_box($a):null,'permissions'=>$perms+['can_approve'=>in_array($a->user['role'],['admin','manager'],true),'group_chat'=>function_exists('tg_group_chat')&&tg_group_chat($a)!==null],'page'=>$page,'per_page'=>$per,'total'=>(int)$summary['total'],'start'=>$start,'end'=>$end,'period'=>$period]];
 }
 if(preg_match('~^/event-log/([a-f0-9-]{36})/edit$~D',$path,$m)&&$method==='POST'){
  if(!$manage)fail('Chỉ Admin, Quản lý hoặc nhân viên được Admin cấp quyền mới được chỉnh sửa Event log.',403);
  $row=$a->one('SELECT * FROM {{event_log}} WHERE id=?',[$m[1]]);if(!$row||$row['status']==='deleted')fail('Không tìm thấy sự việc.',404);entry_version($b,$row);
  $description=input_text($b['description']??null,'Nội dung sự việc',5,2000);$note=input_text($b['note']??null,'Lý do chỉnh sửa',5,1000);$category=$b['category']??'';if(!is_string($category)||!isset(rule_list('log_categories',true)[$category]))fail('Loại sự việc không hợp lệ.');
  if(!$approved&&log_needs_approval($a,$row))return log_request_change($a,$row,'edit',$b,['Loại'=>rule_list('log_categories',true)[$row['category']]??$row['category'],'Nội dung'=>$row['description']],['Loại'=>rule_list('log_categories',true)[$category],'Nội dung'=>$description,'Lý do'=>$note]);
  $a->run('UPDATE {{event_log}} SET description=?,category=?,updated_by=?,updated_at=?,version=version+1 WHERE id=?',[$description,$category,$a->user['id'],now_ms(),$row['id']]);
  finance_audit($a,'log',$row['id'],'edited',$note.' | Loại: '.$row['category'].' → '.$category.' | Nội dung trước: '.$row['description'].' | Nội dung sau: '.$description);return [200,['ok'=>true]];
 }
 if(preg_match('~^/event-log/([a-f0-9-]{36})/(resolve|audit)$~D',$path,$m)){
  $id=entry_uuid($m[1]);$row=$a->one('SELECT * FROM {{event_log}} WHERE id=?',[$id]);if(!$row||$row['status']==='deleted')fail('Không tìm thấy sự việc.',404);
  if($m[2]==='audit'&&$method==='GET')return [200,['rows'=>$a->all('SELECT h.*,u.name actor_name FROM {{event_log_audit}} h JOIN {{users}} u ON u.id=h.actor_id WHERE event_log_id=? ORDER BY h.time,h.id',[$id])]];
  if($m[2]==='resolve'&&$method==='POST'){
   if(!$manage)fail('Chỉ Admin, Quản lý hoặc nhân viên được Admin cấp quyền mới được chỉnh sửa Event log.',403);entry_version($b,$row);
   $status=$b['status']??'';$allowed=match($row['status']){'pending'=>['confirmed','void'],'historical'=>['confirmed','void'],'confirmed'=>['resolved','void'],'resolved'=>['void'],default=>[]};
   if(!in_array($status,$allowed,true))fail('Trạng thái sự việc đã thay đổi hoặc thao tác không hợp lệ.',409);
   if($row['created_by']===$a->user['id']&&$row['status']==='pending')fail('Không được tự xác nhận nhật ký đã gửi của mình.',403);
   $note=input_text($b['note']??null,'Ghi chú xử lý',5,2000);
   $points=$row['points'];$offense=isset($row['offense'])?(int)$row['offense']:null;$rule=null;if($status==='confirmed'&&function_exists('studio_rule_pick'))$rule=studio_rule_pick($a,$b);
   if($status==='confirmed'&&($rule||array_key_exists('offense',$b)||array_key_exists('deduction',$b)||array_key_exists('custom_points',$b))){[$d,$offense]=log_points($a,$rule,$b,$row['user_id'],strlen((string)$row['event_date'])===10?$row['event_date']:local_day(now_ms()),$row['id']);if($row['user_id']===null&&$d!==0)fail('Nhật ký chung studio không trừ điểm.');$points=-$d;}
   if(!$approved&&log_needs_approval($a,$row))return log_request_change($a,$row,'resolve',$b,['Trạng thái'=>LOG_STATUS_LABELS[$row['status']]??$row['status'],'Điểm KPI'=>abs($row['points']),'Luật'=>$row['rule_code']?:'—'],['Trạng thái'=>LOG_STATUS_LABELS[$status],'Điểm KPI'=>abs($points),'Luật'=>$rule['code']??($row['rule_code']?:'—'),'Giải trình'=>$note]);
   $a->run('UPDATE {{event_log}} SET status=?,points=?,offense=?,resolution=?,rule_id=COALESCE(?,rule_id),rule_code=COALESCE(?,rule_code),rule_name=COALESCE(?,rule_name),updated_by=?,updated_at=?,version=version+1 WHERE id=?',[$status,$points,$offense,$note,$rule['id']??null,$rule['code']??null,$rule['name']??null,$a->user['id'],now_ms(),$id]);finance_audit($a,'log',$id,$status,$note.($rule?' | Luật: '.$rule['code'].' · '.$rule['name']:'').($points!==$row['points']?' | Điểm: '.$row['points'].' → '.$points:'').($offense!==null&&$offense!==(isset($row['offense'])?(int)$row['offense']:null)?($offense===0?' | Mức Nhắc nhở':' | Lần '.$offense.' trong tháng ('.LOG_TIER_NAMES[$offense].')'):''));return [200,['ok'=>true]];
  }
 }
 // Xóa log: ẩn khỏi danh sách và không tính KPI, vẫn giữ dòng và lịch sử. Gỡ liên kết đối soát chấm công / nghỉ gấp để ghi lại được.
 if(preg_match('~^/event-log/([a-f0-9-]{36})/delete$~D',$path,$m)&&$method==='POST'){
  if(!$perms['can_delete'])fail('Chỉ Admin hoặc Quản lý được xóa Event log.',403);
  $row=$a->one('SELECT * FROM {{event_log}} WHERE id=?',[$m[1]]);if(!$row||$row['status']==='deleted')fail('Không tìm thấy sự việc hoặc log đã bị xóa.',404);entry_version($b,$row);
  $note=input_text($b['note']??null,'Lý do xóa',5,1000);
  if(!$approved&&log_needs_approval($a,$row))return log_request_change($a,$row,'delete',$b,['Trạng thái'=>LOG_STATUS_LABELS[$row['status']]??$row['status'],'Điểm KPI'=>abs($row['points'])],['Trạng thái'=>LOG_STATUS_LABELS['deleted'],'Điểm KPI'=>0,'Lý do'=>$note]);
  $a->run("UPDATE {{event_log}} SET status='deleted',updated_by=?,updated_at=?,version=version+1 WHERE id=?",[$a->user['id'],now_ms(),$row['id']]);
  $a->run("UPDATE {{event_log_change_requests}} SET status='rejected',reviewed_by=?,reviewed_at=?,review_note='Log đã bị xóa.' WHERE event_log_id=? AND status='pending'",[$a->user['id'],now_ms(),$row['id']]);
  $links=array_column($a->all('SELECT source_key FROM {{attendance_issue_links}} WHERE event_log_id=?',[$row['id']]),'source_key');if($links)$a->run('DELETE FROM {{attendance_issue_links}} WHERE event_log_id=?',[$row['id']]);
  finance_audit($a,'log',$row['id'],'deleted',$note.' | Trạng thái trước: '.(LOG_STATUS_LABELS[$row['status']]??$row['status']).' | Điểm KPI: '.abs($row['points']).($links?' | Gỡ liên kết đối soát: '.implode(', ',$links):''));return [200,['ok'=>true]];
 }
 fail('Không tìm thấy chức năng Event log.',404);
}
function people_finance_routes(App $a,string $path,array $b,string $method): ?array {
 return cashbook_routes($a,$path,$b,$method)??rule_settings_routes($a,$path,$b,$method)??advance_routes($a,$path,$b,$method)??payroll_bonus_routes($a,$path,$b,$method)??log_routes($a,$path,$b,$method);
}

function load_legacy_event_log(App $a): void {
 $file=__DIR__.'/legacy-event-log.json';if(!is_file($file))return;
 $meta='legacy_log_import_202510_v3';if($a->meta($meta)==='done')return;
 $admin=$a->one("SELECT id FROM {{users}} WHERE role='admin' AND archived=0 ORDER BY id LIMIT 1");if(!$admin)return;
 $data=json_decode(file_get_contents($file),true,64,JSON_THROW_ON_ERROR);if(($data['format']??'')!=='anhgau-legacy-log-v1')return;
 $a->tx(function()use($a,$data,$admin,$meta){
  if($a->meta($meta)==='done')return;
  foreach($data['entries'] as $r){$old=$a->one('SELECT * FROM {{event_log}} WHERE source_ref=?',[$r['source_ref']]);if($old){
   if(!$a->one("SELECT id FROM {{event_log_audit}} WHERE event_log_id=? AND action='classified'",[$old['id']])){
    $a->run('UPDATE {{event_log}} SET event_date=?,date_precision=?,original_date=?,end_month=?,end_date=?,version=version+1 WHERE id=?',[$r['event_date'],$r['date_precision'],$r['original_date'],$r['end_month'],$r['end_date'],$old['id']]);
    finance_audit_actor($a,$old['id'],$admin['id'],'source_date_refined',$r['date_note']);
    if($old['status']==='pending'&&$old['points']===0&&!$a->one("SELECT id FROM {{event_log_audit}} WHERE event_log_id=? AND action IN ('confirmed','resolved','void')",[$old['id']]))$a->run("UPDATE {{event_log}} SET status='historical' WHERE id=?",[$old['id']]);
   }continue;}
   $id=$r['id'];$a->run("INSERT INTO {{event_log}}(id,user_id,event_date,category,description,source_ref,source_label,date_precision,original_date,end_month,end_date,related_names,points,status,created_by,created_at,updated_by,updated_at,resolution) VALUES(?,NULL,?,'other',?,?,?,?,?,?,?,?,0,'historical',?,?,?,?,?)",[$id,$r['event_date'],$r['description'],$r['source_ref'],$r['source_label'],$r['date_precision'],$r['original_date'],$r['end_month'],$r['end_date'],$r['related_names'],$admin['id'],now_ms(),$admin['id'],now_ms(),'Nhập từ tài liệu lịch sử; chưa xác minh sự việc, danh tính viết tắt hoặc điểm KPI.']);
   finance_audit_actor($a,$id,$admin['id'],'legacy_import','Nhập nguyên nội dung mục '.$r['number'].' từ PDF. '.$r['date_note']);
  }
  $a->meta($meta,'done');
 });
}
function finance_audit_actor(App $a,string $id,int $actor,string $action,string $note): void {
 $a->run('INSERT INTO {{event_log_audit}}(event_log_id,actor_id,action,note,time) VALUES(?,?,?,?,?)',[$id,$actor,$action,$note,now_ms()]);
}

// ===== Đợt 4 (chủ dự án yêu cầu 09/12/2026): gói chụp, nhóm thưởng (kèm cách chia Tip), thợ mặc định. Lưu meta, ghi rule_settings_log. =====
const RULE_EXTRA_LOG=['booking_packages'=>'Gói chụp','payroll_groups'=>'Nhóm thưởng','booking_default_marks'=>'Thợ mặc định','bonus_self'=>'Tự ghi thưởng'];
// Người đang là thợ mặc định (theo tên ghép trên lịch) để popup Thợ mặc định chọn sẵn đúng người (sửa 10/12/2026: trước đó chưa có mốc thì chọn sẵn người đầu danh sách).
function default_staff_id(App $a,string $alias): int {return $alias===''?0:(int)($a->scalar("SELECT m.user_id FROM {{booking_aliases}} m JOIN {{users}} u ON u.id=m.user_id WHERE m.alias_label=? AND u.archived=0 ORDER BY m.user_id LIMIT 1",[$alias])?:0);}
function rule_settings_extra(App $a): array {
 $profiles=payroll_profiles($a);$staff=array_map(fn($p)=>['id'=>(int)$p['id'],'name'=>$p['name'],'group'=>$profiles[(int)$p['id']]??'photo','alias'=>(string)($a->scalar('SELECT alias_label FROM {{booking_aliases}} WHERE user_id=? ORDER BY alias_label LIMIT 1',[$p['id']])?:'')],finance_people($a));
 $names=array_column($staff,'name','id');$fallback=booking_default_staff($a,'0000-00-00');
 return ['bonus_self'=>bonus_self_config($a),'packages'=>booking_packages(),'default_minutes'=>BOOKING_DEFAULT_MINUTES,'pay_groups'=>array_map(fn($k,$g)=>['key'=>$k]+$g+['count'=>count(array_filter($staff,fn($p)=>$p['group']===$k))],array_keys(payroll_groups()),payroll_groups()),'group_kinds'=>PAYROLL_GROUP_KINDS,
  'staff'=>$staff,'default_staff'=>['base'=>$fallback,'marks'=>array_map(fn($m)=>$m+['main_name'=>$names[$m['main']]??'','support_name'=>$names[$m['support']]??''],booking_default_marks()),'today'=>($today=booking_default_staff($a))+['main'=>default_staff_id($a,$today['main_alias']),'support'=>default_staff_id($a,$today['support_alias'])]]];
}
function rule_extra_log(App $a,string $key,string $text,string $note,int $now): void {
 $a->run('INSERT INTO {{rule_settings_log}}(skey,month_from,old_value,new_value,note,created_by,created_at) VALUES(?,?,NULL,NULL,?,?,?)',[$key,'',mb_substr(RULE_EXTRA_LOG[$key].': '.$text.($note!==''?' · '.$note:''),0,500,'UTF-8'),$a->user['id'],$now]);
}
function rule_settings_extra_routes(App $a,string $path,array $b,string $note,int $now): ?array {
 // Gói chụp: đổi tên, số tiếng, ẩn / hiện; thêm gói mới theo giá (giá chưa có). Không xóa (lịch cũ vẫn cần gói để tính).
 if($path==='/rule-settings/packages'){
  $in=$b['packages']??null;if(!is_array($in)||!$in||count($in)>30)fail('Danh sách gói cần 1–30 gói.');
  $old=booking_packages();$by=array_column($old,null,'key');$out=[];$changes=[];$prices=[];foreach($old as $p)$prices[$p['price']][]=$p['key'];
  foreach($in as $x){if(!is_array($x))fail('Gói không hợp lệ.');$name=input_text($x['name']??null,'Tên gói',1,40);$hidden=!empty($x['hidden']);$key=is_string($x['key']??null)&&isset($by[$x['key']])?$x['key']:null;
   if($key===null){$price=$x['price']??null;if(!is_int($price)||$price<50||$price>99999)fail('Giá gói mới: nhập số nghìn đồng từ 50 đến 99999 (VD 1999 = 1.999k).');if(isset($prices[$price]))fail('Đã có gói giá '.$price.'k. Mỗi gói một giá vì Sheet nhận gói theo số giá.');
    $units=$x['units']??1;if(!is_int($units)||$units<0||$units>50)fail('Số suất hoa hồng của gói '.$name.' cần từ 0 đến 50.');
    $key=(string)$price;$prices[$price][]=$key;$base=['key'=>$key,'price'=>$price,'team'=>false,'units'=>$units];$changes[]='Thêm gói "'.$name.'" ('.$price.'k)';}
   else{$base=$by[$key];if($base['name']!==$name)$changes[]='Đổi tên "'.$base['name'].'" → "'.$name.'"';if($hidden!==$base['hidden'])$changes[]=($hidden?'Ẩn "':'Hiện lại "').$name.'"';}
   $minutes=$base['team']?0:($x['minutes']??null);if(!$base['team']&&(!is_int($minutes)||$minutes<30||$minutes>480||$minutes%30))fail('Số tiếng gói '.$name.' chọn từ 30 phút đến 8 tiếng (mỗi bậc 30 phút).');
   if(isset($by[$key])&&!$base['team']&&$minutes!==$base['minutes'])$changes[]=$name.': '.($base['minutes']/60).' → '.($minutes/60).' tiếng';
   $out[]=['key'=>$key,'price'=>$base['price'],'name'=>$name,'minutes'=>$minutes,'team'=>$base['team'],'units'=>$base['units'],'hidden'=>$hidden];}
  foreach($old as $p)if(!in_array($p['key'],array_column($out,'key'),true))fail('Không xóa gói "'.$p['name'].'": lịch cũ vẫn dùng. Bỏ tick Đang dùng để ẩn.');
  $names=array_map(fn($p)=>mb_strtolower($p['name'],'UTF-8'),$out);if(count($names)!==count(array_unique($names)))fail('Hai gói trùng tên.');
  if(!$changes)fail('Chưa có thay đổi nào.');
  $a->meta('booking_packages',json_encode($out,JSON_UNESCAPED_UNICODE));booking_packages(true);rule_extra_log($a,'booking_packages',implode('; ',$changes),$note,$now);
  return [200,['ok'=>true,'packages'=>$out]];
 }
 // Nhóm thưởng: tên, các khoản được hưởng, ẩn; thêm nhóm mới. Nhóm Thợ chụp là nhóm mặc định; nhóm còn người thì không ẩn được.
 if($path==='/rule-settings/groups'){
  $in=$b['groups']??null;if(!is_array($in)||!$in||count($in)>12)fail('Cần 1–12 nhóm thưởng.');
  $old=payroll_groups();$profiles=payroll_profiles($a);$active=array_column(finance_people($a),'id');$used=[];foreach($active as $id)$used[$profiles[(int)$id]??'photo']=($used[$profiles[(int)$id]??'photo']??0)+1;
  $out=[];$changes=[];$labels=[];
  foreach($in as $x){if(!is_array($x))fail('Nhóm không hợp lệ.');$label=input_text($x['label']??null,'Tên nhóm',1,40);$fold=mb_strtolower($label,'UTF-8');if(isset($labels[$fold]))fail('Trùng tên nhóm: '.$label);$labels[$fold]=true;
   $kinds=$x['kinds']??null;if(!is_array($kinds)||array_diff($kinds,array_keys(PAYROLL_GROUP_KINDS)))fail('Khoản thưởng của nhóm '.$label.' không hợp lệ.');$kinds=array_values(array_intersect(array_keys(PAYROLL_GROUP_KINDS),$kinds));$hidden=!empty($x['hidden']);
   $key=is_string($x['key']??null)&&isset($old[$x['key']])?$x['key']:null;
   if($key===null){$base=preg_replace('/[^a-z0-9]+/','',strtolower(iconv('UTF-8','ASCII//TRANSLIT//IGNORE',str_replace(['đ','Đ'],'d',$label))))?:'nhom';$key=substr($base,0,14);$n=2;while(isset($old[$key])||isset($out[$key]))$key=substr($base,0,12).$n++;$changes[]='Thêm nhóm "'.$label.'"';}
   else{$o=$old[$key];if($o['label']!==$label)$changes[]='Đổi tên "'.$o['label'].'" → "'.$label.'"';$add=array_diff($kinds,$o['kinds']);$del=array_diff($o['kinds'],$kinds);
    if($add)$changes[]=$label.': thêm '.implode(', ',array_map(fn($k)=>PAYROLL_GROUP_KINDS[$k],$add));if($del)$changes[]=$label.': bỏ '.implode(', ',array_map(fn($k)=>PAYROLL_GROUP_KINDS[$k],$del));if($hidden!==$o['hidden'])$changes[]=($hidden?'Ẩn "':'Hiện lại "').$label.'"';}
   if($hidden&&$key==='photo')fail('"'.$label.'" là nhóm mặc định, không ẩn được.');if($hidden&&($used[$key]??0))fail('Nhóm "'.$label.'" còn '.$used[$key].' nhân viên. Đổi nhóm cho họ trong hồ sơ trước khi ẩn.');
   $out[$key]=['key'=>$key,'label'=>$label,'kinds'=>$kinds,'hidden'=>$hidden];}
  foreach($old as $k=>$o)if(!isset($out[$k])){if($k==='photo'||($used[$k]??0))fail('Không bỏ được nhóm "'.$o['label'].'". Bỏ tick Đang dùng để ẩn (nhóm không còn ai).');$out[$k]=['key'=>$k]+$o+['hidden'=>true];$out[$k]['hidden']=true;$changes[]='Ẩn "'.$o['label'].'"';}
  if(!$changes)fail('Chưa có thay đổi nào.');
  $a->meta('payroll_groups',json_encode(array_values($out),JSON_UNESCAPED_UNICODE));payroll_groups(true);rule_extra_log($a,'payroll_groups',implode('; ',$changes),$note,$now);
  return [200,['ok'=>true]];
 }
 // Nhân viên tự ghi thưởng: công tắc chung, khoản nào, ai được ghi. Tắt chỉ chặn ghi mới; dòng đã ghi vẫn tính.
 if($path==='/rule-settings/bonus-self'){
  $in=$b['items']??null;if(!is_array($in)||!$in||count($in)>20)fail('Cần 1–20 khoản.');$old=bonus_self_config($a);$by=array_column($old['items'],null,'key');$names=array_column(finance_people($a),'name','id');$on=!empty($b['on']);$out=[];$labels=[];$changes=[];
  if($on!==$old['on'])$changes[]=$on?'Bật mục tự ghi':'Tắt mục tự ghi';
  foreach($in as $x){if(!is_array($x))fail('Khoản không hợp lệ.');if(($x['key']??null)==='full_day')continue;$key=is_string($x['key']??null)&&isset($by[$x['key']])?$x['key']:null;
   // 3 khoản gốc trùng tên trên phiếu lương nên giữ tên.
   $label=$key!==null&&in_array($key,BONUS_SELF_KINDS,true)?$by[$key]['label']:input_text($x['label']??null,'Tên khoản',1,60);$fold=mb_strtolower($label,'UTF-8');if(isset($labels[$fold]))fail('Trùng tên khoản: '.$label);$labels[$fold]=true;
   $off=$x['off']??[];if(!is_array($off))fail('Danh sách nhân viên không hợp lệ.');$off=array_values(array_unique(array_filter($off,fn($i)=>is_int($i)&&isset($names[$i]))));sort($off);$hidden=!empty($x['hidden']);
   if($key===null){do{$key='tu'.bin2hex(random_bytes(4));}while(isset($by[$key]));$changes[]='Thêm "'.$label.'"';$was=[];}
   else{$o=$by[$key];$was=$o['off'];if($o['label']!==$label)$changes[]='Đổi "'.$o['label'].'" → "'.$label.'"';if($hidden!==$o['hidden'])$changes[]=($hidden?'Tắt "':'Bật "').$label.'"';}
   foreach($names as $i=>$n)if(in_array($i,$off,true)!==in_array($i,$was,true))$changes[]=$label.': '.(in_array($i,$off,true)?'tắt ':'bật ').$n;
   $out[$key]=['key'=>$key,'label'=>$label,'hidden'=>$hidden,'off'=>$off];}
  foreach($by as $k=>$o)if(!isset($out[$k])){$out[$k]=['hidden'=>true]+$o;if(!$o['hidden'])$changes[]='Tắt "'.$o['label'].'"';}
  if(!$changes)fail('Chưa có thay đổi nào.');
  $a->meta('bonus_self',json_encode(['on'=>$on,'items'=>array_values($out)],JSON_UNESCAPED_UNICODE));rule_extra_log($a,'bonus_self',implode('; ',$changes),$note,$now);return [200,['ok'=>true]];
 }
 // Thợ mặc định: mốc từ ngày chụp (tháng chưa chốt lương). Lịch đang để trống thợ từ ngày đó được gán lại ngay; lịch trước giữ nguyên.
 if($path==='/rule-settings/staff'){
  if(($b['remove']??false)===true){$from=valid_day($b['from']??null);$marks=booking_default_marks();$keep=array_values(array_filter($marks,fn($m)=>$m['from']!==$from));if(count($keep)===count($marks))fail('Không tìm thấy mốc này.',404);if($a->closure(substr($from,0,7)))fail('Tháng đã chốt lương, không bỏ mốc được.',409);
   $a->meta('booking_default_marks',json_encode($keep,JSON_UNESCAPED_UNICODE));booking_default_relink($a,$from);rule_extra_log($a,'booking_default_marks','Bỏ mốc từ '.$from,$note,$now);return [200,['ok'=>true]];}
  $from=valid_day($b['from']??null);if($from<'2026-01-01')fail('Ngày bắt đầu không hợp lệ.');if($a->closure(substr($from,0,7)))fail('Tháng '.substr($from,5,2).'/'.substr($from,0,4).' đã chốt lương. Chọn ngày ở tháng chưa chốt.',409);
  $people=array_column(rule_settings_extra($a)['staff'],null,'id');$pick=[];
  foreach(['main'=>'Thợ chính','support'=>'Thợ phụ'] as $f=>$label){$id=$b[$f]??0;if(!is_int($id))fail($label.' không hợp lệ.');if($id&&!isset($people[$id]))fail($label.' phải là Nhân viên đang làm.');if($id&&$people[$id]['alias']==='')fail($people[$id]['name'].' chưa có tên ghép lịch (Lịch chụp → Ghép tên thợ).');$pick[$f]=$id;}
  if(!$pick['main'])fail('Chọn thợ chính.');if($pick['main']===$pick['support'])fail('Thợ chính và thợ phụ phải khác người.');
  $marks=array_values(array_filter(booking_default_marks(),fn($m)=>$m['from']!==$from));$marks[]=['from'=>$from,'main'=>$pick['main'],'support'=>$pick['support'],'by'=>$a->user['name'],'at'=>$now];
  $a->meta('booking_default_marks',json_encode($marks,JSON_UNESCAPED_UNICODE));$n=booking_default_relink($a,$from);
  rule_extra_log($a,'booking_default_marks','Từ '.implode('/',array_reverse(explode('-',$from))).': '.$people[$pick['main']]['name'].($pick['support']?' - '.$people[$pick['support']]['name']:'').' ('.$n.' lịch trống thợ gán lại)',$note,$now);
  return [200,['ok'=>true,'relinked'=>$n]];
 }
 return null;
}
// Gán lại thợ cho lịch để trống cả 2 cột thợ từ ngày $from (giữ mốc đi muộn của ngày đã có chấm công trước khi đổi).
function booking_default_relink(App $a,string $from): int {
 $rows=$a->all("SELECT * FROM {{shoot_bookings}} WHERE shoot_day>=? AND TRIM(main_alias)='' AND TRIM(support_alias)='' AND status<>'deleted'",[$from]);
 foreach(array_unique(array_column($rows,'shoot_day')) as $day)freeze_existing_booking_day($a,$day);foreach($rows as $row)relink_booking($a,$row);return count($rows);
}
// Cài đặt quy định (rules.php RULE_SETTINGS): Admin/Quản lý xem; chỉ Admin sửa, chọn tháng bắt đầu áp dụng (tháng chưa chốt lương).
function rule_settings_routes(App $a,string $path,array $b,string $method): ?array {
 if(!str_starts_with($path,'/rule-settings'))return null;$a->requireManager();
 $now=now_ms();$month=substr(local_day($now),0,7);
 $rows=fn()=>$a->all('SELECT r.skey,r.month_from,r.value,r.updated_at,u.name by_name FROM {{rule_settings}} r LEFT JOIN {{users}} u ON u.id=r.updated_by ORDER BY r.month_from');
 if($path==='/rule-settings'&&$method==='GET'){
  $marks=[];foreach($rows() as $r)$marks[$r['skey']][]=['month_from'=>$r['month_from'],'value'=>(int)$r['value'],'by'=>$r['by_name']??'','at'=>(int)$r['updated_at'],'closed'=>(bool)$a->closure($r['month_from'])];
  $keys=array_keys(array_filter(RULE_SETTINGS,fn($d,$k)=>!preg_match('/^(unit|full)_\d+$/D',$k),ARRAY_FILTER_USE_BOTH));foreach(['unit_','full_'] as $pre)foreach(booking_packages() as $pk)if(ctype_digit($pk['key']))$keys[]=$pre.$pk['price'];
  $items=[];foreach(array_unique($keys) as $k){[$g,$label,$def,$unit,$min,$max,$help]=rule_setting_def($k);if(preg_match('/^(unit|full)_\d+$/D',$k)&&($pk=booking_package_find(substr($k,5))))$label=$pk['name'].($pk['price']===999?' / Body':'').($pk['hidden']?' (đã ẩn)':'');$items[]=['key'=>$k,'group'=>$g,'label'=>$label,'unit'=>$unit,'min'=>$min,'max'=>$max,'help'=>$help,'default'=>$def,'value'=>rule_setting($k,$month),'marks'=>$marks[$k]??[]];}
  $log=$a->all('SELECT l.skey,l.month_from,l.old_value,l.new_value,l.note,l.created_at,u.name by_name FROM {{rule_settings_log}} l LEFT JOIN {{users}} u ON u.id=l.created_by ORDER BY l.id DESC LIMIT 100');
  return [200,['month'=>$month,'groups'=>RULE_SETTING_GROUPS,'items'=>$items,'log'=>array_map(fn($l)=>['key'=>$l['skey'],'label'=>rule_setting_def($l['skey'])[1]??(RULE_LISTS[substr($l['skey'],5)][0]??RULE_EXTRA_LOG[$l['skey']]??$l['skey']),'list'=>str_starts_with($l['skey'],'list_')||isset(RULE_EXTRA_LOG[$l['skey']]),'month_from'=>$l['month_from'],'old'=>$l['old_value']===null?null:(int)$l['old_value'],'new'=>$l['new_value']===null?null:(int)$l['new_value'],'note'=>$l['note'],'by'=>$l['by_name']??'','at'=>(int)$l['created_at']],$log),'lists'=>array_map(fn($n)=>['name'=>$n,'title'=>RULE_LISTS[$n][0],'locked'=>RULE_LISTS[$n][2],'items'=>rule_list_items($n)],array_keys(RULE_LISTS)),'can_edit'=>$a->user['role']==='admin']+rule_settings_extra($a)];
 }
 if($method!=='POST')return null;$a->requireAdmin();
 $note=input_text($b['note']??'','Ghi chú',0,500);
 if($r=rule_settings_extra_routes($a,$path,$b,$note,$now))return $r;
 if($path==='/rule-settings/list')$from='';else{
 $from=valid_month($b['month_from']??null);if($from<'2026-01')fail('Tháng áp dụng không hợp lệ.');if($a->closure($from))fail('Tháng '.substr($from,5,2).'/'.substr($from,0,4).' đã chốt lương. Chọn tháng chưa chốt.',409);}
 if($path==='/rule-settings'){
  $values=$b['values']??null;if(!is_array($values)||!$values)fail('Chưa có giá trị nào thay đổi.');$changed=[];
  foreach($values as $k=>$v){$def=rule_setting_def((string)$k);if(!$def)fail('Mục cài đặt không hợp lệ.');[, $label,,$unit,$min,$max]=$def;
   if(!is_int($v)||$v<$min||$v>$max)fail($label.': nhập số từ '.number_format($min,0,',','.').' đến '.number_format($max,0,',','.').' '.$unit.'.');
   $old=rule_setting($k,$from);if($old===$v)continue;$mark=$a->one('SELECT value FROM {{rule_settings}} WHERE skey=? AND month_from=?',[$k,$from]);
   $a->run('INSERT INTO {{rule_settings}}(skey,month_from,value,updated_by,updated_at) VALUES(?,?,?,?,?) ON DUPLICATE KEY UPDATE value=VALUES(value),updated_by=VALUES(updated_by),updated_at=VALUES(updated_at)',[$k,$from,$v,$a->user['id'],$now]);
   $a->run('INSERT INTO {{rule_settings_log}}(skey,month_from,old_value,new_value,note,created_by,created_at) VALUES(?,?,?,?,?,?,?)',[$k,$from,$mark?(int)$mark['value']:$old,$v,$note,$a->user['id'],$now]);$changed[]=$k;}
  rule_settings_rows(true);
  // Khung giờ đặt lịch phải hợp lệ (ít nhất 1 tiếng), không thì trả lại như cũ (giao dịch hủy).
  if(rule_setting('booking_to',$from)-rule_setting('booking_from',$from)<60)fail('Đặt lịch sớm nhất phải trước Chụp xong muộn nhất ít nhất 1 tiếng.');
  return [200,['ok'=>true,'changed'=>$changed]];
 }
 if($path==='/rule-settings/list'){
  $name=$b['list']??'';if(!is_string($name)||!isset(RULE_LISTS[$name]))fail('Danh sách không hợp lệ.');[$title,,$locked]=RULE_LISTS[$name];
  $in=$b['items']??null;if(!is_array($in)||!$in||count($in)>40)fail('Danh sách cần 1–40 mục.');
  $old=rule_list_items($name);$oldBy=array_column($old,null,'key');$out=[];$labels=[];$changes=[];
  foreach($in as $x){if(!is_array($x))fail('Mục không hợp lệ.');$label=input_text($x['label']??null,'Tên mục',1,60);$fold=mb_strtolower($label,'UTF-8');if(isset($labels[$fold]))fail('Trùng tên mục: '.$label);$labels[$fold]=true;
   $key=is_string($x['key']??null)&&isset($oldBy[$x['key']])?$x['key']:null;$hidden=!empty($x['hidden']);
   if($key===null){$base=preg_replace('/[^a-z0-9]+/','',strtolower(iconv('UTF-8','ASCII//TRANSLIT//IGNORE',str_replace(['đ','Đ'],'d',$label))))?:'muc';$key=substr($base,0,20);$n=2;while(isset($oldBy[$key])||in_array($key,array_column($out,'key'),true))$key=substr($base,0,17).$n++;$changes[]='Thêm "'.$label.'"';}
   else{if($oldBy[$key]['label']!==$label)$changes[]='Đổi "'.$oldBy[$key]['label'].'" → "'.$label.'"';if($hidden!==$oldBy[$key]['hidden'])$changes[]=($hidden?'Ẩn "':'Hiện lại "').$label.'"';}
   if($hidden&&in_array($key,$locked,true))fail('"'.$label.'" là mục hệ thống dùng, không ẩn được.');
   $out[]=['key'=>$key,'label'=>$label,'hidden'=>$hidden];}
  foreach($old as $o)if(!in_array($o['key'],array_column($out,'key'),true)){if(in_array($o['key'],$locked,true))fail('"'.$o['label'].'" là mục hệ thống dùng, không xóa được.');$out[]=['key'=>$o['key'],'label'=>$o['label'],'hidden'=>true];$changes[]='Ẩn "'.$o['label'].'"';}
  if(!array_filter($out,fn($x)=>!$x['hidden']))fail('Cần giữ ít nhất 1 mục đang dùng.');
  if(!$changes)fail('Chưa có thay đổi nào.');
  $a->meta('list_'.$name,json_encode($out,JSON_UNESCAPED_UNICODE));rule_list_items($name,true);
  $a->run('INSERT INTO {{rule_settings_log}}(skey,month_from,old_value,new_value,note,created_by,created_at) VALUES(?,?,NULL,NULL,?,?,?)',['list_'.$name,'',mb_substr($title.': '.implode('; ',$changes).($note!==''?' · '.$note:''),0,500,'UTF-8'),$a->user['id'],$now]);
  return [200,['ok'=>true,'items'=>$out]];
 }
 if($path==='/rule-settings/delete'){
  $k=$b['key']??'';if(!is_string($k)||!rule_setting_def($k))fail('Mục cài đặt không hợp lệ.');
  $mark=$a->one('SELECT value FROM {{rule_settings}} WHERE skey=? AND month_from=?',[$k,$from]);if(!$mark)fail('Không tìm thấy mốc này.',404);
  $a->run('DELETE FROM {{rule_settings}} WHERE skey=? AND month_from=?',[$k,$from]);
  $a->run('INSERT INTO {{rule_settings_log}}(skey,month_from,old_value,new_value,note,created_by,created_at) VALUES(?,?,?,NULL,?,?,?)',[$k,$from,(int)$mark['value'],$note,$a->user['id'],$now]);
  rule_settings_rows(true);return [200,['ok'=>true]];
 }
 return null;
}

// ===== Thu chi (chủ dự án yêu cầu 14/12/2026, theo đề xuất của nhân viên: tháng đó Stu nhận bao nhiêu tiền, chi bao nhiêu) =====
// Trang Công & lương → Thu chi (#cashbook, assets/cashbook.js). Chỉ Admin / Quản lý xem số tổng. Nhân viên được Admin tick quyền Nhập thu chi
// (cashbook_editors, hồ sơ nhân viên) chỉ nhập: cọc và tiền make up của từng lịch (booking_money, chỉ lưu trên web, không ghi Sheet) và các
// khoản thu khác / chi (cashbook_entries; danh mục sửa ở Cài đặt quy định, RULE_LISTS cash_in / cash_out); chỉ thấy khoản mình ghi, không thấy tổng.
// Tiền một lịch = gói (Team: số người × Giá Team; nhóm Team cùng giờ đã nhập số người thì tính một lần, như phiếu lương) + phụ thu + make up + Tip.
// Lịch đã tới giờ chụp: đã ghi Tiền mặt / Chuyển khoản thì phần còn lại sau cọc vào cách trả đó, chưa ghi thì vào Chưa thu. Tổng thu tính cả tiền
// chưa nhận (chủ dự án đồng ý: "tiền chưa nhận và đã nhận vẫn tính vào"). Lịch sắp tới thống kê riêng (dự kiến, cọc đã nhận).
// Chi = khoản chi nhập tay + lương nhân viên của tháng (tạm tính theo Bảng lương, đã gồm ứng lương đã chi).
const CASHBOOK_METHODS=['cash'=>'Tiền mặt','transfer'=>'Chuyển khoản'];
const CASHBOOK_MAX_VND=1000000000;
function cashbook_can_view(App $a): bool {return in_array($a->user['role'],['admin','manager'],true);}
function cashbook_can_enter(App $a): bool {return cashbook_can_view($a)||$a->user['role']==='employee'&&(bool)$a->one('SELECT user_id FROM {{cashbook_editors}} WHERE user_id=?',[$a->user['id']]);}
// Nhân viên được tick Lên lịch chụp (bị khóa chấm ra khi thiếu, booking_checkout_locked_user) nhập được cọc và tiền make up của lịch trong popup Lịch chụp (chủ dự án 14/12/2026), không vào trang Thu chi.
function cashbook_makeup_enter(App $a): bool {return cashbook_can_enter($a)||function_exists('booking_checkout_locked_user')&&booking_checkout_locked_user($a);}
function cashbook_access(App $a): array {return ['view'=>cashbook_can_view($a),'enter'=>cashbook_can_enter($a)];}
// Cọc / tiền make up của từng lịch. Cọc chưa nhập trên web mà Sheet có cột Cọc thì đọc số ở cột đó.
// Cọc của lịch: nhập trên web (kể cả 0 = không cọc) > cột Cọc trên Sheet > chưa nhập (source none). Cọc mặc định 100.000đ chỉ còn cho lịch đến DEPOSIT_DEFAULT_UNTIL.
// Nhóm Team cùng ngày cùng giờ chỉ một lịch nhận cọc mặc định: lịch đã nhập số người, không có thì mã nhỏ nhất. $rows cần id, shoot_day, minutes, package_label, deposit_label.
function booking_money(App $a,array $rows): array {
 $ids=array_values(array_unique(array_column($rows,'id')));if(!$ids)return [];$saved=[];
 foreach($a->all('SELECT booking_id,deposit,makeup FROM {{booking_money}} WHERE booking_id IN ('.implode(',',array_fill(0,count($ids),'?')).')',$ids) as $r)$saved[$r['booking_id']]=$r;
 $teamKey=fn($r)=>booking_package_price((string)($r['package_label']??''))===BOOKING_TEAM_PRICE?$r['shoot_day'].'|'.$r['minutes']:null;
 $days=array_values(array_unique(array_map(fn($r)=>$r['shoot_day'],array_filter($rows,fn($r)=>$teamKey($r)!==null))));$first=[];
 if($days)foreach($a->all("SELECT b.id,b.shoot_day,b.minutes,b.package_label FROM {{shoot_bookings}} b WHERE b.status='active' AND b.shoot_day IN (".implode(',',array_fill(0,count($days),'?')).') ORDER BY EXISTS(SELECT 1 FROM {{booking_team_counts}} c WHERE c.booking_id=b.id) DESC,b.id',$days) as $r)if(($k=$teamKey($r))!==null)$first[$k]??=$r['id'];
 $free=booking_free($a,$ids);$out=[];foreach($rows as $r){$s=$saved[$r['id']]??null;$sheet=booking_tip_vnd($r['deposit_label']??'');$k=$teamKey($r);
  if(isset($free[$r['id']])){$dep=0;$src='free';}
  elseif($s&&$s['deposit']!==null){$dep=(int)$s['deposit'];$src='web';}
  elseif($sheet>0){$dep=$sheet;$src='sheet';}
  elseif($k===null||($first[$k]??$r['id'])===$r['id']){$dep=(string)$r['shoot_day']<=DEPOSIT_DEFAULT_UNTIL?DEPOSIT_LEGACY_VND:0;$src=$dep>0?'default':'none';}
  else{$dep=0;$src='team';}
  $out[$r['id']]=['deposit'=>$dep,'makeup'=>$s&&$s['makeup']!==null?(int)$s['makeup']:0,'deposit_sheet'=>$src==='sheet','deposit_source'=>$src];}
 return $out;
}
// Số tiền thực nhận của từng lịch (chủ dự án yêu cầu 20/12/2026): chụp xong xác nhận "gói 699: 699.000đ đúng không", sai thì nhập số thực nhận.
// Là tổng khách trả cho ca (đã gồm cọc và phụ thu; không gồm Tip, tiền make up), lưu booking_money.received; received_base = số theo gói lúc xác nhận.
// Đã xác nhận đúng mà sau đó đổi gói / phụ thu thì phải xác nhận lại; số nhập tay khác thì giữ. Team đã nhập số người thì số khác lưu vào tổng tiền Team
// (booking_team_counts.amount) để chỉ có một con số. Nhập số khác thì bắt buộc lý do (received_note, VD "Khách chọn 2 gói Pre"). Chỉ đổi tiền, không đổi số khách / hoa hồng.
// id => state (ok | none = chưa chọn gói | team = tính ở lịch khác của nhóm), list = tiền theo gói + phụ thu, amount = tiền tính cho lịch, confirmed, custom.
function booking_received(App $a,array $rows,?int $now=null): array {
 $ids=array_values(array_unique(array_column($rows,'id')));if(!$ids)return [];$now??=now_ms();$today=local_day($now);$nowMin=intdiv($now-day_time($today),60000);
 $saved=array_column($a->all('SELECT booking_id,received,received_base,received_note FROM {{booking_money}} WHERE received IS NOT NULL AND booking_id IN ('.implode(',',array_fill(0,count($ids),'?')).')',$ids),null,'booking_id');
 $isTeam=fn($r)=>booking_package_price((string)$r['package_label'])===BOOKING_TEAM_PRICE;$days=array_values(array_unique(array_column(array_filter($rows,$isTeam),'shoot_day')));$group=[];
 if($days)foreach($a->all("SELECT id,shoot_day,minutes,package_label FROM {{shoot_bookings}} WHERE status='active' AND shoot_day IN (".implode(',',array_fill(0,count($days),'?')).')',$days) as $r)if($isTeam($r))$group[$r['id']]=$r['shoot_day'].'|'.$r['minutes'];
 $counts=booking_team_counts($a,array_keys($group));$amounts=booking_team_amounts($a,array_keys($counts));$entered=[];foreach($counts as $id=>$c)$entered[$group[$id]]=true;$out=[];$free=booking_free($a,$ids);
 foreach($rows as $r){$id=$r['id'];$label=trim((string)$r['package_label']);$price=$label!==''?booking_package_price($label):null;$sur=booking_tip_vnd($r['surcharge_label']??'');$people=null;$state=$price?'ok':'none';$auto=$price?$price*1000:0;
  if($price===BOOKING_TEAM_PRICE){$people=isset($counts[$id])?array_sum($counts[$id]):(isset($entered[$r['shoot_day'].'|'.$r['minutes']])?0:1);$auto=$people*rule_setting('team_price',substr($r['shoot_day'],0,7));if(!$people)$state='team';}
  $list=$auto+$sur;$s=$saved[$id]??null;$got=$s?(int)$s['received']:null;
  if(isset($counts[$id])){$amount=($amounts[$id]??$auto)+$sur;$custom=$amount!==$list;$ok=$custom||$got===$list;}
  else{$custom=$state!=='team'&&$got!==null&&$got!==$list&&$got!==(int)$s['received_base'];$amount=$custom?$got:$list;$ok=$custom||$got===$list;}
  $out[$id]=['state'=>$state,'shot'=>$r['shoot_day']<$today||$r['shoot_day']===$today&&(int)$r['minutes']<=$nowMin,'people'=>$people,'team_entered'=>isset($counts[$id]),'auto'=>$auto,'surcharge'=>$sur,'list'=>$list,'amount'=>$amount,'confirmed'=>$state==='ok'&&$ok,'custom'=>$custom,'note'=>$custom&&$got===$amount?$s['received_note']:''];
  if(isset($free[$id]))$out[$id]=['state'=>'free','auto'=>0,'surcharge'=>0,'list'=>0,'amount'=>0,'confirmed'=>false,'custom'=>false,'note'=>'']+$out[$id];}
 return $out;
}
// Ai xác nhận thực nhận, lúc nào (chủ dự án yêu cầu 24/12/2026): lấy từ booking_audit 'money' lần cuối số thực nhận đổi, vì booking_money.updated_by đổi cả khi
// chỉ sửa cọc / tiền make up. Team sửa tiền ở khung Team sau đó thì là người sửa khung Team. id => ['name','time'].
function booking_received_by(App $a,array $recv): array {
 $ids=array_keys(array_filter($recv,fn($v)=>$v['confirmed']));if(!$ids)return [];$marks=implode(',',array_fill(0,count($ids),'?'));$last=[];$out=[];
 foreach($a->all("SELECT l.booking_id,l.before_json,l.after_json,l.time,u.name FROM {{booking_audit}} l LEFT JOIN {{users}} u ON u.id=l.actor_id WHERE l.action='money' AND l.booking_id IN ($marks) ORDER BY l.id",$ids) as $r){
  $x=json_decode((string)$r['before_json'],true)?:[];$y=json_decode((string)$r['after_json'],true)?:[];if(($y['received']??null)===null)continue;
  $diff=false;foreach(['received','received_base','received_note'] as $k)if(($x[$k]??null)!==($y[$k]??null))$diff=true;
  if($diff||$x===$y)$last[$r['booking_id']]=['amount'=>(int)$y['received'],'name'=>$r['name']??'','time'=>(int)$r['time']];}
 foreach($a->all("SELECT c.booking_id,c.updated_at,u.name FROM {{booking_team_counts}} c LEFT JOIN {{users}} u ON u.id=c.updated_by WHERE c.booking_id IN ($marks) ORDER BY c.updated_at",$ids) as $r){$id=$r['booking_id'];if($recv[$id]['custom']&&($last[$id]['amount']??null)!==$recv[$id]['amount'])$last[$id]=['amount'=>$recv[$id]['amount'],'name'=>$r['name']??'','time'=>(int)$r['updated_at']];}
 foreach($last as $id=>$v)$out[$id]=['name'=>$v['name'],'time'=>$v['time']];return $out;
}
function cashbook_payment_key(string $label): string {$l=booking_payment_label($label);if($l==='')return '';$k=array_search($l,BOOKING_PAYMENT,true);return $k===false?'other':$k;}
function cashbook_bookings(App $a,string $start,string $end,int $now): array {
 $rows=$a->all("SELECT id,shoot_day,minutes,customer_name,package_label,note,sheet_fields_json,deposit_label,surcharge_label,tip_label,payment_label FROM {{shoot_bookings}} WHERE status='active' AND shoot_day>=? AND shoot_day<=? ORDER BY shoot_day,minutes,id",[$start,$end]);
 $money=booking_money($a,$rows);$recv=booking_received($a,$rows,$now);$depDue=booking_deposit_due($a,$rows,$money,$now);
 $free=booking_free($a,array_column($rows,'id'));$today=local_day($now);$nowMin=intdiv($now-day_time($today),60000);$out=[];
 foreach($rows as $r){$id=$r['id'];$label=trim((string)$r['package_label']);$price=$label!==''?booking_package_price($label):null;
  // Tiền lịch theo số thực nhận (đã gồm phụ thu); chưa sửa thì theo gói + phụ thu.
  $v=$recv[$id];$people=$v['people'];$sur=min($v['surcharge'],$v['amount']);$package=$v['amount']-$sur;
  // Mã + tên gói cho bảng thống kê gói chụp tháng (chủ dự án yêu cầu 18/12/2026); gói không nhận ra thì mã rỗng, giữ chữ trên Sheet.
  $pkey=$label!==''&&$price?(string)booking_package_code($label):'';
  $m=$money[$id];$tip=booking_tip_vnd($r['tip_label']);
  $out[]=['free'=>$free[$id]??null,'id'=>$id,'day'=>$r['shoot_day'],'minutes'=>(int)$r['minutes'],'customer_name'=>$r['customer_name'],'package_label'=>$label,'package_key'=>$pkey,'package_name'=>$pkey!==''?(booking_package_find($pkey)['name']??$label):$label,'makeup_type'=>booking_makeup_label($r),'team_people'=>$people,'team_custom'=>$v['team_entered']&&$v['custom'],'recv'=>$v,
   'package'=>$package,'no_package'=>$label===''||!$price,'surcharge'=>$sur,'makeup'=>$m['makeup'],'tip'=>$tip,'deposit'=>$m['deposit'],'deposit_sheet'=>$m['deposit_sheet'],'deposit_source'=>$m['deposit_source'],
   // Cọc lớn hơn tiền tính được (VD chưa chọn gói) thì coi tiền lịch bằng cọc, để Đã nhận + Chưa thu luôn bằng Tổng thu.
   // Tiền make up khách trả thẳng thợ (chủ dự án chốt 14/12/2026): không cộng vào tiền lịch / Tổng thu, chỉ lưu để thống kê khung Make up tháng.
   'total'=>max($package+$sur+$tip,$m['deposit']),'payment'=>cashbook_payment_key((string)$r['payment_label']),'payment_label'=>$r['payment_label'],
   'shot'=>$r['shoot_day']<$today||$r['shoot_day']===$today&&(int)$r['minutes']<=$nowMin,'deposit_due'=>isset($depDue[$id])];}
 return $out;
}
function cashbook_entries(App $a,string $start,string $end,?int $mine=null): array {
 $rows=$a->all("SELECT e.id,e.day,e.kind,e.category,e.title,e.amount,e.method,e.note,(e.photo_jpeg IS NOT NULL) has_photo,e.created_by,e.created_at,e.updated_at,e.version,u.name by_name FROM {{cashbook_entries}} e LEFT JOIN {{users}} u ON u.id=e.created_by WHERE e.status='active' AND e.day>=? AND e.day<=?".($mine!==null?' AND e.created_by=?':'').' ORDER BY e.day,e.created_at',[$start,$end,...($mine!==null?[$mine]:[])]);
 $lists=['in'=>rule_list('cash_in',true),'out'=>rule_list('cash_out',true)];
 return array_map(fn($r)=>['id'=>$r['id'],'day'=>$r['day'],'kind'=>$r['kind'],'category'=>$r['category'],'category_label'=>$lists[$r['kind']][$r['category']]??$r['category'],'title'=>$r['title'],'amount'=>(int)$r['amount'],'method'=>$r['method'],'note'=>$r['note'],'has_photo'=>(bool)$r['has_photo'],'by'=>(int)$r['created_by'],'by_name'=>$r['by_name']??'','created_at'=>(int)$r['created_at'],'updated_at'=>(int)$r['updated_at'],'version'=>(int)$r['version']],$rows);
}
function cashbook_month(App $a,string $month): array {
 $start=$month.'-01';$end=date('Y-m-t',strtotime($start));$now=now_ms();$view=cashbook_can_view($a);
 $lists=['in'=>rule_list('cash_in',true),'out'=>rule_list('cash_out',true),'in_active'=>array_keys(rule_list('cash_in')),'out_active'=>array_keys(rule_list('cash_out'))];
 $bookings=cashbook_bookings($a,$start,$end,$now);$entries=cashbook_entries($a,$start,$end,$view?null:(int)$a->user['id']);
 $base=['month'=>$month,'today'=>local_day($now),'view'=>$view,'enter'=>true,'me'=>(int)$a->user['id'],'lists'=>$lists,'methods'=>CASHBOOK_METHODS,'entries'=>$entries];
 // Người được cấp quyền nhập: chỉ thấy lịch để nhập cọc / tiền make up, không có số tiền gói, phụ thu, Tip hay tổng.
 if(!$view)return $base+['bookings'=>array_map(fn($b)=>array_intersect_key($b,array_flip(['free','id','day','minutes','customer_name','package_label','package_key','package_name','makeup_type','deposit','deposit_sheet','deposit_source','makeup','shot','recv'])),$bookings)];
 $kinds=['package'=>0,'surcharge'=>0,'tip'=>0,'other_in'=>0];$recv=['cash'=>0,'transfer'=>0,'other'=>0,'deposit'=>0];$unpaid=0;$unpaidRows=[];$noPackage=0;$up=['count'=>0,'expected'=>0,'deposit'=>0];$shot=0;
 foreach($bookings as $b){
  if(!$b['shot']){$up['count']++;$up['expected']+=$b['total'];$up['deposit']+=$b['deposit'];continue;}
  $shot++;foreach(['package','surcharge','tip'] as $k)$kinds[$k]+=$b[$k];$kinds['package']+=$b['total']-($b['package']+$b['surcharge']+$b['tip']);
  if($b['no_package'])$noPackage++;$recv['deposit']+=$b['deposit'];$rest=$b['total']-$b['deposit'];
  if($b['payment']!=='')$recv[$b['payment']]+=$rest;elseif(!$b['free']||$rest){$unpaid+=$rest;$unpaidRows[]=['id'=>$b['id'],'day'=>$b['day'],'minutes'=>$b['minutes'],'customer_name'=>$b['customer_name'],'amount'=>$rest,'no_package'=>$b['no_package']];}
 }
 $out=['total'=>0,'cash'=>0,'transfer'=>0,'by_category'=>[]];
 foreach($entries as $e){if($e['kind']==='in'){$kinds['other_in']+=$e['amount'];$recv[$e['method']]+=$e['amount'];}else{$out['total']+=$e['amount'];$out[$e['method']]+=$e['amount'];$out['by_category'][$e['category']]=($out['by_category'][$e['category']]??0)+$e['amount'];}}
 arsort($out['by_category']);$out['by_category']=array_map(fn($k,$v)=>['category'=>$k,'label'=>$lists['out'][$k]??$k,'amount'=>$v],array_keys($out['by_category']),$out['by_category']);
 // Lương nhân viên của tháng (Bảng lương, sau trừ KPI, đã gồm ứng lương đã chi). Lỗi tính lương thì vẫn hiện thu chi.
 $salary=['total'=>0,'advance'=>0,'people'=>0,'closed'=>false,'error'=>null];
 try{$m=$a->monthly($month);$salary['closed']=$m['closed'];foreach($m['rows'] as $p){$salary['total']+=(int)($p['salary']??0);$salary['advance']+=(int)($p['advance_total']??0);$salary['people']++;}}catch(Throwable $e){$salary['error']='Chưa tính được lương tháng này.';}
 // Tiền mặt đếm cuối ngày (Việc hằng ngày loại tiền mặt), để Admin đối chiếu với tiền mặt theo lịch.
 $counted=[];foreach($a->all("SELECT t.task_day d,SUM(r.cash_amount) v FROM {{tasks}} t JOIN {{task_recipients}} r ON r.task_id=t.id WHERE t.task_day>=? AND t.task_day<=? AND t.status!='deleted' AND r.cash_amount IS NOT NULL GROUP BY t.task_day",[$start,$end]) as $r)$counted[$r['d']]=(int)$r['v'];
 $in=array_sum($kinds);
 // Thống kê make up tháng (chủ dự án yêu cầu 14/12/2026; tiền make up không nằm trong Tổng thu): lịch đã chụp có make up theo Sheet (hoặc đã nhập tiền MK), tiền theo loại, lịch chưa nhập tiền, khoản chi Trả thợ make up.
 $mk=['total'=>0,'count'=>0,'entered'=>0,'missing'=>0,'by_type'=>[],'upcoming'=>0,'paid_out'=>0];
 foreach($bookings as $b){if(($b['makeup_type']==='Ko MK'||$b['free'])&&!$b['makeup'])continue;if(!$b['shot']){$mk['upcoming']++;continue;}
  $mk['count']++;$mk['total']+=$b['makeup'];$b['makeup']?$mk['entered']++:$mk['missing']++;$t=$b['makeup_type']==='Ko MK'?'Khác':$b['makeup_type'];
  $mk['by_type'][$t]??=['type'=>$t,'count'=>0,'amount'=>0,'missing'=>0];$mk['by_type'][$t]['count']++;$mk['by_type'][$t]['amount']+=$b['makeup'];if(!$b['makeup'])$mk['by_type'][$t]['missing']++;}
 $mk['by_type']=array_values($mk['by_type']);usort($mk['by_type'],fn($x,$y)=>$y['count']<=>$x['count']);
 foreach($entries as $e)if($e['kind']==='out'&&$e['category']==='makeup')$mk['paid_out']+=$e['amount'];
 return $base+['bookings'=>$bookings,'package_order'=>array_column(booking_packages(),'key'),'counted'=>$counted,'summary'=>['makeup'=>$mk,'in'=>$in,'kinds'=>$kinds,'received'=>$recv,'received_total'=>array_sum($recv),'unpaid'=>$unpaid,'unpaid_rows'=>$unpaidRows,'no_package'=>$noPackage,'shot'=>$shot,'upcoming'=>$up,'out'=>$out,'salary'=>$salary,'net'=>$in-$out['total']-$salary['total']]];
}
function cashbook_amount(mixed $v,string $label,int $min=0): int {if(!is_int($v)||$v<$min||$v>CASHBOOK_MAX_VND)fail($label.' không hợp lệ (tối đa 1 tỷ).');return $v;}
function cashbook_entry_audit(App $a,string $id,string $action,?array $before,?array $after,string $note=''): void {
 $a->run('INSERT INTO {{cashbook_audit}}(entry_id,actor_id,action,before_json,after_json,note,time) VALUES(?,?,?,?,?,?,?)',[$id,$a->user['id'],$action,$before===null?null:json_encode($before,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),$after===null?null:json_encode($after,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),$note,now_ms()]);
}
// Người nhập sửa / xóa khoản mình ghi; Admin / Quản lý sửa / xóa mọi khoản.
function cashbook_entry_row(App $a,mixed $id): array {
 $row=$a->one("SELECT id,day,kind,category,title,amount,method,note,(photo_jpeg IS NOT NULL) has_photo,status,created_by,version FROM {{cashbook_entries}} WHERE id=?",[entry_uuid($id)]);
 if(!$row||$row['status']!=='active')fail('Khoản này không còn. Tải lại trang.',404);
 if(!cashbook_can_view($a)&&(int)$row['created_by']!==(int)$a->user['id'])fail('Bạn chỉ sửa được khoản mình đã ghi.',403);
 return $row;
}
function cashbook_routes(App $a,string $path,array $b,string $method): ?array {
 if(!str_starts_with($path,'/cashbook'))return null;
 $full=cashbook_can_enter($a);
 if(!$full&&!($path==='/cashbook/booking'&&$method==='POST'&&cashbook_makeup_enter($a)))fail('Bạn chưa được Admin cấp quyền Nhập thu chi.',403);
 if($path==='/cashbook'&&$method==='GET')return [200,cashbook_month($a,valid_month($_GET['month']??substr(local_day(now_ms()),0,7)))];
 if(preg_match('~^/cashbook/entry/([a-f0-9-]{36})/photo$~D',$path,$m)&&$method==='GET'){
  $row=cashbook_entry_row($a,$m[1]);$photo=$a->scalar('SELECT photo_jpeg FROM {{cashbook_entries}} WHERE id=?',[$row['id']]);if(!$photo)fail('Khoản này không có ảnh.',404);
  header('Content-Type: image/jpeg');header('Content-Disposition: inline');header('Cache-Control: private, max-age=300');echo $photo;exit;
 }
 // Cọc / tiền make up của một lịch (lịch đang hoạt động; null hoặc 0 = bỏ). Lịch tháng nào cũng sửa được (thu chi không theo chốt lương).
 if($path==='/cashbook/booking'&&$method==='POST'){
  $row=$a->one('SELECT id,shoot_day,minutes,package_label,status,deposit_label,surcharge_label,note,sheet_fields_json FROM {{shoot_bookings}} WHERE id=?',[entry_uuid($b['id']??null)]);
  if(!$row||!in_array($row['status'],['active'],true))fail('Không tìm thấy lịch đang hoạt động.',404);
  if(booking_free($a,[$row['id']]))fail('Lịch này đang đánh dấu Khách chụp lại · 0đ. Có thu tiền thì bấm Bỏ đánh dấu trước.',409);
  $old=$a->one('SELECT deposit,makeup,received,received_base,received_note FROM {{booking_money}} WHERE booking_id=?',[$row['id']]);$set=[];$int=fn($k)=>$old&&$old[$k]!==null?(int)$old[$k]:null;
  foreach(['deposit'=>'Tiền cọc','makeup'=>'Tiền make up'] as $k=>$label)if(array_key_exists($k,$b))$set[$k]=$b[$k]===null?null:(($v=cashbook_amount($b[$k],$label))||$k==='deposit'?$v:null); // cọc 0 = khách không cọc; để trống = về cọc Sheet / mặc định
  // Số tiền thực nhận (20/12/2026): expected = số theo gói người nhập đang thấy, gói vừa đổi thì bắt mở lại để khỏi xác nhận nhầm số.
  $received=$int('received');$base=$int('received_base');$why=(string)($old['received_note']??'');$teamAmount=false;
  if(array_key_exists('received',$b)){
   $got=cashbook_amount($b['received'],'Số tiền thực nhận');$v=booking_received($a,[$row])[$row['id']];
   if($v['state']==='none')fail('Chọn gói khách chụp trước rồi xác nhận số tiền thực nhận.',409);if($v['state']==='team')fail('Nhóm Team này ghi tiền ở lịch đã nhập số người.',409);
   if(!$v['shot'])fail('Chưa tới giờ chụp, chụp xong mới ghi số tiền thực nhận.',409);
   if(isset($b['expected'])&&$b['expected']!==$v['list'])fail('Gói hoặc phụ thu của lịch vừa đổi. Tải lại rồi xác nhận lại số tiền.',409);
   $dep=$set['deposit']??booking_money($a,[$row])[$row['id']]['deposit'];
   if($got!==$v['list']&&$got<$dep)fail('Số tiền thực nhận là tổng khách trả, đã gồm cọc, nên không nhỏ hơn tiền cọc '.number_format($dep,0,',','.').'đ. Cọc ghi sai thì sửa ô cọc.');
   if($v['team_entered']){if($got<$v['surcharge'])fail('Số tiền thực nhận nhỏ hơn phụ thu của lịch.');$teamAmount=$got!==$v['amount'];}
   $why='';if($got!==$v['list']){$why=is_string($b['note']??null)?trim($b['note']):'';if(text_length($why)<2||text_length($why)>300)fail('Ghi lý do thực nhận khác tiền gói (2–300 ký tự), VD: Khách chọn 2 gói Pre.');}
   $received=$got;$base=$v['list'];
  }elseif(!$set)fail('Chưa có gì để lưu.');
  $next=['deposit'=>array_key_exists('deposit',$set)?$set['deposit']:($old['deposit']??null),'makeup'=>array_key_exists('makeup',$set)?$set['makeup']:($old['makeup']??null),'received'=>$received,'received_base'=>$base];
  foreach($next as $k=>$x)$next[$k]=$x===null?null:(int)$x;$next['received_note']=$why;
  $prev=['deposit'=>$int('deposit'),'makeup'=>$int('makeup'),'received'=>$int('received'),'received_base'=>$int('received_base'),'received_note'=>(string)($old['received_note']??'')];
  if($next===$prev&&!$teamAmount)return [200,['ok'=>true,'changed'=>false]];
  // Có make up hay không theo cột Makeup trên Sheet: Ko MK thì không nhận tiền make up mới (xóa số cũ vẫn được).
  if(($set['makeup']??null)!==null&&$set['makeup']!==$prev['makeup']&&booking_makeup_label($row)==='Ko MK')fail('Lịch này không make up (theo cột Makeup trên Sheet). Vào Sửa lịch chọn Make up trước rồi nhập tiền.',409);
  if($teamAmount)$a->run('UPDATE {{booking_team_counts}} SET amount=?,updated_by=?,updated_at=? WHERE booking_id=? AND count>0',[$received===$base?null:$received-$v['surcharge'],$a->user['id'],now_ms(),$row['id']]);
  if($next['deposit']===null&&$next['makeup']===null&&$next['received']===null)$a->run('DELETE FROM {{booking_money}} WHERE booking_id=?',[$row['id']]);
  else $a->run('INSERT INTO {{booking_money}}(booking_id,deposit,makeup,received,received_base,received_note,updated_by,updated_at) VALUES(?,?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE deposit=VALUES(deposit),makeup=VALUES(makeup),received=VALUES(received),received_base=VALUES(received_base),received_note=VALUES(received_note),updated_by=VALUES(updated_by),updated_at=VALUES(updated_at)',[$row['id'],$next['deposit'],$next['makeup'],$next['received'],$next['received_base'],$next['received_note'],$a->user['id'],now_ms()]);
  $a->run('INSERT INTO {{booking_audit}}(booking_id,actor_id,action,before_json,after_json,time) VALUES(?,?,?,?,?,?)',[$row['id'],$a->user['id'],'money',json_encode($prev,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),json_encode($next,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),now_ms()]);
  return [200,['ok'=>true,'changed'=>true,'recv'=>booking_received($a,[$row])[$row['id']]]+booking_money($a,[$row])[$row['id']]];
 }
 if($path==='/cashbook/entry'&&$method==='POST'){
  $kind=$b['kind']??'';if(!in_array($kind,['in','out'],true))fail('Chọn Thu hoặc Chi.');
  $day=valid_day($b['day']??'');if($day>local_day(now_ms()))fail('Chưa tới ngày này. Ghi khoản đã thu / đã chi.');
  $method_=$b['method']??'';if(!isset(CASHBOOK_METHODS[$method_]))fail('Chọn Tiền mặt hoặc Chuyển khoản.');
  $amount=cashbook_amount($b['amount']??null,'Số tiền',1);$title=input_text($b['title']??'','Nội dung',2,200);$note=input_text($b['note']??'','Ghi chú',0,500);
  $list=$kind==='in'?'cash_in':'cash_out';$cat=$b['category']??'';$old=isset($b['id'])?cashbook_entry_row($a,$b['id']):null;
  if(!is_string($cat)||!isset(rule_list($list)[$cat])&&!($old&&$old['kind']===$kind&&$old['category']===$cat))fail('Chọn danh mục trong danh sách.');
  $photo=array_key_exists('photo',$b)&&$b['photo']!==null&&$b['photo']!==''?task_photo($b['photo']):null;$dropPhoto=($b['photo']??null)==='';
  $after=['day'=>$day,'kind'=>$kind,'category'=>$cat,'title'=>$title,'amount'=>$amount,'method'=>$method_,'note'=>$note];$now=now_ms();
  if($old){entry_version($b,['version'=>(int)$old['version']]);
   $before=array_intersect_key($old,$after);$before['amount']=(int)$before['amount'];
   $a->run('UPDATE {{cashbook_entries}} SET day=?,kind=?,category=?,title=?,amount=?,method=?,note=?,'.($photo!==null?'photo_jpeg=?,':($dropPhoto?'photo_jpeg=NULL,':'')).'updated_by=?,updated_at=?,version=version+1 WHERE id=?',[...array_values($after),...($photo!==null?[$photo]:[]),$a->user['id'],$now,$old['id']]);
   cashbook_entry_audit($a,$old['id'],'edit',$before,$after+($photo!==null?['photo'=>'mới']:($dropPhoto?['photo'=>'bỏ']:[])));return [200,['ok'=>true,'id'=>$old['id']]];}
  $id=uuid_v4();$a->run('INSERT INTO {{cashbook_entries}}(id,day,kind,category,title,amount,method,note,photo_jpeg,created_by,created_at,updated_by,updated_at) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?)',[$id,...array_values($after),$photo,$a->user['id'],$now,$a->user['id'],$now]);
  cashbook_entry_audit($a,$id,'create',null,$after+['photo'=>$photo!==null]);return [200,['ok'=>true,'id'=>$id]];
 }
 if($path==='/cashbook/entry/delete'&&$method==='POST'){
  $row=cashbook_entry_row($a,$b['id']??null);entry_version($b,['version'=>(int)$row['version']]);$note=input_text($b['note']??'','Lý do',0,300);
  $a->run("UPDATE {{cashbook_entries}} SET status='deleted',deleted_by=?,deleted_at=?,delete_note=?,version=version+1 WHERE id=?",[$a->user['id'],now_ms(),$note,$row['id']]);
  cashbook_entry_audit($a,$row['id'],'delete',null,null,$note);return [200,['ok'=>true]];
 }
 return null;
}
