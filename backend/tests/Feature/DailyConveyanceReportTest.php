<?php

namespace Tests\Feature;

use App\Modules\Reporting\Models\DailyConveyanceEntry;
use App\Modules\Reporting\Models\DailyConveyanceMonthlyReport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\InteractsWithApi;
use Tests\TestCase;

class DailyConveyanceReportTest extends TestCase
{
    use InteractsWithApi;
    use RefreshDatabase;

    public function test_sales_can_create_entries_and_view_own_dashboard(): void
    {
        $org = $this->seedPermissions();
        $sales = $this->actingAsRole('sales', $org);

        $create = $this->postJson('/api/v1/reporting/daily-conveyance/entries', [
            'entries' => [
                [
                    'conveyance_date' => '2026-03-10',
                    'started_from' => 'Office',
                    'departure_time' => '09:00',
                    'destination' => 'Client Site',
                    'arrival_time' => '10:15',
                    'transport_means' => 'uber',
                    'amount' => 450.5,
                    'remarks' => 'Site visit',
                ],
            ],
        ]);
        $create->assertCreated();

        $dashboard = $this->getJson('/api/v1/reporting/daily-conveyance/dashboard?year=2026&month=3');
        $dashboard->assertOk()
            ->assertJsonPath('data.monthly_total', 450.5)
            ->assertJsonPath('data.status', 'draft')
            ->assertJsonPath('data.can_submit', true);

        $entries = $this->getJson('/api/v1/reporting/daily-conveyance/entries?year=2026&month=3');
        $entries->assertOk();
        $this->assertCount(1, $entries->json('data.groups'));
    }

    public function test_rejects_dates_before_january_2026(): void
    {
        $org = $this->seedPermissions();
        $this->actingAsRole('sales', $org);

        $this->postJson('/api/v1/reporting/daily-conveyance/entries', [
            'entries' => [[
                'conveyance_date' => '2025-12-31',
                'started_from' => 'A',
                'departure_time' => '09:00',
                'destination' => 'B',
                'arrival_time' => '10:00',
                'transport_means' => 'bus',
                'amount' => 100,
            ]],
        ])->assertStatus(422);

        $this->getJson('/api/v1/reporting/daily-conveyance/dashboard?year=2025&month=12')
            ->assertStatus(422);
    }

    public function test_sales_cannot_view_another_users_report(): void
    {
        $org = $this->seedPermissions();
        $salesA = $this->actingAsRole('sales', $org);
        $salesB = $this->actingAsRole('sales', $org);

        Sanctum::actingAs($salesA);
        app()->instance('current_organization_id', $org->id);

        $this->postJson('/api/v1/reporting/daily-conveyance/entries', [
            'entries' => [[
                'conveyance_date' => '2026-02-01',
                'started_from' => 'Home',
                'departure_time' => '08:00',
                'destination' => 'Office',
                'arrival_time' => '09:00',
                'transport_means' => 'cng',
                'amount' => 200,
            ]],
        ])->assertCreated();

        Sanctum::actingAs($salesB);
        app()->instance('current_organization_id', $org->id);

        $this->getJson('/api/v1/reporting/daily-conveyance/dashboard?user_id='.$salesA->id.'&year=2026&month=2')
            ->assertForbidden();
    }

