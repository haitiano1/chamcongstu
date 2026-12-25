<?php
declare(strict_types=1);
const SHIFTS = [['id'=>'day_first','name'=>'Ca 1','start'=>9,'end'=>14],['id'=>'day_second','name'=>'Ca 2','start'=>14,'end'=>19]];
const PROFILE_FIELDS=['phone','department','job_title','start_date','birth_date','address','bank_name','bank_account','bank_holder','notes'];
const CLIENT_VERSION='2026-10-20-photo2';
// Số bản đang chạy cho Cập nhật một chạm; tools/build-release.py tự ghi theo số trên app.js.
const APP_RELEASE='1.4.32';
// Role Makeup (chủ dự án yêu cầu 02/11/2026): chỉ xem Lịch chụp trên web; mọi API khác bị chặn ở App::authenticate().
const USER_ROLES=['admin','manager','employee','makeup'];
// Phiên đăng nhập: 30 ngày, tự gia hạn khi còn mở app (trước 10/12/2026 là 7 ngày cố định từ lúc đăng nhập).
const SESSION_DAYS=30;
const MAKEUP_ROUTES=['GET /me','POST /logout','POST /me/password','GET /bookings','GET /bookings/days','GET /bookings/summary'];
function fail(string $message,int $status=400): never {throw new HttpError($message,$status);}
class HttpError extends RuntimeException {public function __construct(string $message,public int $status=400){parent::__construct($message);}}
function text_length(string $text): int {return preg_match_all('/./us',$text)?:0;}
function now_ms(): int {return (int)floor(microtime(true)*1000);}
function local_day(int $time): string {return gmdate('Y-m-d',(int)floor($time/1000)+7*3600);}
function day_time(string $day,int $hour=0): int {return strtotime($day.'T00:00:00+07:00')*1000+$hour*3600000;}
function valid_day(mixed $day): string {if(!is_string($day)||!preg_match('/^(?:19|20)\d{2}-\d{2}-\d{2}$/D',$day)||date('Y-m-d',strtotime($day.'T00:00:00Z'))!==$day)fail('Ngày không hợp lệ.');return $day;}
function valid_month(mixed $month): string {if(!is_string($month)||!preg_match('/^20\d{2}-(0[1-9]|1[0-2])$/D',$month))fail('Tháng không hợp lệ.');return $month;}
function bounds(string $day,?string $id): ?array {foreach([...SHIFTS,['id'=>'morning','start'=>9,'end'=>12],['id'=>'midday','start'=>12,'end'=>15],['id'=>'afternoon','start'=>15,'end'=>18]] as $s)if($s['id']===$id)return ['start'=>day_time($day,$s['start']),'end'=>day_time($day,$s['end'])];return null;}
function pairs(array $events): array {usort($events,fn($a,$b)=>[$a['time'],$a['id']??0]<=>[$b['time'],$b['id']??0]);$pending=[];$pairs=[];foreach($events as $e){$key=empty($e['shift'])?'legacy':($e['work_date']??'').':'.$e['shift'];if($e['type']==='in')$pending[$key]=$e;elseif(isset($pending[$key])){$entry=$pending[$key];unset($pending[$key]);$w=empty($entry['shift'])?null:bounds($entry['work_date']??local_day($entry['time']),$entry['shift']);$pairs[]=['entry'=>$entry,'exit'=>$e,'start'=>max($entry['time'],$w['start']??$entry['time']),'end'=>min($e['time'],$w['end']??$e['time'])];}}return ['pairs'=>$pairs,'pending'=>array_values($pending)];}
// $resume: đã chấm ra ca này rồi mà quay lại làm tiếp (chủ dự án yêu cầu 01/11/2026) — cho chấm vào lại trong giờ ca; công vẫn tính 1 lần theo ca.
// Chấm hộ / duyệt bổ sung công ($late) luôn cho phép, miễn đúng thứ tự giờ.
// Mở chấm OT từ 18:50 (chủ dự án yêu cầu 09/11/2026). Ca 2 còn mở mà vào OT thì cùng lượt đó tự chấm ra Ca 2 (close), khóa việc hằng ngày chuyển sang lúc kết thúc OT.
const OT_OPEN_MINUTES=18*60+50;const OT_OPEN_LABEL='18:50';const OT_SWITCH_REASON='Chấm ra Ca 2 để vào OT.';
// Lượt OT quên kết thúc quá ot_max_hours (mặc định 12 tiếng) coi như treo (22/12/2026, chỉ lượt nhân viên tự chấm; chấm hộ / duyệt bổ sung / sửa giờ giữ như cũ): không chặn chấm ca chính / vào OT mới,
// nhân viên không tự kết thúc được nữa; Quản lý chấm ra hộ ở Theo dõi OT. Ca 1 quên chấm ra đã quá hạn 14:30 cũng không chặn vào OT.
function open_ot(array $pending,int $now): ?array {$max=rule_setting('ot_max_hours')*3600000;$best=null;foreach($pending as $e)if($e['shift']==='ot'&&$now-$e['time']<=$max&&(!$best||$e['time']>$best['time']))$best=$e;return $best;}
function stale_ot(array $events,int $now): ?array {$max=rule_setting('ot_max_hours')*3600000;foreach(pairs($events)['pending'] as $e)if($e['shift']==='ot'&&$now-$e['time']>$max)return $e;return null;}
function attendance_decision(array $events,mixed $shift,int $now,bool $late=false,bool $resume=false): array {$manual=$late;$resume=$resume||$late;$day=local_day($now);$pending=pairs($events)['pending'];$ot=null;if($manual){foreach($pending as $e)if($e['shift']==='ot'){$ot=$e;break;}}else $ot=open_ot($pending,$now);if($shift==='ot'){if($ot)return ['type'=>'out','workDate'=>$ot['work_date']];$sec=(int)floor($now/1000)+25200;if((int)gmdate('G',$sec)*60+(int)gmdate('i',$sec)<rule_setting('ot_open'))fail('Chỉ được bắt đầu OT từ '.hm_label(rule_setting('ot_open')).'. OT đang mở có thể kết thúc sau nửa đêm.',409);$close=[];foreach($pending as $e)if($e['shift']!=='ot'&&$e['work_date']===$day){if($e['shift']!=='day_second'){if($now>bounds($day,$e['shift'])['end']+checkout_grace_ms())continue;fail('Hãy chấm ra ca chính trước khi bắt đầu OT.',409);}$close[]=$e['shift'];}return ['type'=>'in','workDate'=>$day,'close'=>$close];}if($ot)fail('Hãy kết thúc lượt OT đang mở trước khi chấm ca chính.',409);if(!in_array($shift,['day_first','day_second'],true))fail('Ca làm không hợp lệ.');$w=bounds($day,$shift);$own=array_values(array_filter($events,fn($e)=>$e['shift']===$shift&&$e['work_date']===$day));usort($own,fn($x,$y)=>[$x['time'],$x['id']??0]<=>[$y['time'],$y['id']??0]);$last=$own?$own[count($own)-1]:null;if($last&&$last['type']==='in'){if(!$late&&$now>$w['end']+checkout_grace_ms())fail('Đã quá hạn checkout '.late_hm_label($w['end']+checkout_grace_ms()).'. Hãy gửi yêu cầu bổ sung công.',409);return ['type'=>'out','workDate'=>$day];}if($last){if(!$resume)fail('Bạn đã hoàn tất ca này hôm nay.',409);if($now<$w['start']||$now>=$w['end'])fail($shift==='day_first'?'Đã hết giờ Ca 1 (14:00), không làm tiếp Ca 1 được. Hãy chấm vào Ca 2.':'Đã hết giờ Ca 2 (19:00), không làm tiếp Ca 2 được. Sau 19:00 hãy chấm OT.',409);return ['type'=>'in','workDate'=>$day];}if($now<$w['start']||$now>=$w['end'])fail('Chỉ được chấm vào trong khung giờ của ca đã chọn.',409);return ['type'=>'in','workDate'=>$day];}
function has_ot(array $events,int $time,int $now): bool {$p=pairs($events);foreach($p['pairs'] as $s)if($s['entry']['shift']==='ot'&&$time>=$s['start']&&$time<=$s['end'])return true;foreach($p['pending'] as $s)if($s['shift']==='ot'&&$time>=$s['time']&&$time<=$now)return true;return false;}
// Từ ngày này, ca mà cả studio không có khách nào trên lịch (Sheet) thì nhân viên vẫn chấm được nhưng không tính công;
// ca studio có khách (bất kể ai chụp) thì mọi nhân viên chấm đủ ca đều có công (chủ dự án chốt 01/11/2026);
// cuối tháng Admin xem cột "ca không khách" để tự thưởng. Trước ngày này giữ cách cũ (ca hoàn tất là có công).
const BOOKING_CREDIT_FROM='2026-11-01';
// $booked: null = không áp quy tắc lịch khách (Admin/Quản lý); mảng 'YYYY-MM-DD:shift' => true = ca có khách.
// Lương theo công = lương cứng / số ngày của tháng × công.
function summary(array $events,string $month,int $salary,array $commissions,?array $booked=null,array $early=[],array $cut=[]): array {$unbooked=[];$cuts=[];$start=day_time($month.'-01');$end=strtotime($month.'-01T00:00:00+07:00 +1 month')*1000;$p=pairs($events);$closed=[];$ms=0;$ot=0;$sessions=0;$credit=[];$days=[];$legacy=0;foreach($p['pairs'] as $s){$a=max($start,$s['start']);$b=min($end,$s['end']);if($s['start']>=$start&&$s['start']<$end&&!in_array($s['entry']['shift'],['day_first','day_second','ot'],true))$legacy++;if($b<=$a)continue;if($s['entry']['shift']==='ot'){$ot+=$b-$a;$sessions++;continue;}if(!empty($s['entry']['no_credit'])&&in_array($s['entry']['shift'],['day_first','day_second'],true)){$closed[$s['entry']['work_date'].':'.$s['entry']['shift']]=true;continue;}if(isset($cut[($s['entry']['work_date']??'').':'.($s['entry']['shift']??'')])){$cuts[$s['entry']['work_date'].':'.$s['entry']['shift']]=true;continue;}$ms+=$b-$a;if(in_array($s['entry']['shift'],['day_first','day_second'],true)){$key=$s['entry']['work_date'].':'.$s['entry']['shift'];if($booked!==null&&$s['entry']['work_date']>=BOOKING_CREDIT_FROM&&!isset($booked[$key])){if(!isset($early[$key]))$unbooked[$key]=true;}else $credit[$key]=true;}for($t=$a;$t<$b;){$d=local_day($t);$days[$d]=true;$t=min($b,day_time(gmdate('Y-m-d',strtotime($d.'T00:00:00Z')+86400)));}}$incomplete=0;$otOpen=0;foreach($p['pending'] as $s){if($s['shift']==='ot'&&$s['time']<$end)$otOpen++;elseif($s['shift']!=='ot'&&$s['time']>=$start&&$s['time']<$end)$incomplete++;}$regular=0;$customersOT=0;$commission=0;foreach($commissions as $c)if($c['served_at']>=$start&&$c['served_at']<$end){if($c['rate']===15000)$regular+=$c['customers'];if($c['rate']===30000)$customersOT+=$c['customers'];$commission+=$c['rate']*$c['customers'];}$credit=array_diff_key($credit,$closed);$unbooked=array_diff_key($unbooked,$closed);$closedDays=array_keys($closed);sort($closedDays);$empty=array_keys(array_diff_key($unbooked,$credit));sort($empty);$workdays=count($credit)/2;$monthDays=(int)gmdate('t',strtotime($month.'-01T00:00:00Z'));$base=(int)round($salary/$monthDays*$workdays);return ['otHours'=>round($ot/3600000,2),'otSessions'=>$sessions,'otIncomplete'=>$otOpen,'completedShifts'=>count($credit)+count($empty),'unbookedShifts'=>count($empty),'closedShifts'=>count($closedDays),'closedDays'=>$closedDays,'cutShifts'=>count($cuts),'unbookedDays'=>$empty,'monthDays'=>$monthDays,'days'=>count($days),'hours'=>round($ms/3600000,2),'workdays'=>$workdays,'monthly_salary'=>$salary,'base_salary'=>$base,'regular_customers'=>$regular,'ot_customers'=>$customersOT,'commission'=>$commission,'salary'=>$base+$commission,'incomplete'=>$incomplete,'legacyShifts'=>$legacy];}
function visible_summary(array $user,array $row): array {if($user['role']!=='employee')return $row;return array_intersect_key($row,array_flip(['days','hours','workdays','completedShifts','incomplete','otSessions','otIncomplete','legacyShifts','unbookedShifts','unbookedDays','closedShifts','closedDays','shiftCredits','cutShifts','shiftCuts','emptyOff','emptyEarly','emptyNotes','kpi_quota','kpi_deducted','kpi_left','attendance_target','attendance_bonus','attendance_bonus_vnd','booking_customers','booking_unpriced','booking_unpriced_list','booking_absent','booking_excluded','outdoor_excluded','booking_commission','booking_units','booking_rate','commission','regular_customers','ot_customers','ot_rate','ot_bonus','ot_booking_customers','ot_booking_rate','ot_booking_base','ot_booking_list','ot_sessions','bonus_items','bonus_lines','bonus_total','kpi_money','kpi_applied','bonus_updated_at','tip_total','tip_split','tip_share','tip_custom','full_day_count','full_day_days','full_day_rate','full_day_target','full_day_manual','outdoor_count','outdoor_days','outdoor_missed','outdoor_rate','retouch_count','retouch_rate','meal_base','meal_adjust','bonus_profile','bonus_kinds','bonus_overrides','custom_bonuses']));}
function authorize_edit(array $actor,?array $target,array $change=[]): void {if(!in_array($actor['role'],['admin','manager'],true))fail('Bạn không có quyền quản lý nhân viên.',403);if($actor['role']==='manager'&&(($target&&$target['role']!=='employee')||isset($change['role'])&&$change['role']!=='employee'))fail('Quản lý chỉ được quản lý tài khoản Nhân viên.',403);if($target&&$target['id']===$actor['id']&&((isset($change['role'])&&$change['role']!==$actor['role'])||($change['status']??'')==='inactive'||($change['archived']??false)))fail('Bạn không thể tự hạ quyền, khóa hoặc xóa tài khoản đang sử dụng.');}
function validate_employee(array $b,bool $create=false): array {foreach(['name','email'] as $f)if(!is_string($b[$f]??null))fail('Nhập họ tên và email.');$b['name']=trim($b['name']);$b['email']=strtolower(trim($b['email']));if(!$b['name']||!preg_match('//u',$b['name'])||text_length($b['name'])>80||!filter_var($b['email'],FILTER_VALIDATE_EMAIL)||strlen($b['email'])>254)fail('Họ tên hoặc email không hợp lệ.');if(!in_array($b['role']??'',USER_ROLES,true)||!in_array($b['status']??'',['active','probation','inactive'],true))fail('Vai trò/trạng thái không hợp lệ.');if(!is_int($b['monthly_salary']??null)||$b['monthly_salary']<0||$b['monthly_salary']>1000000000)fail('Lương cứng không hợp lệ.');if(array_key_exists('booking_rate',$b)&&(!is_int($b['booking_rate'])||$b['booking_rate']<0||$b['booking_rate']>1000000))fail('Hoa hồng mỗi khách chụp cần từ 0 đến 1.000.000đ.');if(array_key_exists('bonus_profile',$b)&&(!is_string($b['bonus_profile'])||!isset(payroll_groups()[$b['bonus_profile']])))fail('Nhóm thưởng không hợp lệ.');if($create||!empty($b['password']))if(!is_string($b['password']??null)||strlen($b['password'])<10||strlen($b['password'])>128)fail('Mật khẩu cần từ 10–128 ký tự.');foreach(PROFILE_FIELDS as $f){$b[$f]=$b[$f]??'';if(!is_string($b[$f])||!preg_match('//u',$b[$f])||text_length($b[$f])>($f==='notes'?2000:($f==='address'?500:150)))fail('Thông tin hồ sơ quá dài.');$b[$f]=trim($b[$f]);}if($b['phone']&&!preg_match('/^[+\d\s().-]{7,25}$/D',$b['phone']))fail('Số điện thoại không hợp lệ.');if($b['bank_account']&&!preg_match('/^[A-Za-z0-9 -]{3,50}$/D',$b['bank_account']))fail('Số tài khoản không hợp lệ.');foreach(['start_date','birth_date'] as $f)if($b[$f])valid_day($b[$f]);return $b;}
// Vị trí còn mới: app gửi age = số ms từ lúc lấy GPS tới lúc gửi, đo bằng chính đồng hồ điện thoại (22/12/2026). Trước đây so giờ GPS
// với giờ máy chủ nên điện thoại chạy nhanh hơn 10 giây (hoặc chậm hơn 1 phút) luôn bị báo "Vị trí đã cũ". App cũ chưa gửi age thì so như cũ.
function position_fresh(array $p,int $now): void {if(isset($p['age'])&&is_numeric($p['age'])&&is_finite((float)$p['age'])){if($p['age']>60000||$p['age']<-5000)fail('Vị trí đã cũ. Vui lòng lấy lại vị trí.');return;}if($now-$p['timestamp']>60000||$p['timestamp']>$now+10000)fail('Vị trí đã cũ. Giờ trên điện thoại có thể đang sai: bật Ngày giờ tự động trong cài đặt điện thoại, tải lại trang rồi thử lại.');}
function position_distance(mixed $p,?array $studio,int $now): int {if(!$studio)fail('Quản lý chưa cài đặt vị trí studio.');foreach(['latitude','longitude','accuracy','timestamp'] as $f)if(!isset($p[$f])||!is_numeric($p[$f])||!is_finite((float)$p[$f]))fail('Dữ liệu vị trí không hợp lệ.');if(abs($p['latitude'])>90||abs($p['longitude'])>180||$p['accuracy']<0)fail('Dữ liệu vị trí không hợp lệ.');position_fresh($p,$now);$allowed=min(rule_setting('gps_accuracy'),$studio['radius']);if($p['accuracy']>$allowed)fail('GPS chưa đủ chính xác: sai số khoảng '.ceil($p['accuracy']).' m, mức cho phép '.$allowed.' m. Hãy bật vị trí chính xác rồi thử lại.');$lat=deg2rad($p['latitude']-$studio['latitude']);$lon=deg2rad($p['longitude']-$studio['longitude']);$h=sin($lat/2)**2+cos(deg2rad($studio['latitude']))*cos(deg2rad($p['latitude']))*sin($lon/2)**2;$distance=6371000*2*atan2(sqrt($h),sqrt(max(0,1-$h)));if($distance>$studio['radius'])fail('Bạn cách studio '.round($distance).' m, ngoài bán kính '.$studio['radius'].' m.');return (int)round($distance);}
function normalize_photo(mixed $value): string {if(!is_string($value)||!$value)fail('Chưa nhận được ảnh chấm công. Hãy mở camera và nhấn Dùng ảnh & chấm công.');if(strlen($value)>350000)fail('Ảnh chấm công vượt 250 KB. Hãy tải lại trang rồi chụp lại.');if(!preg_match('~^data:image/jpeg;base64,([A-Za-z0-9+/]+={0,2})$~D',$value,$m))fail('Ảnh gửi lên không đúng định dạng JPEG.');$bytes=base64_decode($m[1],true);if($bytes===false||strlen($bytes)>250000)fail('Ảnh quá lớn hoặc không hợp lệ.');$size=@getimagesizefromstring($bytes);if(!$size||$size[2]!==IMAGETYPE_JPEG||min($size[0],$size[1])<160||max($size[0],$size[1])>1280||$size[0]*$size[1]>2000000)fail('Ảnh không hợp lệ hoặc quá nhỏ. Hãy chụp lại bằng camera.');$image=@imagecreatefromstring($bytes);if(!$image)fail('Không đọc được ảnh camera.');ob_start();imagejpeg($image,null,80);$clean=ob_get_clean();imagedestroy($image);return $clean;}

