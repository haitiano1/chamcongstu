import { time24,bindTime24 } from './time24.js?v=20261102-24h1';
import {tipChips,tipToggle} from './tip-split.js?v=20261224-tip3';
import {RULES} from './rule-picker.js?v=20261224-log1';
// Bảng lương. Nhân viên giữ bảng công cũ (app.js); Admin/Quản lý xem bảng gọn, bấm tên mở phiếu lương
// tính từ trên xuống theo mẫu chủ dự án (31/10/2026): lương → OT → khách chụp → thưởng → tạm tính → KPI → tiền cuối.
const esc=s=>String(s??'').replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'})[c]);
const num=v=>new Intl.NumberFormat('vi-VN').format(v);
export const money=v=>new Intl.NumberFormat('vi-VN',{style:'currency',currency:'VND'}).format(v);
// Khoản nhập tay trên web, đúng thứ tự bảng thưởng của studio (đơn giá OT nằm ở dòng OT). Khóa phải khớp PAYROLL_BONUS_KINDS.
const MANUAL=[['tips','Tiền khách Tips'],['praise','Nóng / Khen'],['referral','Giới thiệu khách'],['outdoor','Ngoại cảnh'],['full_day','Full khách ngày'],['retouch','Chỉnh ảnh'],['no_customer','Ca làm không có khách'],['meal','Ăn uống'],['fanpage','Trực Fanpage']];
// Nhóm thưởng (chủ dự án chốt 02/11/2026): Thợ chụp (Huy, Cường) có mọi khoản; Trực Fanpage (Tín) chỉ Chuyên cần, Ca làm không có khách, Tips, Ăn uống (thêm 03/11/2026), Trực Fanpage 2tr.
const manualKinds=p=>p.bonus_kinds?MANUAL.filter(([k])=>p.bonus_kinds.includes(k)):MANUAL.filter(([k])=>k!=='fanpage'||p.bonus_items?.fanpage);
// Đợt 4: nhóm thưởng sửa được; không có khoản Hoa hồng khách chụp / OT thì hiện dòng "không áp dụng".
const noKind=(p,k)=>!!p.bonus_all_kinds&&!p.bonus_all_kinds.includes(k);
// Hoa hồng khách OT (chủ dự án yêu cầu 08/11/2026, từ 11/2026): lịch từ 19:00 có chấm OT trong giờ chụp, 1 lịch = 1 khách × mức × 2.
const otList=p=>(p.ot_booking_list||[]).map(i=>`${i.day.slice(8,10)}/${i.day.slice(5,7)} ${esc(i.time)}${i.customer_name?' · '+esc(i.customer_name):''}`).join(' · ');
const vnTime=t=>new Date(t+7*3600000).toISOString();
const hm=t=>vnTime(t).slice(11,16),dm=t=>{const v=vnTime(t);return `${v.slice(8,10)}/${v.slice(5,7)}`;};
const dur=o=>{const m=Math.round((o.out-o.in)/60000);return `${Math.floor(m/60)}h${String(m%60).padStart(2,'0')}`;};
// Khung OT trên phiếu (chủ dự án yêu cầu 01/12/2026: gọn, dễ nhìn, sửa giờ bằng popup): mỗi lượt OT một dòng ngày · vào → ra · thời lượng,
// Admin/Quản lý bấm ✎ mở popup sửa cả giờ vào và giờ ra. Nhân viên không thấy thời lượng (chỉ số lượt).
function otSessions(p,admin,hours){const ses=p.ot_sessions||[];if(!ses.length)return '';
 return `<ul class="ot-list">${ses.map((o,i)=>`<li><span class="ot-day">${dm(o.in)}</span><span class="ot-time">${hm(o.in)} → ${hm(o.out)}${vnTime(o.in).slice(0,10)!==vnTime(o.out).slice(0,10)?' <small>(hôm sau)</small>':''}</span>${hours?`<span class="ot-dur">${dur(o)}</span>`:''}${o.auto?' <span class="auto-close-tag" style="display:inline-block;padding:1px 7px;border-radius:999px;background:#fff4e5;color:#b54708;font-size:12px;font-weight:600;white-space:nowrap" title="Nhân viên không kết thúc OT, hệ thống tự đóng: giờ ra = lúc khách cuối chụp xong">🤖 Hệ thống tự đóng</span>':''}${admin&&o.in_id&&o.out_id?`<button type="button" class="slip-icon" data-ot-session="${i}" aria-label="Sửa giờ lượt OT ${dm(o.in)}" title="Sửa giờ">✎</button>`:''}</li>`).join('')}</ul>`;}
function otGuests(p){const list=p.ot_booking_list||[];if(!list.length)return '';
 return `<ul class="ot-guests">${list.map(i=>`<li><b>${i.day.slice(8,10)}/${i.day.slice(5,7)} ${esc(i.time)}</b><span>${esc(i.customer_name||'Khách')}</span></li>`).join('')}</ul>`;}
// Khay thu gọn (chủ dự án yêu cầu 17/12/2026): danh sách lượt OT và khách OT mặc định đóng, giữ trạng thái mở khi phiếu vẽ lại.
const openFolds=new Set();
document.addEventListener('toggle',e=>{const k=e.target.dataset?.fold;if(k)e.target.open?openFolds.add(k):openFolds.delete(k);},true);
const fold=(key,title,body)=>body?`<details class="ot-fold" data-fold="${esc(key)}"${openFolds.has(key)?' open':''}><summary>${title}</summary>${body}</details>`:'';
function otLines(line,p,admin=false,hours=false,acts=()=>''){if(p.ot_booking_rate===undefined)return null;const n=p.ot_booking_customers??0,ses=p.ot_sessions||[];
 const empty=ses.length&&!n?`<div class="slip-note"><span class="out">Không có lịch chụp nào trùng giờ các lượt OT.${admin?' Giờ sai thì bấm ✎ ở lượt OT để sửa.':' Giờ sai thì báo Quản lý sửa.'}</span></div>`:'';
 return fold(`${p.id}:ses`,`Các lượt OT <span>${ses.length} lượt</span>`,otSessions(p,admin,hours))
  +line('Khách chụp OT','Lịch có giờ chụp trùng lượt OT',`${num(n)} khách`,'',fold(`${p.id}:guests`,`Xem danh sách <span>${num((p.ot_booking_list||[]).length)} lịch</span>`,otGuests(p))+empty)
  +(p.ot_booking_rate?line('Hoa hồng khách OT',`${num(n)} × ${money(p.ot_booking_rate)} (${money(p.ot_booking_base??0)} × 2)${admin?overrideTag(p,'ot'):staffTag(p,'ot')}`,money(p.ot_bonus??0)+acts('ot','Hoa hồng khách OT',p.ot_bonus??0),p.ot_bonus?'':'muted'):line('Hoa hồng khách OT','Chưa có mức hoa hồng trong hồ sơ',money(p.ot_bonus??0)+acts('ot','Hoa hồng khách OT',p.ot_bonus??0),'muted'));}
// Khoản đã sửa tay: ghi chú "Đã sửa tay" kèm số tự tính để đối chiếu.
function overrideTag(p,k){const o=p.bonus_overrides?.[k];if(!o)return '';return ` <em class="slip-override" title="${esc(o.by||'')}">Đã sửa tay · tự tính ${money(o.auto)}${o.note?' · '+esc(o.note):''}</em>`;}
const openSlips=new Set();
// Ca làm không có khách (chủ dự án yêu cầu 02/11/2026, VD khách đầu tiên 15h thì Ca 1 không khách): số ca nhân viên chấm công
// mà cả studio không có khách theo lịch Sheet (unbookedShifts), kèm ngày từng ca; Admin/Quản lý xem thêm tổng ca trống cả tháng trên lịch.
const SHIFT_SHORT={day_first:'Ca 1',day_second:'Ca 2'};
const shiftList=keys=>{const by={};for(const k of keys)(by[k.slice(0,10)]??=[]).push(k.slice(11));return Object.entries(by).map(([d,s])=>`${d.slice(8,10)}/${d.slice(5,7)} ${s.length>1?'cả 2 ca':SHIFT_SHORT[s[0]]||''}`).join(', ');};
// Bổ sung công (chủ dự án yêu cầu 06/11/2026, VD khách cuối 13:30 chụp lấn sang Ca 2): Admin/Quản lý bấm từng ca của từng nhân viên trên phiếu lương,
// ca đó tính công và rời khoản Ca làm không có khách. edit=false (nhân viên, tháng đã chốt) chỉ xem.
const shiftName=k=>`${k.slice(8,10)}/${k.slice(5,7)} ${SHIFT_SHORT[k.slice(11)]||''}`;
// Ca Quản lý ghi không tính công (24/12/2026): mất lương cứng ca, hoa hồng khách đã chụp vẫn tính. Bật lại ở Bảng chấm công tháng.
function cutLine(line,p){const l=p.shiftCuts||[];return l.length?line('✂ Ca không tính công','Đã trừ khỏi số công · bật lại ở Bảng chấm công tháng',`${l.length} ca`,'',`<ul class="slip-cuts">${l.map(c=>`<li><b>${shiftName(c.key)}</b> · ${esc(c.note)}${c.by?` (${esc(c.by)})`:''}</li>`).join('')}</ul>`):'';}
function emptyShiftInfo(p,empty,show=!!empty,edit=false){const credits=p.shiftCredits||[],notes=Object.entries(p.emptyNotes||{}),off=p.emptyOff||[],early=p.emptyEarly||[];if(!show&&!p.unbookedShifts&&!credits.length&&!off.length&&!early.length)return null;
 const days=p.unbookedDays||[],n=p.unbookedShifts??days.length;
 const mine=(edit&&days.length?`<span>Đã chấm công ${n} ca không khách:</span>${days.map(k=>`<span class="slip-credit">${shiftName(k)}<button type="button" class="secondary" data-credit="${k}">＋ Bổ sung công</button></span>`).join('')}`:`<span>${n?`Đã chấm công ${n} ca không khách${days.length?': '+shiftList(days):''}`:'Chưa chấm công ca nào không có khách'}</span>`)
  +credits.map(c=>`<span class="slip-credit"><span>✓ Đã bổ sung công ${shiftName(c.key)}${c.by?' · '+esc(c.by):''}${c.note?' · '+esc(c.note):''}</span>${edit?`<button type="button" class="secondary" data-credit-off="${c.key}">Bỏ</button>`:''}</span>`).join('')
  // Ca không khách từ 18/11/2026: công việc đã làm (bắt buộc khi chấm ra), ca xin off, ca về trước 2 tiếng (không tính).
  +notes.map(([k,n])=>`<span>🛠 ${shiftName(k)}: ${esc(n)}</span>`).join('')+(off.length?`<span>🏖 Xin off: ${shiftList(off)}</span>`:'')+(early.length?`<span class="out">🚪 Về trước · không tính: ${shiftList(early)}</span>`:'');
 const studio=empty?`<details><summary>Lịch Sheet cả tháng: ${empty.past.length} ca không khách đã qua${empty.upcoming.length?` · ${empty.upcoming.length} ca sắp tới đang trống`:''}</summary>${empty.past.length?`<span>Đã qua: ${shiftList(empty.past)}</span>`:''}${empty.upcoming.length?`<span>Sắp tới (còn có thể thêm khách): ${shiftList(empty.upcoming)}</span>`:''}</details>`:'';
 return {label:`Ca làm không có khách (${n} ca)`,note:`<div class="slip-note">${mine}${studio}</div>`};}
// Tiền khách Tips (chủ dự án yêu cầu 02/11/2026): tổng Tip các lịch khách trong tháng chia đều cho Nhân viên đang làm, tự điền vào ô;
// khóa không sửa (chủ dự án chốt 02/11/2026: "để nó set cứng"). Bấm tên khoản mở nhật ký Tip: tổng tháng, Tip từng khách, ai nhập, lúc nào.
function tipInfo(p,edit=false){if(p.tip_total===undefined)return null;
 const label=`<button type="button" class="slip-link" data-tips>Tiền khách Tips (${num(p.tip_total)}đ${p.tip_custom?'':'/'+(p.tip_split||0)})</button>`;
 const hint=p.tip_share===undefined?'':(p.tip_custom?`Chia theo từng khách · phần này ${money(p.tip_share)}`:`Tự chia đều · mỗi người ${money(p.tip_share)}`)+(edit&&p.tip_total?' <button type="button" class="tip-edit" data-tips>✎ Sửa chia 2 / chia 3</button>':'');
 return {label,hint};}
