# Product SKU uniqueness and soft-delete

## Root cause (fixed)

Product create previously validated `sku` as nullable string only (no uniqueness rule).
The database constraint `products_organization_id_sku_unique` applied to **all** rows, including soft-deleted products.

Recreating a product with the same SKU as an archived row therefore hit PostgreSQL unique violation (`23505`), which surfaced as a generic frontend toast: **Failed to create product**.

## Authoritative normalization policy

Applied on every product write path (FormRequest `prepareForValidation`, `ProductService`, `Product` model `saving`, auto-SKU generation):

1. Trim leading and trailing whitespace.
2. Convert non-null SKUs to **uppercase** before storage.
3. Blank or whitespace-only SKU → **null** (never store blank SKUs).
4. Uniqueness is **case-insensitive** and **whitespace-normalized** within `organization_id`.
5. Frontend normalization is optional UX only; backend + PostgreSQL remain authoritative.

### Blank / null SKU behavior

| Input | Stored | Create behavior |
|-------|--------|-----------------|
| `null` / omitted | `null` then auto-generated | `ProductService::generateSku()` assigns a unique uppercase SKU |
| `""` / whitespace-only | normalized to `null` | same as above (auto-generate on create) |
| Update to blank | stored as `null` | allowed; multiple active null SKUs are excluded from the unique index |

There is no product import path in this repository; master seeders create products via Eloquent and still hit model-level normalization.

## Uniqueness policy

| Field | Uniqueness |
|-------|------------|
| SKU (normalized) | Unique among **active** products per `organization_id` |
| Name, brand, model, capacity, manufacturer, phase, inverter type, voltage class | **Not** unique — similar variants are allowed with different SKUs |

Soft-deleted SKUs are **not** reused for a new row. Creating with that normalized SKU returns **HTTP 409** `DELETED_PRODUCT_EXISTS` and offers restore.

## Migration / partial unique index

`2026_07_21_220000_products_active_sku_partial_unique.php`

```sql
CREATE UNIQUE INDEX products_organization_id_sku_active_unique
ON products (organization_id, (LOWER(BTRIM(sku))))
WHERE deleted_at IS NULL
  AND sku IS NOT NULL
  AND BTRIM(sku) <> '';
```

Effects:

- Multiple archived rows may keep the same historical SKU.
- Only one **active** normalized SKU is allowed per organization.
- Null / blank SKUs are excluded from the index.

### Migration rollback guard

`down()` detects normalized collisions (active/archive, multiple archived, case/space variants) **before** dropping the partial index. If unsafe:

- Throws a clear `RuntimeException`
- Does **not** delete, rename, or merge products
- Leaves data and the active-only index unchanged
- Application rollback may intentionally retain the partial unique index

## Archived-product conflict workflow

1. Create with an archived product’s normalized SKU → `409 DELETED_PRODUCT_EXISTS` with safe `deleted_product` payload and `actions: [restore, change_sku]`.
2. User may restore via `POST /api/v1/inventory/products/{id}/restore`.
3. Restore preserves the original product ID and historical references; normalizes SKU; writes `product.restored` audit log.
4. Restore is rejected (422 field error) when another active product owns the normalized SKU.
5. Similar products may be created using a different SKU.
6. Archive writes `product.archived` audit log.

## Production diagnosis (read-only)

```bash
php artisan products:diagnose-sku-uniqueness
php artisan products:diagnose-sku-uniqueness --organization=1
```

Production preflight (2026-07-21): clean — 0 active normalized duplicates, 0 active/archive normalized collisions, 0 case/space dirty SKUs. No remediation required before migration.

## Restore

`POST /api/v1/inventory/products/{id}/restore`

Preserves product ID and historical document references. Blocked if another active product already owns the normalized SKU.
