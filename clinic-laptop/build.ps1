<#
Makes the OtoCloud program for clinic laptops from this checkout:
  dist\otocloud-laptop.zip   the package laptops update themselves with
  dist\OtoCloud-Setup.exe    the installer, with the same package inside
  dist\manifest.json         read by app/Offline/Package.php
To offer it on a website, copy these three files to its storage/app/offline folder.

Run "npm run build" first. Needs PHP 8.2+ for Windows (thread safe, x64), Composer and Git.
#>
param(
    [string] $Php = 'C:\wamp64\bin\php\php8.2.26',
    [string] $Version = (Get-Date -Format 'yyyy.M.d.Hmm'),
    [string] $Out = (Join-Path $PSScriptRoot 'dist'),
    [string] $Work = (Join-Path ([IO.Path]::GetTempPath()) ('otocloud-build-' + [guid]::NewGuid().ToString('N').Substring(0, 8)))
)
$ErrorActionPreference = 'Stop'
$root = Split-Path $PSScriptRoot -Parent
$csc = "$env:WINDIR\Microsoft.NET\Framework64\v4.0.30319\csc.exe"
$fx = Split-Path $csc
if ($Version -notmatch '^\d+(\.\d+)+$') { throw 'The version has only numbers and dots.' }
if (-not (Test-Path "$root\public\build\manifest.json")) { throw 'Run "npm run build" first.' }

New-Item -ItemType Directory -Force $Out, "$Work\package\app", "$Work\package\php\ext" | Out-Null
Write-Host "Version $Version"

# 1. The code: only the folders the laptop needs, and nothing that Git ignores (.env, databases, uploads).
$files = & git -c core.quotepath=off -C $root ls-files -co --exclude-standard -- app bootstrap config database/migrations public resources/views resources/css lang routes artisan composer.json composer.lock |
    Where-Object { $_ -notmatch '^public/(images/landing|dev|storage)/' -and $_ -notmatch '\.map$' -and $_ -notmatch '^public/assets/libs/remixicon/.*\.svg$' } |
    Where-Object { Test-Path -LiteralPath "$root\$_" }
foreach ($file in $files) {
    $target = "$Work\package\app\" + $file.Replace('/', '\')
    [IO.Directory]::CreateDirectory([IO.Path]::GetDirectoryName($target)) | Out-Null
    [IO.File]::Copy("$root\$file", $target, $true)
}
Copy-Item "$root\public\build" "$Work\package\app\public\build" -Recurse -Force
Copy-Item "$PSScriptRoot\laptop.php" "$Work\package\app\laptop.php"
New-Item -ItemType Directory -Force "$Work\package\app\bootstrap\cache" | Out-Null
Get-ChildItem "$Work\package\app\bootstrap\cache" -Filter *.php | Remove-Item
Set-Content "$Work\package\app\bootstrap\cache\keep.txt" 'Laravel writes here.'

# 2. PHP packages, exactly as in composer.lock and without the ones for development.
Push-Location "$Work\package\app"
try {
    & cmd /c "composer install --no-dev --no-scripts --no-interaction --prefer-dist --optimize-autoloader --quiet 2>&1"
    if ($LASTEXITCODE -ne 0) { throw 'composer install failed.' }
} finally { Pop-Location }

