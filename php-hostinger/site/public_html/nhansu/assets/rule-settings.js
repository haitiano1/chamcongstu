// Cài đặt quy định (chủ dự án yêu cầu 09/12/2026: "web phải linh hoạt, sai thì tôi tự sửa, không phải sửa code").
// Đợt 1: Event log / KPI, Lương / thưởng, số suất hoa hồng theo gói. Mỗi lần sửa chọn tháng bắt đầu áp dụng;
// tháng đã chốt lương giữ bản chốt. Admin sửa, Quản lý chỉ xem. Máy chủ: rule_settings_routes() trong people-finance.php.
import {moneyText,moneyValue} from './money-input.js?v=20261103-tien1';
const esc=v=>String(v??'').replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
const num=n=>Number(n).toLocaleString('vi-VN');
const mm=m=>`${m.slice(5,7)}/${m.slice(0,4)}`;
const stamp=v=>v?new Intl.DateTimeFormat('vi-VN',{timeZone:'Asia/Ho_Chi_Minh',dateStyle:'short',timeStyle:'short'}).format(v):'';
// Giá trị áp dụng cho tháng (mốc gần nhất ≤ tháng, không có thì mặc định).
const valueAt=(item,month)=>{let v=item.default;for(const m of item.marks)if(m.month_from<=month)v=m.value;return v;};

const ICON={kpi:'⚠️',pay:'💰',units:'📸',att:'🕘',avail:'📅',book:'🎞️',other:'🔔'};
const hm=m=>`${String(Math.floor(m/60)%24).padStart(2,'0')}:${String(m%60).padStart(2,'0')}`;
// Hiện số gọn: 500.000đ, 20 điểm, ×2, 50%, 28 ngày, 1 suất.
const fmt=(v,unit)=>v===null||v===undefined?'—':unit==='giờ'?hm(v):unit==='bật'?(v?'Bật':'Tắt'):unit==='đ'?`${num(v)}đ`:unit==='lần'?`×${num(v)}`:unit==='%'?`${num(v)}%`:`${num(v)} <small>${esc(unit)}</small>`;
const plain=(v,unit)=>fmt(v,unit).replace(/<\/?small>/g,'');

