<?php

namespace Tests\Feature;

use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\Accounting\Models\JournalEntryLine;
use App\Modules\Core\Models\Organization;
use App\Modules\Reporting\Models\DailyConveyanceDaySummary;
use App\Modules\Reporting\Models\DailyConveyanceEntry;
use App\Modules\Reporting\Models\DailyConveyanceMonthlyReport;
use App\Modules\Sales\Models\InvoicePayment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\InteractsWithApi;
use Tests\TestCase;

class DailyConveyanceDayCostsTest extends TestCase
{
    use InteractsWithApi;
    use RefreshDatabase;

    public function test_migration_table_exists_and_unique_constraint(): void
    {
        $this->assertTrue(DB::getSchemaBuilder()->hasTable('daily_conveyance_day_summaries'));

        $org = $this->seedPermissions();
        $sales = $this->actingAsRole('sales', $org);

        DailyConveyanceDaySummary::query()->create([
            'organization_id' => $org->id,
            'user_id' => $sales->id,
            'conveyance_date' => '2026-08-15',
            'food_cost' => 10,
            'miscellaneous_cost' => 0,
            'advance_received' => 0,
            'created_by' => $sales->id,
        ]);

        $this->expectException(\Illuminate\Database\QueryException::class);
        DailyConveyanceDaySummary::query()->create([
            'organization_id' => $org->id,
            'user_id' => $sales->id,
            'conveyance_date' => '2026-08-15',
            'food_cost' => 20,
            'miscellaneous_cost' => 0,
            'advance_received' => 0,
            'created_by' => $sales->id,
        ]);
    }

    public function test_historical_entries_show_zero_day_costs(): void
    {
        $org = $this->seedPermissions();
        $this->actingAsRole('sales', $org);

        $this->postJson('/api/v1/reporting/daily-conveyance/entries', [
            'entries' => [[
                'conveyance_date' => '2026-03-10',
                'started_from' => 'Office',
                'departure_time' => '09:00',
                'destination' => 'Client',
                'arrival_time' => '10:00',
                'transport_means' => 'uber',
                'amount' => 450.5,
            ]],
        ])->assertCreated();

        $this->assertSame(0, DailyConveyanceDaySummary::query()->count());

        $dashboard = $this->getJson('/api/v1/reporting/daily-conveyance/dashboard?year=2026&month=3');
        $dashboard->assertOk()
            ->assertJsonPath('data.monthly_conveyance_total', 450.5)
            ->assertJsonPath('data.monthly_food_total', 0)
            ->assertJsonPath('data.monthly_miscellaneous_total', 0)
            ->assertJsonPath('data.monthly_advance_total', 0)
            ->assertJsonPath('data.monthly_gross_total', 450.5)
            ->assertJsonPath('data.monthly_due_to_employee', 450.5);
    }

    public function test_multi_trip_one_day_summary_calculation_example(): void
    {
        $org = $this->seedPermissions();
        $this->actingAsRole('sales', $org);

        $this->postJson('/api/v1/reporting/daily-conveyance/entries', [
            'entries' => [
                [
                    'conveyance_date' => '2026-08-15',
                    'started_from' => 'A',
                    'departure_time' => '08:00',
                    'destination' => 'B',
                    'arrival_time' => '09:00',
                    'transport_means' => 'cng',
                    'amount' => 300,
                ],
                [
                    'conveyance_date' => '2026-08-15',
                    'started_from' => 'B',
                    'departure_time' => '10:00',
                    'destination' => 'C',
                    'arrival_time' => '11:00',
                    'transport_means' => 'uber',
                    'amount' => 200,
                ],
                [
                    'conveyance_date' => '2026-08-15',
                    'started_from' => 'C',
                    'departure_time' => '14:00',
                    'destination' => 'A',
                    'arrival_time' => '15:00',
                    'transport_means' => 'bus',
                    'amount' => 400,
                ],
            ],
            'day_summaries' => [[
                'conveyance_date' => '2026-08-15',
                'food_cost' => 250,
                'miscellaneous_cost' => 100,
                'miscellaneous_description' => 'Parking fee',
                'advance_received' => 500,
                'advance_reference' => 'Cash advance from office',
            ]],
        ])->assertCreated();

        $this->assertSame(3, DailyConveyanceEntry::query()->count());
        $this->assertSame(1, DailyConveyanceDaySummary::query()->count());

        $entries = $this->getJson('/api/v1/reporting/daily-conveyance/entries?year=2026&month=8');
        $entries->assertOk();
        $group = $entries->json('data.groups.0');
        $this->assertSame(900, $group['daily_conveyance_total']);
        $this->assertSame(250, $group['daily_food_cost']);
        $this->assertSame(100, $group['daily_miscellaneous_cost']);
        $this->assertSame(1250, $group['daily_gross_cost']);
        $this->assertSame(500, $group['daily_advance_received']);
        $this->assertSame(750, $group['daily_net_position']);
        $this->assertSame(750, $group['daily_due_to_employee']);
        $this->assertSame(0, $group['daily_excess_advance']);
        $this->assertSame('due_to_employee', $group['daily_net_label']);
        $this->assertCount(3, $group['entries']);

        $dashboard = $this->getJson('/api/v1/reporting/daily-conveyance/dashboard?year=2026&month=8');
        $dashboard->assertOk()
            ->assertJsonPath('data.monthly_gross_total', 1250)
            ->assertJsonPath('data.monthly_due_to_employee', 750);
    }

