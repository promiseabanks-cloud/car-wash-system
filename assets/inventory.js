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
  document.addEventListener('input',function(e){var r=e.target.closest&&e.target.closest('[data-ivc-count] .ivc-row');if(r)calc(r)});
  document.addEventListener('DOMContentLoaded',function(){document.querySelectorAll('[data-ivc-count] .ivc-row').forEach(calc)});
})();