// ===== Cài đặt quy định (chủ dự án yêu cầu 09/12/2026: "web phải linh hoạt, sai thì tôi tự sửa, không phải sửa code") =====
// Đợt 1: KPI / Event log và lương / thưởng. Mỗi giá trị có mốc "áp dụng từ tháng" (bảng rule_settings, khóa skey + month_from);
// tháng M dùng mốc gần nhất ≤ M, chưa có mốc thì dùng giá trị mặc định dưới đây (đúng con số đã chốt trước đó).
// Tháng đã chốt lương giữ bản chốt nên không bị tính lại. Mọi thay đổi ghi rule_settings_log. Chỉ Admin sửa (Quản lý xem).
// Mỗi dòng: [nhóm, nhãn, mặc định, đơn vị, nhỏ nhất, lớn nhất, ghi chú].
// Cọc mặc định 100.000đ / lịch (14/12/2026) đã bỏ (chủ dự án yêu cầu 16/12/2026: cọc có thể 200k, nhập linh hoạt từng lịch):
// lịch chụp đến hết DEPOSIT_DEFAULT_UNTIL giữ cọc mặc định cũ để số Thu chi đã xem không đổi; từ hôm sau chưa nhập là "chưa nhập cọc".
const DEPOSIT_DEFAULT_UNTIL='2026-12-16';const DEPOSIT_LEGACY_VND=100000;
const RULE_SETTINGS=[
 'kpi_tier_1'=>['kpi','Lỗi',20,'điểm',0,10000,'Lỗi thường mắc lần 1 trong tháng.'],
 'kpi_tier_2'=>['kpi','Cảnh cáo',100,'điểm',0,10000,'Lỗi thường mắc lần 2 trong tháng.'],
 'kpi_tier_3'=>['kpi','Kỷ luật',300,'điểm',0,10000,'Lỗi thường mắc từ lần 3 trong tháng.'],
 'kpi_fixed_min'=>['kpi','Luật nặng từ',100,'điểm',1,10000,'Luật có điểm từ mức này là luật nặng (mặc định trừ đúng điểm của luật).'],
 'kpi_monthly'=>['kpi','KPI mỗi tháng',2000,'điểm',0,1000000,''],
 'kpi_point_vnd'=>['kpi','1 điểm KPI =',1000,'đ',0,1000000,'Tiền trừ vào Tổng thưởng cho mỗi điểm bị trừ.'],
 'late_1'=>['kpi','Đi muộn lần 1',20,'điểm',0,10000,'DM-01, hệ thống tự ghi Event log.'],
 'late_2'=>['kpi','Đi muộn lần 2',100,'điểm',0,10000,''],
 'late_3'=>['kpi','Đi muộn lần 3+',300,'điểm',0,10000,''],
 'attendance_bonus'=>['pay','Chuyên cần',500000,'đ',0,100000000,'Thưởng khi đi làm đủ số ngày.'],
 'attendance_days'=>['pay','Ngày cần đủ',28,'ngày',0,31,'Số ngày đi làm để có chuyên cần.'],
 'attendance_days_feb'=>['pay','Ngày cần đủ (T2)',26,'ngày',0,29,'Riêng tháng 2.'],
 'outdoor_bonus'=>['pay','Ngoại cảnh / lịch',150000,'đ',0,100000000,''],
 'retouch_vnd'=>['pay','Chỉnh ảnh / ảnh',2000,'đ',0,10000000,''],
 'meal_vnd'=>['pay','Ăn uống / tháng',300000,'đ',0,100000000,''],
 'fanpage_vnd'=>['pay','Trực Fanpage',2000000,'đ',0,1000000000,''],
 'ot_factor'=>['pay','Hệ số khách OT',2,'lần',0,20,'Mức hoa hồng × hệ số này cho khách chụp lúc OT.'],
 'bonus_self_max'=>['pay','Tự ghi tối đa / dòng',1000000,'đ',1000,100000000,'Chặn gõ dư số 0. Số lớn hơn thì Quản lý nhập.'],
 'credit_late_min'=>['pay','Tới trễ mất hoa hồng khách từ',31,'phút',0,600,'31 = khách 9:00, chấm vào đến 9:30 vẫn tính, từ 9:31 không tính hoa hồng khách đó. 0 = tắt.'],
 'credit_ot'=>['pay','Bỏ hoa hồng áp cả khách OT',0,'bật',0,1,'Bật: khách chụp lúc OT cũng bỏ tick được, cũng theo Off ngang và tới trễ.'],
 'tip_split_staff'=>['pay','Người lên lịch chụp chọn được chia Tip',1,'bật',0,1,'Bật: nhân viên có quyền Lên lịch chụp chọn Tip chia cho ai ngay trong lịch. Tắt: chỉ Admin / Quản lý chọn.'],
 'credit_outdoor'=>['pay','Bỏ hoa hồng áp cả ngoại cảnh',0,'bật',0,1,'Bật: lịch ngoại cảnh cũng bỏ tick được, mất cả hoa hồng khách và khoản Ngoại cảnh.'],
 'empty_shift_pct'=>['pay','Ca không khách',50,'%',0,200,'% lương 1 ngày cho mỗi ca; 50% = 1/2 ngày.'],
 'checkout_grace_min'=>['att','Hạn chấm ra sau hết ca',30,'phút',0,240,'Ca 1 hết 14:00 + 30 phút = hạn 14:30. Quá hạn phải gửi yêu cầu bổ sung công.'],
 'ot_open'=>['att','Mở chấm OT từ',1130,'giờ',0,1439,'Giờ trong ngày bắt đầu được bấm Chấm công OT.'],
 'ot_max_hours'=>['att','OT tối đa / lượt',12,'tiếng',1,24,'Áp dụng khi chấm hộ OT.'],
 'ot_auto_min'=>['att','Tự đóng OT quên kết thúc sau khách cuối',120,'phút',30,720,'Khách cuối chụp xong 21:00 + 120 phút: 23:00 vẫn chưa kết thúc OT thì hệ thống tự đóng, giờ ra = 21:00, ghi Event log Nhắc nhở 0 điểm.'],
 'ot_remind_min'=>['att','Nhắc kết thúc OT sau khách cuối',15,'phút',0,600,'Telegram nhắc nhân viên kết thúc OT; nhắc thêm lần 2 trước giờ tự đóng 1 tiếng.'],
 'late_grace_min'=>['att','Đi muộn sau khách đầu',30,'phút',0,240,'30 = khách 10:00, checkin trong phút 10:30 vẫn đúng giờ, từ 10:31 là muộn.'],
 'checkin_close_min'=>['att','Đóng điểm danh sau',60,'phút',0,600,'Chấm vào lần đầu quá số phút này sau khách đầu tiên thì không tính công (Ghi có mặt).'],
 'empty_min_minutes'=>['att','Ca không khách: ở lại tối thiểu',120,'phút',0,600,''],
 'empty_note_min'=>['att','Ca không khách: ghi việc ít nhất',10,'ký tự',0,500,''],
 'outdoor_early_min'=>['att','Ngoại cảnh: điểm danh trước giờ chụp',60,'phút',0,600,'Nút Điểm danh ngoại cảnh hiện từ số phút này trước giờ chụp tới sau giờ chụp xong cùng số phút.'],
 'outdoor_accuracy'=>['att','Ngoại cảnh: sai số GPS tối đa',300,'m',20,5000,'Chấm công ngoại cảnh không xét bán kính studio, chỉ cần GPS đủ chính xác để lưu vị trí.'],
 'avail_min'=>['avail','Số ca tối thiểu / tuần',10,'ca',0,14,'Phải tick đủ mới bấm Chốt.'],
 'avail_urgent_days'=>['avail','Nghỉ gấp nếu bỏ ca trong',2,'ngày',0,14,'Bỏ ca đã chốt trong số ngày này là nghỉ gấp.'],
 'avail_weekend'=>['avail','Thứ 7, CN bắt buộc đi làm',1,'bật',0,1,'1 = bật (tự tính đã đăng ký, không bỏ được), 0 = tắt.'],
 'gps_accuracy'=>['att','Sai số GPS tối đa ở studio',100,'m',10,1000,'GPS sai số lớn hơn mức này (hoặc lớn hơn bán kính studio) thì chưa cho chấm công.'],
 'team_price'=>['book','Giá Team / người',349000,'đ',0,100000000,'Tính tiền khách Team (số người × giá) ở lịch chụp và tin tiền mặt. Mã gói trên Sheet vẫn là 349.'],
 'booking_debt_lock'=>['book','Thiếu thanh toán hôm trước thì khóa chấm vào',1,'bật',0,1,'Bật: người lên lịch chụp phải ghi đủ gói, thanh toán, tiền make up, thực nhận của các ngày trước mới chấm vào được.'],
 'booking_from'=>['book','Đặt lịch sớm nhất',420,'giờ',0,1439,'Giờ bắt đầu chụp sớm nhất được đặt lịch.'],
 'booking_to'=>['book','Chụp xong muộn nhất',1320,'giờ',0,1439,'Giờ khách chụp xong muộn nhất (giờ bắt đầu + độ dài gói).'],
 'advance_review_hours'=>['other','Hạn duyệt ứng lương',24,'tiếng',1,720,'Quản lý / Admin duyệt phiếu ứng lương trong số tiếng này.'],
 'tg_checkin_min'=>['other','Nhắc chấm vào sau giờ khách',10,'phút',0,240,'Telegram nhắc nhân viên chưa chấm vào, tính từ giờ khách đầu tiên của ca.'],
 'tg_checkout_min'=>['other','Nhắc chấm ra sau hết ca',5,'phút',0,240,'Telegram nhắc chấm ra, tính từ giờ hết ca.'],
 'meeting_remind_min'=>['other','Nhắc biên bản họp cách nhau',10,'phút',1,1440,'Nút Nhắc người chưa xác nhận biên bản bấm lại được sau số phút này.'],
 'avail_remind_1'=>['avail','Nhắc chốt ca lần 1 (T7, CN)',540,'giờ',0,1439,'Telegram nhắc người chưa chốt ca tuần tới.'],
 'avail_remind_2'=>['avail','Nhắc chốt ca lần 2 (T7, CN)',1200,'giờ',0,1439,'Chủ nhật lần này gửi thêm danh sách người chưa chốt cho Admin / Quản lý.'],
 'tip_cheer'=>['other','Báo Tip lên box chat nhóm',1,'bật',0,1,'Có Tip mới thì bot gửi tin vào box chat nhóm cho cả team thấy. Cần chọn nhóm trước (gõ /nhom trong nhóm).'],
 'outdoor_notice'=>['other','Báo ca ngoại cảnh cho nhân viên',1,'bật',0,1,'Telegram nhắn riêng từng nhân viên khi có ca ngoại cảnh mới, trước 1 ngày, và sau khi chấm ra hôm trước.'],
 'outdoor_lock'=>['avail','Có ca ngoại cảnh thì không được nghỉ',1,'bật',0,1,'Bật: ngày có ca ngoại cảnh tự tính đã đăng ký cả 2 ca, không bỏ ca, không nghỉ gấp, không xin off được.'],
 'outdoor_notice_at'=>['other','Giờ nhắc ngoại cảnh trước 1 ngày',540,'giờ',0,1380,'Mỗi ngày tới giờ này, nếu ngày mai có ca ngoại cảnh thì nhắn từng nhân viên.'],
 'support_max_photos'=>['other','Ảnh tối đa / yêu cầu Hỗ trợ',3,'ảnh',0,10,''],
 'statement_max_photos'=>['other','Ảnh tối đa / lần nộp tường trình',6,'ảnh',1,10,'Mỗi trang giấy một ảnh.'],
 'task_max_photos'=>['other','Ảnh tối đa / việc',10,'ảnh',1,20,'Số ảnh bắt buộc chọn được khi giao việc và số ảnh gửi tối đa khi báo xong.'],
 'unit_349'=>['units','Team 349 / người',1,'suất',0,50,''],
 'unit_399'=>['units','Gói 399',1,'suất',0,50,''],
 'unit_699'=>['units','Gói 699',1,'suất',0,50,''],
 'unit_999'=>['units','Couple / Body 999',2,'suất',0,50,''],
 'unit_1499'=>['units','Gói 1499',4,'suất',0,50,''],
 'unit_2999'=>['units','Gói 2999',8,'suất',0,50,''],
 // Full khách ngày (chủ dự án chốt 25/12/2026): ngày cả studio đủ số khách thì mỗi thợ có chấm công hôm đó được thưởng. Số khách theo gói khác số suất hoa hồng.
 'full_day_target'=>['full','Đủ khách trong ngày',10,'khách',0,200,'Ngày nào cả studio chụp đủ số khách này là ngày full. 0 = tắt.'],
 'full_day_vnd'=>['full','Thưởng mỗi người / ngày full',100000,'đ',0,100000000,'Mỗi nhân viên có khoản Full khách ngày và có chấm công hôm đó.'],
 'full_349'=>['full','Team 349 / người',1,'khách',0,50,''],
 'full_399'=>['full','Gói 399',1,'khách',0,50,''],
 'full_699'=>['full','Gói 699',1,'khách',0,50,''],
 'full_999'=>['full','Couple / Body 999',2,'khách',0,50,''],
 'full_1499'=>['full','Gói 1499',2,'khách',0,50,''],
 'full_2999'=>['full','Gói 2999',4,'khách',0,50,''],
];
const RULE_SETTING_GROUPS=['kpi'=>'Event log / KPI','pay'=>'Lương / thưởng','units'=>'Số suất hoa hồng theo gói','full'=>'Full khách ngày','att'=>'Chấm công','avail'=>'Đăng ký ca','book'=>'Lịch chụp','other'=>'Ứng lương · Telegram · ảnh'];
// Đợt 2 (chủ dự án yêu cầu 09/12/2026): chấm công, đăng ký ca. Giờ trong ngày (đơn vị 'giờ') lưu bằng số phút từ 0:00.
function late_hm_label(int $ms): string {return gmdate('H:i',intdiv($ms,1000)+25200);}
function hm_label(int $minutes): string {return sprintf('%02d:%02d',intdiv($minutes,60)%24,$minutes%60);}
function checkout_grace_ms(?string $month=null): int {return rule_setting('checkout_grace_min',$month)*60000;}
function late_grace_ms(?string $month=null): int {return rule_setting('late_grace_min',$month)*60000;}
function checkin_close_ms(?string $month=null): int {return rule_setting('checkin_close_min',$month)*60000;}
function rule_settings_app(?App $a=null): ?App {static $app=null;if($a!==null)$app=$a;return $app;}
function rule_settings_rows(bool $reset=false): array {
 static $rows=null;if($reset){$rows=null;return [];}
 if($rows===null){$rows=[];$a=rule_settings_app();if($a)try{foreach($a->all('SELECT skey,month_from,value FROM {{rule_settings}} ORDER BY month_from') as $r)$rows[$r['skey']][$r['month_from']]=(int)$r['value'];}catch(Throwable $e){$rows=[];}}
 return $rows;
}
// Giá trị của $key áp dụng cho tháng $month (YYYY-MM, mặc định tháng hiện tại).
function rule_setting(string $key,?string $month=null): int {
 $def=rule_setting_def($key);if(!$def)throw new LogicException('Unknown rule setting '.$key);
 $month=$month?:substr(local_day(now_ms()),0,7);$v=$def[2];foreach(rule_settings_rows()[$key]??[] as $from=>$val)if($from<=$month)$v=$val;return $v;
}
// Định nghĩa một mục: RULE_SETTINGS, hoặc số suất của gói chụp thêm sau (unit_<giá>, Đợt 4) lấy mặc định từ gói.
function rule_setting_def(string $key): ?array {
 if(isset(RULE_SETTINGS[$key]))return RULE_SETTINGS[$key];
 if(preg_match('/^unit_(\d{2,5})$/D',$key,$m))foreach(booking_packages() as $p)if(ctype_digit($p['key'])&&$p['price']===(int)$m[1])return ['units',$p['name'],$p['units'],'suất',0,50,''];
 if(preg_match('/^full_(\d{2,5})$/D',$key,$m))foreach(booking_packages() as $p)if(ctype_digit($p['key'])&&$p['price']===(int)$m[1])return ['full',$p['name'],1,'khách',0,50,''];
 return null;
}
// Thang điểm Event log: [0 Nhắc nhở, Lỗi, Cảnh cáo, Kỷ luật].
function kpi_tiers(?string $month=null): array {return [0,rule_setting('kpi_tier_1',$month),rule_setting('kpi_tier_2',$month),rule_setting('kpi_tier_3',$month)];}
// Các con số giao diện cần (tháng hiện tại), trả trong /me.
function rule_settings_public(): array {
 return ['tiers'=>kpi_tiers(),'fixed_min'=>rule_setting('kpi_fixed_min'),'kpi_monthly'=>rule_setting('kpi_monthly'),'point_vnd'=>rule_setting('kpi_point_vnd'),'late'=>[rule_setting('late_1'),rule_setting('late_2'),rule_setting('late_3')],
  'attendance_bonus'=>rule_setting('attendance_bonus'),'attendance_days'=>rule_setting('attendance_days'),'outdoor'=>rule_setting('outdoor_bonus'),'retouch'=>rule_setting('retouch_vnd'),'meal'=>rule_setting('meal_vnd'),'fanpage'=>rule_setting('fanpage_vnd'),'ot_factor'=>rule_setting('ot_factor'),'empty_pct'=>rule_setting('empty_shift_pct'),'credit_late'=>rule_setting('credit_late_min'),'checkout_grace'=>rule_setting('checkout_grace_min'),'ot_open'=>rule_setting('ot_open'),'ot_max_hours'=>rule_setting('ot_max_hours'),'gps_accuracy'=>rule_setting('gps_accuracy'),'late_grace'=>rule_setting('late_grace_min'),'checkin_close'=>rule_setting('checkin_close_min'),'empty_min'=>rule_setting('empty_min_minutes'),'avail_min'=>rule_setting('avail_min'),'avail_urgent'=>rule_setting('avail_urgent_days'),'team_price'=>rule_setting('team_price'),'booking_from'=>rule_setting('booking_from'),'booking_to'=>rule_setting('booking_to'),'advance_hours'=>rule_setting('advance_review_hours'),'support_photos'=>rule_setting('support_max_photos'),'task_photos'=>rule_setting('task_max_photos'),'meeting_remind'=>rule_setting('meeting_remind_min'),'avail_weekend'=>rule_setting('avail_weekend'),'packages'=>array_map(fn($p)=>array_intersect_key($p,array_flip(['key','price','name','minutes','team','hidden'])),booking_packages()),'groups'=>array_map(fn($k,$g)=>['key'=>$k]+$g,array_keys(payroll_groups()),payroll_groups()),'lists'=>array_map(fn($n)=>['all'=>rule_list($n,true),'active'=>array_keys(rule_list($n))],array_combine(array_keys(RULE_LISTS),array_keys(RULE_LISTS)))];
}

