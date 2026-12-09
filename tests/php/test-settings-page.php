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
	$uid = rdp_as_admin();
	rdp_assert_true( false !== has_action( 'admin_post_rdp_save_shortcuts' ) );
	rdp_assert_true( false !== has_action( 'admin_post_rdp_reset_shortcuts' ) );
	ob_start();
	RDP_Settings_Page::render();
	$html = ob_get_clean();
	rdp_assert_true( false !== strpos( $html, 'name="rdp_shortcuts[palette]"' ), 'palette field' );
	rdp_assert_true( false !== strpos( $html, 'name="rdp_shortcuts[gv_all]"' ), 'action field' );
	rdp_assert_true( false !== strpos( $html, 'rdp_reset_shortcuts' ), 'reset form' );
}
