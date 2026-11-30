<?php
/**
 * Box settings, contents validation and pricing. Every rule the storefront shows is enforced here, on the server.
 *
 * @package Codiffy_Box_Builder
 */

defined( 'ABSPATH' ) || exit;

/**
 * Shared box logic.
 */
class Codiffy_Box_Builder {

	const TYPE = 'codiffy_box';

	/**
	 * Setting key => product meta key.
	 */
	const META = array(
		'products'   => '_codiffy_box_products',
		'categories' => '_codiffy_box_categories',
		'min'        => '_codiffy_box_min',
		'max'        => '_codiffy_box_max',
		'item_max'   => '_codiffy_box_item_max',
		'pricing'    => '_codiffy_box_pricing',
		'fee'        => '_codiffy_box_fee',
		'columns'    => '_codiffy_box_columns',
	);

	const PRICING = array( 'fixed', 'sum', 'sum_fee' );

	/**
	 * Register the product type class.
	 */
	public static function init() {
		add_filter( 'woocommerce_product_class', array( __CLASS__, 'product_class' ), 10, 2 );
	}

	/**
	 * Map the product type to its class.
	 *
	 * @param string $classname    Class WooCommerce would use.
	 * @param string $product_type Product type.
	 * @return string
	 */
	public static function product_class( $classname, $product_type ) {
		return self::TYPE === $product_type ? 'Codiffy_Box_Builder_Product' : $classname;
	}

	/**
	 * Default box settings.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'products'   => array(),
			'categories' => array(),
			'min'        => 1,
			'max'        => 6,
			'item_max'   => 0,
			'pricing'    => 'fixed',
			'fee'        => '',
			'columns'    => 3,
		);
	}

	/**
	 * Normalise raw settings (from the product editor or from stored meta).
	 *
	 * @param array $raw Raw values.
	 * @return array
	 */
	public static function sanitize_settings( $raw ) {
		$raw = is_array( $raw ) ? $raw : array();
		$d   = self::defaults();
		$out = array();
		foreach ( array( 'products', 'categories' ) as $key ) {
			$ids         = isset( $raw[ $key ] ) && is_array( $raw[ $key ] ) ? array_map( 'absint', $raw[ $key ] ) : array();
			$out[ $key ] = array_values( array_unique( array_filter( $ids ) ) );
		}
		$out['min']      = isset( $raw['min'] ) && '' !== $raw['min'] ? max( 1, absint( $raw['min'] ) ) : $d['min'];
		$out['max']      = isset( $raw['max'] ) && '' !== $raw['max'] ? max( $out['min'], absint( $raw['max'] ) ) : max( $out['min'], $d['max'] );
		$out['item_max'] = isset( $raw['item_max'] ) ? absint( $raw['item_max'] ) : 0;
		$out['pricing']  = isset( $raw['pricing'] ) && in_array( $raw['pricing'], self::PRICING, true ) ? $raw['pricing'] : $d['pricing'];
		$fee             = isset( $raw['fee'] ) && is_scalar( $raw['fee'] ) ? wc_format_decimal( $raw['fee'] ) : '';
		$out['fee']      = '' !== $fee && (float) $fee > 0 ? $fee : '';
		$out['columns']  = isset( $raw['columns'] ) ? min( 6, max( 2, absint( $raw['columns'] ) ) ) : $d['columns'];
		return $out;
	}

	/**
	 * Settings of a box product.
	 *
	 * @param WC_Product $box Box product.
	 * @return array
	 */
	public static function settings( $box ) {
		$raw = array();
		foreach ( self::META as $key => $meta ) {
			$value = $box->get_meta( $meta, true );
			if ( '' !== $value ) {
				$raw[ $key ] = $value;
			}
		}
		return self::sanitize_settings( $raw );
	}

	/**
	 * Whether a product is a box.
	 *
	 * @param mixed $product Product.
	 * @return bool
	 */
	public static function is_box( $product ) {
		return $product instanceof WC_Product && $product->is_type( self::TYPE );
	}

