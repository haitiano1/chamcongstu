<?php
// Full khách ngày tự tính (chủ dự án chốt 25/12/2026): đủ 10 khách/ngày thì mỗi thợ có chấm công được 100.000đ. Chạy trong giao dịch rồi hoàn tác.
foreach(['bootstrap','telegram','bookings','people-finance','tasks','availability'] as $f)require_once __DIR__.'/../site/nhansu-private/lib/'.$f.'.php';
$a=new App('/var/nhansu-private');$n=0;function verify($v,$m){global $n;if(!$v)throw new RuntimeException('FAIL: '.$m);$n++;}
function denied(callable $fn,int $status,string $m){try{$fn();}catch(HttpError $e){verify($e->status===$status,$m.' ('.$e->status.' '.$e->getMessage().')');return;}verify(false,$m.' (không bị chặn)');}
try{$a->tx(function()use($a){
 $month='2026-12';$a->run('UPDATE {{payroll_closures}} SET reopened_at=1 WHERE month=?',[$month]);$a->run("DELETE FROM {{rule_settings}} WHERE skey LIKE 'full\\_%'");$a->run("DELETE FROM {{meta}} WHERE `key` IN ('bonus_self','payroll_groups','booking_packages')");rule_settings_rows(true);payroll_groups(true);booking_packages(true);
 $a->run("UPDATE {{shoot_bookings}} SET status='cancelled' WHERE shoot_day LIKE '2026-12-%'");
 $make=function(string $k,string $role)use($a){$a->run("INSERT INTO {{users}}(name,email,password,role,employee_code,notes) VALUES(?,?,'x',?,?,'')",['FD '.$k,'fd.'.$k.'@local.test',$role,'FD-'.$k]);return $a->one('SELECT * FROM {{users}} WHERE id=LAST_INSERT_ID()');};
 $huy=$make('huy','employee');$cuong=$make('cuong','employee');$tin=$make('tin','employee');$m=$make('ql','manager');$admin=$make('ad','admin');$a->run("INSERT INTO {{payroll_profiles}} VALUES(?,'fanpage',?,1)",[$tin['id'],$m['id']]);$a->user=$m;
 $book=function(string $day,int $min,string $pkg,string $status='active')use($a){$id=uuid_v4();$a->run("INSERT INTO {{shoot_bookings}}(id,source_sheet,source_tab,source_row,shoot_day,minutes,package_label,customer_name,customer_phone,main_alias,support_alias,note,status,created_at,updated_at) VALUES(?,'FD','Tháng 12',2,?,?,?,'Khách','','','','',?,?,?)",[$id,$day,$min,$pkg,$status,now_ms(),now_ms()]);return $id;};
 $in=fn(array $u,string $day,string $shift='day_first')=>$a->run("INSERT INTO {{events}}(user_id,type,time,shift,work_date,source,reason) VALUES(?,'in',?,?,?,'self','')",[$u['id'],day_time($day,9),$shift,$day]);
 foreach(['399'=>1,'699'=>1,'Couple 999'=>2,'Body 999'=>2,'1499'=>2,'2999'=>4,'Team 349'=>1,''=>1,'gói lạ 123'=>1] as $l=>$w)verify(full_day_weight((string)$l,$month)===$w,"Gói '$l' = $w khách");
 $end=day_time('2027-01-02');$full=fn(?int $now=null)=>full_day_month($a,$month,$now??$end);
 // 05/12: 399 + 699 + 999 + 1499 = 6, thêm 2999 = 10.
 foreach([[540,'399'],[600,'699'],[660,'Couple 999'],[780,'1499']] as [$t,$p])$book('2026-12-05',$t,$p);$book('2026-12-05',900,'2999','cancelled');
 verify($full()===[],'6 khách chưa full, lịch hủy không tính');$last=$book('2026-12-05',960,'2999');$f=$full();verify(count($f)===1&&$f[0]['customers']===10&&count($f[0]['items'])===5,'Đủ 10 khách là full');
 verify($full(day_time('2026-12-05')+959*60000)===[]&&count($full(day_time('2026-12-05')+960*60000))===1,'Khách chưa tới giờ chụp thì chưa tính');
 // 06/12: Team 2 dòng cùng giờ, nhập 9 người + 1 khách = 10.
 $t1=$book('2026-12-06',600,'Team 349');$book('2026-12-06',600,'Team 349');$book('2026-12-06',700,'');verify(full_day_counts($a,'2026-12-06','2026-12-06')['2026-12-06']['customers']===3,'Team chưa nhập: mỗi dòng 1 khách');
 $a->run('INSERT INTO {{booking_team_counts}}(booking_id,price,count,updated_by,updated_at) VALUES(?,349,9,?,1)',[$t1,$m['id']]);verify(count($full())===2&&$full()[1]['customers']===10,'Team 9 người + 1 khách = 10');
 $in($huy,'2026-12-05');$in($huy,'2026-12-06','ot');$in($cuong,'2026-12-05');$in($tin,'2026-12-05');
 $row=function(array $u)use($a,$month){$a->user=$GLOBALS['mgr'];return array_values(array_filter(payroll_apply($a,$month,$a->summaries($month)),fn($p)=>(int)$p['id']===(int)$u['id']))[0];};$GLOBALS['mgr']=$m;
 $h=$row($huy);$c=$row($cuong);$t=$row($tin);
 verify($h['full_day_count']===2&&$h['bonus_items']['full_day']===200000,'Huy đi làm 2 ngày full: 200.000đ (OT cũng tính)');
 verify($c['full_day_count']===1&&$c['bonus_items']['full_day']===100000&&count($c['full_day_days'])===2&&$c['full_day_days'][1]['present']===false,'Cường nghỉ 06/12: chỉ 100.000đ, vẫn thấy ngày không tính');
 verify(!isset($t['bonus_items']['full_day'])&&!isset($t['full_day_count']),'Tín nhóm Trực Fanpage không có khoản này');
 $v=visible_summary($huy,$h);verify(isset($v['full_day_days'],$v['full_day_rate'])&&!isset($v['monthly_salary']),'Nhân viên thấy ngày full của mình');
 // Số nhập tay trước đó chỉ để đối chiếu; không nhập tay / tự ghi thêm được.
 $was=$h['bonus_total'];$a->run("INSERT INTO {{payroll_bonuses}} VALUES(?,?,'full_day',50000,'web',?,1)",[$month,$huy['id'],$m['id']]);$h=$row($huy);verify($h['bonus_total']===$was&&$h['full_day_manual']===50000,'Số ghi tay cũ không cộng đôi');
 denied(fn()=>payroll_bonus_routes($a,'/payroll/bonuses/add',['id'=>uuid_v4(),'day'=>'2026-12-05','user_id'=>(int)$huy['id'],'kind'=>'full_day','amount'=>1000,'note'=>''],'POST'),400,'Không nhập tay');
 denied(fn()=>payroll_bonus_routes($a,'/payroll/bonuses/add',['day'=>'2026-12-05','kind'=>'full_day','amount'=>1000,'note'=>'','items'=>[['id'=>uuid_v4(),'user_id'=>(int)$tin['id']]]],'POST'),400,'Tín cũng không nhập tay');
 verify(!in_array('full_day',array_column(bonus_self_config($a)['items'],'key'),true),'Bỏ khỏi tự ghi thưởng');$a->meta('bonus_self',json_encode(['on'=>true,'items'=>[['key'=>'praise','label'=>'Nóng / Khen'],['key'=>'full_day','label'=>'Full khách ngày']]]));verify(array_keys(bonus_self_kinds($a,(int)$huy['id']))===['praise'],'Cài đặt cũ đã lưu cũng bỏ');
 // Sửa tay rồi về tự tính.
 $line=fn(?int $v)=>payroll_bonus_routes($a,'/payroll/line',['month'=>$month,'user_id'=>(int)$huy['id'],'kind'=>'full_day','amount'=>$v,'note'=>''],'POST');
 $line(150000);$h=$row($huy);verify($h['bonus_items']['full_day']===150000&&((array)$h['bonus_overrides'])['full_day']['auto']===200000,'Sửa tay giữ số tự tính để đối chiếu');$line(null);verify($row($huy)['bonus_items']['full_day']===200000,'Về tự tính');
 // Tháng trước 12/2026 vẫn nhập tay.
 verify(!in_array('full_day',payroll_auto_kinds('2026-11'),true)&&full_day_month($a,'2026-11',$end)===[],'Tháng 11 giữ nhập tay');
 // Cài đặt quy định: đổi mốc, tiền, số khách theo gói; 0 = tắt.
 $a->user=$admin;$g=rule_settings_routes($a,'/rule-settings',[],'GET')[1];$keys=array_column(array_filter($g['items'],fn($i)=>$i['group']==='full'),'key');verify(count($keys)===8&&count(array_unique($keys))===8,'Nhóm Full khách ngày có đủ 8 mục: '.implode(',',$keys));
 $set=fn(array $v)=>[$a->user=$admin,rule_settings_routes($a,'/rule-settings',['month_from'=>$month,'values'=>$v,'note'=>''],'POST')];
 $set(['full_day_vnd'=>120000,'full_2999'=>3]);$h=$row($huy);verify($h['full_day_count']===1&&$h['bonus_items']['full_day']===120000,'Đổi số khách gói 2999 và tiền thưởng');$set(['full_day_target'=>0]);$h=$row($huy);verify($h['bonus_items']['full_day']===0&&$h['full_day_days']===[],'Mốc 0 = tắt');$set(['full_day_target'=>10,'full_2999'=>4,'full_day_vnd'=>100000]);
 // GET /bookings trả số khách từng ngày của cả studio, kể cả Lịch của tôi; Makeup không có.
 $_GET=['month'=>$month,'page'=>1,'scope'=>'mine'];$a->user=$huy;$b=booking_routes($a,'/bookings',[],'GET')[1];verify($b['rows']===[]&&$b['full_day']['target']===10&&$b['full_day']['kpi']===100&&((array)$b['full_day']['days'])['2026-12-05']===10,'Lịch của tôi vẫn đếm cả studio');
 $a->user=$make('mk','makeup');$_GET['scope']='all';verify(!isset(booking_routes($a,'/bookings',[],'GET')[1]['full_day']),'Makeup không thấy');
 $_GET=['month'=>'2026-11'];$a->user=$huy;verify(!isset(booking_routes($a,'/bookings',[],'GET')[1]['full_day']),'Tháng trước không hiện mốc');
 throw new RuntimeException('ROLLBACK_OK');
});}catch(RuntimeException $e){if($e->getMessage()!=='ROLLBACK_OK'){fwrite(STDERR,$e->getMessage()."\n".$e->getTraceAsString()."\n");exit(1);}}
echo "OK full-day: $n kiểm tra\n";
