(function(){
  function num(v){v=String(v||'').replace(/[^0-9.\-]/g,'');return parseFloat(v)}
  function fmt(n){return n.toLocaleString('en-NG',{maximumFractionDigits:3})}
  function calc(row){
    var inp=row.querySelector('[data-ivc-in]'),out=row.querySelector('[data-ivc-used]');if(!inp||!out)return;
    var left=num(inp.value),have=parseFloat(row.getAttribute('data-avail'))||0,cost=parseFloat(row.getAttribute('data-cost'))||0;
    if(isNaN(left)){out.textContent='-';out.classList.remove('is-neg');return}
    var used=have-left;out.textContent=fmt(used)+(cost?' · ₦'+Math.round(used*cost).toLocaleString('en-NG'):'');
    out.classList.toggle('is-neg',used<0);
  }
  function progress(f){
    var ins=f.querySelectorAll('[data-ivc-in]'),n=0;ins.forEach(function(i){if(String(i.value).trim()!=='')n++});
    var p=f.querySelector('[data-ivc-progress]');if(p)p.textContent=n+' of '+ins.length+' counted';
  }
  document.addEventListener('input',function(e){
    var t=e.target,r=t.closest&&t.closest('[data-ivc-count] .ivc-row');
    if(r){calc(r);progress(r.closest('[data-ivc-count]'))}
    if(t.hasAttribute&&t.hasAttribute('data-ivc-find')){
      var q=t.value.trim().toLowerCase();
      document.querySelectorAll('[data-ivc-list] [data-ivc-name]').forEach(function(x){x.hidden=q&&x.getAttribute('data-ivc-name').indexOf(q)<0});
    }
  });
  document.addEventListener('DOMContentLoaded',function(){
    document.querySelectorAll('[data-ivc-count] .ivc-row').forEach(calc);
    document.querySelectorAll('[data-ivc-count]').forEach(progress);
  });
})();
