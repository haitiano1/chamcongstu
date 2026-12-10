import {time24,bindTime24} from './time24.js?v=20261102-24h1';
import {RULES} from './rule-picker.js?v=20261210-quydinh5';
// Biên bản họp (chủ dự án yêu cầu 02/11/2026), tab Studio → Biên bản họp.
// Admin, Quản lý và nhân viên được Admin tick "Sửa Biên bản họp" lập biên bản. Bấm Xác nhận: Telegram báo người có mặt;
// mỗi người có mặt bấm "Đã đọc và xác nhận hiểu rõ nội dung" (lưu giờ bấm). Mọi người xác nhận xong thì tự khóa; đã khóa chỉ Admin sửa.
const esc=v=>String(v??'').replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
const fold=s=>String(s||'').normalize('NFD').replace(/[̀-ͯ]/g,'').replace(/đ/g,'d').replace(/Đ/g,'D').toLowerCase();
const stamp=v=>v?new Intl.DateTimeFormat('vi-VN',{timeZone:'Asia/Ho_Chi_Minh',hour:'2-digit',minute:'2-digit',day:'2-digit',month:'2-digit',year:'numeric'}).format(v):'—';
const dayText=d=>d?`${d.slice(8,10)}/${d.slice(5,7)}/${d.slice(0,4)}`:'';
const weekday=d=>['CN','T2','T3','T4','T5','T6','T7'][new Date(d+'T12:00:00Z').getUTCDay()];
const today=()=>new Date(Date.now()+7*3600000).toISOString().slice(0,10);
const nowHm=()=>new Date(Date.now()+7*3600000).toISOString().slice(11,16);
const STATUS={draft:'Nháp',published:'Chờ xác nhận',locked:'Đã khóa'};
const AUDIT={created:'Lưu nháp',published:'Xác nhận & gửi',edited:'Sửa biên bản',ack:'Đã đọc và xác nhận',locked:'Khóa biên bản',unlocked:'Mở khóa',reminded:'Nhắc xác nhận',deleted:'Xóa biên bản'};
const FIELDS={title:'Chủ đề',meeting_day:'Ngày',start_min:'Bắt đầu',end_min:'Kết thúc',purpose:'Mục đích / Vấn đề',opinions:'Ý kiến & Góp ý',actions_json:'Phương án & Phân công',conclusion:'Kết luận'};
const hm=m=>`${String(Math.floor(m/60)).padStart(2,'0')}:${String(m%60).padStart(2,'0')}`;
const present=r=>r.attendees.filter(x=>x.present);
const acked=r=>present(r).filter(x=>x.ack_at);
const text=(v,empty='Không có.')=>v?`<p class="meeting-text">${esc(v)}</p>`:`<p class="hint">${empty}</p>`;

function dialog(title,body,cls=''){const d=document.createElement('dialog');d.className='workflow-dialog finance-dialog meeting-dialog '+cls;d.innerHTML=`<div class="dialog-heading"><h2>${esc(title)}</h2><button class="dialog-close" aria-label="Đóng" type="button">×</button></div>${body}`;document.body.append(d);d.querySelector('.dialog-close').onclick=()=>d.close();d.addEventListener('close',()=>d.remove(),{once:true});d.showModal();return d;}

export function meetingsPage(){return `<section class="finance-page meetings-page" data-page="meetings" hidden><div class="finance-heading"><div><span class="eyebrow">ANH GẤU STUDIO · HỌP</span><h1>Biên bản họp</h1><p>Ghi lại nội dung họp, phân công rõ người và hạn. Người có mặt đọc rồi bấm xác nhận đã hiểu rõ nội dung.</p></div><button class="primary" type="button" id="meeting-create" hidden>＋ Lập biên bản</button></div>
<section class="card meeting-mine" id="meeting-mine" hidden></section>
<section class="card meetings-board"><div class="meeting-tools"><label class="rules-search"><span class="sr-only">Tìm biên bản</span><input type="search" id="meeting-search" placeholder="Tìm chủ đề, nội dung, tên người…"></label><button class="text-button" type="button" id="meeting-refresh" aria-label="Làm mới biên bản họp">↻ Làm mới</button></div><div class="rules-cats" id="meeting-tabs" role="group" aria-label="Trạng thái biên bản"></div><p class="hint" id="meeting-status" role="status">Đang tải…</p><div id="meeting-list" class="meeting-list"></div></section></section>`;}

