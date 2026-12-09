<?php
$DRY = isset($DRY) ? $DRY : true;
$d = WP_PLUGIN_DIR . '/1904-core';
$RUG = '<rect x="5" y="4" width="14" height="16" rx="1.5"/><path d="M8 8h8M8 12h8M8 16h8M5 4 3.5 2.5M19 4l1.5-1.5M5 20l-1.5 1.5M19 20l1.5 1.5"/>';
$CHK = "\tif ( 'Rug' === \$vehicle ) {\n\t\t\$has = false;\n\t\tforeach ( \$ids as \$id ) {\n\t\t\t\$w = c1904_wash_type( (int) \$id );\n\t\t\tif ( \$w && c1904_is_rug( \$w ) ) {\n\t\t\t\t\$has = true;\n\t\t\t}\n\t\t}\n\t\tif ( ! \$has ) {\n\t\t\treturn new WP_Error( 'c1904_field', 'Pick the rug size for a rug-only visit.' );\n\t\t}\n\t}\n";
$R = "\treturn c1904_resolve_items( \$ids, \$agreed, \$need_amounts );";
$ops = array(
 'includes/vehicles.php' => array(
  array("'Scooter', 'Bike' );", "'Scooter', 'Bike', 'Rug' );"),
  array("\t\t'Bike' => 'Motorbikes and bicycles',\n", "\t\t'Bike' => 'Motorbikes and bicycles',\n\t\t'Rug' => 'Rugs on their own (wash only)',\n"),
 ),
 'includes/ui.php' => array(
  array("\t\t'Bus'      => '<rect", "\t\t'Rug'      => '$RUG',\n\t\t'Bus'      => '<rect"),
 ),
 'includes/washes.php' => array(
  array($R, $CHK . $R),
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
  if (!$DRY) { copy("$d/$f", "$d/$f.bak-v022"); file_put_contents("$d/$f", $n); }
}
echo implode("\n", $out);
