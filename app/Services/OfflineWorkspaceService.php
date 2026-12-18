<?php

namespace App\Services;

use App\Enums\ReportStatus;
use App\Exceptions\OfflineWorkspaceConflict;
use App\Http\Requests\OfflineWorkspaceRequest;
use App\Models\EvidenceItem;
use App\Models\OfflineDraft;
use App\Models\Report;
use App\Models\User;
use App\Rules\BribeAmount;
use App\Services\Evidence\EvidenceVaultService;
use App\Services\Reports\ReportService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Throwable;

/** Coordinates private drafts and resumable uploads; only confirmSubmission submits. */
class OfflineWorkspaceService
{
    public function __construct(private readonly ReportService $reports, private readonly EvidenceVaultService $vault) {}

    public function sync(User $user, array $input): array
    {
        $data = $this->validate('sync', $input);
        $this->authorize($user, $data['owner'], $data['intended_email'] ?? null, $data['account_id'] ?? null);
        $uuid = strtolower($data['client_uuid']);
        $payload = $this->canonicalPayload($data['payload']);
        $manifest = $this->canonicalManifest($data['attachments']);

        try {
            return DB::transaction(function () use ($user, $data, $uuid, $payload, $manifest): array {
                // Serialize first creation as well as updates for this citizen.
                User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();
                $draft = $user->offlineDrafts()->where('client_uuid', $uuid)->lockForUpdate()->first();
                // Older clients omit this optional field. Preserve an acknowledged
                // amount (including a committed online POST whose reply was lost).
                if (! array_key_exists('bribe_amount', $data['payload'])
                    && in_array($payload['category'], BribeAmount::CATEGORIES, true)) {
                    $existingAmount = $draft
                        ? $this->canonicalPayload($draft->payload)['bribe_amount']
                        : Report::query()->where('user_id', $user->id)->where('client_draft_uuid', $uuid)->first()?->bribe_amount;
                    $payload['bribe_amount'] = $existingAmount;
                }
                if ($draft) {
                    $same = $this->canonicalPayload($draft->payload) === $payload
                        && $this->manifestFields($draft->sync_manifest ?? []) === $this->manifestFields($manifest);
                    if ($draft->client_version === (int) $data['client_version'] && $same
                        && ($draft->report_id !== null || $draft->submission_receipt !== null)) {
                        if (! $draft->submitted_at) {
                            $this->assertReportUnchanged($draft, $this->lockedReport($draft, $user));
                        }

                        return ['result' => $draft->submitted_at ? 'submitted' : 'unchanged', 'data' => $this->format($draft)];
                    }
                    if ($draft->submitted_at) {
                        $this->conflict('ALREADY_SUBMITTED', $draft);
                    }
                    $unchangedLegacy = $draft->report_id === null && $same && $draft->client_version === (int) $data['client_version'];
                    if (! $unchangedLegacy && (int) $data['client_version'] <= $draft->client_version) {
                        $this->conflict((int) $data['client_version'] === $draft->client_version ? 'CONTENT_CONFLICT' : 'VERSION_CONFLICT', $draft);
                    }
                    if (! $unchangedLegacy && ($data['expected_server_version'] === null || (int) $data['expected_server_version'] !== $draft->client_version)) {
                        $this->conflict('VERSION_CONFLICT', $draft);
                    }
                    $oldManifest = $draft->sync_manifest ?? [];
                    if ($this->manifestFields($oldManifest) !== $this->manifestFields($manifest)
                        && collect($oldManifest)->contains(fn ($item) => ! empty($item['evidence_uuid']))) {
                        $this->conflict('ATTACHMENTS_FROZEN', $draft);
                    }
                    if ($draft->report_id === null) {
                        $report = $this->createLinkedReport($user, $uuid, $payload);
                    } else {
                        $report = $this->lockedReport($draft, $user);
                        $this->assertReportUnchanged($draft, $report);
                        if (! $report->isDraft()) {
                            $this->conflict('REPORT_CONFLICT', $draft);
                        }
                        Gate::forUser($user)->authorize('update', $report);
                        $report = $this->reports->updateDraft($report, $user, $payload);
                    }
                    $manifest = $this->keepReceipts($manifest, $oldManifest);
                    $result = 'updated';
                } else {
                    if ($data['expected_server_version'] !== null) {
                        throw new OfflineWorkspaceConflict('VERSION_CONFLICT');
                    }
                    $report = $this->completedOnlineReport($user, $uuid, $payload, $manifest)
                        ?? $this->createLinkedReport($user, $uuid, $payload);
                    $draft = $user->offlineDrafts()->make(['client_uuid' => $uuid]);
                    $result = $report->isDraft() ? 'created' : 'submitted';
                }

                $draft->forceFill([
                    'payload' => $payload,
                    'sync_manifest' => $manifest,
                    'client_version' => (int) $data['client_version'],
                    'report_id' => $report->id,
                    'report_fingerprint' => $this->fingerprint($report),
                    'status' => ! $report->isDraft() ? 'submitted' : ($this->complete($manifest) ? 'synced' : 'evidence_pending'),
                    'last_synced_at' => now(),
                ])->save();
                if (! $report->isDraft()) {
                    $draft->forceFill([
                        'submitted_at' => $report->submitted_at,
                        'submission_receipt' => [
                            'report_uuid' => $report->uuid, 'reference' => $report->reference,
                            'report_status' => ReportStatus::Submitted->value,
                            'submitted_at' => $report->submitted_at->toIso8601String(),
                        ],
                    ])->save();
                }

                return ['result' => $result, 'data' => $this->format($draft->refresh())];
            }, 3);
        } catch (UniqueConstraintViolationException) {
            // A different account or a legacy API request may race global UUID creation.
            throw new OfflineWorkspaceConflict('REPORT_CONFLICT');
        }
    }

