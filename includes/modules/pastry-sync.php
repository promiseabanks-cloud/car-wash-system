<?php
/**
 * Pastry stock follows the batches straight away.
 *
 * Why: the chef records a batch on the kitchen screen, but the counter kept showing the pastry as sold out. The stock
 * sync (chowdeck.php, c1904_ps_sync) already works out made minus sold; it just was not running often enough. This module
 *  - re-runs that sync (at most every 20 seconds) whenever any page on the cafe site is served,
 *  - gives the counter a small live feed (?c1904_ps=1) so tiles show "N left" and flip between sold out and on sale
 *    without anyone reloading, and pops a short note when a new batch lands or a pastry sells out.
 * Staff only, blog 3 (the cafe site). Does nothing when pastry stock is switched off.
 *
 * @package 1904-core
 */

defined( 'ABSPATH' ) || exit;

add_action(
	'shutdown',
	function () {
		if ( 3 !== get_current_blog_id() || ! function_exists( 'c1904_ps_on' ) || ! c1904_ps_on() || wp_doing_cron() ) {
			return;
		}
		if ( get_transient( 'c1904_ps_throttle' ) ) {
			return;
		}
		set_transient( 'c1904_ps_throttle', 1, 20 );
		try {
			c1904_ps_sync();
		} catch ( \Throwable $e ) {
			error_log( '1904 pastry sync failed' );
		}
	},
	60
);

/** item id => [left, out] for every tracked pastry. */
function c1904_psf_state() {
	$out = array();
	if ( ! function_exists( 'c1904_ps_items' ) ) {
		return $out;
	}
	foreach ( c1904_ps_items() as $id ) {
		$it = c1904_cafe_item( (int) $id );
		if ( $it ) {
			$out[ (int) $id ] = array( 'left' => max( 0, (int) c1904_ps_left( (int) $id ) ), 'out' => (int) $it->sold_out ? 1 : 0 );
		}
	}
	return $out;
}

add_action(
	'init',
	function () {
		if ( empty( $_GET['c1904_ps'] ) || 3 !== get_current_blog_id() || ! is_user_logged_in() || ! function_exists( 'cafe1904_waiter_access' ) || ! cafe1904_waiter_access() ) {
			return;
		}
		nocache_headers();
		if ( function_exists( 'c1904_ps_on' ) && c1904_ps_on() ) {
			c1904_ps_sync();
		}
		wp_send_json( array( 'on' => function_exists( 'c1904_ps_on' ) && c1904_ps_on(), 'items' => c1904_psf_state() ) );
	},
	8
);

add_action(
	'wp_footer',
	function () {
		if ( ! function_exists( 'cafe1904_waiter_access' ) || ! cafe1904_waiter_access() || ( c1904_shell()['render'] ?? '' ) !== 'c1904_staff_screen_cafe' || ! c1904_ps_on() ) {
			return;
		}
		?>
<script>
(()=>{
 const form=document.querySelector('form[data-cafe]');if(!form)return;
 let state=<?php echo wp_json_encode( c1904_psf_state(), JSON_HEX_TAG | JSON_HEX_AMP ); ?>;
 const css=document.createElement('style');
 css.textContent='.cafe-tile__left{display:block;font-size:12px;font-weight:600;opacity:.8;margin-top:2px}.cafe-tile__left.is-low{color:#b45309;opacity:1}#ps-toasts{position:fixed;left:50%;bottom:90px;transform:translateX(-50%);display:flex;flex-direction:column;gap:8px;align-items:center;z-index:50;pointer-events:none}#ps-toasts div{background:#15382f;color:#fff;padding:10px 16px;border-radius:24px;font-size:14px;box-shadow:0 4px 18px #0004;transition:opacity .4s}#ps-toasts div.is-out{background:#7a271a}';
 document.head.appendChild(css);
 function paint(){
  for(const [id,s] of Object.entries(state)){
   const t=form.querySelector('[data-cafe-item="'+id+'"]');if(!t)continue;
   let l=t.querySelector('.cafe-tile__left');
   if(!l){l=document.createElement('em');l.className='cafe-tile__left';t.appendChild(l)}
   l.textContent=s.left>0?s.left+' left':'';
   l.classList.toggle('is-low',s.left>0&&s.left<=3);
  }
 }
 // Put a tile on sale or take it off sale in place, so nobody has to reload the counter.
 function flip(t,out){
  if(!!out===t.disabled)return false;
  t.disabled=!!out;t.classList.toggle('is-out',!!out);
  const tag=t.querySelector('.cafe-tile__tag'),qty=t.querySelector('[data-qty]');
  if(out){if(qty)qty.remove();if(!tag){const e=document.createElement('em');e.className='cafe-tile__tag';e.textContent='Sold out';t.insertBefore(e,t.querySelector('.cafe-tile__left'))}}
  else{if(tag)tag.remove();if(!qty){const e=document.createElement('em');e.className='cafe-tile__qty';e.hidden=true;e.setAttribute('data-qty','');t.insertBefore(e,t.querySelector('.cafe-tile__left'))}}
  return true;
 }
 function toast(text,out){
  let box=document.getElementById('ps-toasts');
  if(!box){box=document.createElement('div');box.id='ps-toasts';box.setAttribute('role','status');document.body.appendChild(box)}
  const d=document.createElement('div');d.textContent=text;if(out)d.className='is-out';box.appendChild(d);
  setTimeout(()=>{d.style.opacity='0';setTimeout(()=>d.remove(),450)},8000);
 }
 async function tick(){
  if(document.hidden)return;
  try{
   const r=await fetch(location.pathname+'?c1904_ps=1',{credentials:'same-origin',cache:'no-store'});
   if(!r.ok)return;const j=await r.json();if(!j||!j.on)return;
   const before=state;state=j.items||{};
   for(const [id,s] of Object.entries(state)){
    const t=form.querySelector('[data-cafe-item="'+id+'"]');if(!t)continue;
    const name=t.getAttribute('data-name')||'Pastry',old=before[id];
    const changed=flip(t,s.out);
    if(old&&s.left>old.left)toast('New batch added: '+name+' · '+s.left+' left');
    else if(changed&&!s.out)toast(name+' is back on sale');
    else if(changed&&s.out)toast(name+' is sold out',true);
   }
   paint();
  }catch(e){}
 }
 paint();setInterval(tick,15000);document.addEventListener('visibilitychange',()=>{if(!document.hidden)tick()});
})();
</script>
		<?php
	},
	97
);
