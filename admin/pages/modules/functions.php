<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
require_once GMEDIA_ABSPATH . 'admin/module-install.php';

/**
 * Modules functions
 */

/**
 * @param array $module
 *
 * @return array
 */
function gmedia_module_action_buttons( $module ) {
	global $gmCore, $gmProcessor, $gmGallery;

	$buttons = array();
	if ( ( 'remote' === $module['place'] ) && ! empty( $module['buy'] ) ) {
		//$sale = !empty($module['sale'])? 'onsale' : '';
		$buttons['buy'] = '<a class="btn btn-primary" href="' . esc_url( $module['buy'] ) . '" target="_blank">' . esc_html__( 'Buy Now (no license required)', 'grand-media' ) . ' <span>' . esc_html( $module['price'] ) . '</span></a>';
	}

	$has_premium = gmedia_has_premium_license();

	if ( ( ! empty( $module['status'] ) && 'premium' === $module['status'] ) && empty( $module['buy'] ) && ! $has_premium ) {
		$buttons['premium'] = '<a class="btn btn-success" style="font-weight: bold;" href="' . esc_url( admin_url( 'admin.php?page=GrandMedia-pricing' ) ) . '">' . esc_html__( 'Get Premium', 'grand-media' ) . '</a>';
	} else {
		if ( 'remote' === $module['place'] && ! empty( $module['download'] ) ) {
			if ( ( ! empty( $module['status'] ) && 'premium' === $module['status'] ) && ! $has_premium ) {
				$buttons['premium'] = '<a class="btn btn-success" style="font-weight: bold;" href="' . esc_url( admin_url( 'admin.php?page=GrandMedia-pricing' ) ) . '">' . esc_html__( 'Get Premium', 'grand-media' ) . '</a>';
			} else {
				$buttons['install'] = '<a class="btn btn-primary ' . ( gmedia_can_manage_module_files() ? 'module_install' : 'disabled' ) . '" data-module="' . esc_attr( $module['name'] ) . '" data-loading-text="' . esc_attr__( 'Loading...', 'grand-media' ) . '" href="' . esc_url( $module['download'] ) . '">' . esc_html__( 'Install Module', 'grand-media' ) . '</a>';
			}
		} elseif ( 'remote' !== $module['place'] ) {
			$buttons['create'] = '<a class="btn btn-success" href="' . esc_url( $gmCore->get_admin_url( array( 'page' => 'GrandMedia_Galleries', 'gallery_module' => $module['name'] ), array(), true ) ) . '">' . esc_html__( 'Create Gallery', 'grand-media' ) . '</a>';
		}
	}

	if ( ! empty( $module['demo'] ) && '#' !== $module['demo'] ) {
		$buttons['demo'] = '<a class="btn btn-secondary" target="_blank" href="' . esc_url( $module['demo'] ) . '">' . esc_html__( 'View Demo', 'grand-media' ) . '</a>';
	}
	if ( ! empty( $module['update'] ) && 'remote' !== $module['place'] ) {
		if ( empty( $module['buy'] ) ) {
			if ( gmedia_can_manage_module_files() && ( 'free' === $module['status'] || $has_premium ) ) {
				$buttons['update'] = '<a class="btn btn-warning module_install" data-module="' . esc_attr( $module['name'] ) . '" data-loading-text="' . esc_attr__( 'Loading...', 'grand-media' ) . '" href="' . esc_url( $module['download'] ) . '">' . esc_html( __( 'Update Module', 'grand-media' ) . " (v{$module['update']})" ) . '</a>';
			}
		} else {
			if ( gmedia_can_manage_module_files() && ! empty( $module['download'] ) && $has_premium ) {
				$buttons['update'] = '<a class="btn btn-warning module_install" data-module="' . esc_attr( $module['name'] ) . '" data-loading-text="' . esc_attr__( 'Loading...', 'grand-media' ) . '" href="' . esc_url( $module['download'] ) . '">' . esc_html( __( 'Update Module (license required)', 'grand-media' ) . " (v{$module['update']})" ) . '</a>';
			}
			$buttons['update2'] = '<a class="btn btn-warning" target="_blank" href="' . esc_url( $module['buy'] ) . '">' . esc_html( __( 'Download Update (no license required)', 'grand-media' ) . " (v{$module['update']})" ) . '</a>';
		}
	}
	if ( ( 'remote' !== $module['place'] ) && ( 'amron' !== $module['name'] ) && gmedia_can_manage_module_files( 'delete_plugins' ) ) {
		$buttons['delete'] = '<a class="btn btn-danger" href="' . wp_nonce_url( $gmCore->get_admin_url( array( 'delete_module' => $module['name'] ), array(), $gmProcessor->url ), 'gmedia_module_delete', '_wpnonce_module_delete' ) . '">' . esc_html__( 'Delete Module', 'grand-media' ) . '</a>';
	}
	if ( ! empty( $module['download'] ) && ( 'free' === $module['status'] || $has_premium ) ) {
		$buttons['download'] = '<a class="btn btn-link" href="' . esc_url( $module['download'] ) . '" download="' . esc_attr( $module['name'] ) . '">' . esc_html__( 'Download module ZIP', 'grand-media' ) . '</a>';
	}

	return $buttons;
}

function gmedia_module_preset_more_data( &$item ) {
	global $gmCore, $user_ID;

	if ( ! $item || is_wp_error( $item ) ) {
		$item = new stdClass();
		gmedia_module_preset_more_data( $item );

		return;
	}

	if ( empty( $item->term_id ) ) {
		$item->term_id     = 0;
		$item->name        = '';
		$item->taxonomy    = 'gmedia_module';
		$item->description = array();
		$item->global      = $user_ID;
		$item->status      = $gmCore->_get( 'preset_module', 'amron' );
	} else {
		$preset_module = $gmCore->_get( 'preset_module' );
		if ( $preset_module && $item->status !== $preset_module ) {
			$item = new stdClass();
			gmedia_module_preset_more_data( $item );

			return;
		}

		$item->name = trim( str_replace( '[' . $item->status . ']', '', $item->name ) );
	}

	$item->module = $gmCore->get_module_path( $item->status );

	$module_info = array( 'type' => '&#8212;' );
	if ( is_file( $item->module['path'] . '/index.php' ) ) {
		include $item->module['path'] . '/index.php';

		$item->module['info'] = $module_info;
	} else {
		$item->module['broken'] = true;
	}

	$getModulePreset          = $gmCore->getModulePreset( $item->status );
	$item->module['name']     = $getModulePreset['module'];
	$item->module['settings'] = $gmCore->array_replace_recursive( $getModulePreset['settings'][ $getModulePreset['module'] ], maybe_unserialize( $item->description ) );

	$item = apply_filters( 'gmedia_module_preset_more_data', $item );
}
