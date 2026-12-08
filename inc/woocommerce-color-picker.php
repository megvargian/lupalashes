<?php
/**
 * Color picker for products with color choices.
 *
 * Shows the product colors as swatches under the price instead of listing them
 * as attributes, and stores the chosen color on the cart item and order line.
 *
 * @package WP_Bootstrap_Starter
 */

defined( 'ABSPATH' ) || exit;

/**
 * Normalizes an attribute name so "Pa_Color" and "pa-color" match.
 *
 * @param string $value Attribute name.
 * @return string Normalized name.
 */
function lupalashes_normalize_attribute_name( $value ) {
	return str_replace( '_', '-', strtolower( trim( (string) $value ) ) );
}

/**
 * Retrieves the product the color picker applies to.
 *
 * @param WC_Product|null $maybe_product Optional product to check.
 * @return WC_Product|null Simple product, or null when the picker does not apply.
 */
function lupalashes_color_picker_product( $maybe_product = null ) {
	$product = null;

	if ( func_num_args() > 0 ) {
		$product = $maybe_product instanceof WC_Product ? $maybe_product : null;
	} elseif ( isset( $GLOBALS['product'] ) && $GLOBALS['product'] instanceof WC_Product ) {
		$product = $GLOBALS['product'];
	}

	if ( ! $product || ! $product->is_type( 'simple' ) ) {
		return null;
	}

	return $product;
}

/**
 * Returns the color slug => hex map used to paint the swatches.
 *
 * @return array<string, string>
 */
function lupalashes_get_color_swatches() {
	return apply_filters(
		'lupalashes_color_swatches',
		array(
			'pink'        => '#e9b8c2',
			'light-pink'  => '#f6cfd7',
			'hot-pink'    => '#e2557d',
			'rose'        => '#c98b92',
			'brown'       => '#7b5234',
			'light-brown' => '#ab7c50',
			'dark-brown'  => '#4a2f1f',
			'black'       => '#1a1a1a',
			'blonde'      => '#d8b98a',
			'clear'       => '#f1efec',
		)
	);
}

/**
 * Returns the option slug => label pairs of a product attribute.
 *
 * @param WC_Product           $product   Product owning the attribute.
 * @param WC_Product_Attribute $attribute Attribute to read.
 * @return array<string, string> Option slug => option label.
 */
function lupalashes_get_attribute_options( $product, $attribute ) {
	$options = array();

	if ( $attribute->is_taxonomy() ) {
		$terms = wc_get_product_terms( $product->get_id(), $attribute->get_name(), array( 'fields' => 'all' ) );

		foreach ( $terms as $term ) {
			$options[ $term->slug ] = $term->name;
		}

		return $options;
	}

	foreach ( (array) $attribute->get_options() as $value ) {
		$value = trim( (string) $value );

		if ( '' !== $value ) {
			$options[ sanitize_title( $value ) ] = $value;
		}
	}

	return $options;
}

/**
 * Finds the product attribute that represents the color choice.
 *
 * The attribute named "Color"/"Colour" (or its "pa_color" taxonomy) wins. If no
 * such attribute exists, a single attribute whose values are all known colors
 * (for example "Shade: Pink, Brown") is used instead.
 *
 * @param WC_Product $product Product to inspect.
 * @return array{name: string, label: string, options: array<string, string>}|null
 */
