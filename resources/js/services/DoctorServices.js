/**
 * /* eslint-disable
 *
 * @format
 */

import ServicesConst from "@/services/ServicesConst";
import axios from "axios";
const apiClient = axios.create({
  baseURL: ServicesConst.myFullBaseURL + "api",
  withCredentials: true,
  headers: {
    Accept: ["application/json", "Access-Control-Allow-Origin"],
    "Content-Type": "application/json"
  }
});
const api = ServicesConst.myApiClient;

export default {
  /** params: { q, sort, dir } - see DoctorSearch on the server */
  getDoctors(params = {}) {
    return api.get("/doctors", { params });
  },
  getDoctor(id) {
    return api.get("/doctors/" + id);
  },
  getMyProfile() {
    return api.get("/doctors/me");
  },
  createDoctor(data) {
    return api.post("/doctors", data);
  },
  updateDoctor(id, data) {
    return api.put("/doctors/" + id, data);
  },
  deactivateDoctor(id) {
    return api.delete("/doctors/" + id);
  },
  /** rows are parsed from Excel in the browser; dryRun only reports */
  importDoctors(rows, dryRun = false) {
    return api.post(
      "/doctors/import",
      { rows, dry_run: dryRun },
      { timeout: 120000 }
    );
  },
  getChildPatient(id) {
    return apiClient.post("child/patients/" + id);
  }
};
