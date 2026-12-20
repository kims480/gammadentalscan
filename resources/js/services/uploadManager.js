import Vue from "vue";
import ServicesConst from "@/services/ServicesConst";
import { Uploads, putFile, apiMessage, isNetworkError, bytes } from "@/services/uploads";
import * as Drive from "@/services/driveTransfer";
import store from "@/store";

/**
 * The upload engine for browser uploads (hosting server, clinic file server, Amazon S3).
 *
 * It lives outside the pages, so closing a dialog or moving to another page never stops an upload. Every file is a
 * "task" with a state the screens show: queued, uploading, waiting (connection lost, trying again by itself), paused,
 * saving, done, failed (press Resume) or canceled.
 *
 * Resume: files go to the hosting/clinic server in 2 MB pieces that are appended in order. Whenever an upload starts again
 * (after Pause, a lost connection, or a Retry from the Upload monitor) the browser asks the server how much of the file it
 * already holds and sends only the rest. The key of the stored file is kept on the monitor job, so this also works after
 * the page was closed: choose the same file again and it continues. Amazon S3 takes a file in one piece, so an S3 upload
 * starts again from the beginning.
 *
 * Google Drive uploads (storage "gdrive") run here too: Drive's own resumable session, 2 MB pieces, the same waiting,
 * pausing and notices. The sign-in token is used only to open the session (see driveTransfer.js).
 */

const STEP = 2 * 1024 * 1024; // small pieces: little is lost when an upload is paused or the connection drops
const MAX_QUIET_TRIES = 120; // about two hours of waiting for a destination to come back // lost-connection tries in a row without any progress before it stops and waits for a person
const MAX_PARALLEL = 2;
const quiet = { localLoading: true, silent: true };
const RUNNING = ["uploading", "waiting", "saving"];

export const manager = Vue.observable({ tasks: [] });

// "back online" messages: a transfer that had to wait tells the person when it starts again and when it is finished
const listeners = [];
export const onNotice = (fn) => {
  listeners.push(fn);
  return () => {
    const i = listeners.indexOf(fn);
    if (i >= 0) listeners.splice(i, 1);
  };
};
const notice = (task, kind) =>
  listeners.slice().forEach((fn) => {
    try {
      fn(task, kind);
    } catch (e) {
      /* a broken listener must not stop an upload */
    }
  });

// everything that must not be reactive (XHR, timers, flags) stays out of the shared state
const runtime = new WeakMap();
let uid = 0;

const api = () => ServicesConst.myApiClient;
const signal = (name) => Object.assign(new Error(name), { canceled: true });

/**
 * o: { job (monitor job or null), requestId, storage ('server'|'s3'|'onprem'), file, categ, comment, pushTarget, label,
 *      resume (true when the monitor job may already have a stored part), after (text shown when done), onDone(),
 *      folderId + where (Google Drive: the request's folder and its readable path) }
 */
export function createTask(o) {
  const task = Vue.observable({
    uid: ++uid,
    job: o.job || null,
    requestId: o.requestId,
    storage: o.storage,
    label: o.label || "the server",
    copyStorage: o.copyStorage || null, // where a remote source is stored (s3, server...), for clearer messages
    name: o.file.name,
    size: o.file.size,
    categ: o.categ,
    comment: o.comment || "",
    pushTarget: o.pushTarget,
    state: "queued",
    percent: 0,
    sent: 0,
    speed: 0, // bytes per second, smoothed
    error: "",
    note: "",
    cause: "", // why the last try was lost (shown while it waits)
    tries: 0,
    after: "",
    savedId: null,
  });
  runtime.set(task, {
    file: o.file,
    xhr: null,
    wake: null,
    running: false,
    pausing: false,
    canceled: false,
    touched: !!o.resume, // an earlier try may have stored part of the file
    fullySent: false,
    uncertainLast: false,
    quiet: 0,
    lastReport: 0,
    sT: 0,
    sB: 0,
    storageUsed: null,
    key: null,
    folderId: o.folderId || null,
    where: o.where || "Google Drive",
    session: null,
    driveFile: null,
    onDone: o.onDone || null,
    afterText: o.after || "",
    copyOf: o.copyOf || null, // "Copy to Google Drive": the id of the stored result file this transfer copies (the file is read remotely)
    sourceOk: false, // a remote read worked at least once (so a later failure is the network, not a missing CORS permission)
    whole: null, // a server that ignored Range sent the whole (small) file: kept here
  });
  manager.tasks.push(task);
  return task;
}

