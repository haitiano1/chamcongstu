// Giao diện Noel (chủ dự án yêu cầu 04/12/2026: dịu mắt, dễ nhìn; có công tắc để hết mùa về giao diện thường).
// Chỉ là lớp trang trí: class "noel" trên <html> + noel.css; không đổi màu báo nghĩa (đỏ lỗi/muộn, xanh xong), nút bấm, thẻ lịch.
// Công tắc: Admin bật/tắt ở Quản lý studio (POST /season, meta theme_noel), /me trả season.noel cho mọi máy.
// Trang đăng nhập chưa có /me nên dùng trạng thái lần trước của máy đó (localStorage).
const KEY='ags-season-noel',THEME={noel:'#1f3d2b',plain:'#293246'};
const vnDay=()=>new Date(Date.now()+7*3600000).toISOString().slice(0,10);
let snowDone=false;
export function applySeason(noel){
 if(typeof noel==='boolean'){try{localStorage.setItem(KEY,noel?'1':'0');}catch{}}
 else{try{noel=localStorage.getItem(KEY)==='1';}catch{noel=false;}}
 document.documentElement.classList.toggle('noel',noel);
 document.querySelector('meta[name="theme-color"]')?.setAttribute('content',noel?THEME.noel:THEME.plain);
 if(!noel){document.querySelector('.noel-snow')?.remove();document.querySelector('.noel-greeting')?.remove();return false;}
 snow();return true;
}
// Tuyết rơi thưa trên thanh đầu trang, một lần mỗi lần mở app, khoảng 12 giây rồi tự gỡ; máy đặt giảm chuyển động thì không chạy.
function snow(){
 if(snowDone||matchMedia('(prefers-reduced-motion: reduce)').matches)return;snowDone=true;
 const box=document.createElement('div');box.className='noel-snow';box.setAttribute('aria-hidden','true');
 box.innerHTML=Array.from({length:14},(_,i)=>`<i style="left:${(i*7.1+Math.random()*5).toFixed(1)}%;animation-delay:${(Math.random()*5).toFixed(2)}s;animation-duration:${(5+Math.random()*3).toFixed(2)}s;font-size:${(8+Math.random()*7).toFixed(0)}px">❄</i>`).join('');
 document.body.append(box);setTimeout(()=>box.remove(),13000);
}
// Lời chào đầu trang Chấm công, ✕ ẩn tới hết hôm nay.
const greetKey=()=>'ags-noel-greet-'+vnDay();
export function noelGreeting(){
 if(!document.documentElement.classList.contains('noel')||document.querySelector('.noel-greeting'))return;
 try{if(localStorage.getItem(greetKey()))return;}catch{}
 const host=document.querySelector('[data-page="attendance"].layout');if(!host)return;
 const first=document.querySelector('.tg-invite[data-page="attendance"]')||host;
 first.insertAdjacentHTML('beforebegin',`<section class="noel-greeting" data-page="attendance" aria-label="Lời chào Giáng sinh"><span class="noel-greeting-tree" aria-hidden="true">🎄</span><div><strong>Giáng sinh an lành</strong><small>Anh Gấu Studio chúc cả nhà một mùa lễ ấm áp, đông khách và nhiều niềm vui.</small></div><button type="button" class="noel-greeting-close" aria-label="Ẩn lời chào hôm nay">×</button></section>`);
 const box=document.querySelector('.noel-greeting');box.hidden=host.hidden;
 box.querySelector('.noel-greeting-close').onclick=()=>{try{localStorage.setItem(greetKey(),'1');}catch{}box.remove();};
}
// Công tắc cho Admin ở Quản lý studio.
export function seasonPanel(on){return `<section class="card season-panel" data-page="studio"><div class="section-head"><div><h2>Giao diện Noel</h2><p>Bật để mọi người thấy giao diện Giáng sinh (thanh đầu trang xanh thông, tuyết rơi nhẹ, lời chào). Hết mùa thì tắt để về giao diện thường. Màu cảnh báo, nút bấm và thẻ lịch giữ nguyên.</p></div></div><label class="season-switch"><input type="checkbox" data-season-noel ${on?'checked':''}><span class="season-switch-track" aria-hidden="true"></span><span data-season-text>${on?'Đang bật':'Đang tắt'}</span></label></section>`;}
export function bindSeason({api,toast}){
 const box=document.querySelector('[data-season-noel]');if(!box)return;
 box.onchange=async()=>{const on=box.checked;box.disabled=true;
  try{await api('season',{noel:on});applySeason(on);if(on)noelGreeting();box.closest('.season-panel').querySelector('[data-season-text]').textContent=on?'Đang bật':'Đang tắt';toast(on?'Đã bật giao diện Noel cho mọi người. Máy khác thấy khi mở lại hoặc bấm ↻.':'Đã tắt giao diện Noel, về giao diện thường. Máy khác thấy khi mở lại hoặc bấm ↻.');}
  catch(error){box.checked=!on;toast(error.message);}finally{box.disabled=false;}};
}
