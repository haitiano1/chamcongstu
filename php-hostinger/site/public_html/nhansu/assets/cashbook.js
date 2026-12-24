// Thu chi (chủ dự án yêu cầu 14/12/2026): Công & lương → Thu chi (#cashbook). Admin / Quản lý xem số tổng của tháng; nhân viên được Admin tick
// quyền Nhập thu chi chỉ nhập cọc, tiền make up từng lịch và các khoản thu khác / chi của mình (không thấy tổng). Máy chủ: cashbook_* cuối people-finance.php.
import {moneyText,moneyValue} from './money-input.js?v=20261103-tien1';
import {apiUrl} from './paths.js';
import {jpegDataBytes,PHOTO_TARGET_BYTES} from './photo-upload.js?v=20261020-photo2';

const esc=v=>String(v??'').replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
const vnd=v=>Number(v||0).toLocaleString('vi-VN')+'đ';
const clock=n=>`${String(Math.floor(n/60)).padStart(2,'0')}:${String(n%60).padStart(2,'0')}`;
const dmy=s=>`${s.slice(8)}/${s.slice(5,7)}`;
const weekday=s=>{const w=new Date(s+'T12:00:00Z').getUTCDay();return w?'T'+(w+1):'CN';};
const monthLabel=m=>`${Number(m.slice(5))}/${m.slice(0,4)}`;
const stepMonth=(m,n)=>{const d=new Date(m+'-15T00:00:00Z');d.setUTCMonth(d.getUTCMonth()+n);return d.toISOString().slice(0,7);};
const todayVN=()=>new Date(Date.now()+7*3600000).toISOString().slice(0,10);
const PAY={cash:'Tiền mặt',transfer:'Chuyển khoản',other:'Khác'};
const hasMakeup=b=>!b.free&&b.makeup_type&&b.makeup_type!=='Ko MK';
// Tên gói in đậm đỏ cho dễ thấy (chủ dự án yêu cầu 18/12/2026, giống thẻ Lịch chụp).
const pkgName=b=>b.package_name?'Gói '+b.package_name:b.package_label?'Gói '+b.package_label:'Chưa chọn gói';
const pkgTag=b=>`<b class="cb-pkg${b.package_label?'':' none'}">${esc(pkgName(b))}${b.recv?.custom?esc(receivedTag(b.recv.amount)):''}</b>`;
// Số tiền thực nhận khác tiền gói (chủ dự án yêu cầu 20/12/2026): nhãn gói ghi thêm "(thực nhận 900)", tính theo nghìn như tên gói.
export const receivedTag=v=>` (thực nhận ${v%1000?vnd(v):v>=1000000?(v/1000).toLocaleString('vi-VN')+'k':v/1000})`;
// Cần xác nhận: lịch đã tới giờ chụp, đã chọn gói, chưa ai xác nhận số tiền.
export const needsReceived=v=>!!v&&v.shot&&v.state==='ok'&&!v.confirmed;
// Mỗi lịch trong ngày một màu, xen kẽ như thẻ Lịch chụp (CARD_COLOURS trong bookings.js).
const COLOURS=[['#2f6fd6','#e8f0fe','#1d3f7a'],['#2e8b57','#e3f5ea','#1f5a39'],['#d9771f','#ffefdc','#7a4210'],['#8352c9','#f1e9fd','#4b2d7a'],['#138a8a','#dff4f4','#0f5252'],['#c9407a','#fde6f0','#7a2148'],['#b8920f','#fcf4d2','#6b550a'],['#4f5fb8','#e9ecfb','#2c356b']];
const colour=i=>{const [a,b,c]=COLOURS[i%COLOURS.length];return `--cb-accent:${a};--cb-bg:${b};--cb-ink:${c}`;};

// Ảnh hóa đơn: thu về JPEG cạnh dài tối đa 1280px, dưới ~180 KB (như ảnh Hỗ trợ). Đọc bằng FileReader vì CSP không cho blob:.
async function fileToJpeg(file){if(file.size>25*1024*1024)throw new Error('Ảnh quá lớn (trên 25 MB). Hãy chọn ảnh khác.');
 const url=await new Promise((ok,no)=>{const r=new FileReader();r.onload=()=>ok(r.result);r.onerror=()=>no(new Error('Không đọc được ảnh này.'));r.readAsDataURL(file);});
 const img=await new Promise((ok,no)=>{const i=new Image();i.onload=()=>ok(i);i.onerror=()=>no(new Error('Không đọc được ảnh này. Hãy chọn ảnh JPG/PNG khác.'));i.src=url;});
 const w=img.naturalWidth,h=img.naturalHeight;if(Math.min(w,h)<120)throw new Error('Ảnh quá nhỏ, hãy chọn ảnh rõ hơn.');
 let edge=Math.min(1280,Math.max(w,h));
 while(edge>=320){const s=edge/Math.max(w,h),c=document.createElement('canvas');c.width=Math.round(w*s);c.height=Math.round(h*s);if(Math.min(c.width,c.height)<120)break;
  const ctx=c.getContext('2d');ctx.fillStyle='#fff';ctx.fillRect(0,0,c.width,c.height);ctx.drawImage(img,0,0,c.width,c.height);
  for(const q of [.82,.7,.55,.4]){const v=c.toDataURL('image/jpeg',q);if(jpegDataBytes(v)<=PHOTO_TARGET_BYTES)return v;}
  edge=Math.floor(edge*.8);}
 throw new Error('Ảnh quá lớn, chưa nén được. Hãy chọn ảnh khác.');
}

export function cashbookPage(user,access){if(!access?.enter)return '';const view=!!access.view;const m=todayVN().slice(0,7);
 return `<section class="finance-page cashbook-page" data-page="cashbook" hidden><div class="finance-heading"><div><span class="eyebrow">ANH GẤU STUDIO · THU CHI</span><h1>${view?'Thu chi của studio':'Nhập thu chi'}</h1><p>${view?'Tiền khách theo lịch chụp (gói, phụ thu, make up, Tip), khoản thu khác và khoản chi trong tháng. Tổng thu tính cả tiền chưa nhận.':'Nhập tiền cọc, tiền make up của từng lịch và các khoản thu / chi bạn đã làm. Số tổng chỉ Admin và Quản lý xem.'}</p></div><button class="primary" id="cb-new" type="button">＋ Ghi thu / chi</button></div>
<div class="card advance-filter cb-filter"><div class="advance-month"><button type="button" class="advance-month-step" data-cb-step="-1" aria-label="Tháng trước">‹</button><div class="advance-month-pick"><strong id="cb-month-label">Tháng ${monthLabel(m)}</strong><span aria-hidden="true">▾</span><input id="cb-month" type="month" aria-label="Chọn tháng" value="${m}"></div><button type="button" class="advance-month-step" data-cb-step="1" aria-label="Tháng sau">›</button></div>${view?'<button type="button" class="secondary" id="cb-export">⬇ Xuất CSV</button>':''}</div>
<div id="cb-body"><p class="hint">Đang tải…</p></div></section>`;}

