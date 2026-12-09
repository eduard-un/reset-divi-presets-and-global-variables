<?php
function rdp_customizer_defaults(): array {
	return [
		'accent_color'           => '#2ea3f2',
		'secondary_accent_color' => '#2ea3f2',
		'header_color'           => '#666666',
		'font_color'             => '#666666',
		'link_color'             => '#2ea3f2',
	];
}

function test_customizer_colors_count_and_restore() {
	RDP_Store::theme_set( 'accent_color', '#333333' );
	RDP_Store::theme_set( 'secondary_accent_color', '#2ea3f2' );
	RDP_Store::theme_set( 'header_color', '#ABCDEF' );
	RDP_Store::theme_set( 'font_color', '#666666' );
	RDP_Store::theme_set( 'link_color', '#2ea3f2' );
	rdp_assert_same( 2, RDP_Resetter::count_customizer_colors_to_restore() );
	rdp_assert_same( 2, RDP_Resetter::restore_customizer_colors() );
	foreach ( rdp_customizer_defaults() as $key => $default ) {
		rdp_assert_same( $default, RDP_Store::theme_get( $key ), $key );
	}
}

function test_customizer_colors_restore_all_five_and_is_idempotent() {
	foreach ( array_keys( rdp_customizer_defaults() ) as $key ) {
		RDP_Store::theme_set( $key, '#123456' );
	}
	rdp_assert_same( 5, RDP_Resetter::count_customizer_colors_to_restore() );
	rdp_assert_same( 5, RDP_Resetter::restore_customizer_colors() );
	rdp_assert_same( 0, RDP_Resetter::count_customizer_colors_to_restore() );
	rdp_assert_same( 0, RDP_Resetter::restore_customizer_colors() );
}

function test_customizer_colors_uppercase_default_counts_as_default() {
	foreach ( rdp_customizer_defaults() as $key => $default ) {
		RDP_Store::theme_set( $key, strtoupper( $default ) );
	}
	RDP_Store::theme_set( 'accent_color', '  #2EA3F2 ' );
	rdp_assert_same( 0, RDP_Resetter::count_customizer_colors_to_restore() );
	rdp_assert_same( 0, RDP_Resetter::restore_customizer_colors() );
	rdp_assert_same( '#2EA3F2', RDP_Store::theme_get( 'link_color' ) );
}

function test_customizer_colors_missing_is_default_non_string_is_restored() {
	foreach ( rdp_customizer_defaults() as $key => $default ) {
		RDP_Store::theme_set( $key, $default );
	}
	$opts = get_option( 'et_divi' );
	unset( $opts['font_color'] );
	update_option( 'et_divi', $opts );
	RDP_Store::theme_set( 'link_color', [ 'x' ] );
	rdp_assert_same( 1, RDP_Resetter::count_customizer_colors_to_restore() );
	rdp_assert_same( 1, RDP_Resetter::restore_customizer_colors() );
	rdp_assert_same( null, RDP_Store::theme_get( 'font_color' ) );
	rdp_assert_same( false, array_key_exists( 'font_color', get_option( 'et_divi' ) ) );
	rdp_assert_same( '#2ea3f2', RDP_Store::theme_get( 'link_color' ) );
}

function test_customizer_restore_leaves_fonts_and_palette() {
	RDP_Store::theme_set( 'heading_font', 'Roboto' );
	RDP_Store::theme_set( 'body_font', 'Lato' );
	RDP_Store::theme_set( 'divi_color_palette', '#111|#222' );
	RDP_Store::theme_set( 'accent_color', '#333333' );
	RDP_Resetter::restore_customizer_colors();
	rdp_assert_same( 'Roboto', RDP_Store::theme_get( 'heading_font' ) );
	rdp_assert_same( 'Lato', RDP_Store::theme_get( 'body_font' ) );
	rdp_assert_same( '#111|#222', RDP_Store::theme_get( 'divi_color_palette' ) );
}

function test_gv_all_step_ids_include_customizer_colors() {
	$ids = array_map( static function ( $s ) { return $s['id']; }, RDP_Actions::get( 'gv_all' )['steps'] );
	rdp_assert_same( [ 'vars.all', 'config.all', 'colors.customizer', 'cache' ], $ids );
	$colors_ids = array_map( static function ( $s ) { return $s['id']; }, RDP_Actions::get( 'gv_colors' )['steps'] );
	rdp_assert_same( false, in_array( 'colors.customizer', $colors_ids, true ) );
}

function test_rest_gv_all_colors_customizer_step_restores_defaults() {
	foreach ( rdp_customizer_defaults() as $key => $default ) {
		RDP_Store::theme_set( $key, $default );
	}
	RDP_Store::theme_set( 'accent_color', '#333333' );
	RDP_Store::theme_set( 'header_color', '#ABCDEF' );
	rdp_as_admin();
	$res = rdp_rest( 'POST', '/rdp/v1/actions/gv_all/steps/colors.customizer' );
	rdp_assert_same( 200, $res->get_status() );
	rdp_assert_same( [ 'ok' => true, 'step' => 'colors.customizer', 'removed' => 2 ], $res->get_data() );
	rdp_assert_same( '#2ea3f2', RDP_Store::theme_get( 'accent_color' ) );
	rdp_assert_same( '#666666', RDP_Store::theme_get( 'header_color' ) );
}

function test_gv_all_preview_theme_colors_row_follows_defaults() {
	rdp_as_admin();
	foreach ( rdp_customizer_defaults() as $key => $default ) {
		RDP_Store::theme_set( $key, $default );
	}
	$labels = wp_list_pluck( rdp_rest( 'GET', '/rdp/v1/actions/gv_all/preview' )->get_data()['counts'], 'label' );
	rdp_assert_same( false, in_array( 'Theme colors reset to defaults', $labels, true ) );
	RDP_Store::theme_set( 'accent_color', '#333333' );
	$counts = rdp_rest( 'GET', '/rdp/v1/actions/gv_all/preview' )->get_data()['counts'];
	rdp_assert_true( in_array( [ 'label' => 'Theme colors reset to defaults', 'value' => 1 ], $counts, true ) );
}
