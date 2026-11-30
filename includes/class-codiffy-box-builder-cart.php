<?php
/**
 * Cart, checkout, orders and stock for boxes.
 *
 * One cart line per box. The chosen contents (product ID => quantity) live in the cart item data, so they are part of
 * the cart item key: the same box with different contents becomes a separate line. Prices and rules are always
 * recomputed on the server.
 *
 * @package Codiffy_Box_Builder
 */

defined( 'ABSPATH' ) || exit;

/**
 * Cart and order hooks.
 */
class Codiffy_Box_Builder_Cart {

	const KEY = 'codiffy_box_contents';

	/**
	 * Register hooks.
	 */
	public static function init() {
		add_filter( 'woocommerce_add_to_cart_validation', array( __CLASS__, 'validate_add' ), 20, 6 );
		add_filter( 'woocommerce_add_cart_item_data', array( __CLASS__, 'add_cart_item_data' ), 10, 2 );
		add_filter( 'woocommerce_store_api_add_to_cart_data', array( __CLASS__, 'store_api_add_data' ), 10, 2 );
		add_filter( 'woocommerce_order_again_cart_item_data', array( __CLASS__, 'order_again' ), 10, 2 );
		add_action( 'woocommerce_cart_loaded_from_session', array( __CLASS__, 'check_cart' ), 20 );
		add_action( 'woocommerce_check_cart_items', array( __CLASS__, 'check_cart' ) );
		add_action( 'woocommerce_before_calculate_totals', array( __CLASS__, 'set_prices' ), 20 );
		add_filter( 'woocommerce_get_item_data', array( __CLASS__, 'item_data' ), 10, 2 );
		add_action( 'woocommerce_checkout_create_order_line_item', array( __CLASS__, 'order_line_item' ), 10, 3 );
		add_action( 'woocommerce_reduce_order_stock', array( __CLASS__, 'reduce_stock' ) );
		add_action( 'woocommerce_restore_order_stock', array( __CLASS__, 'restore_stock' ) );
		add_action( 'woocommerce_refund_created', array( __CLASS__, 'refund_restock' ), 10, 2 );
	}

	/**
	 * Contents posted by the builder form.
	 *
	 * @return array|WP_Error
	 */
	private static function posted_contents() {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- WooCommerce's add-to-cart form has no nonce (it must work on cached pages); every value is validated against the box rules below.
		$raw = isset( $_POST['codiffy_box_qty'] ) ? map_deep( wp_unslash( $_POST['codiffy_box_qty'] ), 'sanitize_text_field' ) : null;
		return Codiffy_Box_Builder::parse_contents( $raw );
	}

	/**
	 * Product ID => quantity needed by one cart line (a standalone item, or everything inside a box).
	 *
	 * @param array $item Cart item.
	 * @return array
	 */
	private static function line_needs( $item ) {
		if ( isset( $item[ self::KEY ] ) && is_array( $item[ self::KEY ] ) ) {
			$needs = array();
			foreach ( $item[ self::KEY ] as $id => $qty ) {
				$needs[ absint( $id ) ] = (int) $qty * (int) $item['quantity'];
			}
			return $needs;
		}
		$id = ! empty( $item['variation_id'] ) ? $item['variation_id'] : $item['product_id'];
		return array( absint( $id ) => (int) $item['quantity'] );
	}

	/**
	 * Add up needs.
	 *
	 * @param array $total Running totals.
	 * @param array $add   Needs to add.
	 * @return array
	 */
	private static function add_needs( $total, $add ) {
		foreach ( $add as $id => $qty ) {
			$total[ $id ] = ( isset( $total[ $id ] ) ? $total[ $id ] : 0 ) + $qty;
		}
		return $total;
	}

