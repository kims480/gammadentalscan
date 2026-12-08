// The dental chart as an SVG string: both arches on their gums, each tooth drawn to scale with its FDI
// number, selected teeth in green. All styling is inline so it prints the same from any window.
// The patient's right is on the viewer's left. Contains no user text.
import SHAPES from "./toothShapes";

const SCALE = 2.4;
const GAP = 3;
const MIDLINE = 12;
const PAD = 22;
const HEIGHT = 178;

const ROWS = [
    { upper: true, teeth: ["UR8", "UR7", "UR6", "UR5", "UR4", "UR3", "UR2", "UR1", "UL1", "UL2", "UL3", "UL4", "UL5", "UL6", "UL7", "UL8"] },
    { upper: false, teeth: ["LR8", "LR7", "LR6", "LR5", "LR4", "LR3", "LR2", "LR1", "LL1", "LL2", "LL3", "LL4", "LL5", "LL6", "LL7", "LL8"] }
];
const FDI = { UR: 1, UL: 2, LL: 3, LR: 4 };

export const fdiOf = code => FDI[code.slice(0, 2)] * 10 + Number(code[2]);

const widthOf = row => row.teeth.reduce((w, c) => w + SHAPES["GammaTeeth" + c].box[2] * SCALE, 0) + GAP * 14 + MIDLINE;
const r = n => Math.round(n * 100) / 100;

/** @param value { GammaTeethUR1: boolean, ... } */
export function dentalChartSvg(value = {}) {
    const W = Math.ceil(Math.max(...ROWS.map(widthOf))) + PAD * 2;
    // a gentle smile curve: the front teeth sit lower than the back ones
    const curve = (base, x) => base - 18 * Math.pow((x - W / 2) / (W / 2), 2);
    const gum = base => `M${PAD - 8},${r(base - 18)} Q${W / 2},${r(base + 18)} ${W - PAD + 8},${r(base - 18)}`;
    let gums = `<path d="${gum(48)}" fill="none" stroke="#f4c3c6" stroke-width="22" stroke-linecap="round"/>` +
        `<path d="${gum(140)}" fill="none" stroke="#f4c3c6" stroke-width="22" stroke-linecap="round"/>`;
    let teeth = "";
    let numbers = "";

    ROWS.forEach(row => {
        let x = (W - widthOf(row)) / 2;
        row.teeth.forEach((code, i) => {
            if (i === 8) x += MIDLINE;
            const shape = SHAPES["GammaTeeth" + code];
            const [bx, by, bw, bh] = shape.box;
            const w = bw * SCALE;
            const h = bh * SCALE;
            const mid = x + w / 2;
            const y = row.upper ? curve(84, mid) - h : curve(104, mid);
            const on = !!value["GammaTeeth" + code];
            const n = fdiOf(code);
            teeth += `<g transform="translate(${r(x - bx * SCALE)},${r(y - by * SCALE)}) scale(${SCALE})" data-tooth="${n}" data-selected="${on ? 1 : 0}">` +
                `<title>${n}${on ? " - selected" : ""}</title>` +
                `<path d="${shape.d}" fill="${on ? "#1f8a45" : "#fffcf3"}" stroke="${on ? "#0c4a22" : "#8d8272"}" stroke-width="${on ? 0.75 : 0.5}" stroke-linejoin="round"/></g>`;
            const ny = row.upper ? 13 : HEIGHT - 6;
            if (on) numbers += `<rect x="${r(mid - 10)}" y="${ny - 11}" width="20" height="15" rx="7.5" fill="#1f8a45"/>`;
            numbers += `<text x="${r(mid)}" y="${ny}" text-anchor="middle" font-family="Arial, sans-serif" font-size="10" font-weight="${on ? 700 : 400}" fill="${on ? "#ffffff" : "#6f7f76"}">${n}</text>`;
            x += w + GAP;
        });
    });

    const side = (x, t) => `<text x="${x}" y="${HEIGHT / 2 + 5}" text-anchor="middle" font-family="Arial, sans-serif" font-size="13" font-weight="700" fill="#9aaaa1">${t}</text>`;
    const midline = `<path d="M${W / 2},22 V${HEIGHT - 24}" stroke="#a9b8b0" stroke-width="1" stroke-dasharray="4 4"/>`;
    const chosen = Object.keys(value).filter(k => value[k]).map(k => fdiOf(k.replace("GammaTeeth", "")));
    const label = "Dental chart. Selected teeth: " + (chosen.sort((a, b) => a - b).join(", ") || "none");

    return `<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ${W} ${HEIGHT}" width="100%" role="img" aria-label="${label}" style="display:block;max-width:${W * 1.35}px;margin:0 auto;-webkit-print-color-adjust:exact;print-color-adjust:exact">` +
        gums + midline + teeth + numbers + side(10, "R") + side(W - 10, "L") + "</svg>";
}
