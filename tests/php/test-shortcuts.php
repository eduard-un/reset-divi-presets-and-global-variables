<?php
function test_shortcut_defaults() {
	$d = RDP_Shortcuts::defaults();
	rdp_assert_same( 'Alt+Shift+R', $d['palette'] );
	rdp_assert_same( '', $d['gv_modes'] );
	rdp_assert_same( count( RDP_Actions::all() ) + 1, count( $d ) );
}

function test_shortcut_save_and_read() {
	rdp_as_admin();
	$uid = get_current_user_id();
	rdp_assert_same( true, RDP_Shortcuts::save( $uid, [ 'gv_all' => 'Alt+Shift+V' ] ) );
	$s = RDP_Shortcuts::for_user( $uid );
	rdp_assert_same( 'Alt+Shift+V', $s['gv_all'] );
	rdp_assert_same( 'Alt+Shift+R', $s['palette'] );
}

function test_shortcut_invalid_rejected() {
	rdp_as_admin();
	$r = RDP_Shortcuts::save( get_current_user_id(), [ 'gv_all' => 'Shift+V' ] );
	rdp_assert_same( true, is_wp_error( $r ) );
	rdp_assert_same( 'rdp_invalid_shortcut', $r->get_error_code() );
}

function test_shortcut_duplicate_rejected() {
	rdp_as_admin();
	$r = RDP_Shortcuts::save( get_current_user_id(), [ 'gv_all' => 'Alt+Shift+V', 'gv_modes' => 'Alt+Shift+V' ] );
	rdp_assert_same( 'rdp_duplicate_shortcut', $r->get_error_code() );
}

function test_shortcut_unknown_id_dropped() {
	rdp_as_admin();
	$uid = get_current_user_id();
	rdp_assert_same( true, RDP_Shortcuts::save( $uid, [ 'bogus' => 'Alt+Shift+V' ] ) );
	rdp_assert_same( false, array_key_exists( 'bogus', RDP_Shortcuts::for_user( $uid ) ) );
	rdp_assert_same( '', get_user_meta( $uid, 'rdp_shortcuts', true ) );
}

function test_shortcut_reset_restores_defaults() {
	rdp_as_admin();
	$uid = get_current_user_id();
	RDP_Shortcuts::save( $uid, [ 'gv_all' => 'Alt+Shift+V', 'palette' => 'Ctrl+Alt+P' ] );
	RDP_Shortcuts::reset( $uid );
	rdp_assert_same( RDP_Shortcuts::defaults(), RDP_Shortcuts::for_user( $uid ) );
}

function test_shortcut_duplicate_of_default_rejected() {
	rdp_as_admin();
	$r = RDP_Shortcuts::save( get_current_user_id(), [ 'gv_all' => 'Alt+Shift+R' ] );
	rdp_assert_same( 'rdp_duplicate_shortcut', $r->get_error_code() );
}

function test_shortcut_save_replaces_previous() {
	rdp_as_admin();
	$uid = get_current_user_id();
	RDP_Shortcuts::save( $uid, [ 'gv_all' => 'Alt+Shift+V' ] );
	RDP_Shortcuts::save( $uid, [ 'gv_modes' => 'Alt+Shift+M' ] );
	$s = RDP_Shortcuts::for_user( $uid );
	rdp_assert_same( '', $s['gv_all'] );
	rdp_assert_same( 'Alt+Shift+M', $s['gv_modes'] );
}

function test_shortcut_non_string_rejected() {
	rdp_as_admin();
	$r = RDP_Shortcuts::save( get_current_user_id(), [ 'gv_all' => [ 'x' ] ] );
	rdp_assert_same( 'rdp_invalid_shortcut', $r->get_error_code() );
}

function test_shortcut_for_user_ignores_bad_stored_values() {
	rdp_as_admin();
	$uid = get_current_user_id();
	update_user_meta( $uid, 'rdp_shortcuts', [ 'gv_all' => 'Shift+V', 'gv_modes' => 5, 'gv_groups' => 'Alt+Shift+G' ] );
	$s = RDP_Shortcuts::for_user( $uid );
	rdp_assert_same( '', $s['gv_all'] );
	rdp_assert_same( '', $s['gv_modes'] );
	rdp_assert_same( 'Alt+Shift+G', $s['gv_groups'] );
}