// ===== Danh sách lựa chọn sửa được (Đợt 3, chủ dự án yêu cầu 09/12/2026) =====
// Lưu meta 'list_<tên>' = [{key,label,hidden}]. Mã (key) giữ nguyên khi đổi tên nên dữ liệu cũ vẫn khớp; ẩn thì không chọn mới được
// nhưng dữ liệu cũ vẫn hiện tên. Mục khóa (locked) là mục hệ thống tự dùng, không ẩn được. Chỉ Admin sửa (rule_settings_routes).
const RULE_LISTS=[
 'support_categories'=>['Loại yêu cầu Hỗ trợ',['equipment'=>'Thiết bị / cơ sở vật chất','shift'=>'Đổi ca / nghỉ','pay'=>'Lương / thưởng','other'=>'Khác'],['other']],
 'log_categories'=>['Loại sự việc Event log',['missing_punch'=>'Quên chấm công','late'=>'Đi trễ','early_out'=>'Về sớm','absence'=>'Vắng ca','customer'=>'Khách hàng','task'=>'Công việc','other'=>'Khác'],['missing_punch','late','absence','other']],
 'booking_makeup'=>['Make up (Lịch chụp)',['nam'=>'Nam','nu'=>'Nữ','toc'=>'Làm Tóc'],[]],
 'booking_special'=>['Đặc biệt (Lịch chụp)',['oto'=>'Ô TÔ','ngoai'=>'Ngoại Cảnh','nhom'=>'Nhóm tại Stu','sanpham'=>'Sản Phẩm'],[]],
 // Thu chi (chủ dự án yêu cầu 14/12/2026): danh mục khoản chi / khoản thu khác nhập tay.
 'cash_out'=>['Danh mục chi (Thu chi)',['rent'=>'Mặt bằng','utility'=>'Điện, nước, internet','makeup'=>'Trả thợ make up','props'=>'Đạo cụ, trang phục','equipment'=>'Thiết bị, sửa chữa','print'=>'In ảnh, khung ảnh','ads'=>'Quảng cáo','food'=>'Ăn uống','other'=>'Khác'],['other']],
 'cash_in'=>['Danh mục thu khác (Thu chi)',['product'=>'Bán sản phẩm','print'=>'In ảnh, khung ảnh','rent'=>'Cho thuê đồ','other'=>'Khác'],['other']],
];
function rule_list_items(string $name,bool $reset=false): array {
 static $cache=[];if($reset){$cache=[];return [];}if(isset($cache[$name]))return $cache[$name];
 $items=[];foreach(RULE_LISTS[$name][1] as $k=>$l)$items[]=['key'=>(string)$k,'label'=>$l,'hidden'=>false];
 $a=rule_settings_app();if($a)try{$saved=json_decode((string)$a->meta('list_'.$name),true);if(is_array($saved)&&$saved)$items=array_values(array_filter(array_map(fn($x)=>is_array($x)&&isset($x['key'],$x['label'])?['key'=>(string)$x['key'],'label'=>(string)$x['label'],'hidden'=>!empty($x['hidden'])]:null,$saved)));}catch(Throwable $e){}
 return $cache[$name]=$items;
}
// key => nhãn; $all=true gồm cả mục đã ẩn (để hiện tên cho dữ liệu cũ).
function rule_list(string $name,bool $all=false): array {$out=[];foreach(rule_list_items($name) as $i)if($all||!$i['hidden'])$out[$i['key']]=$i['label'];return $out;}

