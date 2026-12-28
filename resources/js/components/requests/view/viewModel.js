import { dentalChartSvg } from "../dentalChart";
/**
 * Helpers for the redesigned (read-only) request view.
 * Labels and option lists come from the new-request form config so the form
 * and the view always agree.
 */
import {
  PURPOSES,
  TWO_D,
  TMJ_VIEWS,
  PHOTOGRAPHY,
  PRINTING,
  DELIVERY,
  QUADRANTS,
  toothKey,
  tmjValue,
  buildSummary,
} from "../newrequest/config";
import { patientName, patientOtherName, requestLabel } from "@/utils/people";

export { PURPOSES, TWO_D, TMJ_VIEWS, PHOTOGRAPHY, PRINTING, DELIVERY, QUADRANTS, toothKey };

/** Values arrive as booleans or as "true"/"false" strings (FormData). */
export const isOn = (v) => {
  if (v === true || v === 1) return true;
  if (typeof v === "string") {
    return ["true", "1", "yes", "on"].indexOf(v.trim().toLowerCase()) !== -1;
  }
  return false;
};

const obj = (v) => (v && typeof v === "object" && !Array.isArray(v) ? v : {});

const normFlags = (src, keys) => {
  const s = obj(src);
  const out = {};
  keys.forEach((k) => (out[k] = isOn(s[k])));
  return out;
};

/** Builds the same state shape the form uses from the API item. */
export const buildState = (raw) => {
  const r = raw || {};
  const other = typeof r.getOtherPurpose === "string" ? r.getOtherPurpose.trim() : "";
  const threeDKeys = [];
  QUADRANTS.forEach((q) => {
    for (let n = 1; n <= 8; n++) threeDKeys.push(toothKey(q.code, n));
  });
  return {
    purposes: normFlags(r.purposesFinal, PURPOSES.map((p) => p.key)),
    otherEnabled: !!other,
    otherPurpose: other,
    twoD: normFlags(
      r.twoDImaging,
      TWO_D.map((i) => i.key).concat(["TMJboth", "TMJleft", "TMJright"])
    ),
    threeD: normFlags(r.threeDImaging, threeDKeys),
    photography: normFlags(r.Photography, PHOTOGRAPHY.map((i) => i.key)),
    printing: normFlags(r.ThreeDPrinting, PRINTING.map((i) => i.key)),
    delivery: normFlags(r.requiredPhoto, DELIVERY.map((i) => i.key)),
  };
};

export { tmjValue, buildSummary };

export const STATUS_META = {
  1: { label: "Dispatched", color: "#1e88e5", icon: "mdi-send" },
  2: { label: "Accepted", color: "#00897b", icon: "mdi-check-circle-outline" },
  3: { label: "Processing", color: "#fb8c00", icon: "mdi-progress-clock" },
  4: { label: "Done", color: "#43a047", icon: "mdi-check-all" },
  5: { label: "Delivered", color: "#1b5e20", icon: "mdi-truck-delivery" },
  9: { label: "Rejected", color: "#e53935", icon: "mdi-close-circle-outline" },
  10: { label: "Canceled", color: "#9e9e9e", icon: "mdi-cancel" },
};

export const statusMeta = (id) =>
  STATUS_META[id] || { label: "Unknown", color: "#607d8b", icon: "mdi-help-circle-outline" };

/** The normal flow shown by the stepper. */
export const FLOW = [1, 2, 3, 4, 5];

/** Value sent to PUT /accept-request/{id} for each status id. */
export const STATUS_ACTION = {
  1: "Dispatched",
  2: "Accepted",
  3: "On-Process",
  4: "Done",
  5: "Delivered",
  9: "Rejected",
  10: "Canceled",
};

export const parseDate = (v) => {
  if (!v) return null;
  const d = new Date(String(v).indexOf(" ") > 0 && String(v).indexOf("T") < 0 ? String(v).replace(" ", "T") : v);
  return isNaN(d.getTime()) ? null : d;
};

const pad = (n) => String(n).padStart(2, "0");

export const formatDateTime = (v) => {
  const d = parseDate(v);
  if (!d) return "";
  return (
    d.getFullYear() + "-" + pad(d.getMonth() + 1) + "-" + pad(d.getDate()) +
    " " + pad(d.getHours()) + ":" + pad(d.getMinutes())
  );
};

export const relativeTime = (v) => {
  const d = parseDate(v);
  if (!d) return "";
  const sec = Math.round((Date.now() - d.getTime()) / 1000);
  if (sec < 45) return "just now";
  const min = Math.round(sec / 60);
  if (min < 60) return min + " min ago";
  const hr = Math.round(min / 60);
  if (hr < 24) return hr + (hr === 1 ? " hour ago" : " hours ago");
  const day = Math.round(hr / 24);
  if (day < 30) return day + (day === 1 ? " day ago" : " days ago");
  const mon = Math.round(day / 30);
  if (mon < 12) return mon + (mon === 1 ? " month ago" : " months ago");
  const yr = Math.round(day / 365);
  return yr + (yr === 1 ? " year ago" : " years ago");
};