# 3. PHP itself, with only the parts OtoCloud uses.
foreach ($name in 'php.exe', 'php8ts.dll', 'libcrypto-3-x64.dll', 'libssl-3-x64.dll', 'libsqlite3.dll', 'libssh2.dll', 'nghttp2.dll', 'icudt*.dll', 'icuin*.dll', 'icuuc*.dll', 'icuio*.dll', 'license.txt') {
    Copy-Item "$Php\$name" "$Work\package\php"
}
foreach ($name in 'curl', 'fileinfo', 'gd', 'intl', 'mbstring', 'openssl', 'pdo_sqlite', 'zip', 'opcache') { Copy-Item "$Php\ext\php_$name.dll" "$Work\package\php\ext" }
foreach ($name in 'vcruntime140.dll', 'vcruntime140_1.dll', 'msvcp140.dll') { Copy-Item "$env:WINDIR\System32\$name" "$Work\package\php" }
$authorities = @("$env:ProgramFiles\Git\mingw64\etc\ssl\certs\ca-bundle.crt", "$env:ProgramFiles\Git\usr\ssl\certs\ca-bundle.crt") | Where-Object { Test-Path $_ } | Select-Object -First 1
if (-not $authorities) { throw 'No list of certificate authorities found (part of Git for Windows).' }
Copy-Item $authorities "$Work\package\php\ca-bundle.crt"
Copy-Item "$PSScriptRoot\php.ini" "$Work\package\php\php.ini"

# 4. The tray program.
$common = '/nologo', '/optimize+', '/platform:x64', '/target:winexe', "/win32icon:$PSScriptRoot\app.ico", "/win32manifest:$PSScriptRoot\app.manifest",
    '/r:System.dll', '/r:System.Core.dll', '/r:System.Drawing.dll', '/r:System.Windows.Forms.dll', "/r:$fx\System.IO.Compression.dll", "/r:$fx\System.IO.Compression.FileSystem.dll", "/r:$fx\Microsoft.CSharp.dll"
& $csc @common "/out:$Work\package\OtoCloud.exe" "$PSScriptRoot\src\Shared.cs" "$PSScriptRoot\src\Tray.cs"
if ($LASTEXITCODE -ne 0) { throw 'The tray program could not be built.' }

# 5. Nothing private, and no names too long for Windows.
$all = Get-ChildItem "$Work\package" -Recurse -File -Force
$bad = $all | Where-Object { $_.Name -match '^\.env|\.(sqlite|sqlite3|sql|bak|gdt|sdf|log|key|pem)$' -or $_.FullName -match '\\(helper-app|node_modules|\.git)\\' }
if ($bad) { throw ('Must not be in the package: ' + (($bad | Select-Object -First 5).FullName -join ', ')) }
$longest = ($all | ForEach-Object { $_.FullName.Length - "$Work\package\".Length } | Measure-Object -Maximum).Maximum
if ($longest -gt 180) { throw "A file name in the package is too long ($longest)." }

# 6. The package and the installer.
Add-Type -AssemblyName System.IO.Compression, System.IO.Compression.FileSystem
$zip = "$Work\otocloud-laptop.zip"
$archive = [IO.Compression.ZipFile]::Open($zip, 'Create')
try {
    foreach ($file in $all) {
        $name = $file.FullName.Substring("$Work\package\".Length).Replace('\', '/')
        [IO.Compression.ZipFileExtensions]::CreateEntryFromFile($archive, $file.FullName, $name, 'Optimal') | Out-Null
    }
} finally { $archive.Dispose() }
[IO.File]::WriteAllText("$Work\version.txt", $Version)
& $csc @common "/resource:$zip,package" "/resource:$Work\version.txt,version" "/out:$Work\OtoCloud-Setup.exe" "$PSScriptRoot\src\Shared.cs" "$PSScriptRoot\src\Setup.cs"
if ($LASTEXITCODE -ne 0) { throw 'The installer could not be built.' }

Copy-Item $zip, "$Work\OtoCloud-Setup.exe" $Out -Force
$manifest = [ordered]@{ version = $Version; file = 'otocloud-laptop.zip'; sha256 = (Get-FileHash $zip -Algorithm SHA256).Hash.ToLower(); size = (Get-Item $zip).Length; installer = 'OtoCloud-Setup.exe' }
[IO.File]::WriteAllText("$Out\manifest.json", ($manifest | ConvertTo-Json))
Remove-Item $Work -Recurse -Force
'{0} files, package {1:N0} MB, installer {2:N0} MB' -f $all.Count, ($manifest.size / 1MB), ((Get-Item "$Out\OtoCloud-Setup.exe").Length / 1MB)
