<?php
/**
 * Plugin Name: ZOYO Bulk Pricing
 * Plugin URI: https://github.com/wokaomai/ZOYO-Bulk-Pricing
 * Description: Lightweight WooCommerce bulk/tiered pricing plugin for B2B wholesale scenarios. Supports simple & variable products, MOQ, REST API, and WooCommerce API extension.
 * Version: 1.0.0
 * Author: ZOYO
 * Author URI: https://github.com/wokaomai
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: zoyo-bulk-pricing
 * Domain Path: /languages
 * Requires at least: 6.0
 * Tested up to: 6.7
 * Requires PHP: 8.1
 * WC requires at least: 8.0
 * WC tested up to: 9.4
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

define( 'ZOYO_BULK_PRICING_VERSION', '1.0.0' );
define( 'ZOYO_BULK_PRICING_FILE', __FILE__ );
define( 'ZOYO_BULK_PRICING_PATH', plugin_dir_path( __FILE__ ) );
define( 'ZOYO_BULK_PRICING_URL', plugin_dir_url( __FILE__ ) );
define( 'ZOYO_BULK_PRICING_META_KEY', '_zoyo_bulk_pricing_rules' );

/**
 * Check if WooCommerce is active.
 */
function zoyo_bulk_pricing_check_woocommerce(): bool {
    return class_exists( 'WooCommerce' );
}

/**
 * Initialize the plugin.
 */
function zoyo_bulk_pricing_init(): void {
    if ( ! zoyo_bulk_pricing_check_woocommerce() ) {
        add_action( 'admin_notices', 'zoyo_bulk_pricing_wc_missing_notice' );
        return;
    }

    require_once ZOYO_BULK_PRICING_PATH . 'includes/class-zoyo-bulk-pricing-admin.php';
    require_once ZOYO_BULK_PRICING_PATH . 'includes/class-zoyo-bulk-pricing-frontend.php';
    require_once ZOYO_BULK_PRICING_PATH . 'includes/class-zoyo-bulk-pricing-rest-api.php';

    if ( is_admin() ) {
        new Zoyo_Bulk_Pricing_Admin();
    }

    new Zoyo_Bulk_Pricing_Frontend();
    new Zoyo_Bulk_Pricing_REST_API();
}
add_action( 'plugins_loaded', 'zoyo_bulk_pricing_init' );

/**
 * Admin notice when WooCommerce is not active.
 */
function zoyo_bulk_pricing_wc_missing_notice(): void {
    echo '<div class="notice notice-error"><p>';
    echo esc_html__( 'ZOYO Bulk Pricing requires WooCommerce to be installed and activated.', 'zoyo-bulk-pricing' );
    echo '</p></div>';
}

/**
 * Load plugin textdomain.
 */
function zoyo_bulk_pricing_load_textdomain(): void {
    load_plugin_textdomain( 'zoyo-bulk-pricing', false, dirname( plugin_basename( __FILE__ ) ) . '/languages' );
}
add_action( 'init', 'zoyo_bulk_pricing_load_textdomain' );

/**
 * Declare HPOS compatibility.
 */
add_action( 'before_woocommerce_init', function() {
    if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
    }
});
