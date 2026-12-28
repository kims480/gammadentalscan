import Vue from "vue";
import ServicesConst from "@/services/ServicesConst";

/**
 * Upload destinations + the Upload monitor: shared names, colours and the small API wrapper.
 * Background calls use { localLoading: true, silent: true } so they never flash the page veil or the error toast.
 */
export const DESTINATIONS = {
  clinic: { label: "Clinic file server", short: "Clinic server", icon: "mdi-nas", color: "teal darken-2" },
  gdrive: { label: "Google Drive", short: "Google Drive", icon: "mdi-google-drive", color: "green darken-2" },
  s3: { label: "Amazon S3", short: "Amazon S3", icon: "mdi-aws", color: "orange darken-3" },
  server: { label: "Hosting server", short: "Hosting server", icon: "mdi-server", color: "blue darken-3" },
  onprem: { label: "On-premises file server", short: "On-prem server", icon: "mdi-server-network", color: "teal darken-3" },
  cloud: { label: "Online storage", short: "Online storage", icon: "mdi-cloud-outline", color: "blue-grey" },
  none: { label: "Do not copy", short: "No cloud copy", icon: "mdi-cloud-off-outline", color: "grey" },
};

export const STATUSES = {
  queued: { text: "Queued", icon: "mdi-clock-outline", color: "blue-grey" },
  waiting_network: { text: "Waiting for internet", icon: "mdi-wifi-off", color: "orange darken-2" },
  uploading: { text: "Uploading", icon: "mdi-cloud-upload-outline", color: "blue darken-1" },
  completed: { text: "Completed", icon: "mdi-check-circle-outline", color: "green darken-1" },
  failed: { text: "Failed", icon: "mdi-alert-circle-outline", color: "red darken-1" },
  canceled: { text: "Canceled", icon: "mdi-cancel", color: "grey darken-1" },
};

export const destName = (d) => (DESTINATIONS[d] || { label: d || "?" }).label;

/** "Browser -> Clinic file server" / "Clinic PC -> Google Drive" */
export const route = (job) => (job.kind === "push" ? "Clinic PC" : "Browser") + " \u2192 " + destName(job.destination);

export const bytes = (n) => {
  n = Number(n) || 0;
  if (n >= 1073741824) return (n / 1073741824).toFixed(1) + " GB";
  if (n >= 1048576) return (n / 1048576).toFixed(1) + " MB";
  if (n >= 1024) return Math.round(n / 1024) + " KB";
  return n + " B";
};

const quiet = { localLoading: true, silent: true };
const api = ServicesConst.myApiClient;

export const Uploads = {
  destinations: () => api.get("uploads/destinations", quiet).then((r) => r.data),
  list: (params) => api.get("uploads", { params, ...quiet }).then((r) => r.data),
  summary: (params) => api.get("uploads/summary", { params, ...quiet }).then((r) => r.data),
  // extra: { scan_result_id } when the transfer is a "Copy to Google Drive" of a file that is already stored
  create: (requestId, destination, files, extra) =>
    api
      .post("uploads", { request_id: requestId, destination, files: files.map((f) => ({ name: f.name, size: f.size, type: f.type || null })), ...(extra || {}) }, quiet)
      .then((r) => r.data.jobs),
  report: (id, body) => api.put("uploads/" + id, body, quiet).then((r) => r.data),
  progress: (id, bytesDone) => api.put("uploads/" + id + "/progress", { bytes_done: bytesDone }, quiet).then((r) => r.data),
  retry: (id) => api.post("uploads/" + id + "/retry", {}, quiet).then((r) => r.data),
  cancel: (id) => api.post("uploads/" + id + "/cancel", {}, quiet).then((r) => r.data),
  pushNow: (id) => api.post("uploads/" + id + "/push-now", {}, { ...quiet, timeout: 600000 }).then((r) => r.data),
};

// A failure that could not be reported because the connection is gone is reported when it comes back
const pendingReports = [];
export const reportLater = (id, body) =>
  Uploads.report(id, body).catch((e) => {
    if (!e || !e.response) pendingReports.push([id, body]);
  });
if (typeof window !== "undefined") {
  window.addEventListener("online", () => {
    while (pendingReports.length) {
      const [id, body] = pendingReports.shift();
      Uploads.report(id, body).catch(() => {});
    }
  });
}

export const apiMessage = (e, fallback) =>
  (e && e.response && e.response.data && (e.response.data.message || e.response.data.error)) || fallback;

/** A request that never got an answer (no connection, server down, CORS): not the same as the server saying no. */
export const isNetworkError = (e) => !!e && !e.response;

/**
 * State shared by the upload boxes: what this server offers, what is chosen, whether the browser is online.
 * (A plain observable so the Drive box and the direct box show the same selectors without passing props around.)
 */
export const dest = Vue.observable({
  loaded: false,
  loading: false,
  error: "",
  clinic: false,
  saveTo: null, // the destination used first: the first chosen one that can be reached now
  saveMany: [], // everything the person ticked (a file goes to each; one that is offline waits and goes by itself later)
  manual: false, // true once the person changed the ticks: the automatic choice then stays out of the way
  driveOk: null, // set by the Google Drive box: false when Google cannot be reached from this browser
  copyTo: "none",
  copyTouched: false, // true once the person picked the cloud copy by hand
  saveOptions: [],
  copyOptions: [],
  cloudChecked: true,
  cloudReachable: true, // clinic only: from the last sync
  online: typeof navigator === "undefined" ? true : navigator.onLine,
});

