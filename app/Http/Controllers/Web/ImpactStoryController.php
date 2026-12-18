<?php

namespace App\Http\Controllers\Web;

use App\Enums\ReportCategory;
use App\Http\Controllers\Controller;
use App\Models\CaseOutcome;
use App\Models\ImpactStory;
use App\Models\PublicCaseSummary;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

/** Public Impact Stories. Only publicly visible stories are ever queried. */
class ImpactStoryController extends Controller
{
    /** Short, revalidated caching so withdrawn stories disappear promptly. */
    private const CACHE = 'private, no-store, max-age=0, must-revalidate';

    public function index(Request $request): Response
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'category' => ['nullable', Rule::in(ReportCategory::values())],
            'location' => ['nullable', 'string', 'max:120'],
            'outcome_type' => ['nullable', Rule::in(CaseOutcome::TYPES)],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);

        $query = ImpactStory::query()->publiclyVisible()->with('caseOutcome:id,outcome_type,outcome_date');
        if (filled($filters['search'] ?? null)) {
            $pattern = '%'.trim($filters['search']).'%';
            $query->where(fn ($q) => $q->where('title_en', 'like', $pattern)->orWhere('title_bn', 'like', $pattern)
                ->orWhere('summary_en', 'like', $pattern)->orWhere('summary_bn', 'like', $pattern));
        }
        if (filled($filters['category'] ?? null)) {
            $query->where('category', $filters['category']);
        }
        if (filled($filters['location'] ?? null)) {
            $query->where(fn ($q) => $q->where('location_en', $filters['location'])->orWhere('location_bn', $filters['location']));
        }
        if (filled($filters['outcome_type'] ?? null)) {
            $query->whereHas('caseOutcome', fn ($q) => $q->where('outcome_type', $filters['outcome_type']));
        }
        if (filled($filters['from'] ?? null)) {
            $query->where('published_at', '>=', Carbon::parse($filters['from'])->startOfDay());
        }
        if (filled($filters['to'] ?? null)) {
            $query->where('published_at', '<', Carbon::parse($filters['to'])->addDay()->startOfDay());
        }

        $locationColumn = app()->getLocale() === 'bn' ? 'location_bn' : 'location_en';

        $stories = $query->orderByDesc('published_at')->orderByDesc('id')->paginate(9)->withQueryString();
        $stories->setCollection($stories->getCollection()->filter(fn (ImpactStory $story) => hash_equals((string) $story->approved_hash, $story->computeContentHash()))->values());

        return response()->view('impact-stories.index', [
            'stories' => $stories,
            'filters' => $filters,
            'locations' => ImpactStory::query()->publiclyVisible()->whereNotNull($locationColumn)->distinct()->orderBy($locationColumn)->pluck($locationColumn),
        ])->header('Cache-Control', self::CACHE);
    }

    public function show(string $slug): Response
    {
        $story = ImpactStory::query()->publiclyVisible()->where('slug', $slug)->with('caseOutcome:id,outcome_type,outcome_date,public_summary_en,public_summary_bn')->first();
        // Defence in depth: recompute the hash so content changed outside the
        // application (e.g. a direct database edit) is never shown publicly.
        abort_if($story === null || ! hash_equals((string) $story->approved_hash, $story->computeContentHash()), 404);

        $related = ImpactStory::query()->publiclyVisible()->whereKeyNot($story->getKey())
            ->where('category', $story->category)->orderByDesc('published_at')->limit(3)->get()
            ->filter(fn (ImpactStory $related) => hash_equals((string) $related->approved_hash, $related->computeContentHash()));

        // Link only to an approved, currently visible public summary — never to the private report.
        $reference = $story->report?->reference;
        $publicSummary = $reference ? PublicCaseSummary::query()->publiclyVisible()->where('reference', $reference)->first() : null;

        return response()->view('impact-stories.show', [
            'story' => $story,
            'related' => $related,
            'publicSummary' => $publicSummary,
            'canonical' => route('impact-stories.show', $story->slug),
        ])->header('Cache-Control', self::CACHE);
    }
}
