import {loadRules,ruleLogDialog,RULES} from './rule-picker.js?v=20261224-log1';
// Đăng ký ca theo tuần: tick ca chắc chắn đi làm, tối thiểu 10 ca (lấy từ máy chủ) rồi chốt; bỏ ca đã chốt là nghỉ gấp.
const esc=v=>String(v??'').replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
const stamp=v=>v?new Intl.DateTimeFormat('vi-VN',{timeZone:'Asia/Ho_Chi_Minh',dateStyle:'short',timeStyle:'short'}).format(v):'—';
const WEEKDAY=['Thứ 2','Thứ 3','Thứ 4','Thứ 5','Thứ 6','Thứ 7','Chủ nhật'];
const SHIFT={day_first:{name:'Ca 1',time:'9h–14h',start:9},day_second:{name:'Ca 2',time:'14h–19h',start:14}};
const dm=day=>day.slice(8,10)+'/'+day.slice(5,7);
const addDays=(day,n)=>new Date(Date.parse(day+'T00:00:00Z')+n*86400000).toISOString().slice(0,10);
const shiftStart=(day,shift)=>Date.parse(day+'T00:00:00+07:00')+SHIFT[shift].start*3600000;
// Thứ 7, Chủ nhật bắt buộc đi làm (chủ dự án yêu cầu 06/11/2026): máy chủ gửi forced_days, cả 2 ca tự tính, không bỏ được.
const WEEKEND_RULE=`<div class="avail-warning" role="note"><strong>Không được off Thứ 7, Chủ nhật</strong><ul><li>Cuối tuần đông khách, studio cần đủ nhân viên.</li><li>Đông khách là cơ hội để bạn nhận lương cao hơn, có thêm thưởng Full khách ngày.</li><li>Nếu hay nghỉ ngày đông khách, studio sẽ xem xét lại các ca bạn chấm công đủ ngày mà không có khách.</li></ul></div>`;
// Có ca ngoại cảnh thì không được nghỉ ngày đó (24/12/2026).
const OUTDOOR_RULE=`<div class="avail-warning" role="note"><strong>Ngày có ca ngoại cảnh: không được nghỉ</strong><ul><li>Cả 2 ca tự tính là đã đăng ký, không bỏ ca và không nghỉ gấp được.</li><li>Ca ngoại cảnh hủy hoặc dời ngày thì ngày này trở lại bình thường, Telegram sẽ báo.</li></ul></div>`;
const URGENT_WARNING=`<div class="avail-warning" role="alert"><strong>Bạn chắc chứ? Nghỉ ca làm gấp sẽ bị:</strong><ul><li>Phạt cảnh cáo 100 (tái phạm bị kỉ luật 300)</li><li>Mất lương cứng cố định ca đó</li><li>Mất hoa hồng khách</li><li>Giảm ngày tính thưởng chuyên cần</li></ul></div>`;

// Cả team thấy ai đăng ký / ai nghỉ từng ca để khỏi nghỉ trùng (chủ dự án yêu cầu 25/12/2026); có người nghỉ hoặc có ca ngoại cảnh thì ô đỏ rực.
const LEGEND='<p class="avail-legend"><span class="avail-tag">Tên</span> đã đăng ký <span class="avail-tag draft">Tên</span> chọn, chưa chốt <span class="avail-legend-red">Ô đỏ</span> có người nghỉ hoặc có ngoại cảnh</p>';

function dialog(title,body,cls=''){const d=document.createElement('dialog');d.className='workflow-dialog finance-dialog '+cls;d.innerHTML=`<div class="dialog-heading"><h2>${esc(title)}</h2><button class="dialog-close" aria-label="Đóng" type="button">×</button></div>${body}`;document.body.append(d);d.querySelector('.dialog-close').onclick=()=>d.close();d.addEventListener('close',()=>d.remove(),{once:true});d.showModal();return d;}

