// Service packages: several services for one price (Administration > Services > Packages on the website).
export const ANY_TEETH = 'cbct.tooth.*'; // ServicePackage::ANY_TEETH on the server
const isTooth = (s) => String(s.code).startsWith('cbct.tooth.');

export const blankPackage = () => ({ id: null, name: '', name_ar: '', price: '', codes: [], anyTeeth: false, min: '2', max: '', active: true, allow_offers: false });

export function toForm(p) {
  const teeth = (p.items || []).find((i) => i.code === ANY_TEETH);
  return {
    id: p.id, name: p.name || '', name_ar: p.name_ar || '', price: String(p.price ?? ''), active: !!p.active, allow_offers: !!p.allow_offers,
    codes: (p.items || []).filter((i) => i.code !== ANY_TEETH).map((i) => i.code),
    anyTeeth: !!teeth, min: String((teeth && teeth.min) || 2), max: teeth && teeth.max ? String(teeth.max) : '',
  };
}

export function formItems(f) {
  const items = f.codes.map((code) => ({ code }));
  if (f.anyTeeth) items.push({ code: ANY_TEETH, min: Number(f.min) || 1, max: Number(f.max) || null });
  return items;
}

/** What the same services cost one by one (with the smallest number of teeth); `open` = more teeth may cost more. */
export function separately(items, services) {
  let sum = 0;
  let open = false;
  (items || []).forEach((i) => {
    if (i.code === ANY_TEETH) {
      const prices = services.filter((s) => isTooth(s) && s.price != null).map((s) => Number(s.price));
      sum += (i.min || 1) * (prices.length ? Math.min(...prices) : 0);
      open = i.max !== i.min;
    } else sum += Number((services.find((s) => s.code === i.code) || {}).price) || 0;
  });
  return { sum, open };
}

/** The 32 single teeth come last: most packages use "any teeth" instead. */
export const packageChoices = (services) => [...services].sort((a, b) => isTooth(a) - isTooth(b));
