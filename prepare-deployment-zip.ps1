# ==============================================================================
# InstaReach Cold Engine - Automated Production Deployment Packager
# ==============================================================================

$projectDir = $PSScriptRoot
if (-not $projectDir) { $projectDir = Get-Location }

$zipPath = Join-Path $projectDir "email_outreach_production.zip"

Write-Host "🧹 Step 1: Cleaning local caches, debug logs, and temporary files..." -ForegroundColor Cyan

# 1. Clean logs and remove prospect/debug data
Get-ChildItem -Path "$projectDir\storage\logs" -Filter "*.log" -ErrorAction SilentlyContinue | Remove-Item -Force
New-Item -ItemType File -Force -Path "$projectDir\storage\logs\laravel.log" | Out-Null

# 2. Clean compiled views, cache data and bootstrap cache
Get-ChildItem -Path "$projectDir\storage\framework\views" -Filter "*.php" -ErrorAction SilentlyContinue | Remove-Item -Force
Get-ChildItem -Path "$projectDir\bootstrap\cache" -Filter "*.php" -ErrorAction SilentlyContinue | Remove-Item -Force
Remove-Item -Force -ErrorAction SilentlyContinue "$projectDir\.phpunit.result.cache"
Remove-Item -Force -ErrorAction SilentlyContinue "$projectDir\database\database.sqlite"
Remove-Item -Force -ErrorAction SilentlyContinue $zipPath

Write-Host "📦 Step 2: Packaging clean production files into email_outreach_production.zip..." -ForegroundColor Cyan

$stagingDir = Join-Path $env:TEMP "outreach_deploy_staging_$(Get-Random)"
if (Test-Path $stagingDir) { Remove-Item -Recurse -Force $stagingDir }
New-Item -ItemType Directory -Force -Path $stagingDir | Out-Null

$excludeItems = @(
    "vendor",
    ".git",
    ".env",
    ".env.testing",
    "node_modules",
    "email_outreach_production.zip",
    "prepare-deployment-zip.ps1",
    ".phpunit.result.cache"
)

# Copy files to staging
Get-ChildItem -Path $projectDir | Where-Object { $excludeItems -notcontains $_.Name } | ForEach-Object {
    Copy-Item -Path $_.FullName -Destination $stagingDir -Recurse -Force
}

# Clean any cache inside staging
Get-ChildItem -Path "$stagingDir\bootstrap\cache" -Filter "*.php" -ErrorAction SilentlyContinue | Remove-Item -Force
Get-ChildItem -Path "$stagingDir\storage\framework\views" -Filter "*.php" -ErrorAction SilentlyContinue | Remove-Item -Force
Get-ChildItem -Path "$stagingDir\storage\logs" -Filter "*.log" -ErrorAction SilentlyContinue | Remove-Item -Force
New-Item -ItemType File -Force -Path "$stagingDir\storage\logs\laravel.log" | Out-Null

# Compress staging directory
if (Test-Path $zipPath) { Remove-Item -Force $zipPath }
Compress-Archive -Path "$stagingDir\*" -DestinationPath $zipPath -CompressionLevel Optimal -Force

# Clean up staging
Remove-Item -Recurse -Force $stagingDir -ErrorAction SilentlyContinue

$zipSize = [math]::Round((Get-Item $zipPath).Length / 1MB, 2)
Write-Host "✅ SUCCESS! Clean production ZIP generated at:" -ForegroundColor Green
Write-Host "   $zipPath ($zipSize MB)" -ForegroundColor Yellow
Write-Host "👉 You can now directly upload this ZIP to Hostinger File Manager." -ForegroundColor Green