export const taskFor = (jobId) => manager.tasks.find((t) => t.job && t.job.id === jobId && t.state !== "done" && t.state !== "canceled") || null;
export const isRunning = (t) => RUNNING.includes(t.state);
export const hasRunning = () => manager.tasks.some(isRunning);

export function enqueue(task) {
  task.state = "queued";
  task.error = "";
  task.note = "";
  pump();
}

export function pause(task) {
  const r = runtime.get(task);
  if (!r) return;
  if (!r.running) {
    if (task.state === "queued") task.state = "paused";
    return;
  }
  r.pausing = true;
  if (r.xhr) r.xhr.abort();
  if (r.wake) r.wake();
}

export function resume(task) {
  const r = runtime.get(task);
  if (!r || !["paused", "failed", "canceled"].includes(task.state) || r.running) return;
  const wasCanceled = task.state === "canceled";
  r.quiet = 0;
  r.fullySent = false;
  r.uncertainLast = false;
  r.touched = true;
  r.canceled = false;
  task.error = "";
  task.note = "";
  if (!manager.tasks.includes(task)) manager.tasks.push(task);
  if (wasCanceled && task.job) {
    // a canceled monitor job has to be put back in the queue first (it keeps the stored part, so it continues from there)
    task.state = "paused";
    task.note = "Starting again...";
    Uploads.retry(task.job.id)
      .catch(() => {})
      .then(() => {
        task.state = "queued";
        task.note = "";
        pump();
      });
    return;
  }
  task.state = "queued";
  pump();
}

export function cancel(task) {
  const r = runtime.get(task);
  if (!r) return;
  r.canceled = true;
  if (r.xhr) r.xhr.abort();
  if (r.wake) r.wake();
  if (!r.running && !["done", "canceled"].includes(task.state)) task.state = "canceled";
  if (task.job) Uploads.cancel(task.job.id).catch(() => {});
}

function pump() {
  let running = manager.tasks.filter((t) => runtime.get(t).running).length;
  for (const t of manager.tasks) {
    if (running >= MAX_PARALLEL) break;
    const r = runtime.get(t);
    if (t.state === "queued" && !r.running) {
      running++;
      loop(t);
    }
  }
}

function drop(task) {
  setTimeout(() => {
    const i = manager.tasks.indexOf(task);
    if (i >= 0 && ["done", "canceled"].includes(task.state)) manager.tasks.splice(i, 1);
  }, 60000);
}

/**
 * One piece of the file to send, as a Blob. A file chosen on this computer is sliced in memory. A remote file ("Copy to
 * Google Drive": a stored result file) is read from its storage with an HTTP Range request, so a large video is never held whole:
 * - a signed address that expired during a long copy is replaced by a fresh one from the server (once per piece);
 * - a server that ignores Range and answers 200 is only accepted for a small file (read once, then sliced);
 * - a refusal by the browser (no CORS permission on an S3 bucket) is explained, never silent.
 */
