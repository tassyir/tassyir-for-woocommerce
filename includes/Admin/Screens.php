<?php
/**
 * Where in wp-admin the plugin's notices may appear.
 *
 * @package Tassyir\WooCommerce
 */

namespace Tassyir\WooCommerce\Admin;

defined( 'ABSPATH' ) || exit;

/**
 * Notices stay where they are useful: the Dashboard home, the Plugins page and WooCommerce's own
 * screens (orders, products, settings). Never on posts, pages, media, users, …
 */
final class Screens {

	/**
	 * Whether the current screen is one of them.
	 */
	public static function shows_notices(): bool {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen instanceof \WP_Screen ) {
			return false;
		}
		if ( in_array( $screen->id, array( 'dashboard', 'plugins' ), true ) ) {
			return true;
		}
		return 0 === strpos( $screen->id, 'woocommerce_page_' )
			|| ( function_exists( 'wc_get_screen_ids' ) && in_array( $screen->id, wc_get_screen_ids(), true ) );
	}

	/**
	 * Whether the current screen is the plugin's own page (WooCommerce → Tassyir).
	 */
	public static function is_settings_page(): bool {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		return $screen instanceof \WP_Screen && false !== strpos( $screen->id, Settings_Page::SLUG );
	}
}
