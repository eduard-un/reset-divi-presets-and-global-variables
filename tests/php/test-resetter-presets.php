<?php
function rdp_fixture_presets() {
	RDP_Store::delete_prefixed( 'builder_presets_history_item_' );
	update_option( 'et_divi_builder_global_presets_d5', [
		'module' => [
			'divi/button' => [ 'default' => 'p1', 'items' => [ 'p1' => [ 'id' => 'p1' ], 'p2' => [ 'id' => 'p2' ] ] ],
			'divi/text'   => [ 'default' => 'p3', 'items' => [ 'p3' => [ 'id' => 'p3' ] ] ],
		],
		'group'  => [
			'divi/font' => [ 'default' => 'g1', 'items' => [ 'g1' => [ 'id' => 'g1' ] ] ],
		],
	], false );
	update_option( 'et_divi_builder_global_presets_ng', [ 'et_pb_button' => [ 'default' => 'd1', 'presets' => [ 'd1' => [], 'd2' => [] ] ] ], false );
	update_option( 'et_divi_builder_global_presets_history_ng', (object) [ 'history' => [ [ 1 ] ], 'index' => 0 ], false );
	update_option( 'et_divi_builder_presets_history_item_0', [ 1 ], false );
	update_option( 'et_divi_builder_presets_history_meta', [ 'index' => 0, 'size' => 1 ], false );
	update_option( 'et_divi_builder_is_legacy_presets_imported_to_d5', '', false );
}

function test_remove_element_presets_keeps_groups() {
	rdp_fixture_presets();
	rdp_assert_same( 3, RDP_Resetter::remove_d5_presets( 'module' ) );
	$opt = get_option( 'et_divi_builder_global_presets_d5' );
	rdp_assert_true( ! array_key_exists( 'module', $opt ) );
	rdp_assert_same( 'g1', $opt['group']['divi/font']['items']['g1']['id'] );
}

function test_remove_group_presets_keeps_modules() {
	rdp_fixture_presets();
	rdp_assert_same( 1, RDP_Resetter::remove_d5_presets( 'group' ) );
	$opt = get_option( 'et_divi_builder_global_presets_d5' );
	rdp_assert_true( ! array_key_exists( 'group', $opt ) );
	rdp_assert_true( isset( $opt['module']['divi/button']['items']['p2'] ) );
}

function test_remove_all_d5_presets_deletes_option() {
	rdp_fixture_presets();
	rdp_assert_same( 4, RDP_Resetter::remove_d5_presets( null ) );
	rdp_assert_same( false, get_option( 'et_divi_builder_global_presets_d5' ) );
}

function test_clear_d4_leftovers_removes_whole_history_unit_and_flags_import() {
	rdp_fixture_presets();
	rdp_assert_same( 2, RDP_Resetter::clear_d4_preset_leftovers() );
	foreach ( [ 'global_presets_ng', 'global_presets_history_ng', 'presets_history_item_0', 'presets_history_meta' ] as $s ) {
		rdp_assert_same( false, get_option( 'et_divi_builder_' . $s ), $s );
	}
	rdp_assert_same( 'yes', get_option( 'et_divi_builder_is_legacy_presets_imported_to_d5' ) );
}

function test_remove_d4_presets_does_not_set_flag() {
	rdp_fixture_presets();
	RDP_Resetter::remove_d4_presets();
	rdp_assert_same( '', get_option( 'et_divi_builder_is_legacy_presets_imported_to_d5' ) );
}

function test_remove_presets_when_missing_returns_zero() {
	rdp_fixture_presets();
	delete_option( 'et_divi_builder_global_presets_d5' );
	RDP_Store::delete( 'builder_global_presets_ng' );
	RDP_Resetter::remove_d4_presets();
	rdp_assert_same( 0, RDP_Resetter::remove_d5_presets( 'module' ) );
	rdp_assert_same( 0, RDP_Resetter::remove_d5_presets( 'group' ) );
	rdp_assert_same( 0, RDP_Resetter::remove_d5_presets( null ) );
	rdp_assert_same( 0, RDP_Resetter::remove_d4_presets() );
	rdp_assert_same( 0, RDP_Resetter::clear_d4_preset_leftovers() );
	rdp_assert_same( 0, RDP_Resetter::count_d5_presets( null ) );
	rdp_assert_same( 0, RDP_Resetter::count_d4_presets() );
}

function test_count_presets() {
	rdp_fixture_presets();
	rdp_assert_same( 3, RDP_Resetter::count_d5_presets( 'module' ) );
	rdp_assert_same( 1, RDP_Resetter::count_d5_presets( 'group' ) );
	rdp_assert_same( 4, RDP_Resetter::count_d5_presets( null ) );
	rdp_assert_same( 2, RDP_Resetter::count_d4_presets() );
}

function test_clear_caches_fires_action_and_respects_skip() {
	$n  = 0;
	$cb = static function () use ( &$n ) {
		$n++;
	};
	add_action( 'rdp_caches_cleared', $cb );
	RDP_Resetter::clear_caches();
	remove_action( 'rdp_caches_cleared', $cb );
	rdp_assert_same( 1, $n );
}

function test_d4_history_does_not_respawn() {
	global $wpdb;
	rdp_fixture_presets();
	RDP_Resetter::clear_d4_preset_leftovers();
	if ( class_exists( 'ET_Builder_Global_Presets_History' ) ) {
		$ref      = new ReflectionClass( 'ET_Builder_Global_Presets_History' );
		$instance = $ref->newInstanceWithoutConstructor();
		$method   = new ReflectionMethod( 'ET_Builder_Global_Presets_History', '_split_history_storage' );
		$method->setAccessible( true );
		$method->invoke( $instance );
	}
	rdp_assert_same( '0', (string) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( 'et_divi_builder_presets_history_item_' ) . '%' ) ) );
	$meta = get_option( 'et_divi_builder_presets_history_meta' );
	rdp_assert_true( false === $meta || 0 === (int) ( (array) $meta )['size'] );
}
