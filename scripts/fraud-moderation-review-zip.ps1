$ErrorActionPreference = 'Stop'

$repoRoot = Split-Path -Parent $PSScriptRoot
$outDir = Join-Path $repoRoot 'review'
$zipPath = Join-Path $outDir 'truth-uncovered-fraud-spam-moderation-final-review.zip'

if (-not (Test-Path $outDir)) {
    New-Item -ItemType Directory -Path $outDir | Out-Null
}

if (Test-Path $zipPath) {
    Remove-Item $zipPath -Force
}

$includePaths = @(
    'app',
    'bootstrap',
    'config',
    'database',
    'docs/fraud-spam-moderation',
    'lang',
    'public/build',
    'resources',
    'routes',
    'scripts/fraud-moderation-review-zip.ps1',
    'tests',
    'composer.json',
    'composer.lock',
    'package.json',
    'phpunit.xml',
    'vite.config.js'
)

$staging = Join-Path $env:TEMP ('tu-mod-review-' + [guid]::NewGuid().ToString('N'))
New-Item -ItemType Directory -Path $staging | Out-Null

try {
    foreach ($rel in $includePaths) {
        $src = Join-Path $repoRoot $rel
        if (-not (Test-Path $src)) {
            continue
        }

        $dest = Join-Path $staging $rel
        $destParent = Split-Path -Parent $dest
        if (-not (Test-Path $destParent)) {
            New-Item -ItemType Directory -Path $destParent -Force | Out-Null
        }

        if ((Get-Item $src).PSIsContainer) {
            Copy-Item -Path $src -Destination $dest -Recurse -Force
        } else {
            Copy-Item -Path $src -Destination $dest -Force
        }
    }

    Compress-Archive -Path (Join-Path $staging '*') -DestinationPath $zipPath -CompressionLevel Optimal
    $hash = (Get-FileHash -Path $zipPath -Algorithm SHA256).Hash
    $sizeKb = [Math]::Round((Get-Item $zipPath).Length / 1KB, 2)

    Write-Host "Review ZIP created: $zipPath"
    Write-Host "Size: ${sizeKb} KB"
    Write-Host "SHA256: $hash"
} finally {
    if (Test-Path $staging) {
        Remove-Item $staging -Recurse -Force
    }
}
