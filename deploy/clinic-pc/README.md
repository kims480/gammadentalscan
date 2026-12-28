# Clinic PC (offline mode, Ph3)

Each branch (Nasr City, Heliopolis, Mohandessin) can run its own **clinic server**: a Windows PC on the
branch network that runs this same application with its own database and scan-file folder.
Staff use it exactly like the online site. When the internet drops, nothing changes for them. When the
internet is back, the PC syncs with the online server by itself.

```
Branch network                                   Internet
  reception / radiologist PCs  ──►  Clinic PC  ◄──────────►  Online server
  (browser or installed app)        app + database          (gamma-dental-scan.dandywaves.com)
                                    + scan files            syncs every minute while online
```

## How syncing behaves

- **Every minute** the clinic PC pushes its changes up, then pulls the online changes down.
- **The clinic wins.** If a record was edited at the clinic and online while the link was down, the clinic's
  version is kept. Records the clinic has not pushed yet are never overwritten by a pull.
- **One branch per clinic PC.** A PC set to `HEL` only receives Heliopolis requests, queue tokens, payments
  and notes. Shared data (patients, doctors, staff, prices) goes to every branch. A PC cannot change another
  branch's records; such a push is refused and logged.
- **Transfers between branches** work offline too. The branch a request left is told about the move once;
  after that it no longer receives that request's changes.
