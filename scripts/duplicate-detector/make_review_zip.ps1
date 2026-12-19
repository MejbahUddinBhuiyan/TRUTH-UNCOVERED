<#
  Builds review\truth-uncovered-duplicate-detector-final-review.zip from an explicit allowlist.
  Run from the repo root AFTER your tests and screenshots are done:
    powershell -ExecutionPolicy Bypass -File scripts\duplicate-detector\make_review_zip.ps1
  Review the printed inventory before sending the ZIP.
#>
$ErrorActionPreference = 'Stop'
$root = (Get-Location).Path
if (-not (Test-Path (Join-Path $root 'artisan'))) { throw 'Run from the project root.' }

$allow = @(
  'config/duplicate_detection.php','routes/duplicates.php','bootstrap/providers.php',
  'app/Providers/DuplicateDetectionServiceProvider.php','app/Observers/ReportDuplicateObserver.php',
  'app/Jobs/DetectDuplicateReportsJob.php','app/Services/DuplicateDetection','app/Exceptions/DuplicateDetection',
  'app/Models/DuplicateDetectionRun.php','app/Models/DuplicateReportMatch.php','app/Models/DuplicateReportLink.php','app/Models/DuplicateReviewEvent.php',
  'app/Http/Controllers/Admin/DuplicateReportController.php','app/Http/Requests/Admin/DuplicateDecisionRequest.php','app/Http/Middleware/DuplicateReviewHeaders.php',
  'app/Console/Commands/DuplicatesAnalyze.php','app/Console/Commands/DuplicatesBackfill.php',
  'database/migrations/2026_12_12_100000_create_duplicate_detection_tables.php','database/migrations/2026_12_12_100100_create_duplicate_review_tables.php',
  'database/factories/DuplicateDetectionRunFactory.php','database/factories/DuplicateReportMatchFactory.php','database/seeders/DuplicateDemoSeeder.php',
  'resources/views/admin/duplicates','lang/en/duplicates.php','lang/bn/duplicates.php',
  'tests/Feature/DuplicateDetection','docs/duplicate-detector','scripts/duplicate-detector','INSTALL.ps1',
  'ai-service/app','ai-service/tests','ai-service/scripts','ai-service/data','ai-service/requirements.txt','ai-service/requirements-dev.txt',
  'ai-service/.env.example','ai-service/README.md','ai-service/pytest.ini','ai-service/ruff.toml'
)
$excludeRx = '(\\|/)(__pycache__|\.pytest_cache|\.ruff_cache|\.venv|\.cache|node_modules|vendor)(\\|/)|\.pyc$|(^|\\|/)\.env$|\.sqlite$|\.log$'

$stage = Join-Path $env:TEMP ("dup-review-" + [guid]::NewGuid())
New-Item -ItemType Directory -Path $stage | Out-Null
$inventory = @()
foreach ($item in $allow) {
  $full = Join-Path $root $item
  if (-not (Test-Path $full)) { Write-Warning "missing (skipped): $item"; continue }
  $files = if ((Get-Item $full).PSIsContainer) { Get-ChildItem $full -Recurse -File } else { Get-Item $full }
  foreach ($f in $files) {
    $rel = $f.FullName.Substring($root.Length).TrimStart('\','/')
    if ($rel -match $excludeRx) { continue }
    $dest = Join-Path $stage $rel
    New-Item -ItemType Directory -Force -Path (Split-Path $dest) | Out-Null
    Copy-Item $f.FullName $dest
    $inventory += $rel
  }
}

# secret scan on staged text files
$hits = Get-ChildItem $stage -Recurse -File | Select-String -Pattern 'INTERNAL_API_KEY=(?!change-me)\S+|DUPLICATE_AI_KEY=(?!change-me)\S+|APP_KEY=base64|DB_PASSWORD=\S+' -ErrorAction SilentlyContinue
if ($hits) { $hits | ForEach-Object { Write-Warning "possible secret: $($_.Path):$($_.LineNumber)" }; throw 'Secret-like text found. Fix it and rerun.' }

$inventory | Sort-Object | Set-Content (Join-Path $stage 'FILE_INVENTORY.txt')
git diff --stat | Set-Content (Join-Path $stage 'GIT_CHANGE_SUMMARY.txt')
git status --short | Add-Content (Join-Path $stage 'GIT_CHANGE_SUMMARY.txt')

New-Item -ItemType Directory -Force -Path (Join-Path $root 'review') | Out-Null
$zip = Join-Path $root 'review\truth-uncovered-duplicate-detector-final-review.zip'
if (Test-Path $zip) { Remove-Item $zip }
Compress-Archive -Path (Join-Path $stage '*') -DestinationPath $zip
Remove-Item $stage -Recurse -Force

# verify
Add-Type -AssemblyName System.IO.Compression.FileSystem
$z = [IO.Compression.ZipFile]::OpenRead($zip); $count = $z.Entries.Count; $z.Dispose()
Write-Host "ZIP created with $count entries: $zip"
Write-Host ("SHA-256: " + (Get-FileHash $zip -Algorithm SHA256).Hash)
Write-Host 'Add by hand before sending: sanitized test logs and fictional screenshots (put them in docs\duplicate-detector\ first, then rerun).'
