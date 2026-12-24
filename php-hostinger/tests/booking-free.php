<?php
// Khách chụp lại · 0đ (24/12/2026): không đòi tiền, Thu chi 0đ, vẫn tính hoa hồng, báo Admin / Quản lý.
foreach(['bootstrap','telegram','bookings','people-finance','tasks','availability','workflows','api'] as $f)require_once __DIR__.'/../site/nhansu-private/lib/'.$f.'.php';
$a=new App('/var/nhansu-private');$n=0;function verify($v,$m){global $n;if(!$v)throw new RuntimeException('FAIL: '.$m);$n++;}
function denied(callable $f,string $want){try{$f();}catch(HttpError $e){verify(str_contains($e->getMessage(),$want),$want.' / '.$e->getMessage());return;}verify(false,'không chặn: '.$want);}
try{$a->tx(function()use($a){$now=now_ms();$y=local_day($now-86400000);$month=substr($y,0,7);$a->meta('booking_deposit_from','2020-01-01');
 $a->run("UPDATE {{shoot_bookings}} SET status='cancelled' WHERE shoot_day>=?",[$month.'-01']);$admin=$a->one("SELECT * FROM {{users}} WHERE role='admin' AND archived=0 ORDER BY id LIMIT 1");
 $a->run("INSERT INTO {{users}}(name,email,password,role,employee_code,notes) VALUES('BF Nhan Vien','bf@f.test','x','employee','BF-1','')");$emp=$a->one('SELECT * FROM {{users}} WHERE id=LAST_INSERT_ID()');
 $add=function($min,$pkg,$pay='',$sur='',$tip='')use($a,$y){$id=uuid_v4();$a->run("INSERT INTO {{shoot_bookings}}(id,source_sheet,source_tab,source_row,shoot_day,minutes,package_label,customer_name,customer_phone,main_alias,support_alias,note,payment_label,surcharge_label,tip_label,sheet_fields_json,status,created_at,updated_at) VALUES(?,'t','Tháng 12',1,?,?,?,'Adam','','','','',?,?,?,?,'active',1,1)",[$id,$y,$min,$pkg,$pay,$sur,$tip,json_encode([['label'=>'Makeup','value'=>'Nam']])]);return $id;};
 $b=$add(900,'');$c=$add(960,'699','Tiền mặt','100000','50000');$t1=$add(1020,'Team 349');$t2=$add(1020,'349');
 $free=fn($id,$on=true,$why='Ảnh lần trước mờ')=>booking_routes($a,'/bookings/free',['id'=>$id,'on'=>$on,'reason'=>$why],'POST');$miss=fn()=>array_column(booking_checkout_missing($a,$y),'missing','id');
 $cb=function($id)use($a,$y){return array_column(cashbook_bookings($a,$y,$y,now_ms()),null,'id')[$id];};
 $a->user=$emp;denied(fn()=>$free($c),'quyền');$a->run('INSERT INTO {{booking_creators}} VALUES(?,?,?)',[$emp['id'],$admin['id'],$now]);
 verify($miss()[$b]===['package','payment','deposit','makeup'],'Trước khi đánh dấu: thiếu gói, thanh toán, cọc, make up');denied(fn()=>$free($b),'Chọn gói');denied(fn()=>$free($c,true,''),'lý do');
 booking_routes($a,'/bookings/package',['id'=>$b,'package'=>699],'POST');$free($b);verify(!isset($miss()[$b]),'Chụp lại: không còn thiếu gì');
 $x=$cb($b);verify($x['total']===0&&$x['deposit']===0&&$x['free']['reason']==='Ảnh lần trước mờ'&&$x['free']['name']==='BF Nhan Vien','Thu chi 0đ, ghi người đánh dấu');
 $units=booking_customer_items($a,$a->all('SELECT * FROM {{shoot_bookings}} WHERE id=?',[$b]))[$b];verify($units['units']===1&&$units['customers']===1,'Vẫn tính hoa hồng và số khách');
 verify(booking_cash_day($a,$y)&&task_cash_lines($a,$y)[1]===799000,'Trước: lịch 699 tiền mặt + phụ thu');$old=$cb($c)['total'];cashbook_routes($a,'/cashbook/booking',['id'=>$c,'deposit'=>100000],'POST');
 $free($c);verify($cb($c)['total']===50000&&!booking_cash_day($a,$y)&&task_cash_lines($a,$y)[1]===0,'0đ, chỉ còn Tip; không vào tiền mặt cuối ngày');denied(fn()=>cashbook_routes($a,'/cashbook/booking',['id'=>$c,'deposit'=>1000],'POST'),'chụp lại');
 $free($t1);verify(!isset($miss()[$t1])&&!isset($miss()[$t2]),'Nhóm Team cùng giờ: cả nhóm');
 $row=array_column(booking_routes($a,'/bookings',[],'GET')[1]['rows']??[],null,'id')[$b]??null;if($row)verify(isset($row['free'])&&empty($row['payment_due'])&&empty($row['deposit_due'])&&empty($row['makeup_due'])&&empty($row['received_due']),'Thẻ không còn nhãn đòi tiền');
 $free($c,false);verify($cb($c)['total']===$old&&$cb($c)['deposit']===100000&&isset($miss()[$c]),'Bỏ đánh dấu: trở lại như cũ');
 $a->run('DELETE FROM {{telegram_links}}');foreach([[$admin['id'],'sep'],[$emp['id'],'nv']] as $l)$a->run('INSERT INTO {{telegram_links}}(user_id,chat_id,linked_at) VALUES(?,?,1)',$l);$a->config['telegram_token']='12345:'.str_repeat('x',30);$sent=[];$tg=new Telegram($a,function($m,$x)use(&$sent){$sent[]=$x;return ['ok'=>true,'result'=>['message_id'=>1]];});
 booking_free_tick($a,null,$tg);verify(count($sent)===2&&$sent[0]['chat_id']==='sep'&&str_contains(implode($sent[0]['text']==''?[]:array_column($sent,'text')),'Ảnh lần trước mờ')&&str_contains($sent[0]['text'],'BF Nhan Vien'),'Báo Admin: 2 tin (Team chỉ 1)');$sent=[];booking_free_tick($a,null,$tg);verify(!$sent,'Không gửi lặp');
 $a->user=$admin;$s=cashbook_routes($a,'/cashbook',[],'GET');verify($s[0]===200,'Trang Thu chi chạy');
 throw new RuntimeException('RB');});}catch(RuntimeException $e){if($e->getMessage()!=='RB')throw $e;}
echo "PASS $n booking free checks\n";