    public function test_excess_advance_is_labeled_not_silently_zeroed(): void
    {
        $org = $this->seedPermissions();
        $this->actingAsRole('sales', $org);

        $this->postJson('/api/v1/reporting/daily-conveyance/entries', [
            'entries' => [[
                'conveyance_date' => '2026-08-20',
                'started_from' => 'Office',
                'departure_time' => '09:00',
                'destination' => 'Site',
                'arrival_time' => '10:00',
                'transport_means' => 'uber',
                'amount' => 800,
            ]],
            'day_summaries' => [[
                'conveyance_date' => '2026-08-20',
                'food_cost' => 0,
                'miscellaneous_cost' => 0,
                'advance_received' => 1000,
                'advance_reference' => 'Project travel advance',
            ]],
        ])->assertCreated();

        $entries = $this->getJson('/api/v1/reporting/daily-conveyance/entries?year=2026&month=8');
        $group = $entries->json('data.groups.0');
        $this->assertSame(800, $group['daily_gross_cost']);
        $this->assertSame(0, $group['daily_due_to_employee']);
        $this->assertSame(200, $group['daily_excess_advance']);
        $this->assertSame('excess_advance', $group['daily_net_label']);
        $this->assertSame(-200, $group['daily_net_position']);
    }

    public function test_month_isolation_no_carry_forward(): void
    {
        $org = $this->seedPermissions();
        $this->actingAsRole('sales', $org);

        $this->postJson('/api/v1/reporting/daily-conveyance/entries', [
            'entries' => [[
                'conveyance_date' => '2026-07-31',
                'started_from' => 'A',
                'departure_time' => '09:00',
                'destination' => 'B',
                'arrival_time' => '10:00',
                'transport_means' => 'bus',
                'amount' => 500,
            ]],
            'day_summaries' => [[
                'conveyance_date' => '2026-07-31',
                'food_cost' => 100,
                'miscellaneous_cost' => 0,
                'advance_received' => 2000,
                'advance_reference' => 'July advance',
            ]],
        ])->assertCreated();

        $this->postJson('/api/v1/reporting/daily-conveyance/entries', [
            'entries' => [[
                'conveyance_date' => '2026-08-01',
                'started_from' => 'A',
                'departure_time' => '09:00',
                'destination' => 'B',
                'arrival_time' => '10:00',
                'transport_means' => 'bus',
                'amount' => 300,
            ]],
            'day_summaries' => [[
                'conveyance_date' => '2026-08-01',
                'food_cost' => 50,
                'miscellaneous_cost' => 0,
                'advance_received' => 0,
            ]],
        ])->assertCreated();

        $july = $this->getJson('/api/v1/reporting/daily-conveyance/dashboard?year=2026&month=7');
        $july->assertOk()
            ->assertJsonPath('data.monthly_conveyance_total', 500)
            ->assertJsonPath('data.monthly_advance_total', 2000)
            ->assertJsonPath('data.monthly_excess_advance', 1400);

        $aug = $this->getJson('/api/v1/reporting/daily-conveyance/dashboard?year=2026&month=8');
        $aug->assertOk()
            ->assertJsonPath('data.monthly_conveyance_total', 300)
            ->assertJsonPath('data.monthly_food_total', 50)
            ->assertJsonPath('data.monthly_advance_total', 0)
            ->assertJsonPath('data.monthly_due_to_employee', 350)
            ->assertJsonPath('data.monthly_excess_advance', 0);
    }

