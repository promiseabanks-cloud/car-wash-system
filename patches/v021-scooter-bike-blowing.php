<?php
// Draft v0.21.0: Scooter + Bike vehicle types, Blowing service. Set $DRY=true to check only (no writes).
$DRY = isset($DRY) ? $DRY : true;
$d = WP_PLUGIN_DIR . '/1904-core';
$SCO = '<path d="M7.7 17h8.6M18.5 17 15.8 5.5M13.8 5.5h4"/><circle cx="5.5" cy="17" r="2.2"/><circle cx="18.5" cy="17" r="2.2"/>';
$BIK = '<path d="M5.5 16.5 9 9h6l3.5 7.5M9 9l3 7.5L15 9M8 7h2.5M15 9l-1-3h2"/><circle cx="5.5" cy="16.5" r="3"/><circle cx="18.5" cy="16.5" r="3"/>';
$NOR = "in_array( \$vehicle, array( 'Maruwa', 'Scooter', 'Bike' ), true )";
$ops = array(
 'includes/vehicles.php' => array(
  array("'Truck', 'Maruwa' );", "'Truck', 'Maruwa', 'Scooter', 'Bike' );"),
  array("\t\t'Maruwa' => 'Tricycles (normal wash only)',\n", "\t\t'Maruwa' => 'Tricycles (normal wash only)',\n\t\t'Scooter' => 'Scooters and mopeds',\n\t\t'Bike' => 'Motorbikes and bicycles',\n"),
  array("Truck|Maruwa|Bus or truck", "Truck|Maruwa|Scooter|Bike|Bus or truck"),
 ),
 'includes/ui.php' => array(
  array("\t\t'Bus'      => '<rect", "\t\t'Scooter'  => '$SCO',\n\t\t'Bike'     => '$BIK',\n\t\t'Bus'      => '<rect"),
  array("( 'Maruwa' === \$vehicle ? ' hidden' : '' )", "( $NOR ? ' hidden' : '' )"),
  array("( \$rugs && 'Maruwa' !== \$vehicle )", "( \$rugs && ! $NOR )"),
 ),
 'includes/washes.php' => array(
  array("c1904_is_rug( \$w ) && 'Maruwa' === \$vehicle ) {\n\t\t\treturn new WP_Error( 'c1904_field', 'A Maruwa only has the normal wash. Remove the rug.' );",
        "c1904_is_rug( \$w ) && $NOR ) {\n\t\t\treturn new WP_Error( 'c1904_field', 'Rugs are not offered for a ' . \$vehicle . '. Remove the rug.' );"),
 ),
 'assets/app.js' => array(
  array("rh.hidden = veh === 'Maruwa';", "rh.hidden = ['Maruwa', 'Scooter', 'Bike'].indexOf(veh) > -1;"),
 ),
);
$out = array();
foreach ($ops as $f => $list) {
  $c = file_get_contents("$d/$f"); $n = $c;
  foreach ($list as $i => $o) {
    $cnt = substr_count($n, $o[0]);
    $out[] = "$f #$i matches=$cnt";
    if ($cnt !== 1) { $out[] = 'ABORT'; echo implode("\n", $out); return; }
    $n = str_replace($o[0], $o[1], $n);
  }
  if (!$DRY) { copy("$d/$f", "$d/$f.bak-v021"); file_put_contents("$d/$f", $n); if (function_exists('opcache_invalidate')) opcache_invalidate("$d/$f", true); }
}
// prices
global $wpdb; $t = $wpdb->base_prefix . '1904_wash_types';
$tpl = $wpdb->get_row("SELECT * FROM $t WHERE name='Normal wash' AND vehicle='Maruwa'", ARRAY_A);
$want = array(array('Normal wash','Scooter',1500),array('Normal wash','Bike',1500),array('Blowing','Sedan',1000),array('Blowing','SUV',1500),array('Blowing','SUV plus',1500));
foreach ($want as $w) {
  $has = $wpdb->get_var($wpdb->prepare("SELECT id FROM $t WHERE name=%s AND vehicle=%s", $w[0], $w[1]));
  $out[] = "price {$w[0]} / {$w[1]} = {$w[2]} " . ($has ? 'exists' : 'will add');
  if ($has || $DRY || !$tpl) continue;
  $r = $tpl; unset($r['id']); $r['name'] = $w[0]; $r['vehicle'] = $w[1]; $r['price'] = $w[2]; $r['price_max'] = 0;
  if (isset($r['description'])) $r['description'] = '';
  $wpdb->insert($t, $r);
}
$out[] = $tpl ? 'template row ok' : 'NO TEMPLATE';
if (!$DRY && defined('C1904_VERSION')) $out[] = 'remember: bump version string in 1904-core.php';
echo implode("\n", $out);
