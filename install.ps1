<#
.SYNOPSIS
    Unified DB Admin — Windows Installer
.DESCRIPTION
    Automatically offers to install PHP 8.3+ (with user permission) if missing,
    detects XAMPP (C:\xampp\htdocs\dbadmin) or Laragon (C:\laragon\www\dbadmin),
    or installs into %LOCALAPPDATA%\unified-db-admin when no XAMPP/web server is present.
#>
param(
    [string]$Dir = "",
    [switch]$Yes
)

$ErrorActionPreference = "Stop"
$ScriptDir = Split-Path -Parent $MyInvocation.MyCommand.Path

function Find-PhpExe {
    $cmd = Get-Command php.exe -ErrorAction SilentlyContinue
    if ($cmd) { return $cmd.Source }
    foreach ($p in @("C:\xampp\php\php.exe", "C:\php\php.exe", "$env:LOCALAPPDATA\Programs\PHP\php.exe")) {
        if (Test-Path $p) { return $p }
    }
    return $null
}

$PhpExe = Find-PhpExe
if (-not $PhpExe) {
    $PkgMgr = $null
    $InstallCmd = $null
    if (Get-Command winget -ErrorAction SilentlyContinue) {
        $PkgMgr = "winget"
        $InstallCmd = "winget install --id PHP.PHP.8.3 -e --accept-source-agreements --accept-package-agreements"
    } elseif (Get-Command choco -ErrorAction SilentlyContinue) {
        $PkgMgr = "choco"
        $InstallCmd = "choco install php -y"
    } elseif (Get-Command scoop -ErrorAction SilentlyContinue) {
        $PkgMgr = "scoop"
        $InstallCmd = "scoop install php"
    } else {
        Write-Error "PHP 8.3+ was not found and neither winget, choco, nor scoop is available. Install PHP 8.3+ manually and re-run."
        exit 1
    }

    Write-Host "PHP 8.3+ was not found on this system."
    Write-Host "Recommended install command ($PkgMgr): $InstallCmd"
    $Answer = if ($Yes) { "y" } else { Read-Host "Do you grant permission to install PHP now? [y/N]" }
    if ($Answer -notmatch "^[Yy]$") {
        Write-Host "Installation cancelled. Install PHP 8.3+ and re-run .\install.ps1."
        exit 1
    }

    if ($PkgMgr -eq "winget") {
        winget install --id PHP.PHP.8.3 -e --accept-source-agreements --accept-package-agreements
    } elseif ($PkgMgr -eq "choco") {
        choco install php -y
    } else {
        scoop install php
    }

    # Refresh PATH for current session
    $env:Path = [System.Environment]::GetEnvironmentVariable("Path", "Machine") + ";" + [System.Environment]::GetEnvironmentVariable("Path", "User")
    $PhpExe = Find-PhpExe
    if (-not $PhpExe) {
        Write-Error "PHP was installed, but php.exe was not found in PATH yet. Open a new terminal and re-run .\install.ps1."
        exit 1
    }
}

Write-Host "Using PHP: $PhpExe"
& $PhpExe "$ScriptDir\bin\unified-db-admin" check

if ($Dir -ne "") {
    & $PhpExe "$ScriptDir\bin\unified-db-admin" install "--dir=$Dir"
} else {
    & $PhpExe "$ScriptDir\bin\unified-db-admin" install
}

$ShimDir = Join-Path $env:LOCALAPPDATA "unified-db-admin\bin"
New-Item -ItemType Directory -Force -Path $ShimDir | Out-Null
$TargetPath = if ($Dir -ne "") { $Dir } elseif (Test-Path "C:\xampp\htdocs") { "C:\xampp\htdocs\dbadmin" } elseif (Test-Path "C:\laragon\www") { "C:\laragon\www\dbadmin" } else { Join-Path $env:LOCALAPPDATA "unified-db-admin" }
$BatPath = Join-Path $ShimDir "unified-db-admin.bat"
"@echo off`r`n`"$PhpExe`" `"$TargetPath\bin\unified-db-admin`" %*" | Set-Content -Path $BatPath -Encoding ASCII
Write-Host "Launcher created: $BatPath"
Write-Host "Run without XAMPP anytime: `"$BatPath`" serve"
