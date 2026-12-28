# WooCommerce block templates — research report (official sources only)

- **Date of research:** 2026-12-02
- **Repo / branch read:** `woocommerce/woocommerce` @ **`trunk`** (plus release tags **8.3.0, 8.4.0, 8.5.0, 8.6.0** where explicitly stated)
- **Secondary repo read:** `woocommerce/woocommerce-blocks` @ `trunk` (archived sibling repo, used only for git history of the cart/checkout template IDs)
- **Method:** `webfetch` of `raw.githubusercontent.com` (file contents, verbatim) and `api.github.com` (directory listings = complete file lists). No blog posts, no memory, no unofficial sources. Every claim below is followed by the URL it came from. Section 7 lists **every URL that 404'd** (negative results are part of the evidence).

---

## 1. Exact file names a theme must provide in `wp-content/themes/<theme>/templates/`

WooCommerce ships **11 registered templates** but only **8 have files**. The other three (`taxonomy-product_cat`, `taxonomy-product_tag`, `taxonomy-product_brand`) deliberately have **no file** — they fall back to `archive-product`.

### (a) Table: filename → template ID → source

| Theme file (`/templates/…`) | WooCommerce template ID (slug) | WC PHP class defining the slug | Source file read (branch/tag) |
|---|---|---|---|
| `single-product.html` | `single-product` | `SingleProductTemplate` | `plugins/woocommerce/templates/templates/blockified/single-product.html` @ trunk |
| `archive-product.html` | `archive-product` (Product Catalog; also fallback for `taxonomy-product_cat`, `taxonomy-product_tag`, `taxonomy-product_brand`, and — until the theme or a merchant supplies one — `taxonomy-product_attribute`) | `ProductCatalogTemplate` (`const SLUG = 'archive-product';`) | `plugins/woocommerce/templates/templates/blockified/archive-product.html` @ trunk |
| `taxonomy-product_attribute.html` | `taxonomy-product_attribute` | `ProductAttributeTemplate` | `plugins/woocommerce/templates/templates/blockified/taxonomy-product_attribute.html` @ trunk |
| `product-search-results.html` | `product-search-results` | `ProductSearchResultsTemplate` | `plugins/woocommerce/templates/templates/blockified/product-search-results.html` @ trunk |
| `page-cart.html` | `page-cart` ("Page: Cart") | `CartTemplate` (`const SLUG = 'page-cart';`) | `plugins/woocommerce/templates/templates/page-cart.html` @ trunk |
| `page-checkout.html` | `page-checkout` ("Page: Checkout") | `CheckoutTemplate` (`const SLUG = 'page-checkout';`) | `plugins/woocommerce/templates/templates/page-checkout.html` @ trunk |
| `order-confirmation.html` | `order-confirmation` | `OrderConfirmationTemplate` (`const SLUG = 'order-confirmation';`) | `plugins/woocommerce/templates/templates/order-confirmation.html` @ trunk |
| `coming-soon.html` | `coming-soon` ("Page: Coming soon") | `ComingSoonTemplate` | `plugins/woocommerce/templates/templates/coming-soon.html` @ trunk |
| *(no file)* | `taxonomy-product_cat` | `ProductCategoryTemplate` | No file in `plugins/woocommerce/templates/templates/` @ trunk (full dir listing) |
| *(no file)* | `taxonomy-product_tag` | `ProductTagTemplate` | No file in `plugins/woocommerce/templates/templates/` @ trunk (full dir listing) |
| *(no file)* | `taxonomy-product_brand` | `ProductBrandTemplate` | No file in `plugins/woocommerce/templates/templates/` @ trunk (full dir listing) |

Base URL for every row above: `https://raw.githubusercontent.com/woocommerce/woocommerce/trunk/`
Class files: `https://raw.githubusercontent.com/woocommerce/woocommerce/trunk/plugins/woocommerce/src/Blocks/Templates/<Name>.php`

**Template parts** (these go in `/parts`, **not** `/templates/`) — complete list read from the directory API:

| Theme file (`/parts/…`) | Purpose |
|---|---|
| `checkout-header.html` | Header used only by the Checkout template |
| `mini-cart.html` | Contents of the Mini-Cart drawer |
| `coming-soon-social-links.html` | Social links used by Coming Soon patterns |
| `simple-product-add-to-cart-with-options.html` | Add-to-cart form part (simple) |
| `external-product-add-to-cart-with-options.html` | Add-to-cart form part (external) |
| `variable-product-add-to-cart-with-options.html` | Add-to-cart form part (variable) |
| `grouped-product-add-to-cart-with-options.html` | Add-to-cart form part (grouped) |

Source: `https://api.github.com/repos/woocommerce/woocommerce/contents/plugins/woocommerce/templates/parts?ref=trunk`

**Official statement of the override rule** (docs `theming-woo-blocks.md` @ trunk):

> It's possible to override the templates by creating a file with the same file name under the `/templates` folder. For example, if a block theme contains a `wp-content/themes/yourtheme/templates/single-product.html` template, it will take priority over the WooCommerce default Single Product template.

Source: `https://raw.githubusercontent.com/woocommerce/woocommerce/trunk/docs/theming/block-theme-development/theming-woo-blocks.md`

The official docs also state there is **no registration step**: *"There's no registration step required beyond placing the file. A merchant's database customization takes priority, followed by the active theme's file and then WooCommerce's default."*
Source: `https://raw.githubusercontent.com/woocommerce/woocommerce/trunk/docs/theming/block-theme-development/template-hierarchy.md`

### ⚠️ Filenames that DO NOT exist (checked, 404)

| Candidate | Result |
|---|---|
| `templates/cart.html` | **404** — not a WooCommerce template file |
| `templates/checkout.html` | **404** — not a WooCommerce template file |
| `templates/order-received.html` | **404** — the slug was renamed to `order-confirmation` (see §5) |

There is **no `cart.html` / `checkout.html` block template**. The correct names are `page-cart.html` / `page-checkout.html`.

### Two flavours of the same template

