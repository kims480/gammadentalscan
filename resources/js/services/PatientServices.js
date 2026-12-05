/**
 * /* eslint-disable
 *
 * @format
 */

import ServicesConst from "@/services/ServicesConst";
import axios from "axios";
import nProgress from "nprogress";
const apiClient = axios.create({
    baseURL: ServicesConst.myFullBaseURL + "api",
    withCredentials: true,
    headers: {
        Accept: ["application/json", "Access-Control-Allow-Origin"],
        "Content-Type": "application/json"
    }
});
apiClient.interceptors.request.use(
    config => {
        nProgress.start();
        return config;
    },
    error => {
        nProgress.done();
        return Promise.reject(error);
    }
);
apiClient.interceptors.response.use(
    response => {
        nProgress.done();
        return response;
    },
    error => {
        nProgress.done();
        return Promise.reject(error);
    }
);
export default {
    getPatients() {
        return ServicesConst.myApiClient.get("/patient");
    },
    getPatient(id) {
        return ServicesConst.myApiClient.post("/patient/" + id);
    },
    getDoctorPatient(id) {
        return ServicesConst.myApiClient.post("child/patients/" + id);
    },
    getPatientProfile(id) {
        return ServicesConst.myApiClient.get("/patient/" + id + "/profile");
    },
    uploadDocument(id, formData, onUploadProgress) {
        return ServicesConst.myApiClient.post(
            "/patient/" + id + "/documents",
            formData,
            {
                headers: { "Content-Type": "multipart/form-data" },
                timeout: 120000,
                onUploadProgress
            }
        );
    },
    deleteDocument(docId) {
        return ServicesConst.myApiClient.delete("/patient-documents/" + docId);
    },
    // returns a blob (authenticated; files are private)
    getDocumentBlob(docId, download = false) {
        return ServicesConst.myApiClient.get(
            "/patient-documents/" + docId + "/file" + (download ? "?download=1" : ""),
            { responseType: "blob", timeout: 120000 }
        );
    }
};
