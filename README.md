# Harambee Dues – Membership Dues & Levies for WordPress (Paystack, Flutterwave, Bank Transfer)

Free WordPress plugin to **collect membership dues and levies** and always know **who has paid**. Members sign in with a **link sent to their email** (no password), see what they owe and pay by **Paystack**, **Flutterwave** or **bank transfer**. The treasurer gets one clear list: paid, not paid, and transfers waiting to be confirmed.

Built for alumni associations, estates, cooperatives, professional bodies, church groups and clubs in **Nigeria, Ghana, Kenya, South Africa** and across Africa.

**Website:** https://witiworld.ng/harambee-dues/ · Works with [Harambee Donations](https://github.com/kolatemidayo/harambee-donations)

<p>
<img src=".wordpress-org/member.jpg" width="240" alt="Member's dues page on a phone">
<img src=".wordpress-org/bank.jpg" width="240" alt="Bank transfer details with a unique reference">
</p>
<img src=".wordpress-org/treasurer.jpg" width="760" alt="Who has paid: totals, transfers to confirm and one-click actions">

## Features

- **Who has paid, at a glance:** amount collected, members still to pay and transfers waiting, per due, with search and filters.
- **Dues for everyone or some groups:** e.g. ₦20,000 for full members, ₦5,000 for students.
- **Password-free member page:** a single-use sign-in link by email (30 minutes), then signed in on that phone for 30 days. The sign-in form never reveals who is a member, and is rate limited.
- **Paystack and Flutterwave:** every payment is verified with the provider's API (amount, currency, reference) before it counts. Webhooks and an hourly re-check catch members who close the page early.
- **Bank transfer:** a unique reference for every payment; one click on “Money arrived – confirm” sends the receipt.
- **Cash, POS and cheques** recorded by the treasurer.
- **Reminders in one click** to everyone who hasn't paid (never twice in 3 days).
- **Import members** from Excel or Google Sheets (CSV); duplicates are updated, not added twice.
- **CSV export** for the treasurer, auditors or AGM; formula-safe cells.
- **Receipts** by email, plus a copy to the treasurer. Double payments are flagged, not lost.
- **Privacy:** WordPress personal-data export and erase; payment records kept without the member's name.
- Mobile-first, works with any theme, passes WordPress Plugin Check.

## Installation

1. Install and activate [Harambee Donations](https://github.com/kolatemidayo/harambee-donations) and turn on at least one payment method under **Donations → Settings → Payments**.
2. Download the latest release zip and upload it in **Plugins → Add New → Upload Plugin**. A **Pay your dues** page is created.
3. Add members under **Dues → Members** (or import a CSV: `Name, Email, Phone, Member no., Group`).
4. Create a due under **Dues → Dues & levies**, then share the page or click **Remind everyone who hasn't paid**.

## Shortcode

- `[harambee_dues]` – the members' sign-in and payment page

## Developer hooks

- `hmbd_paid` (action, payment ID) – a dues payment was confirmed
- `hmbd_capability` (filter) – who can manage dues (default `edit_others_posts`)

## Need it set up?

[WITIWORLD Solutions](https://witiworld.ng/) can set up Harambee Dues for your association, import your members and connect your payments. WhatsApp +234 802 293 0602.

## Licence

GPL-2.0-or-later.