export function availabilityPage(user){return `<section class="finance-page avail-page" data-page="availability" hidden><div class="finance-heading"><div><span class="eyebrow">ANH GẤU STUDIO · ĐĂNG KÝ CA</span><h1>Đăng ký ca</h1><p>Thứ 7, Chủ nhật bắt buộc đi làm. Tick thêm những ca bạn chắc chắn đi làm trong tuần cho đủ tối thiểu ${RULES.avail_min} ca, rồi bấm Chốt. Ca đã chọn hiện ở Lịch chụp → Lịch của tôi.</p></div></div>
<div class="card avail-week-bar"><button class="secondary" type="button" id="avail-prev" aria-label="Tuần trước">‹</button><div><strong id="avail-week-title">Tuần</strong><small id="avail-week-range"></small></div><button class="secondary" type="button" id="avail-next" aria-label="Tuần sau">›</button></div>
${user.role==='employee'?`<section class="card avail-mine"><div class="avail-status"><div><span id="avail-badge" class="avail-badge"></span><p id="avail-count" class="avail-count"></p></div><div class="avail-progress"><i id="avail-progress"></i></div></div><p class="hint" id="avail-hint"></p><div id="avail-weekend"></div>${LEGEND}<div id="avail-grid" class="avail-grid" aria-live="polite"></div><button class="primary" type="button" id="avail-commit">Chốt đăng ký tuần</button></section>`:''}
${user.role!=='employee'?`<section class="card avail-board"><h2>Cả team từng ca</h2>${LEGEND}<div id="avail-board" class="avail-grid"></div></section><section class="card avail-team"><div class="section-head"><h2>Đăng ký của nhân viên</h2></div><div id="avail-cancels"></div><div id="avail-team-list"></div></section>`:''}
</section>`;}

