param([int]$Port=8002)
$ErrorActionPreference='Stop'
$projectRoot=(Resolve-Path (Join-Path $PSScriptRoot '..')).Path
$phpRuntime=Join-Path $projectRoot '.runtime\php84\php.exe'
if(!(Test-Path -LiteralPath $phpRuntime)){throw 'Install the verified PHP runtime in .runtime/php84 first.'}
if(Get-NetTCPConnection -LocalPort $Port -State Listen -ErrorAction SilentlyContinue){throw 'Port is already in use; the existing process was not changed.'}
$routerPath=Join-Path $projectRoot 'vendor\laravel\framework\src\Illuminate\Foundation\resources\server.php'
$server=Start-Process -FilePath $phpRuntime -ArgumentList @('-S',('127.0.0.1:'+ $Port),('"'+$routerPath+'"')) -WorkingDirectory (Join-Path $projectRoot 'public') -WindowStyle Hidden -PassThru -RedirectStandardOutput (Join-Path $projectRoot 'storage\logs\application.out.log') -RedirectStandardError (Join-Path $projectRoot 'storage\logs\application.err.log')
Write-Output ('Application started on localhost:'+ $Port+' (PID '+$server.Id+')')