export function bindCashbook({api,user,toast,access}){
 const page=document.querySelector('[data-page="cashbook"]');if(!page)return;const view=!!access.view;
 const monthInput=page.querySelector('#cb-month'),body=page.querySelector('#cb-body');let data=null,loading=0;
 async function load(){const month=monthInput.value||todayVN().slice(0,7);page.querySelector('#cb-month-label').textContent='Tháng '+monthLabel(month);const n=++loading;
  try{const d=await api('cashbook?month='+month);if(n!==loading)return;data=d;render();}catch(e){if(n===loading)body.innerHTML=`<p class="form-message">${esc(e.message)}</p>`;}}
 // Trang đang mở sẵn lúc tải app (link #cashbook) thì showPage đã chạy trước khi gắn sự kiện: tải luôn.
 page.addEventListener('refresh',load);monthInput.onchange=load;if(!page.hidden)load();
 for(const b of page.querySelectorAll('[data-cb-step]'))b.onclick=()=>{monthInput.value=stepMonth(monthInput.value||todayVN().slice(0,7),Number(b.dataset.cbStep));load();};
 page.querySelector('#cb-new').onclick=()=>entryDialog(null);
 const exp=page.querySelector('#cb-export');if(exp)exp.onclick=exportCsv;

 // Nhóm lịch + khoản nhập tay theo ngày, mới nhất trước.
 function byDay(){const days=new Map();const get=d=>{if(!days.has(d))days.set(d,{day:d,bookings:[],entries:[]});return days.get(d);};
  for(const b of data.bookings)get(b.day).bookings.push(b);for(const e of data.entries)get(e.day).entries.push(e);
  return [...days.values()].sort((a,b)=>a.day<b.day?1:-1);}
 const catLabel=e=>esc(e.category_label||e.category);
 const entryRow=e=>`<li class="cb-entry cb-${e.kind}"><div><b>${e.kind==='in'?'Thu':'Chi'} · ${catLabel(e)}</b><span>${esc(e.title)}</span><small>${PAY[e.method]||e.method}${e.note?' · '+esc(e.note):''}${view&&e.by_name?' · '+esc(e.by_name):''}${e.has_photo?` · <a href="${apiUrl('cashbook/entry/'+e.id+'/photo')}" target="_blank" rel="noopener">📷 Ảnh</a>`:''}</small></div><strong>${e.kind==='in'?'+':'−'}${vnd(e.amount)}</strong><span class="cb-actions"><button type="button" class="text-button" data-cb-edit="${e.id}" aria-label="Sửa">✎</button><button type="button" class="text-button" data-cb-del="${e.id}" aria-label="Xóa">🗑</button></span></li>`;
 const depText=b=>b.deposit?`Cọc ${vnd(b.deposit)}${b.deposit_source==='default'?' (mặc định)':b.deposit_sheet?' (Sheet)':''}`:b.deposit_source==='web'?'Không cọc':b.deposit_source==='team'?'Cọc tính ở lịch đầu nhóm':'<span class="cb-warn">Chưa nhập cọc</span>';
 // Cọc là một phần tiền lịch, không cộng thêm (chủ dự án 14/12/2026: gói 399k cọc 100k thì thu thêm 299k). Tip ghi riêng vào khoản Tip.
 const freeLine=b=>`<small class="cb-calc"><b>🔁 Chụp lại · 0đ</b> · ${esc(b.free.reason)} · ghi bởi ${esc(b.free.name)}</small>`;
 const calcLine=(b,mk)=>{if(b.free)return freeLine(b);const service=b.package+b.surcharge,parts=[b.team_people!=null?`Team ${b.team_people} người ${vnd(b.package)}${b.team_custom?` (đã sửa tiền${b.recv?.note?' · '+esc(b.recv.note):''})`:''}`:b.no_package?'<span class="cb-warn">Chưa chọn gói</span>':b.recv?.custom?`Thực nhận ${vnd(b.package)} (theo gói ${vnd(b.recv.auto)}${b.recv.note?' · '+esc(b.recv.note):''})`:`Gói ${vnd(b.package)}`];
  if(b.surcharge)parts.push(`Phụ thu ${vnd(b.surcharge)}`);
  const more=Math.max(0,service-b.deposit),how=b.payment?PAY[b.payment]:b.shot?'<span class="cb-warn">chưa thu</span>':'chưa chụp';
  return `<small class="cb-calc">${parts.join(' + ')}${parts.length>1?` = <b>${vnd(service)}</b>`:''}</small><small class="cb-calc">${b.deposit?`− ${depText(b)} → `:`${depText(b)} → `}<b>Thu thêm ${vnd(more)}</b> · ${how}${b.tip?` · Tip ${vnd(b.tip)} ghi riêng`:''}${needsReceived(b.recv)?' · <span class="cb-warn">chưa xác nhận thực nhận</span>':''}</small>${b.makeup||mk?`<small class="cb-mkline">💄 ${b.makeup?`Make up ${vnd(b.makeup)}`:'<span class="cb-warn">chưa nhập tiền make up</span>'} · khách trả thợ, không tính vào thu</small>`:''}`;};
 const bookingLine=(b,i=0)=>{const mk=hasMakeup(b),miss=b.shot&&mk&&!b.makeup;
  return `<li class="cb-booking${miss?' missing':''}" style="${colour(i)}"><div><b class="cb-who"><span class="cb-time">${clock(b.minutes)}</span> ${esc(b.customer_name||'Khách')}</b><small>${pkgTag(b)}${b.team_people!=null?` · ${b.team_people} người`:''} · ${esc(b.makeup_type||'Ko MK')}${view?` · ${b.free?'không thu tiền':b.payment?PAY[b.payment]:(b.shot?'<span class="cb-warn">chưa ghi thanh toán</span>':'chưa chụp')}`:''}</small>
${view?calcLine(b,mk):b.free?freeLine(b):`<small class="cb-money">${depText(b)} · ${b.makeup?`Make up ${vnd(b.makeup)}`:(mk?'<span class="cb-warn">chưa nhập tiền make up</span>':'Không make up')}${needsReceived(b.recv)?' · <span class="cb-warn">chưa xác nhận thực nhận</span>':b.recv?.shot&&b.recv.confirmed?` · Thực nhận ${vnd(b.recv.amount)}${b.recv.note?` (${esc(b.recv.note)})`:''}`:''}</small>`}</div>${view?`<span class="cb-amount"><strong>${vnd(b.total-b.tip)}</strong>${b.tip?`<small>+ Tip ${vnd(b.tip)}</small>`:''}</span>`:''}<span class="cb-actions">${b.free?'':`<button type="button" class="text-button" data-cb-money="${b.id}">✎ Tiền</button>`}</span></li>`;};
 const dayNums=g=>({bIn:g.bookings.filter(b=>b.shot).reduce((n,b)=>n+b.total,0)+g.entries.filter(e=>e.kind==='in').reduce((n,e)=>n+e.amount,0),out:g.entries.filter(e=>e.kind==='out').reduce((n,e)=>n+e.amount,0),
  missing:g.bookings.filter(b=>b.shot&&hasMakeup(b)&&!b.makeup).length,cash:g.bookings.filter(b=>b.shot&&b.payment==='cash').reduce((n,b)=>n+b.total-b.deposit,0),counted:view?data.counted?.[g.day]:undefined});
 function dayBlock(g,open){const {bIn,out,missing,cash,counted}=dayNums(g);
  return `<details class="cb-day${g.day===data.today?' today':''}"${open?' open':''}><summary><span class="cb-day-date"><b>${weekday(g.day)} ${dmy(g.day)}</b>${g.day===data.today?' <i class="cb-today">Hôm nay</i>':''}</span><span class="cb-day-meta">${g.bookings.length?g.bookings.length+' lịch':''}${g.entries.length?(g.bookings.length?' · ':'')+g.entries.length+' khoản':''}${missing?` · <span class="cb-warn">${missing} chưa nhập MK</span>`:''}</span>${view?`<span class="cb-day-sum"><em class="cb-in">+${vnd(bIn)}</em>${out?` <em class="cb-out">−${vnd(out)}</em>`:''}</span>`:''}</summary>
${g.bookings.length?`<ul class="cb-list">${g.bookings.map((b,i)=>bookingLine(b,i)).join('')}</ul>`:''}${g.entries.length?`<ul class="cb-list">${g.entries.map(entryRow).join('')}</ul>`:''}${view&&(cash||counted!==undefined)?`<p class="hint cb-cash-check">Tiền mặt theo lịch: <b>${vnd(cash)}</b>${counted!==undefined?` · Đếm cuối ngày: <b>${vnd(counted)}</b>`:''}</p>`:''}</details>`;}

 // Thống kê make up tháng: tiền MK theo loại, lịch chưa nhập tiền, trừ khoản chi Trả thợ make up.
 const mkCard=m=>{if(!m||(!m.count&&!m.paid_out&&!m.upcoming))return '';const row=(label,v,cls='')=>`<li class="${cls}"><span>${label}</span><b>${v}</b></li>`;
  return `<section class="card cb-mk"><h2>💄 Make up tháng · ${vnd(m.total)}</h2><p class="hint">${m.count} lịch đã chụp có make up (theo cột Makeup trên Sheet)${m.upcoming?`, ${m.upcoming} lịch sắp tới`:''}. Khách trả thẳng thợ make up nên <b>không tính vào Tổng thu</b>; số ở đây để cuối tháng đối chiếu. Nhập ở ✎ Tiền từng lịch.</p>
<ul class="cb-lines">${m.by_type.map(t=>row(`${esc(t.type)} · ${t.count} lịch${t.missing?` <span class="cb-warn">(${t.missing} chưa nhập tiền)</span>`:''}`,vnd(t.amount))).join('')}${row('Tổng tiền make up thu',vnd(m.total),'total')}${m.paid_out?row('Khoản chi Trả thợ make up đã ghi',vnd(m.paid_out)):''}</ul>
${m.missing?`<p class="hint cb-warn">⚠ ${m.missing} lịch có make up chưa nhập tiền, chưa tính vào tổng:</p>${mkMissingList()}`:''}</section>`;};
 // Liệt kê lịch có make up đã chụp mà chưa nhập tiền (chủ dự án hỏi 16/12/2026 "check ở đâu"), bấm ✎ Nhập là mở popup nhập luôn.
 const mkMissing=()=>data.bookings.filter(b=>b.shot&&hasMakeup(b)&&!b.makeup).sort((a,b)=>a.day.localeCompare(b.day)||a.minutes-b.minutes);
 const mkMissingList=()=>`<ul class="cb-lines cb-mk-missing">${mkMissing().map(b=>`<li><span>${weekday(b.day)} ${dmy(b.day)} · ${clock(b.minutes)} ${esc(b.customer_name||'Khách')} · ${esc(b.makeup_type)}</span><button type="button" class="text-button" data-cb-money="${b.id}">✎ Nhập</button></li>`).join('')}</ul>`;
 // Thống kê gói chụp tháng (chủ dự án yêu cầu 18/12/2026): mỗi gói bao nhiêu lịch, đã chụp / sắp tới, tiền gói của lịch đã chụp.
 function pkgCard(){const by=new Map(),order=data.package_order||[];
  for(const b of data.bookings){const k=b.package_key||(b.package_label?'?'+b.package_label:'');if(!by.has(k))by.set(k,{key:k,name:pkgName(b),count:0,shot:0,upcoming:0,people:0,team:b.team_people!=null,amount:0});
   const r=by.get(k);r.count++;b.shot?(r.shot++,r.amount+=b.package):r.upcoming++;if(b.team_people!=null)r.people+=b.team_people;}
  if(!by.size)return '';const rank=k=>{const i=order.indexOf(k);return k===''?9999:i<0?999:i;};
  const rows=[...by.values()].sort((a,b)=>rank(a.key)-rank(b.key)||b.count-a.count),max=Math.max(...rows.map(r=>r.count)),all=data.bookings.length;
  const tot=rows.reduce((t,r)=>({shot:t.shot+r.shot,upcoming:t.upcoming+r.upcoming,amount:t.amount+r.amount}),{shot:0,upcoming:0,amount:0});
  return `<section class="card cb-pkgs"><h2>📸 Gói chụp tháng ${monthLabel(data.month)}</h2><p class="hint">Đếm mọi lịch đang hoạt động trong tháng (không tính lịch hủy). Tiền gói chỉ tính lịch đã chụp${tot.upcoming?`; ${tot.upcoming} lịch sắp tới chưa tính`:''}.</p>
<div class="cb-pkg-wrap"><table class="cb-pkg-table"><thead><tr><th>Gói</th><th>Số lịch</th><th class="cb-col-split">Đã chụp</th><th class="cb-col-split">Sắp tới</th><th>Tiền gói</th></tr></thead><tbody>${rows.map(r=>`<tr><td><b class="cb-pkg${r.key===''?' none':''}">${esc(r.name)}</b>${r.team?`<small> · ${r.people} người</small>`:''}<span class="cb-bar" style="${pkgStyle(r.key)}"><i style="width:${Math.max(4,Math.round(r.count/max*100))}%"></i></span></td><td><b class="cb-count">${r.count}</b><small> · ${Math.round(r.count/all*100)}%</small><small class="cb-split-m">${r.shot} đã chụp${r.upcoming?` · ${r.upcoming} sắp tới`:''}</small></td><td class="cb-col-split">${r.shot}</td><td class="cb-col-split">${r.upcoming||'—'}</td><td class="cb-money-cell">${r.key===''?'<span class="cb-warn">chưa có gói</span>':vnd(r.amount)}</td></tr>`).join('')}</tbody>
<tfoot><tr><td>Tổng</td><td><b class="cb-count">${all}</b><small class="cb-split-m">${tot.shot} đã chụp${tot.upcoming?` · ${tot.upcoming} sắp tới`:''}</small></td><td class="cb-col-split">${tot.shot}</td><td class="cb-col-split">${tot.upcoming||'—'}</td><td class="cb-money-cell">${vnd(tot.amount)}</td></tr></tfoot></table></div></section>`;}
 // Theo ngày trên máy tính: lịch tháng T2–CN (chủ dự án yêu cầu 18/12/2026), mỗi ô chỉ thống kê ngày đó bao nhiêu gói nào + tổng tiền ngày
 // (chủ dự án chê bản liệt kê từng lịch dài dòng); bấm ô mở chi tiết ngày để nhập cọc / MK, sửa khoản thu chi. Điện thoại giữ khay thu gọn từng ngày.
 // Mỗi gói một màu nhạt cố định cả tháng (chủ dự án chọn hướng A 18/12/2026: nhãn màu nhỏ cho đỡ rối), theo thứ tự gói ở Cài đặt quy định.
 const PKG_COLOURS=[['#1d4f9c','#e3edfc'],['#1f6b43','#e0f3e7'],['#6b3fb0','#efe7fb'],['#a1306a','#fbe4ef'],['#a4520f','#fdebd8'],['#0f6464','#dcf2f2'],['#7a5c06','#f8efcf'],['#3b4aa0','#e6e9fa']];
 const pkgStyle=k=>{if(!k||k[0]==='?')return '--pk:#6b7280;--pkb:#f1f3f6';const i=(data.package_order||[]).indexOf(k),[a,b]=PKG_COLOURS[(i<0?7:i)%PKG_COLOURS.length];return `--pk:${a};--pkb:${b}`;};
 const dayPkgs=g=>{const by=new Map(),order=data.package_order||[];for(const b of g.bookings){const k=b.package_key||(b.package_label?'?'+b.package_label:'');if(!by.has(k))by.set(k,{key:k,name:(b.package_name||b.package_label||'Chưa chọn gói'),n:0,people:0,team:b.team_people!=null});const r=by.get(k);r.n++;if(r.team)r.people+=b.team_people;}
  const rank=k=>{const i=order.indexOf(k);return k===''?9999:i<0?999:i;};return [...by.values()].sort((a,b)=>rank(a.key)-rank(b.key));};
 function calendar(days){const map=new Map(days.map(g=>[g.day,g])),first=data.month+'-01',d0=new Date(first+'T12:00:00Z'),lead=(d0.getUTCDay()+6)%7;
  const last=new Date(Date.UTC(d0.getUTCFullYear(),d0.getUTCMonth()+1,0)).getUTCDate(),cells=[];
  for(let i=0;i<lead;i++)cells.push('<div class="cb-cal-day outside"></div>');
  for(let n=1;n<=last;n++){const day=data.month+'-'+String(n).padStart(2,'0'),g=map.get(day);
   if(!g){cells.push(`<div class="cb-cal-day${day===data.today?' today':''}"><div class="cb-cal-head"><b>${n}</b></div></div>`);continue;}
   const {bIn,out,missing}=dayNums(g),future=day>data.today,expect=g.bookings.reduce((t,b)=>t+b.total,0)+g.entries.filter(e=>e.kind==='in').reduce((t,e)=>t+e.amount,0);
   cells.push(`<button type="button" class="cb-cal-day has${day===data.today?' today':''}${future?' future':''}" data-cb-day="${day}" title="${g.bookings.length} lịch · bấm để xem chi tiết"><span class="cb-cal-head"><b>${n}</b><em class="cb-cal-amt${future?'':' done'}">${vnd(future?expect:bIn)}</em></span>${g.bookings.length?`<span class="cb-cal-pkgs">${dayPkgs(g).map(r=>`<span class="cb-tag${r.key===''?' none':''}" style="${pkgStyle(r.key)}">${esc(r.key===''?'Chưa chọn':r.name)}<b>${r.n}</b>${r.team?`<small>${r.people} người</small>`:''}</span>`).join('')}</span>`:''}${out||missing?`<span class="cb-cal-foot">${out?`<span class="cb-out">Chi −${vnd(out)}</span>`:''}${missing?`<span class="cb-warn">💄 ${missing} chưa nhập</span>`:''}</span>`:''}</button>`);}
  while(cells.length%7)cells.push('<div class="cb-cal-day outside"></div>');
  return `<div class="cb-cal">${['T2','T3','T4','T5','T6','T7','CN'].map(w=>`<div class="cb-cal-wd">${w}</div>`).join('')}${cells.join('')}</div>`;}
 function render(){const days=byDay();
  if(!view){const mine=data.entries,missing=data.bookings.filter(b=>b.shot&&hasMakeup(b)&&!b.makeup).length;
   const bookingDays=days.filter(g=>g.bookings.length);
   body.innerHTML=`${missing?`<div class="card cb-alert">💄 Còn <b>${missing} lịch</b> có make up đã chụp mà chưa nhập tiền make up trong tháng này:${mkMissingList()}</div>`:''}
<section class="card"><h2>Cọc · tiền make up theo lịch</h2><p class="hint">Bấm ✎ Tiền ở từng lịch để nhập. Lịch sắp tới cũng nhập cọc được.</p>${bookingDays.length?bookingDays.map(g=>dayBlock({...g,entries:[]},g.day===data.today)).join(''):'<p>Tháng này chưa có lịch.</p>'}</section>
<section class="card"><h2>Khoản bạn đã ghi</h2>${mine.length?`<ul class="cb-list">${[...mine].reverse().map(e=>entryRow(e).replace('<div>',`<div><small>${weekday(e.day)} ${dmy(e.day)}</small>`)).join('')}</ul>`:'<p class="hint">Chưa ghi khoản nào trong tháng. Bấm ＋ Ghi thu / chi.</p>'}</section>`;
   bindRows();return;}
  const s=data.summary,k=s.kinds,r=s.received,sal=s.salary,outAll=s.out.total+sal.total;
  const line=(label,v,cls='')=>`<li class="${cls}"><span>${label}</span><b>${vnd(v)}</b></li>`;
  body.innerHTML=`<div class="finance-metrics cb-metrics"><div class="card"><span>Tổng thu</span><strong>${vnd(s.in)}</strong><small>${s.shot} lịch đã chụp${k.other_in?' + thu khác':''}</small></div><div class="card"><span>Đã nhận</span><strong>${vnd(s.received_total)}</strong><small>TM ${vnd(r.cash)} · CK ${vnd(r.transfer)}</small></div><div class="card${s.unpaid?' cb-due':''}"><span>Chưa thu</span><strong>${vnd(s.unpaid)}</strong><small>${s.unpaid_rows.length} lịch chưa ghi thanh toán</small></div><div class="card"><span>Tổng chi</span><strong>${vnd(outAll)}</strong><small>Gồm lương ${vnd(sal.total)}</small></div><div class="card cb-net ${s.net<0?'neg':''}"><span>Còn lại</span><strong>${vnd(s.net)}</strong><small>Tổng thu − Tổng chi</small></div></div>
<div class="cb-grid"><section class="card"><h2>Tiền thu</h2><div class="cb-cols"><div><h3>Theo khoản</h3><ul class="cb-lines">${line('Gói chụp',k.package)}${line('Phụ thu',k.surcharge)}${line('Tip',k.tip)}${line('Thu khác',k.other_in)}${line('Tổng thu',s.in,'total')}</ul></div><div><h3>Theo cách nhận</h3><ul class="cb-lines">${line('Tiền mặt',r.cash)}${line('Chuyển khoản',r.transfer)}${r.other?line('Khác',r.other):''}${line('Cọc (đã nhận trước)',r.deposit)}${line('Chưa thu',s.unpaid,s.unpaid?'warn':'')}${line('Tổng thu',s.in,'total')}</ul></div></div>
<p class="hint">Cọc là một phần tiền lịch, không cộng thêm: gói 399.000 khách cọc 100.000 thì thu thêm 299.000, Tổng thu vẫn là 399.000. Tiền mặt / Chuyển khoản là phần thu thêm sau cọc. Khách cho Tip thì nằm ở dòng Tip.</p>${s.no_package?`<p class="hint cb-warn">⚠ ${s.no_package} lịch đã chụp chưa chọn gói, chưa tính tiền gói.</p>`:''}${s.upcoming.count?`<p class="hint">Lịch sắp tới trong tháng: <b>${s.upcoming.count} lịch</b>, dự kiến ${vnd(s.upcoming.expected)}${s.upcoming.deposit?`, đã cọc ${vnd(s.upcoming.deposit)}`:''} (chưa tính vào Tổng thu).</p>`:''}</section>
<section class="card"><h2>Tiền chi</h2><ul class="cb-lines">${s.out.by_category.map(c=>line(esc(c.label),c.amount)).join('')}${line(`Lương nhân viên (${sal.closed?'đã chốt':'tạm tính'}${sal.advance?', gồm ứng '+vnd(sal.advance):''})`,sal.total)}${line('Tổng chi',outAll,'total')}</ul>${sal.error?`<p class="hint cb-warn">${esc(sal.error)}</p>`:''}<p class="hint">Chi nhập tay: Tiền mặt ${vnd(s.out.cash)} · Chuyển khoản ${vnd(s.out.transfer)}. Lương lấy từ Bảng lương tháng này.</p></section></div>
${pkgCard()}${mkCard(s.makeup)}${s.unpaid_rows.length?`<section class="card"><h2>Chưa thu · ${vnd(s.unpaid)}</h2><p class="hint">Lịch đã chụp mà chưa ghi khách trả Tiền mặt hay Chuyển khoản; số tiền là phần còn thu sau cọc. Ghi ở Lịch chụp → mở lịch → Ghi thanh toán.</p><ul class="cb-lines">${s.unpaid_rows.map(u=>`<li><span>${weekday(u.day)} ${dmy(u.day)} · ${clock(u.minutes)} ${esc(u.customer_name||'Khách')}${u.no_package?' <span class="cb-warn">(chưa chọn gói)</span>':''}</span><b>${vnd(u.amount)}</b></li>`).join('')}</ul></section>`:''}
<section class="card cb-days"><div class="cb-days-head"><h2>Theo ngày</h2>${days.length?'<button type="button" class="text-button cb-fold-all" data-cb-fold>Mở tất cả</button>':''}</div><p class="hint cb-only-cal">Mỗi ô là một ngày: nhãn màu là gói và số lịch, số góc phải là tiền thu của ngày (xám: dự kiến, ngày chưa tới). Bấm vào ngày để xem chi tiết, nhập cọc / tiền make up.</p><p class="hint cb-only-list">Bấm từng ngày để mở xem lịch và khoản thu / chi; ✎ Tiền để nhập cọc, tiền make up.</p>${days.length?`${calendar(days)}<div class="cb-days-list">${days.map(g=>dayBlock(g,g.day===data.today)).join('')}</div>`:'<p>Tháng này chưa có lịch hay khoản thu chi.</p>'}</section>`;
  bindRows();}
 function dayDialog(day){const g=byDay().find(x=>x.day===day);if(!g)return;const d=document.createElement('dialog');d.className='workflow-dialog finance-dialog cb-dialog cb-day-dialog';
  d.innerHTML=`<div class="dialog-heading"><h2>${weekday(day)} ${dmy(day)}</h2><button type="button" class="dialog-close" aria-label="Đóng">×</button></div>${dayBlock(g,true)}`;
  document.body.append(d);d.querySelector('.dialog-close').onclick=()=>d.close();d.addEventListener('close',()=>d.remove(),{once:true});
  for(const b of d.querySelectorAll('[data-cb-money]'))b.onclick=()=>{d.close();moneyDialog(data.bookings.find(x=>x.id===b.dataset.cbMoney));};
  for(const b of d.querySelectorAll('[data-cb-edit]'))b.onclick=()=>{d.close();entryDialog(data.entries.find(x=>x.id===b.dataset.cbEdit));};
  for(const b of d.querySelectorAll('[data-cb-del]'))b.onclick=()=>{d.close();removeEntry(data.entries.find(x=>x.id===b.dataset.cbDel));};d.showModal();}
 function bindRows(){for(const b of body.querySelectorAll('[data-cb-day]'))b.onclick=()=>dayDialog(b.dataset.cbDay);const fold=body.querySelector('[data-cb-fold]');if(fold){const list=[...body.querySelectorAll('.cb-days-list>.cb-day')];const sync=()=>{fold.textContent=list.every(x=>x.open)?'Thu gọn tất cả':'Mở tất cả';};sync();list.forEach(x=>x.addEventListener('toggle',sync));fold.onclick=()=>{const open=!list.every(x=>x.open);list.forEach(x=>x.open=open);sync();};}for(const b of body.querySelectorAll('[data-cb-money]'))b.onclick=()=>moneyDialog(data.bookings.find(x=>x.id===b.dataset.cbMoney));
  for(const b of body.querySelectorAll('[data-cb-edit]'))b.onclick=()=>entryDialog(data.entries.find(x=>x.id===b.dataset.cbEdit));
  for(const b of body.querySelectorAll('[data-cb-del]'))b.onclick=()=>removeEntry(data.entries.find(x=>x.id===b.dataset.cbDel));}

 function moneyDialog(b){if(!b)return;openMoneyDialog({api,toast,booking:b,onSaved:load});}
 function entryDialog(e){const d=document.createElement('dialog');d.className='workflow-dialog finance-dialog cb-dialog';const kind=e?.kind||'out';
  const opts=k=>{const all=data.lists[k]||{},active=data.lists[k+'_active']||Object.keys(all);return Object.entries(all).filter(([c])=>active.includes(c)||c===e?.category).map(([c,l])=>`<option value="${esc(c)}" ${c===e?.category?'selected':''}>${esc(l)}</option>`).join('');};
  d.innerHTML=`<div class="dialog-heading"><h2>${e?'✎ Sửa khoản thu / chi':'＋ Ghi thu / chi'}</h2><button type="button" class="dialog-close" aria-label="Đóng">×</button></div><form>
<div class="booking-choice" role="radiogroup" aria-label="Loại"><div>${[['out','Chi'],['in','Thu khác']].map(([v,l])=>`<label class="booking-chip plain"><input type="radio" name="kind" value="${v}" ${v===kind?'checked':''}><span>${l}</span></label>`).join('')}</div></div>
<label>Ngày<input name="day" type="date" required max="${data.today}" value="${e?.day||data.today}"></label>
<label>Danh mục<select name="category" required></select></label>
<label>Nội dung<input name="title" required minlength="2" maxlength="200" value="${esc(e?.title||'')}" placeholder="VD: Mua bóng đèn, trả thợ make up chị A…"></label>
<label>Số tiền<input name="amount" type="text" inputmode="numeric" data-money required value="${e?moneyText(e.amount):''}" placeholder="VD: 150.000"></label>
<div class="booking-choice" role="radiogroup" aria-label="Trả bằng"><span>Trả / nhận bằng</span><div>${Object.entries(data.methods).map(([v,l])=>`<label class="booking-chip plain"><input type="radio" name="method" value="${v}" ${v===(e?.method||'cash')?'checked':''}><span>${l}</span></label>`).join('')}</div></div>
<label>Ghi chú (không bắt buộc)<textarea name="note" rows="2" maxlength="500">${esc(e?.note||'')}</textarea></label>
<label>Ảnh hóa đơn (không bắt buộc)<input name="photo" type="file" accept="image/*"></label>${e?.has_photo?`<p class="hint">Đã có ảnh · <a href="${apiUrl('cashbook/entry/'+e.id+'/photo')}" target="_blank" rel="noopener">📷 Xem</a> · <label class="cb-inline"><input type="checkbox" name="drop_photo"> Bỏ ảnh</label></p>`:''}
<p class="form-message" role="status"></p><div class="dialog-actions"><button type="button" class="secondary" data-cancel>Hủy</button><button type="submit" class="primary">${e?'Lưu':'Ghi'}</button></div></form>`;
  document.body.append(d);const f=d.querySelector('form'),cat=f.elements.category,msg=f.querySelector('.form-message');
  const fill=()=>{const k=f.elements.kind.value==='in'?'in':'out';cat.innerHTML=opts(k);};fill();f.onchange=ev=>{if(ev.target.name==='kind')fill();};
  d.querySelector('.dialog-close').onclick=d.querySelector('[data-cancel]').onclick=()=>d.close();d.addEventListener('close',()=>d.remove(),{once:true});d.showModal();
  f.onsubmit=async ev=>{ev.preventDefault();const btn=f.querySelector('[type=submit]');msg.textContent='';const amount=moneyValue(f.elements.amount.value);if(!amount){msg.textContent='Nhập số tiền.';return;}btn.disabled=true;
   try{const file=f.elements.photo.files[0];const payload={kind:f.elements.kind.value,day:f.elements.day.value,category:cat.value,title:f.elements.title.value.trim(),amount,method:f.elements.method.value,note:f.elements.note.value.trim()};
    if(file)payload.photo=await fileToJpeg(file);else if(f.elements.drop_photo?.checked)payload.photo='';if(e){payload.id=e.id;payload.version=e.version;}
    await api('cashbook/entry',payload);d.close();toast(e?'Đã lưu khoản thu / chi.':'Đã ghi khoản '+(payload.kind==='in'?'thu':'chi')+' '+vnd(amount)+'.');
    if(payload.day.slice(0,7)!==monthInput.value)monthInput.value=payload.day.slice(0,7);load();}catch(err){msg.textContent=err.message;btn.disabled=false;}};}
 function removeEntry(e){if(!e)return;const d=document.createElement('dialog');d.className='workflow-dialog finance-dialog cb-dialog';
  d.innerHTML=`<div class="dialog-heading"><h2>🗑 Xóa khoản ${e.kind==='in'?'thu':'chi'} này?</h2><button type="button" class="dialog-close" aria-label="Đóng">×</button></div><form><p><strong>${esc(e.title)}</strong> · ${dmy(e.day)} · ${vnd(e.amount)}</p><label>Lý do (không bắt buộc)<input name="note" maxlength="300"></label><p class="form-message" role="status"></p><div class="dialog-actions"><button type="button" class="secondary" data-cancel>Không xóa</button><button type="submit" class="danger-button">Xóa</button></div></form>`;
  document.body.append(d);const f=d.querySelector('form');d.querySelector('.dialog-close').onclick=d.querySelector('[data-cancel]').onclick=()=>d.close();d.addEventListener('close',()=>d.remove(),{once:true});d.showModal();
  f.onsubmit=async ev=>{ev.preventDefault();const btn=f.querySelector('[type=submit]');btn.disabled=true;try{await api('cashbook/entry/delete',{id:e.id,version:e.version,note:f.elements.note.value.trim()});d.close();toast('Đã xóa khoản này.');load();}catch(err){f.querySelector('.form-message').textContent=err.message;btn.disabled=false;}};}
 function exportCsv(){if(!data?.view)return;const cell=v=>'"'+String(v??'').replace(/^[=+@\-]/,"'$&").replaceAll('"','""')+'"';
  const rows=[['Ngày','Giờ','Loại','Danh mục / Gói','Nội dung / Khách','Gói','Phụ thu','Make up (khách trả thợ, không tính)','Tip','Cọc','Số tiền','Trả bằng','Trạng thái','Ghi chú','Người ghi']];
  for(const b of data.bookings)rows.push([b.day,clock(b.minutes),'Lịch chụp',b.package_label||'Chưa chọn gói',b.customer_name,b.package,b.surcharge,b.makeup,b.tip,b.deposit,b.total,b.payment?PAY[b.payment]:'',b.shot?(b.payment?'Đã nhận':'Chưa thu'):'Sắp tới',b.recv?.custom?`Thực nhận ${vnd(b.recv.amount)}, theo gói ${vnd(b.recv.list)}${b.recv.note?': '+b.recv.note:''}`:'','']);
  for(const e of data.entries)rows.push([e.day,'',e.kind==='in'?'Thu khác':'Chi',e.category_label,e.title,'','','','','',e.kind==='in'?e.amount:-e.amount,PAY[e.method]||e.method,'',e.note,e.by_name]);
  const s=data.summary;rows.push([],['Tổng thu','','','','','','','','','',s.in],['Đã nhận','','','','','','','','','',s.received_total],['Chưa thu','','','','','','','','','',s.unpaid],['Chi nhập tay','','','','','','','','','',-s.out.total],['Lương nhân viên','','','','','','','','','',-s.salary.total],['Còn lại','','','','','','','','','',s.net]);
  const blob=new Blob(['﻿'+rows.map(r=>r.map(cell).join(',')).join('\r\n')],{type:'text/csv;charset=utf-8'});const a=document.createElement('a');a.href=URL.createObjectURL(blob);a.download=`thu-chi-${data.month}.csv`;document.body.append(a);a.click();a.remove();setTimeout(()=>URL.revokeObjectURL(a.href),1000);}
}

