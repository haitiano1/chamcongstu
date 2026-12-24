// Chọn luật Studio khi ghi Event log. Điểm KPI (chủ dự án chốt 02/11/2026): luật thường tính theo số lần mắc lỗi đó trong tháng
// (Lần 1 Lỗi −20, Lần 2 Cảnh cáo −100, Lần 3 trở đi Kỷ luật −300); luật nặng có điểm riêng từ 100 trở lên luôn trừ đúng điểm đó.
const esc=v=>String(v??'').replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
// Số lấy từ Cài đặt quy định (/me rules, chủ dự án yêu cầu 09/12/2026); app.js gọi setRuleConfig sau khi tải /me.
export const RULES={tiers:[0,20,100,300],fixed_min:100,late:[20,100,300],kpi_monthly:2000,point_vnd:1000,meal:300000,retouch:2000,attendance_bonus:500000,attendance_days:28,outdoor:150000,fanpage:2000000,ot_factor:2,empty_pct:50,checkout_grace:30,ot_open:1130,ot_max_hours:12,late_grace:30,checkin_close:60,empty_min:120,avail_min:10,avail_urgent:2,avail_weekend:1,team_price:349000,booking_from:420,booking_to:1320,advance_hours:24,support_photos:3,task_photos:10,meeting_remind:10};
export let TIERS=[];
const NAMES=['Nhắc nhở','Lỗi','Cảnh cáo','Kỷ luật'];
// Danh sách lựa chọn sửa được ở Cài đặt quy định (/me rules.lists): all = mọi mục kể cả đã ẩn (hiện tên dữ liệu cũ), active = mã còn chọn được.
const LIST_DEFAULT={support_categories:{equipment:'Thiết bị / cơ sở vật chất',shift:'Đổi ca / nghỉ',pay:'Lương / thưởng',other:'Khác'},log_categories:{missing_punch:'Quên chấm công',late:'Đi trễ',early_out:'Về sớm',absence:'Vắng ca',customer:'Khách hàng',task:'Công việc',other:'Khác'},booking_makeup:{nam:'Nam',nu:'Nữ',toc:'Làm Tóc'},booking_special:{oto:'Ô TÔ',ngoai:'Ngoại Cảnh',nhom:'Nhóm tại Stu',sanpham:'Sản Phẩm'}};
export const listAll=name=>RULES.lists?.[name]?.all||LIST_DEFAULT[name]||{};
// Mục đang dùng (+ mã keep nếu dữ liệu cũ đang chọn mục đã ẩn) dạng [[mã, tên]].
export const listItems=(name,keep)=>{const all=listAll(name),active=RULES.lists?.[name]?.active||Object.keys(all);return Object.entries(all).filter(([k])=>active.includes(k)||k===keep);};
export function setRuleConfig(r){Object.assign(RULES,r||{});TIERS=RULES.tiers.map((p,n)=>[n,NAMES[n],p]);}
setRuleConfig();
export const ladderText=()=>`lần 1 −${RULES.tiers[1]}, lần 2 −${RULES.tiers[2]}, lần 3 trở đi −${RULES.tiers[3]}`;
export const tierName=n=>TIERS.find(t=>t[0]===n)?.[1]||'';
export const fixedRule=r=>!!r&&Number(r.points)>=RULES.fixed_min;
let cache=null;
export function loadRules(api){if(!cache)cache=api('studio-rules').then(d=>d.rows.filter(r=>r.status==='active')).catch(e=>{cache=null;throw e;});return cache;}
export function resetRules(){cache=null;}
export function ruleField(rules){
 if(!rules.length)return '';
 const groups=[...new Set(rules.map(r=>r.category))];
 return `<label class="rule-pick">Áp luật Studio (không bắt buộc)<select name="rule_id"><option value="">— Không chọn luật —</option>${groups.map(g=>`<optgroup label="${esc(g)}">${rules.filter(r=>r.category===g).map(r=>`<option value="${r.id}">${esc(r.code)} · ${esc(r.name)} (${fixedRule(r)?'lỗi nặng −'+r.points:'theo số lần'})</option>`).join('')}</optgroup>`).join('')}</select><small class="rule-pick-hint" hidden></small></label>`;
}
// Luật nặng (chủ dự án yêu cầu 09/12/2026: mức phạt phải linh hoạt): hiện thêm ô "Theo luật −N KPI" (mặc định), vẫn chọn được Nhắc nhở / Lỗi / Cảnh cáo / Kỷ luật.
// Ô "Tự nhập" (chủ dự án yêu cầu 09/12/2026): gõ số KPI bất kỳ; gửi bằng tierBody().
// Mức vi phạm: Nhắc nhở (chọn tay, không trừ điểm, không tính lần), lần đầu là Lỗi, sau đó Cảnh cáo và Kỷ luật.
export function tierField(selected=1){
 return `<fieldset class="log-tier"><legend>Mức vi phạm</legend><div class="log-tier-options"><label class="log-tier-option tier-rule" hidden><input type="radio" name="offense" value="rule"><span><b>Theo luật</b><small></small></span></label>${TIERS.map(([n,name,p])=>`<label class="log-tier-option tier-${n}"><input type="radio" name="offense" value="${n}" ${selected===n?'checked':''}><span><b>${name}</b><small>${n?`−${p} KPI · Lần ${n}${n===3?' trở đi':''}`:'Không trừ điểm'}</small></span></label>`).join('')}<label class="log-tier-option tier-custom"><input type="radio" name="offense" value="custom"><span><b>Tự nhập</b><small class="tier-custom-box"><input name="custom_points" type="text" inputmode="numeric" pattern="[0-9]*" maxlength="5" placeholder="Số KPI" aria-label="Số KPI tự nhập"> KPI</small></span></label></div><p class="log-tier-fixed" hidden></p><small class="log-tier-hint" role="status"></small></fieldset>`;
}
// Đổi giá trị form (offense, custom_points) thành phần gửi máy chủ: Theo luật → không gửi; Tự nhập → custom_points; còn lại offense 0–3.
export function tierBody(b){const body={...b};delete body.offense;delete body.custom_points;if(b.offense===undefined||b.offense==='rule')return body;
 if(b.offense==='custom'){const n=Number(String(b.custom_points||'').replace(/\D/g,''));if(!n)throw new Error('Nhập số KPI cần trừ (từ 1 trở lên).');body.custom_points=n;return body;}
 body.offense=Number(b.offense);return body;}
