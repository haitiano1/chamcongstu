// Do not display raw HTML or server debug responses: they may contain private details.
export async function readApiResponse(response){
 const raw=await response.text();
 const suffix=`HTTP ${response.status}`;
 // Hosting (LiteSpeed/WAF) có thể tự chặn trước PHP bằng 413 không kèm JSON.
 const tooLarge=()=>Object.assign(new Error('Dữ liệu gửi lên quá lớn so với giới hạn của hosting. Hãy bớt số ảnh rồi gửi lại.'),{status:413});
 if(!raw.trim()&&response.status===413)throw tooLarge();
 if(!raw.trim())throw new Error(`Máy chủ trả về nội dung trống (${suffix}). Mở trang kiemtra-capnhat.php để kiểm tra file cập nhật và PHP.`);
 let data;
 try{data=JSON.parse(raw);}catch{if(response.status===413)throw tooLarge();throw new Error(`Máy chủ chưa trả dữ liệu JSON hợp lệ (${suffix}). Kiểm tra kiemtra-capnhat.php; nếu hiện trang WordPress hoặc thông báo chặn, kiểm tra đường dẫn /nhansu trên hosting.`);}
 if(!data||typeof data!=='object'||Array.isArray(data))throw new Error(`Phản hồi máy chủ không đúng định dạng (${suffix}). Hãy tải lại trang sau khi cập nhật đủ mã nguồn.`);
 if(!response.ok){const message=typeof data.error==='string'&&data.error?data.error:`Máy chủ gặp lỗi (${suffix}).`;throw Object.assign(new Error(message+(data.reference?` Mã tham chiếu: ${data.reference}.`:'')),{status:response.status,conflicts:data.conflicts,emptyShift:data.empty_shift,emptyCheckout:data.empty_checkout,emptyNote:data.empty_note});}
 return data;
}