// Ngoại cảnh (chủ dự án yêu cầu 02/11/2026): mỗi lịch có chữ "ngoại cảnh" mà nhân viên có chấm công trong giờ chụp +150.000đ, tự tính, không sửa tay.
function outdoorInfo(p){if(p.outdoor_count===undefined)return null;const days=p.outdoor_days||[],missed=p.outdoor_missed||[],cut=p.outdoor_excluded||[],fmt=k=>`${k.slice(8,10)}/${k.slice(5,7)} ${k.slice(11)}`;
 const note=days.length||missed.length||cut.length?`<div class="slip-note">${days.length?`<span>Có chấm công: ${days.map(fmt).join(', ')}</span>`:''}${missed.length?`<span class="out">${missed.length} lịch ngoại cảnh lúc không chấm công · không tính: ${missed.map(fmt).join(', ')}</span>`:''}${cut.length?`<span class="out">Không tính: ${cut.map(i=>`${fmt(i.day+' '+i.time)} (${esc(i.text)})`).join(', ')}</span>`:''}</div>`:'';
 return {label:`Ngoại cảnh (${p.outdoor_count} lịch)`,hint:`${p.outdoor_count} × ${money(p.outdoor_rate??150000)} · tự tính`,note};}
// Full khách ngày (chủ dự án chốt 25/12/2026): tự tính từ Lịch chụp, bấm từng ngày xem khách và gói để soát cuối tháng.
function fullDayInfo(p){if(p.full_day_count===undefined)return null;const days=p.full_day_days||[],rate=money(p.full_day_rate??0);
 const list=days.map(d=>`<li><details><summary><strong>${weekday(d.day)} ${dayLabel(d.day)}</strong><span>${num(d.customers)} khách</span>${d.present?`<b>+${rate}</b>`:'<em>Không chấm công</em>'}</summary><ul>${d.items.map(i=>`<li><span>${esc(i.time)} · ${esc(i.customer_name||'Khách')}</span><span>${esc(i.package_label?'Gói '+i.package_label:'Chưa chọn gói')} · ${num(i.customers)} khách</span></li>`).join('')}</ul></details></li>`).join('');
 const old=p.full_day_manual?`<div class="slip-note"><span class="out">Trước đó đã ghi tay ${money(p.full_day_manual)}, không cộng thêm vì khoản này nay tự tính.</span></div>`:'';
 return {label:`Full khách ngày (${num(p.full_day_count)} ngày)`,hint:p.full_day_target?`${num(p.full_day_count)} × ${rate} · ngày đủ ${num(p.full_day_target)} khách`:'Đang tắt ở Cài đặt quy định',note:fold(`${p.id}:full`,`Các ngày full khách <span>${days.length} ngày</span>`,list?`<ul class="full-days">${list}</ul>`:'')+old};}
// Một dòng khoản thưởng trên phiếu. acts(kind,label,value) trả nút ✎ / 🗑 (Admin/Quản lý, tháng chưa chốt) hoặc rỗng.
// Từ 01/12/2026 mọi khoản đều sửa / xóa được (chủ dự án: không set cứng). Chỉnh ảnh sửa số ảnh (× 2.000đ); Ăn uống sửa tổng (mặc định 300.000đ).
// Các dòng nhân viên tự ghi của một khoản (24/12/2026), theo ngày, để cuối tháng rà ngay trên phiếu.
function selfLines(p,k){const l=p.bonus_lines?.[k]||[];return l.length?fold(`${p.id}:self-${k}`,`Tự ghi từng ngày <span>${l.length} dòng · ${money(l.reduce((t,i)=>t+i.amount,0))}</span>`,`<ul class="self-lines">${l.map(i=>`<li><strong>${dayLabel(i.day)}</strong><em>${esc(i.note)}</em><strong>+${money(i.amount)}</strong></li>`).join('')}</ul>`):'';}
function bonusLine(line,k,label,p,o){const acts=o.acts||(()=>''),tip=k==='tips'&&tipInfo(p,!!(o.admin&&acts(k,label,0))),out=k==='outdoor'&&outdoorInfo(p),empty=k==='no_customer'&&o.noCustomer,v=p.bonus_items?.[k]??0,amt=(kind=k)=>money(v)+acts(kind,label,v),cls=v?'':'muted',tag=o.admin?overrideTag(p,k):staffTag(p,k);
 if(tip)return line(tip.label,tip.hint+tag,amt(),cls);
 if(out)return line(out.label,out.hint+tag,amt(),cls,out.note);
 const full=k==='full_day'&&fullDayInfo(p);if(full)return line(full.label,full.hint+tag,amt(),cls,full.note+selfLines(p,k));
 if(k==='retouch'&&p.retouch_rate!==undefined){const n=p.retouch_count??0;return line(`${label} (${num(n)} ảnh)`,`${num(n)} × ${money(p.retouch_rate)}${tag}`,money(v)+acts(p.bonus_overrides?.retouch?'retouch':'retouch_count',label,p.bonus_overrides?.retouch?v:n),cls);}
 if(k==='meal'&&p.meal_base!==undefined){const adj=p.meal_adjust??0;return line(label,`Mặc định ${money(p.meal_base)}${adj?` · ${adj<0?'đã trừ':'đã cộng'} ${money(Math.abs(adj))}`:''}`,amt(),cls);}
 if(k==='fanpage')return line(label,'Cố định hằng tháng'+tag,amt(),cls);
 // Ca làm không có khách từ 11/2026: số ca × lương 1/2 ngày, tự tính (nhân viên không thấy mức lương).
 if(empty&&p.bonus_kinds){const n=p.unbookedShifts??0,half=o.admin&&p.monthly_salary!==undefined?` (${money(Math.round(p.monthly_salary/(p.monthDays||30)/2))})`:'';return line(empty.label,`${n} × lương 1/2 ngày${half}${tag}`,amt(),cls,empty.note);}
 return line(empty?empty.label:label,'',amt(),cls,empty?empty.note:selfLines(p,k));}
// Khoản thưởng tự thêm (tên tùy ý) của Admin/Quản lý.
function customLines(line,p,admin){return (p.custom_bonuses||[]).map(c=>c.self?line(esc(c.name),'',money(c.amount),c.amount?'':'muted',selfLines({id:p.id,bonus_lines:{[c.id]:c.lines}},c.id)):line(esc(c.name),c.note?esc(c.note):'Khoản tự thêm',money(c.amount)+(admin?`<span class="slip-act"><button type="button" class="slip-icon" data-custom-edit="${esc(c.id)}" aria-label="Sửa ${esc(c.name)}" title="Sửa">✎</button><button type="button" class="slip-icon danger" data-custom-del="${esc(c.id)}" aria-label="Xóa ${esc(c.name)}" title="Xóa khoản">🗑</button></span>`:''),c.amount?'':'muted')).join('');}
const SHIFT_DAY=['CN','T2','T3','T4','T5','T6','T7'];
const weekday=d=>SHIFT_DAY[new Date(d+'T00:00:00Z').getUTCDay()];
const stamp=ms=>{const d=new Date(ms+7*3600000).toISOString();return `${d.slice(8,10)}/${d.slice(5,7)} ${d.slice(11,16)}`;};
function tipCsv(r){const cell=v=>'"'+String(v??'').replace(/^[=+@\-]/,"'$&").replaceAll('"','""')+'"';
 const rows=[['Tiền khách Tips tháng '+r.month.slice(5)+'/'+r.month.slice(0,4)],['Ngày chụp','Thứ','Ca','Giờ chụp','Khách','Gói','Tip (đ)','Chia cho','Người nhập (lần cuối)','Lúc nhập','Số lần sửa'],
  ...r.items.map(i=>[i.day,weekday(i.day),i.shift,i.time,i.customer_name,i.package_label,i.amount,r.staff.filter(p=>i.users.includes(p.id)).map(p=>p.name).join(', '),i.entered_by??'Chưa có nhật ký',i.entered_at?stamp(i.entered_at):'',i.edits]),
  [],['Tổng Tip tháng','','','','','',r.total],...r.staff.map(p=>[p.name,'','','','','',p.share]),
  [],['Nhật ký nhập Tip'],['Lúc nhập','Người nhập','Nguồn','Ngày chụp','Ca','Giờ chụp','Khách','Tip cũ (đ)','Tip mới (đ)'],
  ...r.log.map(l=>[stamp(l.at),l.by||'',l.source==='sheet'?'Google Sheet':'Web',l.day,l.shift,l.time,l.customer_name,l.old_amount,l.amount])];
 const url=URL.createObjectURL(new Blob(['\uFEFF'+rows.map(x=>x.map(cell).join(',')).join('\r\n')],{type:'text/csv;charset=utf-8;'}));
 const a=document.createElement('a');a.href=url;a.download='tien-tip-'+r.month+'.csv';a.click();URL.revokeObjectURL(url);}