	/**
	 * Whether an item may be sold inside a box at all: a published, purchasable simple product or variation.
	 *
	 * @param mixed $product Product.
	 * @return bool
	 */
	public static function offerable( $product ) {
		if ( ! $product instanceof WC_Product || ! $product->is_type( array( 'simple', 'variation' ) ) || 'publish' !== $product->get_status() ) {
			return false;
		}
		$parent = $product->get_parent_id();
		if ( $parent && 'publish' !== get_post_status( $parent ) ) {
			return false;
		}
		return $product->is_purchasable();
	}

	/**
	 * Whether the box allows this item (listed itself, or a simple product in an allowed category).
	 *
	 * @param WC_Product $box     Box product.
	 * @param WC_Product $product Candidate item.
	 * @return bool
	 */
	public static function is_allowed( $box, $product ) {
		$s = self::settings( $box );
		if ( $product->get_id() === $box->get_id() ) {
			return false;
		}
		if ( in_array( $product->get_id(), $s['products'], true ) ) {
			return true;
		}
		return $product->is_type( 'simple' ) && (bool) array_intersect( $s['categories'], array_map( 'absint', $product->get_category_ids() ) );
	}

	/**
	 * IDs the box may offer, in display order: the listed products first, then the categories' simple products.
	 * Each ID still has to pass offerable() before it is shown or sold.
	 *
	 * @param WC_Product $box Box product.
	 * @return int[]
	 */
	public static function candidate_ids( $box ) {
		$s   = self::settings( $box );
		$ids = $s['products'];
		if ( $s['categories'] ) {
			$slugs = get_terms(
				array(
					'taxonomy'   => 'product_cat',
					'include'    => $s['categories'],
					'hide_empty' => false,
					'fields'     => 'id=>slug',
				)
			);
			if ( ! is_wp_error( $slugs ) && $slugs ) {
				$ids = array_merge(
					$ids,
					wc_get_products(
						array(
							'status'   => 'publish',
							'type'     => 'simple',
							'category' => array_values( $slugs ),
							'limit'    => -1,
							'orderby'  => array(
								'menu_order' => 'ASC',
								'title'      => 'ASC',
							),
							'return'   => 'ids',
						)
					)
				);
			}
		}
		return array_values( array_diff( array_unique( array_map( 'absint', $ids ) ), array( $box->get_id() ) ) );
	}

	/**
	 * Parse submitted contents: product ID => whole quantity. Empty and zero quantities are dropped.
	 *
	 * @param mixed $raw Raw input (already unslashed).
	 * @return array|WP_Error Sorted contents, or an error for anything that is not a whole, positive number.
	 */
	public static function parse_contents( $raw ) {
		if ( null === $raw || '' === $raw ) {
			return array();
		}
		if ( ! is_array( $raw ) ) {
			return self::error( __( 'The box contents could not be read. Please choose your items again.', 'codiffy-box-builder-for-woocommerce' ) );
		}
		$out = array();
		foreach ( $raw as $id => $qty ) {
			$qty = is_scalar( $qty ) ? trim( (string) $qty ) : null;
			if ( ! absint( $id ) || (string) absint( $id ) !== (string) $id || null === $qty || ! preg_match( '/^\d*$/', $qty ) ) {
				return self::error( __( 'Please enter whole, positive quantities for the items in your box.', 'codiffy-box-builder-for-woocommerce' ) );
			}
			if ( (int) $qty > 0 ) {
				$out[ absint( $id ) ] = (int) $qty;
			}
		}
		ksort( $out );
		return $out;
	}

