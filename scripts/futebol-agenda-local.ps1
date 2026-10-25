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
    $launcherPath=Join-Path $PSScriptRoot 'futebol-agenda-local.vbs'
    $hostPath=Join-Path $env:WINDIR 'System32\wscript.exe'
    if(-not (Test-Path -LiteralPath $launcherPath) -or -not (Test-Path -LiteralPath $hostPath)){throw 'Inicializador sem console indisponivel.'}
    $arguments='//B //Nologo "'+$launcherPath+'" "'+$pwshPath+'" "'+$PSCommandPath+'" "'+$ProjectSlug+'"'
    $action=New-ScheduledTaskAction -Execute $hostPath -Argument $arguments -WorkingDirectory $workspacePath
    $trigger=New-ScheduledTaskTrigger -Once -At (Get-Date).AddMinutes(1) -RepetitionInterval (New-TimeSpan -Minutes 1)
    $settings=New-ScheduledTaskSettingsSet -Hidden -StartWhenAvailable -MultipleInstances IgnoreNew -ExecutionTimeLimit (New-TimeSpan -Minutes 2)
    $principal=New-ScheduledTaskPrincipal -UserId ([Security.Principal.WindowsIdentity]::GetCurrent().Name) -LogonType Interactive -RunLevel Limited
    $existing=Get-ScheduledTask -TaskName $taskName -ErrorAction SilentlyContinue
    if($existing){if(($existing.Actions.Arguments -join '') -notlike "*$PSCommandPath*"){throw 'Nome de tarefa ja utilizado por outra configuracao.'}}
    Register-ScheduledTask -TaskName $taskName -Action $action -Trigger $trigger -Settings $settings -Principal $principal -Description 'Verifica prazos de 24h da agenda do projeto local via Docker Desktop; nao acessa producao.' -Force | Out-Null
    Write-Output "Tarefa local configurada: $taskName (a cada minuto, durante a sessao do Windows)."
    exit 0
}
# Child console programs must also start without allocating a visible window.
function Invoke-AgendaDockerHidden {
    param([string[]]$DockerArguments)
    $startInfo=[System.Diagnostics.ProcessStartInfo]::new()
    $startInfo.FileName=$dockerPath
    $startInfo.UseShellExecute=$false
    $startInfo.CreateNoWindow=$true
    $startInfo.RedirectStandardOutput=$true
    $startInfo.RedirectStandardError=$true
    foreach($argument in $DockerArguments){$startInfo.ArgumentList.Add($argument)}
    $process=[System.Diagnostics.Process]::new()
    $process.StartInfo=$startInfo
    try{
        if(-not $process.Start()){throw 'Nao foi possivel executar Docker local.'}
        $outputTask=$process.StandardOutput.ReadToEndAsync()
        $errorTask=$process.StandardError.ReadToEndAsync()
        if(-not $process.WaitForExit(90000)){$process.Kill();throw 'Tempo limite na verificacao da agenda local.'}
        $output=$outputTask.GetAwaiter().GetResult()
        $errorText=$errorTask.GetAwaiter().GetResult()
        if($process.ExitCode -ne 0){throw 'Falha na verificacao local da agenda. Confira se o Docker esta ativo.'}
        return $output.Trim()
    }finally{$process.Dispose()}
}
# Explicit Docker Desktop context prevents accidental execution against an SSH/remote context.
$endpoint=Invoke-AgendaDockerHidden -DockerArguments @('context','inspect','desktop-linux','--format','{{.Endpoints.docker.Host}}')
if($endpoint -notlike 'npipe:*'){throw 'Docker Desktop local indisponivel.'}
Invoke-AgendaDockerHidden -DockerArguments @('--context','desktop-linux','exec','app_php','php','/var/www/html/cron/football_agenda.php',$ProjectSlug)
