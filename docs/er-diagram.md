# Entity Relationship Diagram

```mermaid
erDiagram
    organizations ||--o{ users : has
    organizations ||--o{ projects : owns
    organizations ||--o{ chart_of_accounts : owns

    users ||--o{ journal_entries : creates
    users }o--o{ roles : has

    customers ||--o{ leads : generates
    customers ||--o{ quotations : receives
    customers ||--o{ invoices : billed
    customers ||--o{ projects : owns

    leads ||--o| projects : converts_to

    projects ||--o{ project_stages : tracks
    projects ||--o{ project_tasks : contains
    projects ||--o{ project_team_members : assigns
    projects ||--o{ documents : stores
    projects ||--o{ project_boms : specifies
    projects ||--o{ net_metering_applications : applies

    quotations ||--o{ quotation_lines : contains
    quotations ||--o| sales_orders : becomes
    sales_orders ||--o{ invoices : generates

    suppliers ||--o{ purchase_orders : receives
    purchase_requests ||--o{ purchase_orders : approves_to
    purchase_orders ||--o{ goods_received_notes : receives
    purchase_orders ||--o{ vendor_bills : bills

    products ||--o{ stock_levels : stored_in
    warehouses ||--o{ stock_levels : holds
    products ||--o{ product_serials : tracked_by
    stock_movements }o--|| products : affects

    chart_of_accounts ||--o{ journal_entry_lines : posted_to
    journal_entries ||--o{ journal_entry_lines : contains
    journal_entries ||--o| invoices : sources_from
    journal_entries ||--o| vendor_bills : sources_from

    bank_accounts ||--o{ bank_transactions : records
    employees ||--o{ attendances : logs
    employees ||--o{ payroll_items : paid_via
```

## Key Relationships

1. **Lead → Project → Invoice**: CRM converts to EPC project; revenue recognized via invoicing linked to project.
2. **PO → GRN → Stock Movement**: Procurement increases inventory; costing flows to project BOM actuals.
3. **Invoice Payment → Journal Entry**: Accounting auto-posts on payment confirmation (configurable accounts).
4. **Project Stage → Notifications**: Stage transitions trigger milestone alerts.
