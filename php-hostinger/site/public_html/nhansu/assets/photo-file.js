import {jpegDataBytes,PHOTO_TARGET_BYTES} from './photo-upload.js?v=20261020-photo2';
// Ảnh chọn từ máy hoặc chụp: thu về JPEG cạnh dài tối đa 1280px, dưới ~180 KB (máy chủ nhận JPEG ≤ 250 KB).
// Đọc bằng FileReader (data:) vì CSP của trang không cho ảnh blob:.
export async function fileToJpeg(file){if(file.size>25*1024*1024)throw new Error('Ảnh quá lớn (trên 25 MB). Hãy chọn ảnh khác.');
 const url=await new Promise((ok,no)=>{const r=new FileReader();r.onload=()=>ok(r.result);r.onerror=()=>no(new Error('Không đọc được ảnh này.'));r.readAsDataURL(file);});
 const img=await new Promise((ok,no)=>{const i=new Image();i.onload=()=>ok(i);i.onerror=()=>no(new Error('Không đọc được ảnh này. Hãy chụp lại.'));i.src=url;});
 const w=img.naturalWidth,h=img.naturalHeight;if(Math.min(w,h)<120)throw new Error('Ảnh quá nhỏ, hãy chụp rõ hơn.');
 let edge=Math.min(1280,Math.max(w,h));
 while(edge>=320){const s=edge/Math.max(w,h),c=document.createElement('canvas');c.width=Math.round(w*s);c.height=Math.round(h*s);if(Math.min(c.width,c.height)<120)break;
  const ctx=c.getContext('2d');ctx.fillStyle='#fff';ctx.fillRect(0,0,c.width,c.height);ctx.drawImage(img,0,0,c.width,c.height);
  for(const q of [.82,.7,.55,.4]){const v=c.toDataURL('image/jpeg',q);if(jpegDataBytes(v)<=PHOTO_TARGET_BYTES)return v;}
  edge=Math.floor(edge*.8);}
 throw new Error('Ảnh quá lớn, chưa nén được. Hãy chụp lại.');
}
