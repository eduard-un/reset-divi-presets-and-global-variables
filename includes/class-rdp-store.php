<?php
/**
 * Storage layer for Divi option rows (et_{shortname}_*) and the et_{shortname} theme options array.
 */
if ( ! defined( 'WPINC' ) ) {
	die;
}

final class RDP_Store {

	/**
	 * Divi shortname, falling back to "divi".
	 */
	private static function shortname(): string {
		global $shortname;
		return ( is_string( $shortname ) && '' !== $shortname ) ? $shortname : 'divi';
	}

	public static function name( string $suffix ): string {
		return 'et_' . self::shortname() . '_' . $suffix;
	}

	private static function theme_option_name(): string {
		return 'et_' . self::shortname();
	}

	/**
	 * Recursively convert objects to arrays.
	 */
	private static function to_array( $value ) {
		if ( is_object( $value ) ) {
			$value = get_object_vars( $value );
		}
		if ( is_array( $value ) ) {
			foreach ( $value as $k => $v ) {
				$value[ $k ] = self::to_array( $v );
			}
		}
		return $value;
	}

	/**
	 * Read an option as an array, decoding array / object / serialized / double-serialized / JSON.
	 */
	public static function get( string $suffix ): array {
		$value = get_option( self::name( $suffix ), [] );

		if ( is_string( $value ) ) {
			for ( $i = 0; $i < 2 && is_string( $value ); $i++ ) {
				$value = maybe_unserialize( $value );
			}
			if ( is_string( $value ) ) {
				$value = json_decode( $value, true );
			}
		}

		$value = self::to_array( $value );
		return is_array( $value ) ? $value : [];
	}

	public static function set( string $suffix, array $value ): void {
		$name = self::name( $suffix );
		update_option( $name, $value, false );
		self::invalidate( $name );
	}

	public static function delete( string $suffix ): bool {
		$name   = self::name( $suffix );
		$result = delete_option( $name );
		self::invalidate( $name );
		return $result;
	}

	/**
	 * Delete every option whose name starts with name( $suffix_prefix ).
	 *
	 * @return int Rows deleted.
	 */
	public static function delete_prefixed( string $suffix_prefix ): int {
		global $wpdb;
		$like    = $wpdb->esc_like( self::name( $suffix_prefix ) ) . '%';
		$names   = $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", $like ) );
		$deleted = (int) $wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s", $like ) );
		foreach ( $names as $name ) {
			wp_cache_delete( $name, 'options' );
		}
		self::invalidate( '' );
		return $deleted;
	}

	public static function theme_get( string $key ) {
		$options = get_option( self::theme_option_name() );
		return ( is_array( $options ) && array_key_exists( $key, $options ) ) ? $options[ $key ] : null;
	}

	public static function theme_set( string $key, $value ): void {
		$options = get_option( self::theme_option_name() );
		$options = is_array( $options ) ? $options : [];
		$options[ $key ] = $value;
		update_option( self::theme_option_name(), $options );
		self::invalidate( self::theme_option_name() );
		if ( isset( $GLOBALS['et_theme_options'] ) && is_array( $GLOBALS['et_theme_options'] ) ) {
			$GLOBALS['et_theme_options'][ $key ] = $value;
		}
	}

	/**
	 * Remove a key from the theme options array. True if it existed.
	 */
	public static function theme_unset( string $key ): bool {
		$options = get_option( self::theme_option_name() );
		if ( ! is_array( $options ) || ! array_key_exists( $key, $options ) ) {
			return false;
		}
		unset( $options[ $key ] );
		update_option( self::theme_option_name(), $options );
		self::invalidate( self::theme_option_name() );
		if ( isset( $GLOBALS['et_theme_options'] ) && is_array( $GLOBALS['et_theme_options'] ) ) {
			unset( $GLOBALS['et_theme_options'][ $key ] );
		}
		return true;
	}

	private static function invalidate( string $name ): void {
		if ( '' !== $name ) {
			wp_cache_delete( $name, 'options' );
		}
		wp_cache_delete( 'alloptions', 'options' );
		wp_cache_delete( 'notoptions', 'options' );
	}
}
