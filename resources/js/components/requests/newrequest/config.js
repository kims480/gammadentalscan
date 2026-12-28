/**
 * Shared definitions for the redesigned "New scan request" form.
 *
 * IMPORTANT: the `key` values below are the keys that are stored by the
 * backend (POST /api/dispatch-request) and read by the request view / print
 * pages. Never rename them - only the on-screen `label` may change.
 */
import { patientName, patientOtherName } from "@/utils/people";
import Impaction from "../purpose/Impaction.vue";
import ThreeDPrintIcon from "../purpose/3DPrint.vue";
import EndoTTT from "../purpose/EndoTTT.vue";
import GuidedSurgery from "../purpose/GuidedSurgery.vue";
import Implant from "../purpose/Implant.vue";
import Lesion from "../purpose/Lesion.vue";
import Orthodontics from "../purpose/Orthodontics.vue";
import PhotoDSD from "../purpose/PhotoDSD.vue";
import TMJ from "../purpose/TMJ.vue";

export const PURPOSE_ICONS = {
  Impaction,
  ThreeDPrintIcon,
  EndoTTT,
  GuidedSurgery,
  Implant,
  Lesion,
  Orthodontics,
  PhotoDSD,
  TMJ,
};

export const PURPOSES = [
  { key: "Impaction", label: "Impaction", icon: "Impaction" },
  { key: "threeDPrint", label: "3D Print", icon: "ThreeDPrintIcon" },
  { key: "EndoTTT", label: "Endo-TTT", icon: "EndoTTT" },
  { key: "GuidedSurgery", label: "Guided Surgery", icon: "GuidedSurgery" },
  { key: "Implant", label: "Implant", icon: "Implant" },
  { key: "Lesion", label: "Lesion", icon: "Lesion" },
  { key: "Orthodontics", label: "Orthodontics", icon: "Orthodontics" },
  { key: "PhotoDSD", label: "Photo DSD", icon: "PhotoDSD" },
  { key: "TMJ", label: "TMJ", icon: "TMJ" },
];

// 2D radiographs (TMJ views are handled separately: TMJright/TMJleft/TMJboth)
export const TWO_D = [
  { key: "DigitalPanotama", label: "Digital Panoramic" },
  { key: "DigitalLateralCephalomerty", label: "Digital Lateral Cephalometry" },
  { key: "DigitalPACephalomerty", label: "Digital P.A Cephalometry" },
  { key: "CephalomertyAnalysis", label: "Cephalometry Analysis" },
  { key: "WateView", label: "Water's View (Sinus View)" },
  { key: "HandRest", label: "Hand-Wrist" },
];

export const TMJ_VIEWS = [
  { value: "right", label: "Right", keys: ["TMJright"] },
  { value: "left", label: "Left", keys: ["TMJleft"] },
  { value: "both", label: "Both", keys: ["TMJright", "TMJleft", "TMJboth"] },
];

export const PHOTOGRAPHY = [
  { key: "DigitalSmileDesign", label: "Digital Smile Design (DSD)" },
  { key: "CastModelScan", label: "Cast Model Scan" },
  { key: "UpperArch", label: "Upper Arch" },
  { key: "DSDPhotography", label: "DSD Photography" },
  { key: "LowerArch", label: "Lower Arch" },
  { key: "TreatmentSimulation", label: "Treatment Simulation" },
];

export const PRINTING = [
  { key: "SurgicalGuid", label: "Surgical Guide" },
  { key: "DSDModel", label: "DSD Model" },
  { key: "BoneModel", label: "Bone Model" },
];

// stored in `requiredPhoto`
export const DELIVERY = [
  { key: "cdOnly", label: "CD Only" },
  { key: "cdPlusFilm", label: "CD & Film" },
  { key: "report", label: "Report" },
];

// FDI base digit: UR 1x, UL 2x, LL 3x, LR 4x. `order` is the left-to-right
// order on screen (patient's right is on the viewer's left).
export const QUADRANTS = [
  { code: "UR", label: "Upper Right", fdi: 1, order: [8, 7, 6, 5, 4, 3, 2, 1] },
  { code: "UL", label: "Upper Left", fdi: 2, order: [1, 2, 3, 4, 5, 6, 7, 8] },
  { code: "LR", label: "Lower Right", fdi: 4, order: [8, 7, 6, 5, 4, 3, 2, 1] },
  { code: "LL", label: "Lower Left", fdi: 3, order: [1, 2, 3, 4, 5, 6, 7, 8] },
];

