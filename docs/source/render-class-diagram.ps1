<#
  Redraws the ThikThak class diagram PDF from docs\source\class-diagram.mmd.

  Run it from the thikthak folder:
      powershell -ExecutionPolicy Bypass -File docs\source\render-class-diagram.ps1

  What it does: serves docs\source with PHP's built-in web server, prints class-diagram.html
  with headless Microsoft Edge, and saves the result as docs\ThikThak_Class_Diagram.pdf (one page).

  Needs: PHP (XAMPP's C:\xampp\php\php.exe, or php on PATH), Microsoft Edge, and an internet
  connection (the page loads Mermaid from cdn.jsdelivr.net).
#>
param([int]$Port = 8030)

$ErrorActionPreference = 'Stop'
$sourceDir = $PSScriptRoot
$outPdf = Join-Path (Split-Path $sourceDir -Parent) 'ThikThak_Class_Diagram.pdf'

$phpOnPath = Get-Command php -ErrorAction SilentlyContinue
$php = @('C:\xampp\php\php.exe', $(if ($phpOnPath) { $phpOnPath.Source })) |
    Where-Object { $_ -and (Test-Path $_) } | Select-Object -First 1
if (-not $php) { throw 'PHP was not found. Install XAMPP, or put php on your PATH.' }

$edge = @("${env:ProgramFiles(x86)}\Microsoft\Edge\Application\msedge.exe",
          "$env:ProgramFiles\Microsoft\Edge\Application\msedge.exe") |
    Where-Object { Test-Path $_ } | Select-Object -First 1
if (-not $edge) { throw 'Microsoft Edge was not found.' }

# Edge gets its own throwaway profile, so it never touches your normal browser windows.
$tmpPdf = Join-Path $env:TEMP "thikthak-class-diagram-$PID.pdf"
$edgeProfile = Join-Path $env:TEMP "thikthak-edge-profile-$PID"

$server = Start-Process -FilePath $php -ArgumentList @('-S', "127.0.0.1:$Port", '-t', "`"$sourceDir`"") -PassThru -WindowStyle Hidden
try {
    Start-Sleep -Seconds 1
    if ($server.HasExited) { throw "PHP could not start a server on port $Port. Is something else using it? Try -Port 8031." }

    Write-Host 'Drawing the diagram (can take up to a minute)...'
    $edgeArgs = @('--headless', '--disable-gpu', '--no-first-run', '--no-pdf-header-footer',
                  '--virtual-time-budget=40000', "--user-data-dir=`"$edgeProfile`"",
                  "--print-to-pdf=`"$tmpPdf`"", "http://127.0.0.1:$Port/class-diagram.html")
    $print = Start-Process -FilePath $edge -ArgumentList $edgeArgs -PassThru
    if (-not $print.WaitForExit(150000)) {
        Get-CimInstance Win32_Process -Filter "Name='msedge.exe'" |
            Where-Object { $_.CommandLine -like "*$edgeProfile*" } |
            ForEach-Object { Stop-Process -Id $_.ProcessId -Force -ErrorAction SilentlyContinue }
        throw 'Edge took too long to print. Run the script again.'
    }
    if (-not (Test-Path $tmpPdf)) { throw 'Edge did not produce a PDF.' }

    Copy-Item $tmpPdf $outPdf -Force
    Write-Host "Saved $outPdf"
    Write-Host 'Open it and check the diagram drew (an error message on the page means the .mmd has a mistake).'
}
finally {
    Stop-Process -Id $server.Id -Force -ErrorAction SilentlyContinue
    Remove-Item $tmpPdf -Force -ErrorAction SilentlyContinue
    Start-Sleep -Milliseconds 500
    Remove-Item $edgeProfile -Recurse -Force -ErrorAction SilentlyContinue
}
