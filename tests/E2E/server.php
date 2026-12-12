<?php

use App\Models\OfflineDraft;
use App\Models\PublicCaseSummary;
use App\Models\Report;
use Illuminate\Http\Request;

$root = dirname(__DIR__, 2);
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
if (! is_string($path)) {
    http_response_code(400);
    exit;
}

// These source/test mappings exist only in this isolated test router.
if (preg_match('#^/resources/js/offline/([a-z-]+\.js)$#', $path, $match)) {
    $file = $root.'/resources/js/offline/'.$match[1];
    if (is_file($file)) {
        header('Content-Type: text/javascript; charset=UTF-8');
        readfile($file);
        exit;
    }
}
if (in_array($path, ['/tests/Browser/offline-storage.html', '/tests/Browser/offline-dashboard.html'], true)) {
    header('Content-Type: text/html; charset=UTF-8');
    readfile($root.$path);
    exit;
}
if (preg_match('#^/public/(offline-report\.css|offline-dashboard\.css|icons/icon-(?:192|512)\.png)$#', $path, $match)) {
    header('Content-Type: '.(str_ends_with($path, '.css') ? 'text/css' : 'image/png'));
    readfile($root.'/public/'.$match[1]);
    exit;
}
$static = realpath($root.'/public'.$path);
if ($path !== '/' && $static !== false && str_starts_with($static, realpath($root.'/public').DIRECTORY_SEPARATOR) && is_file($static)) {
    return false;
}

$app = require __DIR__.'/bootstrap.php';
if ($path === '/__e2e/unavailable') {
    http_response_code(503);
    header('Content-Type: text/plain; charset=UTF-8');
    echo 'Fictional server unavailability for isolated browser testing.';
    exit;
}
if ($path === '/__e2e/ready') {
    header('Content-Type: application/json');
    echo json_encode(['ready' => true, 'database' => 'isolated SQLite']);
    exit;
}
if ($path === '/__e2e/state') {
    if (! hash_equals((string) getenv('TU_E2E_CONTROL'), (string) ($_SERVER['HTTP_X_E2E_KEY'] ?? ''))) {
        http_response_code(403);
        exit;
    }
    header('Content-Type: application/json');
    header('Cache-Control: private, no-store');
    echo json_encode([
        'reports' => Report::query()->withCount('evidenceItems')->get()->map(fn (Report $report) => [
            'uuid' => $report->uuid, 'reference' => $report->reference, 'status' => $report->status->value,
            'client_draft_uuid' => $report->client_draft_uuid, 'user_id' => (string) $report->user_id,
            'evidence_count' => $report->evidence_items_count,
        ]),
        'offline_drafts' => OfflineDraft::query()->get(['client_uuid', 'client_version', 'status', 'submitted_at']),
        'public_summary_count' => PublicCaseSummary::query()->count(),
    ], JSON_THROW_ON_ERROR);
    exit;
}

$app->handleRequest(Request::capture());