	/**
	 * Check box contents against every rule of the box.
	 *
	 * @param WC_Product $box      Box product.
	 * @param mixed      $contents Product ID => quantity per box.
	 * @param int        $box_qty  Number of boxes.
	 * @param array      $reserved Product ID => quantity already needed by other cart lines (for stock checks).
	 * @return true|WP_Error
	 */
	public static function validate( $box, $contents, $box_qty = 1, $reserved = array() ) {
		if ( ! self::is_box( $box ) ) {
			return self::error( __( 'This product is not a box.', 'codiffy-box-builder-for-woocommerce' ) );
		}
		if ( ! is_array( $contents ) || ! $contents ) {
			return self::error( __( 'Please choose the items for your box.', 'codiffy-box-builder-for-woocommerce' ) );
		}
		$s       = self::settings( $box );
		$box_qty = max( 1, (int) $box_qty );
		$total   = 0;
		foreach ( $contents as $id => $qty ) {
			$qty     = (int) $qty;
			$product = wc_get_product( absint( $id ) );
			if ( $qty < 1 || ! self::offerable( $product ) || ! self::is_allowed( $box, $product ) ) {
				return self::error( __( 'One of the chosen items is not available for this box.', 'codiffy-box-builder-for-woocommerce' ) );
			}
			if ( $s['item_max'] && $qty > $s['item_max'] ) {
				/* translators: 1: maximum number, 2: product name. */
				return self::error( sprintf( __( 'You can put at most %1$d of “%2$s” in this box.', 'codiffy-box-builder-for-woocommerce' ), $s['item_max'], $product->get_name() ) );
			}
			$needed = $qty * $box_qty + ( isset( $reserved[ $product->get_id() ] ) ? (int) $reserved[ $product->get_id() ] : 0 );
			if ( ! $product->is_in_stock() || ! $product->has_enough_stock( $needed ) ) {
				/* translators: %s: product name. */
				return self::error( sprintf( __( 'Sorry, there is not enough “%s” in stock for this box.', 'codiffy-box-builder-for-woocommerce' ), $product->get_name() ) );
			}
			$total += $qty;
		}
		if ( $total < $s['min'] || $total > $s['max'] ) {
			if ( $s['min'] === $s['max'] ) {
				/* translators: %d: number of items. */
				return self::error( sprintf( _n( 'Please choose exactly %d item for this box.', 'Please choose exactly %d items for this box.', $s['min'], 'codiffy-box-builder-for-woocommerce' ), $s['min'] ) );
			}
			/* translators: 1: minimum number of items, 2: maximum number of items. */
			return self::error( sprintf( __( 'Please choose between %1$d and %2$d items for this box.', 'codiffy-box-builder-for-woocommerce' ), $s['min'], $s['max'] ) );
		}
		return true;
	}

	/**
	 * Price of one box with these contents, from the current item prices.
	 *
	 * @param WC_Product $box      Box product.
	 * @param array      $contents Product ID => quantity.
	 * @return float
	 */
	public static function price( $box, $contents ) {
		$s = self::settings( $box );
		if ( 'fixed' === $s['pricing'] ) {
			return (float) $box->get_price();
		}
		$sum = 0.0;
		foreach ( (array) $contents as $id => $qty ) {
			$product = wc_get_product( absint( $id ) );
			if ( $product ) {
				$sum += (float) $product->get_price() * (int) $qty;
			}
		}
		if ( 'sum_fee' === $s['pricing'] ) {
			$sum += (float) $s['fee'];
		}
		return max( 0.0, $sum );
	}

	/**
	 * Readable contents, e.g. "2 × Blue Hoodie, 1 × Coffee Mug". Plain text: escape on output.
	 *
	 * @param array $contents Product ID => quantity.
	 * @return string
	 */
	public static function contents_label( $contents ) {
		$parts = array();
		foreach ( (array) $contents as $id => $qty ) {
			$product = wc_get_product( absint( $id ) );
			/* translators: 1: quantity, 2: product name. */
			$parts[] = sprintf( __( '%1$d × %2$s', 'codiffy-box-builder-for-woocommerce' ), (int) $qty, $product ? $product->get_name() : '#' . absint( $id ) );
		}
		return implode( ', ', $parts );
	}

	/**
	 * Shorthand for a validation error.
	 *
	 * @param string $message Message (plain text).
	 * @return WP_Error
	 */
	private static function error( $message ) {
		return new WP_Error( 'codiffy_box_invalid', $message );
	}
}
