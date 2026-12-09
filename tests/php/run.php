<?php
/**
 * Transactional PHP test runner. Usage: wp eval-file tests/php/run.php [name-substring]
 * Every test runs inside START TRANSACTION ... ROLLBACK so site data is never changed.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit( 1 );
}

global $wpdb;

$rdp_engine = $wpdb->get_var( $wpdb->prepare( 'SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = %s', $wpdb->options ) );
if ( 'InnoDB' !== $rdp_engine ) {
	WP_CLI::error( 'Refusing to run: options table engine is not InnoDB, transactions would not roll back.' );
}

add_filter( 'rdp_skip_cache_clear', '__return_true' );

function rdp_assert_fail( string $msg, $expected = null, $actual = null, bool $with_values = true ) {
	$text = $msg;
	if ( $with_values ) {
		$text .= ( '' === $msg ? '' : ' | ' ) . "expected: " . var_export( $expected, true ) . "\nactual: " . var_export( $actual, true );
	}
	throw new RuntimeException( $text );
}

function rdp_assert_same( $expected, $actual, string $msg = '' ) {
	if ( $expected !== $actual ) {
		rdp_assert_fail( $msg, $expected, $actual );
	}
}

function rdp_assert_true( $cond, string $msg = '' ) {
	if ( true !== $cond ) {
		rdp_assert_fail( $msg, true, $cond );
	}
}

function rdp_user_with_role( string $role ): int {
	$existing = get_users( [ 'role' => $role, 'number' => 1, 'fields' => 'ID' ] );
	if ( $existing ) {
		$id = (int) $existing[0];
	} else {
		$id = wp_insert_user( [
			'user_login' => 'rdp_test_' . $role . '_' . wp_generate_password( 6, false ),
			'user_pass'  => wp_generate_password(),
			'user_email' => 'rdp_' . $role . '_' . wp_generate_password( 6, false ) . '@example.test',
			'role'       => $role,
		] );
		if ( is_wp_error( $id ) ) {
			throw new RuntimeException( $id->get_error_message() );
		}
	}
	wp_set_current_user( $id );
	return $id;
}

function rdp_as_admin(): int {
	return rdp_user_with_role( 'administrator' );
}

function rdp_as_editor(): int {
	return rdp_user_with_role( 'editor' );
}

require __DIR__ . '/fixtures.php';

foreach ( glob( __DIR__ . '/test-*.php' ) as $rdp_file ) {
	require $rdp_file;
}

$rdp_filter = isset( $args[0] ) ? (string) $args[0] : '';
$rdp_tests  = array_values( array_filter(
	get_defined_functions()['user'],
	static function ( $name ) use ( $rdp_filter ) {
		return 0 === strpos( $name, 'test_' ) && ( '' === $rdp_filter || false !== strpos( $name, $rdp_filter ) );
	}
) );

if ( ! $rdp_tests ) {
	WP_CLI::line( 'FAILED (no tests matched)' );
	WP_CLI::halt( 1 );
}

$rdp_failed = 0;
foreach ( $rdp_tests as $rdp_test ) {
	$rdp_opts_snapshot = $GLOBALS['et_theme_options'] ?? null;
	$wpdb->query( 'START TRANSACTION' );
	set_error_handler( static function ( $no, $str, $file, $line ) {
		if ( ! ( error_reporting() & $no ) ) {
			return false;
		}
		throw new ErrorException( $str, 0, $no, $file, $line );
	} );
	try {
		$rdp_test();
		WP_CLI::line( "PASS $rdp_test" );
	} catch ( Throwable $e ) {
		$rdp_failed++;
		WP_CLI::line( "FAIL $rdp_test: " . $e->getMessage() );
	}
	restore_error_handler();
	$wpdb->query( 'ROLLBACK' );
	if ( null === $rdp_opts_snapshot ) {
		unset( $GLOBALS['et_theme_options'] );
	} else {
		$GLOBALS['et_theme_options'] = $rdp_opts_snapshot;
	}
	wp_cache_flush();
	wp_set_current_user( 0 );
}

$rdp_total = count( $rdp_tests );
if ( $rdp_failed ) {
	WP_CLI::line( "FAILED ($rdp_failed of $rdp_total)" );
	WP_CLI::halt( 1 );
}
WP_CLI::line( "OK ($rdp_total tests)" );