const dur=m=>`${Math.floor(m/60)?Math.floor(m/60)+' tiếng':''}${m%60?` ${m%60} phút`:''}`.trim();
const dmy=d=>d.split('-').reverse().join('/');
const KIND_SHORT={attendance:'Chuyên cần',booking:'Hoa hồng khách',ot:'Hoa hồng OT',tips:'Tips',no_customer:'Ca không khách',meal:'Ăn uống',outdoor:'Ngoại cảnh',retouch:'Chỉnh ảnh',praise:'Nóng/Khen',referral:'Giới thiệu',full_day:'Full khách',fanpage:'Trực Fanpage'};
// Đợt 4: Gói chụp, Nhóm thưởng (kèm cách chia Tip), Thợ mặc định.
function extra(d,can,opened){if(!d.packages)return '';
 const tipPeople=d.staff.filter(p=>d.pay_groups.find(g=>g.key===p.group)?.kinds.includes('tips'));
 const ds=d.default_staff,name=a=>a?esc(a):'—',live=d.packages.filter(p=>!p.hidden);
 return fold('packages','📦','Gói chụp',live.map(p=>esc(p.name)).join(' · '),`<div class="rs-rows">${d.packages.map(p=>row(`${esc(p.name)}${p.hidden?' <i class="rs-off">đã ẩn</i>':''}`,p.team?'/ người · giữ 1–4 tiếng':dur(p.minutes),p.hidden?'off':'')).join('')}</div>`,can,'x')
  +fold('groups','👥','Nhóm thưởng · chia Tip',`${d.pay_groups.filter(g=>!g.hidden).length} nhóm · Tip chia ${tipPeople.length} người`,`<div class="rs-blocks">${d.pay_groups.map(g=>`<div class="rs-block${g.hidden?' off':''}"><div class="rs-block-head"><b>${esc(g.label)}</b><span>${g.count} người${g.hidden?' · đã ẩn':''}</span></div><div class="rs-chips">${g.kinds.map(k=>`<span class="rs-chip">${KIND_SHORT[k]||k}</span>`).join('')||'<span class="rs-chip off">Không có khoản nào</span>'}</div></div>`).join('')}<p class="rs-foot-note">Tips chia đều cho ${tipPeople.length} người: ${tipPeople.map(p=>esc(p.name)).join(', ')||'chưa có ai'}.</p></div>`,can,'x')
  +fold('self','✍️','Nhân viên tự ghi thưởng',d.bonus_self.on?d.bonus_self.items.filter(i=>!i.hidden).map(i=>esc(i.label)).join(' · ')||'Chưa bật khoản nào':'Đang tắt',`<div class="rs-blocks">${d.bonus_self.items.map(i=>{const who=d.staff.filter(p=>!i.off.includes(p.id)),off=!d.bonus_self.on||i.hidden;return `<div class="rs-block${off?' off':''}"><div class="rs-block-head"><b>${esc(i.label)}</b><span>${off?'đang tắt':`${who.length} người`}</span></div><div class="rs-chips">${who.map(p=>`<span class="rs-chip">${esc(p.name)}</span>`).join('')||'<span class="rs-chip off">Chưa bật cho ai</span>'}</div></div>`;}).join('')}<p class="rs-foot-note">Số tiền tối đa mỗi dòng sửa ở nhóm Lương / thưởng.</p></div>`,can,'x')
  +fold('staff','👤','Thợ mặc định',`${name(ds.today.main_alias)} chính · ${name(ds.today.support_alias)} phụ`,`<div class="rs-rows">${row('Thợ chính',name(ds.today.main_alias))}${row('Thợ phụ',name(ds.today.support_alias))}</div>${ds.marks.length?`<div class="rs-marks">${ds.marks.map(m=>`<span class="rs-next">Từ ${dmy(m.from)}: ${esc(m.main_name)}${m.support_name?' - '+esc(m.support_name):''}${can?`<button type="button" class="rs-del" data-rs-staff-del="${m.from}" aria-label="Bỏ mốc">✕</button>`:''}</span>`).join('')}</div>`:''}<p class="rs-foot-note">Lịch trên Sheet để trống thợ được gán cho 2 người này${ds.marks.length?'':' (mặc định ban đầu)'}.</p>`,can,'x');}
// Một nhóm: dòng tóm tắt (tên + vài số đầu) bấm mở ra bảng "tên … giá trị" (chủ dự án yêu cầu 10/12/2026: gọn, dễ nhìn hơn dạng ô).
function fold(key,ico,title,preview,body,can,kind,badge=''){const btn=!can?'':kind==='x'?`data-rs-x="${key}"`:kind==='list'?`data-rs-list="${key}"`:`data-rs-edit="${key}"`;
 return `<details class="rs-fold" data-rs-group="${kind==='list'?'list-'+key:key}"><summary><span class="rs-ico" aria-hidden="true">${ico}</span><span class="rs-sum"><b>${title}${badge}</b><small>${preview}</small></span><span class="rs-chev" aria-hidden="true">›</span></summary><div class="rs-body">${body}${btn?`<div class="rs-actions"><button type="button" class="rs-edit" ${btn}>✎ Sửa</button></div>`:''}</div></details>`;}
function row(label,value,cls='',extra=''){return `<div class="rs-row${cls?' '+cls:''}"><span class="rs-label">${label}</span><span class="rs-val">${value}</span>${extra}</div>`;}
export function ruleSettingsPanel(){return `<section class="card rule-settings" data-page="studio"><div class="rs-head"><h2>⚙️ Cài đặt quy định</h2><p>Số dùng để tính KPI, thưởng, hoa hồng. Sửa và chọn tháng áp dụng; tháng đã chốt lương không đổi.</p></div><div id="rule-settings-body"><p class="hint">Đang tải…</p></div></section>`;}

