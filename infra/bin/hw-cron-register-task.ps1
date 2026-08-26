# Register a Windows Scheduled Task that pings WP-Cron every 5 minutes.
# Run once elevated (or as your user):
#   powershell -ExecutionPolicy Bypass -File infra\bin\hw-cron-register-task.ps1
#
# Remove later:
#   Unregister-ScheduledTask -TaskName 'HearthWrite-WP-Cron' -Confirm:$false

param(
    [string]$TaskName = "HearthWrite-WP-Cron",
    [string]$BaseUrl = "",
    [int]$IntervalMinutes = 5
)

$ErrorActionPreference = "Stop"
$repo = (Resolve-Path (Join-Path $PSScriptRoot "..\..")).Path
$ping = Join-Path $PSScriptRoot "hw-cron-ping.ps1"

if (-not (Test-Path $ping)) {
    throw "Missing $ping"
}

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

$arg = "-NoProfile -WindowStyle Hidden -ExecutionPolicy Bypass -File `"$ping`" -BaseUrl `"$BaseUrl`""
$action = New-ScheduledTaskAction -Execute "powershell.exe" -Argument $arg -WorkingDirectory $repo
# Windows rejects TimeSpan.MaxValue for RepetitionDuration — use ~10 years.
$repeatFor = New-TimeSpan -Days 3650
$trigger = New-ScheduledTaskTrigger -Once -At (Get-Date).AddMinutes(1) -RepetitionInterval (New-TimeSpan -Minutes $IntervalMinutes) -RepetitionDuration $repeatFor
# Hidden console: WindowStyle Hidden on powershell.exe. Avoid interactive flash on the desktop.
$settings = New-ScheduledTaskSettingsSet -AllowStartIfOnBatteries -DontStopIfGoingOnBatteries -StartWhenAvailable -MultipleInstances IgnoreNew -ExecutionTimeLimit (New-TimeSpan -Minutes 5)

Register-ScheduledTask -TaskName $TaskName -Action $action -Trigger $trigger -Settings $settings -Force | Out-Null
Write-Host "Registered Scheduled Task '$TaskName' every ${IntervalMinutes}m -> $BaseUrl/wp-cron.php (hidden PowerShell)"
Write-Host "Verify: Get-ScheduledTask -TaskName '$TaskName'"
Write-Host "Manual ping (visible): powershell -File `"$ping`""
Write-Host "Manual ping (hidden):  powershell -WindowStyle Hidden -File `"$ping`""