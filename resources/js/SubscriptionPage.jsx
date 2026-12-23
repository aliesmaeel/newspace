import React, { useCallback, useEffect, useState } from "react";
import { Link, useSearchParams } from "react-router-dom";
import { apiFetch } from "./apiClient";
import { useAuth } from "./AuthContext";
import { formatDate } from "./dates";

const SUBSCRIPTION_IMAGES = {
    coaching: {
        src: "/assets/coaching-leadership.jpg",
        alt: "A gold chess king standing on a dark board",
    },
    briefing: {
        src: "/assets/industry-briefing.jpg",
        alt: "A folded newspaper beside a cup of coffee",
    },
    events: {
        src: "/assets/subscription-event.jpg",
        alt: "A speaker addressing a full lecture hall",
    },
    journal: {
        src: "/assets/legacy-journal-writing.jpg",
        alt: "Writing in a journal by candlelight",
    },
};

const ADDRESS_FIELDS = [
    { key: "shipping_name", label: "Full name", required: true },
    { key: "address_line1", label: "Address line 1", required: true },
    { key: "address_line2", label: "Address line 2 (optional)" },
    { key: "city", label: "City", required: true },
    { key: "postal_code", label: "Postcode", required: true },
    { key: "country", label: "Country", required: true },
    { key: "shipping_phone", label: "Phone (optional)" },
];

export function errorMessage(data, fallback) {
    return Object.values(data?.errors || {}).flat()[0] || data?.message || fallback;
}

function AddressForm({ initial, defaultName, submitLabel, disabled, onSubmit }) {
    const [form, setForm] = useState(() =>
        Object.fromEntries(ADDRESS_FIELDS.map(({ key }) => [key, initial?.[key] || (key === "shipping_name" ? defaultName : "")]))
    );

    return (
        <form
            className="booking-form"
            onSubmit={(e) => {
                e.preventDefault();
                onSubmit(form);
            }}
        >
            {ADDRESS_FIELDS.map((field) => (
                <input
                    key={field.key}
                    type="text"
                    placeholder={field.label}
                    aria-label={field.label}
                    value={form[field.key]}
                    required={field.required}
                    onChange={(e) => setForm({ ...form, [field.key]: e.target.value })}
                />
            ))}
            <button type="submit" className="btn btn-primary" disabled={disabled}>
                {submitLabel}
            </button>
        </form>
    );
}

function CardImage({ image, cover = false, briefing = false }) {
    return (
        <img
            className={`subscription-card-image${cover ? " subscription-card-image-cover" : ""}${briefing ? " subscription-card-image-briefing" : ""}`}
            src={image.src}
            alt={image.alt}
        />
    );
}

function CoachingCard({ coaching }) {
    return (
        <article className="card booking-card subscription-card">
            <CardImage image={SUBSCRIPTION_IMAGES.coaching} />
            <h3>One-to-one executive leadership coaching</h3>
            <p className="lead">
                {coaching.remaining} of {coaching.limit} sessions left until {formatDate(coaching.year_ends_on)}.
            </p>
            <Link className="btn btn-primary" to="/subscription/coaching">
                Open the coaching calendar
            </Link>
        </article>
    );
}

function BriefingsCard({ briefings }) {
    return (
        <article className="card booking-card subscription-card">
            <CardImage image={SUBSCRIPTION_IMAGES.briefing} briefing />
            <h3>Monthly industry briefing</h3>
            {briefings.length === 0 ? <p className="lead">No briefing has been published yet. The link will appear here.</p> : null}
            {briefings.map((briefing) => (
                <div key={briefing.id} className="subscription-briefing">
                    <p className="lead">
                        {briefing.link_url ? (
                            <a className="gold-link" href={briefing.link_url} target="_blank" rel="noopener noreferrer">
                                {briefing.month}: {briefing.title}
                            </a>
                        ) : (
                            <strong>
                                {briefing.month}: {briefing.title}
                            </strong>
                        )}
                    </p>
                    {briefing.body ? <div className="rich-content" dangerouslySetInnerHTML={{ __html: briefing.body }} /> : null}
                </div>
            ))}
        </article>
    );
}