	/**
	 * Validate a box before it is added (classic form, AJAX, Store API and "order again" all pass through here).
	 *
	 * @param bool  $passed         Validation so far.
	 * @param int   $product_id     Product ID.
	 * @param int   $quantity       Number of boxes.
	 * @param int   $variation_id   Unused.
	 * @param array $variations     Unused.
	 * @param array $cart_item_data Cart item data (Store API and "order again" pass the contents here).
	 * @return bool
	 */
	public static function validate_add( $passed, $product_id, $quantity = 1, $variation_id = 0, $variations = array(), $cart_item_data = array() ) {
		$box = wc_get_product( $product_id );
		if ( ! $passed || ! Codiffy_Box_Builder::is_box( $box ) ) {
			return $passed;
		}
		$contents = is_array( $cart_item_data ) && isset( $cart_item_data[ self::KEY ] ) ? $cart_item_data[ self::KEY ] : self::posted_contents();
		$reserved = array();
		if ( ! is_wp_error( $contents ) && WC()->cart ) {
			foreach ( WC()->cart->get_cart() as $item ) {
				$reserved = self::add_needs( $reserved, self::line_needs( $item ) );
			}
		}
		$result = is_wp_error( $contents ) ? $contents : Codiffy_Box_Builder::validate( $box, $contents, $quantity, $reserved );
		if ( is_wp_error( $result ) ) {
			wc_add_notice( $result->get_error_message(), 'error' );
			return false;
		}
		return true;
	}

	/**
	 * Store the posted contents with the cart line (they become part of the cart item key).
	 *
	 * @param array $data       Cart item data.
	 * @param int   $product_id Product ID.
	 * @return array
	 */
	public static function add_cart_item_data( $data, $product_id ) {
		if ( ! isset( $data[ self::KEY ] ) && Codiffy_Box_Builder::is_box( wc_get_product( $product_id ) ) ) {
			$contents = self::posted_contents();
			if ( ! is_wp_error( $contents ) ) {
				$data[ self::KEY ] = $contents;
			}
		}
		return $data;
	}

	/**
	 * Store API add-item: read `codiffy_box_qty` from the request so it goes through the same validation.
	 *
	 * @param array           $data    Add-to-cart data.
	 * @param WP_REST_Request $request Request.
	 * @return array
	 * @throws \Automattic\WooCommerce\StoreApi\Exceptions\RouteException When the contents cannot be read.
	 */
	public static function store_api_add_data( $data, $request ) {
		if ( ! Codiffy_Box_Builder::is_box( wc_get_product( isset( $data['id'] ) ? absint( $data['id'] ) : 0 ) ) ) {
			return $data;
		}
		$contents = Codiffy_Box_Builder::parse_contents( $request->get_param( 'codiffy_box_qty' ) );
		if ( is_wp_error( $contents ) ) {
			throw new \Automattic\WooCommerce\StoreApi\Exceptions\RouteException( 'codiffy_box_invalid', esc_html( $contents->get_error_message() ), 400 );
		}
		$data['cart_item_data'][ self::KEY ] = $contents;
		return $data;
	}

	/**
	 * "Order again" refills the box with the same contents (validated again before it is added).
	 *
	 * @param array                 $data Cart item data.
	 * @param WC_Order_Item_Product $item Order item.
	 * @return array
	 */
	public static function order_again( $data, $item ) {
		$contents = $item->get_meta( '_' . self::KEY, true );
		if ( is_array( $contents ) && $contents ) {
			$data[ self::KEY ] = array_map( 'absint', $contents );
		}
		return $data;
	}

