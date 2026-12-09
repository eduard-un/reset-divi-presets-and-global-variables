<?php
/**
 * Reset operations for Divi presets, global variables, modes and groups.
 */
if ( ! defined( 'WPINC' ) ) {
	die;
}

final class RDP_Resetter {

	/** Customizer-backed theme colors: et_divi option key => Divi default. */
	const CUSTOMIZER_COLORS = [
		'accent_color'           => '#2ea3f2',
		'secondary_accent_color' => '#2ea3f2',
		'header_color'           => '#666666',
		'font_color'             => '#666666',
		'link_color'             => '#2ea3f2',
	];

	const TYPES = [ 'colors', 'fonts', 'gradients', 'images', 'links', 'numbers', 'strings' ];

	/**
	 * Count preset items in one D5 section ('module' or 'group') of the stored presets.
	 */
	private static function count_items( array $section ): int {
		$count = 0;
		foreach ( $section as $entry ) {
			if ( is_array( $entry ) && isset( $entry['items'] ) && is_array( $entry['items'] ) ) {
				$count += count( $entry['items'] );
			}
		}
		return $count;
	}

	public static function count_d5_presets( ?string $type ): int {
		$presets = RDP_Store::get( 'builder_global_presets_d5' );
		$types   = null === $type ? [ 'module', 'group' ] : [ $type ];
		$count   = 0;
		foreach ( $types as $t ) {
			if ( isset( $presets[ $t ] ) && is_array( $presets[ $t ] ) ) {
				$count += self::count_items( $presets[ $t ] );
			}
		}
		return $count;
	}

	public static function count_d4_presets(): int {
		$count = 0;
		foreach ( RDP_Store::get( 'builder_global_presets_ng' ) as $module ) {
			if ( is_array( $module ) && isset( $module['presets'] ) && is_array( $module['presets'] ) ) {
				$count += count( $module['presets'] );
			}
		}
		return $count;
	}

	/**
	 * @param string|null $type 'module', 'group' or null for everything.
	 * @return int Preset items removed.
	 */
	public static function remove_d5_presets( ?string $type ): int {
		$count = self::count_d5_presets( $type );
		if ( null === $type ) {
			RDP_Store::delete( 'builder_global_presets_d5' );
			return $count;
		}
		$presets = RDP_Store::get( 'builder_global_presets_d5' );
		if ( array_key_exists( $type, $presets ) ) {
			unset( $presets[ $type ] );
			RDP_Store::set( 'builder_global_presets_d5', $presets );
		}
		return $count;
	}

	/**
	 * Delete D4 presets together with the whole history unit (so Divi cannot rebuild them).
	 *
	 * @return int D4 preset items removed.
	 */
	public static function remove_d4_presets(): int {
		$count = self::count_d4_presets();
		RDP_Store::delete( 'builder_global_presets_ng' );
		RDP_Store::delete( 'builder_global_presets_history_ng' );
		RDP_Store::delete_prefixed( 'builder_presets_history_item_' );
		RDP_Store::delete( 'builder_presets_history_meta' );
		return $count;
	}

	/**
	 * Remove D4 presets and mark legacy presets as imported so Divi 5 does not re-import them.
	 */
	public static function clear_d4_preset_leftovers(): int {
		$count = self::remove_d4_presets();
		update_option( RDP_Store::name( 'builder_is_legacy_presets_imported_to_d5' ), 'yes', false );
		return $count;
	}

	private static function count_list( array $source, string $key ): int {
		return isset( $source[ $key ] ) && is_array( $source[ $key ] ) ? count( $source[ $key ] ) : 0;
	}

	private static function global_colors(): array {
		$data = RDP_Store::theme_get( 'et_global_data' );
		return ( is_array( $data ) && isset( $data['global_colors'] ) && is_array( $data['global_colors'] ) ) ? $data['global_colors'] : [];
	}

	private static function count_all_variables(): int {
		$count = 0;
		foreach ( RDP_Store::get( 'global_variables' ) as $items ) {
			$count += is_array( $items ) ? count( $items ) : 0;
		}
		return $count;
	}

	public static function remove_colors(): int {
		$count = count( self::global_colors() );
		RDP_Store::theme_set( 'et_global_data', [ 'global_colors' => [] ] );
		RDP_Store::theme_unset( 'et_global_colors' );
		return $count;
	}