export async function openTipLog(api,month,onChanged){const d=document.createElement('dialog');d.className='workflow-dialog finance-dialog tip-dialog';
 d.innerHTML=`<div class="dialog-heading"><h2>Tiền khách Tips · Tháng ${month.slice(5)}/${month.slice(0,4)}</h2><button type="button" class="dialog-close" aria-label="Đóng">×</button></div><div class="tip-body"><p class="hint">Đang tải…</p></div>`;
 document.body.append(d);d.querySelector('.dialog-close').onclick=()=>d.close();let changed=false;d.addEventListener('close',()=>{d.remove();if(changed)onChanged?.();},{once:true});d.showModal();const body=d.querySelector('.tip-body');
 const load=async()=>{try{const r=await api('payroll/tips?month='+month);if(!d.isConnected)return;
  const items=r.items.map(i=>`<li><div class="tip-when"><b>${weekday(i.day)} ${dayLabel(i.day)}</b><small>${esc(i.time)} · ${esc(i.shift)}</small></div><div class="tip-who"><strong>${esc(i.customer_name||'Khách')}</strong><small>${i.entered_by?`Nhập bởi ${esc(i.entered_by)} · ${stamp(i.entered_at)}${i.edits>1?` · sửa ${i.edits} lần`:''}`:'Chưa có nhật ký nhập'}</small></div><b class="tip-amount">${money(i.amount)}</b>${splitRow(r,i)}</li>`).join('');
  const log=r.log.map(l=>`<li><span class="bonus-entry-day">${stamp(l.at)}</span><div><strong>${l.by==='Google Sheet'?'Google Sheet':`${esc(l.by||'Không rõ')} · ${l.source==='sheet'?'nhập Sheet':'Web'}`}</strong><small>${esc(l.customer_name||'Khách')} · ${weekday(l.day)} ${dayLabel(l.day)} · ${esc(l.time)} · ${esc(l.shift)}${l.live?'':' · lịch đã hủy/xóa'}</small></div><b class="${l.amount<l.old_amount?'minus':'plus'}">${money(l.old_amount)} → ${money(l.amount)}</b></li>`).join('');
  body.innerHTML=`<div class="tip-summary"><div><span>Tổng Tip tháng</span><strong>${money(r.total)}</strong><small>${r.items.length} khách có Tip</small></div>${r.custom?`<div><span>Mỗi người nhận</span>${r.staff.map(p=>`<p class="tip-person"><em>${esc(call(r,p))}</em><b>${money(p.share)}</b></p>`).join('')}</div>`:`<div><span>Chia đều ${r.split} người</span><strong>${money(r.share)}</strong><small>${esc(r.people.join(', ')||'Chưa có nhân viên')}</small></div>`}</div>
${r.applies?'<p class="hint">Mỗi người tự nhận phần chia vào khoản Tiền khách Tips. '+(r.can_edit?'Khách nào không đủ người thì bấm tên để chọn lại người được chia. ':'')+'Ghi Tip ở Lịch chụp → Sửa lịch → Sau khi chụp (hoặc cột Tip trên Sheet).</p>':'<p class="hint">Tip tự chia vào phiếu lương áp dụng từ tháng 11/2026.</p>'}
${r.can_edit&&todo(r).length?`<button type="button" class="secondary tip-auto" data-tip-auto>Chia theo chấm công (${todo(r).length} khách không đủ người)</button>`:''}<h3>Tip từng khách</h3>${items?`<ul class="tip-list">${items}</ul>`:'<p class="hint">Tháng này chưa có Tip.</p>'}
<details class="bonus-history"${log?' open':''}><summary>Nhật ký nhập Tip (${r.log.length})</summary>${log?`<ul class="bonus-entries">${log}</ul>`:'<p class="hint">Chưa có lần nhập nào.</p>'}</details>
<div class="dialog-actions"><button type="button" class="secondary" data-tip-csv>⬇ Xuất CSV</button></div>`;
  body.querySelector('[data-tip-csv]').onclick=()=>tipCsv(r);
  const save=async items=>{for(const b of body.querySelectorAll('.tip-split button,[data-tip-auto]'))b.disabled=true;let err='';try{await api('payroll/tips/split',{month,items});changed=true;}catch(error){err=error.message;}
   const top=d.scrollTop,inner=body.scrollTop;await load();d.scrollTop=top;body.scrollTop=inner;if(err)body.insertAdjacentHTML('afterbegin',`<p class="out" role="alert">${esc(err)}</p>`);};
  for(const b of body.querySelectorAll('.tip-split button'))b.onclick=()=>{const i=r.items.find(x=>x.id===b.closest('[data-tip-id]').dataset.tipId),users=tipToggle(r.staff,i.users,b.dataset.tipUser?Number(b.dataset.tipUser):null);if(users.length!==i.users.length||users.some(u=>!i.users.includes(u)))save([{id:i.id,users}]);};
  const auto=body.querySelector('[data-tip-auto]');if(auto)auto.onclick=()=>save(todo(r).map(i=>({id:i.id,users:i.present})));
 }catch(error){body.innerHTML=`<p class="out">${esc(error.message)}</p>`;}};
 // Khách đang chia đều nhưng lúc chụp không đủ người chấm công; khách đã chọn tay thì không đụng.
 const todo=r=>r.items.filter(i=>!i.split_by&&i.present?.length&&i.present.length<i.users.length);
 // Tên gọi cho nút gọn trên điện thoại; trùng tên gọi thì giữ tên đầy đủ.
 const call=(r,p)=>{const s=n=>n.trim().split(/\s+/).pop();return r.staff.filter(x=>s(x.name)===s(p.name)).length>1?p.name:s(p.name);};
 const splitRow=(r,i)=>{if(!r.applies||!r.staff.length)return '';const n=i.users.length,names=r.staff.filter(p=>i.users.includes(p.id)).map(p=>call(r,p)),miss=i.present?r.staff.filter(p=>!i.present.includes(p.id)).map(p=>call(r,p)):[];
  const each=`Chia ${n} · mỗi người ${money(Math.round(i.amount/n))}${i.split_by?` · ${esc(i.split_by)} chỉnh`:''}`;
  return `<div class="tip-split" data-tip-id="${esc(i.id)}">${r.can_edit?`<div>${tipChips(r.staff,i.users)}</div>`:''}<small>${each}${r.can_edit?'':` · ${esc(names.join(', '))}`}</small>${r.can_edit&&miss.length?`<small class="tip-miss">Lúc chụp không chấm công: ${esc(miss.join(', '))}</small>`:''}</div>`;};
 await load();}

// Bộ đếm KPI mỗi tháng: điểm bị trừ và điểm còn lại trên quỹ 2000 (điểm, không phải tiền).
function kpiMeter(p){const quota=p.kpi_quota??2000,used=p.kpi_deducted??0,left=p.kpi_left??quota-used,ratio=Math.max(0,Math.min(1,left/quota)),level=ratio>=.75?'good':ratio>=.5?'warn':'bad';return `<div class="kpi-meter ${level}"><span><b>${num(left)}</b> / ${num(quota)}</span><i style="--kpi:${(ratio*100).toFixed(1)}%"></i></div>`;}
export function kpiCells(p){const used=p.kpi_deducted??0;return `<td class="${used?'kpi-used':'kpi-zero'}">${used?'−'+num(used):'0'}</td><td>${kpiMeter(p)}</td>`;}
// Thưởng tiến độ: thanh chuyên cần giống thanh KPI; ô khách đã chụp theo lịch khách (thợ chính + phụ).
export function progressCell(p,staff){if(!p.attendance_target)return '<td>—</td>';const done=p.days??0,target=p.attendance_target,ratio=Math.max(0,Math.min(1,done/target)),reached=done>=target,vnd=num(p.attendance_bonus_vnd??500000)+'đ';return `<td><div class="kpi-meter ${reached?'good':'progress'}"><span>${staff?'Đã đi làm ':''}<b>${done}</b> / ${target} ngày</span><i style="--kpi:${(ratio*100).toFixed(1)}%"></i><small class="${reached?'ok':''}">${reached?'Đạt · thưởng '+vnd:'Còn '+(target-done)+' ngày · thưởng '+vnd}</small></div></td>`;}
// Khách lúc thợ đã chấm ra / không chấm công thì không tính hoa hồng (chủ dự án chốt 31/10/2026).
const absentNote=p=>p.booking_absent?`<br><small class="out">${p.booking_absent} khách ngoài giờ chấm công · không tính</small>`:'';
// Khách bị bỏ hoa hồng (24/12/2026): Quản lý bỏ tick, Off ngang, tới trễ. Ghi rõ từng khách và lý do.
const excludedLine=(p,line)=>{const l=p.booking_excluded||[];if(!l.length)return '';const n=l.reduce((t,i)=>t+(i.customers||0),0);return line('',`<span class="out">${num(n)} khách không chụp / tới trễ, không tính</span>`,'','',fold(`${p.id}:excluded`,`Xem từng khách <span>${num(l.length)} lịch</span>`,`<ul class="credit-out">${l.map(i=>`<li><strong>${i.day.slice(8,10)}/${i.day.slice(5,7)} ${esc(i.time)} · ${esc(i.customer_name||'Khách')}${i.ot?' · OT':''}</strong><em>${esc(i.text)}</em></li>`).join('')}</ul>`));};
// Lịch chưa có mức (ô Gói trống hoặc gói lạ): ghi rõ ngày, giờ, khách để chọn lại gói trong popup Lịch chụp (chủ dự án hỏi 02/11/2026).
const unpricedList=p=>(p.booking_unpriced_list||[]).map(b=>`${b.day.slice(8,10)}/${b.day.slice(5,7)} ${esc(b.time)}${b.customer_name?' '+esc(b.customer_name):''} · ${b.package_label?'Gói "'+esc(b.package_label)+'"':'Gói trống'}`).join('; ');
export function bookingCells(p,staff){if(p.booking_commission===undefined)return staff?'<td>—</td><td>—</td>':'<td>—</td>';const note=(p.booking_unpriced?`<br><small class="out">${p.booking_unpriced} khách gói chưa có mức${p.booking_unpriced_list?.length?': '+unpricedList(p):''}</small>`:'')+absentNote(p);return staff?`<td>${p.booking_customers}${note}</td><td><strong>${money(p.booking_commission)}</strong></td>`:`<td>${p.booking_customers} khách<br><small>${money(p.booking_commission)}</small>${note}</td>`;}

// Tiền trên phiếu lấy đúng số máy chủ đã tính (khoản sửa tay, khoản tự thêm đã gồm trong bonus_total).
function totals(p,values,pointVnd){const bonus=p.bonus_total??(p.commission??0);
 const kpi=p.bonus_total===undefined?0:Math.max(0,Math.min((p.kpi_deducted??0)*pointVnd,bonus)),gross=(p.base_salary??0)+bonus;
 const final=p.bonus_total===undefined?(p.salary??gross):gross-kpi,advance=p.advance_total??0;
 return {ot:p.ot_bonus??0,bonus,kpi,gross,final,advance,payout:final-advance,capped:(p.kpi_deducted??0)*pointVnd>bonus};}
// Ứng lương (chủ dự án yêu cầu 04/11/2026): phiếu Đã chi trong tháng trừ vào Tổng tiền cuối cùng; phiếu chưa chi chỉ nhắc.
const advDay=d=>d?`${d.slice(8,10)}/${d.slice(5,7)}`:'';
function advanceLines(p,line,t){if(p.advance_total===undefined)return '';const items=p.advance_items||[],open=p.advance_open_count?`<span class="out">Còn ${p.advance_open_count} phiếu chờ duyệt / chưa chi (${money(p.advance_open_total)}), chưa trừ. Xác nhận Đã chi ở mục Ứng lương thì mới trừ.</span>`:'';
 const list=items.length?`<div class="slip-note">${items.map(i=>`<span>${advDay(i.paid_date)} · <b>${money(i.amount)}</b>${i.reason?' · '+esc(i.reason):''}</span>`).join('')}${open}</div>`:open?`<div class="slip-note">${open}</div>`:'';
 return (t.advance?line('Lương sau KPI','Tổng lương tạm tính − KPI bị trừ',`<span data-out="net">${money(t.final)}</span>`,'subtotal'):'')+line('Ứng lương đã nhận',items.length?`${items.length} phiếu đã chi trong tháng`:'Không có phiếu ứng đã chi trong tháng',t.advance?`−${money(t.advance)}`:'0đ',t.advance?'deduct':'muted',list);}
const bonusCount=p=>[p.attendance_bonus,p.booking_commission,p.commission,p.ot_bonus,...Object.values(p.bonus_items||{}),...(p.custom_bonuses||[]).map(c=>c.amount)].filter(v=>v>0).length;

function personRow(p,progress){const open=openSlips.has(p.id),t=totals(p,{},1000);
 return `<tr class="pay-row${open?' open':''}" data-pay="${p.id}"><td><button type="button" class="pay-name" aria-expanded="${open}" aria-controls="pay-slip-${p.id}"><i aria-hidden="true">▸</i><span>${esc(p.name)}</span></button><small class="pay-open-hint">${open?'Đóng phiếu lương':'Xem phiếu lương'}</small>${p.legacyShifts?'<small>Có ca cũ cần đối soát</small>':''}${p.incomplete?`<small class="out">${p.incomplete} ca thiếu chấm ra</small>`:''}</td>
<td><div class="pay-cell"><span><b>${num(p.workdays)}</b> công</span><small>${p.days} ngày · ${p.completedShifts} ca</small>${p.unbookedShifts?`<small class="out">${p.unbookedShifts} ca không khách</small>`:''}${p.closedShifts?`<small class="out">${p.closedShifts} ca đóng điểm danh · không công</small>`:''}${p.cutShifts?`<small class="out">✂ ${p.cutShifts} ca không tính công</small>`:''}<small>OT ${p.otSessions} lượt · ${p.otHours??0}h</small>${p.otIncomplete?`<small class="out">${p.otIncomplete} OT chưa kết thúc</small>`:''}</div></td>
<td><div class="pay-cell">${kpiMeter(p)}${p.kpi_deducted?`<small class="out">−${num(p.kpi_deducted)} điểm</small>`:''}</div></td>${progress?progressCell(p,false):''}
<td><div class="pay-cell"><span>${money(p.base_salary)}</span><small>Cơ bản ${money(p.monthly_salary??0)}</small></div></td>
<td><div class="pay-cell"><span>${money(p.bonus_total??t.bonus)}</span><small>${bonusCount(p)} khoản</small></div></td>
<td><div class="pay-cell"><strong>${money(p.payout??p.salary)}</strong>${p.kpi_applied?`<small class="out">−KPI ${money(p.kpi_applied)}</small>`:''}${p.advance_total?`<small class="out">−Ứng ${money(p.advance_total)}</small>`:''}</div></td></tr>`;}

