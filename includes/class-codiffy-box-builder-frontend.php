<?php
/**
 * Storefront: the box builder on the product page and the read-only "Load more" endpoint.
 *
 * @package Codiffy_Box_Builder
 */

defined( 'ABSPATH' ) || exit;

/**
 * Storefront hooks.
 */
class Codiffy_Box_Builder_Frontend {

	/**
	 * Add-to-cart blocks replaced by the builder on box product pages.
	 */
	const BLOCKS = array( 'woocommerce/add-to-cart-form', 'woocommerce/add-to-cart-with-options' );

	/**
	 * Register hooks.
	 */
	public static function init() {
		add_action( 'woocommerce_' . Codiffy_Box_Builder::TYPE . '_add_to_cart', array( __CLASS__, 'classic' ) );
		add_filter( 'render_block', array( __CLASS__, 'render_block' ), 10, 3 );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'maybe_enqueue' ) );
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
	}

	/**
	 * Classic single-product template.
	 */
	public static function classic() {
		global $product;
		if ( Codiffy_Box_Builder::is_box( $product ) ) {
			echo self::render( $product ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- render() escapes every value.
		}
	}

	/**
	 * Block themes: replace the add-to-cart block with the builder, for box products only.
	 *
	 * @param string        $content  Block HTML.
	 * @param array         $block    Parsed block.
	 * @param WP_Block|null $instance Block instance.
	 * @return string
	 */
	public static function render_block( $content, $block, $instance = null ) {
		if ( empty( $block['blockName'] ) || ! in_array( $block['blockName'], self::BLOCKS, true ) || is_admin() ) {
			return $content;
		}
		$id      = $instance instanceof WP_Block && ! empty( $instance->context['postId'] ) ? absint( $instance->context['postId'] ) : get_the_ID();
		$product = $id ? wc_get_product( $id ) : null;
		return Codiffy_Box_Builder::is_box( $product ) ? self::render( $product ) : $content;
	}

	/**
	 * Enqueue early on box product pages (render() enqueues too, for boxes shown elsewhere).
	 */
	public static function maybe_enqueue() {
		if ( is_product() && Codiffy_Box_Builder::is_box( wc_get_product( get_queried_object_id() ) ) ) {
			self::enqueue();
		}
	}

	/**
	 * Builder CSS and JS.
	 */
	private static function enqueue() {
		if ( wp_script_is( 'codiffy-box-builder', 'enqueued' ) ) {
			return;
		}
		wp_enqueue_style( 'codiffy-box-builder', CODIFFY_BOX_BUILDER_URL . 'assets/css/builder.css', array(), CODIFFY_BOX_BUILDER_VERSION );
		wp_enqueue_script(
			'codiffy-box-builder',
			CODIFFY_BOX_BUILDER_URL . 'assets/js/builder.js',
			array(),
			CODIFFY_BOX_BUILDER_VERSION,
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);
		$data = array(
			'currency' => array(
				'symbol'   => html_entity_decode( get_woocommerce_currency_symbol(), ENT_QUOTES, 'UTF-8' ),
				'format'   => html_entity_decode( get_woocommerce_price_format(), ENT_QUOTES, 'UTF-8' ),
				'decimals' => wc_get_price_decimals(),
				'decimal'  => wc_get_price_decimal_separator(),
				'thousand' => wc_get_price_thousand_separator(),
			),
			'i18n'     => array(
				/* translators: 1: number of items chosen, 2: maximum number of items. */
				'count'   => __( '%1$s of %2$s chosen', 'codiffy-box-builder-for-woocommerce' ),
				/* translators: %s: number of items. */
				'more'    => __( 'Choose at least %s more.', 'codiffy-box-builder-for-woocommerce' ),
				/* translators: %s: number of items. */
				'over'    => __( 'Please take out %s items.', 'codiffy-box-builder-for-woocommerce' ),
				'full'    => __( 'Your box is full.', 'codiffy-box-builder-for-woocommerce' ),
				'ready'   => __( 'Your box is ready to add to the cart.', 'codiffy-box-builder-for-woocommerce' ),
				/* translators: %s: price. */
				'total'   => __( 'Total: %s', 'codiffy-box-builder-for-woocommerce' ),
				'loading' => __( 'Loading…', 'codiffy-box-builder-for-woocommerce' ),
				'error'   => __( 'More items could not be loaded. Please try again.', 'codiffy-box-builder-for-woocommerce' ),
			),
		);
		wp_add_inline_script( 'codiffy-box-builder', 'var codiffyBoxBuilder = ' . wp_json_encode( $data ) . ';', 'before' );
	}

	/**
	 * Items shown per page; "Load more" fetches the next page.
	 *
	 * @return int
	 */
	private static function per_page() {
		/**
		 * Filters how many items the box builder shows before "Load more".
		 *
		 * @param int $per_page Items per page. Default 12.
		 */
		return max( 1, absint( apply_filters( 'codiffy_box_builder_items_per_page', 12 ) ) );
	}

	/**
	 * One page of item cards.
	 *
	 * @param WC_Product $box  Box product.
	 * @param int        $page Page number, from 1.
	 * @return array array( string $html, bool $has_more ).
	 */
	public static function items_html( $box, $page ) {
		$ids  = Codiffy_Box_Builder::candidate_ids( $box );
		$per  = self::per_page();
		$html = '';
		foreach ( array_slice( $ids, ( max( 1, $page ) - 1 ) * $per, $per ) as $id ) {
			$product = wc_get_product( $id );
			if ( Codiffy_Box_Builder::offerable( $product ) && Codiffy_Box_Builder::is_allowed( $box, $product ) ) {
				$html .= self::item_html( $box, $product );
			}
		}
		return array( $html, count( $ids ) > max( 1, $page ) * $per );
	}

	/**
	 * One item card.
	 *
	 * @param WC_Product $box     Box product.
	 * @param WC_Product $product Item.
	 * @return string
	 */
	private static function item_html( $box, $product ) {
		$s      = Codiffy_Box_Builder::settings( $box );
		$id     = $product->get_id();
		$name   = $product->get_name();
		$in     = $product->is_in_stock();
		$limits = array( $s['max'] );
		if ( $s['item_max'] ) {
			$limits[] = $s['item_max'];
		}
		if ( $product->managing_stock() && ! $product->backorders_allowed() ) {
			$limits[] = max( 0, (int) $product->get_stock_quantity() );
		}
		$max   = $in ? min( $limits ) : 0;
		$field = 'codiffy-box-' . $box->get_id() . '-' . $id;
		ob_start();
		?>
		<li class="codiffy-box-item<?php echo $in ? '' : ' is-out-of-stock'; ?>" data-price="<?php echo esc_attr( wc_get_price_to_display( $product ) ); ?>">
			<span class="codiffy-box-image"><?php echo wp_kses_post( $product->get_image( 'woocommerce_thumbnail' ) ); ?></span>
			<span class="codiffy-box-name" id="<?php echo esc_attr( $field ); ?>-name"><?php echo esc_html( $name ); ?></span>
			<?php if ( 'fixed' !== $s['pricing'] ) : ?>
				<span class="codiffy-box-item-price"><?php echo wp_kses_post( $product->get_price_html() ); ?></span>
			<?php endif; ?>
			<span class="codiffy-box-stock"><?php echo $in ? wp_kses_post( wc_get_stock_html( $product ) ) : '<span class="out-of-stock">' . esc_html__( 'Out of stock', 'codiffy-box-builder-for-woocommerce' ) . '</span>'; ?></span>
			<span class="codiffy-box-qty">
				<button type="button" class="codiffy-box-minus" aria-label="<?php /* translators: %s: product name. */ echo esc_attr( sprintf( __( 'Remove one %s', 'codiffy-box-builder-for-woocommerce' ), $name ) ); ?>" disabled>&minus;</button>
				<input type="number" id="<?php echo esc_attr( $field ); ?>" name="codiffy_box_qty[<?php echo esc_attr( $id ); ?>]" value="0" min="0" max="<?php echo esc_attr( $max ); ?>" step="1" inputmode="numeric" aria-label="<?php /* translators: %s: product name. */ echo esc_attr( sprintf( __( 'Quantity of %s', 'codiffy-box-builder-for-woocommerce' ), $name ) ); ?>"<?php disabled( ! $in ); ?>>
				<button type="button" class="codiffy-box-plus" aria-label="<?php /* translators: %s: product name. */ echo esc_attr( sprintf( __( 'Add one %s', 'codiffy-box-builder-for-woocommerce' ), $name ) ); ?>"<?php disabled( ! $in ); ?>>+</button>
			</span>
		</li>
		<?php
		return ob_get_clean();
	}

	/**
	 * The builder form.
	 *
	 * @param WC_Product $box Box product.
	 * @return string
	 */
	public static function render( $box ) {
		if ( ! $box->is_purchasable() ) {
			return '<p class="codiffy-box-unavailable">' . esc_html__( 'This box is not available right now.', 'codiffy-box-builder-for-woocommerce' ) . '</p>';
		}
		self::enqueue();
		$s                 = Codiffy_Box_Builder::settings( $box );
		list( $items, $more ) = self::items_html( $box, 1 );
		$config            = array(
			'min'     => $s['min'],
			'max'     => $s['max'],
			'itemMax' => $s['item_max'],
			'pricing' => $s['pricing'],
			'base'    => 'fixed' === $s['pricing'] ? (float) wc_get_price_to_display( $box ) : ( 'sum_fee' === $s['pricing'] ? (float) wc_get_price_to_display( $box, array( 'price' => $s['fee'] ) ) : 0 ),
			'rest'    => rest_url( 'codiffy-box-builder/v1/boxes/' . $box->get_id() . '/items' ),
		);
		if ( $s['min'] === $s['max'] ) {
			/* translators: %d: number of items. */
			$rules = sprintf( _n( 'Choose %d item for your box.', 'Choose %d items for your box.', $s['min'], 'codiffy-box-builder-for-woocommerce' ), $s['min'] );
		} else {
			/* translators: 1: minimum number of items, 2: maximum number of items. */
			$rules = sprintf( __( 'Choose between %1$d and %2$d items for your box.', 'codiffy-box-builder-for-woocommerce' ), $s['min'], $s['max'] );
		}
		if ( $s['item_max'] ) {
			/* translators: %d: maximum of one item. */
			$rules .= ' ' . sprintf( __( 'Up to %d of each item.', 'codiffy-box-builder-for-woocommerce' ), $s['item_max'] );
		}
		ob_start();
		?>
		<form class="codiffy-box cart" action="<?php echo esc_url( $box->get_permalink() ); ?>" method="post" enctype="multipart/form-data" data-codiffy-box="<?php echo esc_attr( wp_json_encode( $config ) ); ?>">
			<p class="codiffy-box-rules"><?php echo esc_html( $rules ); ?></p>
			<?php if ( '' === $items ) : ?>
				<p class="codiffy-box-empty"><?php esc_html_e( 'No items are available for this box right now.', 'codiffy-box-builder-for-woocommerce' ); ?></p>
			<?php else : ?>
				<ul class="codiffy-box-grid" style="--codiffy-box-columns: <?php echo esc_attr( $s['columns'] ); ?>;">
					<?php echo $items; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- item_html() escapes every value. ?>
				</ul>
				<?php if ( $more ) : ?>
					<p class="codiffy-box-more-wrap"><button type="button" class="button wp-element-button codiffy-box-more" data-page="2"><?php esc_html_e( 'Load more', 'codiffy-box-builder-for-woocommerce' ); ?></button></p>
				<?php endif; ?>
				<div class="codiffy-box-summary">
					<p class="codiffy-box-status" role="status" aria-live="polite">
						<strong class="codiffy-box-count"><?php /* translators: 1: number of items chosen, 2: maximum number of items. */ echo esc_html( sprintf( __( '%1$s of %2$s chosen', 'codiffy-box-builder-for-woocommerce' ), 0, $s['max'] ) ); ?></strong>
						<span class="codiffy-box-total"></span>
						<span class="codiffy-box-hint"></span>
					</p>
					<button type="submit" name="add-to-cart" value="<?php echo esc_attr( $box->get_id() ); ?>" class="single_add_to_cart_button button alt wp-element-button"><?php echo esc_html( $box->single_add_to_cart_text() ); ?></button>
				</div>
			<?php endif; ?>
		</form>
		<?php
		return ob_get_clean();
	}

	/**
	 * Register the read-only "Load more" route.
	 */
	public static function routes() {
		register_rest_route(
			'codiffy-box-builder/v1',
			'/boxes/(?P<id>\d+)/items',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'rest_items' ),
				'permission_callback' => '__return_true', // Public, read-only: published, purchasable items of a published box.
				'args'                => array(
					'id'   => array(
						'type'              => 'integer',
						'sanitize_callback' => 'absint',
					),
					'page' => array(
						'type'              => 'integer',
						'default'           => 1,
						'minimum'           => 1,
						'maximum'           => 1000,
						'sanitize_callback' => 'absint',
					),
				),
			)
		);
	}

	/**
	 * One page of item cards for a published box.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function rest_items( $request ) {
		$box = wc_get_product( absint( $request['id'] ) );
		if ( ! Codiffy_Box_Builder::is_box( $box ) || 'publish' !== $box->get_status() ) {
			return new WP_Error( 'codiffy_box_not_found', __( 'Box not found.', 'codiffy-box-builder-for-woocommerce' ), array( 'status' => 404 ) );
		}
		list( $html, $more ) = self::items_html( $box, max( 1, absint( $request['page'] ) ) );
		return rest_ensure_response(
			array(
				'html'     => $html,
				'has_more' => $more,
			)
		);
	}
}
