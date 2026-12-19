<?php

use App\Enums\CaseStage;
use App\Enums\ReportStatus;
use App\Models\AdminAuditEvent;
use App\Models\OfflineDraft;
use App\Models\PublicCaseSummary;
use App\Models\Report;
use App\Models\User;
use App\Services\Evidence\EvidenceVaultService;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

$root = dirname(__DIR__, 2);
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
if (! is_string($path)) {
    http_response_code(400);
    exit;
}

// These source/test mappings exist only in this isolated test router.
if (preg_match('#^/build/offline/([a-z0-9-]+\.js)$#', $path, $match)) {
    $file = $root.'/resources/js/'.($match[1] === 'pwa.js' ? 'pwa.js' : 'offline/'.$match[1]);
    if (is_file($file)) {
        header('Content-Type: text/javascript; charset=UTF-8');
        readfile($file);
        exit;
    }
}
if (preg_match('#^/resources/js/offline/([a-z0-9-]+\.js)$#', $path, $match)) {
    $file = $root.'/resources/js/offline/'.$match[1];
    if (is_file($file)) {
        header('Content-Type: text/javascript; charset=UTF-8');
        readfile($file);
        exit;
    }
}
if (in_array($path, ['/tests/Browser/offline-storage.html', '/tests/Browser/offline-dashboard.html'], true)) {
    header('Content-Type: text/html; charset=UTF-8');
    readfile($root.$path);
    exit;
}
if (preg_match('#^/public/(offline-report\.css|offline-dashboard\.css|icons/icon-(?:192|512)\.png)$#', $path, $match)) {
    header('Content-Type: '.(str_ends_with($path, '.css') ? 'text/css' : 'image/png'));
    readfile($root.'/public/'.$match[1]);
    exit;
}
$static = realpath($root.'/public'.$path);
if ($path !== '/' && $static !== false && str_starts_with($static, realpath($root.'/public').DIRECTORY_SEPARATOR) && is_file($static)) {
    return false;
}

$app = require __DIR__.'/bootstrap.php';
if ($path === '/__e2e/unavailable') {
    http_response_code(503);
    header('Content-Type: text/plain; charset=UTF-8');
    echo 'Fictional server unavailability for isolated browser testing.';
    exit;
}
if ($path === '/__e2e/ready') {
    header('Content-Type: application/json');
    echo json_encode(['ready' => true, 'database' => 'isolated SQLite']);
    exit;
}
if ($path === '/__e2e/state') {
    if (! hash_equals((string) getenv('TU_E2E_CONTROL'), (string) ($_SERVER['HTTP_X_E2E_KEY'] ?? ''))) {
        http_response_code(403);
        exit;
    }
    header('Content-Type: application/json');
    header('Cache-Control: private, no-store');
    echo json_encode([
        'reports' => Report::query()->withCount('evidenceItems')->get()->map(fn (Report $report) => [
            'uuid' => $report->uuid, 'reference' => $report->reference, 'status' => $report->status->value,
            'client_draft_uuid' => $report->client_draft_uuid, 'user_id' => (string) $report->user_id,
            'evidence_count' => $report->evidence_items_count,
        ]),
        'offline_drafts' => OfflineDraft::query()->get(['client_uuid', 'client_version', 'status', 'submitted_at']),
        'public_summary_count' => PublicCaseSummary::query()->count(),
    ], JSON_THROW_ON_ERROR);
    exit;
}
if ($path === '/__e2e/enrollment-account') {
    // Fictional accounts only, inside bootstrap.php's guarded disposable SQLite
    // runtime. This fixture controller is never registered in application routes.
    if ($_SERVER['REQUEST_METHOD'] !== 'POST'
        || ! hash_equals((string) getenv('TU_E2E_CONTROL'), (string) ($_SERVER['HTTP_X_E2E_KEY'] ?? ''))) {
        http_response_code(403);
        exit;
    }
    $input = json_decode(file_get_contents('php://input'), true, 8, JSON_THROW_ON_ERROR);
    $action = $input['action'] ?? '';
    if ($action === 'create') {
        $user = User::factory()->create([
            'name' => 'Fictional enrollment browser test',
            'email' => 'e2e-enrollment-'.Str::uuid().'@example.test',
            'password' => Hash::make((string) getenv('TU_E2E_PASSWORD')),
        ]);
    } else {
        $user = User::query()->findOrFail($input['id'] ?? '');
        if (! preg_match('/^e2e-enrollment-[a-f0-9-]+@example\.test$/', $user->email)) {
            http_response_code(403);
            exit;
        }
        if ($action === 'revoke') {
            $user->forceFill(['offline_access_revoked_at' => now()])->save();
        } elseif ($action === 'change-email') {
            $user->forceFill(['email' => 'e2e-enrollment-'.Str::uuid().'@example.test'])->save();
        } elseif ($action === 'replace') {
            $email = $user->email;
            $user->delete();
            $user = User::factory()->create([
                'name' => 'Fictional replacement enrollment browser test', 'email' => $email,
                'password' => Hash::make((string) getenv('TU_E2E_PASSWORD')),
            ]);
        } else {
            http_response_code(422);
            exit;
        }
    }
    header('Content-Type: application/json');
    header('Cache-Control: private, no-store');
    echo json_encode(['id' => (string) $user->id, 'email' => $user->email,
        'account_id' => $user->getRawOriginal('offline_account_id')], JSON_THROW_ON_ERROR);
    exit;
}

