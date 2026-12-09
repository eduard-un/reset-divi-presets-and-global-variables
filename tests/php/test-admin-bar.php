<?php
function rdp_test_admin_bar(): WP_Admin_Bar {
	require_once ABSPATH . WPINC . '/class-wp-admin-bar.php';
	return new WP_Admin_Bar();
}

function test_d5_menu_tree() {
	rdp_as_admin();
	$bar = rdp_test_admin_bar();
	RDP_Admin_Bar::add_nodes( $bar );
	foreach ( [ 'rdp-root', 'rdp-group-presets', 'rdp-group-variables', 'rdp-group-modes' ] as $id ) {
		rdp_assert_true( null !== $bar->get_node( $id ), "missing node $id" );
	}
	rdp_assert_same( 'rdp-group-variables', $bar->get_node( 'rdp-action-gv_gradients' )->parent );
	rdp_assert_same( 'rdp-group-modes', $bar->get_node( 'rdp-action-gv_modes' )->parent );
	rdp_assert_same( 'rdp-group-presets', $bar->get_node( 'rdp-action-d5_element_presets' )->parent );
	rdp_assert_same( null, $bar->get_node( 'rdp-action-d4_presets' ) );
}

function test_action_node_carries_hint() {
	rdp_as_admin();
	$bar = rdp_test_admin_bar();
	RDP_Admin_Bar::add_nodes( $bar );
	$all = $bar->get_node( 'rdp-action-gv_all' );
	rdp_assert_true( false !== strpos( $all->meta['class'], 'rdp-separated' ) );
	rdp_assert_true( false !== strpos( $all->title, 'data-rdp-shortcut=""' ) );
	rdp_assert_true( false !== strpos( $bar->get_node( 'rdp-action-d5_all_presets' )->meta['class'], 'rdp-separated' ) );
	rdp_assert_same( 'rdp-action', $bar->get_node( 'rdp-action-gv_colors' )->meta['class'] );
	rdp_assert_true( false !== strpos( $bar->get_node( 'rdp-root' )->title, 'data-rdp-shortcut="Alt+Shift+R"' ) );
}

function rdp_enqueue_as( callable $login, array $get = [] ): array {
	$orig = get_current_user_id();
	$old_get = $_GET;
	$login();
	add_filter( 'show_admin_bar', '__return_true' );
	try {
		$_GET = array_merge( $_GET, $get );
		$bar  = rdp_test_admin_bar();
		RDP_Admin_Bar::add_nodes( $bar );
		do_action( 'wp_enqueue_scripts' );
		$scripts = wp_scripts();
		return [
			'root'    => $bar->get_node( 'rdp-root' ),
			'ui'      => wp_script_is( 'rdp-ui', 'enqueued' ),
			'keys'    => wp_script_is( 'rdp-keys', 'registered' ),
			'data'    => (string) $scripts->get_data( 'rdp-ui', 'data' ),
			'before'  => implode( '', (array) $scripts->get_data( 'rdp-ui', 'before' ) ),
		];
	} finally {
		$_GET = $old_get;
		wp_dequeue_script( 'rdp-ui' );
		wp_dequeue_script( 'rdp-keys' );
		wp_deregister_script( 'rdp-ui' );
		wp_deregister_script( 'rdp-keys' );
		remove_filter( 'show_admin_bar', '__return_true' );
		wp_set_current_user( $orig );
	}
}

function test_no_menu_or_assets_for_editor() {
	$r = rdp_enqueue_as( 'rdp_as_editor' );
	rdp_assert_same( null, $r['root'] );
	rdp_assert_same( false, $r['ui'] );
}

function test_assets_enqueued_for_admin() {
	$r = rdp_enqueue_as( 'rdp_as_admin' );
	rdp_assert_same( true, $r['ui'] );
	rdp_assert_same( true, $r['keys'] );
	rdp_assert_true( false !== strpos( $r['data'], 'RDP_DATA' ) );
	rdp_assert_true( false !== strpos( $r['data'], 'Unsaved changes in the builder will be lost' ) );
}

function test_is_visual_builder_is_real_boolean() {
	$r = rdp_enqueue_as( 'rdp_as_admin' );
	rdp_assert_true( false !== strpos( $r['before'], 'RDP_DATA.isVisualBuilder = false;' ) );
	rdp_assert_true( false === strpos( $r['data'], 'isVisualBuilder' ) );
	$r = rdp_enqueue_as( 'rdp_as_admin', [ 'et_fb' => '1' ] );
	rdp_assert_true( false !== strpos( $r['before'], 'RDP_DATA.isVisualBuilder = true;' ) );
}

function test_v1_get_action_is_inert() {
	$orig = get_current_user_id();
	rdp_fixture_variables();
	rdp_as_admin();
	$nonce                = wp_create_nonce( 'reset_all_global_variables' );
	$_GET['action']       = 'reset_all_global_variables';
	$_GET['_wpnonce']     = $nonce;
	$_REQUEST['action']   = 'reset_all_global_variables';
	$_REQUEST['_wpnonce'] = $nonce;
	$stop = static function () {
		throw new RuntimeException( 'v1 handler redirected' );
	};
	add_filter( 'wp_redirect', $stop );
	$caught = null;
	try {
		// Re-firing the whole 'init' hook trips unrelated plugins' one-time registrations,
		// so run only what the v1 plugin class hooked there (nothing once it is removed).
		foreach ( $GLOBALS['wp_filter']['init']->callbacks as $callbacks ) {
			foreach ( $callbacks as $cb ) {
				$fn = $cb['function'];
				if ( is_array( $fn ) && is_object( $fn[0] ) && 'Reset_Divi_Presets' === get_class( $fn[0] ) ) {
					call_user_func( $fn );
				}
			}
		}
	} catch ( RuntimeException $e ) {
		$caught = $e->getMessage();
	}
	remove_filter( 'wp_redirect', $stop );
	unset( $_GET['action'], $_GET['_wpnonce'], $_REQUEST['action'], $_REQUEST['_wpnonce'] );
	wp_set_current_user( $orig );
	rdp_assert_same( null, $caught );
	rdp_assert_true( ! empty( get_option( 'et_divi_global_variables' ) ), 'variables were deleted' );
}
