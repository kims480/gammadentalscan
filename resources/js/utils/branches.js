import Vue from "vue";
import api from "@/services/ServicesConst";

/** Shared branch list and the branch the signed-in staff member is looking at. */
export const branchState = Vue.observable({
  loaded: false,
  branches: [],
  mine: null,
  main: null,
  canSwitch: false,
  canManage: false,
  restricted: false,
  selected: localStorage.getItem("gds.branch") || "",
});

let pending = null;
export const loadBranches = (force = false) => {
  if (pending && !force) return pending;
  pending = api.myApiClient
    .get("branches")
    .then((r) => {
      const d = r.data;
      branchState.branches = d.branches || [];
      branchState.mine = d.mine;
      branchState.main = d.main;
      branchState.canSwitch = !!d.can_switch;
      branchState.canManage = !!d.can_manage;
      branchState.restricted = !!d.restricted;
      // a remembered branch that no longer exists must not hide everything
      if (branchState.selected && !branchState.branches.some((b) => String(b.id) === String(branchState.selected))) {
        localStorage.removeItem("gds.branch");
        branchState.selected = "";
      }
      branchState.loaded = true;
    })
    .catch(() => { pending = null; });
  return pending;
};

export const selectBranch = (id) => {
  if (id) localStorage.setItem("gds.branch", String(id));
  else localStorage.removeItem("gds.branch");
  branchState.selected = id ? String(id) : "";
  window.location.reload(); // every list on the page is limited by the branch, so start fresh
};

export const branchName = (id, lang) => {
  const b = branchState.branches.find((x) => Number(x.id) === Number(id));
  return b ? ((lang === "ar" && b.name_ar) || b.name) : "";
};

/** The branch new work goes to when the person does not choose: their own, else the one they are viewing, else main. */
export const defaultBranchId = () =>
  Number(branchState.selected) || Number(branchState.mine) || Number(branchState.main) || null;
