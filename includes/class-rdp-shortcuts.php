<?php
/**
 * Per-user keyboard shortcut storage.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class RDP_Shortcuts {

	const META_KEY = 'rdp_shortcuts';

	/**
	 * @return array<string,string>
	 */
	public static function defaults(): array {
		$defaults = [ 'palette' => 'Alt+Shift+R' ];
		foreach ( array_keys( RDP_Actions::all() ) as $id ) {
			$defaults[ $id ] = '';
		}
		return $defaults;
	}

	/**
	 * @return array<string,string>
	 */
	public static function for_user( int $user_id ): array {
		$defaults = self::defaults();
		$stored   = get_user_meta( $user_id, self::META_KEY, true );
		if ( ! is_array( $stored ) ) {
			return $defaults;
		}
		$stored = array_filter(
			array_intersect_key( $stored, $defaults ),
			static function ( $combo ) {
				return is_string( $combo ) && self::is_valid( $combo );
			}
		);
		return array_merge( $defaults, $stored );
	}

	public static function is_valid( string $combo ): bool {
		if ( '' === $combo ) {
			return true;
		}
		$pattern = '/^(Ctrl\+)?(Alt\+)?(Shift\+)?(Meta\+)?([A-Z0-9]|F([1-9]|1[0-2])|[A-Z][A-Za-z]+)$/';
		if ( ! preg_match( $pattern, $combo, $m ) ) {
			return false;
		}
		if ( empty( $m[1] ) && empty( $m[2] ) && empty( $m[4] ) ) {
			return false;
		}
		// A modifier name is not a key.
		return ! preg_match( '/(^|\+)(Ctrl|Alt|Shift|Meta)$/', $combo );
	}

	/**
	 * Replace the user's shortcuts. $input is the FULL map: any known id
	 * omitted from it is reset to its default. Unknown ids are dropped.
	 * Duplicates are checked against the effective map, defaults included.
	 *
	 * @param array<string,mixed> $input Action id => combo.
	 * @return true|WP_Error
	 */
	public static function save( int $user_id, array $input ) {
		$defaults = self::defaults();
		$valid    = [];

		foreach ( array_intersect_key( $input, $defaults ) as $id => $combo ) {
			if ( ! is_string( $combo ) || ! self::is_valid( $combo ) ) {
				return new WP_Error(
					'rdp_invalid_shortcut',
					__( 'That shortcut is not valid. Use Ctrl, Alt or Cmd/Win (Meta) plus one key.', 'reset-divi-presets' ),
					[ 'status' => 400, 'action' => $id ]
				);
			}
			$valid[ $id ] = $combo;
		}

		$effective = array_merge( $defaults, $valid );
		$seen      = [];
		foreach ( $effective as $id => $combo ) {
			if ( '' === $combo ) {
				continue;
			}
			if ( isset( $seen[ $combo ] ) ) {
				return new WP_Error(
					'rdp_duplicate_shortcut',
					__( 'Each shortcut can only be assigned once.', 'reset-divi-presets' ),
					[ 'status' => 400, 'action' => $id, 'other' => $seen[ $combo ] ]
				);
			}
			$seen[ $combo ] = $id;
		}

		$clean = array_diff_assoc( $effective, $defaults );
		if ( $clean ) {
			update_user_meta( $user_id, self::META_KEY, $clean );
		} else {
			delete_user_meta( $user_id, self::META_KEY );
		}
		return true;
	}

	public static function reset( int $user_id ): void {
		delete_user_meta( $user_id, self::META_KEY );
	}
}
