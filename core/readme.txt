=== Aspire Core ===
Contributors: aspirelahorelab
Tags: branches, custom-post-type, woocommerce, elementor, laboratory, import
Requires at least: 6.0
Requires PHP: 8.2
Stable tag: 0.10.6
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Aspire Lahore Lab backend modules for branches, staff, licensing, instruments, clients, reviews, secure CSV upserts, WooCommerce lab-test fields, product-rate imports, and full simple-product imports.

== Description ==

Aspire Core provides administrator-managed Branches and Aspire content records, secure CSV upserts, resumable 50-row CSV batches with read-only dry-run previews, a drag-and-drop sorter for four Aspire content types, no-reload AJAX search on six Aspire content lists, repeatable custom Branch Details rows, CEO message/portrait settings, and Elementor saved-section selectors for the global Header and Footer. The WooCommerce Rate List page uses Vanilla JS Fetch for category/name/SKU filtering, editable simple-product prices, directional percentage updates, and CSV queue uploads/status. Aspire Core also includes the existing CSV importers, full simple-product importer, Bulk Rate Update screen, WooCommerce lab-test metadata, popup image setting, and optional Elementor widgets.

Version 0.10.5 adds a product-category column and category filter to the WooCommerce Orders list for legacy and HPOS. The filter reads actual order line items, so it can filter older orders too. This remains a focused Orders-list enhancement, not a full custom order-management desk. Aspire Lab Theme 0.9.2 owns the booking form, WooCommerce order creation and WhatsApp handoff; Core stores and filters the product-category summary for those orders. This plugin does not implement a Checkout Block/Store API booking flow, payment lifecycle, or WhatsApp drafting.

The Staff, License, Instrument, Client, and Review post types are admin-only and do not create public archives, REST routes, or visitor-facing templates. Staff, Clients, Reviews, and Instruments each have a separate CSV import page in the Aspire Core admin menu. Licenses & Accreditations remain managed through their WordPress editor and are not included in the CSV importer set for this release.

== Features ==

* **Branches custom post type** — `aspire_branch` is public, archived, and REST-enabled, with Title, Editor, Featured Image, and REST custom-field support.
* **Branch Details** — fields stored as `_aspire_city`, `_aspire_address`, `_aspire_maps_link`, `_aspire_status`, `_aspire_branch_phone`, and `_aspire_branch_timings`. Editor saves verify a nonce and `edit_post` capability, skip autosaves/revisions, and sanitize input. Maps links are restricted to HTTP/HTTPS. Existing canonical/legacy branch metadata behavior is retained.
* **Aspire Content admin post types** — five non-public content types are grouped under the Aspire Core admin menu. They use WordPress `edit_posts`/`edit_post` capabilities and do not expose public-facing routes:
  * **Staff & Doctors** (`aspire_staff`) — Designation (`_aspire_staff_designation`), Specialization (`_aspire_staff_specialization`), Description (`_aspire_staff_description`), and WordPress Featured Image.
  * **Licenses & Accreditations** (`aspire_license`) — Active/Inactive Status (`_aspire_license_status`), Description (`_aspire_license_description`), Featured Image, and a label/value Variables repeater (`_aspire_license_variables`). Variables are sanitized text pairs stored as a WordPress-serialized array; up to 50 pairs are accepted. There is no License CSV importer in this release.
  * **Instruments** (`aspire_instrument`) — Highlighted Name (`_aspire_instrument_highlighted_name`), Sub-heading (`_aspire_instrument_subheading`), Description (`_aspire_instrument_description`), and Featured Image. The Instrument CSV accepts the original three required columns plus an optional `Image URL` column.
  * **Happy Clients** (`aspire_client`) — Client Name (`_aspire_client_name`) and Featured Image used as the logo.
  * **Reviews** (`aspire_review`) — Reviewer Name (`_aspire_review_reviewer_name`), Review Text (`_aspire_review_text`), Rating (`_aspire_review_rating`, integer 1–5), and Featured Image.

  Text fields are sanitized with `sanitize_text_field`; content textareas are sanitized with `wp_kses_post`. Saves use post-specific nonces and `edit_post` capability checks. Standard Featured Image controls are enabled for image-bearing Aspire post types while preserving existing theme-wide thumbnail support. The License repeater JavaScript is lightweight, admin-only, and uses no JavaScript library.
