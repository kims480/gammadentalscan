/** @format */
import { mapGetters } from "vuex";
import axios from "axios";
import nProgress from "nprogress";
import store from "@/store/index";
const myBaseURL =
    process.env.MIX_APP_API_BASEURL ?? "https://gamma-dental-scan.com"; //
const myBaseURLPort = "/"; //process.env.MIX_APP_API_PORT ??
const myFullBaseURL = myBaseURL + myBaseURLPort; //process.env.MIX_APP_API_MYFULLBASEURL ??
const myApiBaseURL = myFullBaseURL + "api"; //process.env.MIX_APP_API_MYAPIBASEURL ??
// let token = localStorage.getItem("token") ||= {...mapState(["token"])};
export const myApiClient = axios.create({
    baseURL: myApiBaseURL,
    withCredentials: true,
    headers: {
        "X-Requested-With": "XMLHttpRequest",
        Accept: "application/json", //
        "Content-Type": "application/json",
        Authorization: "Bearer " + localStorage.getItem("token") //token !== null ? token :
    },
    timeout: 10000
});
let lastErrorNotify = { msg: null, at: 0 };
const notifyError = error => {
    try {
        const status = error && error.response ? error.response.status : null;
        // 401/419: session handled elsewhere; 422: callers show field errors
        if (status === 401 || status === 419 || status === 422) return;
        if (error && error.config && error.config.silent) return;
        let msg = "Something went wrong, please try again";
        if (!error.response) {
            msg =
                error.code === "ECONNABORTED"
                    ? "The request timed out, please try again"
                    : "Network error, please check your connection";
        } else if (status === 403) {
            msg = "You are not authorized to do this";
        } else if (status === 404) {
            msg = "Not found";
        } else if (status >= 500) {
            msg = "Server error, please try again later";
        } else if (error.response.data && error.response.data.message) {
            msg = String(error.response.data.message);
        }
        const now = Date.now();
        if (lastErrorNotify.msg === msg && now - lastErrorNotify.at < 3000) {
            return;
        }
        lastErrorNotify = { msg, at: now };
        store.dispatch("notifications/pushErrorNotify", msg);
    } catch (e) {
        /* never let notification problems mask the original error */
    }
};
myApiClient.interceptors.request.use(
    config => {
        nProgress.start();
        config.__overlay = true;
        store.dispatch("setOverlay");
        return config;
    },
    error => {
        nProgress.done();
        return Promise.reject(error);
    }
);
myApiClient.interceptors.response.use(
    response => {
        if (response.config && response.config.__overlay) {
            store.dispatch("removeOverlay");
        }
        nProgress.done();
        return response;
    },
    error => {
        if (!error.config || error.config.__overlay) {
            store.dispatch("removeOverlay");
        }
        nProgress.done();
        notifyError(error);
        return Promise.reject(error);
    }
);
export default {
    myBaseURL: myBaseURL,
    myBaseURLPort,
    myFullBaseURL,
    myApiBaseURL,
    apiClient: axios.create({
        baseURL: myFullBaseURL,
        withCredentials: true,
        headers: {
            Accept: "application/json",
            "Content-Type": "application/json",
            Authorization: "Bearer " + localStorage.getItem("token") //token !== null ? token :
        }
    }),
    myApiClient,
    getHeader(auth) {
        axios.defaults.headers.common["Authorization"] = auth;

        console.log(auth);
    },

    authComputed: {
        ...mapGetters(["loggedIn"])
    }
    /*  token: JSON.parse(localStorage.getItem("user")).token
    ? JSON.parse(localStorage.getItem("user")).token
    : token */
};