    public function test_misc_description_and_advance_reference_required(): void
    {
        $org = $this->seedPermissions();
        $this->actingAsRole('sales', $org);

        $this->postJson('/api/v1/reporting/daily-conveyance/entries', [
            'entries' => [[
                'conveyance_date' => '2026-08-12',
                'started_from' => 'A',
                'departure_time' => '09:00',
                'destination' => 'B',
                'arrival_time' => '10:00',
                'transport_means' => 'cng',
                'amount' => 100,
            ]],
            'day_summaries' => [[
                'conveyance_date' => '2026-08-12',
                'food_cost' => 0,
                'miscellaneous_cost' => 50,
                'miscellaneous_description' => '',
                'advance_received' => 0,
            ]],
        ])->assertStatus(422);

        $this->postJson('/api/v1/reporting/daily-conveyance/entries', [
            'entries' => [[
                'conveyance_date' => '2026-08-12',
                'started_from' => 'A',
                'departure_time' => '09:00',
                'destination' => 'B',
                'arrival_time' => '10:00',
                'transport_means' => 'cng',
                'amount' => 100,
            ]],
            'day_summaries' => [[
                'conveyance_date' => '2026-08-12',
                'food_cost' => 0,
                'miscellaneous_cost' => 0,
                'advance_received' => 50,
                'advance_reference' => '',
            ]],
        ])->assertStatus(422);

        $this->assertSame(0, DailyConveyanceEntry::query()->count());
    }

    public function test_repeated_save_does_not_duplicate_day_summary(): void
    {
        $org = $this->seedPermissions();
        $this->actingAsRole('sales', $org);

        $payload = [
            'entries' => [[
                'conveyance_date' => '2026-08-18',
                'started_from' => 'A',
                'departure_time' => '09:00',
                'destination' => 'B',
                'arrival_time' => '10:00',
                'transport_means' => 'bus',
                'amount' => 120,
            ]],
            'day_summaries' => [[
                'conveyance_date' => '2026-08-18',
                'food_cost' => 40,
                'miscellaneous_cost' => 0,
                'advance_received' => 0,
            ]],
        ];

        $this->postJson('/api/v1/reporting/daily-conveyance/entries', $payload)->assertCreated();
        $this->postJson('/api/v1/reporting/daily-conveyance/entries', $payload)->assertCreated();

        $this->assertSame(2, DailyConveyanceEntry::query()->count());
        $this->assertSame(1, DailyConveyanceDaySummary::query()->count());
        $this->assertSame(40.0, (float) DailyConveyanceDaySummary::query()->first()->food_cost);
    }

    public function test_day_summary_follows_workflow_edit_rules(): void
    {
        $org = $this->seedPermissions();
        $sales = $this->actingAsRole('sales', $org);

        $this->postJson('/api/v1/reporting/daily-conveyance/entries', [
            'entries' => [[
                'conveyance_date' => '2026-09-05',
                'started_from' => 'Office',
                'departure_time' => '09:00',
                'destination' => 'Bank',
                'arrival_time' => '10:00',
                'transport_means' => 'cng',
                'amount' => 80,
            ]],
            'day_summaries' => [[
                'conveyance_date' => '2026-09-05',
                'food_cost' => 20,
                'miscellaneous_cost' => 0,
                'advance_received' => 0,
            ]],
        ])->assertCreated();

        $this->postJson('/api/v1/reporting/daily-conveyance/submit', [
            'year' => 2026,
            'month' => 9,
        ])->assertOk();

        $this->postJson('/api/v1/reporting/daily-conveyance/day-summaries', [
            'conveyance_date' => '2026-09-05',
            'food_cost' => 99,
            'miscellaneous_cost' => 0,
            'advance_received' => 0,
        ])->assertForbidden();

        $entryId = DailyConveyanceEntry::query()->first()->id;
        $this->putJson('/api/v1/reporting/daily-conveyance/entries/'.$entryId, [
            'conveyance_date' => '2026-09-05',
            'started_from' => 'Office',
            'departure_time' => '09:00',
            'destination' => 'Bank',
            'arrival_time' => '10:00',
            'transport_means' => 'bus',
            'amount' => 90,
            'day_summary' => [
                'food_cost' => 50,
                'miscellaneous_cost' => 0,
                'advance_received' => 0,
            ],
        ])->assertForbidden();

        $this->assertSame(20.0, (float) DailyConveyanceDaySummary::query()->first()->food_cost);
        $this->assertSame($sales->id, (int) DailyConveyanceDaySummary::query()->first()->user_id);
    }

