# Alektra Renewable ERP — API Backend

Laravel 12 REST API for Solar EPC operations in Bangladesh.

## Stack

- Laravel 12, PHP 8.3
- PostgreSQL 16
- Redis (cache/queue)
- Sanctum (API auth)
- Spatie Permission & Activity Log
- Maatwebsite Excel, DomPDF, AWS S3 Flysystem

## Setup

```bash
cd backend
composer install
cp .env.example .env
php artisan key:generate
php artisan migrate --seed
php artisan serve
```

Default login: `admin@alektra.com.bd` / `password`

## API

Base URL: `/api/v1`

See `docs/api-structure.md` for full endpoint catalog.

## Module Structure

```
app/Modules/{Module}/
├── Controllers/Api/V1/
├── Models/
├── Repositories/
├── Services/
├── Requests/
├── Resources/
├── Events/
└── Policies/
```