    public function test_submit_approve_reject_workflow(): void
    {
        $org = $this->seedPermissions();
        $sales = $this->actingAsRole('sales', $org);

        $this->postJson('/api/v1/reporting/daily-conveyance/entries', [
            'entries' => [[
                'conveyance_date' => '2026-04-05',
                'started_from' => 'Office',
                'departure_time' => '11:00',
                'destination' => 'Bank',
                'arrival_time' => '11:40',
                'transport_means' => 'other',
                'other_transport_means' => 'Rickshaw',
                'amount' => 80,
            ]],
        ])->assertCreated();

        $this->postJson('/api/v1/reporting/daily-conveyance/submit', [
            'year' => 2026,
            'month' => 4,
        ])->assertOk()->assertJsonPath('data.status', 'submitted');

        // Owner cannot edit after submit
        $entryId = DailyConveyanceEntry::query()->first()->id;
        $this->putJson('/api/v1/reporting/daily-conveyance/entries/'.$entryId, [
            'conveyance_date' => '2026-04-05',
            'started_from' => 'Office',
            'departure_time' => '11:00',
            'destination' => 'Bank',
            'arrival_time' => '11:40',
            'transport_means' => 'bus',
            'amount' => 90,
        ])->assertForbidden();

        $report = DailyConveyanceMonthlyReport::query()->first();
        $accounts = $this->actingAsRole('accounts', $org, true);

        $this->postJson('/api/v1/reporting/daily-conveyance/reports/'.$report->id.'/reject', [
            'reason' => 'Missing receipts',
        ])->assertOk()->assertJsonPath('data.status', 'rejected');

        Sanctum::actingAs($sales);
        app()->instance('current_organization_id', $org->id);

        // Rejected becomes editable again
        $this->putJson('/api/v1/reporting/daily-conveyance/entries/'.$entryId, [
            'conveyance_date' => '2026-04-05',
            'started_from' => 'Office',
            'departure_time' => '11:00',
            'destination' => 'Bank',
            'arrival_time' => '11:40',
            'transport_means' => 'bus',
            'amount' => 90,
        ])->assertOk();

        $this->postJson('/api/v1/reporting/daily-conveyance/submit', [
            'year' => 2026,
            'month' => 4,
        ])->assertOk();

        Sanctum::actingAs($accounts);
        app()->instance('current_organization_id', $org->id);
        $report->refresh();

        $this->postJson('/api/v1/reporting/daily-conveyance/reports/'.$report->id.'/approve')
            ->assertOk()
            ->assertJsonPath('data.status', 'approved');
    }

