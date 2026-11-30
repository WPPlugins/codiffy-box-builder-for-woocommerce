<?php
/**
 * Plugin Name:       Codiffy Box Builder for WooCommerce
 * Plugin URI:        https://codiffy.com/plugins/codiffy-box-builder-for-woocommerce/
 * Description:       Adds a "Box (build your own)" product type: customers fill a gift or mix-and-match box from the products you choose, with live totals and server-checked rules.
 * Version:           1.0.1
 * Requires at least: 6.5
 * Requires PHP:      7.4
 * Requires Plugins:  woocommerce
 * Author:            Codiffy
 * Author URI:        https://codiffy.com/
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       codiffy-box-builder-for-woocommerce
 * WC requires at least: 8.0
 * WC tested up to:   11.3
 *
 * @package Codiffy_Box_Builder
 */

defined( 'ABSPATH' ) || exit;

define( 'CODIFFY_BOX_BUILDER_VERSION', '1.0.1' );
define( 'CODIFFY_BOX_BUILDER_FILE', __FILE__ );
define( 'CODIFFY_BOX_BUILDER_DIR', plugin_dir_path( __FILE__ ) );
define( 'CODIFFY_BOX_BUILDER_URL', plugin_dir_url( __FILE__ ) );
define( 'CODIFFY_BOX_BUILDER_DOCS_URL', 'https://codiffy.com/plugins/codiffy-box-builder-for-woocommerce/' );

/**
 * Declare compatibility with WooCommerce order storage (HPOS) and the block cart/checkout.
 */
add_action(
	'before_woocommerce_init',
	function () {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', __FILE__, true );
		}
	}
);

/**
 * IDs of all box products (any status).
 *
 * @return int[]
 */
function codiffy_box_builder_product_ids() {
	$term = get_term_by( 'slug', 'codiffy_box', 'product_type' );
	$ids  = $term ? get_objects_in_term( (int) $term->term_id, 'product_type' ) : array();
	return is_array( $ids ) ? array_map( 'absint', $ids ) : array();
}

/**
 * Without this plugin WooCommerce would treat a box as a simple product that can be bought empty,
 * so boxes are marked out of stock on deactivation. Their previous stock status is kept and restored on activation.
 */
register_deactivation_hook(
	__FILE__,
	function () {
		foreach ( codiffy_box_builder_product_ids() as $id ) {
			if ( '' === get_post_meta( $id, '_codiffy_box_stock_status', true ) ) {
				update_post_meta( $id, '_codiffy_box_stock_status', get_post_meta( $id, '_stock_status', true ) );
			}
			update_post_meta( $id, '_stock_status', 'outofstock' );
		}
		if ( function_exists( 'wc_delete_product_transients' ) ) {
			wc_delete_product_transients();
		}
	}
);

register_activation_hook(
	__FILE__,
	function () {
		foreach ( codiffy_box_builder_product_ids() as $id ) {
			$status = get_post_meta( $id, '_codiffy_box_stock_status', true );
			if ( '' !== $status ) {
				update_post_meta( $id, '_stock_status', $status );
				delete_post_meta( $id, '_codiffy_box_stock_status' );
			}
		}
		if ( function_exists( 'wc_delete_product_transients' ) ) {
			wc_delete_product_transients();
		}
	}
);

add_action(
	'plugins_loaded',
	function () {
		if ( ! class_exists( 'WooCommerce' ) ) {
			return; // WordPress 6.5+ blocks activation without WooCommerce; this guards older setups.
		}
		require_once CODIFFY_BOX_BUILDER_DIR . 'includes/class-codiffy-box-builder.php';
		require_once CODIFFY_BOX_BUILDER_DIR . 'includes/class-codiffy-box-builder-product.php';
		require_once CODIFFY_BOX_BUILDER_DIR . 'includes/class-codiffy-box-builder-admin.php';
		require_once CODIFFY_BOX_BUILDER_DIR . 'includes/class-codiffy-box-builder-frontend.php';
		require_once CODIFFY_BOX_BUILDER_DIR . 'includes/class-codiffy-box-builder-cart.php';
		Codiffy_Box_Builder::init();
		Codiffy_Box_Builder_Admin::init();
		Codiffy_Box_Builder_Frontend::init();
		Codiffy_Box_Builder_Cart::init();
	}
);
