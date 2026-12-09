<?php
/**
 * REST endpoints: preview an action and run its steps one at a time.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class RDP_Rest {

	const NAMESPACE = 'rdp/v1';

	public static function register(): void {
		$permission = [ __CLASS__, 'can_manage' ];
		register_rest_route( self::NAMESPACE, '/actions/(?P<id>[a-z0-9_]+)/preview', [
			'methods'             => WP_REST_Server::READABLE,
			'callback'            => [ __CLASS__, 'preview' ],
			'permission_callback' => $permission,
		] );
		register_rest_route( self::NAMESPACE, '/actions/(?P<id>[a-z0-9_]+)/steps/(?P<step>[a-z0-9_.]+)', [
			'methods'             => WP_REST_Server::CREATABLE,
			'callback'            => [ __CLASS__, 'run_step' ],
			'permission_callback' => $permission,
		] );
	}

	public static function can_manage(): bool {
		return current_user_can( 'manage_options' );
	}

	private static function not_found(): WP_Error {
		return new WP_Error( 'rdp_not_found', __( 'Unknown action or step.', 'reset-divi-presets' ), [ 'status' => 404 ] );
	}

	public static function preview( WP_REST_Request $request ) {
		$action = RDP_Actions::get( (string) $request['id'] );
		if ( ! $action ) {
			return self::not_found();
		}
		$public = RDP_Actions::public_action( $action );
		return rest_ensure_response( [
			'id'      => $action['id'],
			'label'   => $action['label'],
			'warning' => $action['warning'],
			'counts'  => ( $action['counts'] )(),
			'steps'   => $public['steps'],
		] );
	}

	public static function run_step( WP_REST_Request $request ) {
		$action = RDP_Actions::get( (string) $request['id'] );
		if ( ! $action ) {
			return self::not_found();
		}
		foreach ( $action['steps'] as $step ) {
			if ( $step['id'] !== $request['step'] ) {
				continue;
			}
			try {
				$removed = (int) ( $step['run'] )();
			} catch ( Throwable $e ) {
				return new WP_Error( 'rdp_step_failed', $e->getMessage(), [ 'status' => 500 ] );
			}
			return rest_ensure_response( [ 'ok' => true, 'step' => $step['id'], 'removed' => $removed ] );
		}
		return self::not_found();
	}
}
