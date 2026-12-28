/**
 * Google Drive's resumable upload, spoken directly by the upload engine (no worker, no page).
 *
 * How it keeps going:
 *  - The sign-in token is needed only once, to open an upload session. After that Google gives a session address that works
 *    without the token for about a week, so a long upload never fails because the token expired.
 *  - The file goes in 2 MB pieces. After any interruption (lost connection, pause, reload) we ask Google how much it already
 *    holds and send only the rest.
 *  - The session address is remembered on this computer per monitor job, so choosing the same file again continues it.
 */

const SESSION_KEY = "gds.drive.sessions";
const KEEP_MS = 6 * 24 * 3600 * 1000; // Google keeps a session for 7 days

let auth = null;
/** the request page tells us how to read and refresh the Google token (the engine outlives the page) */
export const setDriveAuth = (a) => {
  auth = a;
};

const read = () => {
  try {
    return JSON.parse(localStorage.getItem(SESSION_KEY) || "{}") || {};
  } catch (e) {
    return {};
  }
};
const write = (s) => {
  try {
    localStorage.setItem(SESSION_KEY, JSON.stringify(s));
  } catch (e) {
    /* storage full or blocked: the upload still works, it just cannot continue after a reload */
  }
};

export const getSession = (jobId) => {
  if (!jobId) return null;
  const rec = read()[jobId];
  return rec && Date.now() - rec.at < KEEP_MS ? rec : null;
};
export const saveSession = (jobId, rec) => {
  if (!jobId) return;
  const s = read();
  Object.keys(s).forEach((k) => {
    if (!s[k] || Date.now() - s[k].at > KEEP_MS) delete s[k];
  });
  s[jobId] = { ...rec, at: Date.now() };
  write(s);
};
export const dropSession = (jobId) => {
  if (!jobId) return;
  const s = read();
  if (s[jobId]) {
    delete s[jobId];
    write(s);
  }
};

const fail = (message, extra) => Object.assign(new Error(message), extra || {});

/** a fresh Google token; the refresh is allowed 8 seconds (it can hang on phones), then the token we have is used */
export async function freshToken() {
  const hint = "Sign in to Google Drive on the request page, then press Resume.";
  if (!auth) throw fail(hint);
  try {
    await Promise.race([Promise.resolve(auth.refresh()), new Promise((resolve) => setTimeout(resolve, 8000))]);
  } catch (e) {
    /* keep the token we have */
  }
  let token = null;
  try {
    token = auth.getToken();
  } catch (e) {
    token = null;
  }
  if (!token) throw fail(hint);
  return token;
}

/** one request; resolves with the answer whatever its status, rejects only for a lost connection or an abort */
function call({ method, url, headers, body, onProgress, holder }) {
  return new Promise((resolve, reject) => {
    const x = new XMLHttpRequest();
    if (holder) holder.xhr = x;
    x.open(method, url);
    Object.keys(headers || {}).forEach((k) => x.setRequestHeader(k, headers[k]));
    if (onProgress && x.upload) x.upload.onprogress = (ev) => ev.lengthComputable && onProgress(ev.loaded);
    x.onload = () => resolve({ status: x.status, range: x.getResponseHeader("Range"), location: x.getResponseHeader("Location"), text: x.responseText || "" });
    const lost = () => reject(fail("Lost the connection to Google Drive. Check the network.", { network: true }));
    x.onerror = lost;
    x.ontimeout = lost;
    x.onabort = () => reject(fail("Canceled", { canceled: true }));
    x.send(body);
  });
}

const driveMessage = (text) => {
  try {
    const j = JSON.parse(text);
    const e = j.error || {};
    return e.message || (e.errors && e.errors[0] && e.errors[0].message) || "";
  } catch (e) {
    return "";
  }
};

/** Google's "slow down" answers come as 403 too: treat them like 429 so the engine waits and tries again */
const statusOf = (r) => (r.status === 403 && /rateLimit|quotaExceeded.*user|backendError/i.test(r.text) ? 429 : r.status);

const failure = (r, what) => {
  const status = statusOf(r);
  const msg = driveMessage(r.text);
  if (status === 401) return fail("Google Drive says the sign-in expired. Sign in again on the request page, then press Resume.", { status: 0 });
  if (r.status === 403) return fail("Google Drive refused " + what + (msg ? ": " + msg : ". You may not have access to that folder, or the Drive is full.") , { status });
  if (r.status === 404) return fail("Google Drive cannot find the request's folder" + (msg ? " (" + msg + ")" : "") + ". Open the request and upload again.", { status: 0 });
  return fail(msg ? "Google Drive: " + msg : "Google Drive answered with an error (" + r.status + ") while " + what + ".", { status });
};

/** open an upload session for one file; returns the session address */
export async function startSession({ token, name, type, size, folderId, holder }) {
  const r = await call({
    method: "POST",
    url: "https://www.googleapis.com/upload/drive/v3/files?uploadType=resumable&supportsAllDrives=true&fields=id,name,size",
    headers: {
      Authorization: "Bearer " + token,
      "Content-Type": "application/json; charset=UTF-8",
      "X-Upload-Content-Type": type || "application/octet-stream",
      "X-Upload-Content-Length": String(size),
    },
    body: JSON.stringify({ name, description: "File Upload", parents: [folderId] }),
    holder,
  });
  if (r.status < 200 || r.status >= 300 || !r.location) throw failure(r, "to start the upload");
  return r.location;
}

const parseFile = (text) => {
  try {
    const j = JSON.parse(text);
    return j && j.id ? j : null;
  } catch (e) {
    return null;
  }
};

/** what an answer to a piece (or to a "how much do you hold?" question) means */
function interpret(r, what) {
  if (r.status === 200 || r.status === 201) {
    const file = parseFile(r.text);
    if (!file) throw fail("Google Drive did not confirm the upload.", { status: 502 });
    return { done: true, file };
  }
  if (r.status === 308) {
    const m = r.range ? /bytes=\d+-(\d+)/.exec(r.range) : null;
    return { done: false, next: m ? parseInt(m[1], 10) + 1 : 0 };
  }
  if (r.status === 404 || r.status === 410) return { expired: true };
  throw failure(r, what);
}

/** how much of the file does Google hold? */
export async function probe({ uri, total, holder }) {
  const r = await call({ method: "PUT", url: uri, headers: { "Content-Range": "bytes */" + total }, holder });
  return interpret(r, "checking the upload");
}

/** send one piece starting at `start` */
export async function sendPiece({ uri, blob, start, total, onProgress, holder }) {
  const r = await call({
    method: "PUT",
    url: uri,
    headers: { "Content-Range": "bytes " + start + "-" + (start + blob.size - 1) + "/" + total },
    body: blob,
    onProgress,
    holder,
  });
  return interpret(r, "receiving the file");
}
