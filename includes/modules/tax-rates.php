<?php
defined('ABSPATH')||exit;
function tx16_rates(){
 $r=get_site_option('tx16_cafe',null);
 if(!is_array($r))return get_site_option('t14_live',false)?[75,50]:[0,0];
 return [!empty($r[0])?75:0,!empty($r[1])?50:0];
}
function tx16_js(){
 return 'const tx16rates='.wp_json_encode(tx16_rates()).';'.<<<'TXJS'
function tx16(b,r=tx16rates){
 const v=Math.round(b*r[0]/10),c=Math.round(b*r[1]/10),a=Math.round((v+c)/100),d=a*100-v-c;
 const money=x=>'₦'+(x/100).toFixed(2);
 return {add:a,text:[r[0]?'VAT 7.5% '+money(v):'',r[1]?'Consumption 5% '+money(c):'',d?'Rounding '+money(d):''].filter(Boolean).join(' · ')};
}
TXJS;
}
