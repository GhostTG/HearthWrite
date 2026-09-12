# HearthWrite — ping WP-Cron so snapshots + scheduled chapters run on quiet XAMPP.
# Schedule every 5–15 minutes via Task Scheduler (register with hw-cron-register-task.ps1
# so the task uses -WindowStyle Hidden and does not flash a console).
#
# Usage:
#   powershell -File infra\bin\hw-cron-ping.ps1
#   powershell -WindowStyle Hidden -File infra\bin\hw-cron-ping.ps1 -BaseUrl "http://localhost/WordPressWebsite"

param(
    [string]$BaseUrl = ""
)

$ErrorActionPreference = "Stop"
$repo = (Resolve-Path (Join-Path $PSScriptRoot "..\..")).Path

if (-not $BaseUrl) {
    $cfg = Join-Path $repo "infra\config\urls.local.json"
    if (Test-Path $cfg) {
        $json = Get-Content $cfg -Raw | ConvertFrom-Json
        $BaseUrl = [string]$json.base_url
    }
}
if (-not $BaseUrl) {
    $BaseUrl = "http://localhost/WordPressWebsite"
}

$BaseUrl = $BaseUrl.TrimEnd("/")
$url = "$BaseUrl/wp-cron.php?doing_wp_cron=1"
Write-Host "Pinging $url"
try {
    $resp = Invoke-WebRequest -Uri $url -UseBasicParsing -TimeoutSec 120
    Write-Host "OK HTTP $($resp.StatusCode)"
    exit 0
} catch {
    Write-Host "FAIL: $_"
    exit 1
}
