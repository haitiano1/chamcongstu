<?php
// Nhân viên tự ghi thưởng từng dòng (chủ dự án yêu cầu 24/12/2026). Chạy trong giao dịch rồi hoàn tác.
foreach(['bootstrap','telegram','bookings','people-finance'] as $f)require_once __DIR__.'/../site/nhansu-private/lib/'.$f.'.php';
$a=new App('/var/nhansu-private');$n=0;function verify($v,$m){global $n;if(!$v)throw new RuntimeException('FAIL: '.$m);$n++;}
function denied(callable $fn,int $status,string $m){try{$fn();}catch(HttpError $e){verify($e->status===$status,$m.' ('.$e->status.' '.$e->getMessage().')');return;}verify(false,$m.' (không bị chặn)');}
try{$a->tx(function()use($a){
 $day=local_day(now_ms());$month=substr($day,0,7);$a->run('UPDATE {{payroll_closures}} SET reopened_at=1 WHERE month=?',[$month]);$a->run("DELETE FROM {{rule_settings}} WHERE skey='bonus_self_max'");$a->run("DELETE FROM {{meta}} WHERE `key`='bonus_self'");rule_settings_rows(true);
 $make=function(string $k,string $role)use($a){$a->run("INSERT INTO {{users}}(name,email,password,role,employee_code,notes) VALUES(?,?,'x',?,?,'')",['BS '.$k,'bs.'.$k.'@local.test',$role,'BS-'.$k]);return $a->one('SELECT * FROM {{users}} WHERE id=LAST_INSERT_ID()');};
 $huy=$make('huy','employee');$tin=$make('tin','employee');$m=$make('ql','manager');$a->run("INSERT INTO {{payroll_profiles}} VALUES(?,'fanpage',?,1)",[$tin['id'],$m['id']]);
 $go=fn(array $u,string $p,array $b=[],string $x='POST')=>[$a->user=$u,payroll_bonus_routes($a,$p,$b,$x)][1];
 $self=fn(array $u,int $amt,string $note='Sếp nói thưởng nóng',string $kind='praise',string $d='',string $id='')=>$go($u,'/payroll/bonuses/self',['id'=>$id?:uuid_v4(),'day'=>$d?:$day,'kind'=>$kind,'amount'=>$amt,'note'=>$note]);
 $sum=fn()=>(int)($a->scalar("SELECT amount FROM {{payroll_bonuses}} WHERE month=? AND user_id=? AND kind='praise'",[$month,$huy['id']])?:0);$row=function(?array $u=null)use($a,$month,$huy,$m){$u??=$huy;$a->user=$m;return array_values(array_filter(payroll_apply($a,$month,$a->summaries($month)),fn($p)=>(int)$p['id']===(int)$u['id']))[0];};
 $id=uuid_v4();verify($self($huy,20000,'Sếp nói thưởng nóng','praise','',$id)[0]===201&&$sum()===20000,'Ghi 1 dòng cộng ngay');verify(($self($huy,20000,'x lần 2','praise','',$id)[1]['already_saved']??false)&&$sum()===20000,'Gửi lại không cộng đôi');
 $id2=uuid_v4();$self($huy,50000,'Khách khen','praise','',$id2);$p=$row();verify($sum()===70000&&$p['bonus_items']['praise']===70000&&count($p['bonus_lines']['praise'])===2,'Phiếu lương có 2 dòng');
 verify(isset(visible_summary($huy,$p)['bonus_lines']),'Nhân viên thấy dòng của mình');
 denied(fn()=>$self($huy,20000,''),400,'Bắt buộc lý do');denied(fn()=>$self($huy,-5000),400,'Không ghi số âm');denied(fn()=>$self($huy,2000000),400,'Quá mức mỗi dòng');denied(fn()=>$self($huy,20000,'abc','meal'),400,'Khoản không cho tự ghi');denied(fn()=>$self($huy,20000,'abc','praise',local_day(now_ms()+86400000)),400,'Ngày tương lai');
 denied(fn()=>$self($m,20000),403,'Quản lý không dùng mục tự ghi');
 // Nhóm Trực Fanpage không có Nóng / Khen: vẫn ghi được, thành dòng riêng cộng vào Tổng thưởng.
 $was=$row($tin)['bonus_total'];$tid=uuid_v4();$self($tin,20000,'Sếp nói thưởng nóng','praise','',$tid);$self($tin,30000);$p=$row($tin);
 verify($p['bonus_total']===$was+50000&&count($p['custom_bonuses'])===1&&$p['custom_bonuses'][0]['name']==='Nóng / Khen'&&count($p['custom_bonuses'][0]['lines'])===2,'Tín ghi được, cộng Tổng thưởng');
 denied(fn()=>$go($tin,'/payroll/bonuses/self/delete',['id'=>$id]),404,'Không xóa dòng người khác');
 $go($huy,'/payroll/bonuses/self/delete',['id'=>$id]);verify($sum()===50000,'Tự xóa thì trừ lại');denied(fn()=>$go($huy,'/payroll/bonuses/self/delete',['id'=>$id]),409,'Không xóa 2 lần');
 $_GET=['month'=>$month];$r=$go($huy,'/payroll/bonus-entries',[],'GET')[1];$e=array_column($r['entries'],null,'id');verify(count($e)===2&&$e[$id]['deleted_at']!==null&&$e[$id]['deleted_by_name']==='BS huy','Lịch sử giữ dòng đã xóa');verify(array_keys((array)$r['self']['kinds'])===['praise','referral'],'Khoản tự ghi');
 $r=$go($tin,'/payroll/bonus-entries',[],'GET')[1];verify(count($r['entries'])===2,'Chỉ thấy dòng của mình');$go($tin,'/payroll/bonuses/self/delete',['id'=>$tid]);verify($row($tin)['bonus_total']===$was+30000,'Xóa dòng riêng thì trừ lại');
 $go($m,'/payroll/bonuses/self/delete',['id'=>$id2,'note'=>'Sai ngày']);verify($sum()===0&&!isset($row()['bonus_lines']),'Quản lý xóa');
 // Cài đặt: thêm khoản, tắt từng người, tắt khoản, tắt cả mục.
 $save=function(bool $on,array $items)use($a,$m){$a->user=$m;return rule_settings_extra_routes($a,'/rule-settings/bonus-self',['on'=>$on,'items'=>$items],'',now_ms());};
 $items=bonus_self_config($a)['items'];$items[0]['off']=[(int)$huy['id']];$items[1]['hidden']=true;$save(true,[...$items,['key'=>null,'label'=>'Quay TikTok','hidden'=>false,'off'=>[]]]);
 $new=array_search('Quay TikTok',bonus_self_kinds($a,(int)$huy['id']),true);verify($new&&!isset(bonus_self_kinds($a,(int)$huy['id'])['praise'])&&isset(bonus_self_kinds($a,(int)$tin['id'])['praise']),'Bật tắt theo người');
 denied(fn()=>$self($huy,20000),400,'Tắt với Huy');denied(fn()=>$self($tin,20000,'abc','referral'),400,'Khoản đã tắt');denied(fn()=>$self($huy,20000,'abc','full_day'),400,'Full khách ngày tự tính, không tự ghi');
 $was=$row()['bonus_total'];$self($huy,40000,'Quay clip',$new);verify($row()['bonus_total']===$was+40000&&$row()['custom_bonuses'][0]['name']==='Quay TikTok','Khoản mới cộng vào thưởng');
 $save(false,bonus_self_config($a)['items']);denied(fn()=>$self($huy,20000,'abc',$new),403,'Tắt cả mục');verify($row()['bonus_total']===$was+40000,'Tắt thì dòng đã ghi vẫn tính');
 throw new RuntimeException('ROLLBACK');
});}catch(RuntimeException $e){if($e->getMessage()!=='ROLLBACK')throw $e;}
echo "PASS $n bonus self checks\n";