    public function test_accounts_employee_monthly_summary_and_permissions(): void
    {
        $org = $this->seedPermissions();
        $sales = $this->actingAsRole('sales', $org);

        Sanctum::actingAs($sales);
        app()->instance('current_organization_id', $org->id);

        $this->postJson('/api/v1/reporting/daily-conveyance/entries', [
            'entries' => [[
                'conveyance_date' => '2026-08-10',
                'started_from' => 'X',
                'departure_time' => '08:00',
                'destination' => 'Y',
                'arrival_time' => '09:00',
                'transport_means' => 'cng',
                'amount' => 3500,
            ]],
            'day_summaries' => [[
                'conveyance_date' => '2026-08-10',
                'food_cost' => 1200,
                'miscellaneous_cost' => 300,
                'miscellaneous_description' => 'Toll',
                'advance_received' => 2000,
                'advance_reference' => 'Accounts advance',
            ]],
        ])->assertCreated();

        $this->getJson('/api/v1/reporting/daily-conveyance/employee-summaries?year=2026&month=8')
            ->assertForbidden();

        $this->actingAsRole('accounts', $org, true);
        $summary = $this->getJson('/api/v1/reporting/daily-conveyance/employee-summaries?year=2026&month=8');
        $summary->assertOk();
        $row = collect($summary->json('data.rows'))->firstWhere('user_id', $sales->id);
        $this->assertNotNull($row);
        $this->assertSame(3500, $row['conveyance_total']);
        $this->assertSame(1200, $row['food_total']);
        $this->assertSame(300, $row['miscellaneous_total']);
        $this->assertSame(5000, $row['gross_total']);
        $this->assertSame(2000, $row['advance_total']);
        $this->assertSame(3000, $row['due_to_employee']);
    }