function slipRow(p,cols,closed,pointVnd,month,empty){const t=totals(p,{},pointVnd),items=p.bonus_items||{},locked=closed||p.bonus_total===undefined;
 const line=(label,formula,amount,cls='',extra='')=>`<div class="slip-line ${cls}"><span>${label}</span><small>${formula}</small><b>${amount}</b>${extra}</div>`;
 const acts=locked?()=>'':(kind,label,value)=>`<span class="slip-act"><button type="button" class="slip-icon" data-line-edit="${kind}" data-label="${esc(label)}" data-value="${value??0}" aria-label="Sửa ${esc(label)}" title="Sửa">✎</button><button type="button" class="slip-icon danger" data-line-del="${kind}" data-label="${esc(label)}" aria-label="Xóa ${esc(label)}" title="Xóa khoản (về 0đ)">🗑</button></span>`;
const booking=noKind(p,'booking')?line('Hoa hồng khách chụp',`Nhóm ${esc(p.bonus_group||'')} không có khoản này`,'—','muted'):p.booking_commission!==undefined?line('Số khách chụp',p.booking_units!==p.booking_customers?`tính ${num(p.booking_units??0)} suất theo gói`:'Thợ chính + thợ phụ',`${num(p.booking_customers)} khách`)+(p.booking_unpriced?line('',`<span class="out">${p.booking_unpriced} khách gói chưa có mức, tính 0đ</span>`,'','',p.booking_unpriced_list?.length?`<div class="slip-note"><span class="out">${unpricedList(p)}</span><span>Mở lịch ở Lịch chụp → chọn Gói khách chụp → Lưu gói.</span></div>`:''):'')+(p.booking_absent?line('',`<span class="out">${p.booking_absent} khách lúc đã chấm ra / không chấm công, không tính</span>`,''):'')+excludedLine(p,line)+line('Thưởng hoa hồng khách chụp',`${num(p.booking_units??0)} × ${money(p.booking_rate??0)}${overrideTag(p,'booking')}`,money(p.booking_commission)+acts('booking','Hoa hồng khách chụp',p.booking_commission))
  :line('Hoa hồng khách chụp',month<'2026-11'?'Áp dụng từ tháng 11/2026':'Chưa có mức hoa hồng trong hồ sơ','—','muted');
 const manual=p.commission?line('Hoa hồng nhập tay',`${num(p.regular_customers??0)} khách thường · ${num(p.ot_customers??0)} khách OT · <button type="button" class="text-button" data-commission-open>✎ Sửa / xóa</button>`,money(p.commission)):'';
 const attendance=p.attendance_target?line('Chuyên cần tháng',`${p.days}/${p.attendance_target} ngày${p.days>=p.attendance_target?' · đạt':''}${overrideTag(p,'attendance')}`,money(p.attendance_bonus??0)+acts('attendance','Chuyên cần',p.attendance_bonus??0),p.attendance_bonus?'':'muted'):line('Chuyên cần tháng',month<'2026-11'?'Áp dụng từ tháng 11/2026':'Chỉ áp dụng Nhân viên','—','muted');
 const noCustomer=emptyShiftInfo(p,empty,!!empty,!locked);
 const updated=p.bonus_updated_at?`Sửa lần cuối: ${esc(p.bonus_updated_by||'')} · ${new Date(p.bonus_updated_at).toLocaleString('vi-VN',{timeZone:'Asia/Ho_Chi_Minh',day:'2-digit',month:'2-digit',hour:'2-digit',minute:'2-digit'})}`:'';
 return `<tr class="pay-slip" id="pay-slip-${p.id}" data-slip="${p.id}"${openSlips.has(p.id)?'':' hidden'}><td colspan="${cols}"><div class="slip">
<div class="slip-col"><section><h4>Lương</h4>${line('Lương cơ bản','Theo hồ sơ nhân viên',money(p.monthly_salary??0))}${line('Số ngày công',`${p.days} ngày đi làm`,`${num(p.workdays)} công`)}${line('Lương theo công',`${num(p.workdays)} × (${money(p.monthly_salary??0)} / ${p.monthDays??'—'} ngày)`,money(p.base_salary))}${cutLine(line,p)}</section>
<section><h4>OT</h4>${line('Số công OT',`${p.otHours??0} giờ OT`,`${p.otSessions} lượt`)}${otLines(line,p,!locked,true,acts)??(noKind(p,'ot')?line('Thưởng số công OT',`Nhóm ${esc(p.bonus_group||'')} không có khoản này`,'—','muted'):line('Thưởng số công OT',`${p.otSessions} lượt × ${money(p.ot_rate??0)}`,money(t.ot)+acts('ot_rate','Đơn giá mỗi lượt OT',p.ot_rate??0)))}</section>
<section><h4>Khách chụp</h4>${booking}${manual}</section></div>
<div class="slip-col"><section><h4>Thưởng</h4>${attendance}${manualKinds(p).map(([k,label])=>bonusLine(line,k,label,p,{noCustomer,admin:true,acts})).join('')}${customLines(line,p,!locked)}${locked?'':'<button type="button" class="secondary slip-add" data-custom-add>＋ Thêm khoản thưởng</button>'}</section></div>
<div class="slip-sum">${line('Tổng thưởng','',money(t.bonus))}${line('Tổng lương tạm tính','Lương theo công + tổng thưởng',money(t.gross),'subtotal')}${line('KPI bị trừ',`${num(p.kpi_deducted??0)} điểm × ${num(pointVnd)}đ${t.capped?' · tối đa bằng tổng thưởng':''}`,'−'+money(t.kpi),p.kpi_deducted?'deduct':'muted')}${line('KPI còn lại','',`${num(p.kpi_left??2000)} / ${num(p.kpi_quota??2000)} điểm`)}${advanceLines(p,line,t)}${line('Tổng tiền cuối cùng',t.advance?`Lương sau KPI − ứng lương${t.payout<0?' · <span class="out">ứng vượt lương</span>':''}`:'',money(t.payout),'final')}
<div class="slip-actions">${locked?`<small>${closed?'Tháng đã chốt: thưởng giữ theo lúc chốt.':'Tháng chốt trước khi có phiếu thưởng.'}</small>`:`<small>Bấm ✎ để sửa, 🗑 để xóa từng khoản; ＋ Thêm khoản thưởng để thêm khoản mới. ${updated}</small>`}</div></div>
</div></td></tr>`;}

function creditDialog(p,key,on){return new Promise(resolve=>{const d=document.createElement('dialog');d.className='workflow-dialog finance-dialog';let note=null;
 d.innerHTML=`<div class="dialog-heading"><h2>${on?'Bổ sung công':'Bỏ bổ sung công'}</h2><button type="button" class="dialog-close" aria-label="Đóng">×</button></div><form><p><strong>${esc(p.name)}</strong> · ${shiftName(key)}</p><p class="hint">${on?'Ca này được tính công và bỏ khỏi Ca làm không có khách. 1/2 ngày lương chuyển từ khoản thưởng sang lương theo công, tổng lương không đổi.':'Ca này quay lại Ca làm không có khách, không tính công.'}</p>${on?'<label>Ghi chú (không bắt buộc)<input name="note" maxlength="300" placeholder="VD: khách 13:30 chụp lấn sang Ca 2"></label>':''}<div class="dialog-actions"><button type="button" class="secondary" data-cancel>Huỷ</button><button type="submit" class="primary">${on?'Bổ sung công':'Bỏ'}</button></div></form>`;
 document.body.append(d);d.querySelector('.dialog-close').onclick=d.querySelector('[data-cancel]').onclick=()=>d.close();d.querySelector('form').onsubmit=e=>{e.preventDefault();note=e.target.note?.value.trim()??'';d.close();};d.addEventListener('close',()=>{d.remove();resolve(note);},{once:true});d.showModal();});}
function renderTotals(rows){const sum=k=>rows.reduce((s,p)=>s+(p[k]??0),0),advance=sum('advance_total');return `<div class="pay-totals${advance?' five':''}"><div><span>Nhân viên</span><strong>${rows.length}</strong></div><div><span>Lương theo công</span><strong>${money(sum('base_salary'))}</strong></div><div><span>Tổng thưởng</span><strong>${money(rows.reduce((s,p)=>s+(p.bonus_total??p.commission??0),0))}</strong></div>${advance?`<div><span>Đã ứng (trừ)</span><strong class="out">−${money(advance)}</strong></div>`:''}<div><span>Tổng tiền cuối cùng</span><strong>${money(rows.reduce((s,p)=>s+(p.payout??p.salary??0),0))}</strong></div></div>`;}

export function renderAdminPayroll(el,r,{api,toast,onSaved,editEventTime}){const rows=r.rows,progress=rows.some(p=>p.attendance_target),cols=progress?7:6,pointVnd=r.kpi_point_vnd||1000;
 el.innerHTML=`${renderTotals(rows)}<table class="payroll-table payroll-admin"><thead><tr><th>NHÂN VIÊN</th><th>CÔNG</th><th>KPI CÒN LẠI</th>${progress?'<th>CHUYÊN CẦN</th>':''}<th>LƯƠNG THEO CÔNG</th><th>TỔNG THƯỞNG</th><th>LƯƠNG CUỐI</th></tr></thead><tbody>${rows.map(p=>personRow(p,progress)+slipRow(p,cols,r.closed,pointVnd,r.month,r.studio_empty)).join('')}</tbody></table>${rows.length?'':'<p class="hint">Chưa có nhân viên nào.</p>'}${r.closed?'<p class="hint">Tháng đã chốt: điểm KPI, thưởng và lương cuối giữ theo lúc chốt.</p>':''}`;
 const toggle=id=>{const open=!openSlips.has(id);open?openSlips.add(id):openSlips.delete(id);const row=el.querySelector(`[data-pay="${id}"]`);row.classList.toggle('open',open);row.querySelector('.pay-name').setAttribute('aria-expanded',String(open));row.querySelector('.pay-open-hint').textContent=open?'Đóng phiếu lương':'Xem phiếu lương';el.querySelector(`[data-slip="${id}"]`).hidden=!open;};
 const refresh=async id=>{const fresh=(await api('monthly?month='+r.month)).rows.find(x=>x.id===id),i=rows.findIndex(x=>x.id===id);if(fresh&&i>=0){rows[i]=fresh;el.querySelector(`[data-pay="${id}"]`).outerHTML=personRow(fresh,progress);el.querySelector(`[data-slip="${id}"]`).outerHTML=slipRow(fresh,cols,r.closed,pointVnd,r.month,r.studio_empty);el.querySelector('.pay-totals').outerHTML=renderTotals(rows);}return fresh;};
 const refreshAll=async()=>{try{const fresh=(await api('monthly?month='+r.month)).rows;for(const p of fresh){const i=rows.findIndex(x=>x.id===p.id);if(i<0)continue;rows[i]=p;el.querySelector(`[data-pay="${p.id}"]`).outerHTML=personRow(p,progress);el.querySelector(`[data-slip="${p.id}"]`).outerHTML=slipRow(p,cols,r.closed,pointVnd,r.month,r.studio_empty);}el.querySelector('.pay-totals').outerHTML=renderTotals(rows);toast('Đã cập nhật chia Tip.');onSaved?.();}catch(error){toast(error.message);}};
 const shiftCredit=async b=>{const slip=b.closest('.pay-slip'),id=Number(slip.dataset.slip),on=!!b.dataset.credit,key=b.dataset.credit||b.dataset.creditOff;
  const note=await creditDialog(rows.find(x=>x.id===id),key,on);if(note===null)return;b.disabled=true;
  try{await api('payroll/shift-credit',{user_id:id,day:key.slice(0,10),shift:key.slice(11),on,note});const fresh=await refresh(id);toast(`${on?'Đã bổ sung công':'Đã bỏ bổ sung công'} ${shiftName(key)} cho ${fresh?.name||'nhân viên'}.`);}
  catch(error){toast(error.message);b.disabled=false;}};
 const person=b=>{const id=Number(b.closest('[data-slip]').dataset.slip);return rows.find(x=>x.id===id);};
 const saved=async(id,msg)=>{const fresh=await refresh(id);toast(msg+(fresh?' · '+fresh.name:''));onSaved?.();};
 el.onclick=async e=>{if(e.target.closest('[data-tips]')){openTipLog(api,r.month,refreshAll);return;}if(e.target.closest('[data-commission-open]')){const box=document.querySelector('#commission-history')?.closest('details');if(box){box.open=true;box.scrollIntoView({behavior:'smooth',block:'start'});}return;}
  const credit=e.target.closest('[data-credit],[data-credit-off]');if(credit){shiftCredit(credit);return;}
  const ot=e.target.closest('[data-ot-session]');if(ot){const p=person(ot);if(await otSessionDialog({api,p,o:p.ot_sessions[Number(ot.dataset.otSession)]}))await saved(p.id,'Đã sửa giờ lượt OT');return;}
  const edit=e.target.closest('[data-line-edit]');if(edit){const p=person(edit);if(await lineDialog({api,p,month:r.month,kind:edit.dataset.lineEdit,label:edit.dataset.label,value:Number(edit.dataset.value)||0}))await saved(p.id,'Đã lưu '+edit.dataset.label);return;}
  const del=e.target.closest('[data-line-del]');if(del){const p=person(del);if(!await confirmBox(`Xóa khoản ${del.dataset.label} của ${p.name}?`,'Khoản này về 0đ. Muốn tính lại thì bấm ✎ rồi nhập số tiền (khoản tự tính có nút Về tự tính).'))return;
   try{await api('payroll/line',{month:r.month,user_id:p.id,kind:del.dataset.lineDel,amount:0,note:''});await saved(p.id,'Đã xóa '+del.dataset.label);}catch(error){toast(error.message);}return;}
  const add=e.target.closest('[data-custom-add],[data-custom-edit]');if(add){const p=person(add),c=(p.custom_bonuses||[]).find(x=>x.id===add.dataset.customEdit);if(await customDialog({api,p,month:r.month,c}))await saved(p.id,c?'Đã sửa khoản thưởng':'Đã thêm khoản thưởng');return;}
  const cdel=e.target.closest('[data-custom-del]');if(cdel){const p=person(cdel),c=(p.custom_bonuses||[]).find(x=>x.id===cdel.dataset.customDel);if(!c||!await confirmBox(`Xóa khoản "${c.name}" của ${p.name}?`,`Bỏ ${money(c.amount)} khỏi tổng thưởng tháng.`))return;
   try{await api('payroll/custom/delete',{id:c.id});await saved(p.id,'Đã xóa khoản "'+c.name+'"');}catch(error){toast(error.message);}return;}
  const row=e.target.closest('.pay-row');if(row&&!e.target.closest('a,input'))toggle(Number(row.dataset.pay));};}

