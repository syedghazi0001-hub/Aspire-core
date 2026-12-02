# Changelog

## 0.10.6 — 2026-11-15

- Added CEO Message settings in Aspire Core for an owner-provided name, role, message, and portrait attachment; the theme's Elementor CEO panel reads these as defaults.
- Added an Elementor Global Header/Footer saved-section selector. The selected Elementor Free sections can replace the built-in theme header/footer site-wide; the built-in parts remain fallback.
- Added repeatable Custom Branch Details label/value rows. CSV fields omitted or left blank now preserve existing Branch and content metadata. Rate List blank price cells now leave stored prices unchanged.
- Added `IMPORTER-FORMATS.md` with all current CSV schemas and non-destructive partial-field rules.
- PHP lint and WordPress runtime were unavailable in the build environment.

## 0.10.5 — 2026-11-15

- Added an order-admin module with a product-category column and a category selector for legacy and HPOS WooCommerce order screens. Newly processed orders store category ID/name snapshots for reliable filtering.
- Added an Aspire intake order-created integration hook so custom bookings can store the same category summary.
- Lint and smoke tests added for the new module.

## 0.10.4 — 2026-11-15

- Replaced the blanket `_aspire_home_sampling = yes` save with an explicit per-product approval control. New and unreviewed products default to Lab Visit-only; legacy `yes` values without `_aspire_home_sampling_reviewed = yes` are not considered eligible. Added a read helper for downstream use; no checkout flow or mass backfill is included.
- Added optional `Image URL` to the Instrument CSV importer while keeping its original three required headers valid. Instrument CPTs now support Featured Images and use the existing bounded, validated media sideload queue.
- Bounded content sorting to 5,001 records, so the 5,000-record UI limit is detected without an unbounded query; partial lists are refused for display and save.
- Added cleanup for the new home-sampling review marker on explicit uninstall.
- Updated the readme and release metadata to 0.10.4. PHP lint and WordPress/WooCommerce runtime tests were not available in the build environment.

## 0.10.3 — 2026-11-15

- Fixed WooCommerce HPOS Add Order fatal errors by safely ignoring non-`WP_Post` objects passed to the global Aspire content meta-box registration hook. Aspire content editors still register their meta boxes as before.

## 0.10.2 — 2026-11-15

- Replaced the Rate List filter and price-edit forms with a Vanilla JS Fetch API interface: product-name/SKU search is debounced by 500 ms, category selection filters immediately, and AJAX replaces table rows/pagination without reloading the page. The CSV uploader also queues imports over Fetch and keeps resumable batch status current without a page reload.
- Added **Increase/Decrease** percentage direction. **Apply to Filtered** validates the SKU/product pairs currently displayed in the table; **Apply to All** updates all simple products in paginated AJAX batches. Both directions adjust nonblank Regular and Sale Prices in the same direction; successful price changes clear WooCommerce product transients and display an in-page notice.
- Added no-reload AJAX search panels to the Branch, Staff, Instrument, License, Client, and Review admin lists, searching titles, content, and the matching Aspire metadata fields with paginated custom results.
- All plugin AJAX endpoints verify a nonce with `check_ajax_referer` and require `manage_options`; the JavaScript interactions use Vanilla JS and Fetch without a jQuery dependency. Retained Aspire content sorting with native drag/drop and arrow-key reordering.
- Updated the plugin/readme version to 0.10.2.

## 0.10.1 — 2026-11-15

- Replaced the Rate List read-only AJAX lookup and latest-100 editor with `product_cat` and Product Name/SKU filters, a CRUD-editable simple-product price table, and 50-products-per-page pagination.
- Added a nonce-protected **Apply to Filtered** percentage action. It requires a category or search filter, increases regular prices and reduces existing sale prices by the entered percentage, processes all matching pages, checks per-product edit permissions, and clears WooCommerce product transients after saves. **Save All Changes** is scoped to the current filtered page and uses WooCommerce CRUD APIs.
- Extended the standard WordPress admin list search for `aspire_branch`, `aspire_staff`, `aspire_instrument`, `aspire_license`, `aspire_client`, and `aspire_review` to also search Aspire-managed metadata.
- Updated the plugin/readme version to 0.10.1.