// Popup nhập cọc / tiền make up của một lịch; dùng ở trang Thu chi và popup Lịch chụp (bookings.js).
// Mức tiền make up hay dùng (chủ dự án yêu cầu 16/12/2026): bấm nhanh, vẫn gõ được số khác.
const MK_QUICK=[100000,249000,299000,349000,399000];
const packageName=b=>b.package_name||b.package_label||'';
export function openMoneyDialog({api,toast,booking:b,onSaved}){const d=document.createElement('dialog');d.className='workflow-dialog finance-dialog cb-dialog';
 const deposit=b.deposit??b.money?.deposit??0,makeup=b.makeup_vnd??(typeof b.makeup==='number'?b.makeup:b.money?.makeup)??0,sheet=b.deposit_sheet??b.money?.deposit_sheet;
 const mkType=b.makeup_type||(typeof b.makeup==='string'?b.makeup:'');
 // Cọc nhập linh hoạt từng lịch (chủ dự án yêu cầu 16/12/2026, bỏ cọc mặc định 100k): bấm nhanh Không cọc / 100k / 200k… hoặc nhập số bất kỳ.
 // Lịch cũ (đến 16/12/2026) vẫn đang tính cọc mặc định 100k: điền sẵn, ghi "(mặc định)", không sửa thì không gửi. Để trống ô = chưa nhập cọc.
 const src=b.deposit_source??b.money?.deposit_source??(sheet?'sheet':''),depValue=src==='web'?moneyText(deposit)||'0':deposit?moneyText(deposit):'';
 const depHint={none:'Chưa nhập cọc. Bấm số có sẵn hoặc nhập số khách đã cọc; khách không cọc bấm Không cọc.',default:'Lịch cũ đang tính cọc mặc định 100.000đ. Khách cọc khác thì sửa số.',sheet:'Số cọc đang lấy từ cột Cọc trên Sheet. Nhập ở đây thì web dùng số này.',web:'Đã nhập trên web. Xóa trống ô thì về chưa nhập cọc.',team:'Nhóm Team cùng giờ: cọc tính ở lịch đầu của nhóm. Nhóm cọc thêm thì nhập ở đây.'}[src]||'';
 const depBlock=`<label>Tiền cọc khách đã chuyển${b.deposit_due?' <b class="cb-warn">(bắt buộc)</b>':''}${src==='default'?' <b class="cb-default">(mặc định)</b>':src==='sheet'?' (theo Sheet)':''}<input name="deposit" type="text" inputmode="numeric" data-money value="${depValue}" placeholder="VD: 200.000"></label><div class="cb-dep-quick">${[[0,'Không cọc'],[100000,'100k'],[200000,'200k'],[300000,'300k'],[500000,'500k']].map(([v,l])=>`<button type="button" class="secondary" data-dep="${v}">${l}</button>`).join('')}</div>${depHint?`<p class="hint">${depHint}</p>`:''}`;
 // Có make up hay không lấy từ cột Makeup trên Sheet (chủ dự án 14/12/2026): Ko MK thì không có ô tiền make up; số cũ còn sót thì vẫn hiện để xóa.
 const noMk=mkType==='Ko MK',mkInput=noMk&&!makeup?'<p class="cb-nomk">Không make up (theo cột Makeup trên Sheet). Khách có làm make up thì vào Sửa lịch chọn Make up trước.</p>':`<label>Tiền make up khách trả${mkType&&!noMk?` (${esc(mkType)})`:''}<input name="makeup" type="text" inputmode="numeric" data-money value="${makeup?moneyText(makeup):''}" placeholder="VD: 249.000"></label><div class="cb-dep-quick">${MK_QUICK.map(v=>`<button type="button" class="secondary" data-mk="${v}">${v/1000}k</button>`).join('')}</div>${noMk?'<p class="hint cb-warn">Sheet ghi khách không make up. Xóa số này nếu nhập nhầm.</p>':''}`;
 // Số tiền thực nhận (chủ dự án yêu cầu 20/12/2026): bắt buộc xác nhận đúng số theo gói, hoặc nhập số thực nhận. Đã sửa ở popup lịch thì điền sẵn số đó.
 const v=b.recv||b.money?.recv,canRecv=!!v&&v.shot&&v.state==='ok',name=v?.people!=null?`Team ${v.people} người`:`Ca ${packageName(b)}`;
 const recvBlock=!v||v.state==='team'?'':!v.shot?'<p class="hint cb-recv-note">Số tiền thực nhận: chụp xong mở lại để xác nhận.</p>':v.state==='none'?'<p class="hint cb-warn cb-recv-note">⚠ Chưa chọn gói khách chụp nên chưa xác nhận được số tiền thực nhận. Chọn gói ở Lịch chụp trước.</p>':`<fieldset class="cb-recv"><legend>Số tiền thực nhận <b>(bắt buộc)</b></legend><p>${esc(name)}: số tiền ca này <strong>${vnd(v.list)}</strong> có đúng không?${v.surcharge?`<small>Gói ${vnd(v.auto)} + phụ thu ${vnd(v.surcharge)}</small>`:''}</p>
<div class="cb-recv-pick"><label class="booking-chip plain"><input type="radio" name="recv" value="ok" ${v.confirmed&&!v.custom?'checked':''}><span>Đúng ${vnd(v.list)}</span></label><label class="booking-chip plain"><input type="radio" name="recv" value="other" ${v.custom?'checked':''}><span>Sai, nhập số khác</span></label></div>
<label class="cb-recv-other"${v.custom?'':' hidden'}>Số tiền thực nhận<input name="received" type="text" inputmode="numeric" data-money value="${v.custom?moneyText(v.amount)||'0':''}" placeholder="VD: 900.000"><small class="hint">Tổng khách trả cho ca này, đã gồm cọc${v.surcharge?' và phụ thu':''}. Không gồm Tip và tiền make up.</small></label>
<label class="cb-recv-other"${v.custom?'':' hidden'}>Lý do<input name="recv_note" type="text" maxlength="300" autocomplete="off" value="${esc(v.note||'')}" placeholder="Khách chọn 2 gói Pre"></label></fieldset>`;
 d.innerHTML=`<div class="dialog-heading"><h2>💰 Cọc · make up · thực nhận</h2><button type="button" class="dialog-close" aria-label="Đóng">×</button></div><form><p><strong>${dmy(b.day||b.shoot_day)} · ${clock(b.minutes)} ${esc(b.customer_name||'Khách')}</strong><br><small class="hint">${esc(b.package_label?'Gói '+b.package_label:'Chưa chọn gói')} · ${esc(mkType||'Ko MK')}</small></p>
${depBlock}
${mkInput}
<p class="hint">Chỉ lưu trên web (không ghi Sheet).${noMk&&!makeup?'':' Tiền make up khách trả thẳng thợ, không tính vào Tổng thu; chỉ để thống kê make up cuối tháng.'}</p>
${recvBlock}
<p class="form-message" role="status"></p><div class="dialog-actions"><button type="button" class="secondary" data-cancel>Hủy</button><button type="submit" class="primary">Lưu</button></div></form>`;
 document.body.append(d);const f=d.querySelector('form'),msg=f.querySelector('.form-message');f.querySelectorAll('[data-dep]').forEach(x=>x.onclick=()=>{f.elements.deposit.value=moneyText(x.dataset.dep)||'0';f.elements.deposit.focus();});f.querySelectorAll('[data-mk]').forEach(x=>x.onclick=()=>{f.elements.makeup.value=moneyText(x.dataset.mk);f.elements.makeup.focus();});d.querySelector('.dialog-close').onclick=d.querySelector('[data-cancel]').onclick=()=>d.close();d.addEventListener('close',()=>d.remove(),{once:true});
 const others=f.querySelectorAll('.cb-recv-other');f.querySelectorAll('[name=recv]').forEach(x=>x.onchange=()=>{const on=f.elements.recv.value==='other';others.forEach(o=>o.hidden=!on);msg.textContent='';if(on)f.elements.received.focus();});d.showModal();
 f.onsubmit=async e=>{e.preventDefault();const btn=f.querySelector('[type=submit]');msg.textContent='';
  if(b.deposit_due&&f.elements.deposit.value.trim()===''){msg.textContent='Chọn tiền cọc. Khách không cọc thì bấm Không cọc.';toast(msg.textContent);f.elements.deposit.scrollIntoView({block:'center'});return;}
  let got=null,why='';if(canRecv){const pick=f.elements.recv.value;if(!pick){msg.textContent=`Xác nhận số tiền thực nhận: ${vnd(v.list)} đúng hay nhập số khác.`;f.querySelector('.cb-recv').scrollIntoView({block:'center'});return;}
   if(pick==='other'&&f.elements.received.value.trim()===''){msg.textContent='Nhập số tiền thực nhận.';f.elements.received.focus();return;}got=pick==='ok'?v.list:moneyValue(f.elements.received.value);
   if(got!==v.list){why=f.elements.recv_note.value.trim();if(why.length<2){msg.textContent='Ghi lý do số tiền khác tiền gói.';f.elements.recv_note.focus();return;}}}
  btn.disabled=true;
  const raw=f.elements.deposit.value.trim(),dep=raw===''?null:moneyValue(raw)||0,payload={id:b.id};
  // Cọc mặc định (lịch cũ) / theo Sheet không sửa thì không gửi, để Sheet đổi thì lịch vẫn theo; chưa nhập cọc mà bấm Không cọc thì gửi 0.
  if(src==='web'||(dep!==null&&(dep!==deposit||!['default','sheet'].includes(src))))payload.deposit=dep;if(f.elements.makeup)payload.makeup=moneyValue(f.elements.makeup.value)||null;
  if(got!==null&&!(v.confirmed&&got===v.amount&&why===(v.note||''))){payload.received=got;payload.expected=v.list;payload.note=why;}
  if(!('deposit' in payload)&&!('received' in payload)&&(!('makeup' in payload)||payload.makeup===(makeup||null))){d.close();toast('Không có gì thay đổi.');return;}
  try{const x=await api('cashbook/booking',payload);d.close();toast(x.changed?(got!==null&&'received' in payload?`Đã lưu. Thực nhận ${vnd(got)}.`:'Đã lưu cọc / tiền make up.'):'Không có gì thay đổi.');onSaved?.();}catch(err){msg.textContent=err.message;btn.disabled=false;}};}
