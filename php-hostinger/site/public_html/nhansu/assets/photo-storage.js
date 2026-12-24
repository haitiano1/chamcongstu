// Dung lượng ảnh chấm công theo tháng, xóa ảnh cả tháng (chủ dự án yêu cầu 24/12/2026). Chỉ Admin, trong Quản lý studio; chỉ tải khi mở khay.
const esc=s=>String(s??'').replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
const mm=m=>`${Number(m.slice(5))}/${m.slice(0,4)}`,num=n=>new Intl.NumberFormat('vi-VN').format(n);
const size=b=>b>=1e9?`${(b/1e9).toFixed(2).replace('.',',')} GB`:b>=1e6?`${(b/1e6).toFixed(1).replace('.',',')} MB`:`${Math.max(1,Math.round(b/1000))} KB`;
const when=t=>new Intl.DateTimeFormat('vi-VN',{timeZone:'Asia/Ho_Chi_Minh',day:'2-digit',month:'2-digit',year:'numeric'}).format(t);
export function photoStoragePanel(){return `<details class="admin-fold photo-storage"><summary><span class="admin-fold-ico" aria-hidden="true">🖼️</span><span><b>Dung lượng ảnh chấm công</b><small data-ps-sum>Xem từng tháng, xóa ảnh tháng cũ</small></span><span class="admin-fold-chev" aria-hidden="true">›</span></summary><div class="ps-body" role="status"><p class="hint">Đang tải…</p></div></details>`;}
export function bindPhotoStorage({api,toast,choiceDialog}){
 const panel=document.querySelector('.photo-storage');if(!panel)return;const body=panel.querySelector('.ps-body');
 async function load(){try{render(await api('attendance-photos/storage'));}catch(e){body.innerHTML=`<p class="error">${esc(e.message)}</p><button type="button" class="secondary" data-ps-retry>Thử lại</button>`;body.querySelector('[data-ps-retry]').onclick=load;}}
 function render(d){const count=d.months.reduce((t,m)=>t+m.count,0),bytes=d.months.reduce((t,m)=>t+m.bytes,0);
  panel.querySelector('[data-ps-sum]').textContent=count?`${num(count)} ảnh · ${size(bytes)}`:'Không còn ảnh nào';
  body.innerHTML=`<p class="hint">Xóa ảnh không ảnh hưởng giờ công, vị trí, lương thưởng.</p>${d.months.length?`<ul class="ps-list">${d.months.map(m=>`<li><div><b>Tháng ${mm(m.month)}</b><small>${num(m.count)} ảnh${m.closed||m.month>=d.current?'':' · chưa chốt lương'}</small></div><strong>${size(m.bytes)}</strong>${m.month<d.current?`<button type="button" class="secondary ps-del" data-ps-del="${m.month}">Xóa ảnh</button>`:'<span class="ps-now">Tháng này</span>'}</li>`).join('')}</ul>`:'<p class="hint">Chưa có ảnh chấm công nào đang lưu.</p>'}${d.purges.length?`<details class="ps-log"><summary>Đã xóa ${d.purges.length} lần</summary><ul>${d.purges.map(p=>`<li>Tháng ${mm(p.month)}: ${num(p.count)} ảnh, ${size(p.bytes)} · ${esc(p.by)} · ${when(p.at)}</li>`).join('')}</ul></details>`:''}`;
  for(const b of body.querySelectorAll('[data-ps-del]'))b.onclick=async()=>{const m=d.months.find(x=>x.month===b.dataset.psDel);
   if(!await choiceDialog(`<div class="ot-warning-symbol">!</div><h2>Xóa ảnh tháng ${mm(m.month)}?</h2><p>Xóa ${num(m.count)} ảnh chấm công (${size(m.bytes)}). <strong>Xóa rồi không lấy lại được.</strong></p>${m.closed?'':'<p class="ot-penalty-warning">Tháng này chưa chốt lương. Nên chốt xong rồi hãy xóa, phòng khi cần đối chiếu.</p>'}<p>Giờ vào, giờ ra, vị trí và lương thưởng vẫn giữ nguyên.</p>`,'Giữ lại','Xóa ảnh'))return;
   for(const x of body.querySelectorAll('[data-ps-del]'))x.disabled=true;b.textContent='Đang xóa…';
   try{const r=await api('attendance-photos/purge',{month:m.month});toast(`Đã xóa ${num(r.count)} ảnh tháng ${mm(m.month)}, trống thêm ${size(r.bytes)}.`);}catch(e){toast(e.message);}await load();};}
 panel.addEventListener('toggle',()=>{if(panel.open)load();});
}
