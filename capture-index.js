(() => {
 'use strict';
 const button=document.getElementById('wdg-capture-start'),status=document.getElementById('wdg-capture-progress');
 if(!button||!status||typeof WDGCaptureIndex==='undefined')return;
 button.addEventListener('click',async()=>{
  button.disabled=true;let cursor=0,checked=0,known=0,missing=0,failed=0;
  status.textContent='正在读取拍摄时间…';
  try {
   while(true){
    const response=await fetch(WDGCaptureIndex.url,{method:'POST',credentials:'same-origin',body:new URLSearchParams({action:'wdg_capture_index',nonce:WDGCaptureIndex.nonce,cursor:String(cursor)})});
    if(!response.ok)throw new Error('HTTP '+response.status);
    const result=await response.json();if(!result.success)throw new Error('索引失败');
    const batch=result.data;
    checked+=batch.checked;known+=batch.known;missing+=batch.missing;failed+=batch.failed;
    status.textContent=(batch.done?'索引完成：':'正在索引：')+'已检查 '+checked+' 张，已知时分秒 '+known+' 张，未记录 '+missing+' 张，错误 '+failed+' 张。';
    if(batch.done)break;
    if(batch.cursor<=cursor)throw new Error('索引进度未推进');
    cursor=batch.cursor;
   }
  } catch(error){status.textContent='索引中断，已检查 '+checked+' 张。可重新运行：'+error.message;}
  finally{button.disabled=false;}
 });
})();
