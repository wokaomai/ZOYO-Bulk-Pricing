<?php
/**
 * Frontend functionality for ZOYO Bulk Pricing.
 *
 * Handles pricing table display, cart price calculation, and MOQ validation.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

final class Zoyo_Bulk_Pricing_Frontend {

    private string $meta_key;
    private bool $price_calculated = false;

    public function __construct() {
        $this->meta_key = ZOYO_BULK_PRICING_META_KEY;

        // Display pricing table on product page
        add_action( 'woocommerce_before_add_to_cart_form', [ $this, 'render_pricing_table' ] );

        // Cart price calculation
        add_action( 'woocommerce_before_calculate_totals', [ $this, 'apply_bulk_pricing' ], 10, 1 );

        // MOQ validation - add to cart
        add_filter( 'woocommerce_add_to_cart_validation', [ $this, 'validate_moq_add_to_cart' ], 10, 3 );

        // MOQ validation - cart update
        add_action( 'woocommerce_check_cart_items', [ $this, 'validate_moq_cart_items' ] );

        // Enqueue frontend assets
        add_action( 'wp_enqueue_scripts', [ $this, 'enqueue_assets' ] );

        // AJAX endpoint for variation pricing table
        add_action( 'wp_ajax_zoyo_get_variation_pricing', [ $this, 'ajax_get_variation_pricing' ] );
        add_action( 'wp_ajax_nopriv_zoyo_get_variation_pricing', [ $this, 'ajax_get_variation_pricing' ] );
    }

    /**
     * Get bulk pricing rules for a product/variation with inheritance.
     */
    public function get_product_rules( int $product_id, int $parent_id = 0 ): array {
        $rules = get_post_meta( $product_id, $this->meta_key, true );

        if ( ! is_array( $rules ) || empty( $rules ) ) {
            // Fallback to parent product rules
            if ( $parent_id > 0 ) {
                $rules = get_post_meta( $parent_id, $this->meta_key, true );
            }
        }

        $rules = is_array( $rules ) ? $rules : [];

        // Filter only enabled rules
        $rules = array_filter( $rules, fn( $rule ) => ! empty( $rule['enabled'] ) );

        /**
         * Filter bulk pricing rules for a product.
         *
         * @param array $rules      The pricing rules.
         * @param int   $product_id The product or variation ID.
         * @param int   $parent_id  The parent product ID (0 for simple products).
         */
        return apply_filters( 'zoyo_bulk_pricing_rules', array_values( $rules ), $product_id, $parent_id );
    }

    /**
     * Find matching rule for a given quantity.
     */
    private function find_matching_rule( array $rules, int $qty ): ?array {
        foreach ( $rules as $rule ) {
            $min = intval( $rule['min_qty'] );
            $max = $rule['max_qty'] !== '' ? intval( $rule['max_qty'] ) : PHP_INT_MAX;

            if ( $qty >= $min && $qty <= $max ) {
                return $rule;
            }
        }

        return null;
    }

    /**
     * Get MOQ for a product based on current quantity context.
     */
    private function get_moq_for_product( array $rules, int $qty = 0 ): int {
        if ( empty( $rules ) ) {
            return 1;
        }

        // If quantity provided, find matching rule MOQ
        if ( $qty > 0 ) {
            $rule = $this->find_matching_rule( $rules, $qty );
            if ( $rule ) {
                return intval( $rule['moq'] );
            }
        }

        // Default to first rule's MOQ
        return intval( $rules[0]['moq'] ?? 1 );
    }

    /**
     * Render the pricing table on the product page.
     */
    public function render_pricing_table(): void {
        global $product;

        if ( ! $product instanceof \WC_Product ) {
            return;
        }

        if ( $product->is_type( 'variable' ) ) {
            // For variable products, render a container that gets updated via JS
            $parent_rules = $this->get_product_rules( $product->get_id() );
            echo '<div id="zoyo-bulk-pricing-table-container">';
            if ( ! empty( $parent_rules ) ) {
                echo $this->build_pricing_table_html( $parent_rules ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
            }
            echo '</div>';

            // Add inline script for variation switching
            $this->render_variation_script( $product );
        } else {
            // Simple product
            $rules = $this->get_product_rules( $product->get_id() );
            if ( ! empty( $rules ) ) {
                echo $this->build_pricing_table_html( $rules ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
            }
        }
    }

    /**
     * Build pricing table HTML.
     */
    private function build_pricing_table_html( array $rules ): string {
        if ( empty( $rules ) ) {
            return '';
        }

        $currency_symbol = get_woocommerce_currency_symbol();

        ob_start();
        ?>
        <div class="zoyo-bulk-pricing-display">
            <h4 class="zoyo-bulk-pricing-title"><?php echo esc_html( apply_filters( 'zoyo_bulk_pricing_table_title', __( 'Bulk Pricing', 'zoyo-bulk-pricing' ) ) ); ?></h4>
            <table class="zoyo-bulk-pricing-frontend-table">
                <thead>
                    <tr>
                        <th><?php esc_html_e( 'Quantity', 'zoyo-bulk-pricing' ); ?></th>
                        <th><?php esc_html_e( 'Price', 'zoyo-bulk-pricing' ); ?></th>
                        <th><?php esc_html_e( 'MOQ', 'zoyo-bulk-pricing' ); ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ( $rules as $rule ) : ?>
                        <?php
                        $min = intval( $rule['min_qty'] );
                        $max = $rule['max_qty'] !== '' ? intval( $rule['max_qty'] ) : '';
                        $qty_display = $max !== '' ? $min . ' - ' . $max : $min . '+';
                        $price_display = wc_price( floatval( $rule['price'] ) );
                        $moq_display = intval( $rule['moq'] );
                        ?>
                        <tr>
                            <td><?php echo esc_html( $qty_display ); ?></td>
                            <td><?php echo wp_kses_post( $price_display ); ?></td>
                            <td><?php echo esc_html( sprintf( __( 'MOQ %d', 'zoyo-bulk-pricing' ), $moq_display ) ); ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php

        $html = ob_get_clean();

        /**
         * Filter the pricing table HTML output.
         *
         * @param string $html  The table HTML.
         * @param array  $rules The pricing rules.
         */
        return apply_filters( 'zoyo_bulk_pricing_table_html', $html, $rules );
    }

    /**
     * Render inline JS for variation switching.
     */
    private function render_variation_script( \WC_Product $product ): void {
        ?>
        <script type="text/javascript">
        (function($) {
            $(document).on('found_variation', '.variations_form', function(event, variation) {
                var variationId = variation.variation_id;
                var productId = <?php echo intval( $product->get_id() ); ?>;

                $.ajax({
                    url: '<?php echo esc_url( admin_url( 'admin-ajax.php' ) ); ?>',
                    type: 'POST',
                    data: {
                        action: 'zoyo_get_variation_pricing',
                        variation_id: variationId,
                        product_id: productId,
                        nonce: '<?php echo esc_js( wp_create_nonce( 'zoyo_variation_pricing' ) ); ?>'
                    },
                    success: function(response) {
                        if (response.success && response.data.html) {
                            $('#zoyo-bulk-pricing-table-container').html(response.data.html);
                        }
                    }
                });
            });

            $(document).on('reset_data', '.variations_form', function() {
                var parentHtml = <?php echo wp_json_encode( $this->build_pricing_table_html( $this->get_product_rules( $product->get_id() ) ) ); ?>;
                $('#zoyo-bulk-pricing-table-container').html(parentHtml);
            });
        })(jQuery);
        </script>
        <?php
    }

    /**
     * AJAX handler for variation pricing table.
     */
    public function ajax_get_variation_pricing(): void {
        check_ajax_referer( 'zoyo_variation_pricing', 'nonce' );

        $variation_id = isset( $_POST['variation_id'] ) ? intval( $_POST['variation_id'] ) : 0;
        $product_id   = isset( $_POST['product_id'] ) ? intval( $_POST['product_id'] ) : 0;

        if ( ! $variation_id || ! $product_id ) {
            wp_send_json_error();
        }

        $rules = $this->get_product_rules( $variation_id, $product_id );
        $html  = $this->build_pricing_table_html( $rules );

        wp_send_json_success( [ 'html' => $html ] );
    }

    /**
     * Apply bulk pricing in the cart.
     */
    public function apply_bulk_pricing( \WC_Cart $cart ): void {
        // Prevent execution in admin, during AJAX add-to-cart, or REST requests
        if ( is_admin() && ! defined( 'DOING_AJAX' ) ) {
            return;
        }

        // Avoid recursive/duplicate calls
        if ( $this->price_calculated ) {
            return;
        }

        if ( did_action( 'woocommerce_before_calculate_totals' ) > 1 ) {
            return;
        }

        $this->price_calculated = true;

        foreach ( $cart->get_cart() as $cart_item_key => $cart_item ) {
            $product    = $cart_item['data'];
            $qty        = intval( $cart_item['quantity'] );
            $product_id = $product->get_id();
            $parent_id  = 0;

            // For variations, get parent ID for fallback
            if ( $product->is_type( 'variation' ) ) {
                $parent_id = $product->get_parent_id();
            }

            $rules = $this->get_product_rules( $product_id, $parent_id );

            if ( empty( $rules ) ) {
                continue;
            }

            $matched_rule = $this->find_matching_rule( $rules, $qty );

            if ( $matched_rule ) {
                $bulk_price = floatval( $matched_rule['price'] );

                /**
                 * Filter the calculated bulk price before applying.
                 *
                 * @param float  $bulk_price   The calculated price.
                 * @param array  $matched_rule The matched rule.
                 * @param int    $qty          The cart quantity.
                 * @param int    $product_id   The product ID.
                 */
                $bulk_price = apply_filters( 'zoyo_bulk_pricing_price', $bulk_price, $matched_rule, $qty, $product_id );

                $product->set_price( $bulk_price );
            }
        }

        // Reset flag for next calculation cycle
        $this->price_calculated = false;
    }

    /**
     * Validate MOQ when adding to cart.
     */
    public function validate_moq_add_to_cart( bool $passed, int $product_id, int $quantity ): bool {
        $variation_id = isset( $_REQUEST['variation_id'] ) ? intval( $_REQUEST['variation_id'] ) : 0;
        $target_id    = $variation_id > 0 ? $variation_id : $product_id;
        $parent_id    = $variation_id > 0 ? $product_id : 0;

        $rules = $this->get_product_rules( $target_id, $parent_id );

        if ( empty( $rules ) ) {
            return $passed;
        }

        // Check overall MOQ (first rule's MOQ as minimum)
        $first_moq = intval( $rules[0]['moq'] ?? 1 );

        if ( $quantity < $first_moq ) {
            wc_add_notice(
                sprintf(
                    /* translators: %d: minimum order quantity */
                    __( 'Minimum order quantity is %d', 'zoyo-bulk-pricing' ),
                    $first_moq
                ),
                'error'
            );
            return false;
        }

        // Check if quantity matches a rule's MOQ requirement
        $matched_rule = $this->find_matching_rule( $rules, $quantity );

        if ( $matched_rule && $quantity < intval( $matched_rule['moq'] ) ) {
            wc_add_notice(
                sprintf(
                    /* translators: %d: minimum order quantity */
                    __( 'Minimum order quantity is %d', 'zoyo-bulk-pricing' ),
                    intval( $matched_rule['moq'] )
                ),
                'error'
            );
            return false;
        }

        return $passed;
    }

    /**
     * Validate MOQ for all cart items.
     */
    public function validate_moq_cart_items(): void {
        foreach ( WC()->cart->get_cart() as $cart_item_key => $cart_item ) {
            $product    = $cart_item['data'];
            $qty        = intval( $cart_item['quantity'] );
            $product_id = $product->get_id();
            $parent_id  = 0;

            if ( $product->is_type( 'variation' ) ) {
                $parent_id = $product->get_parent_id();
            }

            $rules = $this->get_product_rules( $product_id, $parent_id );

            if ( empty( $rules ) ) {
                continue;
            }

            $first_moq = intval( $rules[0]['moq'] ?? 1 );

            if ( $qty < $first_moq ) {
                wc_add_notice(
                    sprintf(
                        /* translators: %1$s: product name, %2$d: minimum order quantity */
                        __( '%1$s requires a minimum order quantity of %2$d.', 'zoyo-bulk-pricing' ),
                        esc_html( $product->get_name() ),
                        $first_moq
                    ),
                    'error'
                );
            }

            $matched_rule = $this->find_matching_rule( $rules, $qty );

            if ( $matched_rule && $qty < intval( $matched_rule['moq'] ) ) {
                wc_add_notice(
                    sprintf(
                        /* translators: %1$s: product name, %2$d: minimum order quantity */
                        __( '%1$s requires a minimum order quantity of %2$d for this price tier.', 'zoyo-bulk-pricing' ),
                        esc_html( $product->get_name() ),
                        intval( $matched_rule['moq'] )
                    ),
                    'error'
                );
            }
        }
    }

    /**
     * Enqueue frontend styles.
     */
    public function enqueue_assets(): void {
        if ( ! is_product() && ! is_cart() && ! is_checkout() ) {
            return;
        }

        wp_enqueue_style(
            'zoyo-bulk-pricing-frontend',
            ZOYO_BULK_PRICING_URL . 'assets/frontend.css',
            [],
            ZOYO_BULK_PRICING_VERSION
        );
    }
}