	/**
	 * Re-check every box in the cart (on load and before checkout). Invalid boxes are removed with a notice.
	 *
	 * @param WC_Cart|null $cart Cart.
	 */
	public static function check_cart( $cart = null ) {
		$cart = $cart instanceof WC_Cart ? $cart : WC()->cart;
		if ( ! $cart ) {
			return;
		}
		$reserved = array();
		foreach ( $cart->get_cart() as $item ) {
			if ( ! Codiffy_Box_Builder::is_box( $item['data'] ) ) {
				$reserved = self::add_needs( $reserved, self::line_needs( $item ) );
			}
		}
		foreach ( $cart->get_cart() as $key => $item ) {
			if ( ! Codiffy_Box_Builder::is_box( $item['data'] ) ) {
				continue;
			}
			$contents = isset( $item[ self::KEY ] ) ? $item[ self::KEY ] : array();
			$result   = Codiffy_Box_Builder::validate( $item['data'], $contents, $item['quantity'], $reserved );
			if ( is_wp_error( $result ) ) {
				$cart->remove_cart_item( $key );
				/* translators: 1: box name, 2: reason. */
				wc_add_notice( sprintf( __( '“%1$s” was removed from your cart. %2$s', 'codiffy-box-builder-for-woocommerce' ), $item['data']->get_name(), $result->get_error_message() ), 'error' );
				continue;
			}
			$reserved = self::add_needs( $reserved, self::line_needs( $item ) );
		}
	}

	/**
	 * Set each box's price from its contents and the current item prices.
	 *
	 * @param WC_Cart $cart Cart.
	 */
	public static function set_prices( $cart ) {
		foreach ( $cart->get_cart() as $item ) {
			if ( isset( $item[ self::KEY ] ) && Codiffy_Box_Builder::is_box( $item['data'] ) ) {
				$item['data']->set_price( Codiffy_Box_Builder::price( $item['data'], $item[ self::KEY ] ) );
			}
		}
	}

	/**
	 * Show the contents under the box in the classic and block cart and checkout.
	 *
	 * @param array $data Item data.
	 * @param array $item Cart item.
	 * @return array
	 */
	public static function item_data( $data, $item ) {
		if ( ! empty( $item[ self::KEY ] ) && is_array( $item[ self::KEY ] ) ) {
			$label  = Codiffy_Box_Builder::contents_label( $item[ self::KEY ] );
			$data[] = array(
				'key'     => __( 'Box contents', 'codiffy-box-builder-for-woocommerce' ),
				'value'   => $label,
				'display' => esc_html( $label ),
			);
		}
		return $data;
	}

	/**
	 * Copy the contents to the order item: readable for people, and as IDs for stock handling.
	 *
	 * @param WC_Order_Item_Product $item   Order item.
	 * @param string                $key    Cart item key.
	 * @param array                 $values Cart item.
	 */
	public static function order_line_item( $item, $key, $values ) {
		if ( empty( $values[ self::KEY ] ) || ! is_array( $values[ self::KEY ] ) ) {
			return;
		}
		$item->add_meta_data( '_' . self::KEY, array_map( 'absint', $values[ self::KEY ] ), true );
		$item->add_meta_data( __( 'Box contents', 'codiffy-box-builder-for-woocommerce' ), Codiffy_Box_Builder::contents_label( $values[ self::KEY ] ), true );
	}

	/**
	 * Reduce the stock of every item inside the order's boxes (runs when WooCommerce reduces the order's stock).
	 *
	 * @param WC_Order $order Order.
	 */
	public static function reduce_stock( $order ) {
		$changes = array();
		foreach ( $order->get_items() as $item ) {
			$contents = $item->get_meta( '_' . self::KEY, true );
			if ( ! is_array( $contents ) || ! $contents || $item->get_meta( '_codiffy_box_reduced', true ) ) {
				continue;
			}
			$reduced = array();
			foreach ( $contents as $id => $qty ) {
				$product = wc_get_product( absint( $id ) );
				if ( ! $product || ! $product->managing_stock() ) {
					continue;
				}
				$amount = (int) $qty * (int) $item->get_quantity();
				$new    = wc_update_product_stock( $product, $amount, 'decrease' );
				if ( ! is_wp_error( $new ) && null !== $new ) {
					$reduced[ absint( $id ) ] = $amount;
					$changes[]                = $product->get_name() . ' (' . ( $new + $amount ) . '&rarr;' . $new . ')';
				}
			}
			if ( $reduced ) {
				$item->update_meta_data( '_codiffy_box_reduced', $reduced );
				$item->save();
			}
		}
		if ( $changes ) {
			$order->add_order_note( __( 'Box contents stock reduced:', 'codiffy-box-builder-for-woocommerce' ) . ' ' . implode( ', ', $changes ) );
		}
	}