export const toothKey = (code, n) => `GammaTeeth${code}${n}`;

const flags = (list) =>
  list.reduce((acc, item) => {
    acc[item.key] = false;
    return acc;
  }, {});

const allTeeth = () => {
  const o = {};
  // same key order as the original form / store
  ["LR", "LL", "UR", "UL"].forEach((code) => {
    for (let n = 1; n <= 8; n++) o[toothKey(code, n)] = false;
  });
  return o;
};

export const defaultState = () => ({
  patient: null,
  doctor: null,
  paymentMethod: null,
  branchId: null,
  notes: "",
  purposes: flags(PURPOSES),
  otherEnabled: false,
  otherPurpose: "",
  twoD: Object.assign(flags(TWO_D), {
    TMJboth: false,
    TMJleft: false,
    TMJright: false,
  }),
  threeD: allTeeth(),
  photography: flags(PHOTOGRAPHY),
  printing: flags(PRINTING),
  delivery: flags(DELIVERY),
});

/** Merge a (possibly old / partial) saved draft into a fresh default state. */
export const mergeState = (saved) => {
  const base = defaultState();
  if (!saved || typeof saved !== "object") return base;
  ["purposes", "twoD", "threeD", "photography", "printing", "delivery"].forEach(
    (g) => {
      Object.keys(base[g]).forEach((k) => {
        if (saved[g] && typeof saved[g][k] === "boolean") base[g][k] = saved[g][k];
      });
    }
  );
  base.patient = saved.patient && saved.patient.id ? saved.patient : null;
  base.doctor = saved.doctor && saved.doctor.id ? saved.doctor : null;
  base.otherEnabled = !!saved.otherEnabled;
  base.otherPurpose =
    typeof saved.otherPurpose === "string" ? saved.otherPurpose : "";
  base.notes = typeof saved.notes === "string" ? saved.notes : "";
  return base;
};

export const tmjValue = (twoD) => {
  if (twoD.TMJboth || (twoD.TMJleft && twoD.TMJright)) return "both";
  if (twoD.TMJright) return "right";
  if (twoD.TMJleft) return "left";
  return null;
};

const countTrue = (obj) => Object.keys(obj).filter((k) => obj[k]).length;

export const counts = (s) => {
  const purposes = countTrue(s.purposes) + (hasOther(s) ? 1 : 0);
  const twoD =
    TWO_D.filter((i) => s.twoD[i.key]).length + (tmjValue(s.twoD) ? 1 : 0);
  const threeD = countTrue(s.threeD);
  const photography = countTrue(s.photography);
  const printing = countTrue(s.printing);
  const delivery = countTrue(s.delivery);
  return {
    purposes,
    twoD,
    threeD,
    photography,
    printing,
    delivery,
    // delivery is a preference, not a scan selection
    total: purposes + twoD + threeD + photography + printing,
  };
};

export const hasOther = (s) =>
  !!(s.otherEnabled && s.otherPurpose && s.otherPurpose.trim());

/**
 * Builds the object that is flattened into FormData and POSTed to
 * /dispatch-request. Same keys / value types as the original form.
 */
export const buildPayload = (s, doctorOverride) => ({
  patient: s.patient ? { id: s.patient.id, name: s.patient.name } : null,
  doctor: doctorOverride
    ? doctorOverride
    : s.doctor
    ? { id: s.doctor.id, name: s.doctor.name }
    : null,
  threeDImaging: Object.assign({}, s.threeD),
  twoDImaging: Object.assign({}, s.twoD),
  requiredPhoto: Object.assign({}, s.delivery),
  ThreeDPrinting: Object.assign({}, s.printing),
  Photography: Object.assign({}, s.photography),
  purposesFinal: Object.assign({}, s.purposes),
  getOtherPurpose: s.otherEnabled ? (s.otherPurpose || "").trim() : "",
  paymentMethod: s.paymentMethod || null,
  branch_id: s.branchId || null,
  notes: (s.notes || "").trim(),
});

export const buildFormData = (formData, data, parentKey) => {
  if (
    data &&
    typeof data === "object" &&
    !(data instanceof Date) &&
    !(data instanceof File)
  ) {
    Object.keys(data).forEach((key) => {
      buildFormData(
        formData,
        data[key],
        parentKey ? `${parentKey}[${key}]` : key
      );
    });
  } else {
    formData.append(parentKey, data == null ? "" : data);
  }
};