// Popup dùng chung cho phiếu lương.
function modal(title,inner){const d=document.createElement('dialog');d.className='workflow-dialog finance-dialog slip-dialog';d.innerHTML=`<div class="dialog-heading"><h2>${esc(title)}</h2><button type="button" class="dialog-close" aria-label="Đóng">×</button></div>${inner}`;document.body.append(d);d.querySelector('.dialog-close').onclick=()=>d.close();d.addEventListener('close',()=>d.remove(),{once:true});d.showModal();return d;}
function confirmBox(title,text){return new Promise(resolve=>{let ok=false;const d=modal(title,`<p class="hint">${esc(text)}</p><div class="dialog-actions"><button type="button" class="secondary" data-no>Huỷ</button><button type="button" class="danger-button" data-yes>Xóa</button></div>`);d.querySelector('[data-no]').onclick=()=>d.close();d.querySelector('[data-yes]').onclick=()=>{ok=true;d.close();};d.addEventListener('close',()=>resolve(ok),{once:true});});}
const moneyField=(name,value,label,count=false)=>`<label>${label}<input name="${name}" class="pay-input slip-money" type="text" inputmode="numeric" autocomplete="off" value="${value?num(value):''}" placeholder="0"${count?' data-count':''}></label>`;
function bindMoney(d){for(const i of d.querySelectorAll('.slip-money'))i.oninput=()=>{const v=i.value.replace(/\D/g,'').replace(/^0+(?=\d)/,'').slice(0,9);i.value=v?num(Number(v)):'';};}
const digits=v=>Number(String(v).replace(/\D/g,''))||0;
// Sửa một khoản: khoản tự tính lưu số tiền sửa tay (có nút Về tự tính); khoản nhập tay sửa thẳng tổng; Chỉnh ảnh sửa số ảnh.
const AUTO_KINDS=new Set(['attendance','booking','ot','tips','outdoor','retouch','no_customer','fanpage']);
function lineDialog({api,p,month,kind,label,value}){return new Promise(resolve=>{let ok=false;const auto=AUTO_KINDS.has(kind)||(kind==='full_day'&&p.full_day_count!==undefined),o=p.bonus_overrides?.[kind],count=kind==='retouch_count';
 const d=modal(`Sửa · ${label}`,`<form><p><strong>${esc(p.name)}</strong> · Tháng ${month.slice(5)}/${month.slice(0,4)}</p>${count?moneyField('amount',value,`Số ảnh đã chỉnh (× ${money(p.retouch_rate??2000)})`,true):moneyField('amount',value,kind==='ot_rate'?'Đơn giá mỗi lượt OT (đ)':'Số tiền (đ)')}${auto?`<p class="hint">${o?`Đang dùng số sửa tay. Số tự tính: <b>${money(o.auto)}</b>.`:'Khoản này tự tính; lưu số mới thì phiếu dùng số bạn nhập thay cho số tự tính.'}</p>`:kind==='meal'?`<p class="hint">Mặc định ${money(p.meal_base??0)}/tháng; nhập tổng tháng sau khi trừ bữa đã ăn.</p>`:''}<label>Ghi chú (không bắt buộc)<input name="note" maxlength="300" value="${esc(o?.note||'')}" placeholder="VD: thưởng thêm vì làm tốt"></label><p class="error" role="alert"></p><div class="dialog-actions">${o?'<button type="button" class="secondary" data-auto>↺ Về tự tính</button>':''}<button type="button" class="secondary" data-cancel>Huỷ</button><button type="submit" class="primary">Lưu</button></div></form>`);
 bindMoney(d);const f=d.querySelector('form');f.amount.focus();d.querySelector('[data-cancel]').onclick=()=>d.close();d.addEventListener('close',()=>resolve(ok),{once:true});
 const send=async amount=>{const btns=f.querySelectorAll('button');btns.forEach(b=>b.disabled=true);try{await api('payroll/line',{month,user_id:p.id,kind,amount,note:f.note.value.trim()});ok=true;d.close();}catch(error){f.querySelector('.error').textContent=error.message;btns.forEach(b=>b.disabled=false);}};
 const back=d.querySelector('[data-auto]');if(back)back.onclick=()=>send(null);
 f.onsubmit=e=>{e.preventDefault();send(digits(f.amount.value));};});}
// Thêm / sửa khoản thưởng tự đặt tên.
function customDialog({api,p,month,c}){return new Promise(resolve=>{let ok=false;
 const d=modal(c?'Sửa khoản thưởng':'Thêm khoản thưởng',`<form><p><strong>${esc(p.name)}</strong> · Tháng ${month.slice(5)}/${month.slice(0,4)}</p><label>Tên khoản<input name="name" required minlength="2" maxlength="100" value="${esc(c?.name||'')}" placeholder="VD: Thưởng Tết, Thưởng doanh số"></label>${moneyField('amount',c?.amount,'Số tiền (đ)')}<label>Ghi chú (không bắt buộc)<input name="note" maxlength="300" value="${esc(c?.note||'')}"></label><p class="error" role="alert"></p><div class="dialog-actions"><button type="button" class="secondary" data-cancel>Huỷ</button><button type="submit" class="primary">${c?'Lưu':'Thêm'}</button></div></form>`);
 bindMoney(d);const f=d.querySelector('form');f.name.focus();d.querySelector('[data-cancel]').onclick=()=>d.close();d.addEventListener('close',()=>resolve(ok),{once:true});
 f.onsubmit=async e=>{e.preventDefault();const amount=digits(f.amount.value),btn=f.querySelector('[type=submit]');if(!amount){f.querySelector('.error').textContent='Nhập số tiền.';return;}btn.disabled=true;
  try{await api('payroll/custom',{month,user_id:p.id,id:c?.id??null,name:f.name.value.trim(),amount,note:f.note.value.trim()});ok=true;d.close();}catch(error){f.querySelector('.error').textContent=error.message;btn.disabled=false;}};});}
// Sửa giờ một lượt OT: giờ vào + giờ ra trong một popup (ra ≤ vào thì sang hôm sau). Gửi lần lượt /events/{id}/time theo thứ tự hợp lệ.
function otSessionDialog({api,p,o}){return new Promise(resolve=>{let ok=false;const day=vnTime(o.in).slice(0,10);
 const d=modal('Sửa giờ lượt OT',`<form><p><strong>${esc(p.name)}</strong> · đang ghi ${dm(o.in)} ${hm(o.in)} → ${hm(o.out)} (${dur(o)})</p><div class="fields"><label>Ngày vào OT<input type="date" name="day" required value="${day}"></label><label>Giờ vào${time24('in',hm(o.in),{step:1,label:'Giờ vào'})}</label><label>Giờ ra${time24('out',hm(o.out),{step:1,label:'Giờ ra'})}</label></div><p class="hint" data-preview></p><label>Lý do sửa<textarea name="note" rows="2" minlength="5" maxlength="500" required placeholder="VD: thực tế làm 19:00–21:30"></textarea></label><p class="error" role="alert"></p><div class="dialog-actions"><button type="button" class="secondary" data-cancel>Huỷ</button><button type="submit" class="primary">Lưu giờ mới</button></div></form>`);
 bindTime24(d);const f=d.querySelector('form'),err=f.querySelector('.error');d.querySelector('[data-cancel]').onclick=()=>d.close();d.addEventListener('close',()=>resolve(ok),{once:true});
 const calc=()=>{const b=Object.fromEntries(new FormData(f));if(!b.day||!b.in||!b.out)return null;const i=Date.parse(`${b.day}T${b.in}:00+07:00`);let x=Date.parse(`${b.day}T${b.out}:00+07:00`);if(x<=i)x+=86400000;return {i,x};};
 const show=()=>{const t=calc();f.querySelector('[data-preview]').textContent=t?`Lượt mới: ${dm(t.i)} ${hm(t.i)} → ${hm(t.x)}${dm(t.x)!==dm(t.i)?' (hôm sau)':''} · ${dur({in:t.i,out:t.x})}`:'';};f.oninput=f.onchange=show;show();
 f.onsubmit=async e=>{e.preventDefault();err.textContent='';const t=calc();if(!t)return;if(t.x-t.i>RULES.ot_max_hours*3600000){err.textContent=`Một lượt OT tối đa ${RULES.ot_max_hours} tiếng.`;return;}if(t.i===o.in&&t.x===o.out){d.close();return;}
  const note=f.note.value.trim(),btn=f.querySelector('[type=submit]');btn.disabled=true;
  const steps=[[o.in_id,t.i,o.in],[o.out_id,t.x,o.out]].filter(s=>s[1]!==s[2]);if(t.i>=o.out)steps.reverse();
  try{for(const [id,time] of steps)await api('events/'+id+'/time',{time,note});ok=true;d.close();}catch(error){err.textContent=error.message+(steps.length>1?' (đã lưu một phần, tải lại để xem)':'');btn.disabled=false;ok=ok||false;}};});}

