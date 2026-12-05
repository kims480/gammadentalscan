/**
 * /* eslint-disable
 *
 * @format
 */

import ServicesConst from "@/services/ServicesConst";
import axios from "axios";
const apiClient = axios.create({
  baseURL: ServicesConst.myFullBaseURL +'api',
  withCredentials: true,
  headers: {
    Accept: ["application/json", "Access-Control-Allow-Origin"],
    "Content-Type": "application/json"
  }
});
export default {
    getDoctors() {
        return ServicesConst.myApiClient.get("/doctors");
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
    getChildPatient(id) {
        return apiClient.post("child/patients/" + id);
      },
}