	public static function remove_variable_type( string $type ): int {
		if ( 'colors' === $type || ! in_array( $type, self::TYPES, true ) ) {
			throw new InvalidArgumentException( 'Unknown variable type: ' . $type );
		}
		$vars  = RDP_Store::get( 'global_variables' );
		$count = self::count_list( $vars, $type );
		if ( array_key_exists( $type, $vars ) ) {
			unset( $vars[ $type ] );
			RDP_Store::set( 'global_variables', $vars );
		}
		return $count;
	}

	public static function remove_all_variables(): int {
		$count = self::count_all_variables();
		$count += self::remove_colors();
		RDP_Store::delete( 'global_variables' );
		return $count;
	}

	private static function count_config_type( $c ): int {
		return is_array( $c ) ? self::count_list( $c, 'modes' ) + self::count_list( $c, 'groups' ) : 0;
	}

	/**
	 * Modes and groups configured for one variable type.
	 *
	 * @return array{modes:int,groups:int}
	 */
	public static function count_type_configuration( string $type ): array {
		if ( ! in_array( $type, self::TYPES, true ) ) {
			throw new InvalidArgumentException( 'Unknown variable type: ' . $type );
		}
		$c = RDP_Store::get( 'variable_configuration' )[ $type ] ?? null;
		if ( ! is_array( $c ) ) {
			return [ 'modes' => 0, 'groups' => 0 ];
		}
		return [ 'modes' => self::count_list( $c, 'modes' ), 'groups' => self::count_list( $c, 'groups' ) ];
	}

	public static function remove_type_configuration( string $type ): int {
		$config = RDP_Store::get( 'variable_configuration' );
		if ( ! array_key_exists( $type, $config ) ) {
			return 0;
		}
		$count = self::count_config_type( $config[ $type ] );
		unset( $config[ $type ] );
		RDP_Store::set( 'variable_configuration', $config );
		return $count;
	}

	public static function remove_all_configuration(): int {
		$count = self::count_modes() + self::count_groups();
		RDP_Store::delete( 'variable_configuration' );
		return $count;
	}

	/**
	 * Remove one key from every type of the variable configuration, dropping emptied types.
	 *
	 * @param string[] $unset Keys to unset from each type.
	 * @param string   $count_key Key whose list length is counted.
	 */
	private static function strip_configuration( array $unset, string $count_key ): int {
		$config = RDP_Store::get( 'variable_configuration' );
		$count  = 0;
		foreach ( $config as $type => $c ) {
			if ( ! is_array( $c ) ) {
				continue;
			}
			$count += self::count_list( $c, $count_key );
			foreach ( $unset as $key ) {
				unset( $c[ $key ] );
			}
			if ( self::count_config_type( $c ) > 0 ) {
				$config[ $type ] = $c;
			} else {
				unset( $config[ $type ] );
			}
		}
		if ( $count > 0 ) {
			RDP_Store::set( 'variable_configuration', $config );
		}
		return $count;
	}

	public static function remove_modes(): int {
		return self::strip_configuration( [ 'modes', 'defaultModeId' ], 'modes' );
	}

	public static function remove_groups(): int {
		return self::strip_configuration( [ 'groups' ], 'groups' );
	}

	public static function count_modes(): int {
		$count = 0;
		foreach ( RDP_Store::get( 'variable_configuration' ) as $c ) {
			$count += is_array( $c ) ? self::count_list( $c, 'modes' ) : 0;
		}
		return $count;
	}

	public static function count_groups(): int {
		$count = 0;
		foreach ( RDP_Store::get( 'variable_configuration' ) as $c ) {
			$count += is_array( $c ) ? self::count_list( $c, 'groups' ) : 0;
		}
		return $count;
	}

	public static function count_variables( string $type ): array {
		$items = 'colors' === $type ? self::global_colors() : ( RDP_Store::get( 'global_variables' )[ $type ] ?? [] );
		$out   = [ 'active' => 0, 'archived' => 0 ];
		foreach ( is_array( $items ) ? $items : [] as $item ) {
			$status = is_array( $item ) && isset( $item['status'] ) ? $item['status'] : null;
			if ( 'archived' === $status || 'inactive' === $status ) {
				$out['archived']++;
			} else {
				$out['active']++;
			}
		}
		return $out;
	}

