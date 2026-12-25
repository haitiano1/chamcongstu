<?php
// Đăng ký ca công khai cả team (25/12/2026): ai cũng thấy ai đăng ký, ai nghỉ từng ca. Giao dịch rồi hoàn tác.
foreach(['bootstrap','telegram','bookings','people-finance','tasks','availability'] as $f)require_once __DIR__.'/../site/nhansu-private/lib/'.$f.'.php';
$a=new App('/var/nhansu-private');$n=0;function verify($v,$m){global $n;if(!$v)throw new RuntimeException('FAIL: '.$m);$n++;}
try{$a->tx(function()use($a){
 $a->run("UPDATE {{users}} SET archived=1 WHERE role='employee'");$a->run('DELETE FROM {{telegram_links}}');
 $make=function(string $name)use($a){$k=bin2hex(random_bytes(4));$a->run("INSERT INTO {{users}}(name,email,password,role,employee_code,notes) VALUES(?,?,'x','employee',?,'')",[$name,$k.'@local.test','AB-'.$k]);return $a->one('SELECT * FROM {{users}} WHERE id=LAST_INSERT_ID()');};
 $huy=$make('Nguyễn Sỹ Huy');$cuong=$make('Nguyễn Hùng Cường');$tin=$make('Trần Phúc Tín');
 $week=gmdate('Y-m-d',strtotime(avail_this_week(now_ms()).'T00:00:00Z')+14*86400);$days=avail_days($week);$a->run('DELETE FROM {{shoot_bookings}} WHERE shoot_day>=? AND shoot_day<=?',[$days[0],$days[6]]);
 $post=fn(array $u,string $p,array $b)=>(function()use($a,$u,$p,$b){$a->user=$u;return availability_routes($a,$p,$b,'POST');})();
 $get=function(array $u)use($a,$week){$a->user=$u;$_GET=['week'=>$week];return availability_routes($a,'/availability',[],'GET')[1];};
 // Huy chọn đủ T3–T6 (8 ca) rồi chốt, nghỉ T2; Cường mới chọn Ca 1 T2, chưa chốt.
 for($i=1;$i<5;$i++)foreach(AVAIL_SHIFTS as $s)$post($huy,'/availability/toggle',['day'=>$days[$i],'shift'=>$s,'on'=>true]);
 $k=$days[0].'|day_first';$b=fn(array $r,string $name)=>array_column($r['board'],null,'name')[$name];
 verify($b($get($tin),'Huy')['off']===[],'Chưa chốt thì chưa coi là nghỉ');
 $post($huy,'/availability/commit',['week'=>$week]);$post($cuong,'/availability/toggle',['day'=>$days[0],'shift'=>'day_first','on'=>true]);
 $r=$get($tin);verify(count($r['board'])===3&&!isset($r['people'])&&!isset($r['cancels']),'Nhân viên thấy cả team, không thấy phần của quản lý');
 verify($b($r,'Huy')['committed']&&$b($r,'Huy')['off']===[$k,$days[0].'|day_second'],'Huy chốt, nghỉ T2 cả 2 ca');
 verify($b($r,'Cường')['on'][0]===$k&&!$b($r,'Cường')['committed']&&$b($r,'Cường')['off']===[],'Cường chọn Ca 1 T2, chưa chốt');
 verify(array_keys($b($r,'Tín'))===['id','name','committed','on','off'],'Không lộ lý do, lương, email');
 // Nghỉ gấp cũng là nghỉ; có ca ngoại cảnh thì cả team bắt buộc.
 $a->run('DELETE FROM {{shift_availability}} WHERE user_id=?',[$cuong['id']]);$a->run('INSERT INTO {{shift_cancellations}}(user_id,day,shift,cancelled_at,reason) VALUES(?,?,?,?,?)',[$cuong['id'],$days[0],'day_first',now_ms(),'việc riêng']);
 $r=$get($tin);verify($b($r,'Cường')['off']===[$k]&&!str_contains(json_encode($r['board'],JSON_UNESCAPED_UNICODE),'việc riêng'),'Nghỉ gấp hiện là nghỉ, không kèm lý do');
 $a->run("INSERT INTO {{shoot_bookings}}(id,source_sheet,source_tab,source_row,shoot_day,minutes,package_label,customer_name,customer_phone,main_alias,support_alias,note,status,created_at,updated_at) VALUES(?,'T','T',0,?,600,'699','K','','','','Ngoại cảnh','active',1,1)",[uuid_v4(),$days[0]]);
 $r=$get($tin);verify(($r['forced_why']->{$days[0]}??'')==='outdoor'&&$b($r,'Huy')['off']===[],'Ngày ngoại cảnh cả team đi làm');
 $dup=$make('Lê Văn Huy');$names=array_column($get($tin)['board'],'name');verify(in_array('Lê Văn Huy',$names,true)&&in_array('Nguyễn Sỹ Huy',$names,true),'Trùng tên gọi thì ghi cả tên');
 throw new RuntimeException('ROLLBACK_OK');
});}catch(RuntimeException $e){if($e->getMessage()!=='ROLLBACK_OK'){fwrite(STDERR,$e->getMessage()."\n".$e->getTraceAsString()."\n");exit(1);}}
echo "OK avail-board: $n kiểm tra\n";
