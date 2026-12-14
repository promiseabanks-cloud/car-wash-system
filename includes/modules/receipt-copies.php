<?php
defined('ABSPATH')||exit;
add_filter('script_loader_tag',function($tag,$handle){
    if($handle!=='c1904-cafe'||!c1904_is_staff_site()||!c1904_is_staff()||(c1904_shell()['render']??'')!=='c1904_staff_screen_cafe_receipt')return $tag;
    $js=file_get_contents(C1904_DIR.'assets/cafe.js');
    $anchor='doc.body.appendChild(ticket);';
    if(!$js||substr_count($js,$anchor)!==1||stripos($js,'</script')!==false)return $tag;
    $copies=<<<'COPIES'
      if (!test) {
        var label = doc.createElement('span');
        label.className = 'copy-label';
        label.style.cssText = 'display:block;text-align:center;font:bold 12px/1.4 Arial,sans-serif;letter-spacing:1px;margin:1mm 0';
        label.textContent = cashier ? "CASHIER'S COPY" : 'CUSTOMER COPY';
        doc.title = '1904 Cafe - ' + label.textContent;
        (ticket.querySelector('header') || ticket).appendChild(label);
      }
      doc.body.appendChild(ticket);
      if (!test && !cashier && !only) {
        var nextJob = ++printRun;
        frame.contentWindow.addEventListener('afterprint',function(){
          setTimeout(function(){
            if(nextJob===printRun && frame.isConnected)printTicket(false,true);
          },450);
        },{once:true});
      }
COPIES;
    if(substr_count($js,'function printTicket(test){')!==1)return $tag;
    $js=str_replace('function printTicket(test){','function printTicket(test,cashier,only){ if(test||cashier||only)++printRun;',$js);
    $js=str_replace($anchor,$copies,$js);
    $js=str_replace("pbtn.parentNode.appendChild(panel);",<<<'GUIDE'
      var printRun=0;
      pbtn.parentNode.appendChild(panel);
      pbtn.appendChild(document.createTextNode(' · 2 jobs'));
      pbtn.title = 'Customer first, then cashier. Confirm both jobs with one copy each.';
      var printNote = document.createElement('small');
      printNote.textContent = 'Each copy is a separate job. Confirm both dialogs with Copies at 1. The second opens even if you cancel the first. Enable cut per job on the printer. Use the buttons below to reprint just one slip.';
      panel.querySelector('summary').after(printNote);
      var single = document.createElement('div');
      single.style.cssText='display:flex;gap:8px;flex-wrap:wrap;margin:10px 0';
      ['Customer only','Cashier only'].forEach(function(text,i){
        var btn=document.createElement('button');
        btn.type='button';btn.className='ui-btn ui-btn--sm ui-btn--ghost';btn.textContent=text;
        btn.onclick=function(){printTicket(false,i===1,i===0);};
        single.appendChild(btn);
      });
      panel.appendChild(single);
GUIDE
    ,$js);
    return '<script id="c1904-cafe-js">'.$js.'</script>';
},24,2);