* **Branch CSV upsert** — **Branches > Import Branches** accepts a `.csv` upload protected by a nonce and `manage_options`. The full requested column set is `Branch Name`, `City`, `Address`, `Maps Link`, `Phone`, `Timings`, `Status`, and `Image URL`; Phone and Timings are optional so the original six-column format remains valid. Columns may be reordered and are matched case-insensitively. Records are matched by Branch Name/title: matches are updated, otherwise a published branch is created. For an update using a legacy six-column file, existing Phone/Timings metadata is preserved. A blank Image URL leaves the current Featured Image unchanged. Status accepts Active or Inactive and defaults to Active when blank. Files are capped at 150 non-empty rows and 10 MiB.
* **Staff CSV upsert** — **Aspire Core > Import Staff CSV** accepts exactly `Name`, `Designation`, `Specialization`, `Description`, and `Image URL`. Name is matched against the post title; matching posts are updated and unmatched names create new records. New records are published only for users with `publish_posts`; otherwise they are saved as drafts.
* **Clients CSV upsert** — **Aspire Core > Import Clients CSV** accepts exactly `Client Name` and `Image URL`. It matches the title first and `_aspire_client_name` as a fallback, then updates the name and logo or creates the record.
* **Reviews CSV upsert** — **Aspire Core > Import Reviews CSV** accepts exactly `Reviewer Name`, `Review Text`, `Rating`, and `Image URL`. It matches the title first and `_aspire_review_reviewer_name` as a fallback. Rating must be a whole number from 1 to 5.
* **Instruments CSV upsert** — **Aspire Core > Import Instruments CSV** requires `Instrument Name`, `Sub-heading`, and `Description`; it also accepts an optional `Image URL` column. It matches by title and stores Instrument Name as both the post title and `_aspire_instrument_highlighted_name`. A successful queued download becomes the Featured Image; a blank or omitted URL leaves the current image unchanged.
* **Content importer protections** — the four non-Branch CPT importers require `edit_posts`, verify action-specific nonces, use `wp_insert_post`/`wp_update_post`, and check `edit_post` before changing a matched record. CSVs are UTF-8, capped at 10 MiB and 150 non-empty rows; the full row count is checked before any writes. Unknown/duplicate headers and malformed rows are rejected. `Image URL` is optional for Instruments and required by the existing Staff, Client, and Review CSV contracts. Blank or omitted image URLs preserve current thumbnails.
* **Resumable CSV batches and dry runs** — all CSV importers (Branches, Staff, Clients, Reviews, Instruments, Rate List, Full Products, and Bulk Rate) validate and split uploads into private batches of up to 50 data rows, then process them through WordPress Cron. Progress is scoped to the submitting user; missed events are rescheduled, and each failed batch is limited to three attempts. Choose **Dry-run preview only** on any importer to validate rows and estimate creates/updates without changing imported posts, products, prices, metadata, categories, or images. The queue still stores job/progress metadata and private temporary files. Refresh the importer page to check progress; configure a server cron to call WordPress Cron on low-traffic sites. SKU-based importers report and skip all duplicate SKU rows.
* **Reorder Aspire Content** — **Aspire Core > Reorder Content** provides a `manage_options`-protected drag-and-drop (or keyboard arrow-key) order for Staff (`aspire_staff`), Clients (`aspire_client`), Reviews (`aspire_review`), and Instruments (`aspire_instrument`). Save Order stores `menu_order`; front-end WordPress queries containing those post types use ascending menu order. The reorder interaction and request use Vanilla JS and Fetch, without a jQuery dependency. The screen supports at most 5,000 records and fetches only 5,001 to detect overflow; it refuses to show or save a partial list above that cap.
* **Featured-image sideloading** — Branch, Staff, Client, Review, and Instrument image URLs are validated and queued for one-at-a-time WordPress Cron jobs using `media_sideload_image()`. On success, the new attachment is set as the record's Featured Image, replacing the old thumbnail association. Existing media attachments are not deleted because they may be shared. Downloads are limited to an 8-second HTTP timeout and 15 MiB response size; the upload request does not wait for image downloads. For reliable background processing on low-traffic sites, configure a server cron to call WordPress Cron.
* **Aspire Settings** — **Branches > Aspire Settings** is restricted to `manage_options`. It retains the Global Default Branch Image setting and adds **Website Popup Image**. Both use the Media Library image chooser and accept validated HTTP/HTTPS image URLs. The popup option is stored as `aspire_core_popup_image_url`.
* **WooCommerce Lab Test Details** — adds a product-data tab with:
  * Sample Type — `_aspire_sample_type`
  * Fasting Required (Yes/No) — `_aspire_fasting_req`
  * Fasting Hours — `_aspire_fasting_hours`
  * Report Time Value — `_aspire_report_time_val`
  * Report Time Unit (Hours/Days) — `_aspire_report_time_unit`
  * Home Sampling Eligibility — the per-product selection is stored in `_aspire_home_sampling` and defaults to Lab Visit-only (`no`). `_aspire_home_sampling_reviewed` records an explicit save of the admin control. `Aspire_WC_Fields::is_home_sampling_eligible()` returns true only when both values are `yes`; legacy `yes` values without the review marker are not treated as approved. No product-wide backfill is run.

  Product metadata is read and written through WooCommerce CRUD APIs. The plugin declares HPOS (`custom_order_tables`) compatibility. This eligibility control does not itself create a Checkout Block flow. WooCommerce is needed for product fields, pricing importers, and the Full Product importer; Branches and admin content features work independently.