const WHOLE_MAX = 32 * 1024 * 1024;
async function readPiece(task, r, file, start, end) {
  if (!file.remote) return file.slice(start, end);
  end = Math.min(end, file.size);
  if (end <= start) return new Blob([]);
  if (r.whole) return r.whole.slice(start, end);
  let refreshed = false;
  for (;;) {
    check(r);
    const ctrl = typeof AbortController !== "undefined" ? new AbortController() : null;
    r.xhr = ctrl ? { abort: () => ctrl.abort() } : null;
    let res;
    try {
      res = await fetch(file.getUrl(), { headers: { Range: "bytes=" + start + "-" + (end - 1) }, signal: ctrl ? ctrl.signal : undefined, cache: "no-store" });
    } catch (e) {
      r.xhr = null;
      if (r.canceled || r.pausing || (e && e.name === "AbortError")) throw signal("Canceled");
      if (!r.sourceOk && task.copyStorage === "s3" && navigator.onLine) {
        throw Object.assign(new Error("S3 would not let the browser read this file. Ask the owner to allow it in the bucket's CORS settings (allow GET and the Range header from this site)."), { status: 0, fatal: true });
      }
      throw Object.assign(new Error("Could not read the file from its storage. Check the connection."), { network: true });
    }
    r.xhr = null;
    if (res.status === 401 || res.status === 403) {
      // the signed address ran out: ask the server for a new one (once), then try the same piece again
      if (refreshed || !file.refreshUrl) throw Object.assign(new Error("The storage refused to give the file (" + res.status + ")."), { status: 0, fatal: true });
      refreshed = true;
      await file.refreshUrl();
      continue;
    }
    if (res.status === 404) throw Object.assign(new Error("The file is no longer on its storage."), { status: 0, fatal: true });
    if (res.status === 416) throw Object.assign(new Error("The stored file is shorter than expected (" + bytes(file.size) + "). It may have been replaced."), { status: 0, fatal: true });
    if (res.status >= 500 || res.status === 408 || res.status === 429) throw Object.assign(new Error("The storage answered " + res.status + "."), { status: res.status });
    if (res.status !== 200 && res.status !== 206) throw Object.assign(new Error("The storage answered " + res.status + "."), { status: 0, fatal: true });
    r.sourceOk = true;
    if (res.status === 206) {
      const m = /bytes (\d+)-(\d+)\//.exec(res.headers.get("Content-Range") || "");
      if (m && parseInt(m[1], 10) !== start) throw Object.assign(new Error("The storage sent the wrong part of the file."), { status: 502, fatal: true });
    } else if (file.size > WHOLE_MAX) {
      // the server ignores Range: reading a large file whole would fill the memory
      if (res.body && res.body.cancel) res.body.cancel().catch(() => {});
      throw Object.assign(new Error("This storage does not support reading part of a file, and the file is too large (" + bytes(file.size) + ") to copy this way."), { status: 0, fatal: true });
    }
    let blob;
    try {
      blob = await res.blob();
    } catch (e) {
      if (r.canceled || r.pausing) throw signal("Canceled");
      throw Object.assign(new Error("The connection was lost while reading the file."), { network: true });
    }
    if (res.status === 200) {
      r.whole = blob;
      return blob.slice(start, end);
    }
    if (blob.size !== end - start) throw Object.assign(new Error("The storage sent a short piece."), { network: true });
    return blob;
  }
}

const check = (r) => {
  if (r.canceled) throw signal("Canceled");
  if (r.pausing) throw signal("Paused");
};

const retryable = (e) => {
  if (!e) return false;
  if (e.canceled || e.fatal) return false; // a reason waiting cannot fix (missing file, no permission): stop and say why
  if (e.network || isNetworkError(e)) return true;
  const status = e.status || (e.response && e.response.status);
  return status >= 500 || status === 408 || status === 429;
};

const reason = (e) => {
  if (e && e.status === 401) return "You were signed out. Sign in again, then press Resume.";
  if (e && e.status === 403) return "This upload was refused by the server.";
  return apiMessage(e, (e && e.message) || "The upload failed.");
};

/** wait, but wake up early on: the network coming back, Pause, Cancel */
function sleep(task, seconds) {
  const r = runtime.get(task);
  return new Promise((resolve) => {
    let left = seconds;
    const tick = () => {
      task.note = (task.cause || "Connection lost.") + " Trying again in " + left + " s" + (navigator.onLine ? "" : " (offline)");
    };
    tick();
    const timer = setInterval(() => {
      left -= 1;
      if (left <= 0) return done();
      tick();
    }, 1000);
    const done = () => {
      clearInterval(timer);
      window.removeEventListener("online", done);
      r.wake = null;
      resolve();
    };
    r.wake = done;
    window.addEventListener("online", done);
  });
}

