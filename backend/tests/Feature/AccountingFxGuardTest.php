<?php

namespace Tests\Feature;

use App\Modules\Accounting\Models\AccountMapping;
use App\Modules\Accounting\Services\AccountMappingService;
use App\Modules\Accounting\Services\AccountingPostingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use Tests\Concerns\InteractsWithApi;
use Tests\Concerns\SeedsAccountingOrg;
use Tests\TestCase;

class AccountingFxGuardTest extends TestCase
{
    use InteractsWithApi;
    use RefreshDatabase;
    use SeedsAccountingOrg;

    public function test_post_balanced_journal_rejects_non_bdt_currency(): void
    {
        $org = $this->seedAccountingOrg();
        $admin = $this->actingAsRole('accounts', $org, true);
        $ar = app(AccountMappingService::class)->require($org->id, AccountMapping::KEY_ACCOUNTS_RECEIVABLE);
        $revenue = app(AccountMappingService::class)->require($org->id, AccountMapping::KEY_SALES_REVENUE);
        $posting = app(AccountingPostingService::class);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Only BDT currency posting is supported');

        $posting->postBalancedJournal(
            $org->id,
            $admin->id,
            'fx-reject:'.$org->id.':1',
            '2026-06-01',
            [
                ['account_id' => $ar->id, 'debit' => 100, 'credit' => 0],
                ['account_id' => $revenue->id, 'debit' => 0, 'credit' => 100],
            ],
            'USD attempt',
            'manual',
            null,
            null,
            'auto',
            'USD'
        );
    }

    public function test_post_sales_invoice_rejects_non_bdt_document_currency(): void
    {
        $org = $this->seedAccountingOrg();
        $admin = $this->actingAsRole('accounts', $org, true);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Only BDT currency posting is supported');

        app(AccountingPostingService::class)->postSalesInvoice(
            $org->id,
            $admin->id,
            9001,
            'INV-USD-1',
            '2026-06-01',
            100,
            0,
            'standard',
            null,
            null,
            'USD'
        );
    }

    public function test_post_balanced_journal_allows_bdt_and_null_currency(): void
    {
        $org = $this->seedAccountingOrg();
        $admin = $this->actingAsRole('accounts', $org, true);
        $ar = app(AccountMappingService::class)->require($org->id, AccountMapping::KEY_ACCOUNTS_RECEIVABLE);
        $revenue = app(AccountMappingService::class)->require($org->id, AccountMapping::KEY_SALES_REVENUE);
        $posting = app(AccountingPostingService::class);

        $withNull = $posting->postBalancedJournal(
            $org->id,
            $admin->id,
            'fx-ok-null:'.$org->id.':1',
            '2026-06-01',
            [
                ['account_id' => $ar->id, 'debit' => 100, 'credit' => 0],
                ['account_id' => $revenue->id, 'debit' => 0, 'credit' => 100],
            ],
            'Null currency',
            'manual',
            null,
            null,
            'auto',
            null
        );

        $withBdt = $posting->postBalancedJournal(
            $org->id,
            $admin->id,
            'fx-ok-bdt:'.$org->id.':1',
            '2026-06-02',
            [
                ['account_id' => $ar->id, 'debit' => 200, 'credit' => 0],
                ['account_id' => $revenue->id, 'debit' => 0, 'credit' => 200],
            ],
            'BDT currency',
            'manual',
            null,
            null,
            'auto',
            'BDT'
        );

        $this->assertSame('posted', $withNull->status);
        $this->assertSame('posted', $withBdt->status);
        $this->assertEquals(100.0, (float) $withNull->total_debit);
        $this->assertEquals(200.0, (float) $withBdt->total_debit);
    }

    public function test_invoice_create_rejects_non_bdt_currency_at_api(): void
    {
        $org = $this->seedAccountingOrg();
        $admin = $this->actingAsRole('accounts', $org, true);
        $customer = $this->makeCustomer($org->id);

        $response = $this->postJson('/api/v1/sales/invoices', [
            'customer_id' => $customer->id,
            'invoice_date' => '2026-06-01',
            'currency' => 'USD',
            'lines' => [[
                'description' => 'USD invoice attempt',
                'quantity' => 1,
                'unit_price' => 100,
            ]],
        ]);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['currency']);
    }

    public function test_vendor_bill_create_rejects_non_bdt_currency_at_api(): void
    {
        $org = $this->seedAccountingOrg();
        $admin = $this->actingAsRole('accounts', $org, true);
        $supplier = $this->makeSupplier($org->id);

        $response = $this->postJson('/api/v1/procurement/vendor-bills', [
            'supplier_id' => $supplier->id,
            'bill_date' => '2026-06-01',
            'currency' => 'USD',
            'lines' => [[
                'description' => 'USD bill attempt',
                'quantity' => 1,
                'unit_price' => 100,
            ]],
        ]);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['currency']);
    }
}
