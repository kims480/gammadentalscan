// Keep in step with ScanRequests::PAYMENT_METHODS on the server.
export const PAYMENT_METHODS = [
    { value: "cash", text: "Cash" },
    { value: "card", text: "Card" },
    { value: "bank_transfer", text: "Bank transfer" },
    { value: "mobile_wallet", text: "Mobile wallet" },
    { value: "insurance", text: "Insurance" },
    { value: "credit", text: "On account (credit)" },
    { value: "other", text: "Other" }
];

export const paymentLabel = value => {
    const m = PAYMENT_METHODS.find(x => x.value === value);
    return m ? m.text : value || "";
};