export function bindMeetings({api,user,toast}){
 const page=document.querySelector('[data-page="meetings"]');if(!page)return;
 const $=s=>page.querySelector(s);
 let rows=[],perms={can_edit:false,is_admin:false},people=[],me=user.id,tab='',loaded=false,wantOpen=null,first=true;
 const status=r=>r.status==='published'?`<span class="meeting-chip wait">Chờ xác nhận ${acked(r).length}/${present(r).length}</span>`:`<span class="meeting-chip ${r.status}">${STATUS[r.status]}</span>`;
 function render(){
  const q=fold($('#meeting-search').value.trim()),mine=rows.filter(r=>r.mine_pending);
  $('#meeting-create').hidden=!perms.can_edit;
  const tabs=[['','Tất cả'],['published','Chờ xác nhận'],['locked','Đã khóa'],...(perms.can_edit?[['draft','Nháp']]:[])];
  $('#meeting-tabs').innerHTML=tabs.map(([v,l])=>`<button type="button" data-tab="${v}" class="${v===tab?'active':''}" aria-pressed="${v===tab}">${l}<span>${rows.filter(r=>!v||r.status===v).length}</span></button>`).join('');
  for(const b of page.querySelectorAll('[data-tab]'))b.onclick=()=>{tab=b.dataset.tab;render();};
  const box=$('#meeting-mine');box.hidden=!mine.length;
  box.innerHTML=mine.length?`<h2>Chờ bạn xác nhận <span>${mine.length}</span></h2><p class="hint">Bạn có mặt trong các cuộc họp này. Mở biên bản, đọc kỹ rồi bấm «Đã đọc và xác nhận hiểu rõ nội dung».</p><div class="meeting-mine-list">${mine.map(r=>`<button type="button" class="meeting-mine-item" data-open="${r.id}"><span><strong>${esc(r.title)}</strong><small>${weekday(r.meeting_day)} ${dayText(r.meeting_day)} · ${r.start}–${r.end}</small></span><b>Đọc & xác nhận ›</b></button>`).join('')}</div>`:'';
  const shown=rows.filter(r=>(!tab||r.status===tab)&&(!q||fold([r.title,r.purpose,r.opinions,r.conclusion,...r.actions.map(x=>x.text+' '+x.name),...r.attendees.map(x=>x.name)].join(' ')).includes(q)));
  $('#meeting-status').textContent=`${shown.length} biên bản${tab?' · '+STATUS[tab].toLowerCase():''}`;
  $('#meeting-list').innerHTML=shown.length?shown.map(r=>`<button type="button" class="meeting-row${r.mine_pending?' mine':''}${r.status==='draft'?' draft':''}" data-open="${r.id}"><span class="meeting-date"><b>${r.meeting_day.slice(8,10)}</b><small>${weekday(r.meeting_day)} · ${r.meeting_day.slice(5,7)}/${r.meeting_day.slice(2,4)}</small></span><span class="meeting-main"><span class="meeting-title">${esc(r.title)}</span><span class="meeting-sub">${r.start}–${r.end} · Có mặt ${present(r).length}${r.attendees.length>present(r).length?` · Vắng ${r.attendees.length-present(r).length}`:''}${r.actions.length?` · ${r.actions.length} phân công`:''}</span></span><span class="meeting-tags">${r.mine_pending?'<span class="meeting-chip mine">Bạn chưa xác nhận</span>':status(r)}</span></button>`).join(''):`<div class="task-empty"><p>${rows.length?'Không có biên bản phù hợp.':'Chưa có biên bản họp nào.'}</p></div>`;
  for(const b of page.querySelectorAll('[data-open]'))b.onclick=()=>detail(rows.find(r=>r.id===b.dataset.open));
  document.dispatchEvent(new CustomEvent('meetings:pending',{detail:mine.map(r=>({id:r.id,title:r.title,meeting_day:r.meeting_day}))}));
 }
 // Chi tiết: mọi người xem đủ nội dung; người có mặt chưa xác nhận thấy nút xác nhận ở cuối.
 function detail(r){
  if(!r)return;const yes=present(r),no=r.attendees.filter(x=>!x.present),mine=r.attendees.find(x=>x.user_id===me&&x.present),waiting=yes.filter(x=>!x.ack_at);
  const acts=[r.can_edit?'<button class="primary" type="button" data-act="edit">Sửa biên bản</button>':'',perms.can_edit&&r.status==='published'?'<button class="secondary" type="button" data-act="lock">Khóa biên bản</button>':'',perms.is_admin&&r.status==='locked'?'<button class="secondary" type="button" data-act="unlock">Mở khóa</button>':'',perms.can_edit&&r.status!=='draft'&&waiting.length?'<button class="secondary" type="button" data-act="remind">Nhắc người chưa xác nhận</button>':'',perms.can_edit?'<button class="secondary" type="button" data-act="audit">Lịch sử</button>':'',r.can_delete?'<button class="secondary danger-text" type="button" data-act="delete">Xóa</button>':''].filter(Boolean);
  const confirmBox=r.status==='draft'?'<p class="meeting-note">Nháp: chưa gửi cho người có mặt. Bấm Sửa biên bản → Xác nhận & gửi khi đã điền xong.</p>':mine?(mine.ack_at?`<p class="meeting-acked">✓ Bạn đã đọc và xác nhận lúc ${stamp(mine.ack_at)}</p>`:`<div class="meeting-confirm"><p><strong>Xác nhận của bạn</strong><br>Bạn có mặt trong cuộc họp này. Đọc kỹ toàn bộ biên bản ở trên rồi bấm nút dưới đây. Hệ thống lưu lại giờ bạn bấm.</p><p class="error" role="alert"></p><button class="primary" type="button" data-ack>Đã đọc và xác nhận hiểu rõ nội dung</button></div>`):'';
  const d=dialog('Biên bản họp',`<article class="meeting-detail"><p class="meeting-detail-tags">${status(r)}</p><h3>${esc(r.title)}</h3><p class="meeting-when">${weekday(r.meeting_day)} ${dayText(r.meeting_day)} · ${r.start}–${r.end}</p>
<section><h4>Thành phần tham gia</h4><p class="meeting-people-head">Có mặt (${yes.length})${r.status!=='draft'?` · đã xác nhận ${acked(r).length}/${yes.length}`:''}</p><ul class="meeting-people">${yes.map(x=>`<li><span>${esc(x.name)}</span>${r.status==='draft'?'':x.ack_at?`<small class="ok">✓ ${stamp(x.ack_at)}</small>`:'<small class="wait">Chưa xác nhận</small>'}</li>`).join('')||'<li class="hint">Chưa chọn người có mặt.</li>'}</ul>${no.length?`<p class="meeting-people-head">Vắng mặt (${no.length})</p><p class="meeting-absent">${no.map(x=>esc(x.name)).join(', ')}</p>`:''}</section>
<section><h4>Mục đích / Vấn đề đưa ra</h4>${text(r.purpose)}</section>
<section><h4>Ý kiến & Góp ý của nhân viên</h4>${text(r.opinions,'Không có ý kiến nào được ghi nhận.')}</section>
<section><h4>Phương án xử lý & Phân công</h4>${r.actions.length?`<ol class="meeting-actions">${r.actions.map(x=>`<li><p>${esc(x.text)}</p><small>${x.name?`👤 ${esc(x.name)}`:'Chưa giao người'}${x.due?` · Hạn ${dayText(x.due)}`:''}</small></li>`).join('')}</ol>`:'<p class="hint">Không có phân công.</p>'}</section>
<section><h4>Kết luận & Quyết định cuối cùng</h4>${text(r.conclusion)}</section>
${confirmBox}<p class="rule-meta">Lập bởi ${esc(r.creator_name||'—')} · ${stamp(r.created_at)}${r.published_at?` · Gửi xác nhận ${stamp(r.published_at)}${r.publisher_name?' bởi '+esc(r.publisher_name):''}`:''}${r.updated_at!==r.created_at?` · Sửa gần nhất ${stamp(r.updated_at)}${r.updater_name?' bởi '+esc(r.updater_name):''}`:''}${r.status==='locked'?` · Khóa ${stamp(r.locked_at)}${r.locker_name?' bởi '+esc(r.locker_name):' (tự khóa khi mọi người đã xác nhận)'}`:''}</p>${acts.length?`<div class="rule-detail-actions">${acts.join('')}</div>`:''}</article>`);
  const ack=d.querySelector('[data-ack]');if(ack)ack.onclick=async()=>{ack.disabled=true;try{const res=await api(`meetings/${r.id}/ack`,{revision:r.revision});d.close();toast(res.locked?'Đã xác nhận. Mọi người có mặt đã xác nhận nên biên bản tự khóa.':'Đã xác nhận đã đọc và hiểu rõ nội dung.');load();}catch(e){d.querySelector('.meeting-confirm .error').textContent=e.message;ack.disabled=false;if(/sửa|Tải lại/.test(e.message))load();}};
  for(const b of d.querySelectorAll('[data-act]'))b.onclick=()=>{d.close();({edit:()=>form(r),lock:()=>lock(r,true),unlock:()=>lock(r,false),remind:()=>remind(r),audit:()=>audit(r),delete:()=>remove(r)})[b.dataset.act]();};
 }
 function actionRow(x={}){const opts=people.concat(x.user_id&&!people.some(p=>p.id===x.user_id)?[{id:x.user_id,name:x.name}]:[]);return `<div class="meeting-action-row"><label class="meeting-action-text"><span class="sr-only">Phương án</span><textarea name="a_text" rows="2" maxlength="1000" placeholder="Giải pháp / việc cần làm…">${esc(x.text)}</textarea></label><label>Người phụ trách<select name="a_user"><option value="">Chưa giao</option>${opts.map(p=>`<option value="${p.id}" ${p.id===x.user_id?'selected':''}>${esc(p.name)}</option>`).join('')}</select></label><label>Deadline<input type="date" name="a_due" value="${esc(x.due)}"></label><button type="button" class="quiet meeting-action-remove" aria-label="Xóa dòng phương án">×</button></div>`;}
 // Lập / sửa: nháp lưu dần được; Xác nhận & gửi thì kiểm tra đủ nội dung rồi Telegram báo người có mặt.
 function form(r){
  const draft=!r||r.status==='draft',list=people.map(p=>({user_id:p.id,name:p.name,present:r?!!r.attendees.find(x=>x.user_id===p.id&&x.present):false}));
  if(r)for(const x of r.attendees)if(!list.some(p=>p.user_id===x.user_id))list.push({user_id:x.user_id,name:x.name,present:x.present});
  const d=dialog(r?(draft?'Sửa nháp biên bản':'Sửa biên bản'):'Lập biên bản họp',`<form class="meeting-form" novalidate>
<fieldset><legend><b>1</b>Thông tin chung</legend><label>Tên / Chủ đề cuộc họp<input name="title" maxlength="200" required value="${esc(r?.title)}" placeholder="VD: Họp rút kinh nghiệm tháng 11"></label><div class="meeting-time-row"><label>Ngày họp<input type="date" name="meeting_day" required value="${r?.meeting_day||today()}"></label><label>Bắt đầu${time24('start',r?.start||nowHm(),{from:6,to:23,label:'Bắt đầu'})}</label><label>Kết thúc${time24('end',r?.end||'',{from:6,to:23,label:'Kết thúc'})}</label></div></fieldset>
<fieldset><legend><b>2</b>Thành phần tham gia</legend><p class="hint">Tick người <strong>có mặt</strong>; không tick là vắng mặt. Người có mặt sẽ nhận Telegram và phải bấm xác nhận.</p><div class="meeting-pick-tools"><span id="meeting-pick-count"></span><button type="button" class="text-button" data-pick="all">Chọn tất cả</button><button type="button" class="text-button" data-pick="none">Bỏ chọn</button></div><div class="meeting-pick">${list.map(p=>`<label class="meeting-pick-item"><input type="checkbox" name="present" value="${p.user_id}" ${p.present?'checked':''}><span>${esc(p.name)}</span><small></small></label>`).join('')}</div></fieldset>
<fieldset><legend><b>3</b>Nội dung biên bản</legend><label>Mục đích / Vấn đề đưa ra<textarea name="purpose" rows="3" maxlength="5000" placeholder="Nêu rõ lý do họp">${esc(r?.purpose)}</textarea></label><label>Ý kiến & Góp ý của nhân viên<textarea name="opinions" rows="4" maxlength="10000" placeholder="Ghi lại ý kiến từng người để không ai nói là chưa được nêu ý kiến. VD: Huy: …">${esc(r?.opinions)}</textarea></label><div class="meeting-actions-edit"><span class="meeting-label">Phương án xử lý & Phân công</span><p class="hint">Chốt rõ giải pháp, người phụ trách và deadline.</p><div id="meeting-action-rows">${(r?.actions.length?r.actions:[{}]).map(actionRow).join('')}</div><button type="button" class="secondary" data-add-action>＋ Thêm phương án</button></div><label>Kết luận & Quyết định cuối cùng<textarea name="conclusion" rows="3" maxlength="5000" placeholder="Chốt lại kết quả buổi họp">${esc(r?.conclusion)}</textarea></label></fieldset>
${!draft?`<p class="meeting-note">Sửa nội dung thì mọi người có mặt phải đọc lại và xác nhận bản mới (Telegram báo lại).${r.status==='locked'?' Biên bản đang khóa: chỉ Admin sửa được.':''}</p><label>Ghi chú thay đổi (không bắt buộc)<input name="note" maxlength="500"></label>`:''}
<p class="error" role="alert"></p><div class="meeting-form-actions">${draft?'<button class="secondary" type="submit" value="draft">Lưu nháp</button><button class="primary" type="submit" value="publish">Xác nhận & gửi</button>':'<button class="primary" type="submit" value="save">Lưu thay đổi</button>'}</div></form>`,'meeting-form-dialog');
  const f=d.querySelector('form'),rowsBox=d.querySelector('#meeting-action-rows');
  const count=()=>{const boxes=[...f.querySelectorAll('[name=present]')],n=boxes.filter(b=>b.checked).length;for(const b of boxes)b.parentElement.querySelector('small').textContent=b.checked?'Có mặt':'Vắng';d.querySelector('#meeting-pick-count').textContent=`Có mặt ${n} · Vắng ${boxes.length-n}`;};
  f.addEventListener('change',e=>{if(e.target.name==='present')count();});count();
  for(const b of d.querySelectorAll('[data-pick]'))b.onclick=()=>{for(const x of f.querySelectorAll('[name=present]'))x.checked=b.dataset.pick==='all';count();};
  const bindRemove=()=>{for(const b of rowsBox.querySelectorAll('.meeting-action-remove'))b.onclick=()=>{b.closest('.meeting-action-row').remove();if(!rowsBox.children.length)rowsBox.insertAdjacentHTML('beforeend',actionRow());bindRemove();};};bindRemove();
  d.querySelector('[data-add-action]').onclick=()=>{rowsBox.insertAdjacentHTML('beforeend',actionRow());bindRemove();rowsBox.lastElementChild.querySelector('textarea').focus();};
  bindTime24(f);
  f.onsubmit=async e=>{e.preventDefault();const kind=e.submitter?.value||'save',err=f.querySelector('.error'),buttons=[...f.querySelectorAll('[type=submit]')];err.textContent='';
   const v=n=>f.elements.namedItem(n)?.value??'';
   const body={title:v('title'),meeting_day:v('meeting_day'),start:v('start'),end:v('end'),purpose:v('purpose'),opinions:v('opinions'),conclusion:v('conclusion'),
    attendees:[...f.querySelectorAll('[name=present]')].map(b=>({user_id:Number(b.value),present:b.checked})),
    actions:[...rowsBox.querySelectorAll('.meeting-action-row')].map(x=>({text:x.querySelector('[name=a_text]').value,user_id:x.querySelector('[name=a_user]').value?Number(x.querySelector('[name=a_user]').value):null,due:x.querySelector('[name=a_due]').value})).filter(x=>x.text.trim()||x.user_id||x.due),
    publish:kind==='publish'};
   if(!body.title.trim())return err.textContent='Nhập tên / chủ đề cuộc họp.';
   if(!body.start)return err.textContent='Chọn giờ bắt đầu cuộc họp.';
   if(!body.end)return err.textContent='Chọn giờ kết thúc cuộc họp.';
   if(kind!=='draft'){if(!body.attendees.some(x=>x.present))return err.textContent='Tick ít nhất 1 người có mặt.';if(!body.purpose.trim())return err.textContent='Nhập Mục đích / Vấn đề đưa ra.';if(!body.conclusion.trim())return err.textContent='Nhập Kết luận & Quyết định cuối cùng.';}
   if(r){body.version=r.version;if(!draft)body.note=v('note');}
   for(const b of buttons)b.disabled=true;
   try{const res=await api(r?`meetings/${r.id}/edit`:'meetings',body);d.close();
    toast(kind==='draft'?'Đã lưu nháp biên bản.':res.locked?'Đã lưu. Mọi người có mặt đã xác nhận nên biên bản đã khóa.':res.queued?`Đã ${kind==='publish'?'gửi':'lưu'} biên bản. Telegram báo ${res.queued} người có mặt vào xác nhận.`:kind==='publish'?'Đã gửi biên bản.':'Đã lưu thay đổi.');load();}
   catch(x){err.textContent=x.message;}finally{for(const b of buttons)b.disabled=false;}};
 }
 function lock(r,on){const d=dialog(on?'Khóa biên bản':'Mở khóa biên bản',`<form><p><b>${esc(r.title)}</b> · ${dayText(r.meeting_day)}</p><p class="hint">${on?'Khóa xong chỉ Admin sửa được. Người có mặt chưa xác nhận vẫn bấm xác nhận được.':'Mở khóa để Quản lý và người được cấp quyền sửa lại được. Mọi người có mặt xác nhận xong biên bản sẽ tự khóa lại.'}</p><label>${on?'Ghi chú':'Lý do mở khóa'} (không bắt buộc)<input name="note" maxlength="500"></label><p class="error" role="alert"></p><button class="primary" type="submit">${on?'Khóa biên bản':'Mở khóa'}</button></form>`);
  d.querySelector('form').onsubmit=async e=>{e.preventDefault();const btn=e.target.querySelector('[type=submit]');btn.disabled=true;try{await api(`meetings/${r.id}/${on?'lock':'unlock'}`,{version:r.version,note:new FormData(e.target).get('note')||''});d.close();toast(on?'Đã khóa biên bản.':'Đã mở khóa biên bản.');load();}catch(x){d.querySelector('.error').textContent=x.message;}finally{btn.disabled=false;}};}
 async function remind(r){try{const res=await api(`meetings/${r.id}/remind`,{});toast(res.queued?`Đã nhắc ${res.queued} người chưa xác nhận qua Telegram.`:`Vừa nhắc trong ${RULES.meeting_remind} phút gần đây. Đợi thêm rồi nhắc lại.`);load();}catch(e){toast(e.message);}}
 function remove(r){const sent=r.status!=='draft';const d=dialog('Xóa biên bản',`<form><p><b>${esc(r.title)}</b> · ${dayText(r.meeting_day)}</p><p class="hint">${sent?'Biên bản ẩn khỏi danh sách của mọi người. Nội dung, giờ xác nhận và lịch sử vẫn được lưu.':'Xóa bản nháp này.'}</p><label>Lý do xóa${sent?'':' (không bắt buộc)'}<input name="reason" maxlength="500" ${sent?'required minlength="5"':''}></label><p class="error" role="alert"></p><button class="primary danger" type="submit">Xóa biên bản</button></form>`);
  d.querySelector('form').onsubmit=async e=>{e.preventDefault();const btn=e.target.querySelector('[type=submit]');btn.disabled=true;try{await api(`meetings/${r.id}/delete`,{version:r.version,reason:new FormData(e.target).get('reason')||''});d.close();toast('Đã xóa biên bản.');load();}catch(x){d.querySelector('.error').textContent=x.message;}finally{btn.disabled=false;}};}
 async function audit(r){const d=dialog('Lịch sử · '+r.title,'<p class="hint">Đang tải…</p>');try{const data=await api(`meetings/${r.id}/audit`);
  const show=(k,v)=>k==='start_min'||k==='end_min'?hm(v):k==='actions_json'?(JSON.parse(v||'[]').map(x=>x.text+(x.name?' ('+x.name+')':'')+(x.due?' – hạn '+dayText(x.due):'')).join('; ')||'—'):k==='meeting_day'?dayText(v):v;
  const diff=(b,a)=>{b=JSON.parse(b||'null')||{};a=JSON.parse(a||'null')||{};const out=Object.keys(FIELDS).filter(k=>k in a&&String(b[k]??'')!==String(a[k]??'')).map(k=>`<li><b>${FIELDS[k]}:</b> ${k in b?`<s>${esc(show(k,b[k]))}</s> → `:''}${esc(show(k,a[k]))}</li>`);const who=x=>(x||[]).filter(p=>p.present).map(p=>p.name).join(', ');if(a.attendees&&who(b.attendees)!==who(a.attendees))out.push(`<li><b>Có mặt:</b> ${b.attendees?`<s>${esc(who(b.attendees)||'—')}</s> → `:''}${esc(who(a.attendees)||'—')}</li>`);return out.join('');};
  d.querySelector('.hint').outerHTML=`<ul class="rule-audit">${data.rows.map(x=>`<li><strong>${AUDIT[x.action]||x.action}</strong> · ${esc(x.actor_name||'Hệ thống')} · ${stamp(x.time)}${x.note?`<br><i>${esc(x.note)}</i>`:''}${x.action==='reminded'?` · ${JSON.parse(x.after_json||'{}').count||0} người`:''}<ul>${['edited','published','created'].includes(x.action)?diff(x.before_json,x.after_json):''}</ul></li>`).join('')}</ul>`;}catch(e){d.querySelector('.hint').textContent=e.message;}}
 let request=0;
 async function load(){const id=++request;try{const data=await api('meetings');if(id!==request)return;rows=data.rows;perms=data.permissions;people=data.people||[];me=data.me;loaded=true;render();
  // Mở từ Telegram (#meetings) mà chỉ có 1 biên bản chờ mình xác nhận thì mở luôn; mở từ thẻ ở Chấm công thì mở đúng biên bản.
  const mine=rows.filter(r=>r.mine_pending);if(wantOpen){const r=rows.find(x=>x.id===wantOpen);wantOpen=null;if(r)detail(r);}else if(first&&location.hash==='#meetings'&&mine.length===1)detail(mine[0]);first=false;}
  catch(e){if(id===request)$('#meeting-status').textContent=e.message;}}
 $('#meeting-search').oninput=render;$('#meeting-refresh').onclick=load;$('#meeting-create').onclick=()=>form(null);
 page.addEventListener('open-meeting',e=>{wantOpen=e.detail;first=false;if(loaded){const r=rows.find(x=>x.id===wantOpen);if(r){wantOpen=null;detail(r);}}load();});
 page.addEventListener('refresh',load);if(!page.hidden)load();
}
