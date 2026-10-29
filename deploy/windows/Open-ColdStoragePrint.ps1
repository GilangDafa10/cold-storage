# Run with Windows PowerShell. A separate Chrome profile retains the label printer.
[CmdletBinding()]
param(
    [switch]$Setup,
    [uri]$Url = 'https://151.245.85.180:8100/cold-storage/admin/inbound-work'
)
$ErrorActionPreference = 'Stop'
if ($Url.Scheme -ne 'https' -or $Url.UserInfo -or $Url.OriginalString.Contains('"')) {
    throw 'Gunakan URL HTTPS aplikasi tanpa username/password di alamat.'
}
$profile = Join-Path $env:LOCALAPPDATA 'ColdStorage\LabelChrome'
$candidates = @($env:ProgramFiles, ${env:ProgramFiles(x86)}, $env:LOCALAPPDATA) |
    Where-Object { $_ } |
    ForEach-Object { Join-Path $_ 'Google\Chrome\Application\chrome.exe' }
$chrome = $candidates | Where-Object { Test-Path -LiteralPath $_ } | Select-Object -First 1
if (-not $chrome) { throw 'Google Chrome belum ditemukan. Pasang Chrome terlebih dahulu.' }
$running = Get-CimInstance Win32_Process -Filter "Name = 'chrome.exe'" |
    Where-Object { $_.CommandLine -and $_.CommandLine.Contains($profile) }
if ($running) { throw 'Tutup jendela Chrome khusus label terlebih dahulu, lalu buka kembali lewat launcher ini.' }
if (-not $Setup) {
    $preferencesPath = Join-Path $profile 'Default\Preferences'
    if (-not (Test-Path -LiteralPath $preferencesPath)) {
        throw 'Printer belum dipilih. Jalankan dengan -Setup, cetak satu label uji, lalu tutup jendela Chrome tersebut.'
    }
    $preferences = Get-Content -LiteralPath $preferencesPath -Raw | ConvertFrom-Json
    $saved = $preferences.printing.print_preview_sticky_settings.appState
    if (-not $saved) { throw 'Jalankan -Setup untuk memilih dan menguji printer label terlebih dahulu.' }
    $printer = @((ConvertFrom-Json $saved).recentDestinations) | Select-Object -First 1
    if (-not $printer -or $printer.id -match 'Save as PDF|Microsoft Print to PDF|XPS|Fax') {
        throw 'Pilih printer label fisik melalui -Setup; tujuan PDF/XPS/Fax tidak digunakan untuk cetak otomatis.'
    }
    $installed = Get-Printer | Where-Object { $_.Name -eq $printer.id -or $_.Name -eq $printer.displayName }
    if (-not $installed) { throw 'Printer pilihan tidak ditemukan di Windows. Periksa driver/koneksi dan jalankan -Setup kembali.' }
    Write-Host ('Printer pilihan: ' + $printer.displayName)
}
$chromeArguments = @("--user-data-dir=`"$profile`"", '--no-first-run', '--no-default-browser-check', '--new-window')
if (-not $Setup) { $chromeArguments += '--kiosk-printing' }
$chromeArguments += '"' + $Url.AbsoluteUri + '"'
Start-Process -FilePath $chrome -ArgumentList $chromeArguments
