# Alektra Renewable ERP

Production-grade cloud ERP and accounting platform for **Alektra Renewable** — a Solar EPC company in Bangladesh. Built for rooftop, hybrid, net metering, and utility-scale solar workflows with full accounting, inventory, procurement, project lifecycle, CRM, HR, and document management.

## Tech Stack

| Layer | Technology |
|-------|------------|
| Frontend | Next.js 15, React, TypeScript, TailwindCSS, shadcn/ui, React Query, Zustand |
| Backend | Laravel 12 REST API, Sanctum auth, Spatie permissions |
| Database | PostgreSQL 16 |
| Cache/Queue | Redis 7 |
| Storage | S3-compatible (MinIO/AWS) |
| Deploy | Docker, Nginx, queue workers |

## Quick Start

### Backend

```powershell
cd backend
composer install
copy .env.example .env
php artisan key:generate
php artisan migrate --seed
php artisan serve
```

Login: `admin@alektra.com.bd` / `password`

### Frontend

```powershell
cd frontend
copy .env.example .env.local
npm install
npm run dev
```

### Full stack (Docker)

```powershell
cd docker
copy .env.example .env
docker compose up -d --build
docker compose exec api php artisan migrate --seed
```

## Documentation

- [System Architecture](docs/architecture.md)
- [Module Breakdown](docs/modules.md)
- [Database Schema](docs/database-schema.md)
- [ER Diagram](docs/er-diagram.md)
- [API Structure](docs/api-structure.md)
- [Folder Structure](docs/folder-structure.md)
- [Deployment Guide](docs/deployment.md)

## User Roles

Super Admin, Director, Accounts Manager, Accounts Officer, Sales Team, Procurement Team, Store Manager, Project Engineer, Site Supervisor, HR Manager, Technician, Viewer/Client — with granular `{module}.{resource}.{action}` permissions and financial access restrictions.

## Project Lifecycle (15 stages)

Lead → Survey → Proposal → Quotation approved → Advance payment → Engineering → Procurement → Installation → Testing → Commissioning → Net metering applied/approved → Handover → Warranty

## License

Proprietary — Alektra Renewable Ltd.