    public function show(User $user, string $uuid, array $input): array
    {
        $data = $this->validate('show', $input);
        $this->authorize($user, $data['owner'], $data['intended_email'] ?? null, $data['account_id'] ?? null);

        return $this->format($user->offlineDrafts()->where('client_uuid', strtolower($uuid))->firstOrFail());
    }

    /** The POST variant keeps routing identity out of browser URL history. */
    public function state(User $user, string $uuid, array $input): array
    {
        return $this->show($user, $uuid, $input);
    }

    public function uploadAttachment(User $user, string $uuid, string $attachmentId, array $input, UploadedFile $file): array
    {
        $data = $this->validate('attachment', [...$input, 'file' => $file]);
        $this->authorize($user, $data['owner'], $data['intended_email'] ?? null, $data['account_id'] ?? null);
        $createdItem = null;

        try {
            // Do not auto-retry a transaction that writes ciphertext outside MySQL.
            return DB::transaction(function () use ($user, $uuid, $attachmentId, $data, $file, &$createdItem): array {
                $draft = $this->lockedDraft($user, $uuid);
                $this->assertVersion($draft, (int) $data['client_version']);
                $manifest = $draft->sync_manifest ?? [];
                $index = collect($manifest)->search(fn ($item) => $item['id'] === strtolower($attachmentId));
                if ($index === false) {
                    $this->conflict('ATTACHMENT_CONFLICT', $draft);
                }
                $attachment = $manifest[$index];
                $inspected = $this->vault->inspector()->inspect($file);
                $hash = hash_file('sha256', $inspected->path);
                if ($attachment['sha256'] !== $hash || $attachment['size'] !== $inspected->sizeBytes
                    || $attachment['type'] !== $inspected->mimeType) {
                    throw ValidationException::withMessages(['file' => __('offline.errors.EVIDENCE_MISMATCH')]);
                }
                $report = $this->lockedReport($draft, $user);
                $existing = EvidenceItem::withTrashed()->where('uploaded_by', $user->id)
                    ->where('idempotency_key', $attachment['id'])->lockForUpdate()->first();
                if ($existing) {
                    if ($existing->trashed() || $existing->report_id !== $report->id || $existing->sha256 !== $hash
                        || $existing->size_bytes !== $attachment['size'] || $existing->mime_type !== $attachment['type']) {
                        $this->conflict('ATTACHMENT_CONFLICT', $draft);
                    }
                    if (! empty($attachment['evidence_uuid']) && $attachment['evidence_uuid'] !== $existing->uuid) {
                        $this->conflict('ATTACHMENT_CONFLICT', $draft);
                    }
                    $item = $existing;
                } else {
                    if ($draft->submitted_at || ! $report->isDraft()) {
                        $this->conflict('ALREADY_SUBMITTED', $draft);
                    }
                    $this->assertReportUnchanged($draft, $report);
                    Gate::forUser($user)->authorize('create', [EvidenceItem::class, $report]);
                    $item = $this->vault->store($report, $user, $file, null, $attachment['id'], 'offline');
                    if ($item->report_id !== $report->id || $item->sha256 !== $hash || $item->trashed()) {
                        $this->conflict('ATTACHMENT_CONFLICT', $draft);
                    }
                    if ($item->wasRecentlyCreated) {
                        $createdItem = $item;
                    }
                }

                $manifest[$index]['evidence_uuid'] = $item->uuid;
                $draft->forceFill([
                    'sync_manifest' => $manifest,
                    'status' => $draft->submitted_at ? 'submitted' : ($this->complete($manifest) ? 'synced' : 'evidence_pending'),
                ])->save();

                return ['result' => $createdItem ? 'uploaded' : 'unchanged', 'data' => $this->format($draft->refresh())];
            });
        } catch (Throwable $exception) {
            // Reuse vault cleanup only for a just-created file whose metadata rolled back.
            if ($createdItem) {
                try {
                    if (! EvidenceItem::withTrashed()->whereKey($createdItem->id)->exists()) {
                        $this->vault->purge($createdItem);
                    }
                } catch (Throwable) {
                    // Never erase an existing/replayed item or hide the original failure.
                }
            }
            throw $exception;
        }
    }

