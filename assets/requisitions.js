(function(){
  function num(v){v=String(v||'').replace(/[^0-9.]/g,'');return parseFloat(v)||0}
  function fmt(n){return '₦'+n.toLocaleString('en-NG',{maximumFractionDigits:2})}
  function calc(f){
    var t=0;
    f.querySelectorAll('[data-rq-item]').forEach(function(it){
      var q=num((it.querySelector('[data-rq-qty]')||{}).value),p=num((it.querySelector('[data-rq-price]')||{}).value),l=q*p;
      t+=l;var o=it.querySelector('[data-rq-line]');if(o)o.textContent=fmt(l);
    });
    var T=f.querySelector('[data-rq-total]');if(T)T.textContent=fmt(t);
  }
  document.addEventListener('input',function(e){var f=e.target.closest&&e.target.closest('[data-rq-form]');if(f)calc(f)});
  document.addEventListener('click',function(e){
    var f=e.target.closest&&e.target.closest('[data-rq-form]');if(!f)return;
    if(e.target.closest('[data-rq-add]')){
      var t=f.querySelector('[data-rq-tpl]'),box=f.querySelector('[data-rq-items]');
      if(t&&box){box.appendChild(t.content.cloneNode(true));var l=box.querySelectorAll('[data-rq-item]');l[l.length-1].querySelector('input').focus();}
    }
    var d=e.target.closest('[data-rq-del]');
    if(d){var all=f.querySelectorAll('[data-rq-item]');if(all.length>1){d.closest('[data-rq-item]').remove();}else{d.closest('[data-rq-item]').querySelectorAll('input').forEach(function(i){i.value=''});}calc(f);}
  });
  document.addEventListener('DOMContentLoaded',function(){var f=document.querySelector('[data-rq-form]');if(f)calc(f)});
})();
