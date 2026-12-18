/** @format */
import { mapGetters } from "vuex";
import axios from "axios";
import nProgress from "nprogress";
import store from "@/store/index";
import { friendlyError } from "@/utils/friendlyError";
// On a clinic PC (offline mode) the page is served by the clinic server itself, so the app must talk to
// its own origin, not to the online address that was baked in when the bundle was built.
const onClinic = typeof window !== "undefined" && !!(window.GDS && window.GDS.clinic);
const myBaseURL = onClinic
    ? window.location.origin
    : process.env.MIX_APP_API_BASEURL ?? "https://gamma-dental-scan.com"; //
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
        const msg = friendlyError(error);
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
        // A main-branch admin can look at one branch; the server ignores this for everybody else.
        const branch = localStorage.getItem("gds.branch");
        if (branch && /^\d+$/.test(branch)) config.headers["X-Branch"] = branch;
        // A page showing its own loading state (a side panel opening one record) sets { localLoading: true } so the
        // veil over the whole page area is kept for moving to another page.
        if (!config.localLoading) {
            config.__overlay = true;
            store.dispatch("setOverlay");
        }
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
