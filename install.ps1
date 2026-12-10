$ErrorActionPreference = 'Stop'
if (-not (Get-Command node -ErrorAction SilentlyContinue)) {
    [Console]::Error.WriteLine('Instala Node.js 22.12 o posterior con npm y agrega node al PATH.')
    exit 1
}
Push-Location $PSScriptRoot
try {
    & node scripts/nexora.mjs install @args
    exit $LASTEXITCODE
} finally {
    Pop-Location
}
