<?php
/**
 * Reset operations for Divi presets (and, later, variables).
 */
if ( ! defined( 'WPINC' ) ) {
	die;
}

final class RDP_Resetter {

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
