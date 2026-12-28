/**
 * Excel import / export for the doctors directory.
 * Files are parsed in the browser (SheetJS), the server only receives clean rows.
 *
 * Columns are detected by header name, English or Arabic, and the user can
 * correct the mapping before importing.
 */

export const FIELDS = [
    { key: "name", label: "Name" },
    { key: "name_ar", label: "Arabic name" },
    { key: "phone", label: "Phone / Mobile" },
    { key: "whatsapp", label: "WhatsApp" },
    { key: "phone2", label: "Second phone" },
    { key: "email", label: "Email" },
    { key: "address", label: "Address" },
    { key: "notes", label: "Notes" },
    { key: "keywords", label: "Keywords" },
    { key: "clinic_name", label: "Clinic name" },
    { key: "clinic_address", label: "Clinic address" },
    { key: "clinic_phone", label: "Clinic phone" }
];

/** Same idea as DoctorSearch::text on the server: compare headers without diacritics/spaces/punctuation. */
export function norm(s) {
    return String(s === undefined || s === null ? "" : s)
        .toLowerCase()
        .replace(/[ً-ٰٟـ]/g, "")
        .replace(/[أإآ]/g, "ا")
        .replace(/ى/g, "ي")
        .replace(/ة/g, "ه")
        .replace(/[^a-z0-9؀-ۿ]/g, "");
}

// header spellings (already readable) per field; normalised once below
const SYNONYMS = {
    name: [
        "name", "doctor", "doctor name", "dr", "dr name", "full name",
        "اسم", "الاسم", "اسم الطبيب", "الطبيب", "دكتور", "الدكتور", "اسم الدكتور"
    ],
    name_ar: [
        "name ar", "arabic name", "name arabic", "اسم عربي", "الاسم عربي",
        "الاسم بالعربي", "الاسم بالعربية", "اسم الطبيب بالعربي"
    ],
    phone: [
        "phone", "mobile", "tel", "telephone", "tele", "mob", "phone number",
        "mobile number", "cell", "contact", "تليفون", "التليفون", "الموبايل",
        "موبايل", "محمول", "المحمول", "هاتف", "الهاتف", "رقم", "رقم التليفون",
        "رقم الموبايل", "رقم الهاتف", "رقم المحمول", "تلفون"
    ],
    whatsapp: ["whatsapp", "whats app", "wa", "واتساب", "واتس اب", "واتس", "الواتس", "رقم الواتس"],
    phone2: [
        "phone2", "phone 2", "mobile2", "mobile 2", "second phone", "other phone",
        "alt phone", "تليفون 2", "تليفون اخر", "موبايل 2", "رقم اخر", "رقم 2"
    ],
    email: ["email", "e mail", "mail", "email address", "ايميل", "الايميل", "البريد", "البريد الالكتروني", "الايميل الالكتروني"],
    address: ["address", "location", "العنوان", "عنوان", "المنطقه", "المنطقة"],
    notes: ["notes", "note", "remarks", "comments", "ملاحظات", "ملاحظه", "ملاحظة", "الملاحظات"],
    keywords: ["keywords", "keyword", "tags", "كلمات", "كلمات مفتاحية", "كلمات بحث", "تخصص", "specialty", "speciality"],
    clinic_name: ["clinic", "clinic name", "العياده", "العيادة", "اسم العياده", "اسم العيادة"],
    clinic_address: ["clinic address", "clinics address", "عنوان العياده", "عنوان العيادة", "عناوين العيادات"],
    clinic_phone: ["clinic phone", "clinic tel", "clinic mobile", "تليفون العياده", "تليفون العيادة", "رقم العياده", "رقم العيادة"]
};
const LOOKUP = {};
Object.keys(SYNONYMS).forEach(field =>
    SYNONYMS[field].forEach(s => {
        LOOKUP[norm(s)] = field;
    })
);

/** header text -> field key, or "" when unknown. */
export function guessField(header) {
    return LOOKUP[norm(header)] || "";
}

async function loadXlsx() {
    const mod = await import(/* webpackChunkName: "xlsx" */ "xlsx");
    return mod.default || mod;
}