    public function test_pdf_contains_only_selected_month_and_bdt_total(): void
    {
        $org = $this->seedPermissions();
        $sales = $this->actingAsRole('sales', $org);

        $this->postJson('/api/v1/reporting/daily-conveyance/entries', [
            'entries' => [
                [
                    'conveyance_date' => '2026-05-01',
                    'started_from' => 'A',
                    'departure_time' => '09:00',
                    'destination' => 'B',
                    'arrival_time' => '10:00',
                    'transport_means' => 'train',
                    'amount' => 1250,
                ],
                [
                    'conveyance_date' => '2026-06-01',
                    'started_from' => 'C',
                    'departure_time' => '09:00',
                    'destination' => 'D',
                    'arrival_time' => '10:00',
                    'transport_means' => 'bus',
                    'amount' => 999,
                ],
            ],
        ])->assertCreated();

        $response = $this->get('/api/v1/reporting/daily-conveyance/pdf?year=2026&month=5');
        $response->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $response->headers->get('Content-Type'));
        $body = $response->getContent();
        $this->assertStringStartsWith('%PDF-', $body);
        $this->assertTrue(
            str_contains($body, '1250') || str_contains($body, '1,250'),
            'PDF should include May total'
        );
    }

    public function test_empty_report_cannot_be_submitted(): void
    {
        $org = $this->seedPermissions();
        $this->actingAsRole('sales', $org);

        $this->postJson('/api/v1/reporting/daily-conveyance/submit', [
            'year' => 2026,
            'month' => 7,
        ])->assertStatus(422);
    }

    public function test_owner_cannot_approve_own_report(): void
    {
        $org = $this->seedPermissions();
        $sales = $this->actingAsRole('sales', $org);

        $this->postJson('/api/v1/reporting/daily-conveyance/entries', [
            'entries' => [[
                'conveyance_date' => '2026-10-02',
                'started_from' => 'Office',
                'departure_time' => '09:00',
                'destination' => 'Client',
                'arrival_time' => '10:00',
                'transport_means' => 'bus',
                'amount' => 120,
            ]],
        ])->assertCreated();

        $this->postJson('/api/v1/reporting/daily-conveyance/submit', [
            'year' => 2026,
            'month' => 10,
        ])->assertOk();

        $report = DailyConveyanceMonthlyReport::query()->where('user_id', $sales->id)->firstOrFail();

        // Even if sales somehow had approve permission, own-report approval is blocked.
        $sales->givePermissionTo('reporting.daily-conveyance.approve');
        Sanctum::actingAs($sales);
        app()->instance('current_organization_id', $org->id);

        $this->postJson('/api/v1/reporting/daily-conveyance/reports/'.$report->id.'/approve')
            ->assertStatus(422);
    }

    public function test_batch_validation_is_atomic(): void
    {
        $org = $this->seedPermissions();
        $this->actingAsRole('sales', $org);

        $this->postJson('/api/v1/reporting/daily-conveyance/entries', [
            'entries' => [
                [
                    'conveyance_date' => '2026-08-01',
                    'started_from' => 'Valid',
                    'departure_time' => '09:00',
                    'destination' => 'Place',
                    'arrival_time' => '10:00',
                    'transport_means' => 'other',
                    'other_transport_means' => '',
                    'amount' => 100,
                ],
            ],
        ])->assertStatus(422);

        $this->assertSame(0, DailyConveyanceEntry::query()->count());
    }

    public function test_accounts_can_view_all_employees(): void
    {
        $org = $this->seedPermissions();
        $sales = $this->actingAsRole('sales', $org);

        Sanctum::actingAs($sales);
        app()->instance('current_organization_id', $org->id);
        $this->postJson('/api/v1/reporting/daily-conveyance/entries', [
            'entries' => [[
                'conveyance_date' => '2026-09-01',
                'started_from' => 'X',
                'departure_time' => '08:00',
                'destination' => 'Y',
                'arrival_time' => '09:00',
                'transport_means' => 'cng',
                'amount' => 150,
            ]],
        ])->assertCreated();

        $this->actingAsRole('accounts', $org, true);
        $this->getJson('/api/v1/reporting/daily-conveyance/dashboard?user_id='.$sales->id.'&year=2026&month=9')
            ->assertOk()
            ->assertJsonPath('data.monthly_total', 150)
            ->assertJsonPath('data.can_view_all', true);
    }

    public function test_large_month_pdf_spans_multiple_pages(): void
    {
        $org = $this->seedPermissions();
        $this->actingAsRole('sales', $org);

        $batch = [];
        for ($day = 1; $day <= 28; $day++) {
            for ($trip = 0; $trip < 3; $trip++) {
                $hour = 8 + $trip;
                $batch[] = [
                    'conveyance_date' => sprintf('2026-11-%02d', $day),
                    'started_from' => 'Office block '.chr(65 + ($trip % 26)).' with a longer description for wrapping',
                    'departure_time' => sprintf('%02d:00', $hour),
                    'destination' => 'Client location '.($trip + 1).' with additional address detail',
                    'arrival_time' => sprintf('%02d:45', $hour),
                    'transport_means' => 'uber',
                    'amount' => 125.5,
                    'remarks' => 'Multi-page PDF row '.$day.'-'.$trip.' with remarks text long enough to wrap safely across columns',
                ];

                if (count($batch) === 40) {
                    $this->postJson('/api/v1/reporting/daily-conveyance/entries', [
                        'entries' => $batch,
                    ])->assertCreated();
                    $batch = [];
                }
            }
        }

        if ($batch !== []) {
            $this->postJson('/api/v1/reporting/daily-conveyance/entries', [
                'entries' => $batch,
            ])->assertCreated();
        }

        $response = $this->get('/api/v1/reporting/daily-conveyance/pdf?year=2026&month=11');
        $response->assertOk();
        $body = $response->getContent();
        $this->assertStringStartsWith('%PDF-', $body);
        $this->assertStringContainsString('application/pdf', (string) $response->headers->get('Content-Type'));

        // DomPDF page tree includes "/Count N" for the total page count.
        $this->assertMatchesRegularExpression('/\/Type\s*\/Pages[\s\S]*?\/Count\s+([3-9]|\d{2,})/', $body);
        preg_match('/\/Type\s*\/Pages[\s\S]*?\/Count\s+(\d+)/', $body, $countMatch);
        $pageCount = (int) ($countMatch[1] ?? 0);
        $this->assertGreaterThanOrEqual(
            3,
            $pageCount,
            'Expected multi-page PDF with at least 3 pages, got '.$pageCount
        );
    }
}
