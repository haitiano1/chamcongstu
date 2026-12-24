// Bỏ hoa hồng từng khách và Off ngang (chủ dự án yêu cầu 24/12/2026): nhân viên vẫn đang chấm công nhưng không chụp khách đó thì Admin/Quản lý
// bỏ tick trong popup lịch, hoặc ghi khoảng giờ off để web tự bỏ mọi khách trong khoảng. Chỉ mất hoa hồng, công ca giữ nguyên.
import {time24,bindTime24} from './time24.js?v=20261102-24h1';
import {localDay} from './shifts.js';
import {RULES} from './rule-picker.js?v=20261224-log1';
const esc=v=>String(v??'').replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
const clock=n=>`${String(Math.floor(n/60)).padStart(2,'0')}:${String(n%60).padStart(2,'0')}`,mins=t=>Number(t.slice(0,2))*60+Number(t.slice(3,5));
const dm=d=>`${d.slice(8,10)}/${d.slice(5,7)}`;
const LOCK={absent:'Không chấm công giờ này · không tính',ot:'Khách OT · đang tắt ở Cài đặt quy định',outdoor:'Lịch ngoại cảnh · đang tắt ở Cài đặt quy định'};

export function creditSection(r){const list=r.credits;if(!list?.length)return '';
 return `<form class="booking-credit"><div class="booking-credit-head"><b>Ai chụp khách này</b><small>Bỏ tick thì người đó không được hoa hồng khách này; công ca giữ nguyên.</small></div>${list.map(p=>`<label class="booking-credit-row${p.lock?' locked':''}"><input type="checkbox" data-credit-user="${p.user_id}" ${p.counted?'checked':''} ${p.lock||r.credits_closed?'disabled':''}><span><strong>${esc(p.name)}${p.ot?' <em>OT</em>':''}</strong>${p.lock||p.text?`<small class="${p.counted?'':'out'}">${esc(p.lock?LOCK[p.lock]:p.text)}${!p.lock&&p.by?' · '+esc(p.by):''}</small>`:''}</span></label>`).join('')}${r.credits_closed?'<p class="hint">Tháng này đã chốt lương, không sửa được.</p>':`<div class="booking-credit-save" hidden><input name="note" maxlength="300" autocomplete="off" aria-label="Lý do (không bắt buộc)" placeholder="Lý do (không bắt buộc), VD: đi ăn"><button type="submit" class="booking-shot-save">Lưu</button></div>`}</form>`;}
export function bindCredit(d,r,{api,toast,onSaved}){const f=d.querySelector('.booking-credit');if(!f||r.credits_closed)return;
 const boxes=[...f.querySelectorAll('[data-credit-user]')],was=new Map(boxes.map(b=>[b,b.checked])),diff=()=>boxes.filter(b=>!b.disabled&&b.checked!==was.get(b)),save=f.querySelector('.booking-credit-save');
 for(const b of boxes)b.onchange=()=>{save.hidden=!diff().length;};
 f.onsubmit=async e=>{e.preventDefault();const list=diff();if(!list.length)return;const button=f.querySelector('[type=submit]');button.disabled=true;
  try{await api('bookings/credit',{id:r.id,users:Object.fromEntries(list.map(b=>[b.dataset.creditUser,b.checked])),note:f.elements.note.value.trim()});d.close();toast('Đã lưu người chụp. Phiếu lương tính lại hoa hồng ngay.');onSaved();}catch(error){toast(error.message);button.disabled=false;}};}