    public function confirmSubmission(User $user, string $uuid, array $input): array
    {
        $data = $this->validate('submit', $input);
        $this->authorize($user, $data['owner'], $data['intended_email'] ?? null, $data['account_id'] ?? null);

        return DB::transaction(function () use ($user, $uuid, $data): array {
            $draft = $this->lockedDraft($user, $uuid);
            $this->assertVersion($draft, (int) $data['client_version']);
            if ($draft->submitted_at && $draft->submission_receipt) {
                return ['result' => 'unchanged', 'data' => $this->format($draft)];
            }
            $report = $this->lockedReport($draft, $user);
            $this->assertReportUnchanged($draft, $report);
            $manifest = $draft->sync_manifest ?? [];
            if (! $this->complete($manifest)) {
                $this->conflict('EVIDENCE_PENDING', $draft);
            }
            foreach ($manifest as $attachment) {
                $item = EvidenceItem::query()->where('uuid', $attachment['evidence_uuid'])
                    ->where('report_id', $report->id)->where('uploaded_by', $user->id)->lockForUpdate()->first();
                if (! $item || $item->sha256 !== $attachment['sha256'] || $item->size_bytes !== $attachment['size']
                    || $item->mime_type !== $attachment['type'] || $item->idempotency_key !== $attachment['id']) {
                    $this->conflict('EVIDENCE_PENDING', $draft);
                }
                if (! $this->vault->verifyIntegrity($item, $user, 'offline')['ok']) {
                    $this->conflict('EVIDENCE_PENDING', $draft);
                }
            }
            Gate::forUser($user)->authorize('submit', $report);
            if ($report->isDraft()) {
                $report = $this->reports->submitReport($report, $user);
            } elseif ($report->submitted_at === null || $report->reference === null) {
                $this->conflict('REPORT_CONFLICT', $draft);
            }
            $draft->forceFill([
                'status' => 'submitted',
                'submitted_at' => $report->submitted_at,
                'submission_receipt' => [
                    'report_uuid' => $report->uuid, 'reference' => $report->reference,
                    'report_status' => ReportStatus::Submitted->value,
                    'submitted_at' => $report->submitted_at->toIso8601String(),
                ],
            ])->save();

            return ['result' => 'submitted', 'data' => $this->format($draft->refresh())];
        }, 3);
    }

