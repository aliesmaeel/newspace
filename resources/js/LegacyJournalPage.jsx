import React from "react";
import { Link } from "react-router-dom";

const PDF_URL = "/downloads/the-legacy-journal-2027-gift.pdf";
const CONTACT_EMAIL = "raouda@sakourfamilyenterprise.com";

const reflectionQuestions = [
    "Which traditions give us a real competitive advantage today?",
    "Which practices survive only because “we have always done it this way”?",
    "What does the next generation see that we may be missing?",
    "What must remain unchanged, and what must evolve?",
];

const restOfWeek = [
    {
        day: "Tuesday 5 January",
        title: "Where We Began",
        thought: "A family business that forgets its story becomes just another business.",
        question: "How would we tell our founding story in three sentences?",
    },
    {
        day: "Wednesday 6 January",
        title: "What We Own",
        thought: "Ownership is not only what you hold. It is what you are preparing to hand on.",
        question: "What does the family own, and who decides how it is used?",
    },
    {
        day: "Thursday 7 January",
        title: "The Name We Carry",
        thought: "Carrying the family name is an honour. Earning the right to lead is a separate task.",
        question: "Have we agreed, in writing, how future leaders will be chosen?",
    },
    {
        day: "Friday 8 January",
        title: "Beyond the Balance Sheet",
        thought: "A family business is remembered for what it gave, as much as for what it earned.",
        question: "Who, outside the family, would notice if our business disappeared?",
    },
    {
        day: "Saturday 9 and Sunday 10 January",
        title: "The Entrepreneurial Spark and Where Our Legacy Stands",
        thought: "The founder’s greatest gift was not the business. It was the courage to start one.",
        question: "Which component is our greatest strength, and which our weakest?",
    },
];

