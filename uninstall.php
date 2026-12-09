<?php
/**
 * Remove per-user data when the plugin is deleted.
 */
defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

delete_metadata( 'user', 0, 'rdp_shortcuts', '', true );
