<?php
function rdp_rest( string $method, string $route ): WP_REST_Response {
	rest_get_server();
	return rest_do_request( new WP_REST_Request( $method, $route ) );
}

function test_actions_list_in_d5_context() {
	rdp_assert_same(
		[ 'd5_element_presets', 'd5_group_presets', 'd5_all_presets', 'gv_colors', 'gv_fonts', 'gv_gradients', 'gv_images', 'gv_links', 'gv_numbers', 'gv_strings', 'gv_all', 'gv_modes', 'gv_groups' ],
		array_keys( RDP_Actions::all() )
	);
	rdp_assert_same( null, RDP_Actions::get( 'd4_presets' ) );
}

function test_rest_preview_shape() {
	rdp_fixture_presets();
	rdp_as_admin();
	$res  = rdp_rest( 'GET', '/rdp/v1/actions/d5_element_presets/preview' );
	$data = $res->get_data();
	rdp_assert_same( 200, $res->get_status() );
	rdp_assert_same( [ 'label' => 'Element presets', 'value' => 3 ], $data['counts'][0] );
	rdp_assert_same( [ 'presets.module', 'legacy.d4', 'cache' ], wp_list_pluck( $data['steps'], 'id' ) );
	rdp_assert_same( 'Pages using these presets will lose that styling.', $data['warning'] );
}

function test_rest_step_runs_and_reports() {
	rdp_fixture_variables();
	rdp_as_admin();
	$res = rdp_rest( 'POST', '/rdp/v1/actions/gv_gradients/steps/vars.gradients' );
	rdp_assert_same( 200, $res->get_status() );
	rdp_assert_same( [ 'ok' => true, 'step' => 'vars.gradients', 'removed' => 1 ], $res->get_data() );
	rdp_assert_same( false, array_key_exists( 'gradients', RDP_Store::get( 'global_variables' ) ) );
}

function test_rest_step_is_idempotent() {
	rdp_fixture_variables();
	rdp_as_admin();
	$first  = rdp_rest( 'POST', '/rdp/v1/actions/gv_gradients/steps/vars.gradients' );
	$second = rdp_rest( 'POST', '/rdp/v1/actions/gv_gradients/steps/vars.gradients' );
	rdp_assert_same( 200, $first->get_status() );
	rdp_assert_same( 200, $second->get_status() );
	rdp_assert_same( 0, $second->get_data()['removed'] );
}

function test_rest_unknown_action_or_step_404() {
	rdp_as_admin();
	$res = rdp_rest( 'GET', '/rdp/v1/actions/nope/preview' );
	rdp_assert_same( 404, $res->get_status() );
	rdp_assert_same( 'rdp_not_found', $res->get_data()['code'] );
	rdp_assert_same( 404, rdp_rest( 'POST', '/rdp/v1/actions/gv_all/steps/presets.module' )->get_status() );
}

function test_rest_requires_manage_options() {
	rdp_fixture_variables();
	$before = get_option( 'et_divi_global_variables' );
	rdp_as_editor();
	rdp_assert_same( 403, rdp_rest( 'GET', '/rdp/v1/actions/gv_all/preview' )->get_status() );
	rdp_assert_same( 403, rdp_rest( 'POST', '/rdp/v1/actions/gv_all/steps/vars.all' )->get_status() );
	rdp_assert_same( $before, get_option( 'et_divi_global_variables' ) );
}

function test_config_step_labels() {
	$colors = RDP_Actions::get( 'gv_colors' );
	rdp_assert_same( 'Removing color modes & groups', $colors['steps'][1]['label'] );
	$fonts = RDP_Actions::get( 'gv_fonts' );
	rdp_assert_same( 'Removing fonts modes & groups', $fonts['steps'][1]['label'] );
}

function test_rest_preview_counts_include_modes_and_groups() {
	rdp_as_admin();
	update_option( 'et_divi_variable_configuration', [
		'colors' => [ 'defaultModeId' => 'vm-a', 'modes' => [ [ 'id' => 'vm-a', 'definitions' => [] ] ] ],
		'fonts'  => [ 'groups' => [ [ 'id' => 'vg-1', 'label' => 'A' ], [ 'id' => 'vg-2', 'label' => 'B' ] ] ],
	], false );
	$colors = rdp_rest( 'GET', '/rdp/v1/actions/gv_colors/preview' )->get_data()['counts'];
	rdp_assert_true( in_array( [ 'label' => 'Colors: modes', 'value' => 1 ], $colors, true ) );
	rdp_assert_same( 1, array_sum( wp_list_pluck( $colors, 'value' ) ) );
	$fonts = rdp_rest( 'GET', '/rdp/v1/actions/gv_fonts/preview' )->get_data()['counts'];
	rdp_assert_true( in_array( [ 'label' => 'Fonts: groups', 'value' => 2 ], $fonts, true ) );
	$all = rdp_rest( 'GET', '/rdp/v1/actions/gv_all/preview' )->get_data()['counts'];
	rdp_assert_true( in_array( [ 'label' => 'Variable modes', 'value' => 1 ], $all, true ) );
	rdp_assert_true( in_array( [ 'label' => 'Variable groups', 'value' => 2 ], $all, true ) );
}

function test_rest_cache_step_failure_returns_500() {
	rdp_as_admin();
	$boom = static function () {
		throw new RuntimeException( 'cache boom' );
	};
	add_action( 'rdp_caches_cleared', $boom );
	try {
		$res = rdp_rest( 'POST', '/rdp/v1/actions/gv_gradients/steps/cache' );
	} finally {
		remove_action( 'rdp_caches_cleared', $boom );
	}
	rdp_assert_same( 500, $res->get_status() );
	rdp_assert_same( 'rdp_step_failed', $res->get_data()['code'] );
}