* **Bulk Rate Update** — **WooCommerce > Bulk Rate Update** requires `edit_products` and verifies nonces. The manual table includes products and variations, showing Product Name, SKU, and editable Regular Price with pagination (50 records per page). Blank manual inputs are left unchanged; prices are saved through WooCommerce CRUD APIs. Variable/grouped parent prices are managed on their child products/variations.
* **Import Rate List** — **Products > Import Rate List** accepts exactly `SKU`, `Regular Price`, and `Sale Price` in any order. SKU lookups use WooCommerce APIs; only existing, individually editable products/variations are updated by CSV, and no products are created. Blank Regular Price and Sale Price cells are treated as not supplied and leave existing prices unchanged; a row with both blank prices is a no-op. The manual editor filters simple products by `product_cat` and Product Name/SKU, shows 50 results per page, and provides editable Product Name, SKU, Regular Price, and Sale Price rows. Vanilla JS `fetch()` updates the table body without a reload; Product Name/SKU search is debounced by 500 ms and category filtering runs immediately. **Save All Changes** verifies AJAX nonce/capability, saves through WooCommerce CRUD APIs, clears product transients, and is limited to products on the current page. A blank manual Regular Price is left unchanged; a blank manual Sale Price clears it. For percentage updates, select **Increase** or **Decrease**; the same direction is applied to each nonblank Regular and Sale Price. **Apply to Filtered** updates only the product SKUs in the current table page. **Apply to All** ignores the filters and processes every simple product in AJAX batches. Both controls accept 0.01% to 100%, save through WooCommerce CRUD APIs, clear product transients, and show a success/failure notice. The CSV upload and its resumable/dry-run batch status are also handled over Fetch without a page reload. Duplicate SKUs, unknown SKUs, invalid prices, inaccessible products, and variable/grouped parent SKUs in CSV uploads are reported without applying those rows. CSV files are capped at 10 MiB and 1,000 non-empty data rows.
* **Aspire admin list search** — Branches (`aspire_branch`), Staff (`aspire_staff`), Instruments (`aspire_instrument`), Licenses (`aspire_license`), Clients (`aspire_client`), and Reviews (`aspire_review`) each have a paginated AJAX search panel that searches titles, content, and the corresponding Aspire-managed meta fields without reloading the page. The native WordPress list search remains available as a fallback.
* **Import Full Products** — **Products > Import Full Products** is a separate, `edit_products`-protected importer with a nonce-protected CSV form. It accepts six required columns—`SKU`, `Name`, `Regular Price`, `Sale Price`, `Categories`, and `Image URL`—and may also include `Sample Type`, `Fasting Required`, `Fasting Hours`, `Report Time Value`, and `Report Time Unit` (any column order; case-insensitive labels). The optional columns map to the existing `_aspire_sample_type`, `_aspire_fasting_req`, `_aspire_fasting_hours`, `_aspire_report_time_val`, and `_aspire_report_time_unit` WooCommerce metadata. Fasting Required accepts `yes` or `no`; numeric fields are whole non-negative numbers; Report Time Unit accepts `hours` or `days`. Blank or omitted optional values preserve existing metadata. Existing simple products are matched by `wc_get_product_id_by_sku()` and updated; missing SKUs create new simple products through WooCommerce CRUD APIs. All existing non-simple product types, including variable, grouped, external, and variation products, are reported as unsupported matches and are never duplicated. Existing product rows require `edit_post` permission; new products are published only when the user has `publish_products`, otherwise they are drafts.
* **Full product categories** — a non-empty `Categories` cell is split on commas, sanitized, and deduplicated case-insensitively. Each value is treated as an independent product-category name (not a parent/child path). `wp_set_object_terms()` assigns the resulting names to `product_cat`; WordPress reuses matching terms and creates names that do not yet exist, such as **Health Cards** or **Health Packages**. A blank Categories cell preserves categories on an existing product; for a new product it leaves category assignment unchanged. When Categories is supplied, it replaces that product's current category set.
* **Full product blanks and images** — for existing products, blank Regular Price/Sale Price cells preserve the stored price; for newly created products, blank price cells remain unset. An Image URL is queued only when the product is missing a Featured Image, so an import will not replace an existing image. Images are downloaded one at a time through `media_sideload_image()` in bounded WordPress Cron jobs and then saved through WooCommerce's product image API. The importer reports `X products updated, Y products created`, row-level errors, and queued image counts. CSVs are capped at 150 non-empty rows and 10 MiB.
* **Full product CSV example** — quote the Categories cell because it contains commas: `ABC-100,Vitamin Panel,2500.00,2200.00,"Health Packages, Premium",https://example.com/vitamin-panel.jpg`.
* **Existing Bulk Rate Update CSV** — the separate **WooCommerce > Bulk Rate Update** screen continues to accept its original two-column `SKU`, `Regular Price` CSV format as well as manual regular-price updates.
* **Optional Aspire UI Elementor widgets** — the previous release's Header, Hero, and Footer widgets remain available in one Aspire UI category when Elementor is active. Their existing front-end files are unchanged by these importer modules.

