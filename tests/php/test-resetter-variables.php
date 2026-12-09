<?php
function rdp_fixture_variables() {
	$opts = get_option( 'et_divi' );
	$opts = is_array( $opts ) ? $opts : [];
	$opts['divi_color_palette'] = '#111|#222';
	update_option( 'et_divi', $opts );
	update_option( 'et_divi_global_variables', [
		'numbers'   => [ 'gvid-n1' => [ 'id' => 'gvid-n1', 'value' => '10px', 'status' => 'active' ], 'gvid-n2' => [ 'id' => 'gvid-n2', 'value' => '2', 'status' => 'archived' ] ],
		'gradients' => [ 'gvid-g1' => [ 'id' => 'gvid-g1', 'value' => 'x', 'status' => 'archived' ] ],
		'fonts'     => [ 'gvid-f1' => [ 'id' => 'gvid-f1', 'value' => 'Inter', 'status' => 'active' ] ],
	], false );
	RDP_Store::theme_set( 'et_global_data', [ 'global_colors' => [
		'gcid-a' => [ 'id' => 'gcid-a', 'color' => '#000', 'status' => 'active' ],
		'gcid-b' => [ 'id' => 'gcid-b', 'color' => '#111', 'status' => 'inactive' ],
	] ] );
	RDP_Store::theme_set( 'et_global_colors', [ 'gcid-old' => [ 'color' => '#fff' ] ] );
	update_option( 'et_divi_variable_configuration', [
		'numbers' => [ 'defaultModeId' => 'vm-desk', 'modes' => [
			[ 'id' => 'vm-desk', 'enabled' => true, 'definitions' => [ 'gvid-n1' => '12px', 'gvid-gone' => '1px' ] ],
			[ 'id' => 'vm-mob',  'enabled' => true, 'definitions' => [ 'gvid-n1' => '8px' ] ],
		], 'groups' => [ [ 'id' => 'vg-sp', 'label' => 'Spacing', 'variableIds' => [ 'gvid-n1' ] ] ] ],
		'colors'  => [ 'defaultModeId' => 'vm-light', 'modes' => [
			[ 'id' => 'vm-light', 'enabled' => true, 'definitions' => [ 'gcid-a' => '#222', 'gcid-primary-color' => '#f00' ] ],
		], 'groups' => [] ],
	], false );
}

function test_remove_variable_type_removes_archived_too() {
	rdp_fixture_variables();
	rdp_assert_same( 1, RDP_Resetter::remove_variable_type( 'gradients' ) );
	$vars = RDP_Store::get( 'global_variables' );
	rdp_assert_same( false, array_key_exists( 'gradients', $vars ) );
	rdp_assert_same( 2, count( $vars['numbers'] ) );
}

function test_remove_variable_type_rejects_unknown_and_colors() {
	foreach ( [ 'colors', 'bogus' ] as $type ) {
		$thrown = false;
		try {
			RDP_Resetter::remove_variable_type( $type );
		} catch ( InvalidArgumentException $e ) {
			$thrown = true;
		}
		rdp_assert_true( $thrown, $type );
	}
}

function test_remove_colors_empties_but_keeps_key_and_drops_legacy() {
	rdp_fixture_variables();
	rdp_assert_same( 2, RDP_Resetter::remove_colors() );
	rdp_assert_same( [ 'global_colors' => [] ], RDP_Store::theme_get( 'et_global_data' ) );
	rdp_assert_same( null, RDP_Store::theme_get( 'et_global_colors' ) );
	rdp_assert_same( '#111|#222', RDP_Store::theme_get( 'divi_color_palette' ) );
}

function test_colors_do_not_reconvert_after_reset() {
	rdp_fixture_variables();
	RDP_Resetter::remove_colors();
	$class = '\ET\Builder\Packages\GlobalData\GlobalData';
	if ( class_exists( $class ) ) {
		$class::maybe_convert_global_colors_data();
	}
	$data = RDP_Store::theme_get( 'et_global_data' );
	rdp_assert_same( [], $data['global_colors'] );
}

function test_remove_all_variables() {
	rdp_fixture_variables();
	rdp_assert_same( 6, RDP_Resetter::remove_all_variables() );
	rdp_assert_same( false, get_option( 'et_divi_global_variables' ) );
	rdp_assert_same( [ 'global_colors' => [] ], RDP_Store::theme_get( 'et_global_data' ) );
}

