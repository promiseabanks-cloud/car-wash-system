<?php
defined('ABSPATH')||exit;
function ds19_photos(){
 static $p=null;
 if($p===null){$p=[];foreach(c1904_cafe_items(false) as $i)if($i->photo_url)$p[(int)$i->id]=esc_url_raw($i->photo_url,['https']);}
 return $p;
}
function ds19_line($l){
 $src=ds19_photos()[(int)($l['id']??0)]??'';
 echo '<div class="menu19"><span class="image19">'.($src?'<img loading="lazy" decoding="async" alt="" src="'.esc_url($src).'" onerror="this.remove()">':'').'</span><span>'.esc_html($l['name']).'</span><b>× '.(int)$l['qty'].'</b></div>';
}
function ds19_icon($key){
 $paths=['home'=>'M3 10 12 3l9 7v11H3z M9 21v-7h6v7','revenue'=>'M3 18 10 11l4 4 7-9m-7 0h7v7','spend'=>'M3 6h18v14H3z M3 6l13-4v4 M21 11h-6v4h6','mine'=>'M4 12l5 5L20 6','demo'=>'M7 4v16l13-8z','workflow'=>'M3 4h7v6H3z M14 14h7v6h-7z M10 7h7v4 M14 17H7v-4','access'=>'M4 21v-3a6 6 0 0 1 12 0v3 M10 3a4 4 0 1 0 .1 0 M17 9h6m-3-3v6','stock'=>'M3 7 12 3l9 4v10l-9 4-9-4z M3 7l9 4 9-4 M12 11v10','kitchen'=>'M4 18h16 M2 21h20 M4 15a8 8 0 0 1 16 0 M12 7V4 M10 4h4','list'=>'M4 5h16M4 12h16M4 19h10','pnl'=>'M5 20v-7 M12 20V4 M19 20V9','settings'=>'M3 7h8m4 0h6M3 17h3m4 0h11M11 5h4v4h-4zM6 15h4v4H6z','new'=>'M12 4v16M4 12h16','audit'=>'M4 4h16v16H4z M8 12l3 3 5-6'];
 $k=['washstock'=>'stock','cafestock'=>'stock','washerpay'=>'spend','payroll'=>'spend','cafesales'=>'revenue','washlog'=>'list'][$key]??$key;
 return '<svg aria-hidden="true" width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="'.($paths[$k]??$paths['list']).'"/></svg>';
}
function ds19_style(){?>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Bricolage+Grotesque:opsz,wght@12..96,600;12..96,800&amp;family=DM+Sans:opsz,wght@9..40,400;9..40,600;9..40,700&amp;display=swap">
<style>
:root{--title19:"Bricolage Grotesque",system-ui,sans-serif;--nav19:#16302a;--edge19:#e4e1d7;--paper19:#f6f3ec}
body,body.barista{background:var(--paper19);color:#192e29;font-family:"DM Sans",system-ui,sans-serif;font-variant-numeric:tabular-nums}
body h1,body h2,body h3,.fvMetric b,.fvValue,.tile b,.gnum,.identity strong{font-family:var(--title19);letter-spacing:-.035em;line-height:1.12}
body button,body input,body select,body textarea,body nav a,body .chip{font-family:inherit}
body>nav,body>header{background:var(--nav19);color:white}
body>nav b,body>header b{font:800 20px var(--title19);letter-spacing:-.04em}
.menu19{display:flex;align-items:center;gap:13px;font-weight:700;font-size:16px;padding:11px 0;text-align:left;line-height:1.24}
.menu19+.menu19{border-top:1px solid var(--edge19)}
.menu19>span:nth-child(2){flex:1;min-width:0;overflow-wrap:anywhere}
.menu19 small{display:block;font:500 13px "DM Sans",system-ui;color:#616e68;margin-top:5px}
.image19{display:grid;place-items:center;flex:none;position:relative;overflow:hidden;background:#e5ede8;color:#245344;width:68px;height:68px;border-radius:15px}
.image19:empty:before{content:'1904';font:800 14px var(--title19)}
.image19 img{position:absolute;inset:0;width:100%;height:100%;object-fit:contain}
.menu19>b,.pill19{background:#e7f0ea;color:#164334;border-radius:10px;padding:7px 9px;font-size:14px;white-space:nowrap}
.pill19.open19{background:#fff0cc;color:#704207}
body .photoGrid{display:grid;grid-template-columns:repeat(auto-fill,minmax(min(100%,335px),1fr));align-items:start;gap:18px}
body article.history19,body.chef article.history19{background:white;border:1px solid var(--edge19);border-radius:20px;padding:18px;box-shadow:0 3px 8px #172b2110;min-width:0;overflow-wrap:anywhere}
.history19 h3,.history19 h2{margin:10px 0 4px;font-size:23px}.history19 footer{font-size:14px;color:#51645b;font-weight:600;border-top:1px solid var(--edge19);margin-top:6px;padding-top:13px}
.history19 small{font-size:13px}.history19 .pair{padding:0;border:none;display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:5px}
:focus-visible{outline:3px solid #bd8017;outline-offset:3px}
@media(max-width:520px){.image19{width:58px;height:58px}.menu19{gap:10px;font-size:15px}.history19 .pill19{font-size:12px}}
@media print{.image19{display:none}}
</style>
<?php }
add_action('wp_head',function(){
 if(get_current_blog_id()!==3||!is_user_logged_in()||!c1904_is_staff_site())return;
 ?><style media="screen">
 .ui-main .ui-stat,.ui-main .ui-unit,.ui-main .ui-card,.ui-main .hr-panel,.ui-main .ui-wash{border-radius:19px;border:1px solid var(--line);box-shadow:0 3px 10px #0e1b3d08}
 .ui-main .ui-stat b,.ui-main .ui-unit__txt b,.ui-main .hr-panel__big{font-family:var(--head);letter-spacing:-.035em;line-height:1.14}
 .ui-main .ui-stat.ui-stat--hero,.ui-main .hr-panel{background:radial-gradient(circle at 90% 140%,transparent 30%,#ffffff0a 30% 42%,transparent 42% 52%,#ffffff08 52% 64%,transparent 64%),var(--deep);color:white;border-color:transparent}
 .ui-main .hr-panel :is(small,.ui-fine){color:#e0ebe8}
 .ui-main .ui-stats{gap:12px}.ui-main .ui-sec__head{align-items:center}.ui-main .ui-unit__ic{border-radius:15px}
 .ui-main a.ui-stat:hover,.ui-main a.ui-unit:hover,.ui-main a.ui-item:hover{outline:2px solid var(--accent);outline-offset:1px}
 .ui-main .ui-stat:not(.ui-stat--hero) span{font-weight:600}
 @media(min-width:760px){.ui-main .ui-stat{padding:21px}.ui-main .ui-sec{margin-top:26px}}
 </style><?php
},999);
