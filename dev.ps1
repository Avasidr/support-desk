[CmdletBinding()]
param(
    [ValidateSet('start','status','stop','restart')][string]$Action = 'status',
    [switch]$Frontend
)

$ErrorActionPreference = 'Stop'
$backend = Join-Path $PSScriptRoot 'backend'
$artisan = Join-Path $backend 'artisan'
$worker = Join-Path $backend 'scripts\local-delivery.php'
$router = Join-Path $backend 'vendor\laravel\framework\src\Illuminate\Foundation\resources\server.php'
$spa = Join-Path $PSScriptRoot 'frontend'
$vite = Join-Path $spa 'node_modules\vite\bin\vite.js'
$composeArgs = @('compose','-p','support-desk','-f',(Join-Path $PSScriptRoot 'compose.yaml'),'--profile','mail')
$mutex = [Threading.Mutex]::new($false, 'Local\SupportDeskDevelopmentServices')

function Invoke-Compose([string[]]$Arguments) {
    & docker @composeArgs @Arguments
    if ($LASTEXITCODE -ne 0) { throw 'Docker Compose failed. Check Docker Desktop and the project configuration.' }
}

function Get-ServiceProcesses {
    $items = @(Get-CimInstance Win32_Process -Filter "Name='php.exe' OR Name='node.exe'")
    foreach ($item in $items) {
        $command = ([string]$item.CommandLine).Trim().Replace('/', '\')
        $service = if ($item.Name -eq 'node.exe' -and $command -match ([regex]::Escape($vite) + '"?$')) {
            'frontend'
        } elseif ($command -match ([regex]::Escape($router) + '"?$') -and $command -match ' -S 127\.0\.0\.1:8000 ') {
            'backend'
        } elseif ($command -match ([regex]::Escape($artisan) + '"? reverb:start$')) {
            'reverb'
        } elseif ($command -match ([regex]::Escape($worker) + '"? work$')) {
            'worker'
        }
        if ($service) { [pscustomobject]@{ Service = $service; Id = $item.ProcessId; Created = $item.CreationDate } }
    }
}

function Get-Listeners([int]$Port) {
    [Net.NetworkInformation.IPGlobalProperties]::GetIPGlobalProperties().GetActiveTcpListeners() | Where-Object Port -eq $Port
}

function Start-Php([string]$Script, [string]$Arguments) {
    Start-Process -FilePath (Get-Command php.exe).Source -ArgumentList ('"' + $Script + '" ' + $Arguments) -WorkingDirectory $backend -WindowStyle Hidden
}

function Wait-Health([int]$Port, [string]$Path) {
    for ($i = 0; $i -lt 25; $i++) {
        try {
            $response = Invoke-WebRequest -UseBasicParsing -Uri ("http://127.0.0.1:" + $Port + $Path) -TimeoutSec 2
            if ($response.StatusCode -eq 200) { return }
        } catch { Start-Sleep -Milliseconds 400 }
    }
    throw "Health check failed on port $Port."
}

function Start-Services {
    $processes = @(Get-ServiceProcesses)
    foreach ($entry in @{backend=8000;reverb=8080}.GetEnumerator()) {
        $matched = @($processes | Where-Object Service -eq $entry.Key)
        $bound = @(Get-Listeners $entry.Value)
        if ($matched.Count -gt 1 -or ($bound.Count -and ($matched.Count -ne 1 -or $bound.Count -ne 1 -or $bound[0].Address.ToString() -ne '127.0.0.1'))) {
            throw "Unexpected listener or duplicate process for $($entry.Key) on $($entry.Value)."
        }
        if ($bound.Count) {
            $listener = Get-NetTCPConnection -State Listen -LocalPort $entry.Value -LocalAddress '127.0.0.1'
            if ($listener.OwningProcess -ne $matched[0].Id) { throw "Port $($entry.Value) belongs to another process." }
        }
    }
    $workers = @($processes | Where-Object Service -eq 'worker')
    if ($workers.Count -gt 1) { throw 'Duplicate managed workers. Inspect status.' }
    $manual = Get-CimInstance Win32_Process -Filter "Name='php.exe'" | Where-Object {
        $_.CommandLine -match ('(?:\s"?artisan"?|' + [regex]::Escape($artisan) + '"?)\s+queue:(?:work|listen)\s+ticket-delivery(?:\s|$)')
    }
    if ($manual) { throw 'A manually started ticket-delivery consumer is present. Identify it before starting managed services.' }
    $running = @(Invoke-Compose @('ps','--services','--status','running'))
    if ($running -notcontains 'postgres') {
        Invoke-Compose @('start','--wait','postgres')
    }
    & php $worker check
    if ($LASTEXITCODE -ne 0) { throw 'Development preflight failed. Worker startup cancelled.' }
    if ($running -notcontains 'mailpit') {
        if (@(Get-Listeners 8025).Count -or @(Get-Listeners 1025).Count) { throw 'Mailpit ports already in use.' }
        Invoke-Compose @('up','--no-deps','--no-recreate','-d','mailpit')
    }
    $mailId = Invoke-Compose @('ps','-q','mailpit')
    $mail = (docker inspect $mailId | ConvertFrom-Json)[0]
    if ($LASTEXITCODE -ne 0 -or $mail.Config.Image -ne 'axllent/mailpit:v1.34.1' -or
        $mail.HostConfig.NetworkMode -eq 'host' -or $mail.Mounts.Count -or
        @($mail.Config.Env | Where-Object { $_ -match '^MP_(SMTP_RELAY|SMTP_FORWARD)' }).Count -or
        (($mail.Config.Entrypoint -join ' ') -ne '/mailpit') -or ($mail.Config.Cmd -join ' ')) {
        throw 'Unexpected Mailpit image, command, mounts or relay configuration.'
    }
    foreach ($port in @(1025,8025)) {
        $bindings = @($mail.NetworkSettings.Ports."$port/tcp")
        if ($bindings.Count -ne 1 -or $bindings[0].HostIp -ne '127.0.0.1' -or [int]$bindings[0].HostPort -ne $port) {
            throw "Unexpected Mailpit binding on $port."
        }
    }
    Wait-Health 8025 '/readyz'
    if ($processes.Service -notcontains 'backend') { Start-Php (Join-Path $backend 'scripts\serve.php') '' }
    Wait-Health 8000 '/up'
    if ($processes.Service -notcontains 'reverb') { Start-Php $artisan 'reverb:start' }
    Wait-Health 8080 '/up'
    if (!$workers.Count) { Start-Php $worker 'work' }
    Start-Sleep -Seconds 2
    if (@(Get-ServiceProcesses | Where-Object Service -eq 'worker').Count -ne 1) { throw 'Worker did not start. Run the preflight or worker in a terminal.' }
}

function Start-Frontend {
    if (!(Test-Path -LiteralPath $vite -PathType Leaf)) { throw 'Run npm.cmd ci from frontend before starting the SPA.' }
    $processes = @(Get-ServiceProcesses | Where-Object Service -eq 'frontend')
    $listener = @(Get-NetTCPConnection -State Listen -LocalPort 5173 -ErrorAction SilentlyContinue)
    if ($listener.Count -eq 1 -and $processes.Count -eq 1 -and
        $listener[0].LocalAddress -eq '127.0.0.1' -and $listener[0].OwningProcess -eq $processes[0].Id) {
        Wait-Health 5173 '/'
        return
    }
    if ($listener.Count -or $processes.Count) { throw 'Port 5173 is occupied or another Vite process is starting.' }
    $process = Start-Process -FilePath (Get-Command node.exe).Source -ArgumentList ('"' + $vite + '"') -WorkingDirectory $spa -WindowStyle Hidden -PassThru
    Wait-Health 5173 '/'
    $listener = Get-NetTCPConnection -State Listen -LocalPort 5173 -LocalAddress '127.0.0.1'
    if ($listener.OwningProcess -ne $process.Id) { throw 'Port 5173 belongs to another process.' }
}

function Stop-Services {
    foreach ($item in @(Get-ServiceProcesses | Sort-Object Service -Descending)) {
        if ($item.Service -eq 'worker') {
            $marker = Join-Path $backend ("storage\framework\support-desk-worker-" + $item.Id + '.stop')
            [IO.File]::WriteAllText($marker, '')
            Wait-Process -Id $item.Id -Timeout 30 -ErrorAction SilentlyContinue
            if (Get-ServiceProcesses | Where-Object { $_.Id -eq $item.Id -and $_.Created -eq $item.Created }) {
                throw 'Worker is still finishing its job. Retry stop after it exits.'
            }
            Remove-Item -LiteralPath $marker
        } else {
            $current = Get-ServiceProcesses | Where-Object { $_.Id -eq $item.Id -and $_.Created -eq $item.Created }
            if ($current) { Stop-Process -Id $current.Id -ErrorAction Stop }
        }
    }
    Invoke-Compose @('stop','mailpit')
}

Push-Location $PSScriptRoot
try {
    if (!$mutex.WaitOne(0)) { throw 'Another service operation is in progress.' }
    if ($Action -in @('stop','restart')) { Stop-Services }
    if ($Action -in @('start','restart')) {
        Start-Services
        if ($Frontend) { Start-Frontend }
    }
    Invoke-Compose @('ps','-a')
    Get-ServiceProcesses | Format-Table Service,Id,Created
} finally {
    $mutex.Dispose()
    Pop-Location
}