function JournalCard({ subscription, defaultName, onSave }) {
    const [saving, setSaving] = useState(false);
    const [error, setError] = useState("");

    async function save(address) {
        if (!window.confirm("Save this address? You will not be able to change it afterwards.")) {
            return;
        }
        setSaving(true);
        setError("");
        setError(await onSave(address));
        setSaving(false);
    }

    const address = subscription.address;

    return (
        <article className="card booking-card subscription-card subscription-journal-card">
            <img
                className="subscription-journal-cover"
                src="/assets/legacy-journal-cover.png"
                alt="Cover of The Legacy Journal 2027"
            />
            <div>
            <h3>Legacy Journal</h3>
            <p className="lead">
                {subscription.journal_sent_at
                    ? `Your copy was sent on ${formatDate(subscription.journal_sent_at)}.`
                    : "We will post your copy to your address."}
            </p>
            {subscription.address_locked ? (
                <>
                    <p className="booking-success">Your address is saved. Please contact us if it needs to change.</p>
                    <p className="lead">
                        {ADDRESS_FIELDS.filter(({ key }) => address[key]).map(({ key }) => (
                            <React.Fragment key={key}>
                                {address[key]}
                                <br />
                            </React.Fragment>
                        ))}
                    </p>
                </>
            ) : (
                <>
                    <p className="lead">Check it carefully: you can save it only once.</p>
                    <AddressForm
                        initial={address}
                        defaultName={defaultName}
                        submitLabel={saving ? "Saving…" : "Save address"}
                        disabled={saving}
                        onSubmit={save}
                    />
                </>
            )}
            {error ? <p className="booking-error">{error}</p> : null}
            </div>
        </article>
    );
}

function EventsCard({ events }) {
    return (
        <article className="card booking-card subscription-card">
            <CardImage image={SUBSCRIPTION_IMAGES.events} />
            <h3>Events included in your subscription</h3>
            {events.length === 0 ? <p className="lead">Included events will be listed here.</p> : null}
            <ul>
                {events.map((event) => (
                    <li key={event.slug}>
                        <Link to={`/events/${event.slug}`}>{event.title}</Link>
                    </li>
                ))}
            </ul>
        </article>
    );
}