async function loop(task) {
  const r = runtime.get(task);
  r.running = true;
  r.pausing = false;
  r.canceled = false;
  try {
    for (;;) {
      try {
        await attempt(task);
        task.state = "done";
        task.percent = 100;
        task.note = "";
        task.error = "";
        task.after = r.afterText || "saved";
        if (r.waited) notice(task, "done");
        if (r.onDone) r.onDone(task);
        drop(task);
        return;
      } catch (e) {
        if (r.pausing) {
          task.state = "paused";
          task.note = "Paused. Press Resume to continue from where it stopped.";
          if (task.job) Uploads.report(task.job.id, { status: "waiting_network", error: "Paused on the computer that started it." }).catch(() => {});
          return;
        }
        if (r.canceled || (e && e.canceled)) {
          task.state = "canceled";
          task.note = "";
          drop(task);
          return;
        }
        if (retryable(e) && r.quiet < MAX_QUIET_TRIES) {
          r.quiet++;
          task.tries++;
          task.cause = e && e.message ? String(e.message).replace(/\.?$/, ".") : "";
          task.state = "waiting";
          task.error = "";
          r.waited = true;
          r.backNoticed = false;
          if (task.job) Uploads.report(task.job.id, { status: "waiting_network", error: "Connection lost. Trying again automatically." }).catch(() => {});
          await sleep(task, Math.min(60, 3 * 2 ** Math.min(r.quiet - 1, 5)));
          continue;
        }
        task.state = "failed";
        task.note = "";
        task.error = r.quiet >= MAX_QUIET_TRIES ? "The connection did not come back. Press Resume to continue from where it stopped." : reason(e);
        if (task.job) Uploads.report(task.job.id, { status: "failed", error: task.error }).catch(() => {});
        return;
      }
    }
  } finally {
    r.running = false;
    r.xhr = null;
    pump();
  }
}

async function attempt(task) {
  const r = runtime.get(task);
  check(r);
  task.state = "uploading";
  task.error = "";
  task.note = "";
  if (task.job) await announce(task, r);
  check(r);
  if (r.waited && !r.backNoticed) {
    r.backNoticed = true;
    notice(task, "resumed");
  }
  if (task.storage === "gdrive") {
    // Google Drive: its own session says what arrived, so "uncertain last piece" is settled by asking it again
    if (!r.driveFile) await transferDrive(task);
    check(r);
    await saveDrive(task);
    return;
  }
  if (r.uncertainLast) {
    // the last piece may have arrived although the answer was lost: if the file is complete, only the saving is left
    try {
      await save(task);
      return;
    } catch (e) {
      if (!(e && e.response && e.response.status === 422)) throw e;
      r.uncertainLast = false;
    }
  }
  if (!r.fullySent) {
    await transfer(task);
    r.fullySent = true;
  }
  check(r);
  await save(task);
}

/** tell the monitor this upload is running again; if the server had given up on it meanwhile (silence), bring it back */
async function announce(task, r) {
  const id = task.job.id;
  let res = await Uploads.report(id, { status: "uploading" }).catch((e) => {
    if (e && e.response && [404, 409].includes(e.response.status)) return null;
    if (isNetworkError(e)) throw Object.assign(new Error("offline"), { network: true });
    return null;
  });
  if (res && res.canceled) {
    r.canceled = true;
    throw signal("Canceled");
  }
  if (res && res.job && res.job.status === "failed") {
    await Uploads.retry(id).catch(() => {});
    res = await Uploads.report(id, { status: "uploading" }).catch(() => null);
  }
}

const expectedOffset = (e) => {
  const m = e && e.body ? /expected offset (\d+)/.exec(e.body) : null;
  return m ? parseInt(m[1], 10) : null;
};

/** How much of the file does the server already hold? (an empty piece at the end position is refused with the answer) */
async function probe(target, size, label) {
  if (!size) return 0;
  try {
    await putFile(target.url + "&offset=" + size + "&total=" + size, new Blob([]), "application/octet-stream", () => {}, null, label);
    return size; // it was all there
  } catch (e) {
    if (e && e.status === 409) {
      const n = expectedOffset(e);
      if (n !== null) return n > size ? 0 : n;
    }
    throw e;
  }
}

function onBytes(task, r, loaded) {
  task.sent = loaded;
  task.percent = Math.min(99, Math.round((loaded / (task.size || 1)) * 100));
  const now = Date.now();
  if (!r.sT) {
    r.sT = now;
    r.sB = loaded;
  } else if (now - r.sT >= 1000) {
    const inst = (loaded - r.sB) / ((now - r.sT) / 1000);
    if (inst >= 0) task.speed = task.speed ? task.speed * 0.6 + inst * 0.4 : inst;
    r.sT = now;
    r.sB = loaded;
  }
  if (!task.job || now - r.lastReport < 1500) return;
  r.lastReport = now;
  Uploads.progress(task.job.id, loaded)
    .then((res) => {
      if (res && res.cancel) {
        r.canceled = true;
        if (r.xhr) r.xhr.abort();
      }
    })
    .catch(() => {});
}

