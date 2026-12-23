import React, { useCallback, useEffect, useRef, useState } from "react";
import { Link } from "react-router-dom";
import { apiFetch } from "./apiClient";
import { useAuth } from "./AuthContext";
import { formatDate, isoDate } from "./dates";
import { errorMessage } from "./SubscriptionPage";

const WEEKDAYS = ["Mo", "Tu", "We", "Th", "Fr", "Sa", "Su"];

// Every month from the first day of the coaching year to its last bookable day.
function monthsBetween(first, last) {
    const [year, month] = first.split("-").map(Number);
    const months = [];
    for (let date = new Date(year, month - 1, 1); isoDate(date) <= last; date = new Date(date.getFullYear(), date.getMonth() + 1, 1)) {
        months.push(date);
    }
    return months;
}

function Month({ month, coaching, selected, onSelect }) {
    const today = isoDate(new Date());
    const blanks = (month.getDay() + 6) % 7;
    const length = new Date(month.getFullYear(), month.getMonth() + 1, 0).getDate();
    const booked = new Set(coaching.sessions.map((session) => session.iso_date));
    const closed = new Set(coaching.closed_dates);

    return (
        <section className="year-month">
            <h4>{month.toLocaleDateString("en-GB", { month: "long", year: "numeric" })}</h4>
            <div className="year-month-grid">
                {WEEKDAYS.map((day) => (
                    <span key={day} className="year-weekday">
                        {day}
                    </span>
                ))}
                {Array.from({ length: blanks }, (_, i) => (
                    <span key={`blank-${i}`} />
                ))}
                {Array.from({ length }, (_, i) => {
                    const date = new Date(month.getFullYear(), month.getMonth(), i + 1);
                    const iso = isoDate(date);
                    const weekend = date.getDay() === 0 || date.getDay() === 6;
                    const open = coaching.remaining > 0 && !weekend && !closed.has(iso) && iso >= today && iso <= coaching.last_bookable_date;
                    const classes = ["year-day", booked.has(iso) ? "booked" : "", selected === iso ? "active" : ""];

                    return (
                        <button
                            key={iso}
                            type="button"
                            className={classes.join(" ").trim()}
                            disabled={!open}
                            aria-pressed={selected === iso}
                            aria-label={`${formatDate(date)}${booked.has(iso) ? ", your session" : ""}`}
                            onClick={() => onSelect(iso)}
                        >
                            {i + 1}
                        </button>
                    );
                })}
            </div>
        </section>
    );
}

function DayPanel({ date, onBooked }) {
    const [time, setTime] = useState("");
    const [message, setMessage] = useState("");
    const [slots, setSlots] = useState(null);
    const [error, setError] = useState("");
    const [submitting, setSubmitting] = useState(false);

    const loadSlots = useCallback(async () => {
        const { data } = await apiFetch(`/api/subscription/coaching/slots?date=${date}`);
        setSlots(data?.slots ?? []);
    }, [date]);

    useEffect(() => {
        loadSlots();
    }, [loadSlots]);

    async function book(e) {
        e.preventDefault();
        setSubmitting(true);
        setError("");
        const { response, data } = await apiFetch("/api/subscription/coaching", {
            method: "POST",
            body: JSON.stringify({ date, time, message: message || null }),
        });
        setSubmitting(false);
        if (!response.ok) {
            setError(errorMessage(data, "Could not book this session."));
            setTime("");
            await loadSlots();
            return;
        }
        onBooked(data.message);
    }

    const noTimes = slots && !slots.some((slot) => slot.available);

    return (
        <form className="booking-form" onSubmit={book}>
            <p className="lead">
                <strong>{formatDate(date)}</strong>
                <br />
                Each session is one hour.
            </p>
            {slots === null ? <p className="lead">Loading times…</p> : null}
            <div className="slot-grid" role="group" aria-label="Session time">
                {(slots ?? []).map((slot) => (
                    <button
                        key={slot.time}
                        type="button"
                        className={`slot-pill${time === slot.time ? " active" : ""}${slot.available ? "" : " disabled"}`}
                        aria-pressed={time === slot.time}
                        disabled={!slot.available}
                        onClick={() => setTime(slot.time)}
                    >
                        {slot.time}
                    </button>
                ))}
            </div>
            {noTimes ? <p className="lead">No times are available on this day. Please choose another date.</p> : null}
            <input type="text" placeholder="What would you like to focus on? (optional)" value={message} onChange={(e) => setMessage(e.target.value)} />
            <button type="submit" className="btn btn-primary" disabled={submitting || !time}>
                {submitting ? "Please wait…" : "Book session"}
            </button>
            {error ? <p className="booking-error">{error}</p> : null}
        </form>
    );
}