`plugins/woocommerce/templates/templates/` contains a **classic-compatibility set** (product templates are a one-line wrapper around `woocommerce/legacy-template`), and `plugins/woocommerce/templates/templates/blockified/` contains the **blockified set** (real WooCommerce + core blocks). The **blockified set is the default for block themes**, unless the store option `wc_blocks_use_blockified_product_grid_block_as_template` retains the classic set. Cart, Checkout, Order Confirmation and Coming Soon are **byte-identical in both directories** (verified by identical GitHub blob SHAs in the two directory listings).

> "WooCommerce only registers its standard Block templates when `wp_is_block_theme()` returns true. Blockified templates are the default for Block themes unless the store's `wc_blocks_use_blockified_product_grid_block_as_template` option explicitly retains the compatibility set. Every template in this documentation refers to the Blockified set unless stated otherwise."
> — `https://raw.githubusercontent.com/woocommerce/woocommerce/trunk/docs/theming/block-theme-development/template-hierarchy.md`

**Recommendation implied by the source:** copy the **`blockified/`** versions into your theme.

---

## 2. Verbatim block markup (copied from the WooCommerce source, not paraphrased)

### 2.1 `archive-product.html` — blockified (default) — `plugins/woocommerce/templates/templates/blockified/archive-product.html`

```html
<!-- wp:template-part {"slug":"header"} /-->

<!-- wp:group {"tagName":"main","layout":{"inherit":true,"type":"constrained"}} -->
<main class="wp-block-group">
	<!-- wp:woocommerce/breadcrumbs /-->

	<!-- wp:query-title {"type":"archive","showPrefix":false,"align":"wide"} /-->

	<!-- wp:term-description {"align":"wide"} /-->

	<!-- wp:woocommerce/store-notices /-->

	<!-- wp:group {"layout":{"type":"flex","flexWrap":"nowrap","justifyContent":"space-between"}} -->
	<div class="wp-block-group alignwide">
		<!-- wp:woocommerce/product-results-count /-->
		<!-- wp:woocommerce/catalog-sorting /-->
	</div>
	<!-- /wp:group -->
	<!-- wp:woocommerce/product-collection {"queryId":0,"query":{"woocommerceAttributes":[],"woocommerceStockStatus":["instock","outofstock","onbackorder"],"taxQuery":{},"isProductCollectionBlock":true,"perPage":10,"pages":0,"offset":0,"postType":"product","order":"asc","orderBy":"title","author":"","search":"","exclude":[],"sticky":"","inherit":true},"tagName":"div","dimensions":{"widthType":"fill","fixedWidth":""},"displayLayout":{"type":"flex","columns":3,"shrinkColumns":true},"convertedFromProducts":false,"queryContextIncludes":["collection"],"align":"wide"} -->
	<div class="wp-block-woocommerce-product-collection alignwide">
		<!-- wp:woocommerce/product-template -->
		<!-- wp:woocommerce/product-image {"showSaleBadge":false,"imageSizing":"thumbnail"} -->
			<!-- wp:woocommerce/product-sale-badge {"align":"right"} /-->
		<!-- /wp:woocommerce/product-image -->
		<!-- wp:post-title {"textAlign":"center","level":2,"isLink":true,"fontSize":"medium","__woocommerceNamespace":"woocommerce/product-title","style":{"typography":{"lineHeight":"1.4"}}} /-->
		<!-- wp:woocommerce/product-price {"textAlign":"center","fontSize":"small","style":{"spacing":{"margin":{"bottom":"1rem"}}}} /-->
		<!-- wp:woocommerce/product-button {"textAlign":"center","fontSize":"small","style":{"spacing":{"margin":{"bottom":"1rem"}}}} /-->
		<!-- /wp:woocommerce/product-template -->

		<!-- wp:query-pagination {"layout":{"type":"flex","justifyContent":"center"}} -->
		<!-- wp:query-pagination-previous /-->
		<!-- wp:query-pagination-numbers /-->
		<!-- wp:query-pagination-next /-->
		<!-- /wp:query-pagination -->

		<!-- wp:woocommerce/product-collection-no-results -->
		<!-- wp:group {"layout":{"type":"flex","orientation":"vertical","justifyContent":"center","flexWrap":"wrap"}} -->
		<div class="wp-block-group">
			<!-- wp:pattern {"slug":"woocommerce/no-products-found-clear-filters"} /-->
		</div>
		<!-- /wp:group -->
		<!-- /wp:woocommerce/product-collection-no-results -->
	</div>
	<!-- /wp:woocommerce/product-collection -->
</main>
<!-- /wp:group -->

<!-- wp:template-part {"slug":"footer"} /-->
```

### 2.2 `archive-product.html` — classic-compatibility set — `plugins/woocommerce/templates/templates/archive-product.html`

```html
<!-- wp:template-part {"slug":"header","tagName":"header"} /-->
<!-- wp:group {"tagName":"main","layout":{"inherit":true}} -->
<main class="wp-block-group"><!-- wp:woocommerce/legacy-template {"template":"archive-product"} /--></main>
<!-- /wp:group -->
<!-- wp:template-part {"slug":"footer","tagName":"footer"} /-->
```

### 2.3 `single-product.html` — blockified — `…/blockified/single-product.html`

```html
<!-- wp:template-part {"slug":"header"} /-->

<!-- wp:group {"tagName":"main","layout":{"inherit":true,"type":"constrained"}} -->
<main class="wp-block-group">
	<!-- wp:woocommerce/breadcrumbs /-->
	<!-- wp:woocommerce/store-notices /-->

	<!-- wp:columns {"align":"wide"} -->
	<div class="wp-block-columns alignwide">
		<!-- wp:column {"width":"512px"} -->
		<div class="wp-block-column" style="flex-basis:512px">
			<!-- wp:woocommerce/product-image-gallery /-->
		</div>
		<!-- /wp:column -->

		<!-- wp:column -->
		<div class="wp-block-column">
			<!-- wp:post-title {"level": 1,"__woocommerceNamespace":"woocommerce/product-title"} /-->

			<!-- wp:woocommerce/product-rating /-->

			<!-- wp:woocommerce/product-price {"fontSize":"large"} /-->

			<!-- wp:post-excerpt {"__woocommerceNamespace":"woocommerce/product-summary", "excerptLength":100} /-->

			<!-- wp:woocommerce/add-to-cart-form /-->

			<!-- wp:woocommerce/product-meta -->
			<div class="wp-block-woocommerce-product-meta">
				<!-- wp:group {"layout":{"type":"flex","flexWrap":"nowrap"}} -->
				<div class="wp-block-group">
					<!-- wp:woocommerce/product-sku /-->

					<!-- wp:post-terms {"term":"product_cat","prefix":"Category: "} /-->

					<!-- wp:post-terms {"term":"product_tag","prefix":"Tags: "} /-->

				</div>
				<!-- /wp:group -->
			</div>
			<!-- /wp:woocommerce/product-meta -->
		</div>
		<!-- /wp:column -->
	</div>
	<!-- /wp:columns -->

	<!-- wp:woocommerce/product-details {"align":"wide","className":"is-style-minimal"} /-->

	<!-- wp:pattern {"slug":"woocommerce-blocks/related-products"} /-->
</main>
<!-- /wp:group -->

<!-- wp:template-part {"slug":"footer"} /-->
```

