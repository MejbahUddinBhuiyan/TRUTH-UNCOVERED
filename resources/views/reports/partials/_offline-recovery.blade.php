<aside class="rounded-2xl border border-amber-200 bg-amber-50 p-5 text-sm text-slate-700" data-offline-recovery>
    <a href="{{ url('/offline-report.html?view=drafts') }}" class="font-bold text-[#07655d]" data-offline-recovery-link>
        {{ app()->getLocale() === 'bn' ? 'এই ডিভাইসের অপেক্ষমাণ অফলাইন রিপোর্ট খুলুন' : 'Open pending offline reports on this device' }}
    </a>
    <p class="mt-2" data-offline-pending-count role="status" aria-live="polite">
        {{ app()->getLocale() === 'bn' ? 'স্থানীয় রিপোর্টের অবস্থা দেখতে পুনরুদ্ধার ওয়ার্কস্পেস খুলুন। সংরক্ষিত খসড়া নিজে থেকে জমা হয় না।' : 'Open the recovery workspace to check local reports. Saved drafts are never submitted automatically.' }}
    </p>
    <p class="mt-2" data-recovery-notice role="status" aria-live="polite" hidden></p>
</aside>
