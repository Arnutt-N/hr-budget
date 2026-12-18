<#
.SYNOPSIS
  Disposable MySQL 8.4 on 127.0.0.1:3307 for the laragon remediation lanes.

.DESCRIPTION
  Never touches Laragon's shared MySQL on 3306. Reads no .env, no *.key, no
  credentials file: every mysql client call uses --no-defaults and the instance
  root has an empty password (--initialize-insecure, disposable data only).

  Actions
    start      initialise the datadir if missing, start mysqld, wait until it answers
    stop       guard, then mysqladmin shutdown
    status     is 3307 listening, and is it the isolated instance
    check      print SELECT @@port, @@datadir, DATABASE() and fail unless isolated
    create-db  guard, drop+create -Database, import database/hr_budget_only.sql
               (refuses a dump that embeds CREATE DATABASE or USE)
    migrate    guard, php scripts/apply_migrations.php against -Database
    contract   guard, php scripts/check_migration_contract.php against the instance

  Rerunnable: start on a running instance is a no-op, create-db rebuilds the schema.

.EXAMPLE
  powershell -NoProfile -File scripts\mysql-iso.ps1 -Action start
  powershell -NoProfile -File scripts\mysql-iso.ps1 -Action create-db
  powershell -NoProfile -File scripts\mysql-iso.ps1 -Action migrate
  powershell -NoProfile -File scripts\mysql-iso.ps1 -Action stop
#>
[CmdletBinding()]
param(
    [Parameter(Mandatory)]
    [ValidateSet('start', 'stop', 'status', 'check', 'create-db', 'migrate', 'contract')]
    [string]$Action,
    [string]$Database = 'hr_budget_laragon_test',
    [string]$MysqlHome = 'C:\laragon\bin\mysql\mysql-8.4.3-winx64',
    [string]$IsoRoot = '',
    [string]$Repo = ''
)

$ErrorActionPreference = 'Stop'
# Param defaults cannot read $PSScriptRoot under Windows PowerShell -File.
if (-not $IsoRoot) { $IsoRoot = Join-Path ([System.IO.Path]::GetTempPath()) 'hr-budget-mysql-iso' }
if (-not $Repo) { $Repo = Split-Path -Parent $PSScriptRoot }

# The port is a constant on purpose: this script can only ever address 3307.
$Port = 3307
$BindHost = '127.0.0.1'
$MysqlBin = Join-Path $MysqlHome 'bin\mysql.exe'
$MysqldBin = Join-Path $MysqlHome 'bin\mysqld.exe'
$AdminBin = Join-Path $MysqlHome 'bin\mysqladmin.exe'
$DataDir = Join-Path $IsoRoot 'data'
$ErrLog = Join-Path $IsoRoot 'mysqld.err'
$NoEnvFile = Join-Path $IsoRoot 'no-such-file.env'

# Client args that cannot reach any other server and read no option file.
$Conn = @('--no-defaults', '--protocol=TCP', "-h$BindHost", "-P$Port", '-uroot')

function Format-Path([string]$p) {
    return ($p -replace '\\', '/').TrimEnd('/').ToLowerInvariant()
}

function Test-PortListening {
    return [bool](Get-NetTCPConnection -State Listen -LocalPort $Port -ErrorAction SilentlyContinue)
}

function Invoke-IsoSql([string]$Sql, [string]$Db = '') {
    # --raw: batch mode otherwise escapes backslashes ("\\") in @@datadir.
    $args2 = @($Conn) + @('-N', '-B', '--raw', '-e', $Sql)
    if ($Db -ne '') { $args2 += $Db }
    $out = & $MysqlBin @args2 2>&1
    if ($LASTEXITCODE -ne 0) { throw "mysql failed: $out" }
    return ($out -join "`n")
}

