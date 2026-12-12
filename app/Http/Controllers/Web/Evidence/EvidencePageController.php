<?php

namespace App\Http\Controllers\Web\Evidence;

use App\Http\Controllers\Controller;
use App\Http\Requests\Evidence\StoreEvidenceRequest;
use App\Models\EvidenceItem;
use App\Models\Report;
use App\Policies\EvidenceItemPolicy;
use App\Services\Evidence\EvidenceVaultService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Bilingual web pages of the Encrypted Evidence Vault (Member-2).
 *
 * Uploads are a plain multipart POST to the same service the API uses.
 * (No Livewire temporary uploads, which would write plaintext copies.)
 */
class EvidencePageController extends Controller
{
    public function __construct(
        private readonly EvidenceVaultService $vault,
    ) {}

    public function index(Request $request, Report $report): View
    {
        Gate::authorize('viewAny', [EvidenceItem::class, $report]);

        $items = EvidenceItem::query()
            ->forReport($report)
            ->latest()
            ->latest('id')
            ->get();

        $user = $request->user();

        return view('evidence.index', [
            'report' => $report,
            'items' => $items,
            'canUpload' => $user->can('create', [EvidenceItem::class, $report]),
            'isOpen' => in_array($report->status, EvidenceItemPolicy::OPEN_STATUSES, true),
            'accept' => $this->vault->inspector()->acceptAttribute(),
            'limits' => $this->vault->inspector()->limitsInMb(),
            'maxItems' => (int) config('evidence.max_items_per_report', 20),
            'idempotencyKey' => (string) Str::uuid(),
        ]);
    }

    public function store(StoreEvidenceRequest $request, Report $report): RedirectResponse
    {
        Gate::authorize('create', [EvidenceItem::class, $report]);

        $item = $this->vault->store(
            $report,
            $request->user(),
            $request->file('file'),
            $request->validated('description'),
            $request->validated('idempotency_key'),
            'web',
        );

        return redirect()
            ->route('evidence.index', $report)
            ->with('status', $item->wasRecentlyCreated
                ? __('evidence.flash.uploaded')
                : __('evidence.flash.duplicate'));
    }

    public function show(Request $request, EvidenceItem $evidence): View
    {
        Gate::authorize('view', $evidence);

        $evidence->load(['report', 'accessLogs.user']);

        return view('evidence.show', [
            'item' => $evidence,
            'report' => $evidence->report,
            'canDelete' => $request->user()->can('delete', $evidence),
            'viewer' => $request->user(),
        ]);
    }

    public function preview(Request $request, EvidenceItem $evidence): StreamedResponse
    {
        Gate::authorize('view', $evidence);

        return $this->vault->previewResponse($evidence, $request->user(), 'web');
    }

    public function download(Request $request, EvidenceItem $evidence): StreamedResponse
    {
        Gate::authorize('download', $evidence);

        return $this->vault->downloadResponse($evidence, $request->user(), 'web');
    }

    public function destroy(Request $request, EvidenceItem $evidence): RedirectResponse
    {
        Gate::authorize('delete', $evidence);

        $report = $evidence->report;
        $this->vault->delete($evidence, $request->user(), 'web');

        return redirect()
            ->route('evidence.index', $report)
            ->with('status', __('evidence.flash.deleted'));
    }
}
