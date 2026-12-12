# Builds review/truth-uncovered-anonymous-verification-final-review.zip from an
# explicit ALLOWLIST (Member-3). Never includes .env, keys, vendor, node_modules,
# .git, storage, NID images or database dumps.
# Run from the project root:  powershell -ExecutionPolicy Bypass -File scripts\anonymous-verification-review-zip.ps1

$ErrorActionPreference = 'Stop'
$root = (Get-Location).Path
$out = Join-Path $root 'review\truth-uncovered-anonymous-verification-final-review.zip'
$staging = Join-Path $env:TEMP ('tu-review-' + [guid]::NewGuid())

$allow = @(
  'app\Enums\CitizenVerificationStatus.php',
  'app\Exceptions\CitizenVerification',
  'app\Http\Controllers\Web\CitizenVerification',
  'app\Http\Controllers\Admin\CitizenVerificationReviewController.php',
  'app\Http\Controllers\Api\V1\CitizenVerificationController.php',
  'app\Http\Requests\CitizenVerification',
  'app\Http\Resources\CitizenVerification',
  'app\Models\CitizenVerificationRequest.php',
  'app\Models\CitizenVerificationDocument.php',
  'app\Models\CitizenVerificationEvent.php',
  'app\Models\User.php',
  'app\Notifications\CitizenVerificationStatusChanged.php',
  'app\Policies\CitizenVerificationRequestPolicy.php',
  'app\Providers\CitizenVerificationServiceProvider.php',
  'app\Services\CitizenVerification',
  'app\Services\Evidence\EvidenceKeyring.php',
  'app\Services\Reports\ReportService.php',
  'app\Services\AdminAuditLogQuery.php',
  'app\Console\Commands\VerificationKeyCommand.php',
  'app\Console\Commands\VerificationPurgeDocumentsCommand.php',
  'bootstrap\providers.php',
  'config\citizen_verification.php',
  'database\migrations\2026_12_12_100100_add_citizen_verification_to_users_table.php',
  'database\migrations\2026_12_12_100200_create_citizen_verification_requests_table.php',
  'database\migrations\2026_12_12_100300_create_citizen_verification_documents_table.php',
  'database\migrations\2026_12_12_100400_create_citizen_verification_events_table.php',
  'database\factories\CitizenVerificationRequestFactory.php',
  'database\seeders\CitizenVerificationDemoSeeder.php',
  'resources\views\citizen\verification',
  'resources\views\admin\citizen-verification',
  'resources\views\components\verified-citizen-badge.blade.php',
  'resources\views\reports\partials\_form.blade.php',
  'resources\views\public-reports\show.blade.php',
  'resources\views\dashboard.blade.php',
  'resources\views\layouts\admin.blade.php',
  'lang\en\verification.php', 'lang\bn\verification.php',
  'lang\en\admin.php', 'lang\bn\admin.php',
  'lang\en\report_making.php', 'lang\bn\report_making.php',
  'routes\verification_web.php', 'routes\verification_api.php',
  'routes\web.php', 'routes\api.php', 'routes\console.php',
  'tests\Feature\CitizenVerification', 'tests\Unit\CitizenVerification',
  'docs\anonymous-reporting-verification',
  'composer.json', 'composer.lock', 'package.json', 'package-lock.json',
  '.env.example', 'phpunit.xml'
)

New-Item -ItemType Directory -Path $staging | Out-Null
foreach ($item in $allow) {
  $src = Join-Path $root $item
  if (-not (Test-Path $src)) { Write-Warning "Missing: $item"; continue }
  $dest = Join-Path $staging $item
  New-Item -ItemType Directory -Path (Split-Path $dest) -Force | Out-Null
  Copy-Item $src $dest -Recurse -Force
}

# Safety net: refuse if anything sensitive slipped in.
$bad = Get-ChildItem $staging -Recurse -File | Where-Object { $_.Name -in @('.env') -or $_.Extension -in @('.tuid','.tuev','.sql','.sqlite','.log') }
if ($bad) { Remove-Item $staging -Recurse -Force; throw "Sensitive file found: $($bad[0].FullName)" }

git diff --stat origin/feature/admin-verification-panel | Out-File (Join-Path $staging 'GIT_CHANGE_SUMMARY.txt') -Encoding utf8
Get-ChildItem $staging -Recurse -File | ForEach-Object { $_.FullName.Substring($staging.Length + 1) } | Out-File (Join-Path $staging 'FILE_INVENTORY.txt') -Encoding utf8

New-Item -ItemType Directory -Path (Split-Path $out) -Force | Out-Null
if (Test-Path $out) { Remove-Item $out }
Compress-Archive -Path (Join-Path $staging '*') -DestinationPath $out
Remove-Item $staging -Recurse -Force

$zip = Get-Item $out
Write-Host "Created $($zip.FullName)  ($([math]::Round($zip.Length / 1KB)) KB)"
Write-Host "SHA-256: $((Get-FileHash $out -Algorithm SHA256).Hash)"
Expand-Archive $out -DestinationPath (Join-Path $env:TEMP 'tu-review-check') -Force
Write-Host 'Archive opens successfully.'
