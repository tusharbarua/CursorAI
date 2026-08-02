<?php

namespace Tests\Feature;

use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\Accounting\Models\JournalEntryLine;
use App\Modules\Reporting\Models\DailyConveyanceDaySummary;
use App\Modules\Reporting\Models\DailyConveyanceEntry;
use App\Modules\Sales\Models\InvoicePayment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithApi;
use Tests\TestCase;

class DailyConveyanceZeroCostTest extends TestCase
{
    use InteractsWithApi;
    use RefreshDatabase;

    public function test_zero_amount_accepted_with_reason_remarks(): void
    {
        $this->actingAsRole('sales');

        $response = $this->postJson('/api/v1/reporting/daily-conveyance/entries', [
            'entries' => [[
                'conveyance_date' => '2026-08-10',
                'started_from' => 'Office',
                'departure_time' => '09:00',
                'destination' => 'Client',
                'arrival_time' => '09:30',
                'transport_means' => 'other',
                'other_transport_means' => 'Company car',
                'amount' => 0,
                'remarks' => 'Zero-cost: Company vehicle',
            ]],
        ]);

        $response->assertCreated();
        $this->assertSame(1, DailyConveyanceEntry::query()->count());
        $this->assertSame('0.00', (string) DailyConveyanceEntry::query()->first()->amount);
    }

