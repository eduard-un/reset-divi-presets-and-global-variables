<?php
function rdp_fixture_presets() {
	RDP_Store::delete_prefixed( 'builder_presets_history_item_' );
	update_option( 'et_divi_builder_global_presets_d5', [
		'module' => [
			'divi/button' => [ 'default' => 'p1', 'items' => [ 'p1' => [ 'id' => 'p1' ], 'p2' => [ 'id' => 'p2' ] ] ],
			'divi/text'   => [ 'default' => 'p3', 'items' => [ 'p3' => [ 'id' => 'p3' ] ] ],
		],
		'group'  => [
			'divi/font' => [ 'default' => 'g1', 'items' => [ 'g1' => [ 'id' => 'g1' ] ] ],
		],
	], false );
	update_option( 'et_divi_builder_global_presets_ng', [ 'et_pb_button' => [ 'default' => 'd1', 'presets' => [ 'd1' => [], 'd2' => [] ] ] ], false );
	update_option( 'et_divi_builder_global_presets_history_ng', (object) [ 'history' => [ [ 1 ] ], 'index' => 0 ], false );
	update_option( 'et_divi_builder_presets_history_item_0', [ 1 ], false );
	update_option( 'et_divi_builder_presets_history_meta', [ 'index' => 0, 'size' => 1 ], false );
	update_option( 'et_divi_builder_is_legacy_presets_imported_to_d5', '', false );
}

function rdp_fixture_variables() {
	$opts = get_option( 'et_divi' );
	$opts = is_array( $opts ) ? $opts : [];
	$opts['divi_color_palette'] = '#111|#222';
	update_option( 'et_divi', $opts );
	update_option( 'et_divi_global_variables', [
		'numbers'   => [ 'gvid-n1' => [ 'id' => 'gvid-n1', 'value' => '10px', 'status' => 'active' ], 'gvid-n2' => [ 'id' => 'gvid-n2', 'value' => '2', 'status' => 'archived' ] ],
		'gradients' => [ 'gvid-g1' => [ 'id' => 'gvid-g1', 'value' => 'x', 'status' => 'archived' ] ],
		'fonts'     => [ 'gvid-f1' => [ 'id' => 'gvid-f1', 'value' => 'Inter', 'status' => 'active' ] ],
	], false );
	RDP_Store::theme_set( 'et_global_data', [ 'global_colors' => [
		'gcid-a' => [ 'id' => 'gcid-a', 'color' => '#000', 'status' => 'active' ],
		'gcid-b' => [ 'id' => 'gcid-b', 'color' => '#111', 'status' => 'inactive' ],
	] ] );
	RDP_Store::theme_set( 'et_global_colors', [ 'gcid-old' => [ 'color' => '#fff' ] ] );
	update_option( 'et_divi_variable_configuration', [
		'numbers' => [ 'defaultModeId' => 'vm-desk', 'modes' => [
			[ 'id' => 'vm-desk', 'enabled' => true, 'definitions' => [ 'gvid-n1' => '12px', 'gvid-gone' => '1px' ] ],
			[ 'id' => 'vm-mob',  'enabled' => true, 'definitions' => [ 'gvid-n1' => '8px' ] ],
		], 'groups' => [ [ 'id' => 'vg-sp', 'label' => 'Spacing', 'variableIds' => [ 'gvid-n1' ] ] ] ],
		'colors'  => [ 'defaultModeId' => 'vm-light', 'modes' => [
			[ 'id' => 'vm-light', 'enabled' => true, 'definitions' => [ 'gcid-a' => '#222', 'gcid-primary-color' => '#f00' ] ],
		], 'groups' => [] ],
	], false );
}