async function transfer(task) {
  const r = runtime.get(task);
  const file = r.file;
  const size = task.size;
  const { data } = await api().post(
    "results/upload/presign",
    {
      request_id: task.requestId,
      storage: task.storage,
      job_id: task.job ? task.job.id : undefined,
      resume: r.touched,
      files: [{ name: task.name, type: file.type || "application/octet-stream" }],
    },
    quiet
  );
  const t = data.files[0];
  r.storageUsed = data.storage;
  r.key = t.key;
  r.touched = true;
  r.sT = 0;
  task.speed = 0;
  check(r);

  if (!t.chunked) {
    // one piece (Amazon S3): there is nothing to resume, it starts again
    task.sent = 0;
    task.percent = 0;
    await putFile(t.url, file, t.content_type, (loaded) => onBytes(task, r, loaded), r, task.label);
    return;
  }

  let offset = 0;
  if (t.resumed || task.sent > 0) {
    offset = await probe(t, size, task.label);
    check(r);
  }
  task.sent = offset;
  task.percent = size ? Math.min(99, Math.floor((offset / size) * 100)) : 0;
  if (size && offset >= size) return; // the whole file is already on the server

  let realign = 0;
  do {
    check(r);
    const piece = await readPiece(task, r, file, offset, offset + STEP);
    const last = offset + piece.size >= size;
    try {
      await putFile(t.url + "&offset=" + offset + "&total=" + size, piece, "application/octet-stream", (loaded) => onBytes(task, r, offset + loaded), r, task.label);
    } catch (e) {
      if (e && e.status === 409 && realign < 3) {
        // the server holds a different amount than we thought (a piece got through, or was lost): continue from its position
        const n = expectedOffset(e);
        if (n !== null && n !== offset && n <= size) {
          realign++;
          offset = n;
          task.sent = n;
          continue;
        }
      }
      if (last && e && e.network) r.uncertainLast = true;
      throw e;
    }
    realign = 0;
    r.quiet = 0; // progress was made: the lost-connection counter starts again
    offset += piece.size;
    task.sent = offset;
    task.percent = size ? Math.min(99, Math.round((offset / size) * 100)) : 0;
  } while (offset < size);
}

/** send the file to Google Drive (opening a session, or continuing the one that already holds part of it) */
async function transferDrive(task) {
  const r = runtime.get(task);
  const jobId = task.job ? task.job.id : null;
  const size = task.size;
  const file = r.file;
  let rec = r.session || Drive.getSession(jobId);
  if (rec && (rec.size !== size || rec.name !== task.name)) rec = null; // another file than the one the session was opened for
  let offset = 0;
  if (rec) {
    const p = await Drive.probe({ uri: rec.uri, total: size, holder: r });
    check(r);
    if (p.expired) {
      Drive.dropSession(jobId);
      rec = null;
    } else if (p.done) {
      r.driveFile = p.file;
      task.sent = size;
      return;
    } else offset = p.next;
  }
  if (!rec) {
    const folderId = r.folderId;
    if (!folderId) throw Object.assign(new Error("This upload has no Drive folder here any more. Open the request and upload the file again."), { status: 0 });
    const token = await Drive.freshToken();
    check(r);
    const uri = await Drive.startSession({ token, name: task.name, type: file.type, size, folderId, holder: r });
    rec = { uri, size, name: task.name, folderId };
    Drive.saveSession(jobId, rec);
    offset = 0;
  }
  r.session = rec;
  r.folderId = rec.folderId || r.folderId;
  r.touched = true;
  r.sT = 0;
  task.speed = 0;
  task.sent = offset;
  task.percent = size ? Math.min(99, Math.floor((offset / size) * 100)) : 0;
  let stalled = 0;
  while (offset < size || size === 0) {
    check(r);
    const piece = await readPiece(task, r, file, offset, offset + STEP);
    const last = offset + piece.size >= size;
    let res;
    try {
      res =
        size === 0
          ? await Drive.probe({ uri: rec.uri, total: 0, holder: r })
          : await Drive.sendPiece({ uri: rec.uri, blob: piece, start: offset, total: size, onProgress: (loaded) => onBytes(task, r, offset + loaded), holder: r });
    } catch (e) {
      if (last && e && e.network) r.uncertainLast = true;
      throw e;
    }
    if (res.expired) {
      // Google forgot the session: the next try opens a new one
      Drive.dropSession(jobId);
      r.session = null;
      throw Object.assign(new Error("The Drive upload session ended. Starting it again."), { status: 503 });
    }
    r.quiet = 0;
    if (res.done) {
      r.driveFile = res.file;
      task.sent = size;
      return;
    }
    // Google may hold less than we sent: continue from what it really has
    if (res.next <= offset) {
      if (++stalled >= 3) throw Object.assign(new Error("Google Drive is not accepting the file right now."), { status: 503 });
    } else stalled = 0;
    offset = res.next;
    task.sent = offset;
    task.percent = size ? Math.min(99, Math.round((offset / size) * 100)) : 0;
  }
}

