<?php
/**
 * Pastry stock follows the batches straight away.
 *
 * Why: the chef records a batch on the kitchen screen, but the counter kept showing the pastry as sold out. The stock
 * sync (chowdeck.php, c1904_ps_sync) already works out made minus sold; it just was not running often enough. This module
 *  - re-runs that sync (at most every 20 seconds) whenever any page on the cafe site is served,
 *  - gives the counter a small live feed (?c1904_ps=1) so tiles show "N left" and flip between sold out and on sale
 *    without anyone reloading.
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
 css.textContent='.cafe-tile__left{display:block;font-size:12px;font-weight:600;opacity:.8;margin-top:2px}.cafe-tile__left.is-low{color:#b45309;opacity:1}#ps-banner{position:fixed;left:50%;bottom:90px;transform:translateX(-50%);background:#15382f;color:#fff;padding:10px 16px;border-radius:24px;z-index:50;font-size:14px;box-shadow:0 4px 18px #0004}#ps-banner button{margin-left:10px;border:0;border-radius:14px;padding:5px 12px;font:inherit;cursor:pointer}';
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
 function mismatch(){
  for(const [id,s] of Object.entries(state)){
   const t=form.querySelector('[data-cafe-item="'+id+'"]');if(!t)continue;
   if(!!s.out!==t.disabled)return true;
  }
  return false;
 }
 function busy(){
  const a=document.activeElement;
  const sheet=form.querySelector('[data-cafe-sheet]');
  return (a&&/^(INPUT|TEXTAREA|SELECT)$/.test(a.tagName))||(sheet&&!sheet.hidden)||!!document.querySelector('.ui-dlg,.ui-dialog');
 }
 function banner(){
  if(document.getElementById('ps-banner'))return;
  const b=document.createElement('div');b.id='ps-banner';b.textContent='Pastry stock changed. ';
  const k=document.createElement('button');k.type='button';k.textContent='Refresh menu';k.onclick=()=>location.reload();b.appendChild(k);document.body.appendChild(b);
 }
 async function tick(){
  if(document.hidden)return;
  try{
   const r=await fetch(location.pathname+'?c1904_ps=1',{credentials:'same-origin',cache:'no-store'});
   if(!r.ok)return;const j=await r.json();if(!j||!j.on)return;
   state=j.items||{};paint();
   if(mismatch()){
    const empty=!form.querySelector('.cafe-line');
    if(empty&&!busy())location.reload();else banner();
   }
  }catch(e){}
 }
 paint();setInterval(tick,20000);document.addEventListener('visibilitychange',()=>{if(!document.hidden)tick()});
})();
</script>
		<?php
	},
	97
);
