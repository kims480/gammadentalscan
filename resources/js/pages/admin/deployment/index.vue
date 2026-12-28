<template>
  <div class="gds-page">
    <gds-page-header
      title="Deployment guide"
      subtitle="How the online server and the branch PCs (offline mode) are set up, updated and looked after"
      icon="mdi-rocket-launch-outline"
      :breadcrumbs="[{ text: 'Home', to: '/' }, { text: 'Administration' }, { text: 'Deployment guide' }]"
    />

    <!-- this server -->
    <div class="gds-card pa-4 mb-4">
      <div class="d-flex align-center flex-wrap">
        <div class="gds-h2 mr-3">This server</div>
        <v-chip small :color="roleColor" dark class="mr-2">{{ roleText }}</v-chip>
        <v-chip v-if="status && !status.enabled" small outlined class="mr-2">Sync is off</v-chip>
        <v-spacer />
        <v-btn small text :loading="loading" @click="load"><v-icon left small>mdi-refresh</v-icon>Refresh</v-btn>
      </div>
      <div v-if="!status" class="gds-caption mt-1">{{ loading ? "Checking…" : "Status not available." }}</div>
      <div v-else-if="status.role === 'clinic'" class="mt-2 guide-facts">
        <div><span>Waiting to sync</span><strong>{{ status.pending }}</strong></div>
        <div><span>Files waiting</span><strong>{{ status.files_waiting }}</strong></div>
        <div><span>Cloud reachable</span><strong>{{ status.cloud_reachable ? "Yes" : "No" }}</strong></div>
        <div><span>Last sync</span><strong>{{ when(status.last_sync_at) }}</strong></div>
        <div v-if="status.conflicts !== undefined"><span>Conflicts logged</span><strong>{{ status.conflicts }}</strong></div>
        <div v-if="status.last_error" class="guide-err"><span>Last problem</span><strong>{{ status.last_error }}</strong></div>
      </div>
      <div v-else class="gds-caption mt-1">
        {{
          status.enabled
            ? "This is the online server. Branch PCs sync with it through /api/sync."
            : "Offline mode is not switched on here (SYNC_ENABLED is off)."
        }}
      </div>
    </div>

    <v-tabs v-model="tab" show-arrows class="mb-3">
      <v-tab v-for="t in tabs" :key="t">{{ t }}</v-tab>
    </v-tabs>

    <v-tabs-items v-model="tab" class="transparent">
      <!-- ============================== OVERVIEW -->
      <v-tab-item>
        <div class="gds-card pa-4 mb-3">
          <div class="gds-h2 mb-2">The idea in one minute</div>
          <p>
            The <strong>online server</strong> (Hostinger) holds the data of all three branches. Each branch can also run its own
            <strong>branch PC</strong>: a Windows PC that runs this same application with its own database and scan-file folder. Staff
            use their branch PC, so work never stops when the internet drops. Once a minute, whenever the internet is up, the PC and
            the online server swap their changes.
          </p>
          <v-simple-table dense class="guide-table">
            <thead><tr><th>Piece</th><th>Where it lives</th><th>How it gets there</th></tr></thead>
            <tbody>
              <tr><td><strong>The software</strong></td><td>Online server and each branch PC</td><td>Online: automatically through GitHub. Branch PC: installed by hand, once per branch, and updated by hand.</td></tr>
              <tr><td><strong>The data</strong></td><td>Online database and each branch PC's database</td><td>Never deployed. Synced automatically every minute.</td></tr>
              <tr><td><strong>Scan files</strong></td><td>Branch PC disk (and the cloud if the file's switch is on)</td><td>Uploaded in the background when the file's "also push to cloud" switch is on.</td></tr>
            </tbody>
          </v-simple-table>
        </div>

        <div class="gds-card pa-4 mb-3">
          <div class="gds-h2 mb-2">Which address do people use?</div>
          <v-simple-table dense class="guide-table">
            <thead><tr><th>Who</th><th>Address</th><th>Needs internet?</th></tr></thead>
            <tbody>
              <tr><td>Branch staff: reception, radiologist, cashier, waiting-room screen</td><td><code>http://&lt;branch-pc-ip&gt;:8080</code> (for example <code>http://192.168.1.20:8080</code>)</td><td>No</td></tr>
              <tr><td>Owner, admins, referring doctors</td><td><code>https://gamma-dental-scan.dandywaves.com</code></td><td>Yes</td></tr>
            </tbody>
          </v-simple-table>
          <ul class="mt-2">
            <li>The branch address only opens from devices on the branch network (cable or Wi-Fi), not from mobile data.</li>
            <li>Give the branch PC a <strong>fixed IP</strong> in the router and bookmark the address on every staff device.</li>
            <li>A branch should work through its own PC. If the PC is down and the internet is up, staff can use the cloud address as a fallback; the PC catches up when it returns.</li>
            <li>Over plain <code>http://</code>, browsers do not allow "install as an app" or the saved-page fallback on staff devices. Both work on the branch PC itself using <code>http://localhost:8080</code>. Local HTTPS is a possible later improvement.</li>
          </ul>
        </div>

        <div class="gds-card pa-4">
          <div class="gds-h2 mb-2">What one sync does</div>
          <ol class="guide-steps">
            <li><strong>Ping:</strong> the branch PC checks the cloud is reachable and the shared secret matches. If not, it stops and the changes stay queued.</li>
            <li><strong>Push:</strong> it sends its changes (signed, up to 300 at a time). Where both sides edited the same record, the <strong>branch's version wins</strong>.</li>
            <li><strong>Pull:</strong> it receives this branch's online changes plus shared data (patients, doctors, staff, prices). It skips any record it edited and has not pushed yet.</li>
            <li><strong>Files:</strong> scans whose "also push to cloud" switch is on are uploaded.</li>
          </ol>
          <div class="gds-caption mt-1">
            A branch only receives its own requests, queue tokens, payments and notes. It cannot change another branch's records.
            A patient transferred to another branch is moved with their request and tokens, offline too.
          </div>
        </div>
      </v-tab-item>

      <!-- ============================== CLOUD -->
      <v-tab-item>
        <div class="gds-card pa-4 mb-3">
          <div class="gds-h2 mb-1">Online server: how releases reach Hostinger</div>
          <p class="mb-2">
            Deploying means pushing to the <code>upgrade/laravel-12</code> branch on GitHub (the branch production runs).
            <strong>Never push <code>master</code></strong>: it is the old version, and its old workflow would overwrite the live site.
            The workflow named <em>Deploy to Hostinger (SSH)</em> then builds the site, copies the files to the server and runs the database migrations. It takes about two minutes.
          </p>
          <div class="gds-caption">Part A is the one-time setup (already done on the live server on 18 Dec 2026; read it if you ever rebuild the server). Part B is what you do for <strong>every</strong> release. Part C is the way back.</div>
        </div>

        <div class="gds-card pa-4 mb-3">
          <div class="gds-h2 mb-3">Part A · One-time setup of the online server</div>

          <gs n="A1" title="Check the server can run offline mode">
            <p>Offline mode records changes with database <em>triggers</em>. The database user needs the <code>TRIGGER</code> privilege, and if the server's binary log is on, the setting <code>log_bin_trust_function_creators</code> must be on. Check both from the server:</p>
            <gc label="Connect (SSH port 65002; the user and address are in the Hostinger panel)" code="ssh -p 65002 <ssh-user>@<server-address>" />
            <gc label="Then ask the database" code="cd ~/domains/dandywaves.com/public_html/gamma-dental-scan
grep -E '^DB_(DATABASE|USERNAME)=' .env
mysql -u <db-user> -p <db-name> -e &quot;SHOW GRANTS; SHOW VARIABLES WHERE Variable_name IN ('log_bin','log_bin_trust_function_creators');&quot;" />
            <template #expect>a line with <code>ALL PRIVILEGES</code> on your database, and <code>log_bin = OFF</code> (or <code>log_bin_trust_function_creators = ON</code>).</template>
            <template #ifnot>Ask Hostinger support to enable trigger creation for your database user. Do not go on until this is true: the offline-mode migration would fail halfway.</template>
          </gs>

          <gs n="A2" title="Check the GitHub secrets the workflow needs">
            <p>On GitHub open the repository → <strong>Settings</strong> → <strong>Secrets and variables</strong> → <strong>Actions</strong>. These repository secrets must exist:</p>
            <ul>
              <li><code>SSH_PASSWORD</code> the server's SSH password.</li>
              <li><code>FTP_SERVER</code> the server address.</li>
            </ul>
            <p>The workflow file (<code>.github/workflows</code>) also holds the SSH port (65002), the SSH user, the server's fingerprint and the folder on the server. If you change the Hostinger password or move servers, update them here.</p>
          </gs>

          <gs n="A3" title="Back up the settings file, then add the sync settings">
            <p>On the server, in the site folder. This keeps a safe copy of <code>.env</code> first, then adds three lines with a freshly generated secret. It does nothing if the lines are already there.</p>
            <gc code="cd ~/domains/dandywaves.com/public_html/gamma-dental-scan
mkdir -p ~/backups && cp .env ~/backups/env-backup-$(date +%Y%m%d-%H%M)
grep -q '^SYNC_' .env || printf '\n# Offline mode: this is the online server\nSYNC_ENABLED=true\nSYNC_ROLE=cloud\nSYNC_SECRET=%s\n' &quot;$(openssl rand -hex 32)&quot; >> .env
grep -E '^SYNC_(ENABLED|ROLE)=' .env" />
            <template #expect><code>SYNC_ENABLED=true</code> and <code>SYNC_ROLE=cloud</code>. The secret is not printed on purpose.</template>
            <template #ifnot>If the lines were not added, open the file with <code>nano .env</code> and type them by hand. Use <code>openssl rand -hex 32</code> for the secret.</template>
          </gs>

          <gs n="A4" title="Know where the secret is">
            <p>Every branch PC needs the same <code>SYNC_SECRET</code>. Read it only when you are installing a branch, and never send it by e-mail or chat in the open.</p>
            <gc code="grep '^SYNC_SECRET=' ~/domains/dandywaves.com/public_html/gamma-dental-scan/.env" />
          </gs>
        </div>

        <div class="gds-card pa-4 mb-3">
          <div class="gds-h2 mb-3">Part B · Every release, step by step</div>

          <gs n="B1" title="On your computer: make sure you are on the right branch and the tests pass">
            <p>Open a terminal in the project folder (the one with <code>artisan</code> in it).</p>
            <gc code="git status
git checkout upgrade/laravel-12
git merge <your-feature-branch>
php artisan test" />
            <template #expect><code>git status</code> shows no half-finished edits; the merge ends without conflicts; the tests end with <code>OK</code> (one test may be marked "risky"; that is normal).</template>
            <template #ifnot>If the merge reports conflicts, open the listed files, fix the lines between the <code>&lt;&lt;&lt;&lt;&lt;&lt;&lt;</code> and <code>&gt;&gt;&gt;&gt;&gt;&gt;&gt;</code> markers, then <code>git add</code> them and <code>git commit</code>. If tests fail, do not deploy.</template>
          </gs>

          <gs n="B2" title="On the server: back up the database">
            <p>This takes a few seconds. Keep the file until the release has proved itself.</p>
            <gc code="cd ~/domains/dandywaves.com/public_html/gamma-dental-scan
mkdir -p ~/backups
mysqldump --single-transaction --routines --triggers -u <db-user> -p <db-name> > ~/backups/gamma-$(date +%Y%m%d-%H%M).sql
ls -lh ~/backups | tail -3
tail -n 1 $(ls -t ~/backups/gamma-*.sql | head -1)" />
            <template #expect>a new file of at least a few hundred KB, and its last line says <code>-- Dump completed on …</code>.</template>
            <template #ifnot>If the file is tiny or has no "Dump completed" line, do not deploy. Check the database user and name in <code>.env</code> and try again.</template>
          </gs>

          <gs n="B3" title="Push">
            <p>First confirm you are on the branch production runs, then push. This is the moment the deploy starts.</p>
            <gc code="git branch --show-current
git push origin upgrade/laravel-12" />
            <template #expect>the first line prints <code>upgrade/laravel-12</code>; the push ends with <code>upgrade/laravel-12 -> upgrade/laravel-12</code>.</template>
            <template #ifnot>If it says <code>master</code> or anything else, stop and switch branch. If the push is rejected as "behind", run <code>git pull origin upgrade/laravel-12</code> first.</template>
          </gs>

          <gs n="B4" title="Watch the deploy on GitHub">
            <ol>
              <li>Open the repository on GitHub and click the <strong>Actions</strong> tab.</li>
              <li>Click the top run, named <em>Deploy to Hostinger (SSH)</em> (the one with your commit message).</li>
              <li>Click the job <strong>deploy</strong> to see its steps: Set up job, Checkout, Set up PHP, Install PHP dependencies, Set up Node, Install JS dependencies, Build assets, Trust the server's SSH host key, Install sshpass, Upload with rsync, Run Laravel post-deploy commands.</li>
            </ol>
            <template #expect>every step with a green tick after about two minutes.</template>
            <template #ifnot>
              Click the red step and read the last lines.
              <ul>
                <li><strong>Trust the server's SSH host key:</strong> a temporary hiccup. Open the run and choose <em>Re-run failed jobs</em>.</li>
                <li><strong>Build assets or Install dependencies:</strong> a problem in the code. Nothing was uploaded. Fix it, push again.</li>
                <li><strong>Run Laravel post-deploy commands:</strong> the files are already live but a database change failed. Read the error, fix, push again (migrations that already ran are not repeated). If the site misbehaves meanwhile, see Part C.</li>
              </ul>
            </template>
          </gs>

          <gs n="B5" title="Check the live server">
            <gc code="cd ~/domains/dandywaves.com/public_html/gamma-dental-scan
php artisan migrate:status | tail -6
php artisan route:list --path=api/sync" />
            <p>Then in a browser: open <code>https://gamma-dental-scan.dandywaves.com</code>, press <strong>Ctrl+F5</strong> to skip the old cached copy, sign in, and open the screens the release changed.</p>
            <template #expect>the newest migrations listed as <code>Ran</code>; the sync routes listed; the site loads and you can sign in.</template>
            <template #ifnot>A blank page or "500" means something broke. Look at the end of the server log (<code>tail -50 storage/logs/laravel.log</code>) and see Part C.</template>
          </gs>

          <gs n="B6" title="Update the branch PCs">
            <p>If the release changed anything a branch PC runs (almost every release does), update each branch PC afterwards, one at a time, following <strong>Daily use → Updating a branch PC</strong>. Until then a branch keeps working on its old version.</p>
          </gs>
        </div>

        <div class="gds-card pa-4">
          <div class="gds-h2 mb-3">Part C · Going back</div>
          <gs n="C1" title="First try: fix forward">
            <p>Most problems are a screen or a message that is wrong. Fix it in a new small release and push (steps B1 to B5). This is the safest way.</p>
          </gs>
          <gs n="C2" title="Last resort: restore the database">
            <p><strong>This loses everything entered since the backup.</strong> Do it only if the data itself is damaged, and tell the developer first, especially if branch PCs are in use. Put the site into maintenance mode, restore, then bring it back:</p>
            <gc code="cd ~/domains/dandywaves.com/public_html/gamma-dental-scan
php artisan down
mysql -u <db-user> -p <db-name> < ~/backups/<the-backup-file>.sql
php artisan up" />
            <template #expect>the site opens again with the data as it was at the backup.</template>
            <template #ifnot>Branch PCs that had synced newer changes push them again on their next sync, which is what you want. If a restore was needed because of the new code, also deploy the older code (revert the commit and push).</template>
          </gs>
        </div>
      </v-tab-item>

      <!-- ============================== BRANCH PC -->
      <v-tab-item>
        <div class="gds-card pa-4 mb-3">
          <div class="gds-h2 mb-1">Branch PC: install, step by step</div>
          <p class="mb-2">Do this once for each branch. Allow about two hours for the first one. Work through the steps in order and tick the "New branch PC" checklist as you go.</p>
          <div class="gds-h2 mb-1 mt-3">Have these in front of you</div>
          <v-simple-table dense class="guide-table">
            <tbody>
              <tr><td>Branch code</td><td><code>NSR</code> Nasr City · <code>HEL</code> Heliopolis · <code>MOH</code> Mohandessin</td></tr>
              <tr><td>The PC</td><td>Windows 10/11, stays on all day, on the branch network, administrator rights</td></tr>
              <tr><td>The sync secret</td><td>From step A4 of the Online server tab</td></tr>
              <tr><td>Server access</td><td>SSH user, address and password (port 65002)</td></tr>
              <tr><td>Backup place</td><td>A second disk, USB drive or NAS</td></tr>
            </tbody>
          </v-simple-table>
        </div>

        <div class="gds-card pa-4 mb-3">
          <div class="gds-h2 mb-3">Phase 1 · Prepare the Windows PC</div>

          <gs n="1" title="Give the PC a fixed IP address">
            <p>Staff will type this address, so it must never change. The best way is a <strong>DHCP reservation</strong> in the router:</p>
            <ol>
              <li>On the PC open PowerShell and run <code>ipconfig /all</code>. Note the <strong>IPv4 Address</strong> and the <strong>Physical Address</strong> (MAC) of the adapter in use.</li>
              <li>Open the router's admin page (often <code>http://192.168.1.1</code>), find <em>DHCP</em> or <em>Address reservation</em>, and bind that MAC to that IP.</li>
              <li>Restart the PC and run <code>ipconfig</code> again to confirm the IP stayed the same.</li>
            </ol>
            <template #expect>the same IPv4 address after a restart. Write it down: <code>http://THAT-IP:8080</code> is what staff will use.</template>
            <template #ifnot>If you cannot change the router, set a static IP in Windows: Settings → Network &amp; Internet → your adapter → IP assignment → Edit → Manual. Use an address outside the router's DHCP range.</template>
          </gs>

          <gs n="2" title="Stop the PC from sleeping">
            <p>Settings → System → Power &amp; battery → Screen and sleep → set both <strong>Sleep</strong> options to <strong>Never</strong>. Also set Windows Update's <em>Active hours</em> to cover the branch's opening hours, so it does not restart in the middle of the day.</p>
          </gs>

          <gs n="3" title="Install XAMPP (it provides PHP and MySQL)">
            <ol>
              <li>Download XAMPP from <code>apachefriends.org</code>. Choose the build that includes <strong>PHP 8.2</strong> (8.2.x).</li>
              <li>Install to <code>C:\xampp</code>. Only <strong>MySQL</strong> and <strong>PHP</strong> are needed (Apache is not used).</li>
              <li>Open the <strong>XAMPP Control Panel</strong>. Next to <strong>MySQL</strong> click the red <strong>X</strong> to install it as a Windows service, then click <strong>Start</strong>.</li>
            </ol>
            <template #expect>the MySQL line in the panel turns green with a PID, and the red X became a green tick (it will now start with Windows).</template>
            <template #ifnot>If MySQL will not start, another MySQL may already use port 3306. Stop that one, or change the port in <code>my.ini</code> (the installer's database settings then need the new port).</template>
          </gs>

          <gs n="4" title="Make PHP available from any folder">
            <ol>
              <li>Press the Windows key, type <strong>environment variables</strong>, open <em>Edit the system environment variables</em> → <strong>Environment Variables</strong>.</li>
              <li>Under <em>System variables</em> select <strong>Path</strong> → <strong>Edit</strong> → <strong>New</strong> and type <code>C:\xampp\php</code> → OK three times.</li>
              <li>Close any PowerShell windows and open a new one (as administrator, see step 10).</li>
            </ol>
            <gc code="php -v" />
            <template #expect>a first line starting <code>PHP 8.2</code>.</template>
            <template #ifnot>"php is not recognized" means the Path entry is missing or PowerShell was not reopened. A different version means another PHP is earlier in the Path: move <code>C:\xampp\php</code> to the top.</template>
          </gs>

          <gs n="5" title="Switch on the PHP extensions the app needs">
            <p>Open <code>C:\xampp\php\php.ini</code> in Notepad. Search for each of these and make sure the line has <strong>no semicolon at the start</strong> (remove it if there is): <code>extension=mbstring</code>, <code>extension=openssl</code>, <code>extension=pdo_mysql</code>, <code>extension=fileinfo</code>, <code>extension=curl</code>, <code>extension=gd</code>, <code>extension=zip</code>. Save, then check:</p>
            <gc code="php -m | findstr /i &quot;mbstring openssl pdo_mysql fileinfo curl gd zip&quot;" />
            <template #expect>seven lines, one for each name.</template>
            <template #ifnot>A missing name means its line is still commented out or misspelled in <code>php.ini</code>.</template>
          </gs>

          <gs n="6" title="Create the folders">
            <p>The app goes in <code>C:\gamma\app</code>; scan files go on a data disk (here <code>D:\GammaFiles</code>; if the PC has only a C: drive use <code>C:\GammaFiles</code> and use that path in step 12).</p>
            <gc code="mkdir C:\gamma\app
mkdir D:\GammaFiles
C:\xampp\mysql\bin\mysql.exe -u root -e &quot;select version();&quot;" />
            <template #expect>the folders are created, and a MariaDB/MySQL version number is printed.</template>
            <template #ifnot>An "access denied" for root means someone set a root password: remember it and add <code>-DbPassword "..."</code> to the installer command in step 12.</template>
          </gs>
        </div>

        <div class="gds-card pa-4 mb-3">
          <div class="gds-h2 mb-3">Phase 2 · Make the package on the online server</div>

          <gs n="7" title="Make the release package">
            <p>The online server already holds a complete, built copy of the application. This packs it (without settings, logs and uploaded files) into one file. Do it right after the latest deploy so the branch starts on the same version.</p>
            <gc code="ssh -p 65002 <ssh-user>@<server-address>
cd ~/domains/dandywaves.com/public_html/gamma-dental-scan
mkdir -p ~/backups
tar czf ~/backups/gamma-release.tar.gz --exclude='./.env' --exclude='./.env.*' --exclude='./public/storage' --exclude='./bootstrap/cache/*.php' --exclude='./storage/logs/*' --exclude='./storage/framework/sessions/*' --exclude='./storage/framework/cache/data/*' --exclude='./storage/framework/views/*' --exclude='./storage/app/*' .
ls -lh ~/backups/gamma-release.tar.gz" />
            <template #expect>one file, typically tens of MB.</template>
            <template #ifnot>If it is only a few KB the command ran in the wrong folder. Make sure you did the <code>cd</code> line first.</template>
          </gs>

          <gs n="8" title="Make the seed dump (a copy of the data)">
            <p>The branch PC starts from a copy of the online database. The installer then keeps only this branch's requests and tokens. Name the file with the branch code so copies are not mixed up. <strong>It contains real patient data: handle it privately.</strong></p>
            <gc code="mysqldump --single-transaction --routines --triggers -u <db-user> -p <db-name> > ~/backups/seed-HEL.sql
ls -lh ~/backups/seed-HEL.sql
tail -n 1 ~/backups/seed-HEL.sql" />
            <template #expect>the last line says <code>-- Dump completed on …</code>.</template>
          </gs>

          <gs n="9" title="Copy both files to the branch PC">
            <p>Use a USB drive, or on the branch PC (PowerShell) use <code>scp</code>, which Windows 10/11 includes. It asks for the server's SSH password.</p>
            <gc code="scp -P 65002 <ssh-user>@<server-address>:backups/gamma-release.tar.gz D:\
scp -P 65002 <ssh-user>@<server-address>:backups/seed-HEL.sql D:\
dir D:\gamma-release.tar.gz, D:\seed-HEL.sql" />
            <template #expect>each copy ends at 100%, and both files are listed with sizes matching the server.</template>
            <template #ifnot>"Connection timed out" means the PC cannot reach the server on port 65002: check its internet link. "Permission denied" means the user or password is wrong.</template>
          </gs>
        </div>

        <div class="gds-card pa-4 mb-3">
          <div class="gds-h2 mb-3">Phase 3 · Install</div>

          <gs n="10" title="Open PowerShell as administrator">
            <p>Press the Windows key, type <strong>PowerShell</strong>, right-click <em>Windows PowerShell</em> → <strong>Run as administrator</strong>. The title bar says "Administrator". The install registers Windows tasks and a firewall rule, which need these rights.</p>
          </gs>

          <gs n="11" title="Unpack the app">
            <gc code="Set-ExecutionPolicy -Scope Process Bypass
tar -xzf D:\gamma-release.tar.gz -C C:\gamma\app
dir C:\gamma\app\artisan
dir C:\gamma\app\deploy\clinic-pc" />
            <template #expect><code>artisan</code> listed, and the folder <code>clinic-pc</code> showing <code>install-clinic.ps1</code> and the other scripts. (The first line only allows scripts in this window; it changes nothing permanent.)</template>
            <template #ifnot>If <code>artisan</code> is missing, the package was made in the wrong folder (step 7) or the extraction failed: delete <code>C:\gamma\app</code>, recreate it and try again.</template>
          </gs>

          <gs n="12" title="Run the installer">
            <p>Replace <code>HEL</code> with this branch's code and <code>&lt;SYNC_SECRET&gt;</code> with the secret from step A4. Add <code>-WhatIf</code> to see every step without changing anything, then run it again without.</p>
            <gc code="cd C:\gamma\app\deploy\clinic-pc
.\install-clinic.ps1 -Branch HEL -Secret &quot;<SYNC_SECRET>&quot; -SeedDump &quot;D:\seed-HEL.sql&quot; -AppDir &quot;C:\gamma\app&quot; -FilesPath &quot;D:\GammaFiles&quot;" />
            <v-simple-table dense class="guide-table mt-2">
              <thead><tr><th>Option</th><th>Meaning</th><th>Default</th></tr></thead>
              <tbody>
                <tr><td><code>-Branch</code></td><td>NSR, HEL or MOH</td><td>required</td></tr>
                <tr><td><code>-Secret</code></td><td>the shared sync secret (32+ characters)</td><td>required</td></tr>
                <tr><td><code>-SeedDump</code></td><td>the .sql file from step 8</td><td>required</td></tr>
                <tr><td><code>-AppDir</code></td><td>where you unpacked the app</td><td>required</td></tr>
                <tr><td><code>-FilesPath</code></td><td>where scan files are kept</td><td><code>D:\GammaFiles</code></td></tr>
                <tr><td><code>-Port</code></td><td>port staff will use</td><td><code>8080</code></td></tr>
                <tr><td><code>-RemoteUrl</code></td><td>the online server</td><td>the live site address</td></tr>
                <tr><td><code>-Php</code>, <code>-MysqlBin</code></td><td>if PHP or MySQL are not in the standard places</td><td><code>php</code>, <code>C:\xampp\mysql\bin</code></td></tr>
                <tr><td><code>-DbUser</code>, <code>-DbPassword</code>, <code>-Database</code></td><td>MySQL login and database name</td><td><code>root</code>, empty, <code>gammadentalscan_clinic</code></td></tr>
              </tbody>
            </v-simple-table>
            <p class="mt-2 mb-1">It prints a heading for each stage:</p>
            <ol>
              <li><strong>Checking the PC</strong> – PHP 8.2, MySQL, the files, and shows the address staff will use.</li>
              <li><strong>Creating database … and loading the seed dump</strong> – this takes a minute.</li>
              <li><strong>Writing .env</strong> – the branch's settings (an old .env, if any, is saved beside it).</li>
              <li><strong>Preparing the app</strong> – migrations, then <code>sync:init-clinic</code>, which keeps only this branch's work and prints how many rows it removed from other branches.</li>
              <li><strong>Registering Windows tasks</strong> – <em>GammaClinic-Web</em> (the app, at boot) and <em>GammaClinic-Scheduler</em> (the sync, every minute) – and opens port 8080 on the private network.</li>
            </ol>
            <template #expect>a green final line: <code>Done. Staff open http://&lt;ip&gt;:8080</code>, after a small status table from <code>sync:status</code> showing role <code>clinic</code>.</template>
            <template #ifnot>The installer stops with a plain message at the first problem: wrong PHP version, MySQL not found, secret too short, seed file missing. Fix what it says and run it again; it is safe to repeat on a fresh install. If it prints an address you do not recognise, the PC has several network adapters: set the right one in <code>APP_URL</code> in <code>C:\gamma\app\.env</code>.</template>
          </gs>
        </div>

        <div class="gds-card pa-4 mb-3">
          <div class="gds-h2 mb-3">Phase 4 · Test before anyone relies on it</div>

          <gs n="13" title="Check the sync from the PC">
            <gc code="cd C:\gamma\app
php artisan sync:status
php artisan sync:run" />
            <template #expect>the last line is <code>Synced: N pushed, N pulled, …, 0 conflicts</code>.</template>
            <template #ifnot>The message names the reason. "The online server is not reachable" means no internet or a wrong <code>SYNC_REMOTE_URL</code>. "…SYNC_SECRET differs" means the secret does not match the server. See the Troubleshooting tab.</template>
          </gs>

          <gs n="14" title="Open it from another device">
            <p>On a reception PC or phone connected to the branch network, open <code>http://&lt;branch-pc-ip&gt;:8080</code> and sign in with a staff account. Staff accounts must have this branch set on the <strong>Branches</strong> page, otherwise they will see the wrong branch's data.</p>
            <template #expect>the dashboard, with this branch's name in the top bar (the owner sees "All branches"), and a green cloud icon meaning "Online – all synced".</template>
            <template #ifnot>If the page does not open, check from the branch PC itself first (<code>http://localhost:8080</code>). If that works, the firewall or the IP is the problem: see Troubleshooting.</template>
          </gs>

          <gs n="15" title="The cable test (do not skip this)">
            <ol>
              <li>On the branch address, create a new test request (note it down, for example "TEST OFFLINE 1").</li>
              <li><strong>Cut the internet</strong> (unplug the router's internet cable or switch its internet off; keep the branch network itself working).</li>
              <li>Within a minute the top-bar icon changes to orange <strong>Working offline</strong>. Keep working: create a patient, add a note to the test request, create a queue token. Everything should work normally.</li>
              <li>Restore the internet. Within about a minute the icon shows <strong>Syncing…</strong> and then <strong>Online – all synced</strong>.</li>
              <li>Open the online site and confirm the test request, patient, note and token are there.</li>
            </ol>
            <template #expect>everything created while offline shows up online, once, with nothing missing.</template>
            <template #ifnot>Run <code>php artisan sync:run</code> on the PC and read its message. Do not go live until this test passes.</template>
          </gs>
        </div>

        <div class="gds-card pa-4">
          <div class="gds-h2 mb-3">Phase 5 · Protect and hand over</div>

          <gs n="16" title="Schedule the nightly backup">
            <p>The branch PC holds the newest data until it syncs, so back it up every night. In Windows:</p>
            <ol>
              <li>Press the Windows key, type <strong>Task Scheduler</strong>, open it → <strong>Create Basic Task…</strong>.</li>
              <li>Name: <code>Gamma backup</code>. Trigger: <strong>Daily</strong>, at <code>02:00</code>.</li>
              <li>Action: <strong>Start a program</strong>. Program: <code>powershell.exe</code>. Arguments:
                <gc code="-ExecutionPolicy Bypass -File C:\gamma\app\deploy\clinic-pc\backup-clinic.ps1 -Target E:\GammaBackups" />
              </li>
              <li>Finish, then open the task's <strong>Properties</strong> → tick <strong>Run whether user is logged on or not</strong> and <strong>Run with highest privileges</strong>.</li>
              <li>Right-click the task → <strong>Run</strong> once to test.</li>
            </ol>
            <template #expect>a new dated folder in the backup location containing the database file and a <code>files</code> folder. It keeps 30 days.</template>
            <template #ifnot>If nothing appears, open PowerShell and run the command from the Arguments line by hand to see the error (often the backup folder does not exist, or MySQL has a password: add <code>-DbPassword</code>).</template>
          </gs>

          <gs n="17" title="Hand over and clean up">
            <ul>
              <li>Bookmark <code>http://&lt;branch-pc-ip&gt;:8080</code> on every reception, radiologist and cashier device and on the waiting-room screen.</li>
              <li>Tell the managers the four status messages (Daily use tab) and that they can press <strong>Sync now</strong>.</li>
              <li><strong>Delete</strong> <code>seed-HEL.sql</code> and <code>gamma-release.tar.gz</code> from the branch PC, from your own computer, and from <code>~/backups</code> on the server if you no longer need them.</li>
              <li>Write the branch address, the PC's name and where the backups go on a card kept at the branch.</li>
            </ul>
          </gs>

          <gs n="18" title="Optional: Google Drive for scan files">
            <p>Without this, files you mark "also push to cloud" go to the online server's own storage. To send them to Google Drive straight from the branch PC:</p>
            <ol>
              <li>In Google Cloud Console create a project (or use one), enable the <strong>Google Drive API</strong>, create a <strong>service account</strong> and download its <strong>JSON key</strong> to the branch PC (for example <code>D:\GammaFiles\google-service-account.json</code>).</li>
              <li>In Google Drive create the folder for scans and <strong>share it with the service account's e-mail as Editor</strong>. Open the folder and copy the id from the address bar (the text after <code>/folders/</code>).</li>
              <li>Edit <code>C:\gamma\app\.env</code> and set:
                <gc code="SYNC_FILES_TARGET=gdrive
SYNC_GDRIVE_CREDENTIALS=D:/GammaFiles/google-service-account.json
SYNC_GDRIVE_FOLDER=<folder id>" />
              </li>
              <li>Run <code>php artisan config:clear</code>, upload one small file with the "also push to cloud" switch on, run <code>php artisan sync:files</code>, and look for it in the Drive folder.</li>
            </ol>
            <template #ifnot>This upload has not been run against real Google yet, so test with one small file before relying on it. Use forward slashes in the paths in <code>.env</code>.</template>
          </gs>
        </div>
      </v-tab-item>

      <!-- ============================== DAILY USE -->
      <v-tab-item>
        <div class="gds-card pa-4 mb-3">
          <div class="gds-h2 mb-2">What the top-bar indicator means</div>
          <v-simple-table dense class="guide-table">
            <thead><tr><th>Shows</th><th>Meaning</th><th>What to do</th></tr></thead>
            <tbody>
              <tr><td><v-chip x-small color="green" dark>Online – all synced</v-chip></td><td>Everything is up to date.</td><td>Nothing.</td></tr>
              <tr><td><v-chip x-small color="orange" dark>N waiting to sync</v-chip></td><td>Changes are queued and will go within a minute.</td><td>Nothing; managers can press <em>Sync now</em>.</td></tr>
              <tr><td><v-chip x-small color="orange" dark>Working offline</v-chip></td><td>The branch PC works, but the internet or the online server cannot be reached.</td><td>Keep working. Check the internet link if it lasts.</td></tr>
              <tr><td><v-chip x-small color="red" dark>Offline</v-chip></td><td>The browser cannot reach the branch PC itself.</td><td>Check the PC is on and the network cable or Wi-Fi is connected.</td></tr>
            </tbody>
          </v-simple-table>
        </div>

        <div class="gds-card pa-4 mb-3">
          <div class="gds-h2 mb-2">Where files are stored: one folder per request</div>
          <p>
            Every storage uses the same layout, so a file is easy to find whichever place it went to:
          </p>
          <gc label="Folder layout (same on every storage)" code="Gamma-Dental/
  RQ-20261214-000001/
    scan.jpg
    scan-2.jpg      (same name again gets -2, -3 ...)
    DICOM/          (DICOM studies of that request)" />
          <ul>
            <li>The top folder is <code>Gamma-Dental</code>. It is set by <code>SCAN_FILES_FOLDER</code> in the online server's <code>.env</code> (Google Drive's screen still says "Gamma-Dental" whatever you set).</li>
            <li>A file keeps its own name. Nothing is ever overwritten.</li>
            <li>Files uploaded before this layout sit in <code>scan-results/&lt;number&gt;</code> and still open, download and delete normally.</li>
          </ul>
          <div class="gds-h2 mt-3 mb-2">File storage &rarr; File manager</div>
          <ul>
            <li>Under <strong>Results &amp; storage &rarr; File storage &rarr; File manager</strong>: pick the storage (Hosting server, Amazon S3, clinic file server or Google Drive), then use the folder tree on the left and the contents on the right, like Windows.</li>
            <li><strong>Search</strong> finds a request folder by its number or a file by its name, across the whole storage.</li>
            <li>Each file has <strong>Open</strong>, <strong>Download</strong> and <strong>Delete for good</strong> (two-step confirmation, logged).</li>
            <li>Branch admins see only their own branch's folders. The on-premises file server is shown from the system's records because it cannot be listed directly.</li>
          </ul>
          <div class="gds-h2 mt-3 mb-2">Moving older files into request folders (owners only)</div>
          <ol>
            <li>Open <strong>File manager</strong> on <em>Hosting server</em> (or <em>Amazon S3</em>). If older files exist, a banner offers <strong>Move older files</strong>.</li>
            <li>Press it. It first shows a <strong>dry run</strong>: what would move, nothing changes yet.</li>
            <li>Read the list. Confirm only if it looks right. Files that are being uploaded are skipped.</li>
            <li>Every move is written to the Activity log (<code>file_moved</code>). A file that cannot be moved stays where it was (<code>file_move_failed</code>).</li>
          </ol>
          <div class="gds-h2 mt-3 mb-2">Google Drive uploads</div>
          <p>
            They now run in the same background engine as the other places. They carry on while you move to other pages, wait and resume when the connection drops,
            and show in the Upload monitor. Retry in the monitor continues from where it stopped when you choose the same file on the same computer
            (Google keeps the upload session for about 6 days). A closed tab or a frozen phone browser still pauses a browser upload until the app is opened again on that device.
          </p>
        </div>

        <div class="gds-card pa-4 mb-3">
          <div class="gds-h2 mb-2">Upload destinations &amp; the Upload monitor</div>
          <p>
            The upload box on a request shows <strong>Save to</strong> as coloured tiles: tap one or more to choose where the file goes <em>now</em>
            (a ticked tile has a tick and a coloured border; the dot says whether that place can be reached). On a branch PC there is a second row of tiles,
            <strong>Then copy to the cloud when the internet is back</strong>, where you pick one place for the clinic to send a copy <em>later</em>. The tiles only
            show what that server can really do. The second row's last choice is remembered. A tile that cannot be reached right now still works: its upload waits and
            starts by itself, and you get a message.
          </p>
          <v-simple-table dense class="guide-table">
            <thead><tr><th>You open the system at</th><th>Save to offers</th><th>Copy to the cloud</th><th>Without internet</th></tr></thead>
            <tbody>
              <tr><td><strong>Branch PC address</strong></td><td>Clinic file server (always)</td><td>Don't copy, Google Drive*, Amazon S3**, Hosting server</td><td>Saving still works. The cloud copy waits, then goes by itself (retried 1, 2, 4... up to 30 minutes apart).</td></tr>
              <tr><td><strong>Online address</strong></td><td>Google Drive, Amazon S3, Hosting server (whatever is set up)</td><td>Not shown</td><td>Nothing can be saved: the page cannot reach any server. Open the system from the branch PC address instead.</td></tr>
            </tbody>
          </v-simple-table>
          <div class="gds-caption mt-1">* only when the branch PC has the Google service account set up. ** only when the online server has the S3 keys and bucket.</div>
          <p class="mt-3">
            <strong>Upload monitor</strong> (Results &amp; storage menu) lists every transfer: browser uploads and the copies a branch PC sends to the cloud.
            The four tiles are filters: <em>Uploading now</em>, <em>Waiting for internet</em>, <em>Completed today</em>, <em>Failed</em>. A small cloud icon in the
            top bar appears while something is running or failed; click it to open the monitor.
          </p>
          <ul>
            <li><strong>Failed</strong> (red): read the message, press <em>Retry</em>. A copy to the cloud is also retried automatically; after 10 tries it waits for you.</li>
            <li><strong>Waiting for internet</strong> (orange): nothing to do. The file is safe on the clinic file server.</li>
            <li><strong>Push now</strong> sends one copy immediately; <strong>Cancel</strong> stops it for good (the file stays at the clinic).</li>
            <li>A copy that runs on a branch PC can only be retried, cancelled or pushed from the monitor opened at <em>that branch PC's address</em>; the online monitor shows its state.</li>
            <li>A browser upload that failed cannot be restarted from the monitor (the file is only in that browser): open the request and press <em>Retry</em> in the upload box, or upload the file again.</li>
          </ul>
        </div>

        <div class="gds-card pa-4 mb-3">
          <div class="gds-h2 mb-2">Result file badges and Copy to Google Drive</div>
          <ul>
            <li>Every file on a request has a coloured badge that says where it is kept: <strong>Google Drive</strong> (green), <strong>Hosting server</strong> (blue), <strong>Amazon S3</strong> (orange), <strong>Clinic file server</strong> (teal) or <strong>On-premises server</strong>. Hover over it to see the folder, <code>Gamma-Dental/&lt;request number&gt;</code>. A second badge, <em>Also on Google Drive</em>, means a copy was made.</li>
            <li><strong>Copy to Google Drive</strong> (button under the badges, for managers) sends a copy of a file that is not on Drive yet. Your browser does the work with your own Google sign-in, so that computer must be signed in to Google; if it is not, you are asked. The original is kept. It continues if you open another page, and shows in the Upload monitor.</li>
            <li>For a file on Amazon S3 the bucket must allow the browser to read it (CORS: allow <code>GET</code> and the <code>Range</code> header from this site's address). Without it the copy stops with a message that says so.</li>
            <li>On a branch PC the button appears for the files that PC holds (open the system from the branch PC address). It is different from <em>Copy to the cloud (from this PC)</em>, which the PC does by itself without a Google sign-in.</li>
            <li>The list of copies is not synced: a copy made on a branch PC is only shown there, and a copy made online is not shown at the branch PCs.</li>
          </ul>
        </div>

        <div class="gds-card pa-4 mb-3">
          <div class="gds-h2 mb-2">Amazon S3 settings (owners only)</div>
          <ul>
            <li>Open <strong>Storage &gt; Settings</strong> and scroll to the <strong>Amazon S3 connection</strong> card. Type the bucket name, the region and the access key of the IAM user, then press <strong>Save</strong>. No change to the server file (<code>.env</code>) is needed.</li>
            <li>Press <strong>Test connection</strong> to confirm. It writes, reads and deletes a tiny test file and checks the bucket's CORS rule, and tells you in plain words what is missing. You can test before saving.</li>
            <li>The card shows the <strong>IAM policy</strong> and the <strong>CORS rule</strong> for your bucket, each with a copy button, ready to paste into AWS. Keep <em>Block all public access</em> ON: files open through short-lived signed links.</li>
            <li>The access key and secret are kept <strong>encrypted in the database</strong> and are never shown again. If the server's <code>APP_KEY</code> ever changes they cannot be read and must be typed again, so keep <code>APP_KEY</code> stable.</li>
            <li>These settings belong to <strong>one server</strong>. A branch PC has its own database, so type the S3 settings on each branch PC too if it should copy files to S3.</li>
          </ul>
        </div>

        <div class="gds-card pa-4 mb-3">
          <div class="gds-h2 mb-2">Who does what</div>
          <v-simple-table dense class="guide-table">
            <thead><tr><th>Who</th><th>Job</th></tr></thead>
            <tbody>
              <tr><td>Branch staff</td><td>Work as usual and glance at the status. Nothing to manage.</td></tr>
              <tr><td>Branch manager</td><td>Press <em>Sync now</em> in the top bar when in a hurry; watch the "waiting" count.</td></tr>
              <tr><td>Owner / IT</td><td>Sees all branches on the online site; keeps backups and updates; checks <code>sync:status</code> if a branch reports a problem.</td></tr>
            </tbody>
          </v-simple-table>
        </div>

        <div class="gds-card pa-4 mb-3">
          <div class="gds-h2 mb-2">Backups (on every branch PC)</div>
          <p>The branch PC holds the newest data until it syncs, so back it up every night to another disk or a NAS. In Windows Task Scheduler create a daily task (for example 02:00) that runs:</p>
          <gc code="powershell -File C:\gamma\app\deploy\clinic-pc\backup-clinic.ps1 -Target E:\GammaBackups" />
          <div class="gds-caption">It keeps 30 days by default. Practise a restore once, before you need it.</div>
        </div>

        <div class="gds-card pa-4 mb-3">
          <div class="gds-h2 mb-2">Updating to a new version</div>
          <ol class="guide-steps">
            <li>Deploy to the online server first (Cloud tab).</li>
            <li>On the server, make a fresh release package (Branch PC, step 1) and copy it to the branch PC.</li>
            <li>On the branch PC, extract it to a temporary folder and run the updater. It keeps the branch's <code>.env</code> and data, runs migrations and restarts the app.</li>
          </ol>
          <gc code="mkdir D:\gamma-release
tar -xzf D:\gamma-release.tar.gz -C D:\gamma-release
cd C:\gamma\app\deploy\clinic-pc
.\update-clinic.ps1 -Release D:\gamma-release -AppDir C:\gamma\app" />
          <div class="gds-caption">Keep every branch on the same version as the online server, so a new database column exists on both sides.</div>
        </div>

        <div class="gds-card pa-4">
          <div class="gds-h2 mb-2">Other jobs</div>
          <ul>
            <li><strong>A branch PC breaks:</strong> install a replacement from a fresh seed dump (steps 1-4), or restore the last backup. Changes that never reached the online server and are not in a backup are lost, so keep backups.</li>
            <li><strong>Change the sync secret:</strong> change it on the online server and on every branch PC at the same time. Until they all match, syncing stops with a "signature" message and changes stay queued.</li>
            <li><strong>A new branch:</strong> add it on the <strong>Branches</strong> page first. The installer only accepts the codes NSR, HEL and MOH; for a new code, ask the developer to add it.</li>
            <li><strong>The PC's IP address changes:</strong> staff bookmarks stop working. Reserve the IP in the router, then update the bookmarks and <code>APP_URL</code> in the PC's <code>.env</code>.</li>
          </ul>
        </div>
      </v-tab-item>

      <!-- ============================== TROUBLESHOOTING -->
      <v-tab-item>
        <div class="gds-card pa-4">
          <div class="gds-h2 mb-2">Problems and fixes</div>
          <v-simple-table dense class="guide-table">
            <thead><tr><th>You see</th><th>Likely cause</th><th>Fix</th></tr></thead>
            <tbody>
              <tr><td>A Drive upload shows "interrupted" after closing the page</td><td>An old upload (before the background engine) or the page was closed on another device.</td><td>Open <em>Upload monitor</em> and press Retry with the same file on the same computer. Otherwise upload the file again from the request.</td></tr>
              <tr><td>File manager shows <code>scan-results</code> folders with numbers</td><td>Those files were uploaded before the request-folder layout.</td><td>An owner can press <em>Move older files</em> in the File manager (dry run first).</td></tr>
              <tr><td>"The online server is not reachable. Changes stay queued."</td><td>No internet, or the online site is down.</td><td>Nothing is lost. Open the online site from the PC's browser; if it opens, check <code>SYNC_REMOTE_URL</code> in <code>.env</code>.</td></tr>
              <tr><td>"…rejected the signature: SYNC_SECRET differs"</td><td>The secret on this PC and on the server are different.</td><td>Copy the server's value into the PC's <code>.env</code>, then <code>php artisan config:clear</code>.</td></tr>
              <tr><td>"Unknown branch code"</td><td>Wrong <code>SYNC_BRANCH</code> or branch code.</td><td>Use NSR, HEL or MOH exactly as on the Branches page.</td></tr>
              <tr><td>Red <strong>Offline</strong> on staff devices</td><td>The branch PC is off, or the address changed, or the firewall blocks port 8080.</td><td>Switch the PC on; check its IP with <code>ipconfig</code>; confirm the "Gamma Clinic" firewall rule exists.</td></tr>
              <tr><td>The address does not open at all</td><td>The GammaClinic-Web task is not running.</td><td>Task Scheduler → GammaClinic-Web → Run. Check it is set to start at boot.</td></tr>
              <tr><td>Waiting count never goes down</td><td>The scheduler task is not running, or syncing fails.</td><td>Task Scheduler → GammaClinic-Scheduler. Then run <code>php artisan sync:run</code> by hand to see the reason.</td></tr>
              <tr><td>"This clinic serves another branch and cannot change this record"</td><td>A record of another branch was edited on this PC.</td><td>Logged in the conflicts count; the record is not changed online. Make the change at the right branch.</td></tr>
              <tr><td>Two patients have different queue numbers than printed</td><td>Both sides issued the same number while apart.</td><td>By design the branch's printed ticket keeps its number and the online one moved. Nothing to do.</td></tr>
              <tr><td>A file stays "waiting" and never reaches the cloud</td><td>The file's switch is off, the record has not synced yet, or the cloud target is not set up.</td><td>Turn the switch on; check <code>sync:status</code>; for Google Drive check the three <code>SYNC_GDRIVE_*</code> / <code>SYNC_FILES_TARGET</code> settings.</td></tr>
              <tr><td>"could not find driver" or a missing-extension error</td><td>A PHP extension is off.</td><td>Enable it in <code>php.ini</code> (pdo_mysql, mbstring, openssl, fileinfo, curl, gd, zip) and restart the tasks.</td></tr>
              <tr><td>Re-running the installer says the PC "has already synced"</td><td>A safety check: re-initialising would drop changes not yet online.</td><td>Only on a fresh restore, add <code>--force</code> to <code>sync:init-clinic</code>. Otherwise leave it.</td></tr>
              <tr><td>The cloud deploy run is red at "Trust the server's SSH host key"</td><td>A temporary hiccup.</td><td>Re-run failed jobs in GitHub Actions.</td></tr>
            </tbody>
          </v-simple-table>
          <div class="gds-caption mt-2">Useful commands on a branch PC (from <code>C:\gamma\app</code>): <code>php artisan sync:status</code> shows what is waiting and the last sync; <code>php artisan sync:run</code> syncs now and prints the reason if it cannot.</div>
        </div>
      </v-tab-item>

      <!-- ============================== CHECKLISTS -->
      <v-tab-item>
        <v-row>
          <v-col v-for="c in checklists" :key="c.title" cols="12" md="4">
            <div class="gds-card pa-4 h-100">
              <div class="gds-h2 mb-1">{{ c.title }}</div>
              <div class="gds-caption mb-2">{{ c.note }}</div>
              <v-checkbox
                v-for="(item, i) in c.items"
                :key="i"
                v-model="checked[c.key + i]"
                :label="item"
                dense
                hide-details
                class="mt-0 guide-check"
              />
              <v-btn small text class="mt-2" @click="clear(c)">Clear ticks</v-btn>
            </div>
          </v-col>
        </v-row>
        <div class="gds-caption mt-2">Ticks are kept in this browser only, so each person can run through them on their own.</div>
      </v-tab-item>
    </v-tabs-items>
  </div>
</template>

<script>
import api from "@/services/ServicesConst";
import GuideCode from "@/components/admin/GuideCode.vue";
import GuideStep from "@/components/admin/GuideStep.vue";

const CHECK_KEY = "gds.deployChecks";

export default {
  name: "DeploymentGuide",
  components: { gc: GuideCode, gs: GuideStep },
  data() {
    return {
      tab: 0,
      tabs: ["Overview", "Online server", "Branch PC (offline)", "Daily use", "Troubleshooting", "Checklists"],
      status: null,
      loading: false,
      checked: {},
      checklists: [
        {
          key: "cloud",
          title: "Online release",
          note: "Every time you deploy.",
          items: [
            "Work is merged into upgrade/laravel-12 (not master)",
            "Tests pass locally",
            "Database backup taken on the server and the file size looks right",
            "Pushed; the GitHub run is green",
            "Site opens and you can sign in",
            "migrate:status shows the new migrations as Ran",
            "Branch PCs updated afterwards, one at a time",
          ],
        },
        {
          key: "branch",
          title: "New branch PC",
          note: "Once per branch, before go-live.",
          items: [
            "PC on the branch network with a fixed IP",
            "PHP 8.2 and MySQL installed and starting with Windows",
            "Release package and seed dump made on the server, copied privately",
            "install-clinic.ps1 finished without errors",
            "sync:run ends with “Synced”",
            "Staff devices open the branch address and sign in",
            "Test: note created offline arrives online after reconnecting",
            "Seed dump and release package deleted",
            "Nightly backup scheduled and one restore practised",
          ],
        },
        {
          key: "golive",
          title: "Go-live day",
          note: "The first day a branch works from its own PC.",
          items: [
            "Branch address bookmarked on every staff device and the waiting-room screen",
            "Each staff member's branch is correct on the Branches page",
            "Rooms for the branch are set up",
            "Managers know the four status messages",
            "Someone knows where the backup is and how to run sync:status",
            "Plan agreed for what to do if the branch PC is off (cloud address as fallback)",
          ],
        },
      ],
    };
  },
  computed: {
    roleText() {
      if (!this.status) return "…";
      return this.status.role === "clinic" ? "Branch PC (offline mode)" : "Online server";
    },
    roleColor() {
      return this.status && this.status.role === "clinic" ? "green darken-2" : "blue darken-2";
    },
  },
  watch: {
    checked: {
      deep: true,
      handler(v) {
        try {
          localStorage.setItem(CHECK_KEY, JSON.stringify(v));
        } catch (e) {
          /* private mode: ticks just are not kept */
        }
      },
    },
  },
  created() {
    try {
      this.checked = JSON.parse(localStorage.getItem(CHECK_KEY) || "{}") || {};
    } catch (e) {
      this.checked = {};
    }
    this.load();
  },
  methods: {
    load() {
      this.loading = true;
      api.myApiClient
        .get("sync/status", { silent: true, localLoading: true })
        .then((r) => (this.status = r.data))
        .catch(() => (this.status = null))
        .finally(() => (this.loading = false));
    },
    when(v) {
      if (!v) return "never";
      const d = new Date(v);
      return isNaN(d) ? v : d.toLocaleString();
    },
    clear(c) {
      const next = Object.assign({}, this.checked);
      c.items.forEach((_, i) => delete next[c.key + i]);
      this.checked = next;
    },
  },
};
</script>

<style scoped>
.guide-table td, .guide-table th { vertical-align: top; padding-top: 8px !important; padding-bottom: 8px !important; }
.guide-table code, p code, li code, .gds-caption code { background: rgba(31, 122, 63, 0.1); padding: 1px 6px; border-radius: 5px; font-size: 0.9em; box-shadow: none; color: inherit; }
.guide-table code, p code, li code { overflow-wrap: anywhere; }
.guide-steps { padding-inline-start: 22px; }
.guide-steps li { margin: 4px 0; }
.guide-facts { display: flex; flex-wrap: wrap; gap: 8px 28px; }
.guide-facts span { display: block; font-size: 12px; opacity: 0.7; }
.guide-facts strong { font-size: 15px; }
.guide-err strong { color: #b3261e; }
.guide-check ::v-deep .v-label { font-size: 14px; }
</style>
