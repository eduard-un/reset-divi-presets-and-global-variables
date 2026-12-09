<?php
/**
 * Tools -> Reset Divi Presets: per-user keyboard shortcut settings.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class RDP_Settings_Page {

	const SLUG = 'reset-divi-presets';
	const HOOK = 'tools_page_reset-divi-presets';

	public static function init(): void {
		add_action( 'admin_menu', [ __CLASS__, 'add_menu' ] );
		add_action( 'admin_enqueue_scripts', [ __CLASS__, 'enqueue' ] );
		add_action( 'admin_post_rdp_save_shortcuts', [ __CLASS__, 'handle_save' ] );
		add_action( 'admin_post_rdp_reset_shortcuts', [ __CLASS__, 'handle_reset' ] );
	}

	public static function add_menu(): void {
		// Without Divi the action list is empty, and saving would erase stored shortcuts.
		if ( '' === RDP_Actions::context() ) {
			return;
		}
		add_management_page(
			__( 'Reset Divi Presets', 'reset-divi-presets' ),
			__( 'Reset Divi Presets', 'reset-divi-presets' ),
			'manage_options',
			self::SLUG,
			[ __CLASS__, 'render' ]
		);
	}

	private static function page_url( array $args = [] ): string {
		return add_query_arg( array_merge( [ 'page' => self::SLUG ], $args ), admin_url( 'tools.php' ) );
	}

	/**
	 * Group key => header label, in popup order, then any unknown groups.
	 *
	 * @param array<string,array> $actions
	 * @return array<string,string>
	 */
	private static function groups( array $actions ): array {
		$groups = [
			'presets'   => __( 'Presets', 'reset-divi-presets' ),
			'variables' => __( 'Global Variables', 'reset-divi-presets' ),
			'modes'     => __( 'Modes & Groups', 'reset-divi-presets' ),
			'd4'        => __( 'Divi 4', 'reset-divi-presets' ),
		];
		foreach ( $actions as $action ) {
			$key = (string) $action['group'];
			if ( ! isset( $groups[ $key ] ) ) {
				$groups[ $key ] = $key;
			}
		}
		return $groups;
	}

	public static function enqueue( string $hook ): void {
		if ( self::HOOK !== $hook || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		RDP_Admin_Bar::register_keys();
		wp_enqueue_style( 'rdp-settings', RDP_URL . 'assets/css/rdp-settings.css', [], RDP_VERSION );
		wp_enqueue_script( 'rdp-settings', RDP_URL . 'assets/js/rdp-settings.js', [ 'rdp-keys' ], RDP_VERSION, true );

		$labels = [ 'palette' => __( 'Command palette', 'reset-divi-presets' ) ];
		foreach ( RDP_Actions::public_list() as $id => $action ) {
			$labels[ $id ] = $action['label'];
		}
		wp_localize_script( 'rdp-settings', 'RDP_SETTINGS', [
			'labels' => $labels,
			'i18n'   => [
				'record'      => __( 'Record', 'reset-divi-presets' ),
				'recording'   => __( 'Press a shortcut…', 'reset-divi-presets' ),
				'clear'       => __( 'Clear', 'reset-divi-presets' ),
				'invalid'     => __( 'Use Ctrl, Alt or Cmd/Win (Meta) plus a key.', 'reset-divi-presets' ),
				/* translators: %s: action label */
				'duplicate'   => __( 'Already used by %s', 'reset-divi-presets' ),
				'reserved'    => __( 'Also used by your browser or Divi', 'reset-divi-presets' ),
				'notAssigned' => __( 'Not assigned', 'reset-divi-presets' ),
			],
		] );
	}

	public static function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'reset-divi-presets' ), '', [ 'response' => 403 ] );
		}

		$actions   = RDP_Actions::public_list();
		$shortcuts = RDP_Shortcuts::for_user( get_current_user_id() );
		$groups    = self::groups( $actions );

		echo '<div class="wrap rdp-settings">';
		echo '<h1>' . esc_html__( 'Reset Divi Presets', 'reset-divi-presets' ) . '</h1>';
		self::notices( $actions );
		echo '<p>' . esc_html__( 'Shortcuts are personal; each admin sets their own.', 'reset-divi-presets' ) . '</p>';

		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" id="rdp-shortcuts-form">';
		echo '<input type="hidden" name="action" value="rdp_save_shortcuts">';
		wp_nonce_field( 'rdp_save_shortcuts' );
		echo '<table class="widefat striped rdp-shortcuts"><thead><tr><th>' . esc_html__( 'Action', 'reset-divi-presets' ) . '</th><th>' . esc_html__( 'Shortcut', 'reset-divi-presets' ) . '</th><th></th></tr></thead><tbody>';

		self::row( 'palette', __( 'Command palette', 'reset-divi-presets' ), $shortcuts['palette'] ?? '' );
		foreach ( $groups as $key => $heading ) {
			$rows = array_filter( $actions, static function ( $a ) use ( $key ) {
				return (string) $a['group'] === $key;
			} );
			if ( ! $rows ) {
				continue;
			}
			echo '<tr class="rdp-group-row"><th colspan="3">' . esc_html( $heading ) . '</th></tr>';
			foreach ( $rows as $id => $action ) {
				self::row( (string) $id, (string) $action['label'], $shortcuts[ $id ] ?? '' );
			}
		}

		echo '</tbody></table>';
		echo '<p class="submit"><button type="submit" class="button button-primary">' . esc_html__( 'Save shortcuts', 'reset-divi-presets' ) . '</button></p>';
		echo '</form>';

		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		echo '<input type="hidden" name="action" value="rdp_reset_shortcuts">';
		wp_nonce_field( 'rdp_reset_shortcuts' );
		echo '<button type="submit" class="button">' . esc_html__( 'Reset to defaults', 'reset-divi-presets' ) . '</button>';
		echo '</form></div>';
	}

	private static function row( string $id, string $label, string $combo ): void {
		echo '<tr class="rdp-row" data-id="' . esc_attr( $id ) . '">';
		echo '<td>' . esc_html( $label ) . '</td>';
		echo '<td><input type="text" class="rdp-visible regular-text" readonly value="' . esc_attr( $combo ) . '" aria-label="' . esc_attr( $label ) . '"> ';
		echo '<input type="hidden" class="rdp-value" name="rdp_shortcuts[' . esc_attr( $id ) . ']" value="' . esc_attr( $combo ) . '"> ';
		echo '<button type="button" class="button rdp-record">' . esc_html__( 'Record', 'reset-divi-presets' ) . '</button> ';
		echo '<button type="button" class="button rdp-clear">' . esc_html__( 'Clear', 'reset-divi-presets' ) . '</button></td>';
		echo '<td class="rdp-warning" aria-live="polite"></td>';
		echo '</tr>';
	}

	private static function notices( array $actions ): void {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- display only.
		if ( isset( $_GET['rdp_saved'] ) ) {
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Shortcuts saved.', 'reset-divi-presets' ) . '</p></div>';
		}
		if ( isset( $_GET['rdp_reset'] ) ) {
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Shortcuts reset to defaults.', 'reset-divi-presets' ) . '</p></div>';
		}
		if ( isset( $_GET['rdp_error'] ) ) {
			$code  = sanitize_key( wp_unslash( $_GET['rdp_error'] ) );
			$field = isset( $_GET['rdp_field'] ) ? sanitize_key( wp_unslash( $_GET['rdp_field'] ) ) : '';
			$name  = 'palette' === $field ? __( 'Command palette', 'reset-divi-presets' ) : ( $actions[ $field ]['label'] ?? '' );
			if ( 'rdp_duplicate_shortcut' === $code ) {
				$msg = __( 'Each shortcut can only be assigned once.', 'reset-divi-presets' );
			} else {
				$msg = __( 'That shortcut is not valid. Use Ctrl, Alt or Cmd/Win (Meta) plus one key.', 'reset-divi-presets' );
			}
			if ( '' !== $name ) {
				$msg .= ' (' . $name . ')';
			}
			echo '<div class="notice notice-error"><p>' . esc_html( $msg ) . '</p></div>';
		}
		// phpcs:enable
	}

	/**
	 * Validate and store the posted map; returns the redirect URL.
	 *
	 * @param array<string,mixed> $post Unslashed $_POST.
	 */
	public static function process_save( array $post ): string {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'reset-divi-presets' ), '', [ 'response' => 403 ] );
		}
		$raw   = isset( $post['rdp_shortcuts'] ) && is_array( $post['rdp_shortcuts'] ) ? $post['rdp_shortcuts'] : [];
		$input = [];
		foreach ( $raw as $id => $combo ) {
			$input[ sanitize_key( (string) $id ) ] = is_string( $combo ) ? sanitize_text_field( $combo ) : '';
		}
		$result = RDP_Shortcuts::save( get_current_user_id(), $input );
		if ( is_wp_error( $result ) ) {
			$data = $result->get_error_data();
			$args = [ 'rdp_error' => $result->get_error_code() ];
			if ( is_array( $data ) && ! empty( $data['action'] ) ) {
				$args['rdp_field'] = $data['action'];
			}
			return self::page_url( $args );
		}
		return self::page_url( [ 'rdp_saved' => 1 ] );
	}

	public static function handle_save(): void {
		check_admin_referer( 'rdp_save_shortcuts' );
		wp_safe_redirect( self::process_save( wp_unslash( $_POST ) ) );
		exit;
	}

	public static function handle_reset(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'reset-divi-presets' ), '', [ 'response' => 403 ] );
		}
		check_admin_referer( 'rdp_reset_shortcuts' );
		RDP_Shortcuts::reset( get_current_user_id() );
		wp_safe_redirect( self::page_url( [ 'rdp_reset' => 1 ] ) );
		exit;
	}
}