export async function openBreaks({api,toast,day,onSaved}){
 const today=localDay(Date.now());if(!day||day>today)day=today;
 let data;try{data=await api('bookings/breaks?month='+day.slice(0,7));}catch(error){toast(error.message);return;}
 const d=document.createElement('dialog');d.className='workflow-dialog finance-dialog break-dialog';
 const late=RULES.credit_late??31;
 d.innerHTML=`<div class="dialog-heading"><h2>Off ngang ca</h2><button type="button" class="dialog-close" aria-label="Đóng">×</button></div><p class="hint">Nhân viên đi ăn, về giữa ca… mà không chấm ra: khách tới trong khoảng giờ này không tính hoa hồng cho người đó. Công ca giữ nguyên, trừ khi tick Không tính công.${late?` Tới trễ từ ${late} phút sau giờ khách thì web tự bỏ, không cần ghi ở đây.`:''}</p>
<form><div class="booking-choice" role="radiogroup" aria-label="Nhân viên"><span>Nhân viên</span><div>${data.people.map(p=>`<label class="booking-chip plain"><input type="radio" name="user" value="${p.id}" required><span>${esc(p.name)}</span></label>`).join('')}</div></div>
<label>Ngày<input name="day" type="date" required min="2026-11-01" max="${today}" value="${day}"></label>
<div class="break-times"><label>Off từ${time24('from','',{from:5,to:23,label:'Off từ'})}</label><label>Quay lại lúc${time24('to','',{from:5,to:23,label:'Quay lại'})}</label></div>
<div class="break-preview" aria-live="polite"></div>
<label><span data-note-label>Lý do (không bắt buộc)</span><input name="note" maxlength="300" autocomplete="off" placeholder="VD: đi ăn trưa"></label>
<label class="break-cut"><input type="checkbox" name="cut"><span><b>✂ Không tính công ca này</b><small data-cut-hint>Mất lương cứng của ca. Hoa hồng khách đã chụp vẫn tính.</small></span></label>
<p class="form-message" role="alert"></p><button type="submit" class="primary">Lưu off ngang</button></form><section class="break-list"></section>`;
 document.body.append(d);bindTime24(d);const f=d.querySelector('form'),msg=d.querySelector('.form-message'),preview=d.querySelector('.break-preview'),list=d.querySelector('.break-list');let seq=0;
 const body=()=>{const v=f.elements;if(!v.user.value||!v.day.value||!v.from.value||!v.to.value)return null;return {user_id:Number(v.user.value),day:v.day.value,from:mins(v.from.value),to:mins(v.to.value)};};
 const draw=()=>{list.innerHTML=`<h3>Đã ghi trong tháng ${Number(data.month.slice(5))}</h3>${data.rows.length?`<ul>${data.rows.map(b=>`<li><span><b>${dm(b.day)} · ${esc(b.name)}</b><small>${clock(Number(b.from_min))} – ${clock(Number(b.to_min))}${b.note?' · '+esc(b.note):''}${b.by_name?' · '+esc(b.by_name)+' ghi':''}</small></span>${data.closed?'':`<button type="button" class="text-button" data-break-del="${b.id}">🗑 Xóa</button>`}</li>`).join('')}</ul>`:'<p class="hint">Chưa có.</p>'}`;
  for(const b of list.querySelectorAll('[data-break-del]'))b.onclick=async()=>{if(b.dataset.sure!=='1'){b.dataset.sure='1';b.textContent='Bấm lại để xóa';return;}b.disabled=true;try{const x=await api('bookings/breaks/delete',{id:Number(b.dataset.breakDel)});toast(x.cut?'Đã xóa. Ca đó vẫn không tính công: muốn tính lại thì vào Bảng chấm công tháng.':'Đã xóa. Khách trong khoảng đó được tính lại.');await reload();onSaved();}catch(error){toast(error.message);b.disabled=false;}};};
 const reload=async()=>{const month=(f.elements.day.value||day).slice(0,7),n=await api('bookings/breaks?month='+month);data=n;draw();};
 const check=async()=>{const n=++seq,b=body();msg.textContent='';preview.innerHTML='';if(!b)return;if(b.to<=b.from){preview.innerHTML='<p class="out">Giờ quay lại phải sau giờ off.</p>';return;}
  try{const x=await api('bookings/breaks/preview',b);if(n!==seq)return;const on=x.rows.filter(r=>!r.lock),skip=x.rows.length-on.length;preview.innerHTML=`<p>${on.length?`Không tính hoa hồng <b>${on.length} lịch</b>: ${on.map(r=>`${esc(r.time)} ${esc(r.customer_name||'Khách')}`).join(', ')}`:'Chưa có khách nào của người này trong khoảng giờ đó.'}${skip?`<br><small>${skip} lịch OT / ngoại cảnh giữ nguyên (đang tắt ở Cài đặt quy định).</small>`:''}</p>`;}catch(error){if(n===seq)preview.innerHTML=`<p class="out">${esc(error.message)}</p>`;}};
 // Ca bị cắt công theo giờ bắt đầu off.
 const cutHint=()=>{const v=f.elements.from.value,m=v?mins(v):0,s=m>=540&&m<840?'Ca 1':m>=840&&m<1140?'Ca 2':'ca';f.querySelector('[data-cut-hint]').textContent=`Mất lương cứng của ${s}. Hoa hồng khách đã chụp vẫn tính.`;f.querySelector('[data-note-label]').textContent=f.elements.cut.checked?'Lý do (bắt buộc khi không tính công)':'Lý do (không bắt buộc)';};
 f.addEventListener('change',cutHint);
 f.addEventListener('change',e=>{if(e.target.name==='cut')return;if(e.target.name==='note'||e.target.dataset.part)return;check();if(e.target.name==='day'&&e.target.value&&e.target.value.slice(0,7)!==data.month)reload().catch(error=>toast(error.message));});
 f.onsubmit=async e=>{e.preventDefault();const b=body();if(!b){msg.textContent='Chọn nhân viên, ngày và đủ giờ off, giờ quay lại.';return;}const cut=f.elements.cut.checked,note=f.elements.note.value.trim();if(cut&&note.length<3){msg.textContent='Ghi lý do không tính công ca.';f.elements.note.focus();return;}const button=f.querySelector('[type=submit]');button.disabled=true;msg.textContent='';
  try{await api('bookings/breaks',{...b,note,...(cut?{cut:true}:{})});d.close();toast(cut?'Đã ghi off ngang và không tính công ca. Phiếu lương tính lại ngay.':'Đã ghi off ngang. Phiếu lương tính lại hoa hồng ngay.');onSaved();}catch(error){msg.textContent=error.message;button.disabled=false;}};
 d.querySelector('.dialog-close').onclick=()=>d.close();d.addEventListener('close',()=>d.remove(),{once:true});draw();d.showModal();
}
