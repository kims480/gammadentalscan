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
        return ServicesConst.myApiClient.get("/doctors", { params });
    },
    getDoctorProfile(id) {
        return ServicesConst.myApiClient.get("/doctors/" + id + "/profile");
      },
    createDoctor(doctor) {
        return ServicesConst.myApiClient.post("/doctors", doctor);
      },
    updateDoctor(id, doctor) {
        return ServicesConst.myApiClient.put("/doctors/" + id, doctor);
      },
    deleteDoctor(id) {
        return ServicesConst.myApiClient.delete("/doctors/" + id);
      },
    getDoctor(id) {
        return ServicesConst.myApiClient.get("/doctors/" + id);
    },
    getMyProfile() {
        return ServicesConst.myApiClient.get("/doctors/me");
    },
    deactivateDoctor(id) {
        return ServicesConst.myApiClient.delete("/doctors/" + id);
    },
    /** rows are parsed from Excel in the browser; dryRun only reports */
    importDoctors(rows, dryRun = false) {
        return ServicesConst.myApiClient.post(
            "/doctors/import",
            { rows, dry_run: dryRun },
            { timeout: 120000 }
        );
    },
    getChildPatient(id) {
        return apiClient.post("child/patients/" + id);
      },
}
