<?php
/**
 * Registry of reset actions and their ordered steps.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class RDP_Actions {

	/**
	 * 'd5', 'd4' or '' (Divi not active).
	 */
	public static function context(): string {
		if ( 'Divi' !== get_template() ) {
			return '';
		}
		return function_exists( 'et_builder_d5_enabled' ) && et_builder_d5_enabled() ? 'd5' : 'd4';
	}

	/**
	 * @return array<string, array>
	 */
	public static function all(): array {
		$context = self::context();
		if ( '' === $context ) {
			return [];
		}
		return 'd5' === $context ? self::d5_actions() : self::d4_actions();
	}

	public static function get( string $id ): ?array {
		$all = self::all();
		return $all[ $id ] ?? null;
	}

	/**
	 * Registry without callables, for JS.
	 */
	public static function public_list(): array {
		$list = [];
		foreach ( self::all() as $id => $action ) {
			$list[ $id ] = self::public_action( $action );
		}
		return $list;
	}

	/**
	 * Strip callables from one action.
	 */
	public static function public_action( array $action ): array {
		unset( $action['counts'] );
		$action['steps'] = array_map(
			static function ( $step ) {
				return [ 'id' => $step['id'], 'label' => $step['label'] ];
			},
			$action['steps']
		);
		return $action;
	}

	private static function step( string $id, string $label, callable $run ): array {
		return [ 'id' => $id, 'label' => $label, 'run' => $run ];
	}

	private static function action( string $id, string $label, string $group, array $steps, callable $counts ): array {
		$steps[] = self::step(
			'cache',
			__( 'Clearing cached CSS', 'reset-divi-presets' ),
			static function (): int {
				RDP_Resetter::clear_caches();
				return 0;
			}
		);
		return [
			'id'      => $id,
			'label'   => $label,
			'group'   => $group,
			'warning' => in_array( $group, [ 'presets', 'd4' ], true )
				? __( 'Pages using these presets will lose that styling.', 'reset-divi-presets' )
				: __( 'Pages and presets using these will lose that styling.', 'reset-divi-presets' ),
			'steps'   => $steps,
			'counts'  => $counts,
		];
	}

	private static function count( string $label, int $value ): array {
		return [ 'label' => $label, 'value' => $value ];
	}

	private static function type_labels(): array {
		return [
			'colors'    => __( 'Colors', 'reset-divi-presets' ),
			'fonts'     => __( 'Fonts', 'reset-divi-presets' ),
			'gradients' => __( 'Gradients', 'reset-divi-presets' ),
			'images'    => __( 'Images', 'reset-divi-presets' ),
			'links'     => __( 'Links', 'reset-divi-presets' ),
			'numbers'   => __( 'Numbers', 'reset-divi-presets' ),
			'strings'   => __( 'Text', 'reset-divi-presets' ),
		];
	}

	private static function d4_actions(): array {
		return [
			'd4_presets' => self::action(
				'd4_presets',
				__( 'Reset Divi 4 Presets', 'reset-divi-presets' ),
				'd4',
				[ self::step( 'd4.presets', __( 'Removing Divi 4 presets & history', 'reset-divi-presets' ), [ 'RDP_Resetter', 'remove_d4_presets' ] ) ],
				static function (): array {
					return [ self::count( __( 'Divi 4 presets', 'reset-divi-presets' ), RDP_Resetter::count_d4_presets() ) ];
				}
			),
		];
	}

	private static function d5_actions(): array {
		$legacy = self::step( 'legacy.d4', __( 'Removing Divi 4 preset leftovers', 'reset-divi-presets' ), [ 'RDP_Resetter', 'clear_d4_preset_leftovers' ] );
		$module = static function (): int {
			return RDP_Resetter::count_d5_presets( 'module' );
		};
		$group  = static function (): int {
			return RDP_Resetter::count_d5_presets( 'group' );
		};

		$actions = [];

		$actions['d5_element_presets'] = self::action(
			'd5_element_presets',
			__( 'Reset Element Presets', 'reset-divi-presets' ),
			'presets',
			[
				self::step( 'presets.module', __( 'Removing element presets', 'reset-divi-presets' ), static function (): int {
					return RDP_Resetter::remove_d5_presets( 'module' );
				} ),
				$legacy,
			],
			static function () use ( $module ): array {
				return [ self::count( __( 'Element presets', 'reset-divi-presets' ), $module() ) ];
			}
		);

		$actions['d5_group_presets'] = self::action(
			'd5_group_presets',
			__( 'Reset Option Group Presets', 'reset-divi-presets' ),
			'presets',
			[
				self::step( 'presets.group', __( 'Removing option group presets', 'reset-divi-presets' ), static function (): int {
					return RDP_Resetter::remove_d5_presets( 'group' );
				} ),
			],
			static function () use ( $group ): array {
				return [ self::count( __( 'Option group presets', 'reset-divi-presets' ), $group() ) ];
			}
		);

		$actions['d5_all_presets'] = self::action(
			'd5_all_presets',
			__( 'Reset All Presets', 'reset-divi-presets' ),
			'presets',
			[
				self::step( 'presets.all', __( 'Removing all presets', 'reset-divi-presets' ), static function (): int {
					return RDP_Resetter::remove_d5_presets( null );
				} ),
				$legacy,
			],
			static function () use ( $module, $group ): array {
				return [
					self::count( __( 'Element presets', 'reset-divi-presets' ), $module() ),
					self::count( __( 'Option group presets', 'reset-divi-presets' ), $group() ),
				];
			}
		);

		$variable_counts = static function ( string $type ): array {
			$c = RDP_Resetter::count_variables( $type );
			return [
				self::count( __( 'Active', 'reset-divi-presets' ), $c['active'] ),
				self::count( __( 'Archived / inactive', 'reset-divi-presets' ), $c['archived'] ),
			];
		};

		$type_config_counts = static function ( string $type, string $label ): array {
			$cfg  = RDP_Resetter::count_type_configuration( $type );
			$rows = [];
			if ( $cfg['modes'] > 0 ) {
				/* translators: %s: variable type label, e.g. Fonts */
				$rows[] = self::count( sprintf( __( '%s: modes', 'reset-divi-presets' ), $label ), $cfg['modes'] );
			}
			if ( $cfg['groups'] > 0 ) {
				/* translators: %s: variable type label, e.g. Fonts */
				$rows[] = self::count( sprintf( __( '%s: groups', 'reset-divi-presets' ), $label ), $cfg['groups'] );
			}
			return $rows;
		};

		foreach ( self::type_labels() as $type => $label ) {
			$lower        = strtolower( $label );
			$config_label = 'colors' === $type
				? __( 'Removing color modes & groups', 'reset-divi-presets' )
				/* translators: %s: lowercase variable type label, e.g. fonts */
				: sprintf( __( 'Removing %s modes & groups', 'reset-divi-presets' ), $lower );
			$actions[ 'gv_' . $type ] = self::action(
				'gv_' . $type,
				sprintf( __( 'Reset Global %s', 'reset-divi-presets' ), $label ),
				'variables',
				[
					self::step(
						'vars.' . $type,
						sprintf( __( 'Removing global %s', 'reset-divi-presets' ), $lower ),
						'colors' === $type
							? [ 'RDP_Resetter', 'remove_colors' ]
							: static function () use ( $type ): int {
								return RDP_Resetter::remove_variable_type( $type );
							}
					),
					self::step( 'config.' . $type, $config_label, static function () use ( $type ): int {
						return RDP_Resetter::remove_type_configuration( $type );
					} ),
				],
				static function () use ( $variable_counts, $type_config_counts, $type, $label ): array {
					return array_merge( $variable_counts( $type ), $type_config_counts( $type, $label ) );
				}
			);
		}

		$actions['gv_all'] = self::action(
			'gv_all',
			__( 'Reset All Global Variables', 'reset-divi-presets' ),
			'variables',
			[
				self::step( 'vars.all', __( 'Removing all global variables', 'reset-divi-presets' ), [ 'RDP_Resetter', 'remove_all_variables' ] ),
				self::step( 'config.all', __( 'Removing all modes & groups', 'reset-divi-presets' ), [ 'RDP_Resetter', 'remove_all_configuration' ] ),
				self::step( 'colors.customizer', __( 'Restoring default theme colors', 'reset-divi-presets' ), [ 'RDP_Resetter', 'restore_customizer_colors' ] ),
			],
			static function (): array {
				$counts = [];
				foreach ( self::type_labels() as $type => $label ) {
					$c = RDP_Resetter::count_variables( $type );
					if ( $c['active'] ) {
						$counts[] = self::count( sprintf( __( '%s: active', 'reset-divi-presets' ), $label ), $c['active'] );
					}
					if ( $c['archived'] ) {
						$counts[] = self::count( sprintf( __( '%s: archived', 'reset-divi-presets' ), $label ), $c['archived'] );
					}
				}
				$modes = RDP_Resetter::count_modes();
				if ( $modes > 0 ) {
					$counts[] = self::count( __( 'Variable modes', 'reset-divi-presets' ), $modes );
				}
				$groups = RDP_Resetter::count_groups();
				if ( $groups > 0 ) {
					$counts[] = self::count( __( 'Variable groups', 'reset-divi-presets' ), $groups );
				}
				$theme_colors = RDP_Resetter::count_customizer_colors_to_restore();
				if ( $theme_colors > 0 ) {
					$counts[] = self::count( __( 'Theme colors reset to defaults', 'reset-divi-presets' ), $theme_colors );
				}
				return $counts;
			}
		);

		$actions['gv_modes'] = self::action(
			'gv_modes',
			__( 'Reset Variable Modes', 'reset-divi-presets' ),
			'modes',
			[
				self::step( 'modes.bake', __( 'Keeping default mode values', 'reset-divi-presets' ), [ 'RDP_Resetter', 'bake_default_modes' ] ),
				self::step( 'modes.remove', __( 'Removing variable modes', 'reset-divi-presets' ), [ 'RDP_Resetter', 'remove_modes' ] ),
			],
			static function (): array {
				return [
					self::count( __( 'Modes', 'reset-divi-presets' ), RDP_Resetter::count_modes() ),
					self::count( __( 'Variables keeping their default value', 'reset-divi-presets' ), RDP_Resetter::count_bakeable() ),
				];
			}
		);

		$actions['gv_groups'] = self::action(
			'gv_groups',
			__( 'Reset Variable Groups', 'reset-divi-presets' ),
			'modes',
			[ self::step( 'groups.remove', __( 'Removing variable groups', 'reset-divi-presets' ), [ 'RDP_Resetter', 'remove_groups' ] ) ],
			static function (): array {
				return [ self::count( __( 'Groups', 'reset-divi-presets' ), RDP_Resetter::count_groups() ) ];
			}
		);

		return $actions;
	}
}