/**
 * @param {File} file .xlsx / .xls / .csv
 * @returns {{headers: string[], rows: Array<Object>, sheet: string}} rows keyed by the original header
 */
export async function readFile(file) {
    const XLSX = await loadXlsx();
    const data = await file.arrayBuffer();
    const wb = XLSX.read(data, { type: "array", cellDates: false });
    const sheet = wb.SheetNames[0];
    const raw = XLSX.utils.sheet_to_json(wb.Sheets[sheet], {
        defval: "",
        raw: false // phone numbers come out as text, not 1.01E+9
    });
    const headers = raw.length ? Object.keys(raw[0]) : [];
    return { headers, rows: raw, sheet };
}

/** header -> field map (header text -> field key), each field used by at most one column. */
export function autoMap(headers) {
    const used = {};
    const map = {};
    headers.forEach(h => {
        const f = guessField(h);
        if (f && !used[f]) {
            map[h] = f;
            used[f] = true;
        } else {
            map[h] = "";
        }
    });
    return map;
}

/** Apply a mapping and drop blank rows. */
export function toRows(rows, map) {
    const out = [];
    rows.forEach(r => {
        const row = {};
        Object.keys(map).forEach(h => {
            const f = map[h];
            if (!f) return;
            const v = String(r[h] === undefined || r[h] === null ? "" : r[h]).trim();
            if (v !== "" && !row[f]) row[f] = v;
        });
        if (Object.keys(row).length) out.push(row);
    });
    return out;
}

const EXPORT_COLUMNS = [
    ["Doctor ID", d => d.code],
    ["Name", d => d.name],
    ["Arabic Name", d => d.name_ar],
    ["Phone", d => d.phone],
    ["WhatsApp", d => d.whatsapp],
    ["Phone 2", d => d.phone2],
    ["Email", d => d.email],
    ["Address", d => d.address],
    ["Notes", d => d.notes],
    ["Keywords", d => d.keywords],
    ["Clinic Name", d => (d.clinics[0] ? d.clinics[0].name : "")],
    ["Clinic Address", d => (d.clinics[0] ? d.clinics[0].address : "")],
    ["Clinic Phone", d => (d.clinics[0] ? d.clinics[0].phone : "")],
    [
        "Other Clinics",
        d =>
            d.clinics
                .slice(1)
                .map(c => [c.name, c.address, c.phone].filter(Boolean).join(" - "))
                .join(" | ")
    ],
    ["Requests", d => d.requests_count],
    ["Last Request", d => d.last_request_at || ""],
    ["Status", d => (d.active ? "Active" : "Inactive")]
];

/** Download the given doctors (as listed on screen) as an .xlsx that this page can import again. */
export async function exportDoctors(doctors, filename = "doctors.xlsx") {
    const XLSX = await loadXlsx();
    const rows = doctors.map(d => {
        const o = {};
        const doc = Object.assign({ clinics: [] }, d);
        EXPORT_COLUMNS.forEach(([title, get]) => {
            const v = get(doc);
            o[title] = v === undefined || v === null ? "" : v;
        });
        return o;
    });
    const ws = XLSX.utils.json_to_sheet(rows, { header: EXPORT_COLUMNS.map(c => c[0]) });
    ws["!cols"] = EXPORT_COLUMNS.map(c => ({ wch: Math.max(12, c[0].length + 2) }));
    const wb = XLSX.utils.book_new();
    XLSX.utils.book_append_sheet(wb, ws, "Doctors");
    XLSX.writeFile(wb, filename);
}

/** Empty file with the headers the importer understands. */
export async function downloadTemplate() {
    return exportDoctors(
        [
            {
                name: "Dr. Example Name",
                name_ar: "د. اسم المثال",
                phone: "01012345678",
                whatsapp: "01012345678",
                email: "",
                address: "Nasr City, Cairo",
                notes: "",
                keywords: "orthodontics, implants",
                clinics: [{ name: "Example Clinic", address: "12 Main St", phone: "0223334444" }]
            }
        ],
        "doctors-import-template.xlsx"
    );
}