    public function format(OfflineDraft $draft): array
    {
        $report = $draft->report;
        $receipt = $draft->submission_receipt ?? [];
        $manifest = $draft->sync_manifest ?? [];
        $evidenceAccepted = collect($manifest)->contains(fn ($item) => ! empty($item['evidence_uuid']));

        return [
            'client_uuid' => $draft->client_uuid,
            'client_version' => $draft->client_version,
            'payload' => $this->canonicalPayload($draft->payload),
            'report_uuid' => $receipt['report_uuid'] ?? $report?->uuid,
            'reference' => $receipt['reference'] ?? $report?->reference,
            'report_status' => $receipt['report_status'] ?? $report?->status?->value,
            'status' => $draft->status,
            'sync_complete' => $this->complete($manifest),
            'evidence_accepted' => $evidenceAccepted,
            'attachments_mutable' => ! $evidenceAccepted && ! $draft->submitted_at && $report?->isDraft(),
            'submitted_at' => $draft->submitted_at?->toIso8601String(),
            'last_synced_at' => $draft->last_synced_at?->toIso8601String(),
            'attachments' => array_map(fn ($item) => [
                ...Arr::only($item, ['id', 'name', 'type', 'size', 'sha256', 'evidence_uuid']),
                'uploaded' => ! empty($item['evidence_uuid']),
            ], $manifest),
        ];
    }

    private function validate(string $action, array $input): array
    {
        $validator = Validator::make($input, OfflineWorkspaceRequest::rulesFor($action, Arr::get($input, 'payload.category')), OfflineWorkspaceRequest::validationMessages());
        OfflineWorkspaceRequest::additionalValidation($validator, $input, $action);

        return $validator->validate();
    }

    private function authorize(User $user, string $owner, ?string $intendedEmail = null, ?string $accountId = null): void
    {
        if ($user->isAdmin()) {
            throw new AuthorizationException(__('offline.errors.CITIZEN_REQUIRED'));
        }
        if ((string) $user->id !== $owner) {
            throw new OfflineWorkspaceConflict('ACCOUNT_CHANGED');
        }
        // Email is a display/discovery hint only. Simplified workspaces must bind
        // to the non-reusable server account identity, including after email change.
        if (($intendedEmail !== null || $accountId !== null)
            && ($accountId === null || ! hash_equals($user->offlineAccountId(), $accountId))) {
            throw new OfflineWorkspaceConflict('ACCOUNT_CHANGED');
        }
    }

    private function lockedDraft(User $user, string $uuid): OfflineDraft
    {
        return $user->offlineDrafts()->where('client_uuid', strtolower($uuid))->lockForUpdate()->firstOrFail();
    }

    private function lockedReport(OfflineDraft $draft, User $user): Report
    {
        $report = Report::query()->whereKey($draft->report_id)->lockForUpdate()->first();
        if (! $report || $report->user_id !== $user->id || $report->client_draft_uuid !== $draft->client_uuid) {
            $this->conflict('REPORT_CONFLICT', $draft);
        }

        return $report;
    }

    private function createLinkedReport(User $user, string $uuid, array $payload): Report
    {
        // Existing/deleted identifiers are never silently claimed or overwritten.
        $existing = Report::withTrashed()->where('client_draft_uuid', $uuid)->lockForUpdate()->first();
        if ($existing) {
            if ($existing->trashed() || $existing->user_id !== $user->id || ! $existing->isDraft()
                || $this->payloadFromReport($existing) !== $payload) {
                throw new OfflineWorkspaceConflict('REPORT_CONFLICT');
            }

            return $existing;
        }
        Gate::forUser($user)->authorize('create', Report::class);

        return $this->reports->createDraft($user, [...$payload, 'client_draft_uuid' => $uuid]);
    }