- **Queue numbers.** If the clinic and the online site both issued the same queue number while apart, the
  one already online moves to the next free number (the clinic's printed ticket keeps its number).
- **Scan files** stay on the clinic PC. Each upload has a choice, *Then copy to the cloud when the internet is
  back*: Don't copy, Google Drive, Amazon S3 or Hosting server. Chosen copies are sent in the background when the
  internet is up (see *Upload destinations and the Upload monitor* below). The old on/off switch still works.
- The top bar shows the state: **Online – all synced**, **N waiting to sync**, **Working offline** (the clinic
  server works, the internet link is down) or **Offline** (the browser cannot reach the clinic server).

## What you need

| Item | Notes |
|---|---|
| A Windows 10/11 PC that stays on | Fixed IP address on the branch network (set it in the router or Windows). |
| PHP 8.2 or newer | XAMPP with PHP 8.2 is fine. |
| MySQL or MariaDB | XAMPP's MariaDB is fine. Keep it running. |
| A second disk or NAS | For the nightly backup (`backup-clinic.ps1`). |
| The sync secret | The same `SYNC_SECRET` value as on the online server (32+ characters). |

## One-time setup per branch

### 1. Prepare the online server (once, for all branches)

Add to the online server's `.env` (Hostinger), then clear its config cache:

```
SYNC_ENABLED=true
SYNC_ROLE=cloud
SYNC_SECRET=<32+ random characters, keep it private>
```

Deploying the release runs the sync migrations (they add a `uuid` column and change-log triggers to the
synced tables). The database user needs the `TRIGGER` privilege (it has it on Hostinger).

### 2. Take a seed dump of the online database

On the online server (SSH), right after a deploy:

```
cd ~/domains/dandywaves.com/public_html/gamma-dental-scan
mysqldump --single-transaction --routines --triggers -u <db user> -p <db name> > seed.sql
```

Download `seed.sql` to the clinic PC. It holds real patient data: move it by USB or a private channel and
delete it from the PC when the install has finished.

### 3. Put the app on the clinic PC

Copy a release of the app (the same files that are on the online site, including `vendor/` and `public/js`)
to a folder such as `C:\gamma\app`. The release **must be the same version as the online server**.

### 4. Run the installer (elevated PowerShell)

```
cd C:\gamma\app\deploy\clinic-pc
.\install-clinic.ps1 -Branch HEL -Secret "<SYNC_SECRET>" -SeedDump "D:\seed.sql" -AppDir "C:\gamma\app" -FilesPath "D:\GammaFiles"
```

Add `-WhatIf` first to see every step without changing anything. The installer:

1. creates the database and loads the seed dump;
2. writes `.env` from `clinic.env.example` for this branch;
3. runs `php artisan migrate --force` and `php artisan sync:init-clinic --branch=HEL`
   (removes the other branches' work, records where the online log stood, starts the clinic's own log);
4. registers two Windows tasks that run at boot: **GammaClinic-Web** (serves the app on port 8080) and
   **GammaClinic-Scheduler** (runs the sync every minute);
5. opens port 8080 on the private network.

Staff then open `http://<clinic-pc-ip>:8080` (the installer prints the exact address).

## Which address do staff use?

| Who | Address | Works when |
|---|---|---|
| Branch staff (reception, radiologist, cashier, waiting-room screen) | `http://<clinic-pc-ip>:8080` | The device is on the branch network (cable or Wi-Fi). Internet is not needed. |
| Owner, admins, referring doctors | `https://gamma-dental-scan.dandywaves.com` | Internet is up. They see all branches. |

- Give the clinic PC a **fixed IP** (reserve it in the router) so the address never changes, and bookmark it on every staff device.
  A friendlier name such as `http://gamma-hel:8080` can be added with a router DNS entry or each device's hosts file.
- The address is private: it can only be reached from inside the branch network. A phone on mobile data cannot open it.
- **A branch should use one address for daily work.** Use the local address, not the cloud one. If the branch PC is down and
  the internet is up, staff can use the cloud address as a fallback; the PC catches up when it is back.
- **Limit of plain HTTP:** browsers only allow the offline page cache and "install as an app" on `https://` or `localhost`.
  On `http://<clinic-pc-ip>:8080` the app works fully while the clinic PC is reachable, but the saved-page fallback and the install
  option are not available on staff devices (they are on the clinic PC itself, using `http://localhost:8080`). Adding local HTTPS is possible
  as a follow-up if you want installable apps on every device.

> Re-running `sync:init-clinic` on a PC that has already synced is refused, because it would drop changes
> that are not online yet. Use `--force` only on a fresh restore.

### 5. Check it

```
cd C:\gamma\app
php artisan sync:status
php artisan sync:run
```

`sync:status` shows how many changes are waiting, the last sync time and any logged conflicts.
Create a test note at the clinic, run `sync:run`, and look for it on the online site.

## Google Drive for files (optional)

Files can be pushed to Google Drive from the clinic PC without a browser sign-in:

1. In Google Cloud, create a **service account** and download its JSON key to the clinic PC.
2. Share the target Drive folder with the service account's email as **Editor**.
3. In the clinic `.env` set `SYNC_FILES_TARGET=gdrive`, `SYNC_GDRIVE_CREDENTIALS=<path to the JSON>` and
   `SYNC_GDRIVE_FOLDER=<folder id>`, then `php artisan config:clear`.

Without this the push goes to the online server's own storage. The Drive upload has not been run against
real Google yet; test it with one small file before relying on it.

## Upload destinations and the Upload monitor

**Where files go.** The upload box on a request has *Save to* and, on a clinic PC, *Then copy to the cloud when the
internet is back*:

| Page opened at | Save to | Cloud copy | Without internet |
|---|---|---|---|
| Clinic PC address | Clinic file server (this PC) | Don't copy / Google Drive / Amazon S3 / Hosting server | Saving works; the copy waits and goes automatically |
| Online address | Google Drive / Amazon S3 / Hosting server (what is set up) | - | Nothing can be saved: a page from the online address cannot reach the PC's file server (it is plain HTTP on a private network). Use the clinic PC address. |

The copy list only offers what works: Google Drive needs the service account above, Amazon S3 needs the S3 keys on the
**online** server (the clinic PC asks it). The last choice is remembered per clinic PC. Each file keeps its own choice,
and it can be changed on the request's file list (*Copy to the cloud*).

**Retries.** A failed or offline copy is retried automatically after 1, 2, 4, 8... minutes (at most 30 minutes apart, 10 tries
by default, `SYNC_FILES_MAX_ATTEMPTS` in `.env`). The file itself never leaves the clinic file server. After
the last try it waits for a manual *Retry*.

**Upload monitor** (menu *Results & storage*, page `/admin/uploads`): one row per transfer with its progress, status, number of
tries and last error. Tiles: Uploading now, Waiting for internet, Completed today, Failed (click one to filter). Actions: *Retry*,
*Cancel*, *Push now* (managers), *Open request*. A copy that runs on a clinic PC is steered from the monitor opened at that PC's
address; the online monitor shows its state (not the live percentage, which stays on the PC). The live percentage is kept in a
table that is never synced, so big files do not flood the sync.

## Day-to-day

| Task | How |
|---|---|
| Backup | Schedule `backup-clinic.ps1 -Target E:\GammaBackups` nightly in Task Scheduler. Test a restore once. |
| Update to a new release | `.\update-clinic.ps1 -Release D:\gamma-release -AppDir C:\gamma\app`. Update the online server first, then each clinic. |
| Look at conflicts | `php artisan sync:status`; details are in the `sync_conflicts` table. |
| Uploads / cloud copies | Open **Results & storage > Upload monitor**. Failed rows have the reason; *Retry* or *Push now*. `php artisan sync:files` runs one round by hand. |
| Sync is stuck | `php artisan sync:run` prints the reason (wrong secret, server unreachable, a refused record). Queued changes are never dropped. |
| Replace a broken PC | Restore its last backup. If there is none: install a fresh PC from a new seed dump; changes made at the old PC that never reached the online server are lost. |

## Safety notes

- Keep the clinic PC on the private network only. Do not forward port 8080 to the internet.
- `.env` holds the sync secret and database password. Keep it off shared folders.
- The clinic PC and the online server must run the same release, otherwise a new column on one side is ignored by the other until both are updated.
- The DICOM study upload does not yet have a clinic-aware path; DICOM studies go straight to the online server.
