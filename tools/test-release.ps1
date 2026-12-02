param([ValidateSet('local', 'php', 'javascript')][string]$Suite = 'local')
$ErrorActionPreference = 'Stop'
$runner = Join-Path $PSScriptRoot 'test-release.py'
$bundled = Join-Path $env:USERPROFILE '.cache/codex-runtimes/codex-primary-runtime/dependencies/python/python.exe'
if ($env:FILEWARDEN_PYTHON) {
    & $env:FILEWARDEN_PYTHON $runner --suite $Suite
} elseif (Get-Command py -ErrorAction SilentlyContinue) {
    py -3 $runner --suite $Suite
} elseif (Test-Path -LiteralPath $bundled) {
    & $bundled $runner --suite $Suite
} else {
    python $runner --suite $Suite
}
exit $LASTEXITCODE