## 0.10.0 — 2026-11-15

- Added a private, resumable 50-row WordPress Cron batch queue for every CSV importer: Branches, Staff, Clients, Reviews, Instruments, Rate List, Full Products, and Bulk Rate. The queue preflights row limits, preserves source row numbers, skips duplicate SKU rows consistently in SKU-based importers, limits each batch to three processing attempts, records per-user progress, stores chunks outside the site root and enforces 0700/0600 permissions on POSIX systems, and cleans up completed/expired jobs.
- Added read-only dry-run previews to all CSV importers. Preview batches validate rows and report expected creates/updates and errors without changing imported posts, products, prices, categories, or images.
- Added **Aspire Core > Reorder Content** with drag-and-drop ordering for `aspire_staff`, `aspire_client`, `aspire_review`, and `aspire_instrument`; validated complete lists save to `menu_order`, and front-end queries containing these post types use ascending `menu_order`.
- Added a nonce- and capability-protected, debounced AJAX product name/SKU search to **Products > Import Rate List**, with safe text-only result rendering.
- Extended **Import Full Products** with optional Sample Type, Fasting Required, Fasting Hours, Report Time Value, and Report Time Unit columns mapped to the existing Aspire WooCommerce metadata. Blank or omitted optional values preserve existing metadata.
- Updated the plugin/readme version to 0.10.0.

## 0.9.0 — 2026-11-15

- Added a nonce- and `edit_products`-protected manual price editor below the CSV upload on **Products > Import Rate List**, showing up to the 100 newest simple products.
- Manual Regular and Sale Price fields save through WooCommerce product CRUD APIs. A blank Sale Price clears the existing sale price; a blank Regular Price preserves the current regular price. Successful saves show a notice, and per-product validation/permission failures are reported.
- Retained the existing Rate List CSV workflow and updated the plugin/readme version to 0.9.0.

## 0.8.0 — 2026-11-15

- Added **Products > Import Full Products**, a separate nonce- and `edit_products`-protected CSV importer for six-column SKU/name/regular-price/sale-price/categories/image data.
- Existing simple products are updated by WooCommerce SKU lookup; missing SKUs create new simple products through WooCommerce CRUD APIs. Existing non-simple product types are reported and left unchanged; blank values preserve existing prices and categories.
- Added sanitized comma-separated `product_cat` assignment with case-insensitive duplicate removal; missing category names are created automatically by WordPress term assignment.
- Added bounded background image sideloading for products that have no Featured Image, plus queue/lock cleanup on uninstall. The existing Rate List and Branch importers were left unchanged.
- Updated documentation and bumped Aspire Core to 0.8.0.

## 0.7.0 — 2026-11-15

- Changed the Branch CSV importer to upsert by Branch Name/title, updating existing branch metadata instead of duplicating records; matched Branch post status/content is retained, the original six-column CSV still works, and omitted optional Phone/Timings values are preserved. Malformed row widths are rejected and uploaded files are cleaned up on every processing path.
- Added separate `edit_posts`-protected CSV upsert pages in the Aspire Core admin menu for Staff & Doctors, Happy Clients, Reviews, and Instruments, with per-record edit checks and exact validated column sets. License records remain Admin-managed without a CSV importer, per scope confirmation.
- Added bounded background Featured Image imports for Staff, Clients, and Reviews using `media_sideload_image()`; new successful images replace the Featured Image association while previous attachments remain in the Media Library. Queue cleanup is value-conditional so a newer image URL queued during a download is retained.
- Added **Products > Import Rate List** with SKU-based updates to existing WooCommerce product/variation Regular and Sale Prices through WooCommerce CRUD APIs; no products are created.
- Kept the separate WooCommerce Bulk Rate Update screen and its existing two-column Regular Price CSV importer unchanged.
- Updated documentation, importer schedules, uninstall cleanup, and the plugin version to 0.7.0.

