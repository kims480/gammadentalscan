# Clinic file server for Gamma Dental Scan

This lets the website keep scan files on a computer inside Gamma Dental. The browser sends files straight to
this computer and reads them straight from it, using links that the website signs and that expire.

## What the computer needs

- Always switched on, with enough disk space, and a backup (this becomes the only copy of the files).
- PHP 7.4 or newer with a web server (on Windows, XAMPP is enough).
- An **HTTPS** address that works from the internet. The website is on HTTPS, so a plain `http://192.168...`
  address will not work. The simplest way without a static IP or router changes is a Cloudflare Tunnel.

## Install (Windows + XAMPP)

1. Create `C:\xampp\htdocs\gamma-files\` and copy into it `index.php`, `config.sample.php` and `FileGateway.php`.
2. Rename `config.sample.php` to `config.php`. Set:
   - `root` - a folder outside `htdocs`, for example `D:/GammaScanFiles`
   - `secret` - 32 or more random characters. In PowerShell:
     `-join ((48..57)+(65..90)+(97..122) | Get-Random -Count 48 | % {[char]$_})`
3. Start Apache. Opening `http://localhost/gamma-files/` should answer `{"message":"Invalid or expired link."}`.
4. Publish it over HTTPS. With Cloudflare Tunnel (needs a domain on Cloudflare):
   - Zero Trust -> Networks -> Tunnels -> Create, install the connector on this computer.
   - Add a public hostname such as `files.yourdomain.com` pointing to `http://localhost:80`.
   - Serve **only** this folder on that hostname (an Apache virtual host whose DocumentRoot is `gamma-files`),
     so the rest of XAMPP (phpMyAdmin and so on) is not exposed to the internet.
5. On the website server, add to `.env` and run `php artisan config:clear`:

       ONPREM_URL=https://files.yourdomain.com/
       ONPREM_SECRET=the same secret as config.php

6. In the dashboard: Storage settings -> Clinic file server -> Test connection -> Save choice.

## Good to know

- While this computer or its internet line is down, files stored on it cannot be opened, and uploads fail.
- Cloudflare's free plan limits one request to 100 MB. The website uploads in 5 MB pieces, so large scans work.
- Removing a file from a request in the dashboard does not delete it from this disk.
- Never share `config.php`. If the secret leaks, change it here and in the website `.env`.
