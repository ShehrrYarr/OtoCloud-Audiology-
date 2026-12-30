# OtoCloud on a clinic's laptop

The clinic keeps working when the internet is down. The laptop runs the same code as the website
(`OTOCLOUD_LAPTOP=true`), with its own PHP and an SQLite database, on `http://otocloud.localhost:8475`.
Everything about the sync is in `app/Offline/`.

| File | What it is |
| --- | --- |
| `build.ps1` | makes `dist/`: the package, the installer and `manifest.json` |
| `src/Setup.cs` | `OtoCloud-Setup.exe`, with the package inside |
| `src/Tray.cs` | the icon beside the clock: runs the pages and the sync, installs updates |
| `src/Shared.cs` | folders, settings, unpacking and preparing a version |
| `laptop.php`, `php.ini` | the web server's start file and PHP's settings |

## A new version

1. `npm run build`, then `powershell -ExecutionPolicy Bypass -File clinic-laptop/build.ps1`
2. Deploy the website first, then copy the three files from `dist/` to its `storage/app/offline/`
   (`manifest.json` last). From then on Lab settings › Offline offers the installer.
3. Laptops download the package by themselves, check its SHA-256 and install it when nobody has
   used the laptop for 15 minutes, or right after Windows starts. If preparing it fails, the old
   version and database stay.

Raise `SyncTypes::FORMAT` when an older laptop could no longer understand what the website sends.
Such a laptop updates first and syncs after that; its unsent entries stay.

## Trying it without touching a real installation

`OtoCloud-Setup.exe /silent /dir=C:\some\folder /port=8476 /noshortcuts`, then start `OtoCloud.exe`
in that folder. `data\program.log` and `data\storage\logs` say what happened.