== Installation ==

1. Upload the `aspire-core` folder to `/wp-content/plugins/` or install the ZIP through Plugins > Add New > Upload Plugin.
2. Activate **Aspire Core**.
3. Manage Branches and the Global Default Branch Image/Website Popup Image under **Branches**; import branches from **Branches > Import Branches**.
4. Manage Staff, Licenses, Instruments, Clients, and Reviews under **Aspire Core**. The four importer pages appear as separate **Import ... CSV** entries, and **Reorder Content** provides ordering for Staff, Clients, Reviews, and Instruments.
5. If WooCommerce is active, find **Import Rate List** and **Import Full Products** under **Products**. Import Rate List includes its AJAX CSV uploader, category/name/SKU filters, a 50-per-page editable simple-product table, and directional percentage actions for the current table or all simple products. The separate manual/Regular Price CSV updater remains under **WooCommerce > Bulk Rate Update**.
6. Use **Dry-run preview only** on any CSV importer to validate and count rows without changing imported records; ordinary uploads run in resumable batches. Refresh the importer screen to see progress.
7. If Elementor is active, the existing **Aspire Header**, **Aspire Hero**, and **Aspire Footer** widgets remain under the **Aspire UI** category. Create a **Saved Section** in Elementor and add the matching Aspire Header or Aspire Footer widget. Then open **Aspire Core > Elementor Header**, select the saved section separately in **Header template** or **Footer template**, and save. Leave either selector on its built-in option to keep that theme part.
8. Set the owner-approved CEO message, name/role and portrait in **Aspire Core > CEO Message**. The Aspire Lab Theme's CEO Editorial widget reads these as defaults; an Elementor widget value can override them.
9. Add custom per-branch Label/Value rows in the Branch editor's **Custom Branch Details** meta box. These rows are site data, not automatic schema: CSVs that do not contain supported custom-field columns leave them untouched.

