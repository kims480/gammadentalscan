# OHIF Viewer (DICOM) - how it is wired

Doctors and staff open a DICOM study from a request page: **Results and files -> DICOM studies -> View in OHIF**.

## Pieces

| Piece | Where |
|---|---|
| Viewer app (static, ~150 MB, **not in git**) | `public/ohif/` -> `https://<site>/ohif/` |
| Viewer settings | `public/ohif/app-config.js` (`routerBasename: '/ohif'`, `dicomjson` data source) |
| SPA fallback for `/ohif/...` routes | `routes/web.php` |
| DICOM index (one row per image) | table `dicom_instances` |
| Header reader (no extra library) | `app/Support/DicomHeader.php` |
| API | `app/Http/Controllers/Api/DicomController.php` |
| Uploader / buttons | `DirectUploader.vue` (DICOM checkbox), `ResultsAdmin.vue` (Drive: "Save as DICOM study"), `ResultsPanel.vue` (studies list, View in OHIF) |

## How a study is opened

1. Files are stored in Amazon S3, on the hosting server or the clinic file server (`dicom/<request>/...`), or on Google Drive.
2. `POST /api/dicom/register` reads each file's first bytes, parses the DICOM header and stores the attributes OHIF needs.
3. "View in OHIF" calls `GET /api/dicom/viewer-url`, which checks the user may see the request (staff, or the doctor who referred it)
   and returns `/ohif/viewer/dicomjson?url=<signed manifest URL>`.
4. The manifest (`/dicom/manifest/{request}?study=<uid>`, signed, valid 3 hours) lists the study with
   presigned S3 URLs (or Drive API URLs). OHIF loads the images straight from storage.

Google Drive files must be shared "anyone with the link" and the server needs `GOOGLE_DRIVE_API_KEY`
(Google Cloud API key, Drive API enabled, restricted to the site's domain). The dashboard shares the chosen files automatically.
S3 files stay private; the bucket CORS must allow `GET` from the site origin (same rule as uploads).

## Installing the viewer (once per server, and after changing the version)

The official OHIF build is shipped as the `ohif/app` Docker image. We use its static files, adapted to the `/ohif/` sub-path:

1. Download the `usr/share/nginx/html` folder of the `ohif/app` image layer and unpack it to `public/ohif/`
   (files ship as `*.gz` only: gunzip each to its original name).
2. `index.html`: `window.PUBLIC_URL="/ohif/"` and prefix every `href="/..."`, `src="/..."` with `/ohif/`.
3. In every `*.bundle.*.js` containing `__webpack_require__.p = "/";` change it to `"/ohif/"`.
4. `*.css`: `url(/xxx.woff2)` -> `url(/ohif/xxx.woff2)`.
5. Replace `app-config.js` with the one kept in this repo's history (see `public/ohif/app-config.js` on the server) and empty `init-service-worker.js`.

OHIF is for investigational use; keep the on-screen notice.
