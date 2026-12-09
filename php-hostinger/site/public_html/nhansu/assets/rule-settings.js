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

const ICON={kpi:'⚠️',pay:'💰',units:'📸',att:'🕘',avail:'📅'};
const hm=m=>`${String(Math.floor(m/60)%24).padStart(2,'0')}:${String(m%60).padStart(2,'0')}`;
// Hiện số gọn: 500.000đ, 20 điểm, ×2, 50%, 28 ngày, 1 suất.
const fmt=(v,unit)=>v===null||v===undefined?'—':unit==='giờ'?hm(v):unit==='bật'?(v?'Bật':'Tắt'):unit==='đ'?`${num(v)}đ`:unit==='lần'?`×${num(v)}`:unit==='%'?`${num(v)}%`:`${num(v)} <small>${esc(unit)}</small>`;
const plain=(v,unit)=>fmt(v,unit).replace(/<\/?small>/g,'');

export function ruleSettingsPanel(){return `<section class="card rule-settings" data-page="studio"><div class="rs-head"><h2>⚙️ Cài đặt quy định</h2><p>Số dùng để tính KPI, thưởng, hoa hồng. Sửa và chọn tháng áp dụng; tháng đã chốt lương không đổi.</p></div><div id="rule-settings-body"><p class="hint">Đang tải…</p></div></section>`;}

export function bindRuleSettings({api,toast}){
 const box=document.querySelector('#rule-settings-body');if(!box)return;
 let data=null;const open=new Set();
 async function load(){try{data=await api('rule-settings');render();}catch(e){box.innerHTML=`<p class="error">${esc(e.message)}</p>`;}}
 function tile(i,month,can){const future=i.marks.filter(m=>m.month_from>month),changed=i.value!==i.default;
  return `<div class="rs-tile${changed?' changed':''}" ${i.help?`title="${esc(i.help)}"`:''}><span class="rs-name">${esc(i.label)}</span><strong class="rs-num">${fmt(i.value,i.unit)}</strong>${changed?`<span class="rs-note">gốc ${plain(i.default,i.unit)}</span>`:''}${future.map(m=>`<span class="rs-next">${mm(m.month_from)} → ${plain(m.value,i.unit)}${can&&!m.closed?`<button type="button" class="rs-del" data-rs-del="${i.key}" data-rs-month="${m.month_from}" aria-label="Bỏ mốc ${mm(m.month_from)}">✕</button>`:''}</span>`).join('')}</div>`;}
 function render(){
  const {groups,items,month,can_edit,log,lists=[]}=data;
  box.innerHTML=`<div class="rs-groups">${Object.entries(groups).map(([g,title])=>{const list=items.filter(i=>i.group===g),changed=list.filter(i=>i.value!==i.default).length,future=list.some(i=>i.marks.some(m=>m.month_from>month));
   return `<details class="rs-group" data-rs-group="${g}" ${open.has(g)?'open':''}><summary><span class="rs-ico" aria-hidden="true">${ICON[g]||'•'}</span><span class="rs-title">${esc(title)}</span><span class="rs-meta">${list.length} mục${changed?` · <b>${changed} đã đổi</b>`:''}${future?' · có mốc mới':''}</span><span class="rs-chev" aria-hidden="true">›</span></summary><div class="rs-grid">${list.map(i=>tile(i,month,can_edit)).join('')}</div>${can_edit?`<button type="button" class="rs-edit" data-rs-edit="${g}">✎ Sửa các số này</button>`:''}</details>`;}).join('')}${lists.length?`<details class="rs-group" data-rs-group="lists" ${open.has('lists')?'open':''}><summary><span class="rs-ico" aria-hidden="true">📋</span><span class="rs-title">Danh sách lựa chọn</span><span class="rs-meta">${lists.length} danh sách</span><span class="rs-chev" aria-hidden="true">›</span></summary><div class="rs-lists">${lists.map(l=>`<div class="rs-list"><div class="rs-list-head"><span class="rs-name">${esc(l.title)}</span>${can_edit?`<button type="button" class="rs-list-edit" data-rs-list="${l.name}">✎ Sửa</button>`:''}</div><div class="rs-chips">${l.items.map(x=>`<span class="rs-chip${x.hidden?' off':''}">${esc(x.label)}</span>`).join('')}</div></div>`).join('')}</div></details>`:''}</div>`
   +(log.length?`<details class="rs-log"><summary>🕘 Lịch sử thay đổi · ${log.length}</summary><ul>${log.map(l=>`<li>${l.list?`<span>${esc(l.note)}</span><small>${esc(l.by)} · ${stamp(l.at)}</small>`:`<span><b>${esc(l.label)}</b> từ ${mm(l.month_from)}: ${l.old===null?'—':num(l.old)} → ${l.new===null?'bỏ mốc':`<b>${num(l.new)}</b>`}</span><small>${esc(l.by)} · ${stamp(l.at)}${l.note?' · '+esc(l.note):''}</small>`}</li>`).join('')}</ul></details>`:'');
  for(const d of box.querySelectorAll('[data-rs-group]'))d.ontoggle=()=>{d.open?open.add(d.dataset.rsGroup):open.delete(d.dataset.rsGroup);};
  for(const b of box.querySelectorAll('[data-rs-edit]'))b.onclick=()=>edit(b.dataset.rsEdit);
  for(const b of box.querySelectorAll('[data-rs-list]'))b.onclick=()=>editList(lists.find(l=>l.name===b.dataset.rsList));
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
   try{await api('rule-settings/list',{list:l.name,items,note:f.elements.note.value.trim()});d.close();open.add('lists');toast('Đã lưu danh sách. Máy khác thấy khi bấm ↻.');await load();}
   catch(error){err.textContent=error.message;btn.disabled=false;}};
  d.showModal();
 }
}
