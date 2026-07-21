# Product SKU uniqueness and soft-delete

## Root cause (fixed)

Product create previously validated `sku` as nullable string only (no uniqueness rule).
The database constraint `products_organization_id_sku_unique` applied to **all** rows, including soft-deleted products.

Recreating a product with the same SKU as an archived row therefore hit PostgreSQL unique violation (`23505`), which surfaced as a generic frontend toast: **Failed to create product**.

## Policy (after fix)

| Field | Uniqueness |
|-------|------------|
| SKU | Unique among **active** products per `organization_id` (`deleted_at IS NULL`) |
| Name, brand, model, capacity, manufacturer | **Not** unique — similar 16 kW hybrid variants are allowed with different SKUs |

Soft-deleted SKUs are **not** reused for a new row. Creating with that SKU returns **HTTP 409** `DELETED_PRODUCT_EXISTS` and offers restore.

## Migration

`2026_07_21_220000_products_active_sku_partial_unique.php`

- Drops full unique `(organization_id, sku)`
- Creates partial unique index `products_organization_id_sku_active_unique` where `deleted_at IS NULL`
- Aborts if active duplicate SKUs already exist

## Production diagnosis (read-only)

```bash
php artisan products:diagnose-sku-uniqueness
php artisan products:diagnose-sku-uniqueness --organization=1
```

Reports SKU indexes, soft-deleted products, active duplicate SKUs, and deleted SKUs that would conflict on recreate. Does not modify data or print prices.

## Restore

`POST /api/v1/inventory/products/{id}/restore`

Preserves product ID and historical document references. Blocked if another active product already owns the SKU.
