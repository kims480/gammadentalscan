// Printing for the queue: an 80 mm token slip, and the day's list on A4.
const esc = v => String(v == null ? "" : v).replace(/[&<>"]/g, c => ({ "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;" }[c]));

function print(html) {
    const frame = document.createElement("iframe");
    frame.setAttribute("aria-hidden", "true");
    frame.className = "queue-print-frame";
    frame.style.cssText = "position:fixed;width:0;height:0;border:0;right:0;bottom:0";
    document.body.appendChild(frame);
    const doc = frame.contentDocument;
    doc.open();
    doc.write(html);
    doc.close();
    setTimeout(() => {
        frame.contentWindow.focus();
        frame.contentWindow.print();
        setTimeout(() => frame.remove(), 60000);
    }, 300);
}

export function printSlip(t) {
    print(`<!doctype html><title>Token ${esc(t.code)}</title><style>
      @page { size: 80mm auto; margin: 4mm; }
      body { font-family: Arial, sans-serif; text-align: center; margin: 0; width: 72mm; }
      h1 { font-size: 44pt; margin: 4mm 0; } p { margin: 1.5mm 0; font-size: 11pt; } hr { border: 0; border-top: 1px dashed #000; }
    </style>
    <p><b>GAMMA DENTAL SCAN</b><br>مركز جاما لأشعة الوجه والفكين</p><hr>
    <p>Your token</p><h1>${esc(t.code)}</h1>
    <p>${esc(t.name)}</p>
    <p><b>${esc(t.scheduled_at)}</b></p>
    ${t.service ? `<p>${esc(t.service)}</p>` : ""}
    ${t.room ? `<p>Room: ${esc(t.room)}</p>` : ""}
    <hr><p>Please wait until your number is called.</p>`);
}

export function printList(day, tokens) {
    const rows = tokens
        .map(t => `<tr><td><b>${esc(t.code)}</b></td><td>${esc(t.scheduled_at.slice(11))}</td><td>${esc(t.name)}</td><td>${esc(t.phone)}</td><td>${esc(t.service)}</td><td>${esc(t.status.replace("_", " "))}</td></tr>`)
        .join("");
    print(`<!doctype html><title>Queue ${esc(day)}</title><style>
      @page { size: A4; margin: 12mm; } body { font-family: Arial, sans-serif; font-size: 11pt; }
      table { width: 100%; border-collapse: collapse; } th, td { border: 1px solid #999; padding: 2mm 3mm; text-align: left; }
      th { background: #eee; }
    </style>
    <h2>Gamma Dental Scan - patient queue ${esc(day)}</h2>
    <table><thead><tr><th>Token</th><th>Time</th><th>Name</th><th>Phone</th><th>Service</th><th>Status</th></tr></thead><tbody>${rows}</tbody></table>
    <p>${tokens.length} token(s).</p>`);
}
