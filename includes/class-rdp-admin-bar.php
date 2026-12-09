<?php
/**
 * Admin bar menu and asset loading. The popup JS drives the actions through the REST API.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class RDP_Admin_Bar {

	public static function init(): void {
		add_action( 'admin_bar_menu', [ __CLASS__, 'add_nodes' ], 100 );
		add_action( 'wp_enqueue_scripts', [ __CLASS__, 'enqueue' ] );
		add_action( 'admin_enqueue_scripts', [ __CLASS__, 'enqueue' ] );
	}

	private static function is_allowed(): bool {
		return current_user_can( 'manage_options' ) && '' !== RDP_Actions::context();
	}

	private static function hint( string $combo ): string {
		return '<span class="rdp-hint" data-rdp-shortcut="' . esc_attr( $combo ) . '"></span>';
	}

	public static function add_nodes( WP_Admin_Bar $bar ): void {
		if ( ! self::is_allowed() ) {
			return;
		}

		$context   = RDP_Actions::context();
		$actions   = RDP_Actions::all();
		$shortcuts = RDP_Shortcuts::for_user( get_current_user_id() );

		$bar->add_node( [
			'id'    => 'rdp-root',
			'title' => '<span class="rdp-label">' . esc_html__( 'Reset Divi Presets', 'reset-divi-presets' ) . '</span>' . self::hint( $shortcuts['palette'] ?? '' ),
			'href'  => '#',
		] );

		$groups = [
			'presets'   => __( 'Divi 5 Presets', 'reset-divi-presets' ),
			'variables' => __( 'Divi 5 Global Variables', 'reset-divi-presets' ),
			'modes'     => __( 'Variable Modes & Groups', 'reset-divi-presets' ),
		];
		if ( 'd5' === $context ) {
			foreach ( $groups as $key => $label ) {
				$bar->add_node( [
					'id'     => 'rdp-group-' . $key,
					'title'  => esc_html( $label ),
					'parent' => 'rdp-root',
					'href'   => '#',
				] );
			}
		}

		foreach ( $actions as $id => $action ) {
			$parent = isset( $groups[ $action['group'] ] ) && 'd5' === $context ? 'rdp-group-' . $action['group'] : 'rdp-root';
			$class  = in_array( $id, [ 'd5_all_presets', 'gv_all' ], true ) ? 'rdp-action rdp-separated' : 'rdp-action';
			$bar->add_node( [
				'id'     => 'rdp-action-' . $id,
				'title'  => '<span class="rdp-label">' . esc_html( $action['label'] ) . '</span>' . self::hint( $shortcuts[ $id ] ?? '' ),
				'parent' => $parent,
				'href'   => '#',
				'meta'   => [ 'class' => $class ],
			] );
		}
	}

	/**
	 * Register (not enqueue) the shared key helper. Safe to call repeatedly.
	 */
	public static function register_keys(): void {
		if ( ! wp_script_is( 'rdp-keys', 'registered' ) ) {
			wp_register_script( 'rdp-keys', RDP_URL . 'assets/js/rdp-keys.js', [], RDP_VERSION, true );
		}
	}

	public static function enqueue(): void {
		if ( ! is_admin_bar_showing() || ! self::is_allowed() ) {
			return;
		}

		self::register_keys();
		wp_enqueue_script( 'rdp-keys' );
		wp_enqueue_script( 'rdp-ui', RDP_URL . 'assets/js/rdp-ui.js', [ 'rdp-keys' ], RDP_VERSION, true );
		wp_localize_script( 'rdp-ui', 'RDP_DATA', [
			'restRoot'        => esc_url_raw( rest_url( 'rdp/v1/' ) ),
			'nonce'           => wp_create_nonce( 'wp_rest' ),
			'actions'         => RDP_Actions::public_list(),
			'shortcuts'       => RDP_Shortcuts::for_user( get_current_user_id() ),
			'cssUrl'          => RDP_URL . 'assets/css/rdp-popup.css?ver=' . RDP_VERSION,
			'settingsUrl'     => admin_url( 'tools.php?page=reset-divi-presets' ),
			'i18n'            => self::i18n(),
		] );

		// wp_localize_script casts top-level scalars to strings, so set the boolean separately.
		$is_vb = isset( $_GET['et_fb'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		wp_add_inline_script( 'rdp-ui', 'RDP_DATA.isVisualBuilder = ' . wp_json_encode( $is_vb ) . ';', 'before' );

		wp_add_inline_style( 'admin-bar', '#wpadminbar .rdp-separated{border-top:1px solid rgba(255,255,255,.2);margin-top:4px;padding-top:4px}#wpadminbar .rdp-hint{float:right;margin-left:24px;opacity:.6}#wpadminbar .rdp-hint:empty{display:none}' );
	}

	private static function i18n(): array {
		return [
			'warnPresets'   => __( 'Pages using these presets will lose that styling.', 'reset-divi-presets' ),
			'warnVariables' => __( 'Pages and presets using these will lose that styling.', 'reset-divi-presets' ),
			'warnBuilder'   => __( 'Unsaved changes in the builder will be lost. The builder will reload when the reset finishes.', 'reset-divi-presets' ),
			'confirm'       => __( 'Reset', 'reset-divi-presets' ),
			'cancel'        => __( 'Cancel', 'reset-divi-presets' ),
			'close'         => __( 'Close', 'reset-divi-presets' ),
			'settings'      => __( 'Settings', 'reset-divi-presets' ),
			'loading'          => __( 'Loading…', 'reset-divi-presets' ),
			'none'             => __( 'None', 'reset-divi-presets' ),
			'nothingToReset'   => __( 'Nothing to reset.', 'reset-divi-presets' ),
			'retry'            => __( 'Retry', 'reset-divi-presets' ),
			'errorGeneric'     => __( 'Something went wrong. Please try again.', 'reset-divi-presets' ),
			/* translators: %d: number of items removed */
			'doneRemoved'      => __( 'Done. %d items removed.', 'reset-divi-presets' ),
			'doneNothing'      => __( 'Done. Nothing needed removing.', 'reset-divi-presets' ),
			'reloading'        => __( 'Reloading builder…', 'reset-divi-presets' ),
			'paletteTitle'     => __( 'Reset Divi Presets', 'reset-divi-presets' ),
			'paletteSearch'    => __( 'Search resets…', 'reset-divi-presets' ),
			'noResults'        => __( 'No matching resets.', 'reset-divi-presets' ),
			'customizeShortcuts' => __( 'Customize shortcuts', 'reset-divi-presets' ),
			'groupPresets'     => __( 'Presets', 'reset-divi-presets' ),
			'groupVariables'   => __( 'Global Variables', 'reset-divi-presets' ),
			'groupModes'       => __( 'Modes & Groups', 'reset-divi-presets' ),
			'groupD4'          => __( 'Divi 4', 'reset-divi-presets' ),
		];
	}
}
