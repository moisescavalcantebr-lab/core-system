param(
    [ValidatePattern('^[a-z0-9][a-z0-9-]*$')][string]$ProjectSlug='sabia-fc',
    [switch]$InstallTask
)
$ErrorActionPreference='Stop'
$workspacePath=Split-Path $PSScriptRoot -Parent
$dockerPath='C:\Program Files\Docker\Docker\resources\bin\docker.exe'
if(-not (Test-Path -LiteralPath (Join-Path $workspacePath "projects\$ProjectSlug\app\config\database.php"))){throw 'Projeto local indisponivel.'}
if($InstallTask){
    $taskName="Core-Futebol-Agenda-Local-$ProjectSlug"
    $pwshPath=(Get-Process -Id $PID).Path
    $arguments='-NoProfile -NonInteractive -WindowStyle Hidden -ExecutionPolicy Bypass -File "'+$PSCommandPath+'" -ProjectSlug '+$ProjectSlug
    $action=New-ScheduledTaskAction -Execute $pwshPath -Argument $arguments -WorkingDirectory $workspacePath
    $trigger=New-ScheduledTaskTrigger -Once -At (Get-Date).AddMinutes(1) -RepetitionInterval (New-TimeSpan -Minutes 1)
    $settings=New-ScheduledTaskSettingsSet -Hidden -StartWhenAvailable -MultipleInstances IgnoreNew -ExecutionTimeLimit (New-TimeSpan -Minutes 2)
    $principal=New-ScheduledTaskPrincipal -UserId ([Security.Principal.WindowsIdentity]::GetCurrent().Name) -LogonType Interactive -RunLevel Limited
    $existing=Get-ScheduledTask -TaskName $taskName -ErrorAction SilentlyContinue
    if($existing){if(($existing.Actions.Arguments -join '') -notlike "*$PSCommandPath*"){throw 'Nome de tarefa ja utilizado por outra configuracao.'}}
    Register-ScheduledTask -TaskName $taskName -Action $action -Trigger $trigger -Settings $settings -Principal $principal -Description 'Verifica prazos de 24h da agenda do projeto local via Docker Desktop; nao acessa producao.' -Force | Out-Null
    Write-Output "Tarefa local configurada: $taskName (a cada minuto, durante a sessao do Windows)."
    exit 0
}
# Explicit Docker Desktop context prevents accidental execution against an SSH/remote context.
$endpoint=& $dockerPath context inspect desktop-linux --format '{{.Endpoints.docker.Host}}' 2>$null
if($LASTEXITCODE -ne 0 -or $endpoint -notlike 'npipe:*'){throw 'Docker Desktop local indisponivel.'}
& $dockerPath --context desktop-linux exec app_php php /var/www/html/cron/football_agenda.php $ProjectSlug
if($LASTEXITCODE -ne 0){exit 1}
