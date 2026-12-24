// Chấm công ngoại cảnh (chủ dự án yêu cầu 09/12/2026, phương án a): lịch có chữ "ngoại cảnh" thường ở ngoài studio, có khi ngoài giờ ca.
// Nhân viên bấm Chấm vào / Chấm ra ngoại cảnh quanh giờ chụp: chụp mặt + GPS nhưng không xét bán kính studio. Chỉ ghi có mặt để tính
// Ngoại cảnh + hoa hồng khách; không tính công ca, không phải OT. Máy chủ: outdoor_* cuối bookings.php, /me trả outdoor.
// Admin/Quản lý xem danh sách theo tháng (ảnh, bản đồ), xóa lượt chấm nhầm.
import {apiUrl} from './paths.js';
import {captureAttendancePhoto} from './camera.js?v=20261222-chamcong1';
import {readPosition} from './geolocation.js';
const esc=v=>String(v??'').replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
const hm=t=>t?new Intl.DateTimeFormat('vi-VN',{timeZone:'Asia/Ho_Chi_Minh',hour:'2-digit',minute:'2-digit',hourCycle:'h23'}).format(t):'';
const dm=d=>d?d.slice(8,10)+'/'+d.slice(5,7):'';
const km=m=>m===null||m===undefined?'':m>=1000?`${(m/1000).toLocaleString('vi-VN',{maximumFractionDigits:1})} km`:`${m} m`;
const label=b=>`${b.time}${b.customer_name?' · '+esc(b.customer_name):''}${b.package_label?' · '+esc(b.package_label):''}`;

export function outdoorCard(list){
 if(!list?.length)return '';
 return `<section class="card outdoor-card" data-page="attendance"><h2>📍 Chấm công ngoại cảnh</h2><p class="hint">Lịch ngoại cảnh ngoài studio: chấm ở nơi chụp, không cần trong bán kính studio. Chỉ ghi có mặt để tính Ngoại cảnh và hoa hồng khách, <b>không tính công ca</b>.</p>${list.map(b=>`<div class="outdoor-row ${b.state}"><div><strong>${label(b)}</strong><small>${dm(b.day)} · chụp tới ${b.end}${b.state==='open'?` · đã vào ${hm(b.in_time)}`:b.state==='done'?` · ${hm(b.in_time)} → ${hm(b.out_time)}`:''}</small></div>${b.blocked?'<small class="outdoor-note">Đang chấm lịch khác</small>':`<button type="button" class="outdoor-btn ${b.state==='open'?'out':'in'}" data-outdoor="${esc(b.id)}" data-outdoor-type="${b.state==='open'?'out':'in'}">${b.state==='open'?'🏁 Chấm ra ngoại cảnh':b.state==='done'?'↺ Chấm vào lại':'📸 Chấm vào ngoại cảnh'}</button>`}</div>`).join('')}</section>`;
}

export function bindOutdoor(root,{api,toast,refresh}){
 for(const btn of root.querySelectorAll('[data-outdoor]'))btn.onclick=async()=>{
  const out=btn.dataset.outdoorType==='out';btn.disabled=true;const old=btn.textContent;
  try{
   btn.textContent='Đang lấy vị trí…';const pos=readPosition({maxAccuracy:100});pos.catch(()=>{});
   const photo=await captureAttendancePhoto({eyebrow:'NGOẠI CẢNH',title:out?'Chấm ra ngoại cảnh':'Chấm vào ngoại cảnh',use:out?'Dùng ảnh & chấm ra':'Dùng ảnh & chấm vào',note:'Ảnh và vị trí gửi Admin/Quản lý để đối chiếu.'});
   if(!photo){btn.textContent=old;btn.disabled=false;return;}
   btn.textContent='Đang gửi…';let position=await pos;if(Date.now()-position.timestamp>40000){btn.textContent='Đang lấy lại vị trí…';position=await readPosition({maxAccuracy:100});btn.textContent='Đang gửi…';}
   const r=await api('attendance/outdoor',{booking_id:btn.dataset.outdoor,photo,position:{...position,age:Math.max(0,Date.now()-position.timestamp)}});
   toast(r.type==='in'?`Đã chấm vào ngoại cảnh lúc ${hm(r.time)}. Chụp xong nhớ chấm ra.`:`Đã chấm ra ngoại cảnh lúc ${hm(r.time)}.`);await refresh();
  }catch(e){toast(e.message);btn.textContent=old;btn.disabled=false;}
 };
}

// Admin/Quản lý: danh sách lượt chấm ngoại cảnh theo tháng.
export function outdoorAdminPanel(){return `<section class="card outdoor-admin" data-page="attendance"><div class="section-head"><h2>📍 Chấm công ngoại cảnh</h2><input type="month" id="outdoor-month" aria-label="Tháng"></div><p class="hint">Lượt nhân viên chấm ở nơi chụp ngoại cảnh (không xét bán kính studio). Chỉ tính có mặt cho Ngoại cảnh và hoa hồng khách, không tính công ca.</p><div id="outdoor-list"><p class="hint">Đang tải…</p></div></section>`;}
export function bindOutdoorAdmin({api,toast}){
 const box=document.querySelector('#outdoor-list'),month=document.querySelector('#outdoor-month');if(!box)return;
 month.value=new Intl.DateTimeFormat('en-CA',{timeZone:'Asia/Ho_Chi_Minh'}).format(Date.now()).slice(0,7);
 const map=(lat,lng)=>lat!==null&&lat!==undefined?`<a href="https://maps.google.com/?q=${lat},${lng}" target="_blank" rel="noopener">Bản đồ</a>`:'';
 const photo=(id,side)=>`<button type="button" class="text-button" data-outdoor-photo="${id}" data-side="${side}">Ảnh ${side==='in'?'vào':'ra'}</button>`;
 async function load(){box.innerHTML='<p class="hint">Đang tải…</p>';
  try{const d=await api('attendance/outdoor?'+new URLSearchParams({month:month.value}));
   box.innerHTML=d.rows.length?`<div class="outdoor-list">${d.rows.map(r=>`<div class="outdoor-row"><div><strong>${esc(r.name)} · ${dm(r.shoot_day)}</strong><small>Lịch ${r.minutes!==null?String(Math.floor(r.minutes/60)).padStart(2,'0')+':'+String(r.minutes%60).padStart(2,'0'):'(đã xóa)'}${r.customer_name?' · '+esc(r.customer_name):''} · ${hm(Number(r.in_time))} → ${r.out_time?hm(Number(r.out_time)):'<b>chưa chấm ra</b>'}${r.in_distance!==null?' · cách studio '+km(Number(r.in_distance)):''}</small><span class="outdoor-links">${Number(r.has_in)?photo(r.id,'in'):''}${map(r.in_lat,r.in_lng)}${Number(r.has_out)?photo(r.id,'out'):''}${r.out_lat!==null?map(r.out_lat,r.out_lng).replace('Bản đồ','Bản đồ lúc ra'):''}</span></div>${d.can_delete&&!d.closed?`<button type="button" class="rs-del outdoor-del" data-outdoor-del="${r.id}" aria-label="Xóa lượt chấm">🗑</button>`:''}</div>`).join('')}</div>`:'<p class="hint">Tháng này chưa có lượt chấm ngoại cảnh.</p>';
   for(const b of box.querySelectorAll('[data-outdoor-photo]'))b.onclick=()=>{const dlg=document.createElement('dialog');dlg.className='photo-viewer';dlg.innerHTML=`<div class="photo-viewer-heading"><h2>Ảnh chấm ${b.dataset.side==='in'?'vào':'ra'} ngoại cảnh</h2><button type="button" aria-label="Đóng">×</button></div><img alt="Ảnh chấm công ngoại cảnh" src="${apiUrl(`attendance/outdoor/${b.dataset.outdoorPhoto}/photo/${b.dataset.side}`)}">`;document.body.append(dlg);dlg.querySelector('button').onclick=()=>dlg.close();dlg.addEventListener('close',()=>dlg.remove(),{once:true});dlg.showModal();};
   for(const b of box.querySelectorAll('[data-outdoor-del]'))b.onclick=async()=>{const note=prompt('Xóa lượt chấm ngoại cảnh này? Lý do (không bắt buộc):','');if(note===null)return;b.disabled=true;try{await api(`attendance/outdoor/${b.dataset.outdoorDel}/delete`,{note});toast('Đã xóa lượt chấm ngoại cảnh.');load();}catch(e){toast(e.message);b.disabled=false;}};
  }catch(e){box.innerHTML=`<p class="error">${esc(e.message)}</p>`;}}
 month.onchange=load;load();
}
