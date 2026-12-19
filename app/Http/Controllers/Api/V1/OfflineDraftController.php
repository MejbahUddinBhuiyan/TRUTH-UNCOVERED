<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\OfflineDraft;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

class OfflineDraftController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $drafts = $request->user()
            ->offlineDrafts()
            ->latest('updated_at')
            ->paginate(10);

        return response()->json([
            'data' => $drafts->getCollection()
                ->map(fn (OfflineDraft $draft) => $this->formatDraft($draft))
                ->values(),
            'meta' => [
                'current_page' => $drafts->currentPage(),
                'last_page' => $drafts->lastPage(),
                'total' => $drafts->total(),
            ],
        ]);
    }

    public function show(
        Request $request,
        string $clientUuid
    ): JsonResponse {
        $draft = $request->user()
            ->offlineDrafts()
            ->where('client_uuid', $clientUuid)
            ->firstOrFail();

        return response()->json([
            'data' => $this->formatDraft($draft),
        ]);
    }

    public function sync(Request $request): JsonResponse
    {
        $data = $request->validate([
            'client_uuid' => ['required', 'uuid'],
            'client_version' => ['required', 'integer', 'min:1'],
            'payload' => [
                'required',
                'array:title,description,category,incident_date,location',
                'min:1',
            ],
            'payload.title' => ['sometimes', 'string', 'max:255'],
            'payload.description' => ['sometimes', 'string', 'max:10000'],
            'payload.category' => ['sometimes', 'string', 'max:100'],
            'payload.incident_date' => [
                'sometimes',
                'date_format:Y-m-d',
            ],
            'payload.location' => [
                'sometimes',
                'array:division,district,address',
            ],
            'payload.location.division' => [
                'sometimes', 'string', 'max:100',
            ],
            'payload.location.district' => [
                'sometimes', 'string', 'max:100',
            ],
            'payload.location.address' => [
                'sometimes', 'string', 'max:500',
            ],
        ]);

        $result = DB::transaction(function () use ($request, $data) {
            $draft = $request->user()
                ->offlineDrafts()
                ->firstOrCreate(
                    ['client_uuid' => $data['client_uuid']],
                    [
                        'payload' => $data['payload'],
                        'client_version' => $data['client_version'],
                        'status' => 'synced',
                        'last_synced_at' => now(),
                    ]
                );

            if ($draft->wasRecentlyCreated) {
                return [
                    'result' => 'created',
                    'draft' => $draft,
                ];
            }

            $draft = OfflineDraft::query()
                ->whereKey($draft->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($draft->report_id !== null) {
                return [
                    'result' => 'conflict',
                    'message' => __('offline.errors.MANAGED_DRAFT'),
                    'draft' => $draft,
                ];
            }

            if ($draft->submitted_at !== null) {
                return [
                    'result' => 'conflict',
                    'message' => 'This draft has already been submitted.',
                    'draft' => $draft,
                ];
            }

            $incomingVersion = $data['client_version'];
            $storedVersion = $draft->client_version;

            if ($incomingVersion < $storedVersion) {
                return [
                    'result' => 'conflict',
                    'message' => 'The server has a newer draft version.',
                    'draft' => $draft,
                ];
            }

            if ($incomingVersion === $storedVersion) {
                if ($draft->payload == $data['payload']) {
                    return [
                        'result' => 'unchanged',
                        'draft' => $draft,
                    ];
                }

                return [
                    'result' => 'conflict',
                    'message' => 'The version matches but the content differs.',
                    'draft' => $draft,
                ];
            }

            $draft->update([
                'payload' => $data['payload'],
                'client_version' => $incomingVersion,
                'status' => 'synced',
                'last_synced_at' => now(),
            ]);

            return [
                'result' => 'updated',
                'draft' => $draft,
            ];
        }, 3);

        if ($result['result'] === 'conflict') {
            return response()->json([
                'message' => $result['message'],
                'server_version' => $result['draft']->client_version,
            ], 409);
        }

        return response()->json([
            'result' => $result['result'],
            'data' => $this->formatDraft($result['draft']),
        ], $result['result'] === 'created' ? 201 : 200);
    }

    private function formatDraft(OfflineDraft $draft): array
    {
        return [
            'client_uuid' => $draft->client_uuid,
            'client_version' => $draft->client_version,
            'payload' => $draft->payload,
            'status' => $draft->status,
            'last_synced_at' => $draft->last_synced_at
                ?->toIso8601String(),
        ];
    }

    /**
     * Update selected fields of an existing offline draft.
     */
    public function update(
        Request $request,
        string $clientUuid
    ): JsonResponse {
        $validated = $request->validate([
            'client_version' => [
                'required',
                'integer',
                'min:1',
            ],
            'payload' => [
                'required',
                'array:title,description,category,incident_date,location',
                'min:1',
            ],
            'payload.title' => [
                'sometimes', 'string', 'max:255',
            ],
            'payload.description' => [
                'sometimes', 'string', 'max:10000',
            ],
            'payload.category' => [
                'sometimes', 'string', 'max:100',
            ],
            'payload.incident_date' => [
                'sometimes', 'date_format:Y-m-d',
            ],
            'payload.location' => [
                'sometimes',
                'array:division,district,address',
                'min:1',
            ],
            'payload.location.division' => [
                'sometimes', 'string', 'max:100',
            ],
            'payload.location.district' => [
                'sometimes', 'string', 'max:100',
            ],
            'payload.location.address' => [
                'sometimes', 'string', 'max:500',
            ],
        ]);

        return DB::transaction(function () use (
            $request,
            $clientUuid,
            $validated
        ) {
            $draft = $request->user()
                ->offlineDrafts()
                ->where('client_uuid', $clientUuid)
                ->lockForUpdate()
                ->firstOrFail();

            if ($draft->report_id !== null) {
                return response()->json(['message' => __('offline.errors.MANAGED_DRAFT')], 409);
            }

            if ($draft->submitted_at !== null) {
                return response()->json([
                    'message' => 'Submitted drafts cannot be edited.',
                ], 409);
            }

            $incomingVersion = (int) $validated['client_version'];
            $storedVersion = (int) $draft->client_version;

            $mergedPayload = array_replace_recursive(
                $draft->payload,
                $validated['payload']
            );

            if ($incomingVersion < $storedVersion) {
                return response()->json([
                    'message' => 'The server has a newer draft version.',
                    'server_version' => $storedVersion,
                ], 409);
            }

            if ($incomingVersion === $storedVersion) {
                if ($mergedPayload === $draft->payload) {
                    return response()->json([
                        'result' => 'unchanged',
                        'data' => $this->formatDraft($draft),
                    ]);
                }

                return response()->json([
                    'message' => 'The version matches but content differs.',
                    'server_version' => $storedVersion,
                ], 409);
            }

            $draft->update([
                'payload' => $mergedPayload,
                'client_version' => $incomingVersion,
                'status' => 'synced',
                'last_synced_at' => now(),
            ]);

            return response()->json([
                'result' => 'updated',
                'data' => $this->formatDraft($draft),
            ]);
        }, 3);
    }

    /**
     * Delete an existing draft belonging to the authenticated user.
     */
    public function destroy(
        Request $request,
        string $clientUuid
    ): Response|JsonResponse {
        return DB::transaction(function () use (
            $request,
            $clientUuid
        ) {
            $draft = $request->user()
                ->offlineDrafts()
                ->where('client_uuid', $clientUuid)
                ->lockForUpdate()
                ->firstOrFail();

            if ($draft->report_id !== null) {
                return response()->json(['message' => __('offline.errors.MANAGED_DRAFT')], 409);
            }

            if ($draft->submitted_at !== null) {
                return response()->json([
                    'message' => 'Submitted drafts cannot be deleted.',
                ], 409);
            }

            $draft->delete();

            return response()->noContent();
        }, 3);
    }
}
