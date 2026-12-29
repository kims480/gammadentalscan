/**
 * /* eslint-disable
 *
 * @format
 */

import axios from "axios";
import nProgress from "nprogress";
const apiClient = axios.create({
    baseURL:
        typeof window !== "undefined" && window.GDS && window.GDS.clinic
            ? window.location.origin + "/api"
            : process.env.MIX_APP_API_MYAPIBASEURL,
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
// export interface Credintials {
//     email:string,
//     password:string
// };
export default {
    getHeader(auth) {
        axios.defaults.headers.common["Authorization"] = auth;

        console.log(auth);
    },
    getUserById(userId) {
        return apiClient.get("/users/" + userId);
    },
    loggedUser(userId) {
        return apiClient.get("/users/" + userId);
    },
    getUsers() {
        return apiClient.get("/get-users");
    },
    createUsers(user) {
        return apiClient.post("/users", user);
    },
    async register(credentials) {
        /* const config = {
      baseURL: ServicesConst.myFullBaseURL,
      withCredentials: false,
      headers: {
        Accept: "application/json",
        "Content-Type": "application/json"
      }
    }; */
        return apiClient.post("/register", credentials);
    },
    async login(credentials) {
        /* const config = {
      baseURL: ServicesConst.myFullBaseURL,
      withCredentials: false,
      headers: {
        Accept: "application/json",
        "Content-Type": "application/json"
      }
    }; */

        return apiClient.post("/login", credentials);
    },
    user() {
        /* const config = {
      baseURL: ServicesConst.myFullBaseURL,
      withCredentials: false,
      headers: {
        Accept: "application/json",
        "Content-Type": "application/json"
      }
    }; */
        return apiClient.get("/user");
    },
    saveTheme(theme) {
        return apiClient.put("/profile/theme", { theme });
    },
    async logout() {
        //
        return apiClient.post("/logout");
    }
};