function lupalashes_get_product_color_choice( $product ) {
	static $cache = array();

	if ( ! $product instanceof WC_Product ) {
		return null;
	}

	$product_id = $product->get_id();

	if ( array_key_exists( $product_id, $cache ) ) {
		return $cache[ $product_id ];
	}

	$color_names = apply_filters(
		'lupalashes_color_attribute_names',
		array( 'pa-color', 'pa-colour', 'color', 'colour' ),
		$product
	);
	$color_names = array_map( 'lupalashes_normalize_attribute_name', (array) $color_names );
	$swatches    = lupalashes_get_color_swatches();
	$candidates  = array();
	$found       = null;

	foreach ( $product->get_attributes() as $attribute ) {
		// Hidden attributes are supported on purpose: the color list is no longer
		// printed as an attribute table, only as these swatches.
		$options = lupalashes_get_attribute_options( $product, $attribute );

		if ( empty( $options ) ) {
			continue;
		}

		$name = $attribute->get_name();

		if ( in_array( lupalashes_normalize_attribute_name( $name ), $color_names, true ) ) {
			$found = array(
				'name'    => $name,
				'label'   => wc_attribute_label( $name, $product ),
				'options' => $options,
			);
			break;
		}

		$candidates[] = array(
			'name'    => $name,
			'options' => $options,
		);
	}

	if ( ! $found ) {
		foreach ( $candidates as $candidate ) {
			$all_known_colors = count( $candidate['options'] ) <= 6;

			foreach ( array_keys( $candidate['options'] ) as $option_slug ) {
				if ( ! isset( $swatches[ $option_slug ] ) ) {
					$all_known_colors = false;
					break;
				}
			}

			if ( $all_known_colors ) {
				$found = array(
					'name'    => $candidate['name'],
					'label'   => wc_attribute_label( $candidate['name'], $product ),
					'options' => $candidate['options'],
				);
				break;
			}
		}
	}

	$cache[ $product_id ] = $found;

	return $found;
}

/**
 * Whether a product offers a color choice that must be picked on its page.
 *
 * @param WC_Product $product Product to check.
 * @return bool
 */
function lupalashes_product_has_color_choice( $product ) {
	return null !== lupalashes_color_picker_product( $product ) && null !== lupalashes_get_product_color_choice( $product );
}

/**
 * Returns the sanitized color submitted with the add to cart request.
 *
 * @return string Color slug, or an empty string when none was submitted.
 */
function lupalashes_get_submitted_color() {
	if ( ! isset( $_POST['lupalashes_color'] ) ) {
		return '';
	}

	return sanitize_title( wp_unslash( (string) $_POST['lupalashes_color'] ) );
}

/**
 * Outputs the color swatches under the product price.
 *
 * @return void
 */
function lupalashes_render_color_picker() {
	$product = lupalashes_color_picker_product();
	$choice  = $product ? lupalashes_get_product_color_choice( $product ) : null;

	if ( ! $choice ) {
		return;
	}

	$swatches  = lupalashes_get_color_swatches();
	$field_id  = 'lupalashes-color-' . sanitize_html_class( $choice['name'] );
	$group_lbl = sprintf(
		/* translators: %s: product color attribute label, e.g. Color. */
		__( 'Choose %s', 'wp-bootstrap-starter' ),
		$choice['label']
	);
	?>
	<div class="product-color-picker" data-color-attribute="<?php echo esc_attr( $choice['name'] ); ?>">
		<span class="product-color-label" id="<?php echo esc_attr( $field_id ); ?>-label">
			<?php echo esc_html( $group_lbl ); ?>
			<span class="product-color-required" aria-hidden="true">*</span>
		</span>
		<div class="product-color-options" role="radiogroup" aria-labelledby="<?php echo esc_attr( $field_id ); ?>-label" aria-required="true">
			<?php foreach ( $choice['options'] as $slug => $label ) : ?>
				<?php
				$option_id = $field_id . '-' . $slug;
				$swatch    = isset( $swatches[ $slug ] ) ? $swatches[ $slug ] : '#d1c2b4';
				?>
				<label class="product-color-option" for="<?php echo esc_attr( $option_id ); ?>">
					<input
						type="radio"
						class="product-color-input"
						id="<?php echo esc_attr( $option_id ); ?>"
						name="lupalashes_color_choice"
						value="<?php echo esc_attr( $slug ); ?>"
						data-color-label="<?php echo esc_attr( $label ); ?>"
					/>
					<span class="product-color-swatch" style="--lupalashes-swatch:<?php echo esc_attr( $swatch ); ?>"></span>
					<span class="product-color-name"><?php echo esc_html( $label ); ?></span>
				</label>
			<?php endforeach; ?>
		</div>
		<span class="product-color-error" role="alert" hidden><?php esc_html_e( 'Please choose a color before adding this product to your cart.', 'wp-bootstrap-starter' ); ?></span>
	</div>
	<?php
}
add_action( 'woocommerce_single_product_summary', 'lupalashes_render_color_picker', 15 );

/**
 * Adds the hidden field that carries the chosen color into the add to cart form.
 *
 * @return void
 */