== Branch CSV format ==

The full eight-column format, in the requested order, is:

`Branch Name,City,Address,Maps Link,Phone,Timings,Status,Image URL`

Phone and Timings may be omitted for compatibility with the original six-column format:

`Branch Name,City,Address,Maps Link,Status,Image URL`

The six legacy columns are required; Phone and Timings are optional and may appear in any order. Example:

`Branch Name,City,Address,Maps Link,Phone,Timings,Status,Image URL`

`Central Lab,Lahore,12 Main Road,https://maps.google.com/...,+92-3XX-XXXXXXX,Mon-Sat 8am-8pm,Active,https://example.com/branch.jpg`

Use UTF-8. Enclose values containing commas or line breaks in standard CSV quotes. Blank `Image URL` preserves any existing Featured Image (or leaves new records without one). Only Active and Inactive status values are accepted; blank status becomes Active. Re-importing a Branch Name updates the matching branch instead of creating a duplicate.

== Staff, Client, Review, and Instrument CSV formats ==

The importer labels below are case-insensitive and may be reordered. Each importer matches a record by the specified name/title, updates matches, and inserts only when no match exists. For image columns, a blank or omitted Image URL retains an existing Featured Image.

* Staff: `Name,Designation,Specialization,Description,Image URL`
* Clients: `Client Name,Image URL`
* Reviews: `Reviewer Name,Review Text,Rating,Image URL` — Rating is an integer from 1 to 5.
* Instruments (required): `Instrument Name,Sub-heading,Description`; optional: `Image URL` — Instrument Name becomes the post title and highlighted name.

License records are edited in WordPress Admin and have no CSV importer in this release.

== WooCommerce Rate List CSV format ==

The **Products > Import Rate List** importer requires exactly these three columns (in any order):

`SKU,Regular Price,Sale Price`

Example:

`LAB-001,1250.00,1100.00`

Regular Price must be a non-negative decimal using a period as the decimal separator. Sale Price may be blank to clear the existing sale price. Only products/variations already found by SKU are updated; this importer never creates products. Variable/grouped parent products should be priced on child products or variations.

The separate **WooCommerce > Bulk Rate Update** CSV still uses exactly these two columns:

`SKU,Regular Price`

== WooCommerce Full Product CSV format ==

**Products > Import Full Products** requires six headers and accepts the five optional Aspire metadata headers below (all labels are case-insensitive and may appear in any order):

`SKU,Name,Regular Price,Sale Price,Categories,Image URL`

Optional headers: `Sample Type,Fasting Required,Fasting Hours,Report Time Value,Report Time Unit`

Example with all optional columns:

`SKU,Name,Regular Price,Sale Price,Categories,Image URL,Sample Type,Fasting Required,Fasting Hours,Report Time Value,Report Time Unit`

`ABC-100,Vitamin Panel,2500.00,2200.00,"Health Packages, Premium",https://example.com/vitamin-panel.jpg,Blood,yes,8,2,days`

SKU and Name are required. Prices must be non-negative decimals using a period as the decimal separator. Blank Regular Price or Sale Price preserves that price for an existing product; blank prices remain unset for a new product. A blank Categories value preserves an existing product's current categories. A non-empty Categories value is a comma-separated list of independent names; quote the full CSV cell when it contains commas. Each category name is sanitized and deduplicated, then assigned with `wp_set_object_terms()` to `product_cat`. Existing names are reused and missing terms are created automatically, including names such as `Health Cards` and `Health Packages`. Supplying categories replaces the product's existing category set.

