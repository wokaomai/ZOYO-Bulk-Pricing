<?php
/**
 * REST API functionality for ZOYO Bulk Pricing.
 *
 * Registers custom REST routes and extends WooCommerce Product API.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

final class Zoyo_Bulk_Pricing_REST_API {

    private string $meta_key;
    private string $namespace = 'zoyo/v1';

    public function __construct() {
        $this->meta_key = ZOYO_BULK_PRICING_META_KEY;

        // Register custom REST routes
        add_action( 'rest_api_init', [ $this, 'register_routes' ] );

        // Extend WooCommerce Product API - add bulk_pricing field to response
        add_filter( 'woocommerce_rest_prepare_product_object', [ $this, 'add_bulk_pricing_to_response' ], 10, 3 );

        // Extend WooCommerce Product API - save bulk_pricing on create/update
        add_action( 'woocommerce_rest_insert_product_object', [ $this, 'save_bulk_pricing_from_request' ], 10, 2 );

        // Extend WooCommerce Variation API
        add_filter( 'woocommerce_rest_prepare_product_variation_object', [ $this, 'add_bulk_pricing_to_response' ], 10, 3 );
        add_action( 'woocommerce_rest_insert_product_variation_object', [ $this, 'save_bulk_pricing_from_request' ], 10, 2 );
    }

    /**
     * Register custom REST API routes.
     */
    public function register_routes(): void {
        register_rest_route( $this->namespace, '/bulk-pricing/(?P<product_id>\d+)', [
            [
                'methods'             => \WP_REST_Server::READABLE,
                'callback'            => [ $this, 'get_bulk_pricing' ],
                'permission_callback' => [ $this, 'get_permission_check' ],
                'args'                => [
                    'product_id' => [
                        'required'          => true,
                        'validate_callback' => fn( $param ) => is_numeric( $param ) && intval( $param ) > 0,
                        'sanitize_callback' => 'absint',
                    ],
                ],
            ],
            [
                'methods'             => \WP_REST_Server::CREATABLE,
                'callback'            => [ $this, 'set_bulk_pricing' ],
                'permission_callback' => [ $this, 'write_permission_check' ],
                'args'                => $this->get_write_args(),
            ],
            [
                'methods'             => \WP_REST_Server::EDITABLE,
                'callback'            => [ $this, 'set_bulk_pricing' ],
                'permission_callback' => [ $this, 'write_permission_check' ],
                'args'                => $this->get_write_args(),
            ],
        ] );
    }

    /**
     * GET permission check - any user who can read.
     */
    public function get_permission_check( \WP_REST_Request $request ): bool {
        return current_user_can( 'read' );
    }

    /**
     * Write permission check - manage_woocommerce capability required.
     */
    public function write_permission_check( \WP_REST_Request $request ): bool {
        return current_user_can( 'manage_woocommerce' );
    }

    /**
     * GET /wp-json/zoyo/v1/bulk-pricing/{product_id}
     */
    public function get_bulk_pricing( \WP_REST_Request $request ): \WP_REST_Response {
        $product_id = $request->get_param( 'product_id' );

        $product = wc_get_product( $product_id );
        if ( ! $product ) {
            return new \WP_REST_Response( [
                'code'    => 'product_not_found',
                'message' => __( 'Product not found.', 'zoyo-bulk-pricing' ),
            ], 404 );
        }

        $rules = $this->get_rules( $product_id );

        return new \WP_REST_Response( [
            'product_id' => $product_id,
            'rules'      => $rules,
        ], 200 );
    }

    /**
     * POST/PUT /wp-json/zoyo/v1/bulk-pricing/{product_id}
     */
    public function set_bulk_pricing( \WP_REST_Request $request ): \WP_REST_Response {
        $product_id = $request->get_param( 'product_id' );

        $product = wc_get_product( $product_id );
        if ( ! $product ) {
            return new \WP_REST_Response( [
                'code'    => 'product_not_found',
                'message' => __( 'Product not found.', 'zoyo-bulk-pricing' ),
            ], 404 );
        }

        $raw_rules = $request->get_param( 'rules' );

        if ( ! is_array( $raw_rules ) ) {
            return new \WP_REST_Response( [
                'code'    => 'invalid_rules',
                'message' => __( 'Rules must be an array.', 'zoyo-bulk-pricing' ),
            ], 400 );
        }

        $rules = $this->sanitize_rules( $raw_rules );
        update_post_meta( $product_id, $this->meta_key, $rules );

        return new \WP_REST_Response( [
            'product_id' => $product_id,
            'rules'      => $rules,
        ], 200 );
    }

    /**
     * Add bulk_pricing field to WooCommerce REST API product response.
     */
    public function add_bulk_pricing_to_response( \WP_REST_Response $response, \WC_Product $product, \WP_REST_Request $request ): \WP_REST_Response {
        $data = $response->get_data();
        $data['bulk_pricing'] = $this->get_rules( $product->get_id() );
        $response->set_data( $data );

        return $response;
    }

    /**
     * Save bulk_pricing field from WooCommerce REST API product request.
     */
    public function save_bulk_pricing_from_request( \WC_Product $product, \WP_REST_Request $request ): void {
        $bulk_pricing = $request->get_param( 'bulk_pricing' );

        if ( $bulk_pricing === null ) {
            return;
        }

        if ( ! is_array( $bulk_pricing ) ) {
            return;
        }

        $rules = $this->sanitize_rules( $bulk_pricing );
        update_post_meta( $product->get_id(), $this->meta_key, $rules );
    }

    /**
     * Get rules from product meta.
     */
    private function get_rules( int $product_id ): array {
        $rules = get_post_meta( $product_id, $this->meta_key, true );
        return is_array( $rules ) ? $rules : [];
    }

    /**
     * Sanitize rules array from API input.
     */
    private function sanitize_rules( array $raw_rules ): array {
        $rules = [];

        foreach ( $raw_rules as $rule ) {
            if ( ! is_array( $rule ) ) {
                continue;
            }

            $min_qty = isset( $rule['min_qty'] ) ? intval( $rule['min_qty'] ) : 1;
            $max_qty = isset( $rule['max_qty'] ) && $rule['max_qty'] !== '' && $rule['max_qty'] !== null ? intval( $rule['max_qty'] ) : '';
            $price   = isset( $rule['price'] ) ? floatval( sanitize_text_field( (string) $rule['price'] ) ) : 0;
            $moq     = isset( $rule['moq'] ) ? intval( $rule['moq'] ) : 1;
            $enabled = isset( $rule['enabled'] ) ? (bool) $rule['enabled'] : true;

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
     * Define write endpoint arguments schema.
     */
    private function get_write_args(): array {
        return [
            'product_id' => [
                'required'          => true,
                'validate_callback' => fn( $param ) => is_numeric( $param ) && intval( $param ) > 0,
                'sanitize_callback' => 'absint',
            ],
            'rules' => [
                'required'          => true,
                'validate_callback' => fn( $param ) => is_array( $param ),
            ],
        ];
    }
}
