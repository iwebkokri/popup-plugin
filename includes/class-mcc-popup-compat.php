<?php
/**
 * Page builder / theme compatibility helpers (Bricks, Elementor, others).
 *
 * @package MCC_Popup
 */

defined( 'ABSPATH' ) || exit;

class MCC_Popup_Compat {

	/**
	 * Are we inside a visual builder canvas / preview where a popup would just get in the way?
	 *
	 * Popups are never printed while editing with Bricks, Elementor, Divi, Beaver Builder or
	 * Oxygen, nor in the Customizer preview. Every call into a third-party API is guarded, so a
	 * renamed function can never cause a fatal error.
	 *
	 * @return bool
	 */
	public static function is_builder_context() {
		$builder = false;

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only detection of builder URLs.

		// Bricks.
		foreach ( array( 'bricks_is_builder', 'bricks_is_builder_main', 'bricks_is_builder_iframe', 'bricks_is_builder_call' ) as $fn ) {
			if ( function_exists( $fn ) && call_user_func( $fn ) ) {
				$builder = true;
				break;
			}
		}
		if ( isset( $_GET['bricks'] ) ) {
			$builder = true;
		}

		// Elementor.
		if ( ! $builder && class_exists( '\Elementor\Plugin' ) && isset( \Elementor\Plugin::$instance ) ) {
			$elementor = \Elementor\Plugin::$instance;
			if ( isset( $elementor->preview ) && method_exists( $elementor->preview, 'is_preview_mode' ) && $elementor->preview->is_preview_mode() ) {
				$builder = true;
			} elseif ( isset( $elementor->editor ) && method_exists( $elementor->editor, 'is_edit_mode' ) && $elementor->editor->is_edit_mode() ) {
				$builder = true;
			}
		}
		if ( isset( $_GET['elementor-preview'] ) ) {
			$builder = true;
		}

		// Other builders: Divi, Beaver Builder, Oxygen.
		foreach ( array( 'et_fb', 'fl_builder', 'ct_builder' ) as $param ) {
			if ( isset( $_GET[ $param ] ) ) {
				$builder = true;
			}
		}

		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		if ( function_exists( 'is_customize_preview' ) && is_customize_preview() ) {
			$builder = true;
		}

		/**
		 * Filter: treat the current request as a builder / preview request.
		 *
		 * @param bool $builder Whether a builder is active.
		 */
		return (bool) apply_filters( 'mcc_popup/is_builder_context', $builder );
	}

	/**
	 * ID of the page / post / product the visitor is looking at (0 for archives, search, 404…).
	 *
	 * Term archives are deliberately NOT reported here: get_queried_object_id() would return a
	 * term ID that could collide with a real post ID.
	 *
	 * @return int
	 */
	public static function current_post_id() {
		// WooCommerce shop: the queried object is the product archive, not the Shop page.
		if ( function_exists( 'is_shop' ) && function_exists( 'wc_get_page_id' ) && is_shop() ) {
			$shop = (int) wc_get_page_id( 'shop' );
			if ( $shop > 0 ) {
				return $shop;
			}
		}

		$object = get_queried_object();
		return $object instanceof WP_Post ? (int) $object->ID : 0;
	}
}