// Phiếu thưởng cho nhân viên (chủ dự án yêu cầu 02/11/2026, để có động lực): mỗi nhân viên thấy các khoản thưởng của chính mình,
// tổng thưởng, KPI bị trừ và lịch sử thưởng được ghi theo ngày. Không hiện lương cứng / lương cuối.
// Ô Nhập thưởng: Admin, Quản lý và nhân viên được Admin tick "Nhập thưởng" (VD Tín nhập mỗi ngày) cộng thêm / trừ bớt từng khoản.
const KIND_LABEL={...Object.fromEntries(MANUAL),attendance:'Chuyên cần',booking:'Hoa hồng khách chụp',ot:'Hoa hồng khách OT',custom:'Khoản thưởng khác'};
const dayLabel=d=>d?d.slice(8,10)+'/'+d.slice(5,7):'';
const signed=v=>(v>0?'+':'−')+money(Math.abs(v));
const localToday=()=>new Date(Date.now()+7*3600000).toISOString().slice(0,10);
function entryList(entries,withName){if(!entries.length)return '<p class="hint">Chưa có khoản thưởng nào được ghi trong tháng.</p>';
 return `<ul class="bonus-entries">${entries.map(e=>`<li><span class="bonus-entry-day">${dayLabel(e.day)}</span><div${e.deleted_at?' class="self-off"':''}><strong>${withName?esc(e.name)+' · ':''}${esc(e.label||KIND_LABEL[e.kind]||e.kind)}</strong>${e.note?`<small>${esc(e.note)}</small>`:''}<small>${Number(e.self)?'Nhân viên tự ghi':`Nhập bởi ${esc(e.created_by_name||'')}`}${e.deleted_at?` · Đã xóa bởi ${esc(e.deleted_by_name||'')}`:''}</small></div><b class="${e.deleted_at?'self-off':e.amount<0?'minus':'plus'}">${signed(e.amount)}</b></li>`).join('')}</ul>`;}
// Nhân viên chỉ thấy khoản đã được Quản lý điều chỉnh, không kèm số tự tính.
const staffTag=(p,k)=>p.bonus_overrides?.[k]?' · <em class="slip-override">Quản lý điều chỉnh</em>':'';
// Phiếu thưởng (chủ dự án yêu cầu 09/12/2026, "cho nhân viên nhìn vào thấy thưởng là có động lực đi làm"): trên trang chỉ có thẻ tổng thưởng
// + nút Xem chi tiết; popup hiện từng khoản thưởng dạng thẻ có biểu tượng, chuyên cần, KPI, thưởng thực nhận và lịch sử ghi thưởng.
const BONUS_ICONS=[[/chuyên cần/i,'📅'],[/OT/,'🌙'],[/khách chụp|hoa hồng/i,'📸'],[/tips/i,'💝'],[/ngoại cảnh/i,'🌿'],[/chỉnh ảnh/i,'🖼️'],[/không có khách/i,'⏳'],[/ăn uống/i,'🍜'],[/fanpage/i,'💬'],[/nóng|khen/i,'🔥'],[/giới thiệu/i,'🤝'],[/full khách/i,'🏆']];
const plainText=s=>String(s??'').replace(/<[^>]*>/g,'');
function bonusItem(label,formula,amount,cls='',extra=''){
 if(!label)return formula?`<div class="bd-extra">${formula}${extra}</div>`:'';
 const ic=(BONUS_ICONS.find(([r])=>r.test(plainText(label)))||[,'🎁'])[1],zero=cls.includes('muted');
 return `<div class="bd-item${zero?' zero':''}"><span class="bd-ic" aria-hidden="true">${ic}</span><div class="bd-body"><strong>${label}</strong>${formula?`<small>${formula}</small>`:''}${extra?`<div class="bd-extra">${extra}</div>`:''}</div><b class="bd-amt">${zero&&/^0/.test(plainText(amount))?'Chưa có':amount}</b></div>`;}
function bonusParts(p,month){
 const work=(p.attendance_target?bonusItem('Chuyên cần tháng',staffTag(p,'attendance').replace(/^ · /,''),money(p.attendance_bonus??0),p.attendance_bonus?'':'muted',attendanceBar(p)):'')
  +(p.booking_commission!==undefined?bonusItem('Hoa hồng khách chụp',`${num(p.booking_customers??0)} khách${p.booking_units!==p.booking_customers?` · ${num(p.booking_units??0)} suất`:''} × ${money(p.booking_rate??0)}${staffTag(p,'booking')}`,money(p.booking_commission),p.booking_commission?'':'muted'):'')
  +(p.booking_absent?bonusItem('',`<span class="out">${p.booking_absent} khách ngoài giờ chấm công · không tính</span>`,''):'')
  +excludedLine(p,bonusItem)
  +(p.commission?bonusItem('Hoa hồng nhập tay','',money(p.commission)):'')
  +(p.ot_booking_rate!==undefined?(p.ot_booking_customers||p.ot_booking_rate?otLines(bonusItem,p):''):!noKind(p,'ot')&&(p.otSessions||p.ot_rate)?bonusItem('Thưởng OT',`${p.otSessions} lượt × ${money(p.ot_rate??0)}`,money(p.ot_bonus??0),p.ot_bonus?'':'muted'):'');
 const noCustomer=emptyShiftInfo(p,null,month>='2026-11');
 const other=manualKinds(p).map(([k,label])=>bonusLine(bonusItem,k,label,p,{noCustomer})).join('')+customLines(bonusItem,p,false);
 return {work,other};}
function countUp(el){const to=Number(el.dataset.count)||0;if(!to||matchMedia('(prefers-reduced-motion: reduce)').matches){el.textContent=money(to);return;}
 const t0=performance.now(),dur=1100;const step=t=>{const k=Math.min(1,(t-t0)/dur),e=1-Math.pow(1-k,3);el.textContent=money(k<1?Math.round(to*e/1000)*1000:to);if(k<1)requestAnimationFrame(step);};requestAnimationFrame(step);}
function cheer(p,kpi){const quota=p.kpi_quota??2000,left=p.kpi_left??quota;
 if(left>=quota&&p.bonus_total>0)return 'KPI còn nguyên điểm, không bị trừ đồng nào. Xuất sắc! ⭐';
 if(p.bonus_total>0)return 'Mỗi khách bạn chụp, mỗi ngày bạn đi làm đều được cộng vào đây. Cố lên nhé! 💪';
 return 'Tháng mới, khởi đầu mới. Đi làm đều và chụp thật nhiều khách để thưởng tăng lên nhé! 🌱';}
function attendanceBar(p){if(!p.attendance_target)return '';const pct=Math.min(100,Math.round(p.days/p.attendance_target*100)),done=p.days>=p.attendance_target;
 return `<div class="bd-goal${done?' done':''}"><div class="bd-goal-top"><span>📅 Chuyên cần</span><b>${p.days}/${p.attendance_target} ngày</b></div><div class="bd-bar"><i style="width:${pct}%"></i></div><small>${done?`Đã đạt! Nhận ${money(p.attendance_bonus||RULES.attendance_bonus)} 🎉`:`Còn ${p.attendance_target-p.days} ngày nữa là nhận ${money(RULES.attendance_bonus)}`}</small></div>`;}
function staffSlip(p,entries,month){
 const title=`Thưởng tháng ${Number(month.slice(5))}/${month.slice(0,4)}`;
 if(!p||p.bonus_total===undefined)return `<section class="card bonus-summary"><div class="bs-top"><div><span class="bs-eyebrow">🎁 ${title}</span><p class="hint">Tháng này chưa có phiếu thưởng.</p></div></div></section>`;
 const kpi=p.kpi_applied??0;
 return `<section class="card bonus-summary"><div class="bs-main"><span class="bs-eyebrow">🎁 ${title}</span><strong class="bs-total">${money(p.bonus_total)}</strong><small>Tổng thưởng${kpi?` · thực nhận <b>${money(p.bonus_total-kpi)}</b> sau KPI`:' · KPI chưa bị trừ ⭐'}</small></div>${attendanceBar(p)}<button type="button" class="bs-open" data-bonus-open>Xem chi tiết <span aria-hidden="true">→</span></button></section>`;}
function openBonusDialog(p,entries,month,api){
 const kpi=p.kpi_applied??0,net=p.bonus_total-kpi,{work,other}=bonusParts(p,month);
 const dlg=document.createElement('dialog');dlg.className='bonus-dlg';
 dlg.innerHTML=`<div class="bd-hero"><button type="button" class="bd-close" aria-label="Đóng">×</button><div class="bd-confetti" aria-hidden="true">${Array.from({length:22},(_,i)=>`<i style="--x:${(i*37)%100}%;--d:${(i%5)*0.12}s;--c:${['#f5d27a','#fff3c4','#a7e3c4','#ffffff','#e9b949'][i%5]}"></i>`).join('')}</div>
<span class="bd-eyebrow">🎁 Phiếu thưởng · Tháng ${Number(month.slice(5))}/${month.slice(0,4)}</span><span class="bd-label">Thưởng thực nhận</span><strong class="bd-total" data-count="${Math.max(0,net)}">${money(0)}</strong>
<div class="bd-chips"><span>Tổng thưởng <b>${money(p.bonus_total)}</b></span><span class="${kpi?'minus':''}">KPI trừ <b>${kpi?'−'+money(kpi):'0đ'}</b></span><span>KPI còn <b>${num(p.kpi_left??2000)}/${num(p.kpi_quota??2000)}</b></span></div><p class="bd-cheer">${cheer(p,kpi)}</p></div>
<div class="bd-content">
<h3>💼 Thưởng theo công việc</h3><div class="bd-list">${work||'<p class="hint">Chưa có.</p>'}</div>
<h3>✨ Thưởng khác</h3><div class="bd-list">${other||'<p class="hint">Chưa có.</p>'}</div>
<div class="bd-sum"><div><span>Tổng thưởng</span><b>${money(p.bonus_total)}</b></div><div class="${kpi?'minus':''}"><span>KPI bị trừ <small>${num(p.kpi_deducted??0)} điểm${kpi&&kpi<(p.kpi_money??0)?' · tối đa bằng tổng thưởng':''}</small></span><b>${kpi?'−'+money(kpi):'0đ'}</b></div><div class="bd-net"><span>Thưởng thực nhận</span><b>${money(net)}</b></div></div>
<details class="bd-history"><summary>📝 Thưởng được ghi trong tháng (${entries.length})</summary>${entryList(entries,false)}</details>
<p class="hint bd-foot">Thưởng cập nhật ngay khi Quản lý / người phụ trách ghi. Thấy sai thì gửi Hỗ trợ loại Lương / thưởng.</p></div>`;
 document.body.append(dlg);
 dlg.querySelector('.bd-close').onclick=()=>dlg.close();
 dlg.addEventListener('click',e=>{if(e.target===dlg)dlg.close();if(e.target.closest('[data-tips]'))openTipLog(api,month);});
 dlg.addEventListener('close',()=>dlg.remove(),{once:true});
 // Khoản chưa có gom xuống cuối mỗi nhóm, gập lại.
 for(const list of dlg.querySelectorAll('.bd-list')){const zero=[...list.querySelectorAll(':scope>.bd-item.zero')].filter(x=>!x.querySelector('.bd-goal'));if(zero.length<2)continue;
  const d=document.createElement('details');d.className='bd-zero';d.innerHTML=`<summary>${zero.length} khoản chưa có · cố lên để mở khóa nhé 🔓</summary>`;d.append(...zero);list.append(d);}
 dlg.showModal();countUp(dlg.querySelector('.bd-total'));}
