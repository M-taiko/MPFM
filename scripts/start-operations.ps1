param([string]$Php = '')
$ErrorActionPreference='Stop'
$projectRoot=(Resolve-Path (Join-Path $PSScriptRoot '..')).Path
$runtimeCandidate=Join-Path $projectRoot '.runtime\php84\php.exe'
if(!$Php){if(Test-Path -LiteralPath $runtimeCandidate){$Php=$runtimeCandidate}else{$Php='C:\xampp\php\php.exe'}}
$stateDir=Join-Path $projectRoot 'storage\app\private\processes'
New-Item -ItemType Directory -Path $stateDir -Force | Out-Null
foreach($serviceName in @('queue','scheduler')) {
 $pidPath=Join-Path $stateDir ($serviceName+'.pid')
 if(Test-Path -LiteralPath $pidPath) {
  $savedPid=[int](Get-Content -LiteralPath $pidPath)
  $existing=Get-CimInstance Win32_Process -Filter "ProcessId=$savedPid"
  if($existing -and $existing.CommandLine -like ('*'+$projectRoot+'*artisan*')) {Write-Output ($serviceName+' already running');continue}
 }
 $artisanPath=Join-Path $projectRoot 'artisan'
 $serviceArgs=if($serviceName -eq 'queue'){@('"'+$artisanPath+'"','queue:work','--queue=imports,default','--sleep=2','--tries=3','--timeout=120')}else{@('"'+$artisanPath+'"','schedule:work')}
 $process=Start-Process -FilePath $Php -ArgumentList $serviceArgs -WorkingDirectory $projectRoot -WindowStyle Hidden -PassThru -RedirectStandardOutput (Join-Path $projectRoot ('storage\logs\'+$serviceName+'.out.log')) -RedirectStandardError (Join-Path $projectRoot ('storage\logs\'+$serviceName+'.err.log'))
 Set-Content -LiteralPath $pidPath -Value $process.Id
 Write-Output ($serviceName+' started: '+$process.Id)
}