### 2.4 `single-product.html` — classic-compatibility set

```html
<!-- wp:template-part {"slug":"header","tagName":"header"} /-->
<!-- wp:group {"tagName":"main","layout":{"inherit":true}} -->
<main class="wp-block-group"><!-- wp:woocommerce/legacy-template {"template":"single-product"} /--></main>
<!-- /wp:group -->
<!-- wp:template-part {"slug":"footer","tagName":"footer"} /-->
```

### 2.5 `page-cart.html` (identical in `templates/` and `templates/blockified/`)

```html
<!-- wp:template-part {"slug":"header","tagName":"header"} /-->
<!-- wp:woocommerce/page-content-wrapper {"page":"cart"} -->
<!-- wp:group {"tagName":"main","layout":{"type":"constrained"}} -->
<main class="wp-block-group">
	<!-- wp:woocommerce/store-notices /-->
	<!-- wp:post-title {"align":"wide", "level":1} /-->
	<!-- wp:post-content {"align":"wide"} /-->
</main>
<!-- /wp:group -->
<!-- /wp:woocommerce/page-content-wrapper -->
<!-- wp:template-part {"slug":"footer","tagName":"footer"} /-->
```

### 2.6 `page-checkout.html` (identical in `templates/` and `templates/blockified/`)

```html
<!-- wp:template-part {"slug":"checkout-header","theme":"woocommerce/woocommerce","tagName":"header"} /-->
<!-- wp:woocommerce/page-content-wrapper {"page":"checkout"} -->
<!-- wp:group {"tagName":"main","layout":{"type":"constrained"}} -->
<main class="wp-block-group">
	<!-- wp:woocommerce/store-notices /-->
	<!-- wp:post-content {"align":"wide"} /-->
</main>
<!-- /wp:group -->
<!-- /wp:woocommerce/page-content-wrapper -->
```

### 2.7 `product-search-results.html` — blockified

```html
<!-- wp:template-part {"slug":"header"} /-->

<!-- wp:group {"tagName":"main","layout":{"inherit":true,"type":"constrained"}} -->
<main class="wp-block-group">
	<!-- wp:woocommerce/breadcrumbs /-->

	<!-- wp:query-title {"type":"search","showPrefix":false,"align":"wide"} /-->

	<!-- wp:woocommerce/store-notices /-->

	<!-- wp:group {"layout":{"type":"flex","flexWrap":"nowrap","justifyContent":"space-between"}} -->
	<div class="wp-block-group alignwide">
		<!-- wp:woocommerce/product-results-count /-->
		<!-- wp:woocommerce/catalog-sorting /-->
	</div>
	<!-- /wp:group -->
	<!-- wp:woocommerce/product-collection {"queryId":0,"query":{"woocommerceAttributes":[],"woocommerceStockStatus":["instock","outofstock","onbackorder"],"taxQuery":{},"isProductCollectionBlock":true,"perPage":10,"pages":0,"offset":0,"postType":"product","order":"asc","orderBy":"title","author":"","search":"","exclude":[],"sticky":"","inherit":true},"tagName":"div","dimensions":{"widthType":"fill","fixedWidth":""},"displayLayout":{"type":"flex","columns":3,"shrinkColumns":true},"convertedFromProducts":false,"queryContextIncludes":["collection"],"align":"wide"} -->
	<div class="wp-block-woocommerce-product-collection alignwide">
		<!-- wp:woocommerce/product-template -->
		<!-- wp:woocommerce/product-image {"showSaleBadge":false,"imageSizing":"thumbnail"} -->
			<!-- wp:woocommerce/product-sale-badge {"align":"right"} /-->
		<!-- /wp:woocommerce/product-image -->
		<!-- wp:post-title {"textAlign":"center","level":2,"isLink":true,"fontSize":"medium","__woocommerceNamespace":"woocommerce/product-title","style":{"typography":{"lineHeight":"1.4"}}} /-->
		<!-- wp:woocommerce/product-price {"textAlign":"center","fontSize":"small","style":{"spacing":{"margin":{"bottom":"1rem"}}}} /-->
		<!-- wp:woocommerce/product-button {"textAlign":"center","fontSize":"small","style":{"spacing":{"margin":{"bottom":"1rem"}}}} /-->
		<!-- /wp:woocommerce/product-template -->

		<!-- wp:query-pagination {"layout":{"type":"flex","justifyContent":"center"}} -->
		<!-- wp:query-pagination-previous /-->
		<!-- wp:query-pagination-numbers /-->
		<!-- wp:query-pagination-next /-->
		<!-- /wp:query-pagination -->

		<!-- wp:woocommerce/product-collection-no-results {"align":"wide"} -->
		<!-- wp:pattern {"slug":"woocommerce/no-products-found"} /-->
		<!-- wp:pattern {"slug":"woocommerce/product-search-form"} /-->
		<!-- /wp:woocommerce/product-collection-no-results -->
	</div>
	<!-- /wp:woocommerce/product-collection -->
</main>
<!-- /wp:group -->

<!-- wp:template-part {"slug":"footer"} /-->
```

### 2.8 `product-search-results.html` — classic-compatibility set

