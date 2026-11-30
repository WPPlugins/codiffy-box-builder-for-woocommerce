<?php
/**
 * Product editor: the "Box (build your own)" type, its Box tab and saving.
 *
 * @package Codiffy_Box_Builder
 */

defined( 'ABSPATH' ) || exit;

/**
 * Admin hooks.
 */
class Codiffy_Box_Builder_Admin {

	/**
	 * Register hooks.
	 */
	public static function init() {
		add_filter( 'product_type_selector', array( __CLASS__, 'type_selector' ) );
		add_filter( 'woocommerce_product_data_tabs', array( __CLASS__, 'tabs' ) );
		add_action( 'woocommerce_product_data_panels', array( __CLASS__, 'panel' ) );
		add_action( 'woocommerce_admin_process_product_object', array( __CLASS__, 'save' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( CODIFFY_BOX_BUILDER_FILE ), array( __CLASS__, 'action_links' ) );
		add_filter( 'plugin_row_meta', array( __CLASS__, 'row_meta' ), 10, 2 );
	}

	/**
	 * Add the type to the product type dropdown.
	 *
	 * @param array $types Product types.
	 * @return array
	 */
	public static function type_selector( $types ) {
		$types[ Codiffy_Box_Builder::TYPE ] = __( 'Box (build your own)', 'codiffy-box-builder-for-woocommerce' );
		return $types;
	}

	/**
	 * Add the Box tab, and keep the Inventory tab for boxes.
	 *
	 * @param array $tabs Product data tabs.
	 * @return array
	 */
	public static function tabs( $tabs ) {
		if ( isset( $tabs['inventory']['class'] ) ) {
			$tabs['inventory']['class'][] = 'show_if_codiffy_box';
		}
		$tabs['codiffy_box'] = array(
			'label'    => __( 'Box', 'codiffy-box-builder-for-woocommerce' ),
			'target'   => 'codiffy_box_data',
			'class'    => array( 'show_if_codiffy_box' ),
			'priority' => 15,
		);
		return $tabs;
	}

	/**
	 * Render the Box tab.
	 */
	public static function panel() {
		global $product_object;
		$product = $product_object instanceof WC_Product ? $product_object : null;
		$s       = $product && Codiffy_Box_Builder::is_box( $product ) ? Codiffy_Box_Builder::settings( $product ) : Codiffy_Box_Builder::defaults();
		$self_id = $product ? $product->get_id() : 0;
		$cats    = get_terms(
			array(
				'taxonomy'   => 'product_cat',
				'hide_empty' => false,
				'orderby'    => 'name',
			)
		);
		?>
		<div id="codiffy_box_data" class="panel woocommerce_options_panel hidden">
			<div class="options_group">
				<p class="form-field">
					<label for="codiffy_box_products"><?php esc_html_e( 'Allowed products', 'codiffy-box-builder-for-woocommerce' ); ?></label>
					<select class="wc-product-search" multiple="multiple" style="width: 50%;" id="codiffy_box_products" name="codiffy_box_products[]" data-placeholder="<?php esc_attr_e( 'Search for a product&hellip;', 'codiffy-box-builder-for-woocommerce' ); ?>" data-action="woocommerce_json_search_products_and_variations" data-exclude_type="variable,grouped,external,codiffy_box" data-exclude="<?php echo esc_attr( $self_id ); ?>">
						<?php
						foreach ( $s['products'] as $id ) {
							$item = wc_get_product( $id );
							if ( $item ) {
								echo '<option value="' . esc_attr( $id ) . '" selected="selected">' . esc_html( wp_strip_all_tags( $item->get_formatted_name() ) ) . '</option>';
							}
						}
						?>
					</select>
					<?php echo wc_help_tip( __( 'Simple products and single variations customers can put in the box.', 'codiffy-box-builder-for-woocommerce' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- wc_help_tip() escapes its output. ?>
				</p>
				<p class="form-field">
					<label for="codiffy_box_categories"><?php esc_html_e( 'Allowed categories', 'codiffy-box-builder-for-woocommerce' ); ?></label>
					<select class="wc-enhanced-select" multiple="multiple" style="width: 50%;" id="codiffy_box_categories" name="codiffy_box_categories[]" data-placeholder="<?php esc_attr_e( 'Any category', 'codiffy-box-builder-for-woocommerce' ); ?>">
						<?php
						if ( ! is_wp_error( $cats ) ) {
							foreach ( $cats as $cat ) {
								echo '<option value="' . esc_attr( $cat->term_id ) . '"' . selected( in_array( (int) $cat->term_id, $s['categories'], true ), true, false ) . '>' . esc_html( $cat->name ) . '</option>';
							}
						}
						?>
					</select>
					<?php echo wc_help_tip( __( 'Every published simple product in these categories can go in the box, in addition to the products above. To offer variations, add them under Allowed products.', 'codiffy-box-builder-for-woocommerce' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- wc_help_tip() escapes its output. ?>
				</p>
			</div>
			<div class="options_group">
				<?php
				woocommerce_wp_text_input(
					array(
						'id'                => 'codiffy_box_min',
						'label'             => __( 'Minimum items', 'codiffy-box-builder-for-woocommerce' ),
						'type'              => 'number',
						'value'             => $s['min'],
						'custom_attributes' => array(
							'min'  => '1',
							'step' => '1',
						),
						'desc_tip'          => true,
						'description'       => __( 'The fewest items a customer must choose.', 'codiffy-box-builder-for-woocommerce' ),
					)
				);
				woocommerce_wp_text_input(
					array(
						'id'                => 'codiffy_box_max',
						'label'             => __( 'Maximum items', 'codiffy-box-builder-for-woocommerce' ),
						'type'              => 'number',
						'value'             => $s['max'],
						'custom_attributes' => array(
							'min'  => '1',
							'step' => '1',
						),
						'desc_tip'          => true,
						'description'       => __( 'The most items that fit in the box. Use the same number as the minimum for an exact box size, for example 6.', 'codiffy-box-builder-for-woocommerce' ),
					)
				);
				woocommerce_wp_text_input(
					array(
						'id'                => 'codiffy_box_item_max',
						'label'             => __( 'Max of the same item', 'codiffy-box-builder-for-woocommerce' ),
						'type'              => 'number',
						'value'             => $s['item_max'] ? $s['item_max'] : '',
						'placeholder'       => __( 'No limit', 'codiffy-box-builder-for-woocommerce' ),
						'custom_attributes' => array(
							'min'  => '0',
							'step' => '1',
						),
						'desc_tip'          => true,
						'description'       => __( 'Optional. How many of any one product a box may contain. Leave empty for no limit.', 'codiffy-box-builder-for-woocommerce' ),
					)
				);
				?>
			</div>
			<div class="options_group">
				<?php
				woocommerce_wp_select(
					array(
						'id'          => 'codiffy_box_pricing',
						'label'       => __( 'Pricing', 'codiffy-box-builder-for-woocommerce' ),
						'value'       => $s['pricing'],
						'options'     => array(
							'fixed'   => __( 'Fixed box price (General tab price)', 'codiffy-box-builder-for-woocommerce' ),
							'sum'     => __( 'Sum of the chosen items', 'codiffy-box-builder-for-woocommerce' ),
							'sum_fee' => __( 'Sum of the chosen items + box fee', 'codiffy-box-builder-for-woocommerce' ),
						),
						'desc_tip'    => true,
						'description' => __( 'A fixed-price box uses the regular and sale price on the General tab. The other modes add up the current prices of the chosen items. Tax uses the tax status and class on the General tab.', 'codiffy-box-builder-for-woocommerce' ),
					)
				);
				woocommerce_wp_text_input(
					array(
						'id'            => 'codiffy_box_fee',
						/* translators: %s: currency symbol. */
						'label'         => sprintf( __( 'Box fee (%s)', 'codiffy-box-builder-for-woocommerce' ), get_woocommerce_currency_symbol() ),
						'value'         => $s['fee'],
						'data_type'     => 'price',
						'wrapper_class' => 'codiffy-box-fee-field',
						'desc_tip'      => true,
						'description'   => __( 'Added once per box, for example for packaging.', 'codiffy-box-builder-for-woocommerce' ),
					)
				);
				woocommerce_wp_select(
					array(
						'id'      => 'codiffy_box_columns',
						'label'   => __( 'Layout columns', 'codiffy-box-builder-for-woocommerce' ),
						'value'   => (string) $s['columns'],
						'options' => array(
							'2' => '2',
							'3' => '3',
							'4' => '4',
							'5' => '5',
							'6' => '6',
						),
					)
				);
				?>
			</div>
		</div>
		<?php
	}

	/**
	 * Save the Box tab. WooCommerce has already checked the nonce and the edit_post capability; both are re-checked here.
	 *
	 * @param WC_Product $product Product being saved.
	 */
	public static function save( $product ) {
		if ( ! Codiffy_Box_Builder::is_box( $product ) ) {
			return;
		}
		if ( ! isset( $_POST['woocommerce_meta_nonce'] ) || ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST['woocommerce_meta_nonce'] ) ), 'woocommerce_save_data' ) || ! current_user_can( 'edit_post', $product->get_id() ) ) {
			return;
		}
		$raw = array(
			'products'   => isset( $_POST['codiffy_box_products'] ) ? array_map( 'absint', (array) wp_unslash( $_POST['codiffy_box_products'] ) ) : array(),
			'categories' => isset( $_POST['codiffy_box_categories'] ) ? array_map( 'absint', (array) wp_unslash( $_POST['codiffy_box_categories'] ) ) : array(),
			'min'        => isset( $_POST['codiffy_box_min'] ) ? sanitize_text_field( wp_unslash( $_POST['codiffy_box_min'] ) ) : '',
			'max'        => isset( $_POST['codiffy_box_max'] ) ? sanitize_text_field( wp_unslash( $_POST['codiffy_box_max'] ) ) : '',
			'item_max'   => isset( $_POST['codiffy_box_item_max'] ) ? sanitize_text_field( wp_unslash( $_POST['codiffy_box_item_max'] ) ) : '',
			'pricing'    => isset( $_POST['codiffy_box_pricing'] ) ? sanitize_key( wp_unslash( $_POST['codiffy_box_pricing'] ) ) : '',
			'fee'        => isset( $_POST['codiffy_box_fee'] ) ? wc_format_decimal( sanitize_text_field( wp_unslash( $_POST['codiffy_box_fee'] ) ) ) : '',
			'columns'    => isset( $_POST['codiffy_box_columns'] ) ? sanitize_text_field( wp_unslash( $_POST['codiffy_box_columns'] ) ) : '',
		);
		$s             = Codiffy_Box_Builder::sanitize_settings( $raw );
		$s['products'] = array_values( array_diff( $s['products'], array( $product->get_id() ) ) );
		foreach ( Codiffy_Box_Builder::META as $key => $meta ) {
			$product->update_meta_data( $meta, $s[ $key ] );
		}
	}

	/**
	 * Load the product editor script on product edit screens only.
	 *
	 * @param string $hook Admin page hook.
	 */
	public static function assets( $hook ) {
		$screen = get_current_screen();
		if ( ! in_array( $hook, array( 'post.php', 'post-new.php' ), true ) || ! $screen || 'product' !== $screen->post_type ) {
			return;
		}
		wp_enqueue_script(
			'codiffy-box-builder-admin',
			CODIFFY_BOX_BUILDER_URL . 'assets/js/admin.js',
			array(),
			CODIFFY_BOX_BUILDER_VERSION,
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);
	}

	/**
	 * "Box products" link on the Plugins screen.
	 *
	 * @param array $links Existing links.
	 * @return array
	 */
	public static function action_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( admin_url( 'edit.php?post_type=product&product_type=' . Codiffy_Box_Builder::TYPE ) ) . '">' . esc_html__( 'Box products', 'codiffy-box-builder-for-woocommerce' ) . '</a>' );
		return $links;
	}

	/**
	 * "Documentation" link in the plugin row.
	 *
	 * @param array  $meta Row meta.
	 * @param string $file Plugin file.
	 * @return array
	 */
	public static function row_meta( $meta, $file ) {
		if ( plugin_basename( CODIFFY_BOX_BUILDER_FILE ) === $file ) {
			$meta[] = '<a href="' . esc_url( CODIFFY_BOX_BUILDER_DOCS_URL ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Documentation', 'codiffy-box-builder-for-woocommerce' ) . '</a>';
		}
		return $meta;
	}
}
