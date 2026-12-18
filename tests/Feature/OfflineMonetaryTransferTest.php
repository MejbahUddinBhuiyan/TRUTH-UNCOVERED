<?php

namespace Tests\Feature;

use App\Models\OfflineDraft;
use App\Models\Report;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Feature\Evidence\Concerns\UsesEvidenceVault;
use Tests\TestCase;

class OfflineMonetaryTransferTest extends TestCase
{
    use RefreshDatabase;
    use UsesEvidenceVault;

    private User $citizen;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpEvidenceVault();
        $this->citizen = User::factory()->create();
        $this->actingAs($this->citizen);
    }

    private function data(array $payload = []): array
    {
        return [
            'owner' => (string) $this->citizen->id,
            'intended_email' => $this->citizen->email,
            'account_id' => $this->citizen->offlineAccountId(),
            'client_uuid' => (string) Str::uuid(), 'client_version' => 1,
            'expected_server_version' => null, 'sync_authorized' => true,
            'payload' => [
                'title' => 'Fictional offline payment report',
                'description' => 'A fictional community report about a payment request for an isolated transfer test.',
                'category' => 'Bribery', 'incident_date' => now()->subDay()->toDateString(),
                'division' => 'Dhaka', 'district' => 'Dhaka', 'identity_preference' => 'anonymous',
                ...$payload,
            ],
            'attachments' => [],
        ];
    }

    private function sync(array $data)
    {
        return $this->postJson(route('reports.offline-api.sync'), $data);
    }

    private function submit(array $data)
    {
        return $this->postJson(route('reports.offline-api.submit', $data['client_uuid']), [
            'owner' => $data['owner'], 'account_id' => $data['account_id'],
            'intended_email' => $data['intended_email'], 'client_version' => $data['client_version'], 'confirmed' => true,
        ]);
    }

    public function test_amounts_transfer_as_private_encrypted_decimal_strings_and_unknown_stays_null(): void
    {
        foreach ([['1250.5', '1250.50'], ['0', '0.00'], [750, '750.00'], ['9999999999.99', '9999999999.99'], [null, null]] as [$input, $expected]) {
            $data = $this->data(['bribe_amount' => $input]);
            $this->sync($data)->assertCreated()->assertJsonPath('data.payload.bribe_amount', $expected);
            $report = Report::where('client_draft_uuid', $data['client_uuid'])->firstOrFail();
            $this->assertSame($expected, $report->bribe_amount);
            $this->assertArrayNotHasKey('bribe_amount', $report->toArray());
            $draft = OfflineDraft::where('client_uuid', $data['client_uuid'])->firstOrFail();
            $this->assertSame($expected, $draft->payload['bribe_amount']);
            $this->assertStringNotContainsString('bribe_amount', DB::table('offline_drafts')->where('id', $draft->id)->value('payload'));
        }
        $this->assertDatabaseCount('public_case_summaries', 0);
    }

    public function test_shared_online_rules_reject_invalid_money_without_creating_or_changing_reports(): void
    {
        $data = $this->data(['bribe_amount' => '75.25']);
        $this->sync($data)->assertCreated();
        foreach (['-1', '+1', '1e2', '1,000', 'BDT 50', '10.999', '10000000000', ['1'], true, 12.34] as $amount) {
            $attempt = [...$data, 'client_version' => 2, 'expected_server_version' => 1];
            $attempt['payload']['bribe_amount'] = $amount;
            $this->sync($attempt)->assertUnprocessable()->assertJsonValidationErrors('payload.bribe_amount');
            $this->assertSame('75.25', Report::firstOrFail()->bribe_amount);
        }
        $this->sync($this->data(['category' => 'Hazard', 'bribe_amount' => '50']))
            ->assertUnprocessable()->assertJsonValidationErrors('payload.bribe_amount');
        $this->assertDatabaseCount('reports', 1);
        $this->assertDatabaseCount('offline_drafts', 1);
    }

    public function test_failed_and_replayed_transfer_and_submission_do_not_duplicate_or_lose_money(): void
    {
        $data = $this->data(['bribe_amount' => '1250.50']);
        $first = $this->sync($data)->assertCreated()->json('data.report_uuid');
        $this->sync($data)->assertOk()->assertJsonPath('result', 'unchanged')->assertJsonPath('data.report_uuid', $first);
        $changed = [...$data, 'client_version' => 2, 'expected_server_version' => 3];
        $changed['payload']['bribe_amount'] = '500.01';
        $this->sync($changed)->assertConflict()->assertJsonPath('data.payload.bribe_amount', '1250.50');
        $this->assertSame('1250.50', Report::firstOrFail()->bribe_amount);
        $changed['expected_server_version'] = 1;
        $this->sync($changed)->assertOk()->assertJsonPath('data.payload.bribe_amount', '500.01');
        $this->sync($changed)->assertOk()->assertJsonPath('result', 'unchanged');
        $reference = $this->submit($changed)->assertOk()->json('data.reference');
        $this->submit($changed)->assertOk()->assertJsonPath('data.reference', $reference);
        $this->sync($changed)->assertOk()->assertJsonPath('data.reference', $reference);
        $this->assertSame('500.01', Report::firstOrFail()->bribe_amount);
        $this->assertDatabaseCount('reports', 1);
        $this->assertDatabaseCount('offline_drafts', 1);
    }

    public function test_legacy_drafts_and_fingerprints_work_and_omission_preserves_but_null_clears_money(): void
    {
        $data = $this->data();
        $this->sync($data)->assertCreated()->assertJsonPath('data.payload.bribe_amount', null);
        $this->assertNull(Report::firstOrFail()->bribe_amount);
        $draft = OfflineDraft::firstOrFail();
        $legacy = $draft->payload;
        unset($legacy['bribe_amount']);
        $draft->forceFill(['payload' => $legacy, 'report_fingerprint' => hash('sha256', json_encode($legacy, JSON_THROW_ON_ERROR))])->save();
        $this->sync($data)->assertOk()->assertJsonPath('result', 'unchanged');

        $data['client_version'] = 2;
        $data['expected_server_version'] = 1;
        $data['payload']['bribe_amount'] = '50.5';
        $this->sync($data)->assertOk()->assertJsonPath('data.payload.bribe_amount', '50.50');
        unset($data['payload']['bribe_amount']);
        $data['client_version'] = 3;
        $data['expected_server_version'] = 2;
        $this->sync($data)->assertOk()->assertJsonPath('data.payload.bribe_amount', '50.50');
        $this->assertSame('50.50', Report::firstOrFail()->bribe_amount);
        $data['payload']['bribe_amount'] = null;
        $data['client_version'] = 4;
        $data['expected_server_version'] = 3;
        $this->sync($data)->assertOk()->assertJsonPath('data.payload.bribe_amount', null);
        $this->assertNull(Report::firstOrFail()->bribe_amount);
    }

    public function test_lost_online_responses_recover_the_same_report_with_new_or_legacy_fallback_payloads(): void
    {
        foreach ([true, false] as $includeAmount) {
            $data = $this->data(['bribe_amount' => '132.4']);
            $this->post('/reports', [...$data['payload'], 'action' => 'submit', 'client_draft_uuid' => $data['client_uuid']])->assertRedirect();
            $report = Report::where('client_draft_uuid', $data['client_uuid'])->firstOrFail();
            if (! $includeAmount) {
                unset($data['payload']['bribe_amount']);
            }
            $this->sync($data)->assertOk()->assertJsonPath('result', 'submitted')
                ->assertJsonPath('data.report_uuid', $report->uuid)->assertJsonPath('data.payload.bribe_amount', '132.40');
            $this->sync($data)->assertOk()->assertJsonPath('data.reference', $report->reference);
        }
        $this->assertDatabaseCount('reports', 2);
    }

    public function test_monetary_hydration_is_only_available_to_the_authenticated_owner(): void
    {
        $data = $this->data(['bribe_amount' => '6789.12']);
        $this->sync($data)->assertCreated();
        $state = route('reports.offline-api.state', $data['client_uuid']);
        $this->postJson($state, ['owner' => $data['owner']])->assertOk()->assertJsonPath('data.payload.bribe_amount', '6789.12');
        $other = User::factory()->create();
        $this->actingAs($other)->postJson($state, ['owner' => (string) $other->id])->assertNotFound()->assertDontSee('6789.12');
        $this->postJson($state, ['owner' => $data['owner']])->assertConflict()->assertJsonMissingPath('data');
    }
}
