# E2E FotoZleceń na stagingu foto. — token bramki z serwera do zmiennej środowiskowej (nie jest wypisywany), plik tokenu
# kasowany po teście (wzór: tests\staging\e2e-kasa.ps1 w repo FotoPanelu). Bez ciasteczka bramki każdy adres foto.
# przekierowuje na produkcję. Użycie (PowerShell), argumenty testu po jego nazwie:
#   tests\staging\e2e-zlecenia.ps1 zamowienie-reczne <ciasteczka> <zrzuty> [edge|firefox]
#   tests\staging\e2e-zlecenia.ps1 stronicowanie <ciasteczka> <OD> <DO> <G1> <G2> <G3> [edge|firefox]
#   tests\staging\e2e-zlecenia.ps1 druk-odbitki <ciasteczka> <zrzuty> <ODB_ID> <ODB_NUMER> … <RAW_ID> <RAW_NUMER> <STARY_ID> <STARY_NUMER> [edge|firefox]
param([Parameter(Mandatory = $true)][string]$Test, [Parameter(ValueFromRemainingArguments = $true)][string[]]$Reszta)
$sp   = Join-Path $env:TEMP 'fotozlecenia-e2e'
New-Item -ItemType Directory -Force $sp | Out-Null
$tf   = Join-Path $sp 'stg.tok'
$repo = Split-Path -Parent (Split-Path -Parent $PSScriptRoot)
$plik = Join-Path $repo "tests\e2e\$Test.e2e.js"
if (-not (Test-Path $plik)) { "nie ma testu $plik"; exit 1 }
if (-not (Test-Path $tf)) {
	& 'C:\Program Files\PuTTY\pscp.exe' -batch -q -P 64321 -i 'C:\Users\margo\.ssh\hostido.ppk' 'host820499@host820499.hostido.net.pl:/home/host820499/foto-staging-token' $tf
}
if (-not (Test-Path $tf)) { 'brak tokenu bramki — test nie ruszył'; exit 1 }
$env:FOTO_STAGING_TOKEN = (Get-Content -Raw $tf).Trim()
'token bramki: ' + $env:FOTO_STAGING_TOKEN.Length + ' znaków'
$env:NODE_PATH = 'D:\CLAUDE\node-tools\node_modules'
Push-Location $repo
node $plik @Reszta
$kod = $LASTEXITCODE
Pop-Location
Remove-Item Env:\FOTO_STAGING_TOKEN
Remove-Item $tf  # Plik tokenu nie zostaje na dysku.
exit $kod
