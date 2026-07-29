# Accounting receipts / advances — permission deploy notes

## Narrowest safe production step

Prefer **only**:

```bash
php artisan db:seed --class=RolePermissionMasterSeeder --force
```

This calls `RolePermissionMaster::ensure()`, which:

- Creates missing permissions/roles
- Uses `syncPermissions()` **only** when a role currently has **zero** permissions
- Otherwise grants accounting receipt permissions **additively** via `givePermissionTo` (never wipes customized Super Admin / Accounts matrices)

## When to use ProductionMasterDataSeeder

`ProductionMasterDataSeeder` also runs:

1. `ProductCategoryMasterSeeder`
2. `InstallationCommissioningMasterSeeder`
3. `RolePermissionMasterSeeder`
4. `QuotationTemplateMasterSeeder`
5. `QuotationTermsMasterSeeder`
6. `ChartOfAccountsMasterSeeder`

Use the full seeder only when those masters are also required on the target org. Nested seeders are designed to be idempotent / non-destructive (firstOrCreate / additive grants).

## Never

- Do **not** run legacy `RolePermissionSeeder` in production (full sync wipe risk).
- Do **not** call `syncPermissions()` on roles that already have a customized matrix.

## Receipt reverse permission

Reversal routes require `accounting.receipts.approve` (Accounts, Director, Super Admin via additive grants).
