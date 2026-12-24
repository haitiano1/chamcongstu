// Giao diện ngày lễ / 4 mùa (chủ dự án yêu cầu 04/12/2026 làm Noel, 09/12/2026 thêm các ngày lễ lớn ở Việt Nam + 4 mùa).
// Admin tự chọn 1 giao diện hoặc Tắt ở Quản lý studio (POST /season {mode}, meta theme_mode); không tự đổi theo ngày. /me trả season.key cho mọi máy.
// Chỉ là lớp trang trí: class trên <html> ("noel" dùng noel.css; giao diện khác "themed t-<mã>" dùng season.css) + file đổi màu chủ đạo
// theme-<mã>.css (tự tạo bằng tools/build-noel-theme.py, chỉ tải file của giao diện đang dùng). Không đổi màu báo nghĩa, thẻ lịch.
// Trang đăng nhập chưa có /me nên dùng giao diện lần trước của máy đó (localStorage).
const KEY='ags-season',PLAIN='#293246';
// bar: màu thanh đầu trang (đậm, nhạt); fall: hình rơi lúc mở app; decor: hình trang trí thanh đầu trang (CSS); greet: [biểu tượng, tiêu đề, lời chúc].
export const THEMES={
 noel:{name:'Giáng sinh',icon:'🎄',bar:['#7e2f34','#9a4045'],fall:['❄'],greet:['🎄','Giáng sinh an lành','Anh Gấu Studio chúc cả nhà một mùa lễ ấm áp, đông khách và nhiều niềm vui.']},
 tet:{name:'Tết Nguyên Đán',icon:'🧧',bar:['#a8262c','#c8373b'],fall:2,greet:['🧧','Chúc mừng năm mới','Anh Gấu Studio chúc cả nhà năm mới an khang thịnh vượng, đông khách quanh năm.']},
 newyear:{name:'Tết Dương lịch',icon:'🎆',bar:['#3b2c6e','#54408f'],fall:2,greet:['🎆','Chào năm mới','Chúc cả nhà một năm mới nhiều sức khỏe, nhiều khách và nhiều niềm vui.']},
 valentine:{name:'Valentine 14/2',icon:'💗',bar:['#b23a5a','#cc5274'],fall:2,greet:['💗','Valentine ngọt ngào','Mùa của các cặp đôi, chúc cả nhà thật nhiều bộ ảnh Couple đẹp.']},
 women83:{name:'Quốc tế Phụ nữ 8/3',icon:'💐',bar:['#9c3d72','#b9558b'],fall:2,greet:['💐','Chúc mừng 8/3','Chúc các chị em luôn xinh đẹp, vui vẻ và hạnh phúc.']},
 hung:{name:'Giỗ Tổ Hùng Vương',icon:'🥁',bar:['#7a4424','#985a34'],fall:0,greet:['🥁','Giỗ Tổ Hùng Vương','Dù ai đi ngược về xuôi, nhớ ngày Giỗ Tổ mùng Mười tháng Ba.']},
 reunify:{name:'30/4 · 1/5',icon:'⭐',bar:['#b0262c','#cf3a3c'],fall:0,greet:['⭐','Mừng 30/4 · 1/5','Chúc cả nhà kỳ nghỉ lễ vui vẻ, đông khách và an toàn.']},
 children:{name:'Quốc tế Thiếu nhi 1/6',icon:'🎈',bar:['#0f7f86','#16a0a6'],fall:2,greet:['🎈','Quốc tế Thiếu nhi 1/6','Chúc các bạn nhỏ luôn vui tươi, cả nhà thật nhiều niềm vui.']},
 midautumn:{name:'Tết Trung thu',icon:'🏮',bar:['#2d2657','#463b7c'],fall:1,greet:['🏮','Trung thu đoàn viên','Chúc cả nhà một mùa trăng tròn đầy, ấm áp bên gia đình.']},
 national:{name:'Quốc khánh 2/9',icon:'🎆',bar:['#b0262c','#cf3a3c'],fall:0,greet:['⭐','Mừng Quốc khánh 2/9','Chúc cả nhà kỳ nghỉ lễ vui vẻ, đông khách và an toàn.']},
 women2010:{name:'Phụ nữ Việt Nam 20/10',icon:'🌹',bar:['#a83f5c','#c45874'],fall:2,greet:['🌹','Chúc mừng 20/10','Chúc các chị em luôn xinh đẹp, rạng rỡ và hạnh phúc.']},
 halloween:{name:'Halloween',icon:'🎃',bar:['#2e1d45','#4a2d68'],fall:0,greet:['🎃','Happy Halloween','Chúc cả nhà một mùa Halloween vui nhộn, nhiều concept đẹp.']},
 teacher:{name:'Nhà giáo Việt Nam 20/11',icon:'📚',bar:['#17654f','#218068'],fall:1,greet:['📚','Tri ân 20/11','Chúc mừng ngày Nhà giáo Việt Nam, tri ân những người đã dạy ta.']},
 spring:{name:'Mùa xuân',icon:'🌸',bar:['#2c6e52','#3f8a68'],fall:1,greet:['🌸','Mùa xuân','Chúc cả nhà một mùa xuân tươi mới, tràn đầy năng lượng.']},
 summer:{name:'Mùa hạ',icon:'☀️',bar:['#0b6c7b','#118a9b'],fall:0,greet:['☀️','Mùa hạ','Mùa hè rực rỡ, nhớ uống đủ nước và giữ sức khỏe nhé.']},
 autumn:{name:'Mùa thu',icon:'🍂',bar:['#8a4220','#a8582c'],fall:2,greet:['🍂','Mùa thu','Mùa thu dịu dàng, mùa của những bộ ảnh đẹp nhất năm.']},
 winter:{name:'Mùa đông',icon:'❄️',bar:['#34405e','#4a577a'],fall:1,greet:['❄️','Mùa đông','Trời lạnh rồi, cả nhà nhớ giữ ấm nhé.']},
};
const vnDay=()=>new Date(Date.now()+7*3600000).toISOString().slice(0,10);
let current=null,fallDone=false;
export function applySeason(key,save=true){
 if(key===undefined){try{key=localStorage.getItem(KEY)||(localStorage.getItem('ags-season-noel')==='1'?'noel':null);}catch{key=null;}}
 else if(save){try{localStorage.setItem(KEY,key||'');}catch{}}
 if(!THEMES[key])key=null;
 const html=document.documentElement;
 for(const c of [...html.classList])if(c==='noel'||c==='themed'||c.startsWith('t-'))html.classList.remove(c);
 document.querySelector('#season-theme-css')?.remove();
 if(key!==current){document.querySelector('.season-fall')?.remove();document.querySelector('.season-greeting')?.remove();fallDone=false;}
 current=key;
 document.querySelector('meta[name="theme-color"]')?.setAttribute('content',key?THEMES[key].bar[0]:PLAIN);
 if(!key)return null;
 if(key==='noel')html.classList.add('noel');
 else{html.classList.add('themed','t-'+key);const link=document.createElement('link');link.rel='stylesheet';link.id='season-theme-css';link.href=new URL(`theme-${key}.css?v=20261224-tuongtrinh1`,import.meta.url).href;document.head.append(link);}
 fall(key);return key;
}
applySeason();
// Hình rơi thưa trên thanh đầu trang (tuyết, hoa, lá…), một lần mỗi lần mở app, khoảng 12 giây rồi tự gỡ; máy đặt giảm chuyển động thì không chạy.
function fall(key){
 // Noel: bông tuyết chữ; giao diện khác: hình SVG trong season.css (--th-f0, --th-f1), fall = số hình.
 const f=THEMES[key].fall,n=Array.isArray(f)?f.length:f;if(fallDone||!n||matchMedia('(prefers-reduced-motion: reduce)').matches)return;fallDone=true;
 const box=document.createElement('div');box.className='season-fall';box.setAttribute('aria-hidden','true');
 box.innerHTML=Array.from({length:14},(_,i)=>{const z=(Array.isArray(f)?8:12)+Math.random()*(Array.isArray(f)?7:8);return `<i class="f${i%n}" style="left:${(i*7.1+Math.random()*5).toFixed(1)}%;animation-delay:${(Math.random()*5).toFixed(2)}s;animation-duration:${(5+Math.random()*3).toFixed(2)}s;font-size:${z.toFixed(0)}px;width:${z.toFixed(0)}px;height:${z.toFixed(0)}px">${Array.isArray(f)?f[i%n]:''}</i>`;}).join('');
 document.body.append(box);setTimeout(()=>box.remove(),13000);
}
// Lời chào đầu trang Chấm công, ✕ ẩn tới hết hôm nay.
export function seasonGreeting(){
 if(!current||document.querySelector('.season-greeting'))return;const key=current,gk=`ags-greet-${key}-${vnDay()}`;
 try{if(localStorage.getItem(gk))return;}catch{}
 const host=document.querySelector('[data-page="attendance"].layout');if(!host)return;
 const first=document.querySelector('.tg-invite[data-page="attendance"]')||host,[,title,text]=THEMES[key].greet;
 first.insertAdjacentHTML('beforebegin',`<section class="season-greeting" data-page="attendance" aria-label="Lời chào"><span class="season-greeting-icon" aria-hidden="true"></span><div><strong>${title}</strong><small>${text}</small></div><button type="button" class="season-greeting-close" aria-label="Ẩn lời chào hôm nay">×</button></section>`);
 const box=document.querySelector('.season-greeting');box.hidden=host.hidden;
 box.querySelector('.season-greeting-close').onclick=()=>{try{localStorage.setItem(gk,'1');}catch{}box.remove();};
}
export const noelGreeting=seasonGreeting;
// Khung chọn giao diện cho Admin ở Quản lý studio: bấm một giao diện để xem thử trên máy mình, rồi Áp dụng cho mọi người.
const GROUPS=[['Ngày lễ',['noel','tet','newyear','valentine','women83','hung','reunify','children','midautumn','national','women2010','halloween','teacher']],['4 mùa',['spring','summer','autumn','winter']]];
const card=(k,on)=>{const t=THEMES[k];return `<button type="button" class="season-card k-${k}${on?' on':''}" data-season-pick="${k}" style="--c1:${t.bar[0]};--c2:${t.bar[1]}"><span class="season-card-bar" aria-hidden="true"></span><span>${t.name}</span>${on?'<em>Đang dùng</em>':''}</button>`;};
// Trên trang chỉ một dòng: giao diện đang dùng + nút Đổi giao diện; bấm mới mở popup chọn (chủ dự án yêu cầu 09/12/2026).
const chip=k=>k?`<span class="season-now k-${k}" style="--c1:${THEMES[k].bar[0]};--c2:${THEMES[k].bar[1]}"><i aria-hidden="true"></i>${THEMES[k].name}</span>`:'<span class="season-now off" style="--c1:#293246;--c2:#3a4560"><i aria-hidden="true"></i>Giao diện thường</span>';
// Giấu vào khay thu gọn cùng Vị trí chấm công (chủ dự án yêu cầu 10/12/2026): mặc định đóng, dòng tóm tắt ghi giao diện đang dùng; mở ra mới có nút Đổi giao diện.
const nowName=k=>k?THEMES[k].name:'Giao diện thường';
export function seasonPanel(key){key=THEMES[key]?key:null;return `<details class="admin-fold season-panel season-fold"><summary><span class="admin-fold-ico" aria-hidden="true">🎨</span><span><b>Giao diện ngày lễ · 4 mùa</b><small>Đang dùng: <span data-season-name>${nowName(key)}</span></small></span><span class="admin-fold-chev" aria-hidden="true">›</span></summary><div class="season-row"><p>Đang dùng: <span data-season-now>${chip(key)}</span></p><button type="button" class="season-open" data-season-open>Đổi giao diện</button></div></details>`;}
function dialogHtml(key){return `<div class="season-dlg-head"><div><h2>🎨 Chọn giao diện</h2><p>Bấm để <b>xem thử</b> trên máy bạn, ưng thì <b>Áp dụng cho mọi người</b>. Giao diện không tự đổi theo ngày.</p></div><button type="button" class="season-x" data-season-close aria-label="Đóng">×</button></div>
<div class="season-dlg-body">${GROUPS.map(([g,keys])=>`<h3 class="season-group">${g}</h3><div class="season-grid">${keys.map(k=>card(k,k===key)).join('')}</div>`).join('')}
<h3 class="season-group">Giao diện thường</h3><div class="season-grid"><button type="button" class="season-card off${key?'':' on'}" data-season-pick="off" style="--c1:#293246;--c2:#3a4560"><span class="season-card-bar" aria-hidden="true">⏻</span><span>Tắt (giao diện thường)</span>${key?'':'<em>Đang dùng</em>'}</button></div></div>
<div class="season-dlg-foot"><span data-season-preview-text>Chọn một giao diện để xem thử.</span><button type="button" class="season-cancel" data-season-close>Đóng</button><button type="button" class="season-apply" data-season-apply disabled>Áp dụng cho mọi người</button></div>`;}
export function bindSeason({api,toast}){
 const panel=document.querySelector('.season-panel');if(!panel)return;
 let live=current;const name=k=>k==='off'?'Tắt (giao diện thường)':THEMES[k].name;
 panel.querySelector('[data-season-open]').onclick=()=>{
  let pick=null,saved=false;const dlg=document.createElement('dialog');dlg.className='season-dlg';dlg.innerHTML=dialogHtml(live);document.body.append(dlg);
  const apply=dlg.querySelector('[data-season-apply]'),text=dlg.querySelector('[data-season-preview-text]');
  const show=()=>{apply.disabled=!pick;text.textContent=pick?`Đang xem thử: ${name(pick)}`:'Chọn một giao diện để xem thử.';for(const b of dlg.querySelectorAll('[data-season-pick]'))b.classList.toggle('preview',b.dataset.seasonPick===pick);};
  dlg.addEventListener('close',()=>{if(!saved)applySeason(live);dlg.remove();},{once:true});
  dlg.onclick=async e=>{
   if(e.target===dlg||e.target.closest('[data-season-close]')){dlg.close();return;}
   const c=e.target.closest('[data-season-pick]');
   if(c){const k=c.dataset.seasonPick;pick=k===(live||'off')?null:k;applySeason(pick?(pick==='off'?null:pick):live,false);show();return;}
   if(!e.target.closest('[data-season-apply]')||!pick)return;apply.disabled=true;
   try{await api('season',{mode:pick});live=pick==='off'?null:pick;saved=true;applySeason(live);seasonGreeting();panel.querySelector('[data-season-now]').innerHTML=chip(live);const nm=panel.querySelector('[data-season-name]');if(nm)nm.textContent=nowName(live);
    toast(live?`Đã áp dụng giao diện ${name(pick)} cho mọi người. Máy khác thấy khi mở lại hoặc bấm ↻.`:'Đã tắt, về giao diện thường cho mọi người. Máy khác thấy khi mở lại hoặc bấm ↻.');dlg.close();}
   catch(error){toast(error.message);apply.disabled=false;}
  };
  dlg.showModal();show();
 };
}
