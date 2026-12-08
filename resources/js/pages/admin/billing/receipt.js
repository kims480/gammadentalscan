// Printable receipt of one bill, opened in its own window.
const esc = v => String(v === null || v === undefined ? "" : v).replace(/[&<>"]/g, c => ({ "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;" }[c]));

export function printReceipt(bill, money, methodName) {
    const win = window.open("", "_blank", "width=720,height=900");
    if (!win) return false;
    const row = (a, b, cls) => `<tr class="${cls || ""}"><td>${a}</td><td class="n">${b}</td></tr>`;
    const lines = bill.lines.map(l => row(esc(l.label) + (l.qty > 1 ? " × " + l.qty : ""), money(l.amount))).join("");
    const paid = bill.payments
        .filter(p => !p.voided)
        .map(p => row(esc(p.paid_on) + " · " + esc(methodName(p.method)) + (p.note ? " · " + esc(p.note) : ""), money(p.amount)))
        .join("");

    win.document.write(`<!doctype html><meta charset="utf-8"><title>Receipt ${esc(bill.rq_num)}</title>
<style>
body{font:14px/1.5 "Segoe UI",Arial,sans-serif;color:#17211b;margin:32px}
h1{margin:0;font-size:20px;color:#1e6b3f} h2{font-size:14px;margin:20px 0 4px}
table{width:100%;border-collapse:collapse} td{padding:6px 0;border-bottom:1px solid #e2e8e4}
.n{text-align:right;white-space:nowrap} .b td{font-weight:700;border-bottom:2px solid #17211b}
.muted{color:#5b675f}
</style>
<h1>Gamma Dental Scan</h1>
<div class="muted">Receipt for ${esc(bill.rq_num)} · ${esc(bill.date)}</div>
<h2>Patient</h2>
<div>${esc(bill.patient)}${bill.phone ? " · " + esc(bill.phone) : ""}</div>
<div class="muted">${bill.doctor ? "Referred by " + esc(bill.doctor) : ""}</div>
<h2>Services</h2>
<table>${lines}
${bill.offer ? row("Offer: " + esc(bill.offer.title), "- " + money(bill.offer.amount)) : ""}
${row("Total", money(bill.total), "b")}</table>
<h2>Payments</h2>
<table>${paid || row("No payment yet", "")}
${row("Paid", money(bill.paid), "b")}
${row("Balance due", money(bill.balance), "b")}</table>`);
    win.document.close();
    win.focus();
    setTimeout(() => win.print(), 300);
    return true;
}