if ($path === '/__e2e/case-fixtures') {
    // This router runs only after bootstrap.php has verified its disposable
    // SQLite/runtime path. These fictional fixtures are not application routes.
    if ($_SERVER['REQUEST_METHOD'] !== 'POST'
        || ! hash_equals((string) getenv('TU_E2E_CONTROL'), (string) ($_SERVER['HTTP_X_E2E_KEY'] ?? ''))) {
        http_response_code(403);
        exit;
    }
    $input = json_decode(file_get_contents('php://input'), true, 8, JSON_THROW_ON_ERROR);
    config(['duplicate_detection.enabled' => false]);
    if (($input['action'] ?? '') === 'create') {
        $status = ReportStatus::tryFrom((string) ($input['status'] ?? 'submitted'));
        $ownerName = ($input['owner'] ?? 'citizen') === 'other' ? 'other' : 'citizen';
        if ($status === null) {
            http_response_code(422);
            exit;
        }
        $owner = User::query()->where('email', 'e2e-'.$ownerName.'@example.test')->firstOrFail();
        $report = Report::factory()->for($owner)->draft()->create([
            'title' => 'Fictional case frontend '.Str::uuid(),
            'description' => 'Fictional original citizen account that must remain unchanged during follow-up.',
            'category' => 'Hazard', 'division' => 'Dhaka', 'district' => 'Dhaka',
        ]);
        if (! empty($input['evidence'])) {
            app(EvidenceVaultService::class)->store($report, $owner, new UploadedFile(
                $runtime.'/fictional.pdf', 'fictional-case-evidence.pdf', 'application/pdf', UPLOAD_ERR_OK, true
            ));
        }
        $report->forceFill([
            'status' => $status,
            'case_stage' => CaseStage::fromReportStatus($status),
            'reference' => $status === ReportStatus::Draft ? null : sprintf('TU-REP-2026-%06d', $report->id),
            'submitted_at' => $status === ReportStatus::Draft || ! empty($input['empty_timeline']) ? null : now()->subDays(2),
        ])->save();
        if (! empty($input['historical_action'])) {
            $admin = User::query()->where('email', 'e2e-administrator@example.test')->firstOrFail();
            foreach ([['under_review', 'verified'], ['verified', 'action_taken']] as $index => [$from, $to]) {
                $report->statusHistories()->create([
                    'changed_by' => $admin->id, 'from_status' => $from, 'to_status' => $to,
                    'note' => 'Fictional real historical case update '.$to,
                    'created_at' => now()->subDay()->addMinutes($index),
                ]);
            }
            $report->forceFill(['status' => ReportStatus::ActionTaken, 'case_stage' => CaseStage::ActionTaken])->save();
        }
        if (! empty($input['private_event'])) {
            $admin = User::query()->where('email', 'e2e-administrator@example.test')->firstOrFail();
            AdminAuditEvent::create([
                'actor_id' => $admin->id, 'report_id' => $report->id,
                'action' => 'case.stage_changed', 'subject_type' => 'report',
                'subject_id' => $report->uuid, 'subject_reference' => $report->reference,
                'previous_state' => ['case_stage' => 'verified', 'version' => 0],
                'new_state' => ['case_stage' => 'under_investigation', 'version' => 1,
                    'explanation' => 'Fictional citizen-visible investigation update.'],
                'reason' => 'PRIVATE-CASE-FRONTEND-REVIEWER-NOTE-73921',
                'created_at' => now()->subHour(),
            ]);
            $report->forceFill(['status' => ReportStatus::Verified,
                'case_stage' => CaseStage::UnderInvestigation, 'case_stage_version' => 1])->save();
        }
    } elseif (($input['action'] ?? '') === 'snapshot') {
        $report = Report::query()->where('uuid', $input['uuid'] ?? '')
            ->where('title', 'like', 'Fictional case frontend %')->firstOrFail();
    } else {
        http_response_code(422);
        exit;
    }
    $report->refresh();
    header('Content-Type: application/json');
    header('Cache-Control: private, no-store');
    echo json_encode([
        'uuid' => $report->uuid, 'reference' => $report->reference, 'title' => $report->title,
        'raw_report' => $report->getRawOriginal(),
        'follow_ups' => $report->followUps()->get()->map(fn ($entry) => [
            'uuid' => $entry->uuid, 'content' => $entry->content,
            'idempotency_key' => $entry->idempotency_key,
        ]),
        'evidence_count' => $report->evidenceItems()->count(),
        'case_events' => AdminAuditEvent::query()->where('report_id', $report->id)
            ->where('action', 'case.stage_changed')->count(),
        'public_summary_count' => PublicCaseSummary::query()->count(),
    ], JSON_THROW_ON_ERROR);
    exit;
}

$app->handleRequest(Request::capture());
