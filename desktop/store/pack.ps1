[CmdletBinding()]
param(
    [string]$IdentityName = $env:STORE_IDENTITY_NAME,
    [string]$Publisher = $env:STORE_PUBLISHER,
    [string]$PublisherDisplayName = $env:STORE_PUBLISHER_DISPLAY_NAME
)
$ErrorActionPreference = 'Stop'
Set-StrictMode -Version Latest
$desktop = Split-Path $PSScriptRoot -Parent
Push-Location -LiteralPath $desktop
try {
    $hasIdentity = @($IdentityName, $Publisher, $PublisherDisplayName) |
        Where-Object { -not [string]::IsNullOrWhiteSpace($_) }
    $supplied = @($hasIdentity).Count
    if ($supplied -ne 0 -and $supplied -ne 3) {
        throw 'Supply all three Partner Center identity values together.'
    }
    $isPreview = $supplied -eq 0
    if ($isPreview) {
        $IdentityName = '1904Solutions.Desktop.Preview'
        $Publisher = 'CN=1904 Desktop Packaging Preview'
        $PublisherDisplayName = '1904 Solutions'
    }
    if ($IdentityName -notmatch '^[A-Za-z0-9.-]{3,50}$' -or $Publisher -notmatch '^CN=.+$') {
        throw 'Copy the package name and publisher exactly as listed in Partner Center.'
    }

    $sdkRoot = Join-Path ${env:ProgramFiles(x86)} 'Windows Kits\10\bin'
    $sdk = Get-ChildItem -LiteralPath $sdkRoot -Directory |
        Where-Object { $_.Name -match '^10\.\d+\.\d+\.\d+$' } |
        Sort-Object { [version]$_.Name } -Descending |
        Where-Object { Test-Path -LiteralPath (Join-Path $_.FullName 'x64\makeappx.exe') } |
        Select-Object -First 1
    if (-not $sdk) { throw 'The x64 MakeAppx tool is missing from the Windows SDK.' }
    $makeAppx = Join-Path $sdk.FullName 'x64\makeappx.exe'

    $app = Get-Content -Raw -LiteralPath 'package.json' | ConvertFrom-Json
    if ($app.version -notmatch '^\d+\.\d+\.\d+$') { throw 'A three-part application version is required.' }
    $version = [version]("$($app.version).0")
    if ($version.Major -lt 1) { $version = [version]::new(1, $version.Minor, $version.Build, 0) }

    & npm.cmd exec -- electron-builder --win --x64 --dir --publish never
    if ($LASTEXITCODE -ne 0) { throw 'Electron packaging failed.' }
    $payload = (Resolve-Path -LiteralPath 'dist/win-unpacked').Path
    $exe = Join-Path $payload '1904 Desktop.exe'
    if (-not (Test-Path -LiteralPath $exe)) { throw 'The expected desktop executable is missing.' }

    Add-Type -AssemblyName System.Drawing
    $art = Join-Path $payload 'StoreAssets'
    New-Item -ItemType Directory -Path $art -Force | Out-Null
    $logo = [System.Drawing.Image]::FromFile((Resolve-Path -LiteralPath '../assets/icon-cafe-512.png').Path)
    try {
        foreach ($entry in @(@{Name='StoreLogo.png';Size=50}, @{Name='Square44x44Logo.png';Size=44}, @{Name='Square150x150Logo.png';Size=150})) {
            $bmp = [System.Drawing.Bitmap]::new($entry.Size, $entry.Size)
            try {
                $graphics = [System.Drawing.Graphics]::FromImage($bmp)
                try {
                    $graphics.InterpolationMode = [System.Drawing.Drawing2D.InterpolationMode]::HighQualityBicubic
                    $graphics.DrawImage($logo, 0, 0, $entry.Size, $entry.Size)
                } finally { $graphics.Dispose() }
                $bmp.Save((Join-Path $art $entry.Name), [System.Drawing.Imaging.ImageFormat]::Png)
            } finally { $bmp.Dispose() }
        }
    } finally { $logo.Dispose() }

    [xml]$manifest = Get-Content -Raw -LiteralPath (Join-Path $PSScriptRoot 'AppxManifest.xml')
    $manifest.Package.Identity.SetAttribute('Name', $IdentityName)
    $manifest.Package.Identity.SetAttribute('Publisher', $Publisher)
    $manifest.Package.Identity.SetAttribute('Version', $version.ToString())
    $manifest.Package.Properties.PublisherDisplayName = $PublisherDisplayName
    $manifest.Save((Join-Path $payload 'AppxManifest.xml'))

    $folder = Join-Path $desktop 'dist/store'
    New-Item -ItemType Directory -Path $folder -Force | Out-Null
    $label = if ($isPreview) { 'preview' } else { 'store' }
    $package = Join-Path $folder "1904-Desktop-${version}-x64-${label}.msix"
    & $makeAppx pack /d $payload /p $package /o
    if ($LASTEXITCODE -ne 0) { throw 'MakeAppx rejected the package.' }
    $verify = Join-Path $desktop 'dist/store-verify'
    & $makeAppx unpack /p $package /d $verify /o
    if ($LASTEXITCODE -ne 0) { throw 'MakeAppx could not verify the produced package.' }
    [xml]$packed = Get-Content -Raw -LiteralPath (Join-Path $verify 'AppxManifest.xml')
    if ($packed.Package.Identity.Name -cne $IdentityName -or $packed.Package.Identity.Publisher -cne $Publisher -or
        $packed.Package.Identity.Version -ne $version.ToString() -or
        $packed.Package.Identity.ProcessorArchitecture -ne 'x64' -or
        -not (Test-Path -LiteralPath (Join-Path $verify '1904 Desktop.exe'))) {
        throw 'The packaged executable or identity did not match the expected values.'
    }
    Copy-Item -LiteralPath (Join-Path $verify 'AppxManifest.xml') -Destination $folder -Force
    $digest = (Get-FileHash -Algorithm SHA256 -LiteralPath $package).Hash.ToLowerInvariant()
    Set-Content -Encoding ascii -LiteralPath (Join-Path $folder 'SHA256SUMS.txt') -Value "$digest  $(Split-Path $package -Leaf)"
    Write-Host "Verified $label package, identity $IdentityName, version $version, SHA256 $digest"
} finally {
    Pop-Location
}