function test_remove_type_configuration() {
	rdp_fixture_variables();
	rdp_assert_same( 3, RDP_Resetter::remove_type_configuration( 'numbers' ) );
	$config = RDP_Store::get( 'variable_configuration' );
	rdp_assert_same( [ 'colors' ], array_keys( $config ) );
}

function test_remove_all_configuration() {
	rdp_fixture_variables();
	rdp_assert_same( 4, RDP_Resetter::remove_all_configuration() );
	rdp_assert_same( false, get_option( 'et_divi_variable_configuration' ) );
}

function test_remove_modes_keeps_groups() {
	rdp_fixture_variables();
	rdp_assert_same( 3, RDP_Resetter::remove_modes() );
	$config = RDP_Store::get( 'variable_configuration' );
	rdp_assert_same( [ 'numbers' ], array_keys( $config ) );
	rdp_assert_same( [ 'groups' ], array_keys( $config['numbers'] ) );
	rdp_assert_same( 1, count( $config['numbers']['groups'] ) );
}

function test_remove_groups_keeps_modes() {
	rdp_fixture_variables();
	rdp_assert_same( 1, RDP_Resetter::remove_groups() );
	$config = RDP_Store::get( 'variable_configuration' );
	rdp_assert_same( 2, count( $config['numbers']['modes'] ) );
	rdp_assert_same( false, array_key_exists( 'groups', $config['numbers'] ) );
}

function test_bake_writes_default_mode_values() {
	rdp_fixture_variables();
	rdp_assert_same( 2, RDP_Resetter::bake_default_modes() );
	$vars   = RDP_Store::get( 'global_variables' );
	$colors = RDP_Store::theme_get( 'et_global_data' );
	rdp_assert_same( '12px', $vars['numbers']['gvid-n1']['value'] );
	rdp_assert_same( '#222', $colors['global_colors']['gcid-a']['color'] );
}

function test_bake_skips_missing_and_customizer_ids() {
	rdp_fixture_variables();
	rdp_assert_same( 2, RDP_Resetter::count_bakeable() );
	RDP_Resetter::bake_default_modes();
	$vars   = RDP_Store::get( 'global_variables' );
	$colors = RDP_Store::theme_get( 'et_global_data' );
	rdp_assert_same( false, isset( $vars['numbers']['gvid-gone'] ) );
	rdp_assert_same( false, isset( $colors['global_colors']['gcid-primary-color'] ) );
	rdp_assert_same( 0, RDP_Resetter::count_bakeable() );
}

function test_counts() {
	rdp_fixture_variables();
	rdp_assert_same( [ 'active' => 1, 'archived' => 1 ], RDP_Resetter::count_variables( 'numbers' ) );
	rdp_assert_same( [ 'active' => 1, 'archived' => 1 ], RDP_Resetter::count_variables( 'colors' ) );
	rdp_assert_same( 3, RDP_Resetter::count_modes() );
	rdp_assert_same( 1, RDP_Resetter::count_groups() );
}

function test_variable_steps_when_options_missing_return_zero() {
	delete_option( 'et_divi_global_variables' );
	delete_option( 'et_divi_variable_configuration' );
	RDP_Store::theme_unset( 'et_global_data' );
	RDP_Store::theme_unset( 'et_global_colors' );
	rdp_assert_same( 0, RDP_Resetter::remove_colors() );
	foreach ( RDP_Resetter::TYPES as $type ) {
		if ( 'colors' !== $type ) {
			rdp_assert_same( 0, RDP_Resetter::remove_variable_type( $type ) );
		}
		rdp_assert_same( 0, RDP_Resetter::remove_type_configuration( $type ) );
		rdp_assert_same( [ 'active' => 0, 'archived' => 0 ], RDP_Resetter::count_variables( $type ) );
	}
	rdp_assert_same( 0, RDP_Resetter::remove_all_variables() );
	rdp_assert_same( 0, RDP_Resetter::remove_all_configuration() );
	rdp_assert_same( 0, RDP_Resetter::bake_default_modes() );
	rdp_assert_same( 0, RDP_Resetter::remove_modes() );
	rdp_assert_same( 0, RDP_Resetter::remove_groups() );
	rdp_assert_same( 0, RDP_Resetter::count_modes() );
	rdp_assert_same( 0, RDP_Resetter::count_groups() );
	rdp_assert_same( 0, RDP_Resetter::count_bakeable() );
}
