<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\EmailNotification;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Read-only delivery log. Shows no message bodies, no full addresses and no secrets. */
class EmailNotificationController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $request->validate([
            'status' => ['nullable', Rule::in(EmailNotification::STATUSES)],
            'event' => ['nullable', Rule::in(EmailNotification::EVENTS)],
        ]);

        $notifications = EmailNotification::query()
            ->with(['user:id,email', 'report:id,uuid,reference'])
            ->when($filters['status'] ?? null, fn ($q, $status) => $q->where('status', $status))
            ->when($filters['event'] ?? null, fn ($q, $event) => $q->where('event', $event))
            ->latest('created_at')->latest('id')
            ->paginate(20)->withQueryString();

        $counts = EmailNotification::query()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');

        return view('admin.email-notifications.index', [
            'notifications' => $notifications,
            'filters' => $filters,
            'counts' => $counts,
            'brevoEnabled' => (bool) config('services.brevo.enabled'),
            'brevoConfigured' => filled(config('services.brevo.key')) && filled(config('services.brevo.sender_email')),
        ]);
    }

    public static function maskEmail(?string $email): string
    {
        if (blank($email) || ! str_contains((string) $email, '@')) {
            return '—';
        }
        [$local, $domain] = explode('@', (string) $email, 2);

        return mb_substr($local, 0, 1).str_repeat('•', max(2, min(6, mb_strlen($local) - 1))).'@'.$domain;
    }
}