export function bindAvailability({api,user,toast}){
 const page=document.querySelector('[data-page="availability"]');if(!page)return;
 // Thứ 7 và Chủ nhật mở thẳng tuần tới (tuần này đã khóa), cùng tuần với popup và tin nhắc Telegram.
 let week=(()=>{const vn=new Date(Date.now()+7*3600000),dow=vn.getUTCDay();return dow===6||dow===0?addDays(vn.toISOString().slice(0,10),dow===6?2:1):null;})(),data=null,busy=false;
 const $=s=>page.querySelector(s);
 // Còn ≤ urgent_days ngày tới ngày của ca (tính theo ngày Việt Nam) thì bỏ ca là nghỉ gấp.
 const isUrgent=day=>(Date.parse(day+'T00:00:00Z')-Date.parse(new Date(data.now+7*3600000).toISOString().slice(0,10)+'T00:00:00Z'))/86400000<=data.urgent_days;
 const lockWhy=day=>data.forced_why?.[day],lockRule=day=>lockWhy(day)==='outdoor'?OUTDOOR_RULE:WEEKEND_RULE;
 const people=(k,mode)=>(data.board||[]).filter(p=>p.id!==user.id&&p[mode].includes(k));
 // Ngày bắt buộc thì cả team đi làm, không cần tag. Trả lớp màu + các tag tên của một ca.
 function team(day,s){const k=day+'|'+s,outdoor=lockWhy(day)==='outdoor',must=!!lockWhy(day),off=must?[]:people(k,'off'),on=must?[]:people(k,'on');
  return {hot:outdoor||off.length>0,tags:must?`<span class="avail-tags"><span class="avail-tag">Cả team</span></span>`:off.length||on.length?`<span class="avail-tags">${off.map(p=>`<span class="avail-tag off">${esc(p.name)} nghỉ</span>`).join('')}${on.map(p=>`<span class="avail-tag${p.committed?'':' draft'}">${esc(p.name)}</span>`).join('')}</span>`:''};}
 const dayRow=(day,i,today,cell)=>`<div class="avail-day${day===today?' today':''}"><div class="avail-day-label"><strong>${WEEKDAY[i]}</strong><span>${dm(day)}${day===today?' · Hôm nay':''}</span></div><div class="avail-shifts">${Object.keys(SHIFT).map(cell).join('')}</div></div>`;
 // Admin/Quản lý: cùng bảng, chỉ xem.
 function renderBoard(){const box=$('#avail-board');if(!box)return;const today=new Date(data.now+7*3600000).toISOString().slice(0,10);
  box.innerHTML=data.days.map((day,i)=>dayRow(day,i,today,s=>{const t=team(day,s),why=lockWhy(day);return `<div class="avail-shift view${t.hot?' hot':''}${why&&!t.hot?' must':''}"><span><b>${SHIFT[s].name}</b><small>${SHIFT[s].time}</small>${why?`<em class="avail-lock">${why==='outdoor'?'Ngoại cảnh':'Bắt buộc'}</em>`:''}</span>${t.tags||'<span class="avail-tags"><small>Chưa ai đăng ký</small></span>'}</div>`;})).join('');}
 function renderMine(){
  const grid=$('#avail-grid');if(!grid)return;const m=data.mine,on=new Set(m.shifts.map(s=>s.day+'|'+s.shift)),cancelled=new Set(m.cancels.map(c=>c.day+'|'+c.shift)),count=m.shifts.length,min=data.min,today=new Date(data.now+7*3600000).toISOString().slice(0,10),forced=new Set(data.forced_days);
  $('#avail-badge').className='avail-badge '+(m.committed?'done':'draft');$('#avail-badge').textContent=m.committed?(m.auto?'Đã khóa (tuần đã bắt đầu)':'Đã chốt'):'Chưa chốt';
  $('#avail-count').innerHTML=`<strong>${count}</strong> / ${min} ca tối thiểu`;$('#avail-progress').style.width=Math.min(100,count/min*100)+'%';$('#avail-progress').classList.toggle('ok',count>=min);
  $('#avail-hint').textContent=m.committed?`Đã chốt. Bỏ ca trước từ ${data.urgent_days+1} ngày trở lên: không bị tính (vẫn giữ tối thiểu ${min} ca). Bỏ ca trong vòng ${data.urgent_days} ngày: tính là nghỉ gấp.`:`${forced.size?`Ngày bắt buộc đã tự tính ${forced.size*2} ca. `:''}Chọn tối thiểu ${min} ca rồi bấm Chốt. Trước khi chốt có thể đổi thoải mái.`;
  {const why=Object.values(data.forced_why||{});$('#avail-weekend').innerHTML=(why.includes('outdoor')?OUTDOOR_RULE:'')+(why.includes('weekend')?WEEKEND_RULE:'');}
  grid.innerHTML=data.days.map((day,i)=>dayRow(day,i,today,s=>{const t=team(day,s),key=day+'|'+s,past=shiftStart(day,s)<=data.now,sel=on.has(key),cx=!sel&&cancelled.has(key),must=forced.has(day),locked=sel&&m.committed&&!past&&isUrgent(day);return `<button type="button" class="avail-shift${sel?' on':''}${cx?' cancelled':''}${must?' must':''}${t.hot?' hot':''}" data-day="${day}" data-shift="${s}" aria-pressed="${sel}" ${past?'disabled':''}><span class="avail-check" aria-hidden="true">${must?'🔒':sel?'✓':cx?'!':''}</span><span><b>${SHIFT[s].name}</b><small>${cx?'Nghỉ gấp':SHIFT[s].time}</small>${must?`<em class="avail-lock">${lockWhy(day)==='outdoor'?'Ngoại cảnh':'Bắt buộc'}</em>`:locked?'<em class="avail-lock">Bỏ = nghỉ gấp</em>':''}</span>${t.tags}</button>`;})).join('');
  const commit=$('#avail-commit');commit.hidden=m.committed;commit.disabled=count<min;commit.textContent=count<min?`Chọn thêm ${min-count} ca để chốt`:`Chốt đăng ký tuần (${count} ca)`;
  for(const b of grid.querySelectorAll('.avail-shift'))b.onclick=()=>b.classList.contains('must')?dialog('Ca bắt buộc',lockRule(b.dataset.day)):toggle(b.dataset.day,b.dataset.shift,b.getAttribute('aria-pressed')!=='true');
 }
 function renderTeam(){
  const list=$('#avail-team-list');if(!list||!data.people)return;
  const short=['T2','T3','T4','T5','T6','T7','CN'],forced=new Set(data.forced_days);
  list.innerHTML=data.people.map(p=>{const by=new Set(p.shifts.map(s=>s.day+'|'+s.shift)),cx=new Set(p.cancels.map(c=>c.day+'|'+c.shift));const state=!p.committed?['draft','Chưa chốt']:p.active<data.min?['warn','Dưới '+data.min+' ca']:['done','Đã chốt'];
   return `<article class="avail-person"><div class="avail-person-head"><strong>${esc(p.name)}</strong><span class="avail-badge ${state[0]}">${state[1]}</span><span class="avail-person-count">${p.active} ca${p.cancels.length?` · <b class="avail-red">${p.cancels.length} nghỉ gấp</b>`:''}</span></div><div class="avail-mini">${data.days.map((day,i)=>`<div><small>${short[i]}</small>${Object.keys(SHIFT).map(s=>{const k=day+'|'+s;return `<button type="button" class="${by.has(k)?'on':cx.has(k)?'cx':''}${forced.has(day)?' must':''}" title="${SHIFT[s].name}" data-user="${p.id}" data-day="${day}" data-shift="${s}" data-on="${by.has(k)}">${by.has(k)?SHIFT[s].name.slice(-1):cx.has(k)?'!':''}</button>`;}).join('')}</div>`).join('')}</div></article>`;}).join('')||'<p class="hint">Chưa có nhân viên.</p>';
  if(data.people.length)list.insertAdjacentHTML('afterbegin','<p class="hint avail-manage-hint">Bấm vào ô ca để đăng ký ca hộ nhân viên (VD không tick mà hôm đó vẫn đi làm) hoặc bỏ ca.</p>');
  for(const b of list.querySelectorAll('.avail-mini button'))b.onclick=()=>manageDialog(data.people.find(p=>p.id===Number(b.dataset.user)),b.dataset.day,b.dataset.shift,b.dataset.on==='true');
  const cancels=$('#avail-cancels');
  cancels.innerHTML=data.cancels.length?`<div class="avail-cancel-box"><h3>⚠️ Nghỉ gấp trong tuần (${data.cancels.length})</h3>${data.cancels.map(c=>`<div class="avail-cancel"><div><strong>${esc(c.name)}</strong> · ${SHIFT[c.shift].name} ${dm(c.day)}<small>Báo lúc ${stamp(c.cancelled_at)} · Lý do: ${esc(c.reason)}</small><small>Lần ${c.ordinal} trong tháng · đề xuất ${c.suggested_deduction} điểm KPI</small></div>${c.event_log_id?'<span class="avail-badge done">Đã ghi Event log</span>':data.can_record_log?`<button class="secondary" type="button" data-cancel-log="${c.id}">Ghi Event log</button>`:''}</div>`).join('')}</div>`:'';
  for(const b of cancels.querySelectorAll('[data-cancel-log]'))b.onclick=()=>logDialog(data.cancels.find(c=>c.id===Number(b.dataset.cancelLog)));
 }
 // Admin/Quản lý đăng ký / bỏ ca hộ nhân viên, kể cả ngày đã qua; không tính nghỉ gấp.
 function manageDialog(p,day,shift,on){
  const label=`${SHIFT[shift].name} (${SHIFT[shift].time}) · ${WEEKDAY[data.days.indexOf(day)]} ${dm(day)}`;
  if(data.forced_days.includes(day)){dialog('Ca bắt buộc',`<p><strong>${esc(p.name)}</strong> · ${label}</p>${lockRule(day)}`);return;}
  const d=dialog(on?'Bỏ ca đã đăng ký':'Đăng ký ca hộ nhân viên',`<form><p class="avail-urgent-shift"><strong>${esc(p.name)}</strong> · ${label}</p><p class="hint">${on?'Bỏ ca này khỏi đăng ký của nhân viên. Không tính nghỉ gấp.':'Ghi ca này là nhân viên đã đăng ký đi làm.'}</p><p class="error" role="alert"></p><div class="avail-urgent-actions"><button class="secondary" type="button" data-cancel>Thôi</button><button class="${on?'danger-button':'primary'}" type="submit">${on?'Bỏ ca':'Đăng ký ca'}</button></div></form>`);
  d.querySelector('[data-cancel]').onclick=()=>d.close();
  d.querySelector('form').onsubmit=async e=>{e.preventDefault();const btn=e.target.querySelector('[type=submit]');btn.disabled=true;
   try{await api('availability/manage',{user_id:p.id,day,shift,on:!on});d.close();toast(on?`Đã bỏ ${SHIFT[shift].name} ${dm(day)} của ${p.name}.`:`Đã đăng ký ${SHIFT[shift].name} ${dm(day)} cho ${p.name}.`);load();}
   catch(err){d.querySelector('.error').textContent=err.message;btn.disabled=false;}};
 }
 async function logDialog(c){let rules=[];try{rules=await loadRules(api);}catch{}
  ruleLogDialog({title:'Ghi Event log · Nghỉ gấp',intro:`<strong>${esc(c.name)}</strong> nghỉ gấp ${SHIFT[c.shift].name} ngày ${dm(c.day)} (lần ${c.ordinal} trong tháng).`,description:`Nghỉ gấp ${SHIFT[c.shift].name} (${SHIFT[c.shift].time}) ngày ${dm(c.day)}. Báo lúc ${stamp(c.cancelled_at)}. Lý do: ${c.reason}`,suggested:c.suggested_deduction,choices:[0,100,300],rules,submit:async b=>{await api('availability/cancel-log',{id:c.id,...b});toast('Đã ghi vào Event log.');load();}});}
 function urgentDialog(day,shift){return new Promise(resolve=>{const d=dialog('Nghỉ ca gấp',`${URGENT_WARNING}<form><p class="avail-urgent-shift">${SHIFT[shift].name} (${SHIFT[shift].time}) · ${WEEKDAY[data.days.indexOf(day)]} ${dm(day)}</p><label>Lý do nghỉ (bắt buộc)<textarea name="reason" rows="3" required minlength="5" maxlength="500" placeholder="Ghi rõ lý do bất khả kháng"></textarea></label><p class="error" role="alert"></p><div class="avail-urgent-actions"><button class="primary" type="button" data-keep>Giữ ca, tôi vẫn đi làm</button><button class="danger-button" type="submit">Tôi vẫn nghỉ ca này</button></div></form>`,'avail-urgent-dialog');let done=false;
  d.querySelector('[data-keep]').onclick=()=>d.close();d.addEventListener('close',()=>{if(!done)resolve(null);},{once:true});
  d.querySelector('form').onsubmit=e=>{e.preventDefault();const reason=new FormData(e.target).get('reason').trim();if(reason.length<5){d.querySelector('.error').textContent='Ghi lý do tối thiểu 5 ký tự.';return;}done=true;d.close();resolve(reason);};});}
 async function toggle(day,shift,on){
  if(busy)return;let body={day,shift,on};
  if(!on&&data.mine.committed&&isUrgent(day)){const reason=await urgentDialog(day,shift);if(!reason)return;body={...body,confirm_urgent:true,reason};}
  busy=true;try{const r=await api('availability/toggle',body);if(r.urgent)toast('Đã ghi nhận nghỉ gấp và báo quản lý.');await load();}catch(e){toast(e.message);}finally{busy=false;}
 }
 async function load(){
  try{data=await api('availability'+(week?'?week='+week:''));week=data.week_start;
   const label=week===data.this_week?'Tuần này':week===addDays(data.this_week,7)?'Tuần sau':week<data.this_week?'Tuần trước':'Tuần '+dm(week);
   $('#avail-week-title').textContent=label;$('#avail-week-range').textContent=dm(data.days[0])+' – '+dm(data.days[6]);
   $('#avail-prev').disabled=week<=addDays(data.this_week,-28);$('#avail-next').disabled=week>=addDays(data.this_week,28);
   renderMine();renderBoard();renderTeam();
  }catch(e){toast(e.message);}
 }
 $('#avail-prev').onclick=()=>{week=addDays(week,-7);load();};$('#avail-next').onclick=()=>{week=addDays(week,7);load();};
 const commit=$('#avail-commit');if(commit)commit.onclick=async()=>{commit.disabled=true;try{await api('availability/commit',{week});toast('Đã chốt đăng ký tuần. Bỏ ca từ giờ là nghỉ gấp.');await load();}catch(e){toast(e.message);commit.disabled=false;}};
 page.addEventListener('refresh',load);
 if(!page.hidden)load();
 // Thứ 7 và Chủ nhật: popup nhắc chốt ca tuần tới khi mở web; "Không hiện hôm nay" nhớ theo ngày trên máy.
 function weekendPopup(s){
  const vn=new Date(Date.now()+7*3600000),dow=vn.getUTCDay(),today=vn.toISOString().slice(0,10),key='avail-popup-skip-'+today;
  if(dow!==6&&dow!==0)return;try{if(localStorage.getItem(key))return;}catch{}
  const d=dialog('Đăng ký ca tuần tới',`<div class="avail-popup"><div class="avail-popup-icon" aria-hidden="true">📅</div><p><strong>Bạn chưa chốt ca làm cho tuần tới</strong> (${dm(s.next_week)} – ${dm(addDays(s.next_week,6))}).</p><p>Thứ 7, Chủ nhật bắt buộc đi làm, đã tự tính. Vào tick thêm những ca chắc chắn đi làm cho đủ tối thiểu ${s.min} ca, rồi bấm Chốt. Đã chọn: <b>${s.next_count}/${s.min}</b> ca.</p><button class="primary" type="button" data-go>Đăng ký ngay</button><label class="avail-skip"><input type="checkbox" data-skip> Không hiện hôm nay</label></div>`,'avail-popup-dialog');
  d.addEventListener('close',()=>{if(d.querySelector('[data-skip]').checked)try{localStorage.setItem(key,'1');}catch{}});
  d.querySelector('[data-go]').onclick=()=>{d.close();week=s.next_week;document.querySelector('.page-tabs [data-view="availability"]')?.click();};
 }
 // Nhắc trên trang Chấm công khi chưa chốt tuần sau.
 api('availability/summary').then(s=>{if(!s.needs_registration||s.next_committed)return;weekendPopup(s);const host=document.querySelector('[data-page="attendance"].layout')||document.querySelector('[data-page="attendance"]');if(!host||document.querySelector('.avail-reminder'))return;host.insertAdjacentHTML('beforebegin',`<div class="avail-reminder" data-page="attendance"><div><strong>Chưa chốt đăng ký ca tuần sau</strong><small>Đã chọn ${s.next_count}/${s.min} ca tối thiểu</small></div><button class="primary" type="button">Đăng ký ngay</button></div>`);const el=document.querySelector('.avail-reminder');el.hidden=host.hidden;el.querySelector('button').onclick=()=>{week=s.next_week;document.querySelector('.page-tabs [data-view="availability"]')?.click();};}).catch(()=>{});
}