	/**
	 * Apply default-mode definitions to the variable values they describe.
	 *
	 * @return array{vars:array,colors:array,count:int,vars_changed:bool,colors_changed:bool}
	 */
	private static function plan_bake(): array {
		$vars   = RDP_Store::get( 'global_variables' );
		$data   = RDP_Store::theme_get( 'et_global_data' );
		$data   = is_array( $data ) ? $data : [];
		$colors = isset( $data['global_colors'] ) && is_array( $data['global_colors'] ) ? $data['global_colors'] : [];
		$gd     = '\ET\Builder\Packages\GlobalData\GlobalData';
		$result = [ 'vars' => $vars, 'data' => $data, 'count' => 0, 'vars_changed' => false, 'colors_changed' => false ];

		foreach ( RDP_Store::get( 'variable_configuration' ) as $type => $c ) {
			if ( ! is_array( $c ) || empty( $c['modes'] ) || empty( $c['defaultModeId'] ) || ! is_array( $c['modes'] ) ) {
				continue;
			}
			$default = null;
			foreach ( $c['modes'] as $mode ) {
				if ( is_array( $mode ) && isset( $mode['id'] ) && $mode['id'] === $c['defaultModeId'] ) {
					$default = $mode;
					break;
				}
			}
			if ( ! $default ) {
				continue;
			}
			foreach ( (array) ( $default['definitions'] ?? [] ) as $id => $definition ) {
				if ( 'colors' === $type && class_exists( $gd ) && isset( $gd::$customizer_colors[ $id ] ) ) {
					continue;
				}
				if ( 'fonts' === $type && class_exists( $gd ) && isset( $gd::$customizer_fonts[ $id ] ) ) {
					continue;
				}
				if ( 'colors' === $type ) {
					if ( ! isset( $colors[ $id ] ) || ! is_array( $colors[ $id ] ) || ( $colors[ $id ]['color'] ?? null ) === $definition ) {
						continue;
					}
					$colors[ $id ]['color']       = $definition;
					$result['colors_changed'] = true;
				} else {
					if ( ! isset( $vars[ $type ][ $id ] ) || ! is_array( $vars[ $type ][ $id ] ) || ( $vars[ $type ][ $id ]['value'] ?? null ) === $definition ) {
						continue;
					}
					$vars[ $type ][ $id ]['value'] = $definition;
					$result['vars_changed']        = true;
				}
				$result['count']++;
			}
		}
		$data['global_colors'] = $colors;
		$result['vars']        = $vars;
		$result['data']        = $data;
		return $result;
	}

	public static function count_bakeable(): int {
		return self::plan_bake()['count'];
	}

	public static function bake_default_modes(): int {
		$plan = self::plan_bake();
		if ( $plan['vars_changed'] ) {
			RDP_Store::set( 'global_variables', $plan['vars'] );
		}
		if ( $plan['colors_changed'] ) {
			RDP_Store::theme_set( 'et_global_data', $plan['data'] );
		}
		return $plan['count'];
	}

	private static function customizer_color_needs_restore( string $key, string $default ): bool {
		$value = RDP_Store::theme_get( $key );
		if ( null === $value ) {
			// Missing key: Divi already falls back to the default.
			return false;
		}
		return ! is_string( $value ) || strtolower( trim( $value ) ) !== $default;
	}

	public static function count_customizer_colors_to_restore(): int {
		$count = 0;
		foreach ( self::CUSTOMIZER_COLORS as $key => $default ) {
			if ( self::customizer_color_needs_restore( $key, $default ) ) {
				$count++;
			}
		}
		return $count;
	}

	public static function restore_customizer_colors(): int {
		$written = 0;
		foreach ( self::CUSTOMIZER_COLORS as $key => $default ) {
			if ( self::customizer_color_needs_restore( $key, $default ) ) {
				RDP_Store::theme_set( $key, $default );
				$written++;
			}
		}
		return $written;
	}

	public static function clear_caches(): void {
		if ( ! apply_filters( 'rdp_skip_cache_clear', false ) ) {
			$cache = '\ET\Builder\FrontEnd\Assets\DynamicAssets\DynamicAssetsCache';
			if ( class_exists( $cache ) && method_exists( $cache, 'advance_publication_epoch' ) ) {
				$cache::advance_publication_epoch();
			}
			if ( class_exists( 'ET_Core_PageResource' ) && method_exists( 'ET_Core_PageResource', 'remove_static_resources' ) ) {
				ET_Core_PageResource::remove_static_resources( 'all', 'all', true );
			}
		}
		do_action( 'rdp_caches_cleared' );
	}
}