```html
<!-- wp:template-part {"slug":"header","tagName":"header"} /-->
<!-- wp:group {"tagName":"main","layout":{"inherit":true}} -->
<main class="wp-block-group">
	<!-- wp:woocommerce/legacy-template {"template":"archive-product"} /-->
</main>
<!-- /wp:group -->
<!-- wp:template-part {"slug":"footer","tagName":"footer"} /-->
```

### 2.9 `taxonomy-product_attribute.html` — blockified

Identical structure to `archive-product.html` blockified (§2.1) except the "no results" block:

```html
		<!-- wp:woocommerce/product-collection-no-results -->
		<!-- wp:group {"layout":{"type":"flex","orientation":"vertical","justifyContent":"center","flexWrap":"wrap"}} -->
		<div class="wp-block-group">
			<!-- wp:pattern {"slug":"woocommerce/no-products-found-clear-filters"} /-->
		</div>
		<!-- /wp:group -->
		<!-- /wp:woocommerce/product-collection-no-results -->
```

### 2.10 `taxonomy-product_attribute.html` — classic-compatibility set

```html
<!-- wp:template-part {"slug":"header","tagName":"header"} /-->
<!-- wp:group {"tagName":"main","layout":{"inherit":true}} -->
<main class="wp-block-group"><!-- wp:woocommerce/legacy-template {"template":"taxonomy-product_attribute"} /--></main>
<!-- /wp:group -->
<!-- wp:template-part {"slug":"footer","tagName":"footer"} /-->
```

### 2.11 `order-confirmation.html` (identical in both sets)

```html
<!-- wp:template-part {"slug":"header"} /-->

<!-- wp:group {"tagName":"main","layout":{"inherit":true,"type":"constrained"}} -->
<main class="wp-block-group"><!-- wp:woocommerce/order-confirmation-status {"fontSize":"large"} /-->

	<!-- wp:woocommerce/order-confirmation-summary /-->

	<!-- wp:woocommerce/order-confirmation-totals-wrapper {"align":"wide"} -->
	<!-- wp:pattern {"slug":"woocommerce/order-confirmation-totals-heading"} /-->

	<!-- wp:woocommerce/order-confirmation-totals {"lock":{"remove":true}} /-->
	<!-- /wp:woocommerce/order-confirmation-totals-wrapper -->

	<!-- wp:woocommerce/order-confirmation-downloads-wrapper {"align":"wide"} -->
	<!-- wp:pattern {"slug":"woocommerce/order-confirmation-downloads-heading"} /-->

	<!-- wp:woocommerce/order-confirmation-downloads {"lock":{"remove":true}} /-->
	<!-- /wp:woocommerce/order-confirmation-downloads-wrapper -->

	<!-- wp:columns {"align":"wide","className":"wc-block-order-confirmation-address-wrapper"} -->
	<div class="wp-block-columns alignwide wc-block-order-confirmation-address-wrapper">
		<!-- wp:column -->
		<div class="wp-block-column">
			<!-- wp:woocommerce/order-confirmation-shipping-wrapper {"align":"wide"} -->
			<!-- wp:pattern {"slug":"woocommerce/order-confirmation-shipping-heading"} /-->

			<!-- wp:woocommerce/order-confirmation-shipping-address {"lock":{"remove":true}} /-->
			<!-- /wp:woocommerce/order-confirmation-shipping-wrapper -->
		</div>
		<!-- /wp:column -->

		<!-- wp:column -->
		<div class="wp-block-column">
			<!-- wp:woocommerce/order-confirmation-billing-wrapper {"align":"wide"} -->
			<!-- wp:pattern {"slug":"woocommerce/order-confirmation-billing-heading"} /-->

			<!-- wp:woocommerce/order-confirmation-billing-address {"lock":{"remove":true}} /-->
			<!-- /wp:woocommerce/order-confirmation-billing-wrapper -->
		</div>
		<!-- /wp:column -->
	</div>
	<!-- /wp:columns -->

	<!-- wp:woocommerce/order-confirmation-additional-fields-wrapper {"align":"wide"} -->
	<!-- wp:pattern {"slug":"woocommerce/order-confirmation-additional-fields-heading"} /-->
	<!-- wp:woocommerce/order-confirmation-additional-fields /-->
	<!-- /wp:woocommerce/order-confirmation-additional-fields-wrapper -->

	<!-- wp:woocommerce/order-confirmation-additional-information /-->
</main>
<!-- /wp:group -->

<!-- wp:template-part {"slug":"footer"} /-->
```

### 2.12 `coming-soon.html` (55 bytes, identical in both sets)

```html
<!-- wp:pattern {"slug":"woocommerce/coming-soon"} /-->
```

### 2.13 Template part `parts/checkout-header.html`

```html
<!-- wp:group {"metadata":{"name":"Checkout Header"},"layout":{"type":"constrained"}} -->
<div class="wp-block-group">
	<!-- wp:group {"align":"wide","style":{"spacing":{"padding":{"bottom":"var:preset|spacing|20","top":"var:preset|spacing|20"}}},"layout":{"type":"flex","justifyContent":"space-between"}} -->
		<div class="wp-block-group alignwide" style="padding-top:var(--wp--preset--spacing--20);padding-bottom:var(--wp--preset--spacing--20)">
			<!-- wp:site-title {"level":0} /-->
			<!-- wp:woocommerce/cart-link {"content":""} /-->
		</div>
	<!-- /wp:group -->
</div>
<!-- /wp:group -->
```

### 2.14 Template part `parts/mini-cart.html` (drawer contents)