    public function test_negative_amount_rejected(): void
    {
        $this->actingAsRole('sales');

        $this->postJson('/api/v1/reporting/daily-conveyance/entries', [
            'entries' => [[
                'conveyance_date' => '2026-08-10',
                'started_from' => 'Office',
                'departure_time' => '09:00',
                'destination' => 'Client',
                'arrival_time' => '09:30',
                'transport_means' => 'uber',
                'amount' => -10,
                'remarks' => 'Invalid',
            ]],
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['entries.0.amount']);

        $this->assertSame(0, DailyConveyanceEntry::query()->count());
    }

    public function test_zero_amount_requires_reason_remarks(): void
    {
        $this->actingAsRole('sales');

        $this->postJson('/api/v1/reporting/daily-conveyance/entries', [
            'entries' => [[
                'conveyance_date' => '2026-08-10',
                'started_from' => 'Office',
                'departure_time' => '09:00',
                'destination' => 'Client',
                'arrival_time' => '09:30',
                'transport_means' => 'bus',
                'amount' => 0,
                'remarks' => '',
            ]],
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['entries.0.remarks']);
    }

    public function test_zero_plus_food_misc_minus_advance_due_calculation(): void
    {
        $this->actingAsRole('sales');

        $this->postJson('/api/v1/reporting/daily-conveyance/entries', [
            'entries' => [[
                'conveyance_date' => '2026-08-12',
                'started_from' => 'A',
                'departure_time' => '08:00',
                'destination' => 'B',
                'arrival_time' => '08:30',
                'transport_means' => 'other',
                'other_transport_means' => 'Walking',
                'amount' => 0,
                'remarks' => 'Zero-cost: Travelled on foot',
            ]],
            'day_summaries' => [[
                'conveyance_date' => '2026-08-12',
                'food_cost' => 250,
                'miscellaneous_cost' => 50,
                'miscellaneous_description' => 'Parking',
                'advance_received' => 100,
                'advance_reference' => 'Petty cash',
            ]],
        ])->assertCreated();

        $entries = $this->getJson('/api/v1/reporting/daily-conveyance/entries?year=2026&month=8');
        $entries->assertOk();
        $group = $entries->json('data.groups.0');

        $this->assertSame(0, $group['daily_conveyance_total']);
        $this->assertSame(250, $group['daily_food_cost']);
        $this->assertSame(50, $group['daily_miscellaneous_cost']);
        $this->assertSame(300, $group['daily_gross_cost']);
        $this->assertSame(100, $group['daily_advance_received']);
        $this->assertSame(200, $group['daily_due_to_employee']);
        $this->assertSame(0, $group['daily_excess_advance']);
        $this->assertCount(1, $group['entries']);
        $this->assertSame(0, $group['entries'][0]['amount']);
        $this->assertSame('Zero-cost: Travelled on foot', $group['entries'][0]['remarks']);

        $dashboard = $this->getJson('/api/v1/reporting/daily-conveyance/dashboard?year=2026&month=8');
        $dashboard->assertOk()
            ->assertJsonPath('data.monthly_conveyance_total', 0)
            ->assertJsonPath('data.monthly_due_to_employee', 200);
    }

    public function test_multi_trip_day_summary_once_with_zero_trip(): void
    {
        $this->actingAsRole('sales');

        $this->postJson('/api/v1/reporting/daily-conveyance/entries', [
            'entries' => [
                [
                    'conveyance_date' => '2026-08-14',
                    'started_from' => 'Office',
                    'departure_time' => '09:00',
                    'destination' => 'Site',
                    'arrival_time' => '09:20',
                    'transport_means' => 'other',
                    'other_transport_means' => 'Walk',
                    'amount' => 0,
                    'remarks' => 'Zero-cost: Travelled on foot',
                ],
                [
                    'conveyance_date' => '2026-08-14',
                    'started_from' => 'Site',
                    'departure_time' => '15:00',
                    'destination' => 'Office',
                    'arrival_time' => '15:40',
                    'transport_means' => 'uber',
                    'amount' => 350,
                    'remarks' => 'Return fare',
                ],
            ],
            'day_summaries' => [[
                'conveyance_date' => '2026-08-14',
                'food_cost' => 120,
                'miscellaneous_cost' => 0,
                'advance_received' => 0,
            ]],
        ])->assertCreated();

        $this->assertSame(2, DailyConveyanceEntry::query()->count());
        $this->assertSame(1, DailyConveyanceDaySummary::query()->count());

        $group = $this->getJson('/api/v1/reporting/daily-conveyance/entries?year=2026&month=8')
            ->json('data.groups.0');
        $this->assertSame(350, $group['daily_conveyance_total']);
        $this->assertSame(120, $group['daily_food_cost']);
        $this->assertSame(470, $group['daily_due_to_employee']);
        $this->assertCount(2, $group['entries']);
    }

    public function test_zero_cost_visible_in_pdf_daywise_payload(): void
    {
        $this->actingAsRole('sales');

        $this->postJson('/api/v1/reporting/daily-conveyance/entries', [
            'entries' => [[
                'conveyance_date' => '2026-08-16',
                'started_from' => 'HQ',
                'departure_time' => '10:00',
                'destination' => 'Plant',
                'arrival_time' => '10:45',
                'transport_means' => 'other',
                'other_transport_means' => 'Company van',
                'amount' => 0.00,
                'remarks' => 'Zero-cost: Company vehicle',
            ]],
        ])->assertCreated();

        $daywise = $this->getJson('/api/v1/reporting/daily-conveyance/entries?year=2026&month=8');
        $daywise->assertOk();
        $this->assertSame(0, $daywise->json('data.groups.0.entries.0.amount'));
        $this->assertStringContainsString(
            'Zero-cost',
            (string) $daywise->json('data.groups.0.entries.0.remarks')
        );

        $pdf = $this->get('/api/v1/reporting/daily-conveyance/pdf?year=2026&month=8');
        $pdf->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $pdf->headers->get('Content-Type'));
        $this->assertStringStartsWith('%PDF-', $pdf->getContent());
    }

    public function test_update_zero_amount_requires_reason(): void
    {
        $this->actingAsRole('sales');

        $create = $this->postJson('/api/v1/reporting/daily-conveyance/entries', [
            'entries' => [[
                'conveyance_date' => '2026-08-18',
                'started_from' => 'A',
                'departure_time' => '09:00',
                'destination' => 'B',
                'arrival_time' => '10:00',
                'transport_means' => 'uber',
                'amount' => 200,
            ]],
        ]);
        $create->assertCreated();
        $id = $create->json('data.entries.0.id');

        $this->putJson("/api/v1/reporting/daily-conveyance/entries/{$id}", [
            'conveyance_date' => '2026-08-18',
            'started_from' => 'A',
            'departure_time' => '09:00',
            'destination' => 'B',
            'arrival_time' => '10:00',
            'transport_means' => 'uber',
            'amount' => 0,
            'remarks' => null,
        ])->assertStatus(422)->assertJsonValidationErrors(['remarks']);

        $this->putJson("/api/v1/reporting/daily-conveyance/entries/{$id}", [
            'conveyance_date' => '2026-08-18',
            'started_from' => 'A',
            'departure_time' => '09:00',
            'destination' => 'B',
            'arrival_time' => '10:00',
            'transport_means' => 'other',
            'other_transport_means' => 'Walk',
            'amount' => 0,
            'remarks' => 'Zero-cost: Other — Client pickup',
        ])->assertOk();

        $this->assertSame('0.00', (string) DailyConveyanceEntry::query()->find($id)->amount);
    }

    public function test_zero_cost_workflow_and_accounting_isolation(): void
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
                'conveyance_date' => '2026-08-20',
                'started_from' => 'Office',
                'departure_time' => '09:00',
                'destination' => 'Site',
                'arrival_time' => '09:30',
                'transport_means' => 'other',
                'other_transport_means' => 'Company vehicle',
                'amount' => 0,
                'remarks' => 'Zero-cost: Company vehicle',
            ]],
            'day_summaries' => [[
                'conveyance_date' => '2026-08-20',
                'food_cost' => 250,
                'miscellaneous_cost' => 50,
                'miscellaneous_description' => 'Tools',
                'advance_received' => 100,
                'advance_reference' => 'ADV-1',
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
}