// Lần đã lưu của log cũ: ưu tiên cột offense, không có thì suy từ điểm.
export const tierOf=row=>{if(row.offense!=null&&row.offense!=='')return Number(row.offense);const i=RULES.tiers.indexOf(Math.abs(row.points));return i>0?i:1;};
// Gắn hành vi chọn luật:
// - Form có ô Lần (name=offense): luật nặng → ẩn ô Lần, trừ cố định; luật thường → gợi ý Lần theo số lần đã ghi trong tháng (opts.count).
// - Hộp ghi nhanh có ô điểm (select name=deduction): luật nặng → khóa ô điểm theo luật; luật thường → giữ ô điểm để chọn.
// opts.subject: người liên quan cố định khi form không có ô chọn nhân viên (null = nhật ký chung).
export function bindRuleField(form,rules,opts={}){
 const select=form.querySelector('[name=rule_id]'),points=form.querySelector('select[name=deduction]'),desc=form.querySelector('[name=description]'),hint=form.querySelector('.rule-pick-hint');
 const tiers=[...form.querySelectorAll('[name=offense]')],box=form.querySelector('.log-tier-options'),fixedNote=form.querySelector('.log-tier-fixed'),tierHint=form.querySelector('.log-tier-hint');
 const person=form.querySelector('select[name=user_id]'),day=form.querySelector('[name=event_date]');
 let touched=false,seq=0;
 for(const t of tiers)t.addEventListener('change',()=>{touched=true;});
 const custom=form.querySelector('[name=custom_points]');if(custom){const pickCustom=()=>{const t=tiers.find(x=>x.value==='custom');if(t&&!t.disabled){t.checked=true;touched=true;}};custom.addEventListener('focus',pickCustom);custom.addEventListener('click',pickCustom);custom.addEventListener('input',()=>{custom.value=custom.value.replace(/\D/g,'');pickCustom();});}
 const rule=()=>select?rules.find(x=>x.id===select.value):null;
 const subject=()=>person?(person.value?Number(person.value):null):(opts.subject??null);
 const pick=n=>{const t=tiers.find(x=>Number(x.value)===n);if(t&&!t.disabled)t.checked=true;};
 async function sync(){
  const r=rule(),fixed=fixedRule(r),hintText=r?(fixed?`${r.code} là lỗi nặng: trừ cố định ${r.points} điểm KPI mỗi lần.`:`${r.code} tính theo số lần mắc lỗi trong tháng: ${ladderText()}.`):'';
  if(hint){hint.hidden=!r||tiers.length>0;hint.classList.toggle('ladder',!!r&&!fixed);hint.textContent=hintText;}
  if(points){if(fixed){if(![...points.options].some(o=>Number(o.value)===Number(r.points)))points.add(new Option(r.points+' điểm (luật nặng)',String(r.points)));points.value=String(r.points);points.disabled=true;}else points.disabled=false;}
  if(!tiers.length)return;
  const who=subject(),general=who===null;
  for(const t of tiers)t.disabled=general;if(custom)custom.disabled=general;
  const ruleOpt=form.querySelector('.tier-rule'),ruleInput=ruleOpt?.querySelector('input');
  if(ruleOpt){ruleOpt.hidden=!fixed;if(fixed)ruleOpt.querySelector('small').textContent=`−${r.points} KPI · ${r.code}`;}
  fixedNote.hidden=true;
  if(fixed){if(!touched&&ruleInput&&!general)ruleInput.checked=true;tierHint.textContent=general?'Nhật ký chung studio không gắn nhân viên nên không trừ điểm.':`${r.code} là lỗi nặng: mặc định trừ ${r.points} điểm KPI theo luật. Có thể chọn mức khác (Nhắc nhở, Lỗi, Cảnh cáo, Kỷ luật) hoặc Tự nhập số KPI nếu cần.`;return;}
  if(ruleInput?.checked)pick(1);
  if(general){tierHint.textContent='Nhật ký chung studio không gắn nhân viên nên không trừ điểm.';return;}
  tierHint.textContent='';if(!r||!opts.count)return;
  const n=++seq;tierHint.textContent='Đang đếm số lần trong tháng…';
  try{const c=await opts.count(who,r.id,day?.value||opts.day||'');if(n!==seq)return;const next=Math.min(3,c.count+1),name=person?person.selectedOptions[0]?.textContent.split(' · ')[0]:'';tierHint.textContent=`Tháng ${c.month.split('-').reverse().join('/')}: ${name?name+' ':''}đã bị ghi lỗi ${r.code} ${c.count} lần → lần này là Lần ${next}.`;if(!touched)pick(next);}
  catch{if(n===seq)tierHint.textContent='';}
 }
 if(select)select.addEventListener('change',()=>{const r=rule();touched=false;if(r&&desc&&!desc.value.trim())desc.value=`[${r.code}] ${r.name}: `;sync();});
 if(person)person.addEventListener('change',()=>{touched=false;sync();});if(day)day.addEventListener('change',sync);sync();
}
// Hộp thoại ghi Event log ngắn gọn (lỗi chấm công, nghỉ gấp): submit(body) gửi API, lỗi hiện ngay trong hộp thoại.
// Ô điểm theo đề xuất riêng của từng loại (nghỉ gấp, đi muộn); chọn luật nặng thì điểm theo luật.
// Ô Lưu ý cuối tháng trên mọi form ghi Event log (24/12/2026).
export const monthMarkPick=()=>'<label class="task-review-pick log-mark-pick"><input type="checkbox" name="month_mark"><span><strong>📌 Lưu ý cuối tháng</strong><small>Tick nếu cuối tháng cần xem xét, xử lý lại. Việc nhỏ thì bỏ qua.</small></span></label>';
export function ruleLogDialog({title,intro,description,suggested,rules,choices=RULES.tiers.slice(1),submit}){
 const d=document.createElement('dialog');d.className='workflow-dialog finance-dialog';
 const values=[...new Set([...choices,suggested])].filter(n=>Number.isInteger(n)&&n>0).sort((a,b)=>a-b);
 d.innerHTML=`<div class="dialog-heading"><h2>${esc(title)}</h2><button class="dialog-close" aria-label="Đóng" type="button">×</button></div><form>${intro?`<p>${intro}</p>`:''}${ruleField(rules)}<label>Nội dung ghi nhận<textarea name="description" rows="4" required minlength="5" maxlength="2000">${esc(description)}</textarea></label><label>Điểm KPI<select name="deduction">${values.map(n=>`<option value="${n}" ${n===suggested?'selected':''}>${n} điểm${n===suggested?' (đề xuất)':''}</option>`).join('')}</select></label><p class="hint">Điểm KPI, khấu trừ vào thưởng tháng trong Bảng lương.</p>${monthMarkPick()}<p class="error" role="alert"></p><button class="primary" type="submit">Ghi vào Event log</button></form>`;
 document.body.append(d);const form=d.querySelector('form');bindRuleField(form,rules);
 d.querySelector('.dialog-close').onclick=()=>d.close();d.addEventListener('close',()=>d.remove(),{once:true});
 form.onsubmit=async e=>{e.preventDefault();const f=new FormData(form),rule=f.get('rule_id')||'',btn=form.querySelector('[type=submit]');btn.disabled=true;
  try{await submit({description:f.get('description'),deduction:Number(f.get('deduction')||0),rule_id:rule||null,month_mark:f.get('month_mark')==='on'});d.close();}catch(err){d.querySelector('.error').textContent=err.message;}finally{btn.disabled=false;}};
 d.showModal();return d;
}
