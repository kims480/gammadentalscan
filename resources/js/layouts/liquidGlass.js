// The "liquid" part of the glass theme: the rim of the top bar and the sidebar bends what is behind it.
// An SVG displacement filter does the bending. Only Chromium can use one as a backdrop-filter, so every
// other browser (and phones, to save battery) keeps the plain frosted glass from _theme-glass.scss.

const NS = "http://www.w3.org/2000/svg";
const LENSES = [
    { id: "gds-lens-bar", target: "main-header" },
    { id: "gds-lens-side", target: "gds-sidebar" }
];
const RIM = 14; // px: width of the bending edge
const BEND = 46; // px: how far the edge reaches for its picture

const matches = q => !!window.matchMedia && window.matchMedia(q).matches;

export function lensSupported() {
    return (
        !!window.chrome &&
        !!window.ResizeObserver &&
        matches("(min-width: 960px) and (hover: hover)") &&
        !matches("(prefers-reduced-transparency: reduce)")
    );
}

// Red carries the horizontal shift and blue the vertical one; mid grey (the middle) means "do not move".
export function lensMap(w, h, radius) {
    const inner = `x="${RIM}" y="${RIM}" width="${Math.max(0, w - RIM * 2)}" height="${Math.max(0, h - RIM * 2)}"`;
    const svg =
        `<svg xmlns="${NS}" width="${w}" height="${h}" viewBox="0 0 ${w} ${h}"><defs>` +
        `<linearGradient id="r"><stop offset="0" stop-color="#000"/><stop offset="1" stop-color="#f00"/></linearGradient>` +
        `<linearGradient id="b" x2="0" y2="1"><stop offset="0" stop-color="#000"/><stop offset="1" stop-color="#00f"/></linearGradient>` +
        `<filter id="s" x="-50%" y="-50%" width="200%" height="200%"><feGaussianBlur stdDeviation="${RIM / 2}"/></filter></defs>` +
        `<rect width="${w}" height="${h}" fill="url(#r)"/>` +
        `<rect width="${w}" height="${h}" fill="url(#b)" style="mix-blend-mode:screen"/>` +
        `<rect ${inner} rx="${radius}" fill="#808080" filter="url(#s)"/></svg>`;
    return "data:image/svg+xml," + encodeURIComponent(svg);
}

function node(name, attrs) {
    const el = document.createElementNS(NS, name);
    Object.keys(attrs).forEach(k => el.setAttribute(k, attrs[k]));
    return el;
}

function buildFilter(id) {
    const filter = node("filter", {
        id,
        x: 0,
        y: 0,
        width: 1,
        height: 1,
        "color-interpolation-filters": "sRGB"
    });
    const image = node("feImage", { x: 0, y: 0, preserveAspectRatio: "none", result: "map" });
    filter.appendChild(image);
    filter.appendChild(
        node("feDisplacementMap", {
            in: "SourceGraphic",
            in2: "map",
            scale: -BEND,
            xChannelSelector: "R",
            yChannelSelector: "B"
        })
    );
    return { filter, image };
}

/** Turns the bending on; returns the function that turns it off again. */
export function startLens() {
    if (!lensSupported()) return () => {};
    const svg = node("svg", { width: 0, height: 0, "aria-hidden": "true", style: "position:absolute" });
    const root = document.documentElement;
    let timer = null;
    const lenses = LENSES.map(l => Object.assign({ el: document.getElementById(l.target) }, l, buildFilter(l.id))).filter(l => l.el);
    lenses.forEach(l => svg.appendChild(l.filter));

    const draw = () =>
        lenses.forEach(l => {
            const w = l.el.offsetWidth;
            const h = l.el.offsetHeight;
            if (!w || !h) return;
            l.image.setAttribute("width", w);
            l.image.setAttribute("height", h);
            l.image.setAttribute("href", lensMap(w, h, RIM));
        });
    // the sidebar animates its width: draw once it has settled
    const observer = new ResizeObserver(() => {
        clearTimeout(timer);
        timer = setTimeout(draw, 120);
    });

    document.body.appendChild(svg);
    draw();
    lenses.forEach(l => observer.observe(l.el));
    root.setAttribute("data-lens", "");

    return () => {
        clearTimeout(timer);
        observer.disconnect();
        svg.remove();
        root.removeAttribute("data-lens");
    };
}