    /** A POST can commit before its response is lost; acknowledge that exact result. */
    private function completedOnlineReport(User $user, string $uuid, array $payload, array $manifest): ?Report
    {
        if ($manifest !== []) {
            return null;
        }
        $report = Report::query()->where('client_draft_uuid', $uuid)->lockForUpdate()->first();
        if ($report && $report->user_id === $user->id && ! $report->isDraft()
            && $report->submitted_at !== null && $report->reference !== null
            && $this->payloadFromReport($report) === $payload) {
            return $report;
        }

        return null;
    }

    private function assertVersion(OfflineDraft $draft, int $version): void
    {
        if ($draft->client_version !== $version) {
            $this->conflict('VERSION_CONFLICT', $draft);
        }
    }

    private function assertReportUnchanged(OfflineDraft $draft, Report $report): void
    {
        if ($draft->report_fingerprint !== $this->fingerprint($report)) {
            $this->conflict('REPORT_CONFLICT', $draft);
        }
    }

    private function canonicalPayload(array $payload): array
    {
        // Read legacy server payloads without rewriting their existing API shape.
        if (is_array($payload['location'] ?? null)) {
            $payload += [
                'division' => $payload['location']['division'] ?? null,
                'district' => $payload['location']['district'] ?? null,
                'upazila_or_location' => $payload['location']['address'] ?? null,
            ];
        }
        $result = array_fill_keys(OfflineWorkspaceRequest::FIELDS, null);
        foreach (Arr::only($payload, OfflineWorkspaceRequest::FIELDS) as $key => $value) {
            $result[$key] = is_string($value) ? (trim($value) === '' ? null : trim($value)) : $value;
        }
        $result['institution_id'] = $result['institution_id'] === null ? null : (int) $result['institution_id'];
        $result['identity_preference'] ??= 'anonymous';
        if ($result['bribe_amount'] !== null) {
            // Equivalent validated decimal spellings must compare identically on
            // retry, without ever passing monetary values through floating point.
            [$whole, $fraction] = array_pad(explode('.', (string) $result['bribe_amount'], 2), 2, '');
            $result['bribe_amount'] = $whole.'.'.str_pad($fraction, 2, '0');
        }

        return $result;
    }

    private function payloadFromReport(Report $report): array
    {
        return $this->canonicalPayload([
            ...Arr::only($report->getAttributes(), OfflineWorkspaceRequest::FIELDS),
            'category' => $report->category?->value,
            'bribe_amount' => $report->bribe_amount,
            'identity_preference' => $report->identity_preference?->value,
            'incident_date' => $report->incident_date?->format('Y-m-d'),
        ]);
    }

    private function fingerprint(Report $report): string
    {
        $payload = $this->payloadFromReport($report);
        // Legacy fingerprints predate this field; unknown money must not cause
        // every previously synchronized report to appear modified.
        if ($payload['bribe_amount'] === null) {
            unset($payload['bribe_amount']);
        }

        return hash('sha256', json_encode($payload, JSON_THROW_ON_ERROR));
    }

    private function canonicalManifest(array $attachments): array
    {
        $manifest = array_map(fn ($item) => [
            'id' => strtolower($item['id']), 'name' => trim($item['name']), 'type' => $item['type'],
            'size' => (int) $item['size'], 'sha256' => $item['sha256'], 'evidence_uuid' => null,
        ], $attachments);
        usort($manifest, fn ($first, $second) => $first['id'] <=> $second['id']);

        return $manifest;
    }

    private function manifestFields(array $manifest): array
    {
        return array_map(fn ($item) => Arr::only($item, ['id', 'name', 'type', 'size', 'sha256']), $manifest);
    }

    private function keepReceipts(array $manifest, array $old): array
    {
        $existing = collect($old)->keyBy('id');

        return array_map(fn ($item) => [...$item, 'evidence_uuid' => $existing->get($item['id'])['evidence_uuid'] ?? null], $manifest);
    }

    private function complete(array $manifest): bool
    {
        return ! collect($manifest)->contains(fn ($item) => empty($item['evidence_uuid']));
    }

    private function conflict(string $code, OfflineDraft $draft): never
    {
        $draft->unsetRelation('report');
        throw new OfflineWorkspaceConflict($code, $this->format($draft));
    }
}