## 0.6.0 — 2026-11-15

- Added five admin-only, non-public content post types for Staff & Doctors, Licenses & Accreditations, Instruments, Happy Clients, and Reviews, grouped under one Aspire Core admin menu.
- Added post-specific, nonce/capability-protected meta boxes with sanitized text, textarea, status, and rating fields; enabled the standard Featured Image editor for image-bearing Aspire records without removing existing theme thumbnail support.
- Added a lightweight, admin-only JavaScript repeater for license/accreditation label-value variables; validated values are stored as a WordPress-serialized array with a 50-row limit.
- Added the Website Popup Image option and Media Library chooser to the existing manage_options-restricted Aspire Settings page.
- Added a paginated WooCommerce Bulk Rate Update screen for manual regular-price edits and a bounded, nonce-protected SKU/price CSV updater using WooCommerce CRUD APIs.
- Added Branch Phone and Timings meta fields using `_aspire_branch_phone` and `_aspire_branch_timings`; Branch CSV import accepts these as optional columns while preserving compatibility with the original six-column files.
- Retained existing Branches, WooCommerce lab-test fields, importer image-sideloading behavior, and the optional Elementor widgets.

## 0.5.0 — 2026-11-15

- Added an optional Elementor integration with a single “Aspire UI” widget category and three editable widgets: Header, Hero, and Footer.
- Added a responsive three-bar header with five social icons, editable logo/phone/report link/navigation repeater, search/cart controls, glow and 3D hover effects, and reduced-motion support.
- Added an editable diagnostic hero with a red “4 Decades” highlight, two CTA controls, bundled laboratory background image, configurable service strip, fade-up animation, and responsive layout.
- Added an editable four-column footer with About, Quick Links, Services, Contact, and a copyright bar.
- Kept the existing branch records, WooCommerce fields, secure branch importer, and image processing behavior; Elementor remains optional.

## 0.4.0 — 2026-11-15

- Refocused Aspire Core as a lean, backend-only Phase 1 package; removed Elementor widgets, the navigation shortcode, and front-end assets from that release.
- Standardized branch metadata on `_aspire_city`, `_aspire_address`, `_aspire_maps_link`, and `_aspire_status`, while retaining read fallback for older `_aspire_branch_*` data.
- Added the WooCommerce metadata keys `_aspire_fasting_req` and `_aspire_report_time_val`; report units are limited to Hours and Days.
- Kept the secure branch meta box, Global Default Branch Image settings, and `aspire_get_branch_image()` fallback order.
- Changed the branch CSV contract to the exact six columns `Branch Name`, `City`, `Address`, `Maps Link`, `Status`, and `Image URL`; added a 150-data-row limit and all-or-nothing rejection above the limit.
- Preserved one-at-a-time, bounded `media_sideload_image()` processing so image downloads do not run during the CSV upload request.
- Declared WooCommerce HPOS compatibility and retained `_aspire_home_sampling = yes` as a server-set product meta value.

## 0.3.0 — 2026-11-15

- Previous release included Elementor widgets and front-end presentation features; these are not included in the 0.4.0 backend-only package.

## 0.2.4 — 2026-11-15

- Added Aspire Settings with a Media Library image selector and the featured-image → global image → bundled placeholder fallback.
- Added queued branch CSV image sideloading.

## 0.10.7
- Added an optional PDF attachment field to License & Accreditation Details. Admins can select/upload a PDF through the Media Library; only PDF attachments are saved.

## 0.10.7
- Added an optional PDF attachment field to License & Accreditation Details. Admins can select/upload a PDF through the Media Library; only PDF attachments are saved.