/** Can a file be sent to this destination right now? (what the person sees next to each choice, and what the automatic choice uses) */
export const availability = (v) => {
  const o = dest.saveOptions.find((x) => x.value === v);
  if (!o) return { ok: false, text: "Not set up" };
  if (v === "clinic") return { ok: true, text: "On this PC" };
  if (!dest.online) return { ok: false, text: "Offline" };
  if (v === "gdrive" && dest.driveOk === false) return { ok: false, text: "Google Drive not reachable" };
  if (o.reachable === false) return { ok: false, text: "Not reachable" };
  return { ok: true, text: "Connected" };
};

/** Used first: the first ticked destination that can be reached now (so something is always sent straight away). */
export const syncPrimary = () => {
  const ok = dest.saveMany.find((v) => availability(v).ok);
  dest.saveTo = ok || dest.saveMany[0] || null;
};

/**
 * The automatic choice: Google Drive; if that cannot be reached, the on-premises file server when it is configured and
 * connected; if not, the hosting server (on a branch PC this is the clinic file server, which is always there).
 */
export const applyDefaults = () => {
  if (dest.manual || !dest.loaded) return;
  const order = ["gdrive", "onprem", dest.clinic ? "clinic" : "server"];
  const pick = order.find((v) => availability(v).ok) || order[order.length - 1];
  dest.saveMany = dest.saveOptions.some((o) => o.value === pick) ? [pick] : dest.saveOptions.slice(0, 1).map((o) => o.value);
  syncPrimary();
};

let listening = false;
const setOnline = () => {
  const was = dest.online;
  dest.online = navigator.onLine;
  if (dest.online && !was) dest.driveOk = null; // the connection is back: give Google another chance
  if (dest.loaded) {
    applyDefaults();
    syncPrimary();
    if (dest.online && !was) loadDestinations(true); // the file server may be reachable again too
  }
};

export function loadDestinations(force = false) {
  if (!listening) {
    listening = true;
    window.addEventListener("online", setOnline);
    window.addEventListener("offline", setOnline);
  }
  if (dest.loading || (dest.loaded && !force)) return Promise.resolve();
  dest.loading = true;
  return Uploads.destinations()
    .then((d) => {
      dest.clinic = !!d.clinic;
      dest.saveOptions = d.save_to || [];
      dest.copyOptions = d.copy_to || [];
      dest.cloudChecked = d.cloud_checked !== false;
      const have = (v) => dest.saveOptions.some((o) => o.value === v);
      dest.saveMany = dest.saveMany.filter(have);
      dest.loaded = true;
      if (!dest.saveMany.length) {
        dest.manual = false;
        applyDefaults();
        if (!dest.saveMany.length && d.default_save_to) dest.saveMany = [d.default_save_to];
      }
      syncPrimary();
      if (!dest.copyTouched) dest.copyTo = d.default_copy_to || "none";
      dest.error = "";
    })
    .catch((e) => {
      dest.error = isNetworkError(e) ? "offline" : apiMessage(e, "Could not read the upload destinations.");
    })
    .then(() => {
      if (!dest.clinic) return null;
      return api
        .get("sync/status", quiet)
        .then((r) => {
          dest.cloudReachable = r.data.cloud_reachable !== false;
        })
        .catch(() => {});
    })
    .then(() => {
      dest.loading = false;
    });
}

/** The storage name the upload API wants for the chosen "Save to" value (the clinic file server is the clinic's 'server' folder). */
export const apiStorage = (saveTo) => (saveTo === "clinic" ? "server" : saveTo);

/**
 * One PUT with live progress. `holder.xhr` lets the caller abort it. A lost connection is flagged `network`,
 * an abort is flagged `canceled` (so the page can tell them apart from the server saying no).
 */
export const putFile = (url, body, type, onProgress, holder, label) =>
  new Promise((resolve, reject) => {
    const xhr = new XMLHttpRequest();
    if (holder) holder.xhr = xhr;
    xhr.open("PUT", url);
    xhr.setRequestHeader("Content-Type", type);
    xhr.upload.onprogress = (ev) => ev.lengthComputable && onProgress(ev.loaded);
    xhr.onload = () => {
      if (xhr.status >= 200 && xhr.status < 300) return resolve();
      // the status and the body let the caller tell "try again later" (5xx) from "the server holds a different amount" (409)
      reject(Object.assign(new Error("Upload rejected (" + xhr.status + ")"), { status: xhr.status, body: xhr.responseText || "" }));
    };
    const lost = () => {
      const err = new Error("Lost the connection to " + (label || "the server") + ". Check the network, then press Retry.");
      err.network = true;
      reject(err);
    };
    xhr.onerror = lost;
    xhr.ontimeout = lost;
    xhr.onabort = () => reject(Object.assign(new Error("Canceled"), { canceled: true }));
    xhr.send(body);
  });

/** target: {url, chunked, content_type} from the presign call. The hosting and clinic servers take the file in 5 MB pieces. */
export const sendFile = async (target, file, type, onProgress, holder, label) => {
  if (!target.chunked) return putFile(target.url, file, type, onProgress, holder, label);
  const step = 5 * 1024 * 1024;
  let offset = 0;
  do {
    const piece = file.slice(offset, offset + step);
    const url = target.url + "&offset=" + offset + "&total=" + file.size;
    await putFile(url, piece, "application/octet-stream", (loaded) => onProgress(offset + loaded), holder, label);
    offset += piece.size;
  } while (offset < file.size);
  return null;
};