export function CoachingPage({ Layout }) {
    const { user, loading: authLoading } = useAuth();
    const [state, setState] = useState(null);
    const [selected, setSelected] = useState("");
    const [success, setSuccess] = useState("");
    const panel = useRef(null);

    const load = useCallback(async () => {
        const { data } = await apiFetch("/api/subscription");
        setState(data ?? {});
    }, []);

    useEffect(() => {
        if (!authLoading) {
            load();
        }
    }, [authLoading, user, load]);

    const coaching = state?.subscription?.coaching;

    function select(date) {
        setSelected(date);
        setSuccess("");
        // On narrow screens the times sit above the calendar.
        panel.current?.scrollIntoView({ behavior: "smooth", block: "nearest" });
    }

    async function booked(text) {
        setSelected("");
        setSuccess(text);
        await load();
    }

    return (
        <Layout>
            <section className="container section">
                <p className="eyebrow">
                    <Link to="/subscription">Subscription</Link>
                </p>
                <h2>One-to-one executive leadership coaching</h2>
                <img
                    className="coaching-banner"
                    src="/assets/coaching-leadership.jpg"
                    alt="A gold chess king standing on a dark board"
                />

                {!state ? <p className="lead">Loading…</p> : null}
                {state && !coaching ? (
                    <p className="lead">
                        Coaching is available to subscribers.{" "}
                        <Link className="gold-link" to="/subscription">
                            See the subscription
                        </Link>
                    </p>
                ) : null}

                {coaching ? (
                    <>
                        <p className="lead">
                            {coaching.remaining > 0
                                ? `${coaching.remaining} of ${coaching.limit} sessions left until ${formatDate(coaching.year_ends_on)}. Choose a day in the calendar.`
                                : `You have used all ${coaching.limit} sessions. New sessions open on ${formatDate(coaching.year_ends_on)}.`}
                        </p>
                        <div className="coaching-layout">
                            <aside className="card booking-card coaching-panel" ref={panel}>
                                {success ? <p className="booking-success">{success}</p> : null}
                                {selected && coaching.remaining > 0 ? (
                                    <DayPanel key={selected} date={selected} onBooked={booked} />
                                ) : (
                                    <p className="lead">Pick a day to see the available times.</p>
                                )}
                                <h3>Your sessions</h3>
                                {coaching.sessions.length === 0 ? <p className="lead">No sessions booked yet.</p> : null}
                                <ul>
                                    {coaching.sessions.map((session) => (
                                        <li key={session.id}>
                                            {session.date} at {session.time}
                                            {session.upcoming ? " (upcoming)" : ""}
                                        </li>
                                    ))}
                                </ul>
                                {coaching.meeting_url ? (
                                    <p className="lead">
                                        <a className="gold-link" href={coaching.meeting_url} target="_blank" rel="noopener noreferrer">
                                            Join your coaching session
                                        </a>
                                    </p>
                                ) : null}
                            </aside>
                            <div className="year-calendar">
                                {monthsBetween(coaching.year_starts_on, coaching.last_bookable_date).map((month) => (
                                    <Month key={isoDate(month)} month={month} coaching={coaching} selected={selected} onSelect={select} />
                                ))}
                            </div>
                        </div>
                    </>
                ) : null}
            </section>
        </Layout>
    );
}
