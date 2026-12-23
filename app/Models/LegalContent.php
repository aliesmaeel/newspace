<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class LegalContent extends Model
{
    protected $fillable = [
        'controller_name',
        'controller_address',
        'privacy_contact_email',
        'privacy_policy_html',
        'terms_of_service_html',
        'cookie_policy_html',
        'cookie_notice_text',
    ];

    public static function defaults(): array
    {
        $brand = config('brand.name', 'SAKOUR Family Enterprise');

        return [
            'controller_name' => $brand,
            'controller_address' => "2/1 4 Clynder Street\nGlasgow\nG51 2EP",
            'privacy_contact_email' => config('mail.admin_address'),
            'cookie_notice_text' => 'We use essential cookies so the site can work securely (for example, when you log in or pay). We do not use marketing or analytics cookies. See our Cookie policy and Privacy policy for details.',
            'privacy_policy_html' => self::defaultPrivacyPolicyHtml(),
            'terms_of_service_html' => self::defaultTermsOfServiceHtml(),
            'cookie_policy_html' => self::defaultCookiePolicyHtml($brand),
        ];
    }

    public static function defaultPrivacyPolicyHtml(): string
    {
        return <<<'HTML'
<h2>Who we are</h2>
<p>This privacy policy explains how {{controller_name}} (“we”, “us”, “our”) collects and uses personal information when you use our website and services. It also explains how we use Google user data when the website owner connects Google Calendar.</p>
<p><strong>Data controller:</strong> {{controller_name}}<br>
<strong>Address:</strong> {{controller_address}}<br>
<strong>Privacy contact:</strong> {{privacy_contact_email}}</p>
<p>This policy applies to visitors, account holders, people who book appointments or events, subscribers, and the Google account that is connected to the website calendar.</p>

<h2>Our approach to your data</h2>
<p>We use personal information only to provide our services, including accounts, bookings, coaching, events, subscriptions, and support. We <strong>do not sell</strong> personal data. We <strong>do not use</strong> personal data for email marketing, newsletters, advertising, or promotional campaigns.</p>

<h2>What we collect</h2>
<p>Depending on how you use the site, we may collect:</p>
<ul>
<li><strong>Account details</strong> — name, email address, phone number, password (stored securely), and optional profile preferences such as areas of interest.</li>
<li><strong>Booking information</strong> — name, email, phone, appointment date and time, program or coaching session, and any message you include.</li>
<li><strong>Subscription details</strong> — subscription status, coaching bookings, the monthly briefing, and the postal address used to send the Legacy Journal.</li>
<li><strong>Event registration</strong> — your registration and payment status for events you sign up for.</li>
<li><strong>Contact messages</strong> — information you send through our contact form, including name, email, phone, subject, and message.</li>
<li><strong>Payment-related data</strong> — we do not store full card details. Payments are processed by Stripe. We may receive confirmation of payment and related references needed to manage bookings, subscriptions, and event registrations.</li>
<li><strong>Technical data</strong> — essential session and security data, as described in our Cookie policy.</li>
<li><strong>Google Calendar data</strong> — described in the next section. This applies when the website owner connects a Google account.</li>
</ul>

<h2>Google Calendar and Google user data</h2>
<p>The website can be connected to the owner’s Google Calendar so that confirmed appointments appear on that calendar, and so that times already busy on that calendar cannot be booked. Website visitors do not sign in with Google to use the site.</p>
<p>When the owner connects Google Calendar, we request access to:</p>
<ul>
<li>the connected Google account’s email address, so we can show which account is connected;</li>
<li>permission to create, update, and delete events on the selected calendar;</li>
<li>free/busy availability for that calendar, so booked or busy times can be blocked on the website.</li>
</ul>
<p>We use this Google user data only to:</p>
<ul>
<li>add a confirmed website appointment to the connected calendar;</li>
<li>update that calendar event if the appointment changes;</li>
<li>remove that calendar event if the appointment is rejected or deleted;</li>
<li>check whether a requested time is already busy, without showing the titles or details of the owner’s other Google Calendar events on the public website.</li>
</ul>
<p>To place an appointment on the calendar, we send Google the appointment time and the booking details needed for the owner to run the session, such as the customer’s name, email address, phone number, session name, message, and meeting link.</p>
<p>We store the Google connection tokens on our server in encrypted form so the calendar can stay connected. We keep those tokens until the owner disconnects Google Calendar in the admin dashboard, or until Google access is revoked. Calendar events already created remain in the owner’s Google Calendar unless they are deleted.</p>
<p>{{controller_name}}’s use and transfer to any other app of information received from Google APIs will adhere to the <a href="https://developers.google.com/terms/api-services-user-data-policy" target="_blank" rel="noopener noreferrer">Google API Services User Data Policy</a>, including the Limited Use requirements.</p>
<p>We do not sell Google user data. We do not use Google user data for advertising, credit decisions, or to train generalised artificial-intelligence models. We do not allow people to read Google user data except where needed to provide the calendar feature, to investigate security issues, or to comply with law.</p>
<p>The owner can disconnect Google Calendar in the website admin, or revoke access at <a href="https://myaccount.google.com/permissions" target="_blank" rel="noopener noreferrer">Google Account permissions</a>.</p>

<h2>Why we use your information</h2>
<p>We process personal data only where necessary to:</p>
<ul>
<li>create and manage your account and verify your email address;</li>
<li>process bookings, coaching sessions, subscriptions, and event registrations;</li>
<li>send the Legacy Journal to the address a subscriber provides;</li>
<li>publish the monthly briefing to subscribers;</li>
<li>add confirmed appointments to the connected Google Calendar and keep website availability accurate;</li>
<li>respond to contact enquiries and provide customer support;</li>
<li>send transactional emails, such as email verification, booking confirmations, and event registration updates. We do not send marketing emails;</li>
<li>keep our website secure and prevent fraud or abuse;</li>
<li>meet legal or regulatory obligations where applicable.</li>
</ul>
<p><strong>Legal bases (UK GDPR):</strong> performance of a contract when you book, subscribe, or register; steps at your request before entering a contract; legitimate interests for security, service administration, and responding to enquiries; and consent where we ask for it explicitly, including when the owner connects Google Calendar.</p>

<h2>Who we share data with</h2>
<p>We share personal data only with service providers that help us run the website and deliver our services:</p>
<ul>
<li><strong>Stripe</strong> — payment processing for programs, events, and subscriptions.</li>
<li><strong>Zoho Mail</strong> or similar email infrastructure — sending transactional emails such as verification and booking confirmations.</li>
<li><strong>Google</strong> — only if Google Calendar is connected, and only for the calendar purposes described above.</li>
<li><strong>Hosting and infrastructure providers</strong> — where our website and data are hosted.</li>
</ul>
<p>These providers process data on our instructions and only for the purposes described above. We do not authorise them to use your data for their own marketing.</p>

<h2>International transfers</h2>
<p>Some providers, including Stripe, email services, and Google, may process data outside the UK. Where this happens, we rely on appropriate safeguards such as UK-approved contractual terms or equivalent protections required by UK data protection law.</p>

<h2>How long we keep data</h2>
<p>We keep personal data only as long as needed for the purposes above, including:</p>
<ul>
<li>account information — while your account is active, and for a reasonable period after closure if needed for legal or administrative purposes;</li>
<li>bookings, coaching sessions, subscriptions, event registrations, and contact enquiries — for the time needed to administer the service, resolve disputes, and comply with law;</li>
<li>postal addresses used for the Legacy Journal — for as long as needed to fulfil the subscription and meet legal obligations;</li>
<li>payment records — as required for financial and tax obligations;</li>
<li>Google Calendar tokens — until the calendar is disconnected or access is revoked.</li>
</ul>

<h2>Your rights</h2>
<p>Under UK data protection law you have rights including:</p>
<ul>
<li>access to your personal data;</li>
<li>correction of inaccurate data;</li>
<li>erasure in certain circumstances;</li>
<li>restriction or objection to processing in certain circumstances;</li>
<li>data portability where applicable;</li>
<li>withdrawal of consent where processing is based on consent.</li>
</ul>
<p>To exercise your rights, contact us using the privacy contact details above. You also have the right to complain to the UK Information Commissioner’s Office (ICO): <a href="https://ico.org.uk" target="_blank" rel="noopener noreferrer">ico.org.uk</a>.</p>

<h2>Children</h2>
<p>Our services are intended for adults. We do not knowingly collect personal data from children.</p>

<h2>Changes to this policy</h2>
<p>We may update this policy from time to time. The latest version will always be published on this page. If we change how we use Google user data, we will update this policy before that new use begins.</p>
<p>See also our <a href="/terms">Terms of service</a> and <a href="/cookies">Cookie policy</a>.</p>
<p><em>Last updated: 23 December 2026.</em></p>
HTML;
    }

    public static function defaultTermsOfServiceHtml(): string
    {
        return <<<'HTML'
<h2>About these terms</h2>
<p>These terms of service apply when you use the {{controller_name}} website and services. By using the site, creating an account, booking a session, registering for an event, or buying a subscription, you agree to these terms.</p>
<p><strong>Service provider:</strong> {{controller_name}}<br>
<strong>Address:</strong> {{controller_address}}<br>
<strong>Contact:</strong> {{privacy_contact_email}}</p>

<h2>Our services</h2>
<p>The website provides information about {{controller_name}} and lets you:</p>
<ul>
<li>create an account and manage your details;</li>
<li>book appointments and coaching sessions;</li>
<li>buy or subscribe to programs;</li>
<li>register for events, including events included with a subscription;</li>
<li>subscribe for coaching, the monthly industry briefing, included events, and a posted copy of the Legacy Journal;</li>
<li>contact us.</li>
</ul>
<p>We may update, pause, or withdraw parts of the website or a service. If a paid booking or subscription cannot go ahead, we will tell you and, where appropriate, arrange a refund or another remedy required by law.</p>

<h2>Accounts</h2>
<p>You must give accurate information and keep your login details confidential. You are responsible for activity on your account. Tell us promptly if you think someone else has used it. We may suspend or close an account that is used unlawfully, abusively, or in breach of these terms.</p>

<h2>Bookings, coaching, and events</h2>
<p>Appointment times are offered subject to availability. A booking is confirmed when the website confirms it, and after payment where payment is required. Please arrive or join on time. If you need to change or cancel, contact us as soon as you can.</p>
<p>Coaching sessions included in a subscription are limited to the number stated on the subscription page for each subscription year. Unused sessions do not carry over unless we agree otherwise in writing.</p>
<p>Event places, including online events, are subject to the details shown on the event page. A subscriber may attend an included event without paying again. Anyone else must register and pay the stated price.</p>

<h2>Subscriptions and payments</h2>
<p>Subscription and program prices are shown before you pay. Payments are processed by Stripe. We do not store full card details.</p>
<p>A subscription renews according to the plan you buy, unless you cancel it. You can manage billing from the subscription page. Cancelling stops future renewals. Access continues until the end of the period already paid, unless we say otherwise.</p>
<p>The Legacy Journal is posted to the address you save. Please check that address carefully. After it is saved, contact us if it needs to change.</p>

<h2>Google Calendar</h2>
<p>The website owner may connect a Google Calendar so confirmed appointments are added to that calendar and busy times are blocked. This connection is made by the owner through Google’s permission screen. It is not required for visitors to book or use the public website.</p>
<p>Use of Google Calendar data is described in our <a href="/privacy">Privacy policy</a>. The owner can disconnect the calendar in the admin dashboard or through their Google Account.</p>

<h2>Acceptable use</h2>
<p>You must not misuse the website. This includes attempting to access another person’s account or data, interfering with the site’s security or availability, submitting false booking details, or using the site for unlawful purposes.</p>

<h2>Intellectual property</h2>
<p>The website content, including text, branding, and materials we provide, belongs to {{controller_name}} or its licensors. You may use the site for your own personal or business dealings with us. You may not copy or reuse our materials for other purposes without permission, except where the law allows it.</p>

<h2>Advice</h2>
<p>Information on this website is general. Coaching, programs, and conversations are professional services, but they are not a substitute for legal, tax, financial, or other regulated advice unless we have agreed that separately in writing.</p>

<h2>Liability</h2>
<p>We provide the website and services with reasonable care and skill. Nothing in these terms limits liability for death or personal injury caused by negligence, fraud, or any other liability that cannot be limited by law.</p>
<p>We are not liable for losses that were not reasonably foreseeable, or for losses caused by events outside our reasonable control. If you use the site as a consumer, your statutory rights are not affected.</p>

<h2>Privacy</h2>
<p>Our <a href="/privacy">Privacy policy</a> explains how we use personal information, including Google user data. Our <a href="/cookies">Cookie policy</a> explains the cookies used on this site.</p>

<h2>Changes to these terms</h2>
<p>We may update these terms from time to time. The latest version will always be published on this page. Continued use of the site after a change means you accept the updated terms.</p>

<h2>Governing law</h2>
<p>These terms are governed by the law of England and Wales. If you are a consumer, you may also have the right to bring proceedings in the courts of the part of the United Kingdom where you live.</p>

<h2>Contact</h2>
<p>Questions about these terms can be sent to {{privacy_contact_email}} or through the contact page.</p>
<p><em>Last updated: 23 December 2026.</em></p>
HTML;
    }

    private static function defaultCookiePolicyHtml(string $brand): string
    {
        return <<<HTML
<h2>About cookies</h2>
<p>Cookies are small text files stored on your device when you use websites. UK rules (PECR and UK GDPR) require us to tell you how we use cookies.</p>
<p>{$brand} uses <strong>only essential cookies</strong> needed to run the website securely. We do <strong>not</strong> use analytics, advertising, or social-media tracking cookies.</p>

<h2>Essential cookies we use</h2>
<table>
<thead>
<tr><th>Cookie</th><th>Purpose</th><th>Duration</th></tr>
</thead>
<tbody>
<tr>
<td>Session cookie (for example <code>laravel_session</code>)</td>
<td>Keeps you logged in and maintains your session securely.</td>
<td>Session / as configured by your browser</td>
</tr>
<tr>
<td><code>XSRF-TOKEN</code></td>
<td>Security cookie that helps protect forms and API requests from cross-site attacks.</td>
<td>Session</td>
</tr>
<tr>
<td>Stripe cookies (during checkout)</td>
<td>When you pay for a program or event, Stripe may set cookies to process your payment securely. See <a href="https://stripe.com/gb/cookie-settings" target="_blank" rel="noopener noreferrer">Stripe’s cookie information</a>.</td>
<td>As set by Stripe during payment</td>
</tr>
</tbody>
</table>

<h2>Cookie notice on this site</h2>
<p>Because we only use essential cookies, we show a short notice to explain this. We do not ask you to accept marketing or analytics cookies because we do not use them.</p>

<h2>How to control cookies</h2>
<p>You can block or delete cookies through your browser settings. If you disable essential cookies, parts of the site (such as logging in or completing a payment) may not work correctly.</p>

<h2>Questions</h2>
<p>For questions about cookies or your personal data, see our Privacy policy or contact us using the details given there.</p>
HTML;
    }
}