export function bindRuleSettings({api,toast}){
 const box=document.querySelector('#rule-settings-body');if(!box)return;
 let data=null;const open=new Set();
 async function load(){try{data=await api('rule-settings');render();}catch(e){box.innerHTML=`<p class="error">${esc(e.message)}</p>`;}}
 function tile(i,month,can){const future=i.marks.filter(m=>m.month_from>month),changed=i.value!==i.default;
  return row(esc(i.label),`${fmt(i.value,i.unit)}${changed?`<i class="rs-was" title="Số gốc">gốc ${plain(i.default,i.unit)}</i>`:''}`,changed?'changed':'',future.length?`<span class="rs-row-next">${future.map(m=>`<span class="rs-next">${mm(m.month_from)} → ${plain(m.value,i.unit)}${can&&!m.closed?`<button type="button" class="rs-del" data-rs-del="${i.key}" data-rs-month="${m.month_from}" aria-label="Bỏ mốc ${mm(m.month_from)}">✕</button>`:''}</span>`).join('')}</span>`:'');}
 function render(){
  const {groups,items,month,can_edit,log,lists=[]}=data;
  const nums=Object.entries(groups).map(([g,title])=>{const list=items.filter(i=>i.group===g),changed=list.filter(i=>i.value!==i.default).length,future=list.some(i=>i.marks.some(m=>m.month_from>month));
   const preview=list.slice(0,3).map(i=>`${esc(i.label)} ${plain(i.value,i.unit)}`).join(' · ')+(list.length>3?` · +${list.length-3}`:'');
   return fold(g,ICON[g]||'•',esc(title),preview,`<div class="rs-rows">${list.map(i=>tile(i,month,can_edit)).join('')}</div>`,can_edit,'num',(changed?`<em class="rs-badge">${changed} đã đổi</em>`:'')+(future?'<em class="rs-badge next">có mốc mới</em>':''));}).join('');
  const lsts=lists.map(l=>fold(l.name,'📋',esc(l.title),l.items.filter(x=>!x.hidden).map(x=>esc(x.label)).join(' · '),`<div class="rs-chips pad">${l.items.map(x=>`<span class="rs-chip${x.hidden?' off':''}">${esc(x.label)}</span>`).join('')}</div>`,can_edit,'list')).join('');
  box.innerHTML=`<h3 class="rs-sec">Con số</h3><div class="rs-list-box">${nums}</div><h3 class="rs-sec">Danh mục &amp; người</h3><div class="rs-list-box">${extra(data,can_edit,open)}${lsts}</div>`
   +(log.length?`<details class="rs-log"><summary>🕘 Lịch sử thay đổi · ${log.length}</summary><ul>${log.map(l=>`<li>${l.list?`<span>${esc(l.note)}</span><small>${esc(l.by)} · ${stamp(l.at)}</small>`:`<span><b>${esc(l.label)}</b> từ ${mm(l.month_from)}: ${l.old===null?'—':num(l.old)} → ${l.new===null?'bỏ mốc':`<b>${num(l.new)}</b>`}</span><small>${esc(l.by)} · ${stamp(l.at)}${l.note?' · '+esc(l.note):''}</small>`}</li>`).join('')}</ul></details>`:'');
  for(const d of box.querySelectorAll('[data-rs-group]'))if(open.has(d.dataset.rsGroup))d.open=true;
  for(const d of box.querySelectorAll('[data-rs-group]'))d.ontoggle=()=>{d.open?open.add(d.dataset.rsGroup):open.delete(d.dataset.rsGroup);};
  for(const b of box.querySelectorAll('[data-rs-edit]'))b.onclick=()=>edit(b.dataset.rsEdit);
  for(const b of box.querySelectorAll('[data-rs-list]'))b.onclick=()=>editList(lists.find(l=>l.name===b.dataset.rsList));
  for(const b of box.querySelectorAll('[data-rs-x]'))b.onclick=()=>({packages:editPackages,groups:editGroups,staff:editStaff,self:editSelf})[b.dataset.rsX]();
  for(const b of box.querySelectorAll('[data-rs-staff-del]'))b.onclick=async()=>{if(!confirm(`Bỏ mốc thợ mặc định từ ${dmy(b.dataset.rsStaffDel)}? Lịch trống thợ từ ngày đó gán lại theo mốc trước.`))return;b.disabled=true;try{await api('rule-settings/staff',{remove:true,from:b.dataset.rsStaffDel});toast('Đã bỏ mốc.');await load();}catch(err){toast(err.message);b.disabled=false;}};
  for(const b of box.querySelectorAll('[data-rs-del]'))b.onclick=async e=>{e.preventDefault();const i=items.find(x=>x.key===b.dataset.rsDel);if(!confirm(`Bỏ mốc "${i.label}" từ tháng ${mm(b.dataset.rsMonth)}?`))return;b.disabled=true;try{await api('rule-settings/delete',{key:i.key,month_from:b.dataset.rsMonth});toast('Đã bỏ mốc. Máy khác thấy số mới khi bấm ↻.');await load();}catch(err){toast(err.message);b.disabled=false;}};
 }
 function edit(group){
  const {groups,items,month}=data,list=items.filter(i=>i.group===group);
  const d=document.createElement('dialog');d.className='workflow-dialog finance-dialog rule-settings-dialog';
  const input=i=>i.unit==='giờ'?`<input name="${i.key}" type="time" required>`:i.unit==='bật'?`<select name="${i.key}"><option value="1">Bật</option><option value="0">Tắt</option></select>`:i.unit==='đ'?`<input name="${i.key}" type="text" inputmode="numeric" data-money required autocomplete="off">`:`<input name="${i.key}" type="number" inputmode="numeric" min="${i.min}" max="${i.max}" step="1" required>`;
  d.innerHTML=`<div class="dialog-heading"><h2>${ICON[group]||''} ${esc(groups[group])}</h2><button class="dialog-close" aria-label="Đóng" type="button">×</button></div><form><div class="rs-month"><label>Áp dụng từ tháng<input name="month_from" type="month" required value="${month}"></label><p class="rs-month-hint"></p></div><div class="rs-fields">${list.map(i=>`<label class="rs-field"><span class="rs-name">${esc(i.label)}</span><span class="rs-input">${input(i)}${['giờ','bật'].includes(i.unit)?'':`<em>${esc(i.unit)}</em>`}</span>${i.help?`<small>${esc(i.help)}</small>`:''}</label>`).join('')}</div><label class="rs-note-field">Ghi chú (không bắt buộc)<input name="note" maxlength="500" placeholder="VD: Họp 10/12 chốt tăng chuyên cần"></label><p class="error" role="alert"></p><button class="primary" type="submit">Lưu thay đổi</button></form>`;
  document.body.append(d);const f=d.querySelector('form'),err=d.querySelector('.error');
  const fill=()=>{const m=f.elements.month_from.value||month;for(const i of list){const v=valueAt(i,m);f.elements[i.key].value=i.unit==='đ'?moneyText(v):i.unit==='giờ'?hm(v):String(v);}f.querySelector('.rs-month-hint').textContent=m<month?`Tháng ${mm(m)} đã qua: phiếu lương tháng đó (nếu chưa chốt) tính lại theo số mới.`:m===month?'Áp dụng ngay từ tháng này.':`Tháng này giữ số cũ, từ ${mm(m)} dùng số mới.`;};
  f.elements.month_from.onchange=fill;fill();
  d.querySelector('.dialog-close').onclick=()=>d.close();d.addEventListener('close',()=>d.remove(),{once:true});
  f.onsubmit=async e=>{e.preventDefault();err.textContent='';const m=f.elements.month_from.value;const values={};
   for(const i of list){const raw=f.elements[i.key].value;const v=i.unit==='đ'?moneyValue(raw):i.unit==='giờ'?(/^\d{1,2}:\d{2}/.test(raw)?Number(raw.slice(0,2))*60+Number(raw.slice(3,5)):NaN):Number(raw);if(!Number.isInteger(v)||v<i.min||v>i.max){err.textContent=`${i.label}: nhập số từ ${num(i.min)} đến ${num(i.max)}.`;return;}if(v!==valueAt(i,m))values[i.key]=v;}
   if(!Object.keys(values).length){err.textContent='Chưa có số nào thay đổi.';return;}
   const btn=f.querySelector('[type=submit]');btn.disabled=true;
   try{await api('rule-settings',{month_from:m,values,note:f.elements.note.value.trim()});d.close();open.add(group);toast(`Đã lưu ${Object.keys(values).length} thay đổi, áp dụng từ tháng ${mm(m)}. Máy khác thấy số mới khi bấm ↻.`);await load();}
   catch(error){err.textContent=error.message;btn.disabled=false;}};
  d.showModal();
 }
 load();
 const dialogShell=(title,body,submitText)=>{const d=document.createElement('dialog');d.className='workflow-dialog finance-dialog rule-settings-dialog';d.innerHTML=`<div class="dialog-heading"><h2>${title}</h2><button class="dialog-close" aria-label="Đóng" type="button">×</button></div><form>${body}<label class="rs-note-field">Ghi chú (không bắt buộc)<input name="note" maxlength="500"></label><p class="error" role="alert"></p><button class="primary" type="submit">${submitText}</button></form>`;
  document.body.append(d);d.querySelector('.dialog-close').onclick=()=>d.close();d.addEventListener('close',()=>d.remove(),{once:true});return d;};
 const send=async(d,path,body,group,msg)=>{const f=d.querySelector('form'),err=d.querySelector('.error'),btn=f.querySelector('[type=submit]');btn.disabled=true;err.textContent='';
  try{const x=await api(path,{...body,note:f.elements.note.value.trim()});d.close();open.add(group);toast(typeof msg==='function'?msg(x):msg);await load();}catch(e){err.textContent=e.message;btn.disabled=false;}};
 // Gói chụp: tên, số tiếng, Đang dùng; thêm gói mới theo giá. Giá gói cũ không đổi (Sheet nhận gói theo số giá).
 function editPackages(){
  const mins=[30,60,90,120,150,180,240,300,360,480],sel=(v,dis)=>`<select data-f="minutes" ${dis?'disabled':''}>${mins.map(m=>`<option value="${m}" ${m===v?'selected':''}>${dur(m)}</option>`).join('')}</select>`;
  const row=p=>`<div class="rs-pkg-row" data-key="${esc(p.key||'')}">${p.key?`<span class="rs-pkg-price">${p.price}k</span>`:'<input data-f="price" inputmode="numeric" maxlength="5" placeholder="Giá (k)" aria-label="Giá nghìn đồng">'}<input data-f="name" value="${esc(p.name)}" maxlength="40" placeholder="Tên gói" aria-label="Tên gói">${p.team?'<span class="rs-pkg-team">/ người · giữ 1–4 tiếng</span>':sel(p.minutes||60)}${p.key?'':`<input data-f="units" inputmode="numeric" maxlength="2" value="1" aria-label="Số suất hoa hồng" title="Số suất hoa hồng"><small>suất</small>`}<label class="rs-use"><input type="checkbox" ${p.hidden?'':'checked'}> Đang dùng</label>${p.key?'':'<button type="button" class="rs-row-del" aria-label="Bỏ dòng">✕</button>'}</div>`;
  const d=dialogShell('📦 Gói chụp',`<p class="hint">Giá là số trên ô Gói của Google Sheet nên <b>không đổi giá gói cũ</b>: muốn đổi giá thì thêm gói mới rồi bỏ tick Đang dùng ở gói cũ. Gói ${data.default_minutes/60} tiếng nằm chung ô mặc định ở Thêm lịch (khách tới mới chọn). Số suất hoa hồng sửa ở mục Số suất hoa hồng theo gói. Apps Script nhận số tiếng mới ở lần đồng bộ kế tiếp (cần bản script 09/12/2026).</p><div class="rs-list-rows">${data.packages.map(row).join('')}</div><button type="button" class="secondary rs-list-add">＋ Thêm gói</button>`,'Lưu gói chụp');
  const rows=d.querySelector('.rs-list-rows'),bind=()=>{for(const b of rows.querySelectorAll('.rs-row-del'))b.onclick=()=>b.parentElement.remove();};bind();
  d.querySelector('.rs-list-add').onclick=()=>{rows.insertAdjacentHTML('beforeend',row({key:'',name:'',minutes:60}));bind();rows.lastElementChild.querySelector('input').focus();};
  d.querySelector('form').onsubmit=e=>{e.preventDefault();const err=d.querySelector('.error');
   const packages=[...rows.children].map(x=>{const g=f=>x.querySelector(`[data-f=${f}]`);const o={key:x.dataset.key||null,name:g('name').value.trim(),hidden:!x.querySelector('[type=checkbox]').checked};if(g('minutes'))o.minutes=Number(g('minutes').value);if(!o.key){o.price=Number(g('price').value.replace(/\D/g,''));o.units=Number(g('units').value.replace(/\D/g,'')||0);}return o;}).filter(o=>o.key||o.name||o.price);
   if(packages.some(o=>!o.name)){err.textContent='Mỗi gói cần có tên.';return;}if(packages.some(o=>!o.key&&!o.price)){err.textContent='Gói mới cần nhập giá (nghìn đồng), VD 1999.';return;}
   send(d,'rule-settings/packages',{packages},'packages','Đã lưu gói chụp. Máy khác thấy khi bấm ↻.');};
  d.showModal();
 }
 // Nhóm thưởng: tick khoản được hưởng. Tip chia đều cho người thuộc nhóm có khoản Tips.
 function editGroups(){
  const kinds=Object.entries(data.group_kinds);
  const card=g=>`<fieldset class="rs-group-edit" data-key="${esc(g.key||'')}"><div class="rs-list-row"><input data-f="label" value="${esc(g.label)}" maxlength="40" placeholder="Tên nhóm" aria-label="Tên nhóm"><label class="rs-use"><input type="checkbox" data-f="use" ${g.hidden?'':'checked'} ${g.key==='photo'?'disabled':''}> Đang dùng</label>${g.key?'':'<button type="button" class="rs-row-del" aria-label="Bỏ nhóm">✕</button>'}</div>${g.count?`<small class="hint">${g.count} nhân viên đang thuộc nhóm này</small>`:''}<div class="rs-kinds">${kinds.map(([k,l])=>`<label class="rs-kind"><input type="checkbox" value="${k}" ${g.kinds.includes(k)?'checked':''}><span>${esc(l)}</span></label>`).join('')}</div></fieldset>`;
  const d=dialogShell('👥 Nhóm thưởng',`<p class="hint">Mỗi nhóm tick các khoản được hưởng; chọn nhóm cho từng người trong hồ sơ nhân viên. <b>Tiền khách Tips</b> chia đều cho mọi người thuộc nhóm có tick Tips. Đổi ở đây tính lại phiếu lương các tháng chưa chốt.</p><div class="rs-group-cards">${data.pay_groups.map(card).join('')}</div><button type="button" class="secondary rs-list-add">＋ Thêm nhóm</button>`,'Lưu nhóm thưởng');
  const wrap=d.querySelector('.rs-group-cards'),bind=()=>{for(const b of wrap.querySelectorAll('.rs-row-del'))b.onclick=()=>b.closest('fieldset').remove();};bind();
  d.querySelector('.rs-list-add').onclick=()=>{wrap.insertAdjacentHTML('beforeend',card({key:'',label:'',kinds:['attendance','no_customer','meal','tips'],hidden:false}));bind();wrap.lastElementChild.querySelector('input').focus();};
  d.querySelector('form').onsubmit=e=>{e.preventDefault();const err=d.querySelector('.error');
   const groups=[...wrap.children].map(x=>({key:x.dataset.key||null,label:x.querySelector('[data-f=label]').value.trim(),hidden:!x.querySelector('[data-f=use]').checked,kinds:[...x.querySelectorAll('.rs-kind input:checked')].map(i=>i.value)})).filter(g=>g.key||g.label);
   if(groups.some(g=>!g.label)){err.textContent='Mỗi nhóm cần có tên.';return;}
   send(d,'rule-settings/groups',{groups},'groups','Đã lưu nhóm thưởng. Phiếu lương tháng chưa chốt tính lại theo nhóm mới.');};
  d.showModal();
 }
 // Nhân viên tự ghi thưởng: công tắc chung, bật / tắt từng khoản, từng người, thêm khoản mới.
 function editSelf(){
  const c=data.bonus_self,fixed=['praise','referral','full_day'];
  const card=i=>`<fieldset class="rs-group-edit" data-key="${esc(i.key||'')}"><div class="rs-list-row"><input data-f="label" value="${esc(i.label)}" maxlength="60" placeholder="Tên khoản, VD: Quay TikTok" aria-label="Tên khoản" ${fixed.includes(i.key)?'readonly':''}><label class="rs-use"><input type="checkbox" data-f="use" ${i.hidden?'':'checked'}> Bật</label>${i.key?'':'<button type="button" class="rs-row-del" aria-label="Bỏ khoản">✕</button>'}</div><div class="rs-kinds">${data.staff.map(p=>`<label class="rs-kind"><input type="checkbox" value="${p.id}" ${i.off.includes(p.id)?'':'checked'}><span>${esc(p.name)}</span></label>`).join('')}</div></fieldset>`;
  const d=dialogShell('✍️ Nhân viên tự ghi thưởng',`<label class="rs-kind rs-master"><input type="checkbox" name="on" ${c.on?'checked':''}><span>Cho nhân viên tự ghi thưởng</span></label><p class="hint">Tick người được ghi ở từng khoản. Tắt chỉ chặn ghi mới, dòng đã ghi vẫn tính vào thưởng.</p><div class="rs-group-cards">${c.items.map(card).join('')}</div><button type="button" class="secondary rs-list-add">＋ Thêm khoản</button>`,'Lưu');
  const wrap=d.querySelector('.rs-group-cards'),bind=()=>{for(const b of wrap.querySelectorAll('.rs-row-del'))b.onclick=()=>b.closest('fieldset').remove();};
  d.querySelector('.rs-list-add').onclick=()=>{wrap.insertAdjacentHTML('beforeend',card({key:'',label:'',hidden:false,off:[]}));bind();wrap.lastElementChild.querySelector('input').focus();};
  d.querySelector('form').onsubmit=e=>{e.preventDefault();const items=[...wrap.children].map(x=>({key:x.dataset.key||null,label:x.querySelector('[data-f=label]').value.trim(),hidden:!x.querySelector('[data-f=use]').checked,off:[...x.querySelectorAll('.rs-kind input:not(:checked)')].map(i=>Number(i.value))}));
   if(items.some(i=>!i.label)){d.querySelector('.error').textContent='Mỗi khoản cần có tên.';return;}
   send(d,'rule-settings/bonus-self',{on:d.querySelector('[name=on]').checked,items},'self','Đã lưu. Máy nhân viên thấy khi bấm ↻.');};
  d.showModal();
 }
 // Thợ mặc định cho lịch Sheet để trống cột thợ, từ ngày chụp chọn.
 function editStaff(){
  const people=data.staff,opts=(none,v)=>(none?`<option value="0">— Không có —</option>`:'')+people.map(p=>`<option value="${p.id}" ${p.id===v?'selected':''} ${p.alias?'':'disabled'}>${esc(p.name)}${p.alias?'':' (chưa ghép tên)'}</option>`).join('');
  const today=new Intl.DateTimeFormat('en-CA',{timeZone:'Asia/Ho_Chi_Minh'}).format(Date.now()),cur=data.default_staff.today;// chọn sẵn thợ đang áp dụng hôm nay (Huy - Cường khi chưa có mốc)
  const d=dialogShell('📸 Thợ mặc định',`<p class="hint">Google Sheet không có cột Thợ nên lịch để trống thợ được gán cho 2 người này (dùng cho Lịch của tôi, mốc đi muộn, hoa hồng khách). Lịch có ngày chụp trước ngày bắt đầu giữ thợ cũ.</p><label>Áp dụng cho lịch chụp từ ngày<input name="from" type="date" required value="${today}"></label><label>Thợ chính<select name="main">${opts(false,cur?.main)}</select></label><label>Thợ phụ<select name="support">${opts(true,cur?.support)}</select></label>`,'Lưu thợ mặc định');
  const f=d.querySelector('form');f.onsubmit=e=>{e.preventDefault();send(d,'rule-settings/staff',{from:f.elements.from.value,main:Number(f.elements.main.value),support:Number(f.elements.support.value)},'staff',x=>`Đã lưu thợ mặc định${x.relinked?`, gán lại ${x.relinked} lịch`:''}.`);};
  d.showModal();
 }

 // Sửa danh sách: đổi tên giữ nguyên mã (dữ liệu cũ vẫn khớp); bỏ tick Đang dùng = ẩn (không chọn mới, dữ liệu cũ vẫn hiện tên).
 function editList(l){
  const d=document.createElement('dialog');d.className='workflow-dialog finance-dialog rule-settings-dialog';
  const row=x=>`<div class="rs-list-row" data-key="${esc(x.key||'')}"><input value="${esc(x.label)}" maxlength="60" placeholder="Tên lựa chọn" aria-label="Tên lựa chọn"><label class="rs-use"><input type="checkbox" ${x.hidden?'':'checked'} ${l.locked.includes(x.key)?'disabled':''}> Đang dùng</label>${x.key?'':'<button type="button" class="rs-row-del" aria-label="Bỏ dòng">✕</button>'}</div>`;
  d.innerHTML=`<div class="dialog-heading"><h2>📋 ${esc(l.title)}</h2><button class="dialog-close" aria-label="Đóng" type="button">×</button></div><form><p class="hint">Đổi tên thì dữ liệu cũ đổi tên theo. Bỏ tick <b>Đang dùng</b> để ẩn lựa chọn: không chọn mới được, dữ liệu cũ vẫn giữ.${l.name.startsWith('booking_')?' Lựa chọn mới tự thêm vào dropdown Google Sheet khi ghi lịch đầu tiên (cần Apps Script bản mới).':''}</p><div class="rs-list-rows">${l.items.map(row).join('')}</div><button type="button" class="secondary rs-list-add">＋ Thêm lựa chọn</button><label class="rs-note-field">Ghi chú (không bắt buộc)<input name="note" maxlength="500"></label><p class="error" role="alert"></p><button class="primary" type="submit">Lưu danh sách</button></form>`;
  document.body.append(d);const f=d.querySelector('form'),err=d.querySelector('.error'),rows=d.querySelector('.rs-list-rows');
  const bind=()=>{for(const b of rows.querySelectorAll('.rs-row-del'))b.onclick=()=>b.parentElement.remove();};bind();
  d.querySelector('.rs-list-add').onclick=()=>{rows.insertAdjacentHTML('beforeend',row({key:'',label:'',hidden:false}));bind();rows.lastElementChild.querySelector('input').focus();};
  d.querySelector('.dialog-close').onclick=()=>d.close();d.addEventListener('close',()=>d.remove(),{once:true});
  f.onsubmit=async e=>{e.preventDefault();err.textContent='';
   const items=[...rows.children].map(x=>({key:x.dataset.key||null,label:x.querySelector('input').value.trim(),hidden:!x.querySelector('[type=checkbox]').checked})).filter(x=>x.key||x.label);
   if(items.some(x=>!x.label)){err.textContent='Mỗi lựa chọn cần có tên.';return;}
   const btn=f.querySelector('[type=submit]');btn.disabled=true;
   try{await api('rule-settings/list',{list:l.name,items,note:f.elements.note.value.trim()});d.close();open.add('list-'+l.name);toast('Đã lưu danh sách. Máy khác thấy khi bấm ↻.');await load();}
   catch(error){err.textContent=error.message;btn.disabled=false;}};
  d.showModal();
 }
}
