/**
 * Turns any error (axios error, Error, string, API payload) into a short sentence a person can
 * act on - never "Request failed with status code 422" or a stack/SQL message.
 * English by default, Arabic when the app is in RTL mode.
 */
const TEXT = {
    en: {
        generic: "Something went wrong. Please try again.",
        network:
            "We couldn't reach the server. Please check your internet connection and try again.",
        timeout: "The server took too long to answer. Please try again.",
        s400: "We couldn't process that request. Please check the information and try again.",
        s401: "Your session has ended. Please log in again.",
        s403: "You don't have permission to do this.",
        s404: "We couldn't find what you were looking for.",
        s409: "This conflicts with existing information. Please review and try again.",
        s419: "Your session has expired. Please refresh the page and try again.",
        s422: "Some of the information is not valid. Please check it and try again.",
        s429: "Too many attempts. Please wait a moment and try again.",
        s5xx: "Something went wrong on our side. Please try again in a moment."
    },
    ar: {
        generic: "حدث خطأ ما. يرجى المحاولة مرة أخرى.",
        network:
            "تعذر الاتصال بالخادم. يرجى التحقق من اتصالك بالإنترنت والمحاولة مرة أخرى.",
        timeout: "استغرق الخادم وقتا طويلا للرد. يرجى المحاولة مرة أخرى.",
        s400: "تعذر تنفيذ الطلب. يرجى مراجعة البيانات والمحاولة مرة أخرى.",
        s401: "انتهت الجلسة. يرجى تسجيل الدخول مرة أخرى.",
        s403: "ليست لديك صلاحية لتنفيذ هذا الإجراء.",
        s404: "لم نتمكن من العثور على المطلوب.",
        s409: "يتعارض هذا مع بيانات موجودة. يرجى المراجعة والمحاولة مرة أخرى.",
        s419: "انتهت صلاحية الجلسة. يرجى تحديث الصفحة والمحاولة مرة أخرى.",
        s422: "بعض البيانات غير صالحة. يرجى مراجعتها والمحاولة مرة أخرى.",
        s429: "محاولات كثيرة. يرجى الانتظار قليلا ثم المحاولة مرة أخرى.",
        s5xx: "حدث خطأ من جانبنا. يرجى المحاولة بعد قليل."
    }
};

const isRtl = () => {
    try {
        return !!document.querySelector(".v-application--is-rtl");
    } catch (e) {
        return false;
    }
};

// A server-supplied message is only shown when it reads like a human sentence.
const isHumanMessage = msg => {
    if (typeof msg !== "string") return false;
    const m = msg.trim();
    if (!m || m.length > 160) return false;
    if (
        /SQLSTATE|Exception|Stack trace|Undefined|Trying to|Call to|Class "|\bat \/|\\\\|vendor\/|Server Error|status code|<\w+>/i.test(
            m
        )
    )
        return false;
    // generic framework strings that tell the user nothing
    if (/^(the given data was invalid\.?|unauthenticated\.?|forbidden\.?)$/i.test(m))
        return false;
    return true;
};

// Laravel prints raw column names ("The name en field is required."); show readable labels instead.
const LABELS = {
    "name en": "English name",
    "name ar": "Arabic name",
    "confirm password": "password confirmation",
    "telephone": "phone number",
    "dob": "date of birth",
    "refered by": "referring doctor"
};
const tidy = msg =>
    Object.keys(LABELS).reduce(
        (m, k) => m.replace(new RegExp("\\b" + k + "\\b", "i"), LABELS[k]),
        String(msg)
    );

const firstValidationMessage = data => {
    const pools = [data && data.errors, data && data.error];
    for (const pool of pools) {
        if (pool && typeof pool === "object") {
            const vals = Object.values(pool).reduce(
                (acc, v) => acc.concat(v),
                []
            );
            const first = vals.find(v => typeof v === "string" && v.trim());
            if (first) return tidy(first);
        }
    }
    return null;
};

export function friendlyError(err, fallback) {
    const t = TEXT[isRtl() ? "ar" : "en"];
    const fb = fallback || t.generic;
    if (err === null || err === undefined || err === "") return fb;

    if (typeof err === "string") {
        const m = err.match(/status code (\d{3})/i);
        if (m) return byStatus(parseInt(m[1], 10), null, t) || fb;
        if (/network error/i.test(err)) return t.network;
        if (/timeout/i.test(err)) return t.timeout;
        return isHumanMessage(err) ? err.replace(/^Error:\s*/i, "") : fb;
    }

    if (err.response) {
        return byStatus(err.response.status, err.response.data, t) || fb;
    }
    if (err.code === "ECONNABORTED" || /timeout/i.test(err.message || "")) {
        return t.timeout;
    }
    if (err.request || /network error/i.test(err.message || "")) {
        return t.network;
    }
    if (err.message) {
        const m = String(err.message).match(/status code (\d{3})/i);
        if (m) return byStatus(parseInt(m[1], 10), null, t) || fb;
        return isHumanMessage(err.message) ? err.message : fb;
    }
    return fb;
}

function byStatus(status, data, t) {
    if (status === 419) return t.s419; // CSRF / expired session: never show the technical text
    if (status === 422 || status === 406) {
        const v = firstValidationMessage(data);
        if (v) return v;
    }
    // 4xx responses from our API usually carry a readable `message` / `Message`
    if (status >= 400 && status < 500 && data) {
        const msg = data.message || data.Message;
        if (isHumanMessage(msg)) return msg;
    }
    switch (true) {
        case status === 401:
            return t.s401;
        case status === 403:
            return t.s403;
        case status === 404:
            return t.s404;
        case status === 409:
            return t.s409;
        case status === 419:
            return t.s419;
        case status === 422 || status === 406:
            return t.s422;
        case status === 429:
            return t.s429;
        case status === 408 || status === 504:
            return t.timeout;
        case status >= 500:
            return t.s5xx;
        case status >= 400:
            return t.s400;
        default:
            return t.generic;
    }
}

export default friendlyError;