function lupalashes_render_color_hidden_field() {
	$product = lupalashes_color_picker_product();

	if ( ! $product || ! lupalashes_get_product_color_choice( $product ) ) {
		return;
	}
	?>
	<input type="hidden" name="lupalashes_color" id="lupalashes-color-value" value="" />
	<?php
}
add_action( 'woocommerce_before_add_to_cart_button', 'lupalashes_render_color_hidden_field', 5 );

/**
 * Requires a valid color choice when the single product form is submitted.
 *
 * Requests that do not carry the field (loop quick-add buttons, direct
 * ?add-to-cart links) are left untouched so they keep working.
 *
 * @param bool  $passed       Whether the product can be added to the cart.
 * @param int   $product_id   Product ID.
 * @param int   $quantity     Quantity.
 * @param int   $variation_id Variation ID.
 * @param array $variations   Variation attributes.
 * @return bool
 */
function lupalashes_validate_color_choice( $passed, $product_id, $quantity, $variation_id = 0, $variations = array() ) {
	if ( ! $passed || $variation_id ) {
		return $passed;
	}

	$product = lupalashes_color_picker_product( wc_get_product( $product_id ) );
	$choice  = $product ? lupalashes_get_product_color_choice( $product ) : null;

	if ( ! $choice || ! isset( $_POST['lupalashes_color'] ) ) {
		return $passed;
	}

	$selected = lupalashes_get_submitted_color();

	if ( isset( $choice['options'][ $selected ] ) ) {
		return $passed;
	}

	wc_add_notice( __( 'Please choose a color before adding this product to your cart.', 'wp-bootstrap-starter' ), 'error' );

	return false;
}
add_filter( 'woocommerce_add_to_cart_validation', 'lupalashes_validate_color_choice', 10, 5 );

/**
 * Stores the chosen color on the cart item.
 *
 * @param array $cart_item_data Cart item data.
 * @param int   $product_id     Product ID.
 * @param int   $variation_id   Variation ID.
 * @param int   $quantity       Quantity.
 * @return array
 */
function lupalashes_add_color_cart_item_data( $cart_item_data, $product_id, $variation_id, $quantity ) {
	$product = lupalashes_color_picker_product( wc_get_product( $product_id ) );
	$choice  = $product ? lupalashes_get_product_color_choice( $product ) : null;

	if ( ! $choice ) {
		return $cart_item_data;
	}

	$selected = lupalashes_get_submitted_color();

	if ( ! isset( $choice['options'][ $selected ] ) ) {
		return $cart_item_data;
	}

	$cart_item_data['lupalashes_color'] = array(
		'slug'  => $selected,
		'label' => wp_strip_all_tags( $choice['options'][ $selected ] ),
	);

	return $cart_item_data;
}
add_filter( 'woocommerce_add_cart_item_data', 'lupalashes_add_color_cart_item_data', 10, 4 );

/**
 * Shows the chosen color in the cart and checkout item details.
 *
 * @param array $item_data Cart item data shown to the customer.
 * @param array $cart_item Cart item.
 * @return array
 */
function lupalashes_show_color_in_cart( $item_data, $cart_item ) {
	if ( empty( $cart_item['lupalashes_color']['label'] ) ) {
		return $item_data;
	}

	$item_data[] = array(
		'key'   => __( 'Color', 'wp-bootstrap-starter' ),
		'value' => wc_clean( $cart_item['lupalashes_color']['label'] ),
	);

	return $item_data;
}
add_filter( 'woocommerce_get_item_data', 'lupalashes_show_color_in_cart', 10, 2 );

/**
 * Copies the chosen color onto the order line item (HPOS safe).
 *
 * @param WC_Order_Item_Product $item          Order line item.
 * @param string                $cart_item_key Cart item key.
 * @param array                 $values        Cart item values.
 * @param WC_Order              $order         Order being created.
 * @return void
 */
function lupalashes_save_color_to_order_item( $item, $cart_item_key, $values, $order ) {
	if ( empty( $values['lupalashes_color']['label'] ) ) {
		return;
	}

	$item->add_meta_data( __( 'Color', 'wp-bootstrap-starter' ), wc_clean( $values['lupalashes_color']['label'] ), true );
}
add_action( 'woocommerce_checkout_create_order_line_item', 'lupalashes_save_color_to_order_item', 10, 4 );