export function LegacyJournalPage({ Layout }) {
    return (
        <Layout>
            <div className="container journal-banner">
                <img
                    src="/assets/legacy-journal-desk.jpg"
                    alt="A leather-bound journal and fountain pen on a dark wooden desk"
                />
            </div>
            <section className="container section journal-hero">
                <div>
                    <p className="eyebrow">A gift · A taste of your first week</p>
                    <h1>The Legacy Journal 2027</h1>
                    <p className="journal-tagline">Legacy is what the next generation can carry.</p>
                    <p className="lead">By Raouda Sakour, Founder, SAKOUR Family Enterprise.</p>
                    <div className="hero-actions">
                        <a className="btn btn-primary" href={PDF_URL} download>
                            Download the PDF
                        </a>
                        <Link className="btn btn-ghost" to="/booking">
                            Book a 20-minute call
                        </Link>
                    </div>
                </div>
                <img className="journal-cover" src="/assets/legacy-journal-cover.png" alt="Cover of The Legacy Journal 2027" />
            </section>

            <div className="container journal-body">
                <article className="card journal-card">
                    <p className="eyebrow">Friday 1 January</p>
                    <h2>Welcome to the year of your legacy</h2>
                    <p className="journal-subtitle">A letter from Raouda Sakour</p>
                    <p>This journal is not a book to read. It is a place to decide.</p>
                    <p>
                        Every family business carries four things at once: what it has inherited, how it is led today, how ready the
                        next generation is, and the relationships that will carry it into new markets. Most families work on one of
                        these at a time. The families that endure learn to see how they connect.
                    </p>
                    <p>
                        For the next 52 weeks, this journal will give you one idea, one real dilemma and one decision each day. Each
                        week opens with a leadership lesson and a family business story from somewhere in the world. Each month moves
                        through four stages: Discover, Define, Align and Transform.
                    </p>
                    <p>
                        I ask only three things of you. Be honest on the page. Bring at least one conversation a week to your family
                        or your team. And come back to what you wrote.
                    </p>
                    <p>Legacy is what the next generation can carry. This year, let us make sure it is ready to be carried.</p>
                    <p className="journal-subtitle">Raouda Sakour, Founder, SAKOUR Family Enterprise</p>
                </article>

                <article className="card journal-card">
                    <p className="eyebrow">Week 1 · 4–10 January · Discover</p>
                    <h2>The legacy you hold today</h2>
                    <p>
                        This week maps your legacy as it is, not as you wish it were. Each day takes one lens. At the weekend you
                        place your family enterprise on the legacy matrix.
                    </p>
                    <p className="eyebrow journal-label">This week’s leadership lesson</p>
                    <h3>John C. Maxwell, the Law of Legacy</h3>
                    <p>
                        <strong>The lesson.</strong> In <em>The 21 Irrefutable Laws of Leadership</em>, Maxwell argues that a leader’s
                        lasting value is measured by succession. What matters is what keeps going, and who leads well, after that
                        leader steps away.
                    </p>
                    <p>
                        <strong>For the family enterprise.</strong> Succession is not the end of a leader’s work but its final test. A
                        founder who builds everything around themselves leaves a business that struggles to outlive them. A founder
                        who develops others leaves a legacy that grows.
                    </p>
                    <p>
                        <strong>Apply it this week.</strong> As you map each legacy component from Tuesday to the weekend, ask: would
                        this survive if I stepped back tomorrow?
                    </p>
                    <p>
                        <strong>The leadership question.</strong> Who am I developing to lead, and do they know it?
                    </p>
                    <p className="journal-callout">Name one person I will deliberately develop this month.</p>
                </article>

                <article className="card journal-card">
                    <p className="eyebrow">A family business story · Since 1897</p>
                    <h2>Wates Group, England</h2>
                    <p className="journal-subtitle">
                        Four generations on, how do you keep the family in a business that no longer needs the family to run it?
                    </p>
                    <p>
                        Wates began in 1897 as a house-building pioneer and became one of the UK’s leading privately owned
                        construction, development and property services groups. When profiled in 2021, it was wholly family-owned, led
                        by the fourth generation, with annual turnover of about £1.6 billion and 3,800 employees.
                    </p>
                    <p>
                        Non-family executives run the business day to day, while five family members sit on the board. Former chairman
                        Andrew Wates introduced a parallel planning approach to professionalise succession. The third generation saw
                        itself as owner-managers. The fourth chose a new identity: to be “good owners”, with the business as a force
                        for good.
                    </p>
                    <p>
                        The fifth-generation cousins have more choices than any generation before them. Instead of expecting lifelong
                        careers in the business, the family invites them to try it, accepts that some may join later in their careers,
                        and involves them early through the Wates Family Enterprise Trust, which supports communities, young people at
                        risk and better housing. Andy Wates argues that without its family culture, a family business would lose its
                        reason to exist.
                    </p>
                    <p>
                        <strong>Why this story matters this week.</strong> Maxwell’s Law of Legacy says a leader’s lasting value is
                        measured by what continues after them. Wates shows that succession can be a flexible path: the family stays at
                        the heart of the business as good owners, while others run it day to day.
                    </p>
                    <p className="journal-source">
                        Source: Wates Group profile in Empowering the future of family business (KPMG Private Enterprise and STEP
                        Project Global Consortium, 2021). Figures as reported at the time.
                    </p>
                    <p className="journal-callout">
                        <strong>Reflect.</strong> What would “good ownership” mean in our family?
                    </p>
                </article>

                <article className="card journal-card">
                    <p className="eyebrow">Monday 4 January</p>
                    <h2>The Legacy Paradox</h2>
                    <p className="journal-subtitle">What should you preserve, and what must you change?</p>
                    <p className="journal-callout">
                        <strong>The Thought.</strong> Your history explains where the business came from. It should not decide where the
                        business must go.
                    </p>
                    <p>
                        <strong>The Insight.</strong> Legacy is an asset when it supplies identity, inspiration and innovation. It turns
                        into a constraint when tradition blocks change, and it can divide generations who want different things.
                    </p>
                    <p>
                        <strong>The Challenge.</strong> A significant market disruption arrives. The founder wants to protect the proven
                        model. The next generation believes transformation is essential. Both are acting out of loyalty to the
                        business.
                    </p>
                    <h3>Your Reflection</h3>
                    <ul>
                        {reflectionQuestions.map((question) => (
                            <li key={question}>{question}</li>
                        ))}
                    </ul>

                    <h3 className="journal-label">Three Generations, One Question</h3>
                    <ul>
                        <li>
                            <em>Founder:</em> Am I protecting the legacy, or protecting my control?
                        </li>
                        <li>
                            <em>CEO:</em> Is our business model ready for the next decade?
                        </li>
                        <li>
                            <em>Next generation:</em> Do I understand the legacy I am inheriting well enough to change it?
                        </li>
                    </ul>
                    <p>
                        <strong>The Conversation.</strong> Ask one family member from another generation: “What is the one thing about
                        our business you would never change?”
                    </p>
                    <p>
                        <strong>Your Decision.</strong> Name one issue you need to raise with your family or leadership team.
                    </p>
                </article>

                <article className="card journal-card">
                    <h2>The rest of your week</h2>
                    {restOfWeek.map((entry) => (
                        <div className="journal-day" key={entry.day}>
                            <p className="eyebrow">{entry.day}</p>
                            <h3>{entry.title}</h3>
                            <p>{entry.thought}</p>
                            <p className="journal-subtitle">{entry.question}</p>
                        </div>
                    ))}
                </article>

                <article className="card cta-card">
                    <h3>Would you like the full journal, or your own family’s story in it?</h3>
                    <p>Book a 20-minute call by Wednesday 13 January 2027.</p>
                    <Link className="btn btn-primary" to="/booking">
                        Book a call
                    </Link>
                    <p>
                        Or write to{" "}
                        <a className="gold-link" href={`mailto:${CONTACT_EMAIL}`}>
                            {CONTACT_EMAIL}
                        </a>
                    </p>
                </article>

                <p className="journal-source">
                    The leadership lesson discusses a principle from John C. Maxwell’s The 21 Irrefutable Laws of Leadership, in our
                    own words. Research: KPMG Private Enterprise and the STEP Project Global Consortium. The Wates family did not pay
                    for its story, and its inclusion does not mean it endorses this journal. © 2027 SAKOUR Family Enterprise.
                </p>
            </div>
        </Layout>
    );
}