/**
 * Summary groups used by the summary card, the confirmation dialog and the
 * print sheet. `step` is the number of the form step that edits the group.
 */
export const buildSummary = (s) => {
  const groups = [];
  const purposeItems = PURPOSES.filter((p) => s.purposes[p.key]).map((p) => ({
    key: p.key,
    label: p.label,
  }));
  if (hasOther(s))
    purposeItems.push({ key: "__other", label: `Other: ${s.otherPurpose.trim()}` });
  groups.push({ id: "purposes", step: 2, title: "Purpose", items: purposeItems });

  const twoItems = TWO_D.filter((i) => s.twoD[i.key]).map((i) => ({
    key: i.key,
    label: i.label,
  }));
  const tmj = tmjValue(s.twoD);
  if (tmj)
    twoItems.push({
      key: "__tmj",
      label:
        "TMJ views: " + TMJ_VIEWS.find((v) => v.value === tmj).label,
    });
  groups.push({ id: "twoD", step: 3, title: "2D Imaging", items: twoItems });

  const teethItems = [];
  QUADRANTS.forEach((q) => {
    const on = q.order
      .slice()
      .sort((a, b) => a - b)
      .filter((n) => s.threeD[toothKey(q.code, n)]);
    if (on.length === 8)
      teethItems.push({ key: "quad:" + q.code, label: `${q.label} (all)` });
    else
      on.forEach((n) =>
        teethItems.push({
          key: toothKey(q.code, n),
          label: `${q.code}${n}`,
        })
      );
  });
  groups.push({ id: "threeD", step: 4, title: "3D Imaging (CBCT)", items: teethItems });

  groups.push({
    id: "photography",
    step: 5,
    title: "Photography",
    items: PHOTOGRAPHY.filter((i) => s.photography[i.key]).map((i) => ({
      key: i.key,
      label: i.label,
    })),
  });
  groups.push({
    id: "printing",
    step: 6,
    title: "3D Printing",
    items: PRINTING.filter((i) => s.printing[i.key]).map((i) => ({
      key: i.key,
      label: i.label,
    })),
  });
  groups.push({
    id: "delivery",
    step: 7,
    title: "Delivery",
    items: DELIVERY.filter((i) => s.delivery[i.key]).map((i) => ({
      key: i.key,
      label: i.label,
    })),
  });
  return groups;
};

/** Removes a summary chip from the state (mutates `s`). */
export const removeSummaryItem = (s, groupId, key) => {
  if (groupId === "purposes") {
    if (key === "__other") {
      s.otherEnabled = false;
      s.otherPurpose = "";
    } else s.purposes[key] = false;
  } else if (groupId === "twoD") {
    if (key === "__tmj") {
      s.twoD.TMJright = false;
      s.twoD.TMJleft = false;
      s.twoD.TMJboth = false;
    } else s.twoD[key] = false;
  } else if (groupId === "threeD") {
    if (key.indexOf("quad:") === 0) {
      for (let n = 1; n <= 8; n++) s.threeD[toothKey(key.slice(5), n)] = false;
    } else s.threeD[key] = false;
  } else if (groupId === "photography") s.photography[key] = false;
  else if (groupId === "printing") s.printing[key] = false;
  else if (groupId === "delivery") s.delivery[key] = false;
};

export const clearGroup = (s, groupId) => {
  const setAll = (o) => Object.keys(o).forEach((k) => (o[k] = false));
  if (groupId === "purposes") {
    setAll(s.purposes);
    s.otherEnabled = false;
    s.otherPurpose = "";
  } else if (groupId === "twoD") setAll(s.twoD);
  else if (groupId === "threeD") setAll(s.threeD);
  else if (groupId === "photography") setAll(s.photography);
  else if (groupId === "printing") setAll(s.printing);
  else if (groupId === "delivery") setAll(s.delivery);
};

/**
 * Names of a picked patient: `main` is the Arabic name (English when there is none), `other` the English one.
 * Drafts saved before the Arabic name came first only hold "English : Arabic".
 */
export const patientNames = (p) => {
  if (!p) return { main: "", other: "" };
  if (p.name_ar === undefined && p.name_en === undefined) {
    const [en, ...ar] = String(p.name || "").split(" : ");
    return { main: ar.join(" : ").trim() || en.trim(), other: ar.join("").trim() ? en.trim() : "" };
  }
  return { main: patientName(p), other: patientOtherName(p) };
};
