<?php
/**
 * Manual-test helper: prints the state of every option the v2 resets touch.
 *
 * Run: cd ~/Herd/d5 && wp eval-file wp-content/plugins/reset-divi-presets-and-global-variables-main/docs/superpowers/testing/rdp-check-state.php
 */
defined( 'ABSPATH' ) || exit;

global $wpdb;

echo "== Counts ==\n";
echo 'Element presets:      ' . RDP_Resetter::count_d5_presets( 'module' ) . "\n";
echo 'Option group presets: ' . RDP_Resetter::count_d5_presets( 'group' ) . "\n";
$vars = get_option( 'et_divi_global_variables', [] );
$grad = is_array( $vars ) ? ( $vars['gradients'] ?? null ) : null;
echo 'Gradient ids:         ' . ( null === $grad ? '(gradients key absent)' : implode( ', ', array_keys( $grad ) ) ) . "\n";

echo "\n== Options (false = deleted) ==\n";
foreach ( [
	'et_divi_builder_global_presets_d5',
	'et_divi_global_variables',
	'et_divi_variable_configuration',
	'et_divi_builder_global_presets_ng',
	'et_divi_builder_global_presets_history_ng',
] as $name ) {
	$v = get_option( $name );
	echo str_pad( $name, 44 ) . ( false === $v ? 'false' : 'PRESENT (' . strlen( maybe_serialize( $v ) ) . ' bytes)' ) . "\n";
}

$like = $wpdb->esc_like( 'et_divi_builder_presets_history_' ) . '%';
echo str_pad( 'et_divi_builder_presets_history_* rows', 44 ) . $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name LIKE %s", $like ) ) . "\n";

$divi = get_option( 'et_divi', [] );
$gd   = $divi['et_global_data'] ?? null;
if ( [ 'global_colors' => [] ] === $gd ) {
	$gd_text = "['global_colors' => []]  (empty, as expected after Reset All)";
} elseif ( is_array( $gd ) && isset( $gd['global_colors'] ) && is_array( $gd['global_colors'] ) ) {
	$gd_text = count( $gd['global_colors'] ) . ' global colors';
} else {
	$gd_text = wp_json_encode( $gd );
}
echo str_pad( "et_divi['et_global_data']", 44 ) . $gd_text . "\n";
