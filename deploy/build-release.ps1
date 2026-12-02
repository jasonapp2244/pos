# Builds a ready-to-upload POS package: release\pos-<date>.zip
# Contains production vendor/ (no dev packages) and the compiled public/build assets,
# so the server needs PHP + MySQL only (no Composer or Node required).
# Usage (from the project folder):  powershell -ExecutionPolicy Bypass -File deploy\build-release.ps1
$ErrorActionPreference = 'Stop'
$root = Split-Path -Parent $PSScriptRoot
Set-Location $root

$stamp = Get-Date -Format 'yyyyMMdd-HHmm'
$outDir = Join-Path $root 'release'
$stage = Join-Path $outDir "pos-$stamp"
$zip = "$stage.zip"

Write-Host '1/4 Building front-end assets...'
npm run build
if ($LASTEXITCODE -ne 0) { throw 'npm run build failed' }

Write-Host '2/4 Copying application files...'
New-Item -ItemType Directory -Force $stage | Out-Null
# Tracked + new (not ignored) files; development-only folders are left out.
$skip = '^(tests|progress|docs|deploy|release)/|^(CLAUDE\.md|playwright\.config\.mjs|phpunit\.xml|start-dev\.bat|package(-lock)?\.json|vite\.config\.js|\.editorconfig|\.gitattributes)$'
$files = git ls-files -co --exclude-standard | Where-Object { $_ -notmatch $skip }
foreach ($f in $files) {
    if (-not (Test-Path -LiteralPath $f -PathType Leaf)) { continue }
    $dest = Join-Path $stage $f
    New-Item -ItemType Directory -Force (Split-Path -Parent $dest) | Out-Null
    Copy-Item -LiteralPath $f -Destination $dest
}
Copy-Item -Recurse (Join-Path $root 'public\build') (Join-Path $stage 'public\build')

Write-Host '3/4 Installing production PHP packages...'
Push-Location $stage
composer install --no-dev --optimize-autoloader --no-interaction --no-progress
$ok = $LASTEXITCODE
Pop-Location
if ($ok -ne 0) { throw 'composer install failed' }
# Leave no local caches or environment behind.
Remove-Item -Force -ErrorAction SilentlyContinue (Join-Path $stage 'bootstrap\cache\*.php'), (Join-Path $stage '.env')

Write-Host '4/4 Zipping...'
if (Test-Path $zip) { Remove-Item -Force $zip }
# Windows tar.exe writes forward-slash zip paths (Compress-Archive in PowerShell 5.1
# writes backslashes, which unpack as broken file names on Linux hosting).
& "$env:SystemRoot\System32\tar.exe" -a -c -f $zip -C $stage .
if ($LASTEXITCODE -ne 0) { throw 'zip failed' }
Remove-Item -Recurse -Force $stage
Write-Host "Done: $zip"
