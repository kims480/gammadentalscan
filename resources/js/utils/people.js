// Patients and doctors on screen: the Arabic name is the official one, and the permanent ID
// (PNT-00000001 / DCTR-00000001) is what links and pages use.
import { tabsState, dropTab, setTabTitle } from "@/layouts/nav/tabs";

const ARABIC = /[\u0600-\u06FF\u0750-\u077F\u08A0-\u08FF\uFB50-\uFDFF\uFE70-\uFEFF]/;
const clean = (v) => String(v || "").trim();

export const isArabic = (v) => ARABIC.test(clean(v));

/** The name to show: Arabic first, English only when there is no Arabic name yet. */
export const patientName = (p) => (p ? clean(p.name_ar) || clean(p.name_en) || clean(p.display_name || p.name) : "");

/** The English name, when it adds something to the one above. */
export const patientOtherName = (p) => {
  const en = clean(p && p.name_en);
  return en && en !== patientName(p) ? en : "";
};

/** What goes in links: the permanent ID (the number only for a record that has none yet). */
export const personKey = (p) => (p && (p.code || p.id)) || null;

/** A request is always named with its patient: "RQ-20261229-000001 · أحمد علي". */
export const requestLabel = (rq, name) => [clean(rq), clean(name)].filter(Boolean).join(" · ");

export const nameInitials = (name) => {
  const parts = clean(name).split(/\s+/).filter(Boolean);
  if (!parts.length) return "?";
  // Arabic letters join when written together, so they are kept apart
  return (parts[0][0] + (parts[1] ? (isArabic(name) ? " " : "") + parts[1][0] : "")).toUpperCase();
};

/**
 * Called by a profile page once its person is loaded: names the tab, and when the page was opened with an
 * old numeric link, puts the permanent ID in the address.
 */
export function settleProfileUrl(vm, person, title) {
  const route = vm.$route;
  if (!person || !person.code || !route.name || route.params.id === undefined) return;
  const target = { name: route.name, params: { id: person.code }, query: route.query };
  setTabTitle(vm.$router.resolve(target).route.path, title);
  if (String(route.params.id) === person.code || String(route.params.id) !== String(vm.id)) return;
  // a page kept in a background tab must not move the address bar
  if (tabsState.enabled && vm.$router.currentRoute.path !== route.path) return;
  dropTab(route.path);
  vm.$router.replace(target).catch(() => {});
}
