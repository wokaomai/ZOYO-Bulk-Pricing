=== ZOYO Bulk Pricing ===
Contributors: wokaomai
Tags: woocommerce, bulk pricing, tiered pricing, wholesale, b2b, moq
Requires at least: 6.0
Tested up to: 6.7
Requires PHP: 8.1
Stable tag: 1.0.0
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Lightweight WooCommerce bulk/tiered pricing plugin for B2B wholesale scenarios.

== Description ==

ZOYO Bulk Pricing is a lightweight, modern, high-performance WooCommerce plugin for managing tiered/bulk pricing in B2B wholesale scenarios.

**Features:**

* Tiered pricing rules per product
* Minimum Order Quantity (MOQ) enforcement
* Support for Simple and Variable products
* Independent variation pricing rules with parent fallback
* Drag-and-drop rule sorting in admin
* Real-time field validation
* Responsive frontend pricing table
* REST API for external integrations
* WooCommerce Product API extension (bulk_pricing field)
* Compatible with n8n, Feishu, ERP, PIM systems
* HPOS (High-Performance Order Storage) compatible
* No additional database tables
* No external dependencies (no React, Vue, Composer)

== Installation ==

1. Upload the `zoyo-bulk-pricing` folder to `/wp-content/plugins/`
2. Activate the plugin through the 'Plugins' menu in WordPress
3. Edit any WooCommerce product and navigate to the "Bulk Pricing" tab
4. Add your tiered pricing rules and save

== Usage ==

**Admin - Setting Up Rules:**

1. Go to Products > Edit Product
2. Click the "Bulk Pricing" tab in the Product Data panel
3. Click "Add Rule" to create pricing tiers
4. Set Min Qty, Max Qty (leave empty for unlimited), Price, MOQ, and Enabled
5. Drag to reorder rules
6. Save the product

**Variable Products:**

* Each variation can have its own bulk pricing rules
* If a variation has no rules, it inherits from the parent product

**REST API:**

GET bulk pricing rules:
`GET /wp-json/zoyo/v1/bulk-pricing/{product_id}`

Set bulk pricing rules:
`POST /wp-json/zoyo/v1/bulk-pricing/{product_id}`

**WooCommerce API:**

The plugin extends the WooCommerce Product API:
`GET /wp-json/wc/v3/products/{id}` - includes `bulk_pricing` field
`PUT /wp-json/wc/v3/products/{id}` - accepts `bulk_pricing` field

== REST API Examples ==

**Get rules (curl):**

`curl -X GET "https://yoursite.com/wp-json/zoyo/v1/bulk-pricing/123" -H "Authorization: Basic BASE64_ENCODED_CREDENTIALS"`

**Set rules (curl):**

`curl -X POST "https://yoursite.com/wp-json/zoyo/v1/bulk-pricing/123" \
  -H "Content-Type: application/json" \
  -H "Authorization: Basic BASE64_ENCODED_CREDENTIALS" \
  -d '{"rules":[{"min_qty":10,"max_qty":49,"price":"8.50","moq":10,"enabled":true}]}'`

**WooCommerce API - Update product with bulk pricing:**

`curl -X PUT "https://yoursite.com/wp-json/wc/v3/products/123" \
  -u consumer_key:consumer_secret \
  -H "Content-Type: application/json" \
  -d '{"bulk_pricing":[{"min_qty":1,"max_qty":9,"price":"12.00","moq":1,"enabled":true},{"min_qty":10,"max_qty":49,"price":"10.50","moq":10,"enabled":true},{"min_qty":50,"max_qty":"","price":"9.20","moq":50,"enabled":true}]}'`

== n8n Integration Example ==

Use an HTTP Request node with:

* Method: POST
* URL: `https://yoursite.com/wp-json/zoyo/v1/bulk-pricing/123`
* Authentication: Basic Auth (WordPress application password)
* Body (JSON):

`{
  "rules": [
    {"min_qty": 10, "max_qty": 49, "price": "8.50", "moq": 10, "enabled": true},
    {"min_qty": 50, "max_qty": "", "price": "7.00", "moq": 50, "enabled": true}
  ]
}`

== Hooks & Filters ==

* `zoyo_bulk_pricing_rules` - Filter pricing rules for a product
* `zoyo_bulk_pricing_price` - Filter calculated bulk price before applying
* `zoyo_bulk_pricing_table_html` - Filter frontend pricing table HTML
* `zoyo_bulk_pricing_table_title` - Filter the pricing table title text

== Frequently Asked Questions ==

= Does this plugin create additional database tables? =

No. All data is stored in WooCommerce product meta using the existing `postmeta` table.

= Does it work with variable products? =

Yes. Each variation can have independent pricing rules. If a variation has no rules, it automatically inherits from the parent product.

= Is it compatible with HPOS? =

Yes. The plugin declares HPOS compatibility.

= What happens if a customer tries to add less than MOQ? =

They will see an error message: "Minimum order quantity is X" and the item won't be added to cart.

== Changelog ==

= 1.0.0 =
* Initial release
* Tiered pricing rules for simple and variable products
* MOQ enforcement
* Frontend pricing table
* REST API endpoints
* WooCommerce Product API extension