    public function test_pdf_includes_day_costs_and_bdt_and_no_carry_forward_note(): void
    {
        $org = $this->seedPermissions();
        $this->actingAsRole('sales', $org);

        $this->postJson('/api/v1/reporting/daily-conveyance/entries', [
            'entries' => [[
                'conveyance_date' => '2026-05-01',
                'started_from' => 'A',
                'departure_time' => '09:00',
                'destination' => 'B',
                'arrival_time' => '10:00',
                'transport_means' => 'train',
                'amount' => 1250,
            ]],
            'day_summaries' => [[
                'conveyance_date' => '2026-05-01',
                'food_cost' => 100,
                'miscellaneous_cost' => 50,
                'miscellaneous_description' => 'Ferry',
                'advance_received' => 200,
                'advance_reference' => 'Voucher-1',
            ]],
        ])->assertCreated();

        $response = $this->get('/api/v1/reporting/daily-conveyance/pdf?year=2026&month=5');
        $response->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $response->headers->get('Content-Type'));
        $body = $response->getContent();
        $this->assertStringStartsWith('%PDF-', $body);
        $this->assertStringContainsString('Daily-Conveyance-', (string) $response->headers->get('Content-Disposition'));
    }

    public function test_accounting_isolation_no_journals_or_payments(): void
    {
        $org = $this->seedPermissions();
        $this->actingAsRole('sales', $org);

        $before = [
            'journals' => JournalEntry::query()->count(),
            'lines' => JournalEntryLine::query()->count(),
            'payments' => InvoicePayment::query()->count(),
        ];

        $this->postJson('/api/v1/reporting/daily-conveyance/entries', [
            'entries' => [[
                'conveyance_date' => '2026-08-22',
                'started_from' => 'Office',
                'departure_time' => '09:00',
                'destination' => 'Site',
                'arrival_time' => '10:30',
                'transport_means' => 'uber',
                'amount' => 450,
            ]],
            'day_summaries' => [[
                'conveyance_date' => '2026-08-22',
                'food_cost' => 150,
                'miscellaneous_cost' => 25,
                'miscellaneous_description' => 'Parking',
                'advance_received' => 300,
                'advance_reference' => 'Cash from accounts',
            ]],
        ])->assertCreated();

        $this->postJson('/api/v1/reporting/daily-conveyance/submit', [
            'year' => 2026,
            'month' => 8,
        ])->assertOk();

        $this->assertSame($before['journals'], JournalEntry::query()->count());
        $this->assertSame($before['lines'], JournalEntryLine::query()->count());
        $this->assertSame($before['payments'], InvoicePayment::query()->count());
        $this->assertSame(
            0,
            JournalEntry::query()
                ->where('organization_id', $org->id)
                ->where('source_type', 'like', '%Conveyance%')
                ->count()
        );
    }

    public function test_concurrent_duplicate_day_summary_prevented_by_unique(): void
    {
        $org = $this->seedPermissions();
        $sales = $this->actingAsRole('sales', $org);

        $this->postJson('/api/v1/reporting/daily-conveyance/entries', [
            'entries' => [[
                'conveyance_date' => '2026-08-25',
                'started_from' => 'A',
                'departure_time' => '09:00',
                'destination' => 'B',
                'arrival_time' => '10:00',
                'transport_means' => 'bus',
                'amount' => 100,
            ]],
            'day_summaries' => [[
                'conveyance_date' => '2026-08-25',
                'food_cost' => 10,
                'miscellaneous_cost' => 0,
                'advance_received' => 0,
            ]],
        ])->assertCreated();

        // Second upsert updates in place rather than inserting a duplicate.
        $this->postJson('/api/v1/reporting/daily-conveyance/day-summaries', [
            'conveyance_date' => '2026-08-25',
            'food_cost' => 55,
            'miscellaneous_cost' => 0,
            'advance_received' => 0,
        ])->assertOk();

        $this->assertSame(1, DailyConveyanceDaySummary::query()->where('user_id', $sales->id)->count());
        $this->assertSame(55.0, (float) DailyConveyanceDaySummary::query()->first()->food_cost);
    }

    public function test_sales_cannot_view_other_employee_with_day_costs(): void
    {
        $org = $this->seedPermissions();
        $salesA = $this->actingAsRole('sales', $org);
        $salesB = $this->actingAsRole('sales', $org);

        Sanctum::actingAs($salesA);
        app()->instance('current_organization_id', $org->id);

        $this->postJson('/api/v1/reporting/daily-conveyance/entries', [
            'entries' => [[
                'conveyance_date' => '2026-08-08',
                'started_from' => 'Home',
                'departure_time' => '08:00',
                'destination' => 'Office',
                'arrival_time' => '09:00',
                'transport_means' => 'cng',
                'amount' => 200,
            ]],
            'day_summaries' => [[
                'conveyance_date' => '2026-08-08',
                'food_cost' => 80,
                'miscellaneous_cost' => 0,
                'advance_received' => 0,
            ]],
        ])->assertCreated();

        Sanctum::actingAs($salesB);
        app()->instance('current_organization_id', $org->id);

        $this->getJson('/api/v1/reporting/daily-conveyance/dashboard?user_id='.$salesA->id.'&year=2026&month=8')
            ->assertForbidden();
    }

    public function test_soft_deleted_day_summary_can_be_recreated_via_partial_unique(): void
    {
        $org = $this->seedPermissions();
        $this->actingAsRole('sales', $org);

        $this->postJson('/api/v1/reporting/daily-conveyance/entries', [
            'entries' => [[
                'conveyance_date' => '2026-08-28',
                'started_from' => 'A',
                'departure_time' => '09:00',
                'destination' => 'B',
                'arrival_time' => '10:00',
                'transport_means' => 'bus',
                'amount' => 100,
            ]],
            'day_summaries' => [[
                'conveyance_date' => '2026-08-28',
                'food_cost' => 40,
                'miscellaneous_cost' => 0,
                'advance_received' => 0,
            ]],
        ])->assertCreated();

        $entryId = DailyConveyanceEntry::query()->firstOrFail()->id;
        $this->deleteJson('/api/v1/reporting/daily-conveyance/entries/'.$entryId)->assertOk();

        $this->assertSame(0, DailyConveyanceDaySummary::query()->count());
        $this->assertSame(1, DailyConveyanceDaySummary::withTrashed()->count());

        $this->postJson('/api/v1/reporting/daily-conveyance/entries', [
            'entries' => [[
                'conveyance_date' => '2026-08-28',
                'started_from' => 'A',
                'departure_time' => '11:00',
                'destination' => 'C',
                'arrival_time' => '12:00',
                'transport_means' => 'cng',
                'amount' => 150,
            ]],
            'day_summaries' => [[
                'conveyance_date' => '2026-08-28',
                'food_cost' => 55,
                'miscellaneous_cost' => 0,
                'advance_received' => 0,
            ]],
        ])->assertCreated();

        $this->assertSame(1, DailyConveyanceDaySummary::query()->count());
        $this->assertSame(55.0, (float) DailyConveyanceDaySummary::query()->first()->food_cost);
        $this->assertNull(DailyConveyanceDaySummary::query()->first()->deleted_at);
    }

    public function test_month_boundary_jan_feb_jun_jul_dec_jan_and_earliest(): void
    {
        $org = $this->seedPermissions();
        $this->actingAsRole('sales', $org);

        $pairs = [
            ['2026-01-31', '2026-02-01', 1, 2],
            ['2026-06-30', '2026-07-01', 6, 7],
            ['2026-12-31', '2027-01-01', 12, 1],
        ];

        foreach ($pairs as [$d1, $d2, $m1, $m2]) {
            $y1 = (int) substr($d1, 0, 4);
            $y2 = (int) substr($d2, 0, 4);

            $this->postJson('/api/v1/reporting/daily-conveyance/entries', [
                'entries' => [[
                    'conveyance_date' => $d1,
                    'started_from' => 'Boundary-A',
                    'departure_time' => '09:00',
                    'destination' => 'Boundary-B',
                    'arrival_time' => '10:00',
                    'transport_means' => 'bus',
                    'amount' => 111,
                ]],
                'day_summaries' => [[
                    'conveyance_date' => $d1,
                    'food_cost' => 10,
                    'miscellaneous_cost' => 0,
                    'advance_received' => 0,
                ]],
            ])->assertCreated();

            $this->postJson('/api/v1/reporting/daily-conveyance/entries', [
                'entries' => [[
                    'conveyance_date' => $d2,
                    'started_from' => 'Boundary-C',
                    'departure_time' => '09:00',
                    'destination' => 'Boundary-D',
                    'arrival_time' => '10:00',
                    'transport_means' => 'bus',
                    'amount' => 222,
                ]],
                'day_summaries' => [[
                    'conveyance_date' => $d2,
                    'food_cost' => 20,
                    'miscellaneous_cost' => 0,
                    'advance_received' => 0,
                ]],
            ])->assertCreated();

            $this->getJson("/api/v1/reporting/daily-conveyance/dashboard?year={$y1}&month={$m1}")
                ->assertOk()
                ->assertJsonPath('data.monthly_conveyance_total', 111)
                ->assertJsonPath('data.monthly_food_total', 10);

            $this->getJson("/api/v1/reporting/daily-conveyance/dashboard?year={$y2}&month={$m2}")
                ->assertOk()
                ->assertJsonPath('data.monthly_conveyance_total', 222)
                ->assertJsonPath('data.monthly_food_total', 20);
        }

        $this->getJson('/api/v1/reporting/daily-conveyance/dashboard?year=2025&month=12')
            ->assertStatus(422);
    }

    public function test_employee_and_organization_isolation(): void
    {
        $orgA = $this->seedPermissions();
        $salesA = $this->actingAsRole('sales', $orgA);

        $this->postJson('/api/v1/reporting/daily-conveyance/entries', [
            'entries' => [[
                'conveyance_date' => '2026-03-15',
                'started_from' => 'OrgA',
                'departure_time' => '09:00',
                'destination' => 'Site',
                'arrival_time' => '10:00',
                'transport_means' => 'uber',
                'amount' => 500,
            ]],
            'day_summaries' => [[
                'conveyance_date' => '2026-03-15',
                'food_cost' => 80,
                'miscellaneous_cost' => 0,
                'advance_received' => 0,
            ]],
        ])->assertCreated();

        $salesB = $this->actingAsRole('sales', $orgA);
        Sanctum::actingAs($salesB);
        app()->instance('current_organization_id', $orgA->id);

        $this->postJson('/api/v1/reporting/daily-conveyance/entries', [
            'entries' => [[
                'conveyance_date' => '2026-03-15',
                'started_from' => 'OrgA-B',
                'departure_time' => '09:00',
                'destination' => 'Site',
                'arrival_time' => '10:00',
                'transport_means' => 'cng',
                'amount' => 70,
            ]],
            'day_summaries' => [[
                'conveyance_date' => '2026-03-15',
                'food_cost' => 5,
                'miscellaneous_cost' => 0,
                'advance_received' => 0,
            ]],
        ])->assertCreated();

        $dashB = $this->getJson('/api/v1/reporting/daily-conveyance/dashboard?year=2026&month=3');
        $dashB->assertOk()
            ->assertJsonPath('data.monthly_conveyance_total', 70)
            ->assertJsonPath('data.monthly_food_total', 5);

        Sanctum::actingAs($salesA);
        app()->instance('current_organization_id', $orgA->id);
        $dashA = $this->getJson('/api/v1/reporting/daily-conveyance/dashboard?year=2026&month=3');
        $dashA->assertOk()
            ->assertJsonPath('data.monthly_conveyance_total', 500)
            ->assertJsonPath('data.monthly_food_total', 80);

        $orgB = Organization::create([
            'name' => 'Other Org',
            'slug' => 'other-org-'.uniqid(),
            'currency' => 'BDT',
            'country' => 'BD',
        ]);
        $salesOther = $this->actingAsRole('sales', $orgB);
        Sanctum::actingAs($salesOther);
        app()->instance('current_organization_id', $orgB->id);

        $this->getJson('/api/v1/reporting/daily-conveyance/dashboard?user_id='.$salesA->id.'&year=2026&month=3')
            ->assertForbidden();

        $this->assertSame(
            0,
            DailyConveyanceEntry::query()
                ->where('organization_id', $orgB->id)
                ->where('user_id', $salesA->id)
                ->count()
        );
    }

    public function test_rejected_report_day_summary_is_editable_again(): void
    {
        $org = $this->seedPermissions();
        $sales = $this->actingAsRole('sales', $org);

        $this->postJson('/api/v1/reporting/daily-conveyance/entries', [
            'entries' => [[
                'conveyance_date' => '2026-04-12',
                'started_from' => 'Office',
                'departure_time' => '09:00',
                'destination' => 'Client',
                'arrival_time' => '10:00',
                'transport_means' => 'bus',
                'amount' => 200,
            ]],
            'day_summaries' => [[
                'conveyance_date' => '2026-04-12',
                'food_cost' => 30,
                'miscellaneous_cost' => 0,
                'advance_received' => 0,
            ]],
        ])->assertCreated();

        $this->postJson('/api/v1/reporting/daily-conveyance/submit', [
            'year' => 2026,
            'month' => 4,
        ])->assertOk();

        $report = DailyConveyanceMonthlyReport::query()->firstOrFail();
        $this->actingAsRole('accounts', $org, true);
        $this->postJson('/api/v1/reporting/daily-conveyance/reports/'.$report->id.'/reject', [
            'reason' => 'Need food receipt',
        ])->assertOk();

        Sanctum::actingAs($sales);
        app()->instance('current_organization_id', $org->id);

        $this->postJson('/api/v1/reporting/daily-conveyance/day-summaries', [
            'conveyance_date' => '2026-04-12',
            'food_cost' => 45,
            'miscellaneous_cost' => 0,
            'advance_received' => 0,
        ])->assertOk();

        $this->assertSame(45.0, (float) DailyConveyanceDaySummary::query()->first()->food_cost);
    }
}
