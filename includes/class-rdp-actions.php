<?php
/**
 * Registry of reset actions and their ordered steps.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class RDP_Actions {

	const PRESET_WARNING   = 'Pages using these presets will lose that styling.';
	const VARIABLE_WARNING = 'Pages and presets using these will lose that styling.';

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
			'Clearing cached CSS',
			static function (): int {
				RDP_Resetter::clear_caches();
				return 0;
			}
		);
		return [
			'id'      => $id,
			'label'   => $label,
			'group'   => $group,
			'warning' => in_array( $group, [ 'presets', 'd4' ], true ) ? self::PRESET_WARNING : self::VARIABLE_WARNING,
			'steps'   => $steps,
			'counts'  => $counts,
		];
	}

	private static function count( string $label, int $value ): array {
		return [ 'label' => $label, 'value' => $value ];
	}

	private static function type_labels(): array {
		return [
			'colors'    => 'Colors',
			'fonts'     => 'Fonts',
			'gradients' => 'Gradients',
			'images'    => 'Images',
			'links'     => 'Links',
			'numbers'   => 'Numbers',
			'strings'   => 'Text',
		];
	}

	private static function d4_actions(): array {
		return [
			'd4_presets' => self::action(
				'd4_presets',
				'Reset Divi 4 Presets',
				'd4',
				[ self::step( 'd4.presets', 'Removing Divi 4 presets & history', [ 'RDP_Resetter', 'remove_d4_presets' ] ) ],
				static function (): array {
					return [ self::count( 'Divi 4 presets', RDP_Resetter::count_d4_presets() ) ];
				}
			),
		];
	}

	private static function d5_actions(): array {
		$legacy = self::step( 'legacy.d4', 'Removing Divi 4 preset leftovers', [ 'RDP_Resetter', 'clear_d4_preset_leftovers' ] );
		$module = static function (): int {
			return RDP_Resetter::count_d5_presets( 'module' );
		};
		$group  = static function (): int {
			return RDP_Resetter::count_d5_presets( 'group' );
		};

		$actions = [];

		$actions['d5_element_presets'] = self::action(
			'd5_element_presets',
			'Reset Element Presets',
			'presets',
			[
				self::step( 'presets.module', 'Removing element presets', static function (): int {
					return RDP_Resetter::remove_d5_presets( 'module' );
				} ),
				$legacy,
			],
			static function () use ( $module ): array {
				return [ self::count( 'Element presets', $module() ) ];
			}
		);

		$actions['d5_group_presets'] = self::action(
			'd5_group_presets',
			'Reset Option Group Presets',
			'presets',
			[
				self::step( 'presets.group', 'Removing option group presets', static function (): int {
					return RDP_Resetter::remove_d5_presets( 'group' );
				} ),
			],
			static function () use ( $group ): array {
				return [ self::count( 'Option group presets', $group() ) ];
			}
		);

		$actions['d5_all_presets'] = self::action(
			'd5_all_presets',
			'Reset All Presets',
			'presets',
			[
				self::step( 'presets.all', 'Removing all presets', static function (): int {
					return RDP_Resetter::remove_d5_presets( null );
				} ),
				$legacy,
			],
			static function () use ( $module, $group ): array {
				return [
					self::count( 'Element presets', $module() ),
					self::count( 'Option group presets', $group() ),
				];
			}
		);

		$variable_counts = static function ( string $type ): array {
			$c = RDP_Resetter::count_variables( $type );
			return [
				self::count( 'Active', $c['active'] ),
				self::count( 'Archived / inactive', $c['archived'] ),
			];
		};

		foreach ( self::type_labels() as $type => $label ) {
			$lower = strtolower( $label );
			$actions[ 'gv_' . $type ] = self::action(
				'gv_' . $type,
				'Reset Global ' . $label,
				'variables',
				[
					self::step(
						'vars.' . $type,
						'Removing global ' . $lower,
						'colors' === $type
							? [ 'RDP_Resetter', 'remove_colors' ]
							: static function () use ( $type ): int {
								return RDP_Resetter::remove_variable_type( $type );
							}
					),
					self::step( 'config.' . $type, 'Removing ' . $lower . ' modes & groups', static function () use ( $type ): int {
						return RDP_Resetter::remove_type_configuration( $type );
					} ),
				],
				static function () use ( $variable_counts, $type ): array {
					return $variable_counts( $type );
				}
			);
		}

		$actions['gv_all'] = self::action(
			'gv_all',
			'Reset All Global Variables',
			'variables',
			[
				self::step( 'vars.all', 'Removing all global variables', [ 'RDP_Resetter', 'remove_all_variables' ] ),
				self::step( 'config.all', 'Removing all modes & groups', [ 'RDP_Resetter', 'remove_all_configuration' ] ),
			],
			static function (): array {
				$counts = [];
				foreach ( self::type_labels() as $type => $label ) {
					$c = RDP_Resetter::count_variables( $type );
					if ( $c['active'] ) {
						$counts[] = self::count( $label . ': active', $c['active'] );
					}
					if ( $c['archived'] ) {
						$counts[] = self::count( $label . ': archived', $c['archived'] );
					}
				}
				return $counts;
			}
		);

		$actions['gv_modes'] = self::action(
			'gv_modes',
			'Reset Variable Modes',
			'modes',
			[
				self::step( 'modes.bake', 'Keeping default mode values', [ 'RDP_Resetter', 'bake_default_modes' ] ),
				self::step( 'modes.remove', 'Removing variable modes', [ 'RDP_Resetter', 'remove_modes' ] ),
			],
			static function (): array {
				return [
					self::count( 'Modes', RDP_Resetter::count_modes() ),
					self::count( 'Variables keeping their default value', RDP_Resetter::count_bakeable() ),
				];
			}
		);

		$actions['gv_groups'] = self::action(
			'gv_groups',
			'Reset Variable Groups',
			'modes',
			[ self::step( 'groups.remove', 'Removing variable groups', [ 'RDP_Resetter', 'remove_groups' ] ) ],
			static function (): array {
				return [ self::count( 'Groups', RDP_Resetter::count_groups() ) ];
			}
		);

		return $actions;
	}
}
