// Chấm công không thành công (22/12/2026): chủ dự án báo nhân viên hay không chấm được mà không rõ vì sao.
// Máy chủ ghi mọi lượt POST /attendance, /attendance/outdoor bị từ chối; app ghi thêm lỗi camera / GPS / mạng (không tới được máy chủ).
// Admin/Quản lý xem ở trang Chấm công, khay thu gọn mặc định đóng.
const esc=v=>String(v??'').replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
const SHIFT={day_first:'Ca 1',day_second:'Ca 2',full_day:'Cả ngày',ot:'OT'};
const TYPE={in:'Vào',out:'Ra'};
const STAGE={server:'Máy chủ chặn',camera:'Camera',gps:'GPS / vị trí',network:'Mạng',client:'Trên điện thoại'};
const fmt=new Intl.DateTimeFormat('vi-VN',{timeZone:'Asia/Ho_Chi_Minh',hour:'2-digit',minute:'2-digit',day:'2-digit',month:'2-digit',hour12:false});
export function failuresPanel(){return `<section class="card attendance-failures" data-page="attendance"><details id="att-fail-fold"><summary><h2 style="display:inline">⚠ Chấm công không thành công</h2> <span class="hint" id="att-fail-count">7 ngày gần nhất</span></summary><p class="hint">Mỗi lần nhân viên bấm chấm công mà không được: giờ, ca, lý do máy chủ hoặc điện thoại báo. Dùng để biết vì sao nhân viên báo không chấm được (sai vị trí, GPS yếu, quá hạn, còn việc phải xong…).</p><div id="att-fail-list"><p class="hint">Đang tải…</p></div></details></section>`;}
export function bindFailures({api}){
 const box=document.querySelector('#att-fail-list'),count=document.querySelector('#att-fail-count');if(!box)return;
 api('attendance/failures?days=7').then(({rows})=>{
  if(!box.isConnected)return;count.textContent=rows.length?`${rows.length} lượt · 7 ngày gần nhất`:'Không có lượt nào · 7 ngày gần nhất';
  if(!rows.length){box.innerHTML='<p class="hint">7 ngày qua không có lượt chấm công nào bị lỗi.</p>';return;}
  const byUser={};for(const r of rows)byUser[r.name]=(byUser[r.name]||0)+1;
  box.innerHTML=`<p class="hint">${Object.entries(byUser).map(([n,c])=>`<strong>${esc(n)}</strong> ${c} lượt`).join(' · ')}</p><ul class="att-fail-items" style="list-style:none;padding:0;margin:0">${rows.map(r=>`<li style="padding:8px 0;border-top:1px solid #eef0f3"><div><strong>${esc(r.name)}</strong> · ${esc(fmt.format(r.at))}${r.shift?` · ${esc(SHIFT[r.shift]||r.shift)}`:''}${r.type?` ${esc(TYPE[r.type]||r.type)}`:''}${r.route==='/attendance/outdoor'?' · ngoại cảnh':''} <small class="hint">${esc(STAGE[r.stage]||r.stage)}</small></div><div style="color:#b42318">${esc(r.message)}</div></li>`).join('')}</ul>`;
 }).catch(e=>{if(box.isConnected)box.innerHTML=`<p class="hint">${esc(e.message)}</p>`;});
}