// ===== Đợt 4 (chủ dự án yêu cầu 09/12/2026): gói chụp, nhóm thưởng, cách chia Tip, thợ mặc định =====
// Gói chụp: meta 'booking_packages' = [{key,price,name,minutes,team,units,hidden}]. Mã gói = giá (chữ số, khớp ô Gói trên Sheet: "699", "Couple 999"),
// riêng Body 999 mã 'body' (cùng giá Couple). Giá của gói đã có không đổi được (Sheet nhận gói theo số giá): đổi giá = thêm gói mới + ẩn gói cũ.
// Team 349 (mã 349) là gói tính theo người, giữ chỗ 1–4 tiếng. Số tiếng sửa được (Sheet nhận qua Apps Script mỗi lần đồng bộ).
// Số suất hoa hồng mỗi gói vẫn ở Cài đặt quy định (unit_<giá>, theo tháng); 'units' chỉ là mặc định khi thêm gói.
const BOOKING_PACKAGE_DEFAULT=[
 ['key'=>'399','price'=>399,'name'=>'399k','minutes'=>60,'team'=>false,'units'=>1],
 ['key'=>'699','price'=>699,'name'=>'699k','minutes'=>60,'team'=>false,'units'=>1],
 ['key'=>'999','price'=>999,'name'=>'Couple 999k','minutes'=>120,'team'=>false,'units'=>2],
 ['key'=>'body','price'=>999,'name'=>'Body 999k','minutes'=>120,'team'=>false,'units'=>2],
 ['key'=>'1499','price'=>1499,'name'=>'1499k','minutes'=>120,'team'=>false,'units'=>4],
 ['key'=>'2999','price'=>2999,'name'=>'2999k','minutes'=>120,'team'=>false,'units'=>8],
 ['key'=>'349','price'=>349,'name'=>'Team 349k','minutes'=>0,'team'=>true,'units'=>1],
];
// Độ dài lịch khi ô Gói trống (399/699 khách tới mới chọn) hoặc gói lạ không có "Giữ N tiếng".
const BOOKING_DEFAULT_MINUTES=60;
function booking_packages(bool $reset=false): array {
 static $cache=null;if($reset){$cache=null;return [];}if($cache!==null)return $cache;
 $list=array_map(fn($p)=>$p+['hidden'=>false],BOOKING_PACKAGE_DEFAULT);$a=rule_settings_app();
 if($a)try{$saved=json_decode((string)$a->meta('booking_packages'),true);if(is_array($saved)&&$saved){$by=array_column($list,null,'key');$out=[];
  foreach($saved as $x){if(!is_array($x)||!isset($x['key'],$x['price'],$x['name']))continue;$k=(string)$x['key'];$base=$by[$k]??null;
   $out[]=['key'=>$k,'price'=>$base['price']??(int)$x['price'],'name'=>(string)$x['name'],'minutes'=>(int)($x['minutes']??BOOKING_DEFAULT_MINUTES),'team'=>$base['team']??false,'units'=>(int)($x['units']??($base['units']??1)),'hidden'=>!empty($x['hidden'])];unset($by[$k]);}
  $list=array_merge($out,array_values($by));}}catch(Throwable $e){}
 return $cache=$list;
}
// Gói theo mã (399, 'body', 349…); null nếu không có.
function booking_package_find(int|string|null $code): ?array {if($code===null||$code==='')return null;foreach(booking_packages() as $p)if($p['key']===(string)$code)return $p;return null;}

