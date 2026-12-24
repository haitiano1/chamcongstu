// Tip chia cho ai (chủ dự án yêu cầu 24/12/2026): chọn ngay trong popup lịch / Sửa lịch khi nhập Tip. Cùng dữ liệu với mục Tiền khách Tips ở Bảng lương.
import {moneyLabel,keepLabel} from './money-input.js?v=20261103-tien1';
const esc=v=>String(v??'').replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
const vnd=n=>new Intl.NumberFormat('vi-VN').format(n)+'đ';
// Số tiền từ chữ người dùng gõ (100000, 100.000, 100k; dưới 1.000 là nghìn đồng), giống máy chủ.
const amountOf=s=>{const n=Number(String(s).replace(/\D/g,''))||0;return n&&(n<1000||/k\s*$/i.test(String(s)))?n*1000:n;};
const last=n=>n.trim().split(/\s+/).pop();
const short=(staff,p)=>staff.filter(x=>last(x.name)===last(p.name)).length>1?p.name:last(p.name);
// Mặc định "Tất cả (Huy, Cường, Tín)"; sai thì bấm tên để chọn lại, chọn đủ mọi người hoặc bỏ hết thì về Tất cả (chủ dự án yêu cầu 24/12/2026).
export function tipChips(staff,users,off=false){const all=staff.every(p=>users.includes(p.id)),chip=(on,attr,text)=>`<button type="button" class="${on?'on':''}" aria-pressed="${on}" ${attr}${off?' disabled':''}>${esc(text)}</button>`;
 return chip(all,'data-tip-all',`Tất cả (${staff.map(p=>short(staff,p)).join(', ')})`)+staff.map(p=>chip(!all&&users.includes(p.id),`data-tip-user="${p.id}"`,short(staff,p))).join('');}
export function tipToggle(staff,users,id){const ids=staff.map(p=>p.id),all=ids.every(i=>users.includes(i));if(id===null)return ids;const next=all?[id]:users.includes(id)?users.filter(i=>i!==id):[...users,id];return next.length?ids.filter(i=>next.includes(i)):ids;}
export function tipPick(r,staff){const t=r.tip_split;if(!t||!staff?.length)return '';
 const miss=t.present?staff.filter(p=>!t.present.includes(p.id)).map(p=>short(staff,p)):[];
 return `<div class="tip-split tip-pick" role="group" aria-label="Tip chia cho" hidden><span>Chia cho</span><div data-tip-chips>${tipChips(staff,t.users,t.closed)}</div><small data-tip-sum></small>${miss.length?`<small class="tip-miss">Lúc chụp không chấm công: ${esc(miss.join(', '))}</small>`:''}${t.closed?'<small>Tháng đã chốt lương, không sửa người chia.</small>':''}</div>`;}
// Trả về hàm đọc người đang chọn; undefined = không có phần chọn hoặc chưa nhập Tip (không gửi lên).
export function bindTipPick(root,input,r,staff,onChange){const box=root.querySelector('.tip-pick');if(!box)return ()=>undefined;
 let users=r.tip_split.users;const chips=box.querySelector('[data-tip-chips]'),sum=box.querySelector('[data-tip-sum]');
 const draw=()=>{const v=amountOf(input.value),n=users.length;box.hidden=!v;sum.textContent=`Chia ${n} · mỗi người ${vnd(Math.round(v/n))}`;};
 chips.onclick=e=>{const b=e.target.closest('button');if(!b||b.disabled)return;users=tipToggle(staff,users,b.dataset.tipUser?Number(b.dataset.tipUser):null);chips.innerHTML=tipChips(staff,users);draw();onChange?.();};
 input.addEventListener('input',()=>{draw();onChange?.();});draw();
 return ()=>box.hidden||r.tip_split.closed?undefined:users;}
// Khung Tip trong popup lịch: chỉ hiện khi đã tới giờ chụp và người xem sửa được lịch.
export function tipSection(r,staff){if(!r.edit||!r.tip_shot)return '';
 return `<form class="booking-tip"><label><b>💝 Tip khách cho</b><input name="tip" inputmode="numeric" maxlength="50" autocomplete="off" data-money="label" value="${esc(moneyLabel(r.edit.tip))}" placeholder="VD 50.000 · không có thì để trống"></label>${tipPick(r,staff)}<button type="submit" class="booking-shot-save" disabled>Lưu Tip</button></form>`;}
export function bindTip(d,r,staff,{api,toast,onSaved}){const f=d.querySelector('.booking-tip');if(!f)return;const save=f.querySelector('[type=submit]'),input=f.elements.tip;let users=()=>undefined;
 const was=[...(r.tip_split?.users||[])].sort().join(),dirty=()=>{const u=users();return keepLabel(input.value,r.edit.tip)!==(r.edit.tip||'')||u!==undefined&&[...u].sort().join()!==was;},check=()=>{save.disabled=!dirty();};
 users=bindTipPick(f,input,r,staff,check);input.addEventListener('input',check);
 f.onsubmit=async e=>{e.preventDefault();if(!dirty())return;save.disabled=true;const u=users();
  try{const x=await api('bookings/tip',{id:r.id,tip:keepLabel(input.value,r.edit.tip),...(u?{users:u}:{})});d.close();toast(x.changed.includes('tip')&&!x.sheet_connected?'Đã lưu Tip trên web. Google Sheet chưa kết nối nên chưa ghi xuống Sheet.':'Đã lưu Tip. Phiếu lương tính lại ngay.');onSaved();}catch(error){toast(error.message);save.disabled=false;}};}
