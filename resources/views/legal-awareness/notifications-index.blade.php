@extends('layouts.site')

@section('title', __('legal.notifications.title').' — Truth Uncovered')

@section('content')
<section class="mx-auto max-w-4xl px-5 py-10">
    <h1 class="text-3xl font-extrabold text-[#102f3a]">{{ __('legal.notifications.title') }}</h1>
    <p class="mt-2 text-slate-600">{{ __('legal.notifications.intro') }}</p>

    <div class="mt-8 space-y-4">
        @forelse ($notifications as $notification)
            <article class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm {{ $notification->read_at ? 'opacity-75' : 'border-l-4 border-l-[#07655d]' }}">
                <p class="font-bold text-[#102f3a]">{{ __('legal.notifications.article_published') }}</p>
                <p class="mt-1 text-xs text-slate-500">{{ $notification->created_at?->timezone('Asia/Dhaka')->format('d M Y, H:i') }}</p>
                <div class="mt-4 flex flex-wrap gap-3">
                    <a href="{{ route('legal.notifications.open', $notification->getKey()) }}" class="inline-flex min-h-11 items-center rounded-xl bg-[#07655d] px-4 py-2 text-sm font-bold text-white hover:bg-[#054f49]">{{ __('legal.notifications.open_article') }}</a>
                    @unless ($notification->read_at)
                        <form method="POST" action="{{ route('legal.notifications.read', $notification->getKey()) }}">
                            @csrf
                            <button type="submit" class="min-h-11 rounded-xl border border-slate-300 px-4 py-2 text-sm font-bold text-slate-700 hover:bg-slate-50">{{ __('legal.notifications.mark_read') }}</button>
                        </form>
                    @endunless
                </div>
            </article>
        @empty
            <p class="rounded-2xl border border-slate-200 bg-white p-8 text-slate-600">{{ __('legal.notifications.empty') }}</p>
        @endforelse
    </div>
    {{ $notifications->links() }}
</section>
@endsection
