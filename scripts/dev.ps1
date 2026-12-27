# Start both ENEB backend (PHP 8.3 API on :8080) and frontend (Vite on :5173)
$ErrorActionPreference = "Stop"

$root = Split-Path -Parent $PSScriptRoot
$php = (Get-Command php -ErrorAction SilentlyContinue | Select-Object -ExpandProperty Source)
if (-not $php) {
    $wingetPhp = "$env:LOCALAPPDATA\Microsoft\WinGet\Packages\PHP.PHP.8.3_Microsoft.Winget.Source_8wekyb3d8bbwe\php.exe"
    if (Test-Path $wingetPhp) {
        $php = $wingetPhp
    } else {
        throw "PHP 8.3 executable not found. Add php.exe to PATH."
    }
}

$dbPath = Join-Path $root "backend\database\marketplace.sqlite"
if (-not (Test-Path $dbPath)) {
    Write-Host "Initializing SQLite database..." -ForegroundColor Cyan
    & $php (Join-Path $root "backend\bin\init-db.php") --fresh
}

Write-Host "Starting PHP 8.3 REST API at http://127.0.0.1:8080 ..." -ForegroundColor Green
$apiProc = Start-Process -FilePath $php -ArgumentList "-S", "127.0.0.1:8080", "-t", "$root\backend\public", "$root\backend\public\router.php" -PassThru -NoNewWindow

try {
    Write-Host "Starting Vite React dev server at http://localhost:5173 ..." -ForegroundColor Green
    Push-Location (Join-Path $root "frontend")
    npm.cmd run dev
} finally {
    Pop-Location
    if ($apiProc -and -not $apiProc.HasExited) {
        Stop-Process -Id $apiProc.Id -Force -ErrorAction SilentlyContinue
    }
}