# Print and verify the target before any write. Throws unless this is the
# isolated instance. Returns nothing.
function Assert-IsolatedTarget([string]$Db = '') {
    $row = Invoke-IsoSql 'SELECT @@port, @@datadir, DATABASE()' $Db
    Write-Host "SELECT @@port, @@datadir, DATABASE() => $row"
    $cols = $row -split "`t"
    if ([int]$cols[0] -ne $Port) { throw "refusing: @@port is $($cols[0]), expected $Port" }
    if ((Format-Path $cols[1]) -ne (Format-Path $DataDir)) {
        throw "refusing: @@datadir is $($cols[1]), expected $DataDir"
    }
}

function Assert-SafeDatabaseName([string]$Name) {
    if ($Name -notmatch '^hr_budget_[a-z0-9_]+$') {
        throw "refusing database name '$Name': must match ^hr_budget_[a-z0-9_]+$ (never plain hr_budget)"
    }
}

function Wait-ForServer {
    $previous = $ErrorActionPreference
    $ErrorActionPreference = 'Continue'   # mysql's first refused connection writes to stderr
    try {
        for ($i = 0; $i -lt 90; $i++) {
            & $MysqlBin @Conn -N -B -e 'SELECT 1' 2>$null | Out-Null
            if ($LASTEXITCODE -eq 0) { return }
            Start-Sleep -Seconds 1
        }
    } finally { $ErrorActionPreference = $previous }
    throw "mysqld did not answer on ${BindHost}:$Port within 90s; see $ErrLog"
}

function Initialize-DataDir {
    if (Test-Path (Join-Path $DataDir 'mysql')) { return }
    if ((Test-Path $DataDir) -and (Get-ChildItem $DataDir -Force | Select-Object -First 1)) {
        throw "datadir $DataDir is not empty and not initialised; refusing to initialise over it"
    }
    New-Item -ItemType Directory -Force -Path $IsoRoot | Out-Null
    Write-Host "Initialising fresh datadir $DataDir"
    & $MysqldBin --no-defaults --initialize-insecure "--basedir=$MysqlHome" "--datadir=$DataDir" "--log-error=$ErrLog"
    if ($LASTEXITCODE -ne 0) { throw "mysqld --initialize-insecure failed; see $ErrLog" }
}

function Start-Iso {
    if (Test-PortListening) {
        Assert-IsolatedTarget   # throws when 3307 is held by something else
        Write-Host 'Already running.'
        return
    }
    Initialize-DataDir
    $mysqldArgs = @(
        '--no-defaults',
        "--basedir=$MysqlHome", "--datadir=$DataDir",
        "--port=$Port", "--bind-address=$BindHost",
        '--mysqlx=OFF', '--skip-log-bin',
        '--character-set-server=utf8mb4', '--collation-server=utf8mb4_unicode_ci',
        "--log-error=$ErrLog", "--pid-file=$(Join-Path $IsoRoot 'mysqld.pid')"
    )
    $proc = Start-Process -FilePath $MysqldBin -ArgumentList $mysqldArgs -WindowStyle Hidden -PassThru
    Write-Host "Started mysqld pid $($proc.Id)"
    Wait-ForServer
    Assert-IsolatedTarget
}

function Stop-Iso {
    if (-not (Test-PortListening)) { Write-Host 'Not running.'; return }
    Assert-IsolatedTarget
    & $AdminBin @Conn shutdown
    if ($LASTEXITCODE -ne 0) { throw 'mysqladmin shutdown failed' }
    for ($i = 0; $i -lt 60 -and (Test-PortListening); $i++) { Start-Sleep -Seconds 1 }
    if (Test-PortListening) { throw "port $Port still listening after shutdown" }
    Write-Host 'Stopped.'
}