// Nhóm thưởng: meta 'payroll_groups' = [{key,label,kinds,hidden}]. Mỗi nhóm tick các khoản được hưởng; nhân viên chọn nhóm trong hồ sơ.
// Tiền khách Tips chia đều cho Nhân viên đang làm thuộc nhóm có khoản Tips (trước đây: mọi Nhân viên, Tip chia 3).
// Ngoại cảnh chỉ xét người thuộc nhóm có khoản Ngoại cảnh. Nhóm 'photo' là nhóm mặc định, không ẩn được.
const PAYROLL_GROUP_KINDS=['attendance'=>'Chuyên cần','booking'=>'Hoa hồng khách chụp','ot'=>'Hoa hồng khách OT','tips'=>'Tiền khách Tips (được chia Tip)','no_customer'=>'Ca làm không có khách','meal'=>'Ăn uống','outdoor'=>'Ngoại cảnh','retouch'=>'Chỉnh ảnh','praise'=>'Nóng / Khen','referral'=>'Giới thiệu khách','full_day'=>'Full khách ngày','fanpage'=>'Trực Fanpage (cố định / tháng)'];
const PAYROLL_GROUP_DEFAULT=[
 ['key'=>'photo','label'=>'Thợ chụp','kinds'=>['attendance','booking','ot','tips','no_customer','meal','outdoor','retouch','praise','referral','full_day']],
 ['key'=>'fanpage','label'=>'Trực Fanpage','kinds'=>['attendance','ot','tips','no_customer','meal','fanpage']],
];
// key => [label, kinds, hidden]
function payroll_groups(bool $reset=false): array {
 static $cache=null;if($reset){$cache=null;return [];}if($cache!==null)return $cache;
 $out=[];foreach(PAYROLL_GROUP_DEFAULT as $g)$out[$g['key']]=['label'=>$g['label'],'kinds'=>$g['kinds'],'hidden'=>false];
 $a=rule_settings_app();if($a)try{$saved=json_decode((string)$a->meta('payroll_groups'),true);if(is_array($saved)&&$saved){$list=[];
  foreach($saved as $x)if(is_array($x)&&isset($x['key'],$x['label'])&&is_array($x['kinds']??null))$list[(string)$x['key']]=['label'=>(string)$x['label'],'kinds'=>array_values(array_intersect(array_keys(PAYROLL_GROUP_KINDS),$x['kinds'])),'hidden'=>!empty($x['hidden'])];
  if(isset($list['photo']))$out=$list+$out;}}catch(Throwable $e){}
 return $cache=$out;
}
// Mọi khoản nhóm được hưởng (gồm Chuyên cần, Hoa hồng khách chụp / OT). Nhóm không còn thì theo Thợ chụp.
function payroll_group_kinds(?string $key): array {$g=payroll_groups();return ($g[$key??'photo']??$g['photo'])['kinds'];}
function payroll_group_has(?string $key,string $kind): bool {return in_array($kind,payroll_group_kinds($key),true);}
function payroll_group_label(?string $key): string {$g=payroll_groups();return ($g[$key??'photo']??$g['photo'])['label'];}

// Thợ mặc định khi Sheet bỏ trống cả 2 cột thợ: meta 'booking_default_marks' = [{from,main,support}] (mã tài khoản, 0 = không có),
// áp dụng cho lịch có ngày chụp từ 'from'; lịch trước đó giữ thợ cũ. Chưa có mốc thì Huy chính - Cường phụ (BOOKING_DEFAULT_STAFF).
function booking_default_marks(): array {
 $a=rule_settings_app();if(!$a)return [];try{$m=json_decode((string)$a->meta('booking_default_marks'),true);}catch(Throwable $e){return [];}
 $out=[];foreach(is_array($m)?$m:[] as $x)if(is_array($x)&&is_string($x['from']??null))$out[]=['from'=>$x['from'],'main'=>(int)($x['main']??0),'support'=>(int)($x['support']??0),'by'=>(string)($x['by']??''),'at'=>(int)($x['at']??0)];
 usort($out,fn($p,$q)=>strcmp($p['from'],$q['from']));return $out;
}