```html
<!-- wp:woocommerce/mini-cart-contents -->
<div class="wp-block-woocommerce-mini-cart-contents">
	<!-- wp:woocommerce/filled-mini-cart-contents-block -->
	<div class="wp-block-woocommerce-filled-mini-cart-contents-block">
		<!-- wp:woocommerce/mini-cart-title-block -->
		<div class="wp-block-woocommerce-mini-cart-title-block">
			<!-- wp:woocommerce/mini-cart-title-label-block -->
			<div class="wp-block-woocommerce-mini-cart-title-label-block">
			</div>
			<!-- /wp:woocommerce/mini-cart-title-label-block -->

			<!-- wp:woocommerce/mini-cart-title-items-counter-block -->
			<div class="wp-block-woocommerce-mini-cart-title-items-counter-block">
			</div>
			<!-- /wp:woocommerce/mini-cart-title-items-counter-block -->
		</div>
		<!-- /wp:woocommerce/mini-cart-title-block -->
		<!-- wp:woocommerce/mini-cart-items-block -->
		<div class="wp-block-woocommerce-mini-cart-items-block">
			<!-- wp:woocommerce/mini-cart-products-table-block -->
			<div class="wp-block-woocommerce-mini-cart-products-table-block">
			</div>
			<!-- /wp:woocommerce/mini-cart-products-table-block -->
		</div>
		<!-- /wp:woocommerce/mini-cart-items-block -->
		<!-- wp:woocommerce/mini-cart-footer-block -->
		<div class="wp-block-woocommerce-mini-cart-footer-block">
			<!-- wp:woocommerce/mini-cart-cart-button-block -->
			<div class="wp-block-woocommerce-mini-cart-cart-button-block"></div>
			<!-- /wp:woocommerce/mini-cart-cart-button-block -->
			<!-- wp:woocommerce/mini-cart-checkout-button-block -->
			<div class="wp-block-woocommerce-mini-cart-checkout-button-block"></div>
			<!-- /wp:woocommerce/mini-cart-checkout-button-block -->
		</div>
		<!-- /wp:woocommerce/mini-cart-footer-block -->
	</div>
	<!-- /wp:woocommerce/filled-mini-cart-contents-block -->

	<!-- wp:woocommerce/empty-mini-cart-contents-block -->
	<div class="wp-block-woocommerce-empty-mini-cart-contents-block">
		<!-- wp:pattern {"slug":"woocommerce/mini-cart-empty-cart-message"} /-->

		<!-- wp:woocommerce/mini-cart-shopping-button-block -->
		<div class="wp-block-woocommerce-mini-cart-shopping-button-block"></div>
		<!-- /wp:woocommerce/mini-cart-shopping-button-block -->
	</div>
	<!-- /wp:woocommerce/empty-mini-cart-contents-block -->
</div>
<!-- /wp:woocommerce/mini-cart-contents -->
```

### Required vs optional (evidence-based)

| Part | Status | Why |
|---|---|---|
| `woocommerce/page-content-wrapper` with `{"page":"cart"}` / `{"page":"checkout"}` | **Required structure** for a cart/checkout override | Docs: *"WooCommerce's default page-cart.html template uses the woocommerce/page-content-wrapper block…"* and *"Use the same pattern when overriding page-cart.html or page-checkout.html"* — `theming-woo-blocks.md` |
| `core/post-content` inside that wrapper | **Required** | Docs: *"Avoid placing woocommerce/cart or woocommerce/checkout directly in these template files as a replacement for core/post-content. If the template bypasses page content, the page editor can become out of sync … and WooCommerce features that inspect the assigned page content may not detect the Cart or Checkout block correctly."* — `theming-woo-blocks.md`; same warning in `template-hierarchy.md` |
| `woocommerce/store-notices` | **Recommended/standard** (present in all shipped cart/checkout/catalog templates), not proven to be strictly required | It is in every shipped file |
| `core/post-title` in `page-cart.html` | Present in cart, **absent** in checkout by design — optional | Docs: *"The default page-checkout.html … renders page content without a page title"* — `theming-woo-blocks.md` |
| `wp:template-part` header/footer | Optional (you can drop the footer, as `page-checkout.html` itself does) | `page-checkout.html` ships without a footer part |
| The `woocommerce/product-collection` attribute JSON (`query`, `displayLayout`, `queryContextIncludes`, …) | **Required as-is if you copy the markup** — it is the block's serialized attribute state; the `inherit:true` key is what makes it follow the archive/search query | Copied verbatim from source; do not hand-edit |
| `lock":{"remove":true}` on order-confirmation data blocks | Optional (editor UX lock), safe to keep | Verbatim in source |

---

## 3. Do cart/checkout live in the theme, or are they page templates?

**Both, and the mechanism is "page template resolved against the assigned Cart/Checkout page".** Evidence (three independent official sources):

**Source A — `plugins/woocommerce/src/Blocks/Templates/CartTemplate.php` (trunk), verbatim:**

```php
class CartTemplate extends AbstractPageTemplate {
	const SLUG = 'page-cart';
	…
	protected function get_placeholder_page() {
		$page_id = wc_get_page_id( 'cart' );
		return $page_id ? get_post( $page_id ) : null;
	}
	…
	public function page_template_hierarchy( $templates ) {
		if ( $this->is_active_template() ) {
			array_unshift( $templates, self::SLUG );
			array_unshift( $templates, 'cart' );
		}
		return $templates;
	}
}
```

`CheckoutTemplate.php` is identical with `const SLUG = 'page-checkout';` and `wc_get_page_id( 'checkout' )`.

**Source B — `AbstractPageTemplate.php` (trunk), verbatim:**

```php
public function init() {
	add_filter( 'page_template_hierarchy', array( $this, 'page_template_hierarchy' ), 1 );
}
```

So WordPress's **`page_template_hierarchy` filter** (the hierarchy used for *pages*, not for archives/singular CPT queries) is where `page-cart` / `page-checkout` are injected. Conclusion: **the theme file `page-cart.html` is selected for the Cart page that WooCommerce created/assigns** (`wc_get_page_id('cart')`); it is not a standalone endpoint template.

**Source C — official docs (`template-hierarchy.md`, trunk), verbatim table rows:**

| Template | Slug | Notes |
|---|---|---|
| Page: Cart | `page-cart` | Wraps the page a merchant assigns as the Cart page. |
| Page: Checkout | `page-checkout` | Wraps the page a merchant assigns as the Checkout page. |

and:

> "The **Cart** and **Checkout** templates behave differently from the browsing templates. They wrap the content a merchant assigns through the **Pages** screen rather than content WooCommerce queries directly. … In both templates, `core/post-content` renders the Cart or Checkout Block assigned to that page."

> "The **Order Confirmation** template does not wrap an assigned page and has no placeholder page. Its dedicated template renders data from the order-received endpoint…"

Source: `https://raw.githubusercontent.com/woocommerce/woocommerce/trunk/docs/theming/block-theme-development/template-hierarchy.md`

