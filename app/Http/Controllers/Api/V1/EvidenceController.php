<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Evidence\StoreEvidenceRequest;
use App\Http\Resources\Evidence\EvidenceResource;
use App\Models\EvidenceItem;
use App\Models\Report;
use App\Services\Evidence\EvidenceVaultService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * REST API of the Encrypted Evidence Vault (Member-2). Sanctum Bearer token.
 */
class EvidenceController extends Controller
{
    public function __construct(
        private readonly EvidenceVaultService $vault,
    ) {}

    public function index(Report $report): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', [EvidenceItem::class, $report]);

        $items = EvidenceItem::query()
            ->forReport($report)
            ->with('report')
            ->latest()
            ->latest('id')
            ->get();

        return EvidenceResource::collection($items);
    }

    /**
     * multipart/form-data: file (required), description (optional).
     * Optional header "Idempotency-Key: <uuid>" makes retries safe:
     * 201 on first upload, 200 with the same item on a repeat.
     */
    public function store(StoreEvidenceRequest $request, Report $report): JsonResponse
    {
        Gate::authorize('create', [EvidenceItem::class, $report]);

        $item = $this->vault->store(
            $report,
            $request->user(),
            $request->file('file'),
            $request->validated('description'),
            $request->validated('idempotency_key'),
            'api',
        );

        $item->setRelation('report', $report);

        return (new EvidenceResource($item))
            ->additional([
                'message' => $item->wasRecentlyCreated
                    ? __('evidence.flash.uploaded')
                    : __('evidence.flash.duplicate'),
            ])
            ->response()
            ->setStatusCode($item->wasRecentlyCreated ? 201 : 200);
    }

    public function show(EvidenceItem $evidence): EvidenceResource
    {
        Gate::authorize('view', $evidence);

        return new EvidenceResource($evidence->load('report'));
    }

    public function preview(Request $request, EvidenceItem $evidence): StreamedResponse
    {
        Gate::authorize('view', $evidence);

        return $this->vault->previewResponse($evidence, $request->user(), 'api');
    }

    public function download(Request $request, EvidenceItem $evidence): StreamedResponse
    {
        Gate::authorize('download', $evidence);

        return $this->vault->downloadResponse($evidence, $request->user(), 'api');
    }

    public function destroy(Request $request, EvidenceItem $evidence): JsonResponse
    {
        Gate::authorize('delete', $evidence);

        $this->vault->delete($evidence, $request->user(), 'api');

        return response()->json(['message' => __('evidence.flash.deleted')]);
    }
}