// Lời chúc mừng gửi Telegram (chủ dự án yêu cầu 24/12/2026): chọn theo dịp ghi ở Ghi chú, không có thì theo khoản thưởng; người nhập sửa được.
const CHEER_OCCASIONS=[
 [/noel|giáng sinh|christmas|xmas/i,'🎄',['Giáng sinh an lành! Món quà nhỏ thay lời cảm ơn vì đã cùng Anh Gấu Studio đi qua một năm thật nhiều nụ cười.','Ông già Noel ghé studio rồi đây! Cảm ơn cả nhà đã tận tâm với từng vị khách. Chúc một mùa Noel ấm áp bên người thương.','Cảm ơn vì đã luôn là món quà của studio. Chúc Giáng sinh thật vui, ngủ thật ngon và cười thật nhiều nhé!']],
 [/trung thu/i,'🥮',['Trung thu tròn đầy! Cảm ơn vì đã góp sức cho studio thêm sáng. Chúc cả nhà đoàn viên, ấm áp.','Trăng đêm nay tròn, công sức của bạn studio cũng ghi nhận trọn. Chúc Trung thu vui vẻ bên gia đình!']],
 [/(^|[^\p{L}])tết|năm mới|lì xì|tân niên|tất niên/iu,'🧧',['Lộc đầu năm gửi trao, cảm ơn vì đã đồng hành cùng studio. Chúc năm mới nhiều sức khỏe, nhiều niềm vui, tiền vào như nước!','Năm cũ vất vả, năm mới rực rỡ! Studio trân trọng từng ngày bạn đã cố gắng. Chúc một cái Tết đủ đầy.']],
 [/sinh nhật|birthday/i,'🎂',['Tuổi mới thật nhiều sức khỏe, thật nhiều niềm vui! Cảm ơn vì đã chọn gắn bó với Anh Gấu Studio.','Chúc mừng sinh nhật! Studio may mắn vì có bạn. Chúc tuổi mới rực rỡ như những bức ảnh đẹp nhất.']],
 [/8\/3|20\/10|phụ nữ/i,'🌷',['Cảm ơn vì sự tận tâm và ấm áp mang đến studio mỗi ngày. Chúc một ngày thật đẹp và thật vui!']],
 [/valentine|14\/2/i,'💝',['Studio gửi chút ngọt ngào, cảm ơn vì đã yêu công việc này. Chúc một ngày ngập tràn yêu thương!']],
 [/halloween/i,'🎃',['Không ghẹo mà vẫn có kẹo! Cảm ơn vì đã chăm chỉ, chúc Halloween thật vui.']],
 [/quốc khánh|2\/9|30\/4|1\/5|giỗ tổ/i,'🏮',['Ngày lễ mà vẫn hết mình vì khách, studio trân trọng lắm. Chúc kỳ nghỉ lễ thật vui bên gia đình!']]];
const CHEER_KINDS={
 praise:['🌟',['Khách vui là nhờ có bạn. Cảm ơn vì đã đặt trọn cái tâm vào từng khung hình!','Sự tử tế và chỉn chu của bạn, khách cảm nhận được và studio cũng vậy. Cảm ơn rất nhiều!','Một lời khen của khách là cả một ngày bạn đã nỗ lực. Studio tự hào về bạn!']],
 referral:['🤝',['Cảm ơn vì đã tin và giới thiệu studio tới mọi người. Mỗi vị khách bạn mang về là một niềm tin quý giá!','Yêu studio đến mức kể cho người khác nghe, còn gì quý hơn! Cảm ơn bạn thật nhiều.']],
 full_day:['🔥',['Full khách cả ngày mà vẫn giữ nụ cười, quá đỉnh! Cảm ơn vì đã cháy hết mình. Tối nay nghỉ ngơi thật đã nhé!','Một ngày kín lịch, một đội hết mình. Studio có được hôm nay là nhờ công sức của bạn!']],
 meal:['🍜',['Ăn ngon thì mới chụp đẹp! Cảm ơn vì những ngày làm việc hết mình, nhớ ăn uống đầy đủ nhé.']]};
const CHEER_ANY=['🎉',['Cảm ơn vì những nỗ lực mỗi ngày. Studio luôn nhìn thấy và trân trọng từng đóng góp của bạn!','Thành quả này là của bạn. Cảm ơn vì đã luôn hết mình cùng Anh Gấu Studio!']];
const cheerFor=(kind,note)=>{const o=CHEER_OCCASIONS.find(([re])=>re.test(note));return o?[o[1],o[2]]:CHEER_KINDS[kind]||CHEER_ANY;};
const cheerPref=(k,v)=>{try{if(v===undefined)return localStorage.getItem('ag-cheer-'+k)!=='0';localStorage.setItem('ag-cheer-'+k,v?'1':'0');}catch{return true;}};
const shortName=p=>String(p.name).trim().split(/\s+/).pop();
// Khoản có sẵn + tên đã tự nhập gần đây (value "c:<tên>") + tự nhập tên mới.
const kindOptions=(list,r)=>`<option value="">Chọn khoản</option>`+list.map(([k,l])=>`<option value="${k}">${esc(l)}</option>`).join('')+((r.custom_names||[]).length?`<optgroup label="Đã tự nhập">${r.custom_names.map(n=>`<option value="c:${esc(n)}">${esc(n)}</option>`).join('')}</optgroup>`:'')+'<option value="custom">✏️ Tự nhập khoản khác…</option>';
const pickedKind=form=>{const v=form.elements.kind.value,own=v==='custom'||v.startsWith('c:'),name=v==='custom'?form.elements.kind_name.value.trim().replace(/\s+/g,' '):v.slice(2);return own?{kind:'custom',name,text:name}:{kind:v,name:'',text:v?form.elements.kind.selectedOptions[0].text:''};};
function entryCard(r,staff){const monthEnd=new Date(Date.UTC(+r.month.slice(0,4),+r.month.slice(5,7),0)).toISOString().slice(0,10),today=localToday(),max=monthEnd<today?monthEnd:today,future=r.month+'-01'>today;
 const kinds=Object.entries(r.kinds||{}),locked=r.closed||future||!r.people.length;
 const people=r.people.map(p=>`<div class="bonus-person"><strong>${esc(p.name)}</strong><span>${money(p.total)}</span><small>${[...Object.entries(p.items).filter(([k,v])=>v&&k!=='custom').map(([k,v])=>`${esc(KIND_LABEL[k]||k)} ${money(v)}`),...(p.custom||[]).filter(c=>c.amount).map(c=>`${esc(c.name)} ${money(c.amount)}`)].join(' · ')||'Chưa có thưởng nhập'}</small></div>`).join('');
 const others=staff?r.entries.filter(e=>e.user_id!==r.me):r.entries;
 return `<section class="card bonus-entry-card"><div class="section-head"><h2>✍ Nhập thưởng nhân viên</h2></div><p class="hint">Mỗi lần bấm là <b>cộng thêm</b> vào khoản thưởng tháng của nhân viên; nhân viên thấy ngay trong Phiếu thưởng. Nhập nhầm thì chọn <b>Trừ bớt</b>.${staff?' Bạn không nhập thưởng cho chính mình.':''}</p>
${r.closed?'<p class="out">Tháng đã chốt lương: không nhập thêm thưởng.</p>':future?'<p class="hint">Chưa tới tháng này.</p>':''}
<form class="bonus-entry-form"${locked?' inert':''}><label>Ngày<input name="day" type="date" required min="${r.month}-01" max="${max}" value="${max}"></label><label>Nhân viên<select name="user_id" required><option value="">Chọn nhân viên</option>${r.people.length>1?`<option value="all">Tất cả (${r.people.map(p=>esc(shortName(p))).join(', ')})</option>`:''}${r.people.map(p=>`<option value="${p.id}">${esc(p.name)}</option>`).join('')}</select></label><label>Khoản thưởng<select name="kind" required>${kindOptions(kinds,r)}</select><input name="kind_name" maxlength="60" placeholder="Tên khoản, VD: Quà Noel 2026" aria-label="Tên khoản thưởng tự nhập" autocomplete="off" hidden></label><label>Số tiền (đ)<input name="amount" class="pay-input" type="text" inputmode="numeric" autocomplete="off" required placeholder="VD 50.000"></label><div class="bonus-sign" role="radiogroup" aria-label="Cộng hay trừ"><label><input type="radio" name="sign" value="1" checked><span>＋ Cộng thêm</span></label><label><input type="radio" name="sign" value="-1"><span>− Trừ bớt</span></label></div><label class="bonus-note">Ghi chú (không bắt buộc)<input name="note" maxlength="300" placeholder="VD: khách khen ca 2"></label><p class="bonus-all hint" aria-live="polite" hidden></p><div class="bonus-cheer"><label class="task-review-pick group-pick"><input type="checkbox" name="cheer"><span><strong>🎉 Gửi lời chúc mừng lên Telegram</strong><small class="cheer-to"></small></span></label><div class="cheer-body"><label>Lời chúc (sửa được)<textarea name="wish" rows="3" maxlength="500"></textarea></label><div class="cheer-tools"><button type="button" class="secondary" data-cheer-next>🔄 Đổi câu khác</button><label><input type="checkbox" name="cheer_amount"> Ghi số tiền</label></div><div class="cheer-preview" aria-live="polite"></div></div></div><p class="bonus-error out" role="alert"></p><button class="primary" type="submit">Lưu thưởng</button></form>
<h3>Thưởng nhập trong tháng</h3><div class="bonus-people">${people||'<p class="hint">Chưa có nhân viên.</p>'}</div>
<details class="bonus-history"><summary>Lịch sử nhập (${others.length})</summary>${entryList(others,true)}</details></section>`;}
// ===== Nhân viên tự ghi thưởng (chủ dự án yêu cầu 24/12/2026) =====
const isSelf=e=>!!Number(e.self),liveSum=l=>l.filter(e=>!e.deleted_at).reduce((t,e)=>t+Number(e.amount),0);
const dayMax=month=>{const end=new Date(Date.UTC(+month.slice(0,4),+month.slice(5,7),0)).toISOString().slice(0,10),today=localToday();return end<today?end:today;};
// Ghi muộn hơn ngày thưởng thì hiện ngày ghi để dễ rà.
const lateNote=e=>{const w=new Date(Number(e.created_at)+7*3600000).toISOString().slice(0,10);return w!==e.day?` · ghi ngày ${dayLabel(w)}`:'';};
const selfRow=(e,can)=>`<li class="${e.deleted_at?'off':''}"><b class="self-day">${dayLabel(e.day)}</b><div><span>${esc(e.note)}</span><small>${esc(e.label||KIND_LABEL[e.kind]||e.kind)}${lateNote(e)}${e.deleted_at?` · ${esc(e.deleted_by_name||'')} đã xóa${e.delete_note?': '+esc(e.delete_note):''}`:''}</small></div><b class="self-amt">+${money(e.amount)}</b>${can&&!e.deleted_at?`<button type="button" class="slip-icon danger" data-self-del="${e.id}" aria-label="Xóa dòng ${dayLabel(e.day)} ${esc(e.note)}" title="Xóa dòng">🗑</button>`:''}</li>`;
function selfCard(r){const lines=r.entries.filter(e=>e.user_id===r.me&&isSelf(e)),kinds=Object.entries(r.self?.kinds||{}),max=dayMax(r.month),future=r.month+'-01'>localToday(),live=lines.filter(e=>!e.deleted_at);
 if(!r.self&&!lines.length)return '';
 const form=!r.self?'<p class="hint">Mục tự ghi đang tắt. Có thưởng thì báo Quản lý nhập.</p>':r.closed?'<p class="hint">Tháng này đã chốt lương, chỉ xem lại được.</p>':future?'<p class="hint">Chưa tới tháng này.</p>':`<form class="self-form"><label>Ngày<input name="day" type="date" required min="${r.month}-01" max="${max}" value="${max}"></label><label>Số tiền<input name="amount" type="text" inputmode="numeric" autocomplete="off" required placeholder="20.000"></label><div class="self-quick" aria-label="Chọn nhanh số tiền">${[10,20,50,100].map(v=>`<button type="button" data-self-quick="${v*1000}">${v}k</button>`).join('')}</div>${kinds.length>1?`<div class="booking-choice self-kinds" role="radiogroup" aria-label="Khoản thưởng"><div>${kinds.map(([k,l],i)=>`<label class="booking-chip plain"><input type="radio" name="kind" value="${k}" ${i?'':'checked'}><span>${esc(l)}</span></label>`).join('')}</div></div>`:`<input type="hidden" name="kind" value="${kinds[0][0]}">`}<label class="self-why">Lý do<input name="note" required minlength="2" maxlength="300" autocomplete="off" placeholder="VD: sếp nói thưởng nóng"></label><p class="bonus-error out" role="alert"></p><button type="submit" class="primary">Ghi thưởng</button></form>`;
 return `<section class="card self-card" id="bonus-self"><h2>Tự ghi thưởng</h2><p class="hint">Có thưởng ngày nào ghi ngày đó, mỗi khoản một dòng. Cộng ngay vào thưởng tháng, không cần chờ duyệt; cuối tháng Quản lý xem lại từng dòng.</p>${form}<div class="self-head"><h3>Tháng ${Number(r.month.slice(5))}: ${live.length} dòng</h3><b>${money(liveSum(lines))}</b></div>${lines.length?`<ul class="self-list">${lines.map(e=>selfRow(e,!r.closed)).join('')}</ul>`:'<p class="hint">Chưa ghi dòng nào trong tháng.</p>'}</section>`;}
