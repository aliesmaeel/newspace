// Local calendar date as YYYY-MM-DD.
export function isoDate(date) {
    return date.toLocaleDateString("en-CA");
}

export function formatDate(value) {
    return value ? new Date(value).toLocaleDateString("en-GB", { dateStyle: "long" }) : "";
}