export function SubscriptionPage({ Layout }) {
    const { user, loading: authLoading } = useAuth();
    const [searchParams] = useSearchParams();
    const [state, setState] = useState(null);
    const [error, setError] = useState("");
    const [busy, setBusy] = useState(false);
    const [addressOpen, setAddressOpen] = useState(false);

    const load = useCallback(async () => {
        const { response, data } = await apiFetch("/api/subscription");
        if (!response.ok) {
            setError("Could not load the subscription. Please refresh the page.");
            return;
        }
        setState(data);
    }, []);

    useEffect(() => {
        if (!authLoading) {
            load();
        }
    }, [authLoading, user, load]);

    useEffect(() => {
        function refreshWhenVisible() {
            if (!authLoading && document.visibilityState === "visible") {
                load();
            }
        }

        document.addEventListener("visibilitychange", refreshWhenVisible);
        window.addEventListener("pageshow", refreshWhenVisible);
        return () => {
            document.removeEventListener("visibilitychange", refreshWhenVisible);
            window.removeEventListener("pageshow", refreshWhenVisible);
        };
    }, [authLoading, load]);

    async function redirectTo(url, body, fallback) {
        setBusy(true);
        setError("");
        const { response, data } = await apiFetch(url, {
            method: "POST",
            body: JSON.stringify({ ...body, return_base_url: window.location.origin }),
        });
        if (!response.ok) {
            setError(errorMessage(data, fallback));
            setBusy(false);
            return;
        }
        window.location.href = data.checkout_url || data.url;
    }

    // Returns an error message, or "" when the address was saved.
    async function saveAddress(address) {
        const { response, data } = await apiFetch("/api/subscription/address", {
            method: "PUT",
            body: JSON.stringify(address),
        });
        if (!response.ok) {
            return errorMessage(data, "Could not save the address.");
        }
        await load();
        return "";
    }

    const plan = state?.plan;
    const subscription = state?.subscription;
    const active = Boolean(subscription?.active);
    const paymentProblem = ["past_due", "unpaid"].includes(subscription?.status);
    const checkout = searchParams.get("checkout");
    const billingReturn = searchParams.get("billing") === "return";

    useEffect(() => {
        if (!addressOpen) {
            return undefined;
        }
        function closeOnEscape(event) {
            if (event.key === "Escape" && !busy) {
                setAddressOpen(false);
            }
        }
        window.addEventListener("keydown", closeOnEscape);
        return () => window.removeEventListener("keydown", closeOnEscape);
    }, [addressOpen, busy]);

    function startSubscribe() {
        if (!user) {
            window.location.href = "/login?redirect=/subscription";
            return;
        }
        if (subscription?.address_locked) {
            redirectTo("/api/subscription/checkout", {}, "Could not start the payment.");
            return;
        }
        setError("");
        setAddressOpen(true);
    }

    return (
        <Layout>
            <section className="container section">
                <div className="subscription-hero">
                    <img
                        src="/assets/subscription-library.jpg"
                        alt="A dark wood library with a warm reading lamp above a table"
                    />
                    <div className="subscription-hero-copy">
                        <p className="eyebrow">Subscription</p>
                        <h2>{plan?.name || "Subscription"}</h2>
                        {plan?.description ? <p className="lead">{plan.description}</p> : null}
                    </div>
                </div>

                {checkout === "success" && state && !active ? (
                    <p className="booking-success">Your payment is being confirmed. Refresh this page in a moment.</p>
                ) : null}
                {checkout === "success" && active ? <p className="booking-success">Welcome! Your subscription is active.</p> : null}
                {checkout === "cancelled" ? <p className="booking-error">Payment was cancelled. You can subscribe whenever you are ready.</p> : null}
                {billingReturn && state && subscription?.cancel_at_period_end ? (
                    <p className="booking-success">
                        Your subscription is cancelled. You keep access until {formatDate(subscription.current_period_end)}, and it will not renew.
                    </p>
                ) : null}
                {billingReturn && state && subscription && !subscription.cancel_at_period_end ? (
                    <p className="booking-success">Your billing changes have been saved.</p>
                ) : null}
                {state && active && subscription.cancel_at_period_end && !billingReturn ? (
                    <p className="booking-success">
                        Your subscription is cancelled. You keep access until {formatDate(subscription.current_period_end)}, and it will not renew.
                    </p>
                ) : null}
                {error ? <p className="booking-error">{error}</p> : null}

                {!state ? <p className="lead">Loading…</p> : null}

                {subscription?.can_manage_billing ? (
                    <p className="lead">
                        {active
                            ? `${subscription.cancel_at_period_end ? "Ends" : "Renews"} on ${formatDate(subscription.current_period_end)}. `
                            : null}
                        {paymentProblem ? "Your last payment did not go through. Please update your card. " : null}
                        <button
                            type="button"
                            className="btn btn-dark btn-sm"
                            disabled={busy}
                            onClick={() => redirectTo("/api/subscription/billing-portal", {}, "Could not open billing.")}
                        >
                            Manage billing
                        </button>
                    </p>
                ) : null}

                {state && active ? (
                    <div className="subscription-stack">
                        <CoachingCard coaching={subscription.coaching} />
                        <BriefingsCard briefings={state.briefings} />
                        <EventsCard events={state.events} />
                        <JournalCard subscription={subscription} defaultName={user?.name || ""} onSave={saveAddress} />
                    </div>
                ) : null}

                {state && !active && !paymentProblem && plan ? (
                    <>
                    <div className="subscription-gallery">
                        <figure>
                            <img src={SUBSCRIPTION_IMAGES.coaching.src} alt={SUBSCRIPTION_IMAGES.coaching.alt} />
                            <figcaption>One-to-one executive leadership coaching</figcaption>
                        </figure>
                        <figure className="subscription-gallery-briefing">
                            <img src={SUBSCRIPTION_IMAGES.briefing.src} alt={SUBSCRIPTION_IMAGES.briefing.alt} />
                            <figcaption>Monthly industry briefing</figcaption>
                        </figure>
                        <figure>
                            <img src={SUBSCRIPTION_IMAGES.events.src} alt={SUBSCRIPTION_IMAGES.events.alt} />
                            <figcaption>Events included in your subscription</figcaption>
                        </figure>
                        <figure className="subscription-gallery-journal">
                            <img src={SUBSCRIPTION_IMAGES.journal.src} alt={SUBSCRIPTION_IMAGES.journal.alt} />
                            <figcaption>Legacy Journal</figcaption>
                        </figure>
                    </div>
                    <div className="subscription-offer">
                        {plan.price_label ? <p className="duration">{plan.price_label}</p> : null}
                        {!plan.available ? <p className="lead">Subscriptions open soon.</p> : null}
                        {plan.available ? (
                            <button type="button" className="btn btn-primary" disabled={busy} onClick={startSubscribe}>
                                {busy ? "Please wait…" : "Subscribe"}
                            </button>
                        ) : null}
                    </div>
                    </>
                ) : null}
            </section>
            {addressOpen ? (
                <div
                    className="booking-success-overlay"
                    onClick={() => {
                        if (!busy) {
                            setAddressOpen(false);
                        }
                    }}
                >
                    <div
                        className="booking-success-modal subscription-address-modal"
                        role="dialog"
                        aria-modal="true"
                        aria-labelledby="subscription-address-title"
                        onClick={(e) => e.stopPropagation()}
                    >
                        <h3 id="subscription-address-title">Where should we post your Legacy Journal?</h3>
                        <p>Enter your address so we can send you the Legacy Journal.</p>
                        <AddressForm
                            initial={subscription?.address}
                            defaultName={user?.name || ""}
                            submitLabel={busy ? "Please wait…" : "Continue to payment"}
                            disabled={busy}
                            onSubmit={(address) => redirectTo("/api/subscription/checkout", address, "Could not start the payment.")}
                        />
                        {error ? <p className="booking-error">{error}</p> : null}
                        <button type="button" className="btn btn-dark btn-sm" disabled={busy} onClick={() => setAddressOpen(false)}>
                            Cancel
                        </button>
                    </div>
                </div>
            ) : null}
        </Layout>
    );
}