	/**
	 * Give back the stock of box contents (order cancelled, failed or back to pending).
	 *
	 * @param WC_Order $order Order.
	 */
	public static function restore_stock( $order ) {
		$changes = array();
		foreach ( $order->get_items() as $item ) {
			$reduced = $item->get_meta( '_codiffy_box_reduced', true );
			if ( ! is_array( $reduced ) || ! $reduced ) {
				continue;
			}
			$changes = array_merge( $changes, self::increase( $reduced ) );
			$item->delete_meta_data( '_codiffy_box_reduced' );
			$item->save();
		}
		if ( $changes ) {
			$order->add_order_note( __( 'Box contents stock restored:', 'codiffy-box-builder-for-woocommerce' ) . ' ' . implode( ', ', $changes ) );
		}
	}

	/**
	 * Refund with "Restock refunded items": give back the contents of the refunded boxes.
	 *
	 * @param int   $refund_id Refund ID.
	 * @param array $args      Refund arguments.
	 */
	public static function refund_restock( $refund_id, $args ) {
		$order = ! empty( $args['restock_items'] ) && ! empty( $args['line_items'] ) && ! empty( $args['order_id'] ) ? wc_get_order( $args['order_id'] ) : false;
		if ( ! $order ) {
			return;
		}
		$changes = array();
		foreach ( (array) $args['line_items'] as $item_id => $line ) {
			$item     = $order->get_item( absint( $item_id ) );
			$boxes    = isset( $line['qty'] ) ? (int) $line['qty'] : 0;
			$reduced  = $item ? $item->get_meta( '_codiffy_box_reduced', true ) : null;
			$contents = $item ? $item->get_meta( '_' . self::KEY, true ) : null;
			if ( $boxes < 1 || ! is_array( $reduced ) || ! $reduced || ! is_array( $contents ) ) {
				continue;
			}
			$back = array();
			foreach ( $reduced as $id => $amount ) {
				$back[ $id ]    = min( (int) $amount, ( isset( $contents[ $id ] ) ? (int) $contents[ $id ] : 0 ) * $boxes );
				$reduced[ $id ] = (int) $amount - $back[ $id ];
			}
			$changes = array_merge( $changes, self::increase( array_filter( $back ) ) );
			$reduced = array_filter( $reduced );
			if ( $reduced ) {
				$item->update_meta_data( '_codiffy_box_reduced', $reduced );
			} else {
				$item->delete_meta_data( '_codiffy_box_reduced' );
			}
			$item->save();
		}
		if ( $changes ) {
			$order->add_order_note( __( 'Box contents stock restored:', 'codiffy-box-builder-for-woocommerce' ) . ' ' . implode( ', ', $changes ) );
		}
	}

	/**
	 * Increase stock.
	 *
	 * @param array $amounts Product ID => quantity.
	 * @return string[] Change descriptions for the order note.
	 */
	private static function increase( $amounts ) {
		$changes = array();
		foreach ( $amounts as $id => $amount ) {
			$product = wc_get_product( absint( $id ) );
			if ( ! $product || ! $product->managing_stock() ) {
				continue;
			}
			$new = wc_update_product_stock( $product, (int) $amount, 'increase' );
			if ( ! is_wp_error( $new ) && null !== $new ) {
				$changes[] = $product->get_name() . ' (' . ( $new - (int) $amount ) . '&rarr;' . $new . ')';
			}
		}
		return $changes;
	}
}
