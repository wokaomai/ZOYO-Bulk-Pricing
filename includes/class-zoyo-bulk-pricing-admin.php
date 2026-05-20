<?php
/**
 * Admin functionality for ZOYO Bulk Pricing.
 *
 * Handles product edit page UI, saving rules, and asset loading.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

final class Zoyo_Bulk_Pricing_Admin {

    private string $meta_key;

    public function __construct() {
        $this->meta_key = ZOYO_BULK_PRICING_META_KEY;

        // Add tab to product data tabs
        add_filter( 'woocommerce_product_data_tabs', [ $this, 'add_product_data_tab' ] );

        // Add tab panel content
        add_action( 'woocommerce_product_data_panels', [ $this, 'render_product_data_panel' ] );

        // Save simple product meta
        add_action( 'woocommerce_process_product_meta', [ $this, 'save_product_meta' ] );

        // Variation fields
        add_action( 'woocommerce_product_after_variable_attributes', [ $this, 'render_variation_fields' ], 10, 3 );

        // Save variation meta
        add_action( 'woocommerce_save_product_variation', [ $this, 'save_variation_meta' ], 10, 2 );

        // Enqueue admin assets
        add_action( 'admin_enqueue_scripts', [ $this, 'enqueue_assets' ] );
    }

    /**
     * Add Bulk Pricing tab to WooCommerce product data tabs.
     */
    public function add_product_data_tab( array $tabs ): array {
        $tabs['zoyo_bulk_pricing'] = [
            'label'    => __( 'Bulk Pricing', 'zoyo-bulk-pricing' ),
            'target'   => 'zoyo_bulk_pricing_data',
            'class'    => [ 'show_if_simple', 'show_if_variable' ],
            'priority' => 75,
        ];
        return $tabs;
    }

    /**
     * Render the Bulk Pricing panel for simple products.
     */
    public function render_product_data_panel(): void {
        global $post;

        $product_id = $post->ID ?? 0;
        $rules = $this->get_rules( $product_id );

        echo '<div id="zoyo_bulk_pricing_data" class="panel woocommerce_options_panel">';
        echo '<div class="zoyo-bulk-pricing-wrapper">';

        echo '<h4>' . esc_html__( 'Bulk Pricing Rules', 'zoyo-bulk-pricing' ) . '</h4>';
        echo '<p class="description">' . esc_html__( 'Configure tiered pricing rules for this product. Leave max quantity empty for unlimited.', 'zoyo-bulk-pricing' ) . '</p>';

        wp_nonce_field( 'zoyo_bulk_pricing_save', 'zoyo_bulk_pricing_nonce' );

        $this->render_rules_table( $rules, 'zoyo_bulk_pricing_rules' );

        echo '</div>';
        echo '</div>';
    }

    /**
     * Render variation bulk pricing fields.
     */
    public function render_variation_fields( int $loop, array $variation_data, \WP_Post $variation ): void {
        $rules = $this->get_rules( $variation->ID );

        echo '<div class="zoyo-bulk-pricing-variation-wrapper" data-loop="' . esc_attr( $loop ) . '">';
        echo '<h4>' . esc_html__( 'Bulk Pricing Rules', 'zoyo-bulk-pricing' ) . '</h4>';
        echo '<p class="description">' . esc_html__( 'Leave empty to inherit from parent product.', 'zoyo-bulk-pricing' ) . '</p>';

        $this->render_rules_table( $rules, 'zoyo_bulk_pricing_variation_rules[' . $loop . ']' );

        echo '</div>';
    }

    /**
     * Render the rules table HTML.
     */
    private function render_rules_table( array $rules, string $field_name ): void {
        echo '<table class="zoyo-bulk-pricing-table widefat">';
        echo '<thead><tr>';
        echo '<th class="zoyo-col-sort">' . esc_html__( 'Sort', 'zoyo-bulk-pricing' ) . '</th>';
        echo '<th>' . esc_html__( 'Min Qty', 'zoyo-bulk-pricing' ) . '</th>';
        echo '<th>' . esc_html__( 'Max Qty', 'zoyo-bulk-pricing' ) . '</th>';
        echo '<th>' . esc_html__( 'Price', 'zoyo-bulk-pricing' ) . '</th>';
        echo '<th>' . esc_html__( 'MOQ', 'zoyo-bulk-pricing' ) . '</th>';
        echo '<th>' . esc_html__( 'Enabled', 'zoyo-bulk-pricing' ) . '</th>';
        echo '<th>' . esc_html__( 'Actions', 'zoyo-bulk-pricing' ) . '</th>';
        echo '</tr></thead>';
        echo '<tbody class="zoyo-bulk-pricing-rows" data-field-name="' . esc_attr( $field_name ) . '">';

        if ( ! empty( $rules ) ) {
            foreach ( $rules as $index => $rule ) {
                $this->render_rule_row( $field_name, $index, $rule );
            }
        }

        echo '</tbody>';
        echo '</table>';

        echo '<p class="zoyo-bulk-pricing-actions">';
        echo '<button type="button" class="button zoyo-add-rule">' . esc_html__( 'Add Rule', 'zoyo-bulk-pricing' ) . '</button>';
        echo '</p>';
    }

    /**
     * Render a single rule row.
     */
    private function render_rule_row( string $field_name, int $index, array $rule ): void {
        $min_qty = isset( $rule['min_qty'] ) ? intval( $rule['min_qty'] ) : 1;
        $max_qty = isset( $rule['max_qty'] ) && $rule['max_qty'] !== '' ? intval( $rule['max_qty'] ) : '';
        $price   = isset( $rule['price'] ) ? floatval( $rule['price'] ) : '';
        $moq     = isset( $rule['moq'] ) ? intval( $rule['moq'] ) : 1;
        $enabled = isset( $rule['enabled'] ) ? (bool) $rule['enabled'] : true;

        echo '<tr class="zoyo-bulk-pricing-row">';
        echo '<td class="zoyo-col-sort"><span class="dashicons dashicons-menu zoyo-sortable-handle"></span></td>';
        echo '<td><input type="number" name="' . esc_attr( $field_name ) . '[' . $index . '][min_qty]" value="' . esc_attr( $min_qty ) . '" min="1" step="1" class="small-text zoyo-field-min-qty" /></td>';
        echo '<td><input type="number" name="' . esc_attr( $field_name ) . '[' . $index . '][max_qty]" value="' . esc_attr( $max_qty ) . '" min="1" step="1" class="small-text zoyo-field-max-qty" placeholder="' . esc_attr__( '∞', 'zoyo-bulk-pricing' ) . '" /></td>';
        echo '<td><input type="number" name="' . esc_attr( $field_name ) . '[' . $index . '][price]" value="' . esc_attr( $price ) . '" min="0" step="0.01" class="small-text zoyo-field-price" /></td>';
        echo '<td><input type="number" name="' . esc_attr( $field_name ) . '[' . $index . '][moq]" value="' . esc_attr( $moq ) . '" min="1" step="1" class="small-text zoyo-field-moq" /></td>';
        echo '<td><input type="checkbox" name="' . esc_attr( $field_name ) . '[' . $index . '][enabled]" value="1" ' . checked( $enabled, true, false ) . ' class="zoyo-field-enabled" /></td>';
        echo '<td><button type="button" class="button zoyo-remove-rule">' . esc_html__( 'Remove', 'zoyo-bulk-pricing' ) . '</button></td>';
        echo '</tr>';
    }

    /**
     * Save simple product meta.
     */
    public function save_product_meta( int $product_id ): void {
        if ( ! $this->verify_save_permissions( $product_id ) ) {
            return;
        }

        $rules = $this->sanitize_rules_from_post( 'zoyo_bulk_pricing_rules' );
        update_post_meta( $product_id, $this->meta_key, $rules );
    }

    /**
     * Save variation meta.
     */
    public function save_variation_meta( int $variation_id, int $loop ): void {
        if ( ! current_user_can( 'edit_products' ) ) {
            return;
        }

        $variation_rules_raw = isset( $_POST['zoyo_bulk_pricing_variation_rules'] )
            ? wp_unslash( $_POST['zoyo_bulk_pricing_variation_rules'] )
            : [];

        if ( isset( $variation_rules_raw[ $loop ] ) && is_array( $variation_rules_raw[ $loop ] ) ) {
            $rules = $this->sanitize_rules( $variation_rules_raw[ $loop ] );
            update_post_meta( $variation_id, $this->meta_key, $rules );
        } else {
            delete_post_meta( $variation_id, $this->meta_key );
        }
    }

    /**
     * Verify save permissions including nonce and capability.
     */
    private function verify_save_permissions( int $product_id ): bool {
        if ( ! isset( $_POST['zoyo_bulk_pricing_nonce'] ) ) {
            return false;
        }

        if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['zoyo_bulk_pricing_nonce'] ) ), 'zoyo_bulk_pricing_save' ) ) {
            return false;
        }

        if ( ! current_user_can( 'edit_product', $product_id ) ) {
            return false;
        }

        if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
            return false;
        }

        return true;
    }

    /**
     * Sanitize rules from $_POST data.
     */
    private function sanitize_rules_from_post( string $field_name ): array {
        if ( ! isset( $_POST[ $field_name ] ) || ! is_array( $_POST[ $field_name ] ) ) {
            return [];
        }

        $raw_rules = wp_unslash( $_POST[ $field_name ] );
        return $this->sanitize_rules( $raw_rules );
    }

    /**
     * Sanitize an array of rules.
     */
    private function sanitize_rules( array $raw_rules ): array {
        $rules = [];

        foreach ( $raw_rules as $rule ) {
            if ( ! is_array( $rule ) ) {
                continue;
            }

            $min_qty = isset( $rule['min_qty'] ) ? intval( $rule['min_qty'] ) : 1;
            $max_qty = isset( $rule['max_qty'] ) && $rule['max_qty'] !== '' ? intval( $rule['max_qty'] ) : '';
            $price   = isset( $rule['price'] ) ? floatval( wc_clean( $rule['price'] ) ) : 0;
            $moq     = isset( $rule['moq'] ) ? intval( $rule['moq'] ) : 1;
            $enabled = isset( $rule['enabled'] ) ? true : false;

            // Validate
            if ( $min_qty < 1 ) {
                $min_qty = 1;
            }

            if ( $max_qty !== '' && $max_qty < $min_qty ) {
                $max_qty = $min_qty;
            }

            if ( $price < 0 ) {
                $price = 0;
            }

            if ( $moq < 1 ) {
                $moq = 1;
            }

            $rules[] = [
                'min_qty' => $min_qty,
                'max_qty' => $max_qty,
                'price'   => number_format( $price, 2, '.', '' ),
                'moq'     => $moq,
                'enabled' => $enabled,
            ];
        }

        // Sort by min_qty ascending
        usort( $rules, fn( $a, $b ) => $a['min_qty'] <=> $b['min_qty'] );

        return $rules;
    }

    /**
     * Get rules for a product or variation.
     */
    private function get_rules( int $product_id ): array {
        $rules = get_post_meta( $product_id, $this->meta_key, true );
        return is_array( $rules ) ? $rules : [];
    }

    /**
     * Enqueue admin assets on product edit pages.
     */
    public function enqueue_assets( string $hook ): void {
        $screen = get_current_screen();

        if ( ! $screen || $screen->id !== 'product' ) {
            return;
        }

        wp_enqueue_style(
            'zoyo-bulk-pricing-admin',
            ZOYO_BULK_PRICING_URL . 'assets/admin.css',
            [],
            ZOYO_BULK_PRICING_VERSION
        );

        wp_enqueue_script(
            'zoyo-bulk-pricing-admin',
            ZOYO_BULK_PRICING_URL . 'assets/admin.js',
            [ 'jquery', 'jquery-ui-sortable' ],
            ZOYO_BULK_PRICING_VERSION,
            true
        );

        wp_localize_script( 'zoyo-bulk-pricing-admin', 'zoyoBulkPricing', [
            'i18n' => [
                'confirmRemove' => __( 'Remove this rule?', 'zoyo-bulk-pricing' ),
                'minQtyError'   => __( 'Min Qty must be >= 1', 'zoyo-bulk-pricing' ),
                'maxQtyError'   => __( 'Max Qty must be >= Min Qty', 'zoyo-bulk-pricing' ),
                'priceError'    => __( 'Price must be >= 0', 'zoyo-bulk-pricing' ),
                'moqError'      => __( 'MOQ must be >= 1', 'zoyo-bulk-pricing' ),
            ],
        ] );
    }
}
