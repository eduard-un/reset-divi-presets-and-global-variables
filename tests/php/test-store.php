<?php
function test_store_name_uses_divi_shortname() {
	rdp_assert_same( 'et_divi_global_variables', RDP_Store::name( 'global_variables' ) );
}
function test_store_decodes_all_shapes() {
	$data = [ 'numbers' => [ 'gvid-a' => [ 'id' => 'gvid-a', 'value' => '1' ] ] ];
	$object = json_decode( wp_json_encode( $data ) );
	foreach ( [ $data, $object, serialize( $data ), serialize( serialize( $data ) ), wp_json_encode( $data ) ] as $raw ) {
		update_option( 'et_divi_global_variables', $raw, false );
		rdp_assert_same( $data, RDP_Store::get( 'global_variables' ) );
	}
	delete_option( 'et_divi_global_variables' );
	rdp_assert_same( [], RDP_Store::get( 'global_variables' ) );
	update_option( 'et_divi_global_variables', '', false );
	rdp_assert_same( [], RDP_Store::get( 'global_variables' ) );
}
function test_store_set_writes_array() {
	RDP_Store::set( 'variable_configuration', [ 'colors' => [] ] );
	rdp_assert_same( [ 'colors' => [] ], get_option( 'et_divi_variable_configuration' ) );
}
function test_store_delete_prefixed_only_matches_prefix() {
	// Live sites may already hold history rows; clear them inside the test transaction (rolled back).
	RDP_Store::delete_prefixed( 'builder_presets_history_item_' );
	update_option( 'et_divi_builder_presets_history_item_0', 'x', false );
	update_option( 'et_divi_builder_presets_history_item_12', 'x', false );
	update_option( 'et_divi_builder_presets_history_meta', 'keep', false );
	rdp_assert_same( 2, RDP_Store::delete_prefixed( 'builder_presets_history_item_' ) );
	rdp_assert_same( false, get_option( 'et_divi_builder_presets_history_item_0' ) );
	rdp_assert_same( 'keep', get_option( 'et_divi_builder_presets_history_meta' ) );
}
function test_store_theme_keys() {
	RDP_Store::theme_set( 'rdp_probe', [ 'a' => 1 ] );
	rdp_assert_same( [ 'a' => 1 ], RDP_Store::theme_get( 'rdp_probe' ) );
	rdp_assert_true( RDP_Store::theme_unset( 'rdp_probe' ) );
	rdp_assert_same( null, RDP_Store::theme_get( 'rdp_probe' ) );
	rdp_assert_true( is_array( get_option( 'et_divi' ) ) );
}
function test_store_theme_set_syncs_divi_global() {
	global $et_theme_options;
	$saved = $et_theme_options;
	$et_theme_options = is_array( $et_theme_options ) ? $et_theme_options : [];
	try {
		RDP_Store::theme_set( 'rdp_probe', 'x' );
		rdp_assert_same( 'x', $GLOBALS['et_theme_options']['rdp_probe'] );
		rdp_assert_true( RDP_Store::theme_unset( 'rdp_probe' ) );
		rdp_assert_same( false, array_key_exists( 'rdp_probe', $GLOBALS['et_theme_options'] ) );
	} finally {
		$et_theme_options = $saved;
	}
}