**Practical answer for Bamero:**
- Provide `templates/page-cart.html` and `templates/page-checkout.html` (NOT `cart.html` / `checkout.html`).
- Keep the WooCommerce Cart/Checkout blocks **inside the assigned page's content** (edited in the Pages screen); the template must print them through `core/post-content`.
- The actual cart/checkout **blocks live in the page**, so the theme must not hardcode `woocommerce/cart` or `woocommerce/checkout`.
- `order-confirmation.html` is a real template (endpoint-based), not a page.
- Note: the shipped `page-checkout.html` references the checkout header as `{"slug":"checkout-header","theme":"woocommerce/woocommerce"}` (i.e. WooCommerce's own part). See UNKNOWN §7.3 regarding what happens if you override `parts/checkout-header.html` in the theme.

---

## 4. WooCommerce block names used, and theme.json / add_theme_support requirements

### 4.1 Block names found in the shipped templates (collected verbatim from the markup above)

**WooCommerce (`woocommerce/…`):**
`woocommerce/legacy-template`, `woocommerce/breadcrumbs`, `woocommerce/store-notices`, `woocommerce/product-results-count`, `woocommerce/catalog-sorting`, `woocommerce/product-collection`, `woocommerce/product-template`, `woocommerce/product-collection-no-results`, `woocommerce/product-image`, `woocommerce/product-sale-badge`, `woocommerce/product-price`, `woocommerce/product-button`, `woocommerce/product-image-gallery`, `woocommerce/product-rating`, `woocommerce/add-to-cart-form`, `woocommerce/product-meta`, `woocommerce/product-sku`, `woocommerce/product-details`, `woocommerce/page-content-wrapper`, `woocommerce/order-confirmation-status`, `woocommerce/order-confirmation-summary`, `woocommerce/order-confirmation-totals-wrapper`, `woocommerce/order-confirmation-totals`, `woocommerce/order-confirmation-downloads-wrapper`, `woocommerce/order-confirmation-downloads`, `woocommerce/order-confirmation-shipping-wrapper`, `woocommerce/order-confirmation-shipping-address`, `woocommerce/order-confirmation-billing-wrapper`, `woocommerce/order-confirmation-billing-address`, `woocommerce/order-confirmation-additional-fields-wrapper`, `woocommerce/order-confirmation-additional-fields`, `woocommerce/order-confirmation-additional-information`, `woocommerce/cart-link`, `woocommerce/mini-cart-contents`, `woocommerce/filled-mini-cart-contents-block`, `woocommerce/empty-mini-cart-contents-block`, `woocommerce/mini-cart-title-block`, `woocommerce/mini-cart-title-label-block`, `woocommerce/mini-cart-title-items-counter-block`, `woocommerce/mini-cart-items-block`, `woocommerce/mini-cart-products-table-block`, `woocommerce/mini-cart-footer-block`, `woocommerce/mini-cart-cart-button-block`, `woocommerce/mini-cart-checkout-button-block`, `woocommerce/mini-cart-shopping-button-block`.

**Core (`core/…`) used inside these templates:** `core/template-part`, `core/group`, `core/columns`, `core/column`, `core/query-title`, `core/term-description`, `core/post-title`, `core/post-excerpt`, `core/post-content`, `core/post-terms`, `core/query-pagination`, `core/query-pagination-previous`, `core/query-pagination-numbers`, `core/query-pagination-next`, `core/pattern`, `core/site-title`.

*(Note: `woocommerce/mini-cart` — the button block a theme puts in its header — does **not** appear in the shipped templates above; it is a theme-supplied block, and its drawer content is the `mini-cart` template part. It is registered by WooCommerce, no theme declaration needed.)*

### 4.2 Is a `theme.json` setting or `add_theme_support()` required to render?

**No `add_theme_support()` call is documented as required for any of these blocks.** The only hard gate found in the official sources is:

> "WooCommerce only registers its standard Block templates when `wp_is_block_theme()` returns true."
> — `https://raw.githubusercontent.com/woocommerce/woocommerce/trunk/docs/theming/block-theme-development/template-hierarchy.md`

i.e. **the theme must be a block theme (FSE)** — which Bamero already is.

`theme.json` is used for **styling, not rendering**:

> "WooCommerce blocks rely on [global styles] for their styling. Global styles can be defined by themes via `theme.json` …" — `theming-woo-blocks.md`

> "You can target registered Blocks from `theme.json` under `styles.blocks`." … "confirm the support and the selector used" — `global-styles.md`

Documented per-block support notes (from `global-styles.md`, verbatim points):
- `woocommerce/product-price`, `woocommerce/product-summary` — support typography (and color/spacing per block registration).
- `woocommerce/product-collection` — supports alignment/layout, **does not** register color/typography/spacing supports.
- `woocommerce/store-notices` — **does not** register color or typography supports; theme.json styles only reach the wrapper.
- `woocommerce/product-button` — supports background/text color and ships Fill + Outline style variations.
- Product titles/summaries/categories in these templates are `core/post-title`, `core/post-excerpt`, `core/post-terms` — style them as core blocks (affects non-Woo pages too).

**One documented option that affects which template file is used** (not a theme.json key): `wc_blocks_use_blockified_product_grid_block_as_template` (keeps the classic set when true). — `template-hierarchy.md`.

**Other blockers found (from the same docs):** none. Specifically, no `woocommerce` theme support, no `appearanceTools` requirement, and no WooCommerce-specific `theme.json` setting was found in `theming-woo-blocks.md`, `template-hierarchy.md`, `global-styles.md` or `cart-and-checkout.md`.

---

## 5. Version constraints

Evidence-driven, split into what is **verified** and what is **not**.

### 5.1 Verified by tag probes (raw.githubusercontent.com, exact URLs)

| File path | 8.3.0 | 8.4.0 | 8.5.0 | 8.6.0 | trunk |
|---|---|---|---|---|---|
| `plugins/woocommerce/templates/templates/page-cart.html` | **404** | **404** | **200** | **200** | 200 |
| `plugins/woocommerce-blocks/templates/templates/page-cart.html` | **404** | — | — | — | (dir 404 on trunk) |
| `plugins/woocommerce-blocks/templates/block-templates/page-cart.html` | **404** | **404** | — | **404** | (dir 404 on trunk) |
| `plugins/woocommerce-blocks/` (whole directory) | n/a | **404** | — | — | **404** |

Full directory listing at `8.5.0` (`https://api.github.com/repos/woocommerce/woocommerce/contents/plugins/woocommerce/templates/templates?ref=8.5.0`) shows the complete set already present at 8.5.0:
`archive-product.html`, `blockified/`, `order-confirmation.html`, `page-cart.html`, `page-checkout.html`, `product-search-results.html`, `single-product.html`, `taxonomy-product_attribute.html`, **`taxonomy-product_cat.html`**, **`taxonomy-product_tag.html`**.

→ **The template file set in its current location (`plugins/woocommerce/templates/templates/`) ships from WooCommerce 8.5.0 onward.** Git history for that path starts at commit `6950115000d562f53271f719a7c2070ffce4c4f9` — *"Moved Static Blocks Files"* — **2023-12-09**, which is why 8.4.0 does not have it.

Also note: `taxonomy-product_cat.html` / `taxonomy-product_tag.html` existed at 8.5.0 but are **gone from trunk** — on current versions those two fall back to `archive-product.html` (matching the current docs).

### 5.2 Template **ID** history (from `woocommerce/woocommerce-blocks` git history, official repo)

| Event | Commit / PR | Date | Source |
|---|---|---|---|
| Cart / Checkout / Order-Received FSE templates **added**; "Order Received" **rebranded to "order confirmation"** in the same change (`#9734 rebrand order received to order confirmation`) | PR **#9301** `17e448144d3061f762c6e571ffe4458971b5dd0d` | 2023-06-29 | `https://api.github.com/repos/woocommerce/woocommerce-blocks/commits?path=src/Templates/CartTemplate.php` |
| **Slug renamed** to `page-cart` / `page-checkout` — commit message body: *"Rename checkout template slug"*, *"Prefix cart and checkout templates with 'Page: '"*, *"Support x template naming as well as page-x"* | PR **#10773** `7f0d55d54885f436778f04a6389e92b8785d5c68` | 2023-09-19 | same API, same file |

→ **Honest compatibility statement:** `page-cart`, `page-checkout` and `order-confirmation` exist from the WooCommerce release that shipped WooCommerce Blocks containing PR #10773 (Sept 2023) / PR #9301 (June 2023) respectively; and the files are guaranteed present in the WooCommerce source tree from **WooCommerce 8.5.0** (verified above).

### 5.3 Version notes taken directly from the official docs

- `taxonomy-product_brand`: *"Brands were enabled by default starting in WooCommerce 9.6"*; *"Products by Brand became part of WooCommerce core in 9.4"* — `template-hierarchy.md`.
- Add-to-cart-with-options template parts: *"The Add to Cart and Options Block was introduced in WooCommerce 10.0 and is still in Beta at the time of writing. As such, treat the underlying template parts as subject to change."* — `template-hierarchy.md`.
- `BlockTemplatesController::pre_render_woocommerce_template_part` is `@since 11.4.0` (plugin-shipment of template parts handling) — source: `plugins/woocommerce/src/Blocks/BlockTemplatesController.php` @ trunk.
- Registry `@internal` markers on all `src/Blocks/Templates/*.php` classes → **the PHP classes are internal API; only the HTML file names are the supported override surface** (docs describe overriding by filename only).

---

## 6. URLs that resolved vs 404'd (methodology / negative results)

### Resolved (200) — used as evidence
```
https://api.github.com/repos/woocommerce/woocommerce/contents/plugins/woocommerce/templates?ref=trunk
https://api.github.com/repos/woocommerce/woocommerce/contents/plugins/woocommerce/templates/templates?ref=trunk
https://api.github.com/repos/woocommerce/woocommerce/contents/plugins/woocommerce/templates/templates/blockified?ref=trunk
https://api.github.com/repos/woocommerce/woocommerce/contents/plugins/woocommerce/templates/parts?ref=trunk
https://api.github.com/repos/woocommerce/woocommerce/contents/plugins?ref=trunk
https://api.github.com/repos/woocommerce/woocommerce/contents/plugins?ref=8.4.0
https://api.github.com/repos/woocommerce/woocommerce/contents/plugins/woocommerce/templates/templates?ref=8.5.0
https://api.github.com/repos/woocommerce/woocommerce/contents/docs?ref=trunk
https://api.github.com/repos/woocommerce/woocommerce/contents/docs/theming?ref=trunk
https://api.github.com/repos/woocommerce/woocommerce/contents/docs/theming/block-theme-development?ref=trunk
https://api.github.com/repos/woocommerce/woocommerce/contents/docs/block-development/reference?ref=trunk
https://api.github.com/repos/woocommerce/woocommerce/contents/plugins/woocommerce/src/Blocks?ref=trunk
https://api.github.com/repos/woocommerce/woocommerce/contents/plugins/woocommerce/src/Blocks/Templates?ref=trunk
https://raw.githubusercontent.com/woocommerce/woocommerce/trunk/docs/theming/block-theme-development/template-hierarchy.md
https://raw.githubusercontent.com/woocommerce/woocommerce/trunk/docs/theming/block-theme-development/theming-woo-blocks.md
https://raw.githubusercontent.com/woocommerce/woocommerce/trunk/docs/theming/block-theme-development/cart-and-checkout.md
https://raw.githubusercontent.com/woocommerce/woocommerce/trunk/docs/theming/block-theme-development/global-styles.md
https://raw.githubusercontent.com/woocommerce/woocommerce/trunk/plugins/woocommerce/templates/templates/{archive-product,single-product,page-cart,page-checkout,product-search-results,taxonomy-product_attribute,order-confirmation,coming-soon}.html
https://raw.githubusercontent.com/woocommerce/woocommerce/trunk/plugins/woocommerce/templates/templates/blockified/{archive-product,single-product,page-cart,page-checkout,product-search-results,taxonomy-product_attribute,order-confirmation,coming-soon}.html
https://raw.githubusercontent.com/woocommerce/woocommerce/trunk/plugins/woocommerce/templates/parts/{mini-cart,checkout-header}.html
https://raw.githubusercontent.com/woocommerce/woocommerce/trunk/plugins/woocommerce/src/Blocks/BlockTemplatesController.php
https://raw.githubusercontent.com/woocommerce/woocommerce/trunk/plugins/woocommerce/src/Blocks/Templates/{CartTemplate,CheckoutTemplate,AbstractPageTemplate,ProductCatalogTemplate,OrderConfirmationTemplate}.php
https://raw.githubusercontent.com/woocommerce/woocommerce/8.5.0/plugins/woocommerce/templates/templates/page-cart.html   (200)
https://raw.githubusercontent.com/woocommerce/woocommerce/8.6.0/plugins/woocommerce/templates/templates/page-cart.html   (200)
https://api.github.com/repos/woocommerce/woocommerce/commits?path=plugins/woocommerce/templates/templates/page-cart.html
https://api.github.com/repos/woocommerce/woocommerce-blocks/contents/src/Templates?ref=trunk
https://api.github.com/repos/woocommerce/woocommerce-blocks/contents/templates?ref=trunk
https://api.github.com/repos/woocommerce/woocommerce-blocks/commits?path=src/Templates/CartTemplate.php
```

### 404 / failed (recorded on purpose)
```
https://api.github.com/repos/woocommerce/woocommerce/contents/plugins/woocommerce-blocks/templates?ref=trunk              404
https://api.github.com/repos/woocommerce/woocommerce/contents/plugins/woocommerce-blocks?ref=8.4.0                        404
https://api.github.com/repos/woocommerce/woocommerce/contents/plugins/woocommerce-blocks/templates?ref=8.3.0              404
https://raw.githubusercontent.com/woocommerce/woocommerce/trunk/plugins/woocommerce/templates/templates/cart.html         404
https://raw.githubusercontent.com/woocommerce/woocommerce/trunk/plugins/woocommerce/templates/templates/checkout.html      404
https://raw.githubusercontent.com/woocommerce/woocommerce/trunk/plugins/woocommerce/templates/templates/order-received.html 404
https://raw.githubusercontent.com/woocommerce/woocommerce/8.3.0/plugins/woocommerce/templates/templates/page-cart.html       404
https://raw.githubusercontent.com/woocommerce/woocommerce/8.4.0/plugins/woocommerce/templates/templates/page-cart.html       404
https://raw.githubusercontent.com/woocommerce/woocommerce/8.3.0/plugins/woocommerce-blocks/templates/templates/page-cart.html 404
https://raw.githubusercontent.com/woocommerce/woocommerce/8.3.0/plugins/woocommerce-blocks/templates/block-templates/page-cart.html 404
https://raw.githubusercontent.com/woocommerce/woocommerce/8.6.0/plugins/woocommerce-blocks/templates/block-templates/page-cart.html 404
https://raw.githubusercontent.com/woocommerce/woocommerce/8.4.0/plugins/woocommerce-blocks/templates/page-cart.html        404
https://raw.githubusercontent.com/woocommerce/woocommerce/trunk/docs/block-theme-development/theming-woo-blocks.md         404 (moved to docs/theming/…)
https://api.github.com/search/code?q=repo:woocommerce/woocommerce+page-cart+extension:php                               401 (code search needs auth — not used)
```

---

## 7. UNKNOWN / could not verify from an official source

1. **The exact minimum *WooCommerce* version for each template ID before 8.5.0.** WooCommerce bundled WooCommerce Blocks as a separate build artifact; the monorepo has no `plugins/woocommerce-blocks` directory at tags 8.3.0/8.4.0, so I could **not** map PR #9301 (2023-06-29) and PR #10773 (2023-09-19) to a specific WooCommerce release number from an official source. **Do not state a version below 8.5.0.** Safest honest claim: *"template file names verified against WooCommerce 8.5.0 – trunk; the underlying block templates ship with WooCommerce Blocks from late 2023."*
2. **Whether any `add_theme_support()` is required.** I found **no** official document that requires one for these templates/blocks, and the docs only gate on `wp_is_block_theme()`. I could not run a repo-wide grep (GitHub code search returned 401), so this is *"not found in official docs"* rather than *"proven non-existent"*.
3. **Behaviour of `page-checkout.html`'s `{"slug":"checkout-header","theme":"woocommerce/woocommerce"}` when a theme ships its own `parts/checkout-header.html`.** The `BlockTemplatesController` intercepts only `theme === 'woocommerce/woocommerce'` template parts (verified in source), and core normally resolves template parts from the active theme — but I found **no official doc** stating the precedence when both exist. Test on the site before relying on a theme override of `checkout-header`.
4. **Whether `taxonomy-product_attribute.html` must be shipped for the attribute archive to work.** Docs say: Product Catalog is the default fallback *"until a theme or merchant customizes the attribute template"*, i.e. shipping `taxonomy-product_attribute.html` switches attribute archives onto its own template. I verified the rule text but not the runtime behaviour.
5. **`woocommerce/mini-cart` block placement requirements** (header insertion) — not covered by any document I read; only the `mini-cart` **template part** is documented.
6. **Rendered output on a live store** — nothing in this report has been executed against a running WooCommerce install; all evidence is source/doc reading. Per the project change gate, actual Input/Action/Expected/Actual/Evidence testing is still required before declaring the templates working.

---

## 8. Minimal recommended file set for Bamero

> Note (2026-12-28): ADR-003 was amended to a single `bamero` block theme with
> no child theme. The tree below preserves the original research recommendation
> for provenance; the shipped templates now live under `wp-content/themes/bamero/`.

```
wp-content/themes/bamero-child/
├── templates/
│   ├── single-product.html          (from blockified/)
│   ├── archive-product.html         (from blockified/)
│   ├── taxonomy-product_attribute.html (from blockified/)  [optional; archive-product.html alone covers all taxonomies]
│   ├── product-search-results.html   (from blockified/)
│   ├── page-cart.html
│   ├── page-checkout.html
│   ├── order-confirmation.html
│   └── coming-soon.html             [only if using Coming Soon feature]
└── parts/
    ├── checkout-header.html         [only if you need a custom checkout header — see UNKNOWN 3]
    └── mini-cart.html               [only if you need a custom mini-cart drawer]
```

Copying a file verbatim from `plugins/woocommerce/templates/templates/blockified/` and customising afterwards is the only approach fully backed by the sources above.
