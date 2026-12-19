@extends('layouts.site')

@section('title', __('legal.notifications.title').' — Truth Uncovered')

@section('content')
<section class="mx-auto max-w-3xl px-5 py-16">
    <div class="rounded-2xl border border-slate-200 bg-white p-8 shadow-sm">
        <h1 class="text-2xl font-extrabold text-[#102f3a]">{{ __('legal.notifications.unavailable_title') }}</h1>
        <p class="mt-3 leading-7 text-slate-600">{{ __('legal.notifications.unavailable_body') }}</p>
        <a href="{{ route('legal.notifications.index') }}" class="mt-6 inline-flex min-h-11 items-center rounded-xl bg-[#07655d] px-5 py-3 text-sm font-bold text-white hover:bg-[#054f49]">{{ __('legal.notifications.back') }}</a>
    </div>
</section>
@endsection