/** Drive has the file: finish the monitor job and link the file to the request */
async function saveDrive(task) {
  const r = runtime.get(task);
  const f = r.driveFile;
  task.state = "saving";
  task.percent = 100;
  if (r.copyOf) return saveCopy(task, r, f);
  if (task.job) await Uploads.report(task.job.id, { status: "completed", remote_ref: f.id }).catch(() => {});
  try {
    await store.dispatch("scanResult/saveRequestFile", {
      requestFiles: [{ id: f.id, name: task.name }],
      request_id: task.requestId,
      file_categ: task.categ || { categ_name: "General", id: 1 },
      folder_id: r.folderId,
      comment: task.comment || "",
    });
    r.afterText = "uploaded to " + r.where + " and saved to this request.";
  } catch (e) {
    r.afterText = "uploaded to " + r.where + ", but it is not linked to this request yet. Open Folder and files, press Check files, then Save selected.";
  }
  task.savedId = f.id;
  Drive.dropSession(task.job ? task.job.id : null);
}

/** a "Copy to Google Drive" is complete: record it against the stored file (the original is not touched) */
async function saveCopy(task, r, f) {
  try {
    await api().post("results/" + r.copyOf + "/copies", { storage: "gdrive", file_id: f.id, folder_id: r.folderId || null, size: task.size }, quiet);
    r.afterText = "copied to " + r.where + ". The original stays where it is.";
  } catch (e) {
    const status = e && e.response && e.response.status;
    if (isNetworkError(e) || status >= 500 || status === 429) throw e; // try again: the file is on Drive, only the note is missing
    r.afterText = status === 409 ? "copied to " + r.where + " (a copy was already recorded)." : "copied to " + r.where + ", but the copy could not be recorded: " + apiMessage(e, "unknown problem");
  }
  if (task.job) await Uploads.report(task.job.id, { status: "completed", remote_ref: f.id }).catch(() => {});
  task.savedId = f.id;
  Drive.dropSession(task.job ? task.job.id : null);
}

async function save(task) {
  const r = runtime.get(task);
  task.state = "saving";
  task.percent = 100;
  const res = await api().post(
    "results/upload/save",
    {
      request_id: task.requestId,
      storage: r.storageUsed || task.storage,
      file_categ: task.categ || { categ_name: "General", id: 1 },
      comment: task.comment || "",
      push_target: task.pushTarget,
      files: [{ key: r.key, name: task.name, job_id: task.job ? task.job.id : undefined }],
    },
    quiet
  );
  const saved = res && res.data && res.data.data && res.data.data[0];
  task.savedId = saved ? saved.id : null;
}

/** "12.3 MB/s - about 2 min left" */
export function speedText(task) {
  if (!task.speed || task.state !== "uploading") return "";
  const rest = Math.max(0, task.size - task.sent);
  const secs = Math.round(rest / task.speed);
  const eta = secs < 60 ? secs + " s" : secs < 3600 ? Math.round(secs / 60) + " min" : Math.floor(secs / 3600) + " h " + Math.round((secs % 3600) / 60) + " min";
  return bytes(task.speed) + "/s - about " + eta + " left";
}

// leaving the page stops an upload: ask first
if (typeof window !== "undefined") {
  window.addEventListener("beforeunload", (e) => {
    if (hasRunning()) {
      e.preventDefault();
      e.returnValue = "Files are still uploading. If you leave this page they stop (you can resume them later).";
      return e.returnValue;
    }
    return undefined;
  });
}
