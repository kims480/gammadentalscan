// Printed A4 documents in the clinic's tax-invoice layout: the patient invoice and the insurance claim.
const esc = v => String(v === null || v === undefined ? "" : v).replace(/[&<>"]/g, c => ({ "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;" }[c]));
const n = v => Number(v || 0).toFixed(3);
const dmy = v => (v ? String(v).slice(0, 10).split("-").reverse().join("/") : "");

const CSS = `
@page{size:A4;margin:10mm}
*{box-sizing:border-box;margin:0;padding:0}
body{font:11px/1.45 Arial,"Segoe UI",sans-serif;color:#222;position:relative}
.mark{position:fixed;top:36%;left:20%;width:60%;opacity:.05;z-index:-1}
.top{display:grid;grid-template-columns:1fr auto 1fr;gap:10px;align-items:start}
.top h1{font-size:17px;font-weight:400;color:#1e6b3f;white-space:nowrap}
.top .ar{text-align:right;direction:rtl}
.top img{height:62px;align-self:center}
.title{display:flex;justify-content:center;gap:48px;font-weight:700;font-size:13px;margin:8px 0 4px}
.token{font-weight:700}
.box{display:grid;grid-template-columns:1.35fr 1fr;border:1px solid #444;border-radius:8px;overflow:hidden}
.box>div{padding:6px 10px}
.box>div+div{border-left:1px solid #444}
.f{display:grid;grid-template-columns:142px 8px 1fr;column-gap:3px}
.f b{font-weight:700}
.pair{display:grid;grid-template-columns:1fr 1fr;column-gap:10px}
.pair .f:last-child{grid-template-columns:78px 8px 1fr}
table{width:100%;border-collapse:collapse;margin-top:8px}
th{border:1px solid #444;padding:3px 5px;font-size:10.5px;text-align:center}
td{padding:3px 5px;vertical-align:top}
tbody tr:last-child td{border-bottom:1px solid #444}
.r{text-align:right;white-space:nowrap}
.c{text-align:center}
.totals{display:grid;grid-template-columns:repeat(4,1fr);gap:2px 18px;border:1px solid #444;border-top:0;padding:6px 8px;font-weight:700}
.totals div{display:flex;justify-content:space-between;gap:6px}
.totals span:last-child{font-weight:700}
.foot{display:flex;justify-content:space-between;margin-top:28px;font-size:10.5px}
.sign{border-top:1px solid #444;padding-top:3px;min-width:170px;text-align:center}
`;

const field = (label, value, bold) => `<div class="f">${bold ? `<b>${label}</b>` : `<span>${label}</span>`}<span>:</span><span>${bold ? `<b>${esc(value)}</b>` : esc(value)}</span></div>`;

function header(p, logo) {
    const lines = rows => rows.filter(Boolean).map(x => `<div>${esc(x)}</div>`).join("");
    // phone and registration numbers stay left-to-right inside the Arabic block
    const arabic = rows => lines(rows).replace(/\+?\d[\d +-]*\d/g, "<bdi dir=\"ltr\">$&</bdi>");
    return `<img class="mark" src="${logo}" alt="">
<div class="top">
  <div><h1>${esc(p.name_en)}</h1>${lines([
      p.address_en,
      (p.phone ? "T: " + p.phone : "") + (p.whatsapp ? "  W: " + p.whatsapp : ""),
      (p.cr_no ? "C R No " + p.cr_no : "") + (p.tax_card_no ? "  Tax Card No " + p.tax_card_no : ""),
      p.vatin ? "VATIN " + p.vatin : ""
  ])}</div>
  <img src="${logo}" alt="">
  <div class="ar"><h1>${esc(p.name_ar)}</h1>${arabic([
      p.address_ar,
      (p.phone ? "هاتف: " + p.phone : "") + (p.whatsapp ? "  واتساب: " + p.whatsapp : ""),
      (p.cr_no ? "س ت " + p.cr_no : "") + (p.tax_card_no ? "  رقم البطاقة الضريبية " + p.tax_card_no : "")
  ])}</div>
</div>`;
}

function open(title, body) {
    const win = window.open("", "_blank", "width=900,height=1000");
    if (!win) return false;
    win.document.write(`<!doctype html><meta charset="utf-8"><title>${esc(title)}</title><style>${CSS}</style>${body}`);
    win.document.close();
    win.focus();
    // wait for the logo before the print dialog
    const print = () => setTimeout(() => win.print(), 200);
    const img = win.document.querySelector(".top img");
    if (img && !img.complete) img.onload = img.onerror = print;
    else print();
    return true;
}

const logoUrl = () => window.location.origin + "/images/Gamma_Logo_full.svg";

export function printInvoice(bill) {
    const f = bill.figures;
    const t = bill.terms;
    const person = bill.person;
    const company = bill.company;
    const insured = bill.mode === "insurance";

    const rows = f.lines
        .map((l, i) => `<tr><td class="c">${i + 1}</td><td>${esc(l.code)}</td><td>${esc(l.label)}${(l.includes || []).length ? `<br><small>${esc(l.includes.join(" + "))}</small>` : ""}</td><td class="c">${l.qty}</td>
<td class="r">${n(l.rate)}</td><td class="r">${n(l.discount)}</td><td class="r">${n(l.taxable)}</td><td class="c">${Number(l.vat)}</td>
<td class="c">${esc(bill.profile.vat_code)}</td><td class="r">${n(l.tax)}</td><td class="r">${n(l.amount)}</td></tr>`)
        .join("");

    const lastPaid = bill.payments.filter(p => !p.voided).map(p => String(p.paid_on).slice(0, 10)).sort().pop();
    const total = (label, value) => `<div><span>${label}</span><span>${n(value)}</span></div>`;

    return open("Invoice " + bill.invoice_no, `${header(bill.profile, logoUrl())}
${person.token ? `<div class="token">[Room]Token&nbsp;&nbsp;${esc(person.token)}</div>` : ""}
<div class="title"><span>TAX INVOICE</span><span>${insured ? "CREDIT INVOICE" : "CASH INVOICE"}</span></div>
<div class="box">
  <div>
    <div class="pair">${field("Invoice No.", bill.invoice_no, true)}${field("File No", person.file_no, true)}</div>
    ${field("Invoice And Supply Date", dmy(bill.date), true)}
    ${field("Name", bill.patient, true)}
    ${field("Address", person.address)}
    <div class="pair">${field("Age", person.age === null ? "" : person.age + " Y")}${field("Nationality", t.nationality)}</div>
    <div class="pair">${field("Gender", person.gender)}${field("ID Card No", t.id_card)}</div>
    ${field("Phone", bill.phone)}
    ${field("Request No.", bill.rq_num)}
  </div>
  <div>
    ${field("Doctor", bill.doctor, true)}
    ${field("Company", company ? company.name : "")}
    <div class="pair">${field("Class", insured ? t.class_name : "")}${field("VATIN", company ? company.vatin : "")}</div>
    <div class="pair">${field("Policy No.", insured ? t.policy_no : "")}${field("Certificate #", insured ? t.certificate_no : "")}</div>
    ${field("Emp. No.", insured ? t.employee_no : "")}
    ${field("Approval No.", insured ? t.approval_no : "")}
    ${field("Customer Address", company ? company.address : "")}
    ${field("Cus. Tel.", company ? company.phone : "")}
    ${field("Payment Terms", insured && company ? company.credit_days + " days" : "Cash")}
  </div>
</div>
<table>
<thead><tr><th>SlNo</th><th>Code</th><th>Description</th><th>Qty</th><th>Rate</th><th>Disc.</th><th>Taxable</th><th>VAT %</th><th>Vat<br>Code</th><th>Tax</th><th>Amount</th></tr></thead>
<tbody>${rows}</tbody>
</table>
<div class="totals">
  ${total("Deductible Amount", insured ? f.patient_taxable : 0)}${total("Company Credit", f.company_taxable)}${total("Taxable Amount", f.taxable)}${total("Discount", f.discount)}
  ${total("Tax on Deductible", insured ? f.patient_tax : 0)}${total("Tax on Credit", f.company_tax)}${total("Tax Amount", f.tax)}${total("Adv. Paid", bill.paid)}
  ${total("Net Deductible Amount", insured ? f.patient_total : 0)}${total("Net Credit Amount", f.company_total)}${total("Net Amount", f.total)}${total("Net (Inc.Tax)", f.total)}
  <div></div><div></div><div></div>${total("Balance Due", bill.balance)}
</div>
<div class="foot"><span>${lastPaid ? "Advance Payment Date : " + dmy(lastPaid) + "<br>" : ""}E.&amp;O.E.</span><span class="sign">Cashier</span><span class="sign">Patient signature</span></div>`);
}

export function printClaim(data) {
    const c = data.claim;
    const sum = key => data.items.reduce((s, i) => s + Number(i[key] || 0), 0);
    const rows = data.items
        .map((i, k) => `<tr><td class="c">${k + 1}</td><td>${esc(i.invoice_no)}</td><td class="c">${dmy(i.date)}</td><td>${esc(i.patient)}</td>
<td>${esc(i.policy_no)}</td><td>${esc(i.certificate_no)}</td><td>${esc(i.approval_no)}</td>
<td class="r">${n(i.gross)}</td><td class="r">${n(i.discount)}</td><td class="r">${n(i.patient_share)}</td><td class="r">${n(i.amount)}</td></tr>`)
        .join("");

    return open("Claim " + c.claim_no, `${header(data.profile, logoUrl())}
<div class="title"><span>INSURANCE CLAIM</span><span>${esc(c.claim_no)}</span></div>
<div class="box">
  <div>${field("To", data.company.name, true)}${field("Address", data.company.address)}${field("Phone", data.company.phone)}${field("VATIN", data.company.vatin)}</div>
  <div>${field("Claim date", dmy(c.submitted_on || c.created), true)}${field("Invoices", data.items.length)}${field("Currency", data.currency)}${field("Payment Terms", data.company.credit_days + " days")}</div>
</div>
<table>
<thead><tr><th>SlNo</th><th>Invoice</th><th>Date</th><th>Patient</th><th>Policy No.</th><th>Certificate</th><th>Approval</th><th>Gross</th><th>Disc.</th><th>Patient share</th><th>Claimed</th></tr></thead>
<tbody>${rows}</tbody>
</table>
<div class="totals">
  <div><span>Gross</span><span>${n(sum("gross"))}</span></div><div><span>Discount</span><span>${n(sum("discount"))}</span></div>
  <div><span>Patient share</span><span>${n(sum("patient_share"))}</span></div><div><span>Claimed Amount</span><span>${n(c.total)}</span></div>
</div>
<div class="foot"><span>E.&amp;O.E.</span><span class="sign">Authorised signature and stamp</span></div>`);
}
