<?php
/**
 * The "Box (build your own)" product type.
 *
 * @package Codiffy_Box_Builder
 */

defined( 'ABSPATH' ) || exit;

/**
 * Box product. Its contents are chosen by the customer and kept in the cart item, not in the product.
 */
class Codiffy_Box_Builder_Product extends WC_Product {

	/**
	 * Product type.
	 *
	 * @return string
	 */
	public function get_type() {
		return Codiffy_Box_Builder::TYPE;
	}

	/**
	 * Box settings.
	 *
	 * @return array
	 */
	public function get_box_settings() {
		return Codiffy_Box_Builder::settings( $this );
	}

	/**
	 * A box priced by its items has no price of its own, so only a fixed-price box needs one.
	 *
	 * @return bool
	 */
	public function is_purchasable() {
		$settings    = $this->get_box_settings();
		$purchasable = $this->exists() && ( 'publish' === $this->get_status() || current_user_can( 'edit_post', $this->get_id() ) ) && ( 'fixed' !== $settings['pricing'] || '' !== $this->get_price() );
		/** This filter is documented in WooCommerce: includes/abstracts/abstract-wc-product.php */
		return apply_filters( 'woocommerce_is_purchasable', $purchasable, $this );
	}

	/**
	 * Price shown in the catalogue.
	 *
	 * @param string $deprecated Unused.
	 * @return string
	 */
	public function get_price_html( $deprecated = '' ) {
		$settings = $this->get_box_settings();
		if ( 'fixed' === $settings['pricing'] ) {
			return parent::get_price_html( $deprecated );
		}
		if ( 'sum_fee' === $settings['pricing'] && '' !== $settings['fee'] ) {
			/* translators: %s: box fee. */
			$html = sprintf( esc_html__( 'Your chosen items + %s box fee', 'codiffy-box-builder-for-woocommerce' ), wc_price( wc_get_price_to_display( $this, array( 'price' => $settings['fee'] ) ) ) );
		} else {
			$html = esc_html__( 'Priced by the items you choose', 'codiffy-box-builder-for-woocommerce' );
		}
		/** This filter is documented in WooCommerce: includes/abstracts/abstract-wc-product.php */
		return apply_filters( 'woocommerce_get_price_html', '<span class="codiffy-box-price-note">' . $html . '</span>', $this );
	}

	/**
	 * Button text in product lists.
	 *
	 * @return string
	 */
	public function add_to_cart_text() {
		$text = $this->is_purchasable() ? __( 'Build your box', 'codiffy-box-builder-for-woocommerce' ) : __( 'Read more', 'codiffy-box-builder-for-woocommerce' );
		/** This filter is documented in WooCommerce: includes/class-wc-product-simple.php */
		return apply_filters( 'woocommerce_product_add_to_cart_text', $text, $this );
	}

	/**
	 * Button text on the product page.
	 *
	 * @return string
	 */
	public function single_add_to_cart_text() {
		/** This filter is documented in WooCommerce: includes/abstracts/abstract-wc-product.php */
		return apply_filters( 'woocommerce_product_single_add_to_cart_text', __( 'Add box to cart', 'codiffy-box-builder-for-woocommerce' ), $this );
	}

	/**
	 * Accessible description of the list button.
	 *
	 * @return string
	 */
	public function add_to_cart_description() {
		/* translators: %s: product name. */
		$text = sprintf( __( 'Build your own &ldquo;%s&rdquo; box', 'codiffy-box-builder-for-woocommerce' ), $this->get_name() );
		/** This filter is documented in WooCommerce: includes/class-wc-product-simple.php */
		return apply_filters( 'woocommerce_product_add_to_cart_description', $text, $this );
	}
}
