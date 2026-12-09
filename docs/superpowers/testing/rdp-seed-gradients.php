<?php
/**
 * Manual-test helper: adds two test gradient variables (one archived, one active)
 * to et_divi_global_variables, merging with what's already there.
 *
 * Run: cd ~/Herd/d5 && wp eval-file wp-content/plugins/reset-divi-presets-and-global-variables-main/docs/superpowers/testing/rdp-seed-gradients.php
 */
defined( 'ABSPATH' ) || exit;

$o              = get_option( 'et_divi_global_variables', [] );
$o['gradients'] = array_merge(
	$o['gradients'] ?? [],
	[
		'gvid-rdptest1' => [ 'id' => 'gvid-rdptest1', 'label' => 'RDP test 1', 'value' => 'linear-gradient(#000,#fff)', 'status' => 'archived', 'variableType' => 'gradients' ],
		'gvid-rdptest2' => [ 'id' => 'gvid-rdptest2', 'label' => 'RDP test 2', 'value' => 'linear-gradient(#111,#eee)', 'status' => 'active', 'variableType' => 'gradients' ],
	]
);
update_option( 'et_divi_global_variables', $o, false );
echo 'Gradients now: ' . implode( ', ', array_keys( $o['gradients'] ) ) . "\n";
