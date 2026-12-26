const {chromium}=require('playwright');
const B='http://admin.1904solutions.com';
exports.B=B;
exports.start=async(wait=15000)=>{const br=await chromium.launch({args:['--host-resolver-rules=MAP *.1904solutions.com 127.0.0.1','--no-proxy-server']});const ctx={};
 return {br,as:async(n,o={})=>{const k=n+JSON.stringify(o);if(!ctx[k]){const c=await br.newContext({viewport:{width:1280,height:900},...o});const p=await c.newPage();p.errs=[];p.setDefaultTimeout(wait);p.on('pageerror',e=>p.errs.push(e.message));p.on('dialog',d=>d.accept());await p.goto(B+'/?as='+n);ctx[k]=p}return ctx[k]}}};
exports.det=(p,id,x='')=>p.goto(B+`/?tab=expenses&finance=detail&id=${id}${x}`);