The optional columns map to `_aspire_sample_type`, `_aspire_fasting_req`, `_aspire_fasting_hours`, `_aspire_report_time_val`, and `_aspire_report_time_unit`. Fasting Required accepts `yes`/`no`; Fasting Hours and Report Time Value must be whole, non-negative numbers; Report Time Unit accepts `hours`/`days`. A blank cell or omitted optional column preserves existing metadata.

Existing simple products are updated by SKU. If the SKU is not found, a simple product is created. Existing non-simple matches (including variable, grouped, external, or variation products) are reported as unsupported and are not modified or duplicated. If Image URL is provided, the image is queued only when the product has no Featured Image; existing images are retained. The bounded background worker downloads with `media_sideload_image()` and saves the image to the WooCommerce product. Image processing and CSV batches depend on WordPress Cron; configure a server cron for reliable processing on low-traffic sites. The importer is capped at 150 non-empty rows and 10 MiB.

== Object-oriented structure ==

* `aspire-core.php` — plugin header, version/path constants, feature bootstrap, and branch-image helper.
* `includes/class-aspire-branch-cpt.php`, `class-aspire-branch-meta.php` — Branches registration, metadata, and editor fields.
* `includes/class-aspire-content-cpts.php`, `class-aspire-content-meta.php` — private admin post types and secure metadata editors.
* `includes/class-aspire-admin-list-search.php` — provides paginated no-reload AJAX and native fallback search for the six Aspire content lists.
* `assets/admin/aspire-cpt-ajax-search.js` and `.css` — admin-only Vanilla JS search panel and results presentation.
* `includes/class-aspire-admin-menu.php` — Aspire Core admin-menu parent.
* `includes/class-aspire-csv-batch-queue.php` — private resumable CSV batches, per-user progress, retry limits, and temporary-file cleanup.
* `includes/class-aspire-content-sorter.php` — permission-checked ordering UI and `menu_order` saving for Staff, Clients, Reviews, and Instruments.
* `includes/class-aspire-branch-settings.php` — branch default image and website popup image settings.
* `includes/class-aspire-importer.php` — Branch CSV title upsert and bounded branch-image sideload worker.
* `includes/class-aspire-content-csv-importer.php` — Staff, Client, Review, and Instrument CSV upserts plus the bounded content-image worker.
* `includes/class-aspire-bulk-rate-update.php` — paginated manual regular-price editing and SKU/CSV regular-price updates.
* `includes/class-aspire-wc-rate-list-importer.php` — secure Fetch/AJAX Rate List filter, manual simple-product price editor, percentage updater, CSV uploader, and batch-status endpoints.
* `assets/admin/aspire-rate-list-ajax.js` — admin-only Vanilla JS Fetch controller for Rate List filtering, editing, percentage actions, and CSV upload/status.
* `assets/admin/aspire-content-sort.js` — admin-only drag/drop order saver.
* `includes/class-aspire-wc-full-product-importer.php` — separate SKU-based simple-product create/update importer, product-category assignment, and bounded image-sideload worker.
* `includes/class-aspire-wc-fields.php` — WooCommerce product fields and HPOS declaration.
* `assets/admin/aspire-license-variables.js` — admin-only License Variables repeater.
* `assets/admin/aspire-branch-settings.js` — admin-only Media Library choosers.
* `includes/class-aspire-elementor-manager.php` and the three widget classes/CSS files — optional Elementor front end retained from the previous release.
* `uninstall.php` — removes plugin-owned records, settings, metadata, and image worker schedules when explicitly uninstalled.

== Requirements ==

* WordPress 6.0 or newer
* PHP 8.2 or newer
* WooCommerce for product fields, Bulk Rate Update, Import Rate List, and Import Full Products
* Elementor only for the retained Aspire UI widgets
