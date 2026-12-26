# Integration Architecture — Educational Articles & Existing Modules

## 1. Educational Articles Integration Contract (Pending External Feature)
The existing Article service does not invoke automatic awards. This section describes an optional future integration. To integrate `+25` civic point awards seamlessly when that module merges into the repository:

1. Have your `EducationalArticle` Eloquent model (or service adapter) implement `App\Contracts\EligibleContributionContract`:
   ```php
   use App\Contracts\EligibleContributionContract;
   use App\Enums\CivicContributionType;
   use App\Services\CivicRewards\EligibleContribution;

   final class EducationalArticle extends Model implements EligibleContributionContract
   {
       public function toEligibleContribution(): EligibleContribution
       {
           return new EligibleContribution(
               userId: (int) $this->author_id,
               type: CivicContributionType::ApprovedArticle,
               reference: (string) $this->uuid,
               isApproved: $this->status === 'approved' && $this->published_at !== null,
               approvedByAdminId: $this->approved_by,
               reason: 'Approved & published educational article.',
           );
       }
   }
   ```
2. Inside the administrator article-approval controller/service action, inject `App\Services\CivicRewards\CivicPointService` and call:
   ```php
   $civicPointService->awardApprovedContribution($article, $admin, 'Approved civic rights article.');
   ```
3. When an article is unpublished or retracted after review, locate its approval record by `(contribution_type = 'approved_article', contribution_reference = $article->uuid)` and call:
   ```php
   $civicPointService->invalidateContribution($approval, $admin, 'Article unpublished or retracted.');
   ```
4. No changes to `CivicPointService`, `BadgeEvaluationService`, migrations, or `/my-contributions` UI are needed when the Educational Articles module arrives—transactions, badges (`Knowledge Contributor`, `Community Supporter`, etc.), notifications, and admin audit events work automatically.

## 2. Reused Shared Modules
- **Reports & Follow-Ups:** Extends existing `report_follow_ups` additively (`approval_status`, `useful_approved_at`, `useful_approved_by`, `approval_reason`) and integrates inline admin approval controls inside `resources/views/admin/reports/partials/_case-tracking.blade.php` and `CaseTrackingService::project()`.
- **Public Case Summaries & Suppression:** `IncidentHeatmapService` builds strictly on `App\Models\PublicCaseSummary::publiclyVisible()`, `App\Support\Bangladesh`, and `App\Support\BangladeshGeo`, while applying a `>= 5` minimum threshold and single-complement suppression. The integrated map recomputes each request so report moderation changes take effect even when no summary is saved.
- **Admin Audit Log & Auth:** Uses `AdminAuditEvent` and `AdminAuditLogQuery` with registered actions under `civic_points.*` and `civic_rewards` localization keys synced with `AdminIntegrationTest`.