export const fileIcon = (ext) => {
  const e = String(ext || "").toLowerCase();
  if (["jpg", "jpeg", "png", "gif", "bmp", "webp", "tif", "tiff"].indexOf(e) !== -1)
    return { icon: "mdi-file-image-outline", color: "#8e24aa" };
  if (e === "pdf") return { icon: "mdi-file-pdf-box", color: "#e53935" };
  if (["zip", "rar", "7z", "gz"].indexOf(e) !== -1)
    return { icon: "mdi-folder-zip-outline", color: "#fb8c00" };
  if (["dcm", "dicom", "stl", "obj", "ply"].indexOf(e) !== -1)
    return { icon: "mdi-cube-outline", color: "#00897b" };
  if (["mp4", "mov", "avi", "mkv"].indexOf(e) !== -1)
    return { icon: "mdi-file-video-outline", color: "#1e88e5" };
  if (["doc", "docx"].indexOf(e) !== -1) return { icon: "mdi-file-word-outline", color: "#1565c0" };
  if (["xls", "xlsx", "csv"].indexOf(e) !== -1) return { icon: "mdi-file-excel-outline", color: "#2e7d32" };
  return { icon: "mdi-file-outline", color: "#607d8b" };
};

export const hasAnyRole = (roles, list) =>
  (roles || []).some((r) => list.indexOf(r) !== -1);

/** Extracts a friendly message from an axios error. */
export const apiError = (err) => {
  const res = err && err.response;
  if (res && res.data && res.data.message) return String(res.data.message);
  if (res && res.status === 403) return "You are not allowed to do this.";
  if (res && res.status === 404) return "Request not found.";
  if (res && res.status === 401) return "Your session has expired. Please sign in again.";
  if (err && err.message) return String(err.message);
  return "Something went wrong. Please try again.";
};

const esc = (s) =>
  String(s == null ? "" : s)
    .replace(/&/g, "&amp;")
    .replace(/</g, "&lt;")
    .replace(/>/g, "&gt;")
    .replace(/"/g, "&quot;");

/** Self-contained HTML of the printed sheet (opened in its own window). */
export const buildPrintHtml = (req, state, extra) => {
  const meta = statusMeta(req.status && req.status.id);
  const groups = buildSummary(state).filter((g) => g.items.length);
  const patient = req.patient_details || {};
  const doctor = req.doctor_details || {};
  const name = patientName(req.patient_details || req.patient);
  const notes = (req.notes || []).length
    ? "<h3>Notes</h3>" + req.notes.map((n) => '<p dir="auto" style="white-space:pre-wrap;margin:4px 0">' + esc(n.body) + "</p>").join("")
    : "";
  const rows = (pairs) =>
    pairs
      .filter((p) => p[1])
      .map((p) => "<tr><th>" + esc(p[0]) + "</th><td>" + esc(p[1]) + "</td></tr>")
      .join("");
  const groupsHtml = groups.length
    ? groups
        .map(
          (g) =>
            "<h3>" + esc(g.title) + "</h3>" +
            (g.id === "threeD" ? '<div class="chart">' + dentalChartSvg(state.threeD) + "</div>" : "") +
            "<p>" + g.items.map((i) => '<span class="chip">' + esc(i.label) + "</span>").join(" ") + "</p>"
        )
        .join("")
    : "<p>No services selected.</p>";
  const results = (req.results || []).length
    ? "<h3>Results</h3><ul>" +
      req.results.map((f) => "<li>" + esc(f.file_name) + (f.category ? " (" + esc(f.category) + ")" : "") + "</li>").join("") +
      "</ul>"
    : "";
  const history = (req.history || []).length
    ? "<h3>Status history</h3><table>" +
      req.history
        .map((h) => "<tr><td>" + esc(statusMeta(h.id).label) + "</td><td>" + esc(formatDateTime(h.at)) + "</td><td>" + esc(h.by || "") + "</td></tr>")
        .join("") +
      "</table>"
    : "";
  return (
    '<!doctype html><html><head><meta charset="utf-8"><title>' + esc(requestLabel(req.rqNum, name)) + "</title><style>" +
    "body{font-family:Arial,Helvetica,sans-serif;color:#1b1b1b;margin:24px;font-size:13px}" +
    "h1{font-size:22px;margin:0 0 4px;color:#138012}h2{font-size:14px;margin:0 0 14px;color:#555;font-weight:normal}" +
    "h3{font-size:13px;margin:16px 0 6px;color:#138012;border-bottom:1px solid #c8e6c9;padding-bottom:3px}" +
    "table{border-collapse:collapse;width:100%}th{text-align:left;width:150px;color:#555;font-weight:normal;padding:3px 8px 3px 0;vertical-align:top}" +
    "td{padding:3px 8px 3px 0}.chip{display:inline-block;border:1px solid #81c784;background:#e8f5e9;border-radius:12px;padding:2px 9px;margin:2px 2px 2px 0}" +
    ".status{display:inline-block;color:#fff;border-radius:12px;padding:2px 10px;font-size:12px;background:" + meta.color + "}" +
    ".chart{max-width:640px;margin:6px 0 4px;page-break-inside:avoid;break-inside:avoid}" +
    "ul{margin:4px 0;padding-left:18px}.foot{margin-top:24px;color:#888;font-size:11px}" +
    "</style></head><body>" +
    "<h1>Gamma Dental Scan - " + esc(requestLabel(req.rqNum, name)) + "</h1>" +
    '<h2><span class="status">' + esc(meta.label) + "</span> &nbsp; Created " + esc(formatDateTime(req.created_at)) + "</h2>" +
    "<h3>Patient and doctor</h3><table>" +
    rows([
      ["Patient", [name, patientOtherName(patient)].filter(Boolean).join(" / ")],
      ["Patient ID", patient.code],
      ["Phone", patient.phone],
      ["Email", patient.email],
      ["Referring doctor", doctor.name || (req.doctor && req.doctor.name)],
      ["Doctor ID", doctor.code],
    ]) +
    "</table>" + notes + groupsHtml + results + history +
    '<div class="foot">Printed ' + esc(formatDateTime(new Date())) + (extra ? " - " + esc(extra) : "") + "</div>" +
    "</body></html>"
  );
};
