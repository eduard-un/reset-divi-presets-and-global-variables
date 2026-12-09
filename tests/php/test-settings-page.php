<?php
function rdp_settings_post( array $map ): array {
	return [ 'rdp_shortcuts' => $map ];
}

function test_settings_save_ok() {
	$uid = rdp_as_admin();
	$url = RDP_Settings_Page::process_save( rdp_settings_post( [ 'palette' => 'Alt+Shift+R', 'gv_all' => 'Alt+Shift+V' ] ) );
	rdp_assert_true( false !== strpos( $url, 'rdp_saved=1' ), $url );
	rdp_assert_true( false !== strpos( $url, 'page=reset-divi-presets' ), $url );
	rdp_assert_same( 'Alt+Shift+V', RDP_Shortcuts::for_user( $uid )['gv_all'] );
}

function test_settings_save_invalid_reports_field() {
	rdp_as_admin();
	$url = RDP_Settings_Page::process_save( rdp_settings_post( [ 'gv_all' => 'Shift+V' ] ) );
	rdp_assert_true( false !== strpos( $url, 'rdp_error=rdp_invalid_shortcut' ), $url );
	rdp_assert_true( false !== strpos( $url, 'rdp_field=gv_all' ), $url );
}

function test_settings_save_duplicate_reports_field() {
	rdp_as_admin();
	$url = RDP_Settings_Page::process_save( rdp_settings_post( [ 'palette' => 'Alt+Shift+R', 'gv_all' => 'Alt+Shift+V', 'gv_colors' => 'Alt+Shift+V' ] ) );
	rdp_assert_true( false !== strpos( $url, 'rdp_error=rdp_duplicate_shortcut' ), $url );
	// The offending id is whichever duplicate comes later in registry order.
	rdp_assert_true( false !== strpos( $url, 'rdp_field=gv_colors' ) || false !== strpos( $url, 'rdp_field=gv_all' ), $url );
}

function test_settings_save_denied_for_editor() {
	rdp_as_editor();
	$thrower = static function () {
		return static function () {
			throw new RuntimeException( 'wp_die_called' );
		};
	};
	add_filter( 'wp_die_handler', $thrower );
	$caught = '';
	try {
		RDP_Settings_Page::process_save( rdp_settings_post( [ 'gv_all' => 'Alt+Shift+V' ] ) );
	} catch ( RuntimeException $e ) {
		$caught = $e->getMessage();
	} finally {
		remove_filter( 'wp_die_handler', $thrower );
	}
	rdp_assert_same( 'wp_die_called', $caught );
}

function test_settings_menu_registered_and_assets() {
	rdp_as_admin();
	rdp_assert_true( false !== has_action( 'admin_post_rdp_save_shortcuts' ) );
	rdp_assert_true( false !== has_action( 'admin_post_rdp_reset_shortcuts' ) );

	global $submenu;
	$orig_submenu = $submenu;
	$orig_menu    = $GLOBALS['menu'] ?? null;
	$orig_parent  = $GLOBALS['admin_page_hooks'] ?? null;
	try {
		RDP_Settings_Page::add_menu();
		$found = null;
		foreach ( (array) ( $submenu['tools.php'] ?? [] ) as $item ) {
			if ( 'reset-divi-presets' === $item[2] ) {
				$found = $item;
			}
		}
		rdp_assert_true( null !== $found, 'page registered under Tools' );
		rdp_assert_same( 'manage_options', $found[1] );
	} finally {
		$submenu = $orig_submenu;
		if ( null !== $orig_parent ) {
			$GLOBALS['admin_page_hooks'] = $orig_parent;
		}
		if ( null !== $orig_menu ) {
			$GLOBALS['menu'] = $orig_menu;
		}
	}

	try {
		RDP_Settings_Page::enqueue( 'index.php' );
		rdp_assert_true( ! wp_script_is( 'rdp-settings', 'enqueued' ), 'not enqueued on other pages' );
		RDP_Settings_Page::enqueue( 'tools_page_reset-divi-presets' );
		rdp_assert_true( wp_script_is( 'rdp-settings', 'enqueued' ), 'enqueued on own page' );
		rdp_assert_true( in_array( 'rdp-keys', wp_scripts()->registered['rdp-settings']->deps, true ), 'depends on rdp-keys' );
	} finally {
		wp_dequeue_script( 'rdp-settings' );
		wp_deregister_script( 'rdp-settings' );
		wp_dequeue_script( 'rdp-keys' );
		wp_deregister_script( 'rdp-keys' );
		wp_dequeue_style( 'rdp-settings' );
		wp_deregister_style( 'rdp-settings' );
	}

	ob_start();
	RDP_Settings_Page::render();
	$html = ob_get_clean();
	rdp_assert_true( false !== strpos( $html, 'name="rdp_shortcuts[palette]"' ), 'palette field' );
	rdp_assert_true( false !== strpos( $html, 'name="rdp_shortcuts[gv_all]"' ), 'action field' );
	rdp_assert_true( false !== strpos( $html, 'rdp_reset_shortcuts' ), 'reset form' );

	$pos = [];
	foreach ( [ 'Presets', 'Global Variables', 'Modes &amp; Groups' ] as $head ) {
		$at = strpos( $html, '<th colspan="3">' . $head . '</th>' );
		rdp_assert_true( false !== $at, "header $head" );
		$pos[] = $at;
	}
	rdp_assert_true( $pos[0] < $pos[1] && $pos[1] < $pos[2], 'group header order' );
}

function test_settings_menu_not_registered_without_divi() {
	rdp_as_admin();
	set_current_screen( 'dashboard' );
	$has = static function (): bool {
		foreach ( $GLOBALS['submenu']['tools.php'] ?? [] as $item ) {
			if ( RDP_Settings_Page::SLUG === $item[2] ) {
				return true;
			}
		}
		return false;
	};
	$not_divi = static function () {
		return 'twentytwentyfive';
	};
	add_filter( 'pre_option_template', $not_divi );
	try {
		RDP_Settings_Page::add_menu();
		rdp_assert_same( false, $has() );
	} finally {
		remove_filter( 'pre_option_template', $not_divi );
	}
	RDP_Settings_Page::add_menu();
	rdp_assert_true( $has() );
}