// Admin/Quản lý: từng nhân viên một khay, dòng xếp theo ngày để rà cuối tháng.
function selfReview(r){const by=new Map();for(const e of [...r.entries].reverse())if(isSelf(e)){if(!by.has(e.user_id))by.set(e.user_id,{name:e.name,list:[]});by.get(e.user_id).list.push(e);}
 return `<section class="card self-card"><h2>Thưởng nhân viên tự ghi</h2><p class="hint">Nhân viên tự ghi từng dòng, đã cộng sẵn vào phiếu lương. Dòng nào sai thì xóa, tiền tự trừ lại.</p>${by.size?[...by].map(([id,g])=>{const n=g.list.filter(e=>!e.deleted_at).length;return `<details class="self-person" data-fold="self-review-${id}"${openFolds.has('self-review-'+id)?' open':''}><summary><strong>${esc(g.name)}</strong><span>${n} dòng</span><b>${money(liveSum(g.list))}</b></summary><ul class="self-list">${g.list.map(e=>selfRow(e,!r.closed)).join('')}</ul></details>`;}).join(''):'<p class="hint">Tháng này chưa có ai ghi.</p>'}</section>`;}
function bindSelf(el,r,{api,toast,reload}){
 for(const b of el.querySelectorAll('[data-self-del]'))b.onclick=async()=>{if(b.dataset.sure!=='1'){b.dataset.sure='1';b.classList.add('sure');b.textContent='Xóa?';setTimeout(()=>{if(b.isConnected&&!b.disabled){b.dataset.sure='';b.classList.remove('sure');b.textContent='🗑';}},4000);return;}
  b.disabled=true;try{await api('payroll/bonuses/self/delete',{id:b.dataset.selfDel});toast('Đã xóa dòng thưởng, tổng tháng đã trừ lại.');await reload();}catch(error){toast(error.message);b.disabled=false;}};
 const f=el.querySelector('.self-form');if(!f)return;const amount=f.elements.amount,read=()=>Number(amount.value.replace(/\D/g,'')),err=f.querySelector('.bonus-error'),id=crypto.randomUUID();
 amount.oninput=()=>{const v=read();amount.value=v?num(Math.min(v,999999999)):'';};
 // Gõ 20 là 20.000 (nhân viên quen ghi "+20").
 const full=()=>{const v=read();if(v>0&&v<1000)amount.value=num(v*1000);};amount.onblur=full;
 for(const b of f.querySelectorAll('[data-self-quick]'))b.onclick=()=>{amount.value=num(Number(b.dataset.selfQuick));};
 f.onsubmit=async e=>{e.preventDefault();full();err.textContent='';const v=read(),note=f.elements.note.value.trim();if(!v){err.textContent='Nhập số tiền.';return;}if(v>r.self.max){err.textContent=`Mỗi dòng tối đa ${money(r.self.max)}. Khoản lớn hơn báo Quản lý nhập.`;return;}if(note.length<2){err.textContent='Ghi lý do được thưởng.';return;}
  const button=f.querySelector('[type=submit]');button.disabled=true;try{await api('payroll/bonuses/self',{id,day:f.elements.day.value,kind:f.elements.kind.value,amount:v,note});toast(`Đã ghi +${money(v)} ngày ${dayLabel(f.elements.day.value)}.`);await reload();}catch(error){err.textContent=error.message;button.disabled=false;}};}
// Ô 🎉 chỉ hiện khi Cộng thêm; bản xem trước phải khớp bonus_cheer_text() ở máy chủ.
function bindCheer(form,r){const box=form.querySelector('.bonus-cheer'),tick=form.elements.cheer,wish=form.elements.wish,showAmount=form.elements.cheer_amount,to=r.cheer||{linked:[]};let turn=0,key='',typed=false;
 tick.checked=cheerPref('on');showAmount.checked=cheerPref('amount');
 const people=()=>form.user_id.value==='all'?r.people:r.people.filter(p=>p.id===Number(form.user_id.value)),reach=()=>to.group?people():people().filter(p=>to.linked.includes(p.id));
 const pick=()=>{const k=pickedKind(form);return cheerFor(k.kind,k.name+' '+form.note.value);},on=()=>tick.checked&&!tick.disabled&&form.sign.value==='1';
 const draw=()=>{const list=people(),got=reach();box.hidden=form.sign.value!=='1';tick.disabled=list.length>0&&!got.length;
  box.querySelector('.cheer-to').textContent=to.group?'Bot gửi vào box chat nhóm, cả nhóm cùng thấy.':tick.disabled?'Chưa có box chat nhóm và người này chưa liên kết Telegram nên không gửi được.':'Chưa chọn box chat nhóm: bot nhắn riêng '+(got.length?got.map(shortName).join(', '):'người được thưởng')+(got.length<list.length?' ('+list.filter(p=>!got.includes(p)).map(shortName).join(', ')+' chưa liên kết Telegram)':'')+'. Muốn cả nhóm thấy: Admin gõ /nhom trong nhóm có bot.';
  box.querySelector('.cheer-body').hidden=!on();if(!on())return;
  const [icon,lines]=pick(),now=icon+pickedKind(form).kind;if(now!==key){key=now;turn=0;if(!typed)wish.value=lines[0];}
  const amount=form.amount.value,names=(to.group?list:got).map(shortName),note=form.note.value.trim(),kind=pickedKind(form);
  box.querySelector('.cheer-preview').innerHTML=!names.length||!kind.text?'<small>Chọn nhân viên và khoản thưởng để xem trước tin.</small>':`<b>${icon} CHÚC MỪNG ${esc((to.group?names.join(', '):names[0]).toLocaleUpperCase('vi'))}! ${icon}</b><p>🎁 ${esc(kind.text)}${showAmount.checked&&amount?`: <b>+${esc(amount)}đ</b>${to.group&&names.length>1?' mỗi người':''}`:''}${note?`<br>📌 ${esc(note)}`:''}</p>${wish.value.trim()?`<p><i>${esc(wish.value.trim())}</i></p>`:''}<p>✍️ Nhập bởi ${esc(to.by||'')} · ${form.day.value.split('-').reverse().join('/')}</p>`;};
 wish.addEventListener('input',()=>{typed=wish.value.trim()!=='';});
 tick.addEventListener('change',()=>cheerPref('on',tick.checked));showAmount.addEventListener('change',()=>cheerPref('amount',showAmount.checked));
 box.querySelector('[data-cheer-next]').onclick=()=>{const lines=pick()[1];turn=(turn+1)%lines.length;typed=false;wish.value=lines[turn];draw();};
 return {draw,body:()=>on()&&reach().length?{cheer:{icon:pick()[0],wish:wish.value.trim(),show_amount:showAmount.checked}}:{}};}
export async function renderBonusPanel(el,{api,toast,month,row,staff,reload}){if(!el)return;
 try{const r=await api('payroll/bonus-entries?month='+month);if(!el.isConnected)return;
  const mine=staff?r.entries.filter(e=>e.user_id===r.me):[];
  el.innerHTML=(staff?staffSlip(row,mine,r.month)+selfCard(r):selfReview(r))+(r.can_enter?entryCard(r,staff):'');
  el.onclick=e=>{if(e.target.closest('[data-tips]'))openTipLog(api,month);if(e.target.closest('[data-bonus-open]')&&row)openBonusDialog(row,mine,r.month,api);};
  bindSelf(el,r,{api,toast,reload});
  const form=el.querySelector('.bonus-entry-form');if(!form)return;
  // Mỗi người chỉ hiện khoản nhập được theo nhóm thưởng (Trực Fanpage chỉ nhập được Ăn uống).
  const allKinds=Object.entries(r.kinds||{});form.user_id.onchange=()=>{const person=r.people.find(p=>p.id===Number(form.user_id.value)),all=form.user_id.value==='all',list=person?.kinds?allKinds.filter(([k])=>person.kinds.includes(k)):all?allKinds.filter(([k])=>r.people.some(p=>!p.kinds||p.kinds.includes(k))):allKinds,keep=form.kind.value;
   form.kind.innerHTML=kindOptions(list,r);if([...form.kind.options].some(o=>o.value===keep))form.kind.value=keep;kindName();allHint();};
  const kindName=()=>{const el=form.elements.kind_name,show=form.kind.value==='custom';el.hidden=!show;el.required=show;};
  // Chọn Tất cả: mỗi người cùng số tiền; ai không có khoản này trong nhóm thưởng thì máy chủ ghi thành khoản riêng.
  const allHint=()=>{const el=form.querySelector('.bonus-all'),v=Number(form.amount.value.replace(/\D/g,'')),k=pickedKind(form).kind,sign=form.sign.value==='1'?'+':'−';el.hidden=form.user_id.value!=='all';if(el.hidden)return;
   const own=k&&k!=='custom'?r.people.filter(p=>p.kinds&&!p.kinds.includes(k)).map(shortName):[];
   el.textContent=(v?`Mỗi người ${sign}${money(v)}, tổng ${r.people.length} người ${sign}${money(v*r.people.length)}.`:'Số tiền là cho mỗi người, không chia ra.')+(own.length?` ${own.join(', ')}: ghi thành khoản riêng trên phiếu, vẫn cộng đủ.`:'');};
  form.kind.onchange=()=>{kindName();allHint();if(form.kind.value==='custom')form.elements.kind_name.focus();};for(const x of form.querySelectorAll('[name=sign]'))x.onchange=allHint;
  const cheer=bindCheer(form,r);form.addEventListener('input',cheer.draw);form.addEventListener('change',cheer.draw);cheer.draw();
  form.amount.oninput=()=>{const d=form.amount.value.replace(/\D/g,'').replace(/^0+(?=\d)/,'').slice(0,9);form.amount.value=d?num(Number(d)):'';allHint();};
  form.onsubmit=async e=>{e.preventDefault();const err=form.querySelector('.bonus-error'),button=form.querySelector('button[type=submit]');err.textContent='';
   const amount=Number(form.amount.value.replace(/\D/g,''))*Number(form.sign.value);if(!amount){err.textContent='Nhập số tiền.';return;}
   button.disabled=true;button.textContent='Đang lưu…';
   try{const person=r.people.find(p=>p.id===Number(form.user_id.value));const all=form.user_id.value==='all',k=pickedKind(form),body={day:form.day.value,kind:k.kind,...(k.name?{kind_name:k.name}:{}),amount,note:form.note.value.trim(),...cheer.body()};
    await api('payroll/bonuses/add',all?{...body,items:r.people.map(p=>({id:crypto.randomUUID(),user_id:p.id}))}:{...body,id:crypto.randomUUID(),user_id:Number(form.user_id.value)});
    toast(`Đã ${amount>0?'cộng':'trừ bớt'} ${money(Math.abs(amount))} ${k.text} cho ${all?`mỗi người (${r.people.map(shortName).join(', ')})`:person?.name||'nhân viên'}.${body.cheer?' Lời chúc mừng sẽ lên Telegram trong 1 phút.':''}`);await reload();}
   catch(error){err.textContent=error.message;button.disabled=false;button.textContent='Lưu thưởng';}};
 }catch(error){el.innerHTML=`<p class="hint">${esc(error.message)}</p>`;}}
