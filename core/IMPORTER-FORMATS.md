# Aspire Core importer formats

This guide describes the CSVs accepted by the supplied Aspire Core importers. Use UTF-8 CSV with a single header row. Header matching is case-insensitive; preserve the stated column names for clarity. Quote cells containing commas (especially product Categories).

## Important: partial data is non-destructive

- **A missing optional column is not an instruction to create a field or clear existing data.** Existing data for that column remains unchanged.
- For Branch, Staff, Client, Review, Instrument, Full Product, and Rate List imports, an empty data cell is treated as **not supplied** for metadata/prices/images; existing data remains unchanged and a new record does not receive an empty value for that field. A blank required record name is rejected.
- For a row that contains no actual values to update (apart from its match key), nothing is changed.
- Required headers are part of each importer's format. If a required header is absent, that file is rejected before writes; the importer does not invent a replacement column or metadata key.
- Unknown or duplicate headers are rejected. CSV importers update only their documented fields. For example, the custom Branch Details entered in the Branch editor are not affected by a CSV that contains no custom-field column.
- Run **Dry-run preview only** first where offered. Imports are capability-checked, queued in bounded batches, and report invalid rows rather than silently filling in missing values.

## Branches → Import Branches

Required headers: `Branch Name, City, Address, Maps Link, Status, Image URL`.

Optional headers: `Phone, Timings`.

```csv
Branch Name,City,Address,Maps Link,Status,Image URL,Phone,Timings
Johar Town,Lahore,"Johar Town Lahore near Emporium Mall",https://maps.example/branch,Active,https://example.org/johar.jpg,03266660390,"Monday-Sunday 08:30 AM-09:00 PM"
```

Existing branch matching uses Branch Name/title. A missing or blank optional Phone/Timings value does not erase the saved value. Empty fields on an existing record are left alone; an empty Status on a new record uses Core's default Active status. A blank Image URL never replaces the Featured Image. CSV imports do not alter the Branch editor's **Custom Branch Details** rows; edit those in the branch record itself. Existing custom fields remain as-is.

## Aspire Core content imports

Each is a separate menu entry under **Aspire Core**. Names are matched by title (Clients and Reviews also use their configured name-metadata fallback). Required headers are shown below; the Instrument image column is optional.

### Import Staff CSV

```csv
Name,Designation,Specialization,Description,Image URL
Dr Example,Pathologist,Clinical pathology,"Approved staff biography",https://example.org/staff.jpg
```

All five headers are required by this importer. Blank optional content cells are not written; a blank Image URL preserves the current Featured Image.

### Import Clients CSV

```csv
Client Name,Image URL
Example Organisation,https://example.org/client-logo.png
```

Both headers are required. Blank Image URL leaves the current logo/Featured Image unchanged.

### Import Reviews CSV

```csv
Reviewer Name,Review Text,Rating,Image URL
Example Reviewer,"Approved review text",5,https://example.org/reviewer.png
```

All four headers are required. A populated Rating must be a whole number from 1 to 5. Blank metadata/image cells do not clear existing values.

### Import Instruments CSV

Required headers: `Instrument Name, Sub-heading, Description`.
Optional header: `Image URL`.

```csv
Instrument Name,Sub-heading,Description,Image URL
Instrument name,Platform label,"Approved instrument description",https://example.org/instrument.jpg
```

The optional Image URL may be omitted. Omitted or blank fields do not replace current metadata or images.

## WooCommerce product imports

WooCommerce must be active. Products are matched by SKU unless the importer says it only updates existing products.

### Products → Import Rate List

```csv
SKU,Regular Price,Sale Price
TEST-001,2500,2200
```

Exactly these three headers are required, in any order. It updates existing editable products/variations and never creates a product. A blank Regular Price or Sale Price cell means **leave that price unchanged**. A row with both prices blank makes no change. Unknown SKUs, duplicate SKUs, invalid prices, and unsupported product types are reported.

### Products → Import Full Products

Required headers: `SKU, Name, Regular Price, Sale Price, Categories, Image URL`.
Optional headers: `Sample Type, Fasting Required, Fasting Hours, Report Time Value, Report Time Unit`.

```csv
SKU,Name,Regular Price,Sale Price,Categories,Image URL,Sample Type,Fasting Required,Fasting Hours,Report Time Value,Report Time Unit
TEST-001,Example test,2500,2200,"Lab Tests,Profiles",https://example.org/test.jpg,Blood,yes,8,1,days
```

Existing simple products are updated; missing SKUs create simple products. Existing non-simple products are not replaced or duplicated. Blank/omitted prices and optional metadata do not overwrite existing values. A blank Image URL does not replace the image. Categories should be a quoted comma-separated cell. Only the named optional columns map to the existing Aspire WooCommerce fields; an unknown column is rejected.

### WooCommerce → Bulk Rate Update

```csv
SKU,Regular Price
TEST-001,2500
```

Exactly two headers are required. This importer changes Regular Price only for an existing SKU; it does not create products. A blank/invalid price is rejected for that row and does not change the product.

## Limits and safety

Maximum size, row limits, authorization, and dry-run availability vary by importer and are enforced by Core. The supplied build caps uploads at 10 MiB; most post-content queues allow up to 150 data rows, while price/rate CSVs allow up to 1,000. Images are downloaded through the existing queued WordPress media-sideload path. Do not use a CSV to add new metadata fields: create a documented field in Core first, and only add its import column when that field is explicitly supported.
