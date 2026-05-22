# Database Schema Overview

PostgreSQL 16. All monetary amounts use `DECIMAL(18,4)` in BDT. Timestamps UTC.

## Core Tables

| Table | Purpose |
|-------|---------|
| organizations | Tenant root (SaaS-ready) |
| users | System users |
| personal_access_tokens | Sanctum tokens |
| roles, permissions, model_has_roles | Spatie RBAC |
| financial_years | FY periods |
| settings | Key-value org settings |
| audit_logs | Financial & sensitive mutations |
| activity_log | Spatie activity |
| user_sessions | IP/device tracking |
| notifications | In-app notifications |

## Accounting

| Table | Purpose |
|-------|---------|
| chart_of_accounts | Hierarchical COA |
| journal_entries | Header |
| journal_entry_lines | Debit/credit lines |
| bank_accounts | Bank master |
| bank_transactions | Bank movements |
| bank_reconciliations | Recon sessions |
| tax_rates | VAT etc. |
| fiscal_periods | Month locks |

## CRM & Sales

| Table | Purpose |
|-------|---------|
| customers | Customer master |
| leads | Lead pipeline |
| lead_follow_ups | Follow-up log |
| quotations, quotation_lines | Quotes |
| proposals | Solar proposals |
| sales_orders, sales_order_lines | SO |
| invoices, invoice_lines | AR invoices |
| invoice_payments | Collections |
| delivery_challans | DC |
| site_surveys | Survey records |

## Inventory

| Table | Purpose |
|-------|---------|
| warehouses | Locations |
| product_categories | Solar categories |
| products | SKU master |
| product_serials | Serial tracking |
| stock_levels | Qty per warehouse |
| stock_movements | All stock txs |
| stock_transfers | Inter-warehouse |

## Procurement

| Table | Purpose |
|-------|---------|
| suppliers | Vendor master |
| purchase_requests | PR |
| rfqs, rfq_responses | RFQ |
| purchase_orders, purchase_order_lines | PO |
| goods_received_notes | GRN |
| vendor_bills, vendor_bill_payments | AP |

## Projects

| Table | Purpose |
|-------|---------|
| projects | Project master |
| project_stages | Stage history |
| project_milestones | Milestones |
| project_tasks | Tasks |
| project_team_members | Assignments |
| project_documents | Doc links |
| net_metering_applications | NEM workflow |
| site_visits | Visit logs |
| maintenance_records | AMC history |

## Solar Tools

| Table | Purpose |
|-------|---------|
| bom_templates | BOM templates |
| project_boms | Project BOMs |
| roi_calculations | Saved ROI runs |

## HR

| Table | Purpose |
|-------|---------|
| employees | Employee master |
| departments | Org structure |
| attendances | Daily attendance |
| leave_requests | Leave |
| payroll_runs, payroll_items | Payroll |
| expense_claims | Claims |

## Documents

| Table | Purpose |
|-------|---------|
| document_folders | Folder tree |
| documents | File metadata |
| document_versions | Version history |
| document_tags | Tagging |

See `database/schema.sql` for full DDL reference and `docs/er-diagram.md` for relationships.