# Drop+create $Database and import the snapshot. The dump must carry no
# CREATE DATABASE / USE line (one would override $Database); stop if it does.
function New-SnapshotDatabase {
    Assert-SafeDatabaseName $Database
    Assert-IsolatedTarget
    $dump = Join-Path $Repo 'database\hr_budget_only.sql'
    $embedded = Select-String -LiteralPath $dump -Pattern '^(CREATE DATABASE|USE )' | Select-Object -First 1
    if ($embedded) {
        throw "snapshot embeds CREATE DATABASE/USE at line $($embedded.LineNumber); strip database/hr_budget_only.sql first"
    }

    Invoke-IsoSql "DROP DATABASE IF EXISTS ``$Database``; CREATE DATABASE ``$Database`` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci" | Out-Null
    Assert-IsolatedTarget $Database
    $src = $dump -replace '\\', '/'
    & $MysqlBin @Conn '--default-character-set=utf8mb4' $Database -e "source $src"
    if ($LASTEXITCODE -ne 0) { throw 'snapshot import failed' }
    $tables = Invoke-IsoSql 'SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE()' $Database
    Write-Host "Imported snapshot into $Database ($tables tables)"
}

# Run a php script with a target that can only be the isolated instance. The
# app .env is never read: ENV_FILE points at a path that does not exist.
function Invoke-PhpScript([string]$Script, [string]$Db) {
    Assert-IsolatedTarget $Db
    $names = 'DB_HOST', 'DB_PORT', 'DB_DATABASE', 'DB_USERNAME', 'DB_PASSWORD', 'DB_USER', 'DB_PASS',
        'CONFIRM', 'MYSQL_BIN', 'ENV_FILE', 'MIGRATIONS_DIR', 'BASELINE_SNAPSHOT'
    $saved = @{}
    foreach ($n in $names) { $saved[$n] = [Environment]::GetEnvironmentVariable($n) }
    try {
        $env:DB_HOST = $BindHost
        $env:DB_PORT = "$Port"
        $env:DB_DATABASE = $Db
        $env:DB_USERNAME = 'root'
        Remove-Item Env:DB_PASSWORD, Env:DB_USER, Env:DB_PASS, Env:MIGRATIONS_DIR, Env:BASELINE_SNAPSHOT -ErrorAction SilentlyContinue
        $env:CONFIRM = 'yes'
        $env:MYSQL_BIN = $MysqlBin
        $env:ENV_FILE = $NoEnvFile
        Push-Location $Repo
        try {
            & php $Script
            if ($LASTEXITCODE -ne 0) { throw "$Script exited with $LASTEXITCODE" }
        } finally { Pop-Location }
    } finally {
        foreach ($n in $names) { [Environment]::SetEnvironmentVariable($n, $saved[$n]) }
    }
}

switch ($Action) {
    'start'     { Start-Iso }
    'stop'      { Stop-Iso }
    'status'    {
        if (Test-PortListening) { Write-Host "Listening on ${BindHost}:$Port"; Assert-IsolatedTarget }
        else { Write-Host "Not listening on $Port" }
    }
    'check'     { Assert-IsolatedTarget; Write-Host (Invoke-IsoSql 'SHOW DATABASES') }
    'create-db' { New-SnapshotDatabase }
    'migrate'   { Assert-SafeDatabaseName $Database; Invoke-PhpScript 'scripts/apply_migrations.php' $Database }
    'contract'  {
        # The contract script creates and drops its own hr_budget_migration_contract_* schema.
        Assert-IsolatedTarget
        $names = 'DB_HOST', 'DB_PORT', 'DB_USERNAME', 'DB_PASSWORD', 'DB_PASS', 'DB_USER', 'MYSQL_BIN', 'ENV_FILE'
        $saved = @{}
        foreach ($n in $names) { $saved[$n] = [Environment]::GetEnvironmentVariable($n) }
        try {
            $env:MYSQL_BIN = $MysqlBin
            $env:DB_HOST = $BindHost; $env:DB_PORT = "$Port"; $env:DB_USERNAME = 'root'
            $env:ENV_FILE = $NoEnvFile   # the app .env is never read
            Remove-Item Env:DB_PASSWORD, Env:DB_PASS, Env:DB_USER -ErrorAction SilentlyContinue
            Push-Location $Repo
            try { & php 'scripts/check_migration_contract.php'; if ($LASTEXITCODE -ne 0) { throw "contract exited with $LASTEXITCODE" } }
            finally { Pop-Location }
        } finally {
            foreach ($n in $names) { [Environment]::SetEnvironmentVariable($n, $saved[$n]) }
        }
    }
}
