// Keys are stored by the backend (POST /api/dispatch-request) and read by the web dashboard.
// They MUST stay identical to resources/js/components/requests/newrequest/config.js.
export const PURPOSES = [
  { key: 'Impaction', label: 'Impaction' }, { key: 'threeDPrint', label: '3D Print' }, { key: 'EndoTTT', label: 'Endo-TTT' },
  { key: 'GuidedSurgery', label: 'Guided Surgery' }, { key: 'Implant', label: 'Implant' }, { key: 'Lesion', label: 'Lesion' },
  { key: 'Orthodontics', label: 'Orthodontics' }, { key: 'PhotoDSD', label: 'Photo DSD' }, { key: 'TMJ', label: 'TMJ' },
];
export const TWO_D = [
  { key: 'DigitalPanotama', label: 'Digital Panoramic' }, { key: 'DigitalLateralCephalomerty', label: 'Digital Lateral Cephalometry' },
  { key: 'DigitalPACephalomerty', label: 'Digital P.A Cephalometry' }, { key: 'CephalomertyAnalysis', label: 'Cephalometry Analysis' },
  { key: 'WateView', label: "Water's View (Sinus View)" }, { key: 'HandRest', label: 'Hand-Wrist' },
];
export const TMJ_VIEWS = [
  { value: 'right', label: 'Right', keys: ['TMJright'] }, { value: 'left', label: 'Left', keys: ['TMJleft'] },
  { value: 'both', label: 'Both', keys: ['TMJright', 'TMJleft', 'TMJboth'] },
];
export const PHOTOGRAPHY = [
  { key: 'DigitalSmileDesign', label: 'Digital Smile Design (DSD)' }, { key: 'CastModelScan', label: 'Cast Model Scan' },
  { key: 'UpperArch', label: 'Upper Arch' }, { key: 'DSDPhotography', label: 'DSD Photography' },
  { key: 'LowerArch', label: 'Lower Arch' }, { key: 'TreatmentSimulation', label: 'Treatment Simulation' },
];
export const PRINTING = [
  { key: 'SurgicalGuid', label: 'Surgical Guide' }, { key: 'DSDModel', label: 'DSD Model' }, { key: 'BoneModel', label: 'Bone Model' },
];
export const DELIVERY = [
  { key: 'cdOnly', label: 'CD Only' }, { key: 'cdPlusFilm', label: 'CD & Film' }, { key: 'report', label: 'Report' },
];
export const QUADRANTS = [
  { code: 'UR', label: 'Upper Right', order: [8, 7, 6, 5, 4, 3, 2, 1] }, { code: 'UL', label: 'Upper Left', order: [1, 2, 3, 4, 5, 6, 7, 8] },
  { code: 'LR', label: 'Lower Right', order: [8, 7, 6, 5, 4, 3, 2, 1] }, { code: 'LL', label: 'Lower Left', order: [1, 2, 3, 4, 5, 6, 7, 8] },
];
export const toothKey = (code, n) => `GammaTeeth${code}${n}`;
const flags = (list) => list.reduce((a, i) => ({ ...a, [i.key]: false }), {});

export const defaultState = () => {
  const threeD = {};
  ['LR', 'LL', 'UR', 'UL'].forEach((c) => { for (let n = 1; n <= 8; n++) threeD[toothKey(c, n)] = false; });
  return {
    patient: null, doctor: null, purposes: flags(PURPOSES), otherEnabled: false, otherPurpose: '', notes: '',
    twoD: { ...flags(TWO_D), TMJboth: false, TMJleft: false, TMJright: false },
    threeD, photography: flags(PHOTOGRAPHY), printing: flags(PRINTING), delivery: flags(DELIVERY),
  };
};

const countTrue = (o) => Object.keys(o).filter((k) => o[k]).length;
export const totalSelected = (s) =>
  countTrue(s.purposes) + (s.otherEnabled && s.otherPurpose.trim() ? 1 : 0) + countTrue(s.twoD) + countTrue(s.threeD) + countTrue(s.photography) + countTrue(s.printing);

/** Same object the web form POSTs (flattened to multipart by toFormData). */
export const buildPayload = (s, doctorOverride) => ({
  patient: s.patient ? { id: s.patient.id, name: s.patient.name } : null,
  doctor: doctorOverride || (s.doctor ? { id: s.doctor.id, name: s.doctor.name } : null),
  threeDImaging: { ...s.threeD }, twoDImaging: { ...s.twoD }, requiredPhoto: { ...s.delivery },
  ThreeDPrinting: { ...s.printing }, Photography: { ...s.photography }, purposesFinal: { ...s.purposes },
  getOtherPurpose: s.otherEnabled ? (s.otherPurpose || '').trim() : '',
  notes: (s.notes || '').trim(),
});

// Keep in step with ScanRequests::PAYMENT_METHODS (server) and resources/js/utils/paymentMethods.js (web).
export const PAYMENT_METHODS = [
  { value: 'cash', label: 'Cash' }, { value: 'card', label: 'Card' }, { value: 'bank_transfer', label: 'Bank transfer' },
  { value: 'mobile_wallet', label: 'Mobile wallet' }, { value: 'insurance', label: 'Insurance' },
  { value: 'credit', label: 'On account (credit)' }, { value: 'other', label: 'Other' },
];
