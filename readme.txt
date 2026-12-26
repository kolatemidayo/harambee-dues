=== Harambee Dues – Membership Dues & Levies with Paystack, Flutterwave and Bank Transfer ===
Contributors: witiworld
Tags: membership dues, levies, paystack, flutterwave, association
Requires at least: 6.5
Tested up to: 6.9
Requires PHP: 7.4
Requires Plugins: harambee-donations
Stable tag: 1.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Collect membership dues and levies. See who has paid at a glance, let members pay online with a sign-in link, and send reminders in one click.

== Description ==

**Harambee Dues** helps associations, alumni groups, cooperatives, estates, professional bodies and church groups collect dues and levies on their own WordPress site, and always know who has paid.

Members don't need a password. They enter their email address, get a sign-in link, see what they owe and pay by **Paystack**, **Flutterwave** or **bank transfer**. The treasurer sees one clear list: paid, not paid, and transfers waiting to be confirmed.

It works with the free [Harambee Donations](https://wordpress.org/plugins/harambee-donations/) plugin, so you enter your payment details once and use them for donations, event tickets and dues.

= Made for =

* **Old students' and alumni associations:** annual dues, reunion levies, projects for the school.
* **Estates and residents' associations:** security, sanitation and development levies.
* **Cooperatives and professional bodies:** membership fees, annual subscriptions.
* **Church groups and societies:** men's and women's fellowships, choir and youth levies.
* **Clubs and community groups** of any size.

= What you get =

* **Who has paid, at a glance:** totals collected, members still to pay and transfers waiting, for each due, with search and filters.
* **Dues for everyone or for some groups:** e.g. ₦20,000 for full members and ₦5,000 for students.
* **Password-free member page:** members sign in with a link sent to their email (it works once, for 30 minutes) and stay signed in on their phone for 30 days.
* **Pay online or by transfer:** Paystack (card, bank transfer, USSD), Flutterwave, or bank transfer with a unique reference for every payment.
* **One-click confirmation:** when a transfer arrives, click “Money arrived – confirm” and the member gets a receipt.
* **Record cash, POS and cheques** so the list covers every payment, not only online ones.
* **Reminders in one click:** email everyone who hasn't paid a due, with a “Pay now” button. Nobody is reminded twice in three days.
* **Import members** from Excel or Google Sheets (CSV). Members already on the list are updated, not added twice.
* **Download the list (CSV)** for the treasurer, the auditors or the annual general meeting.
* **Receipts by email** for every payment, plus a copy to the treasurer.
* **Safe by design:** every online payment is checked with Paystack or Flutterwave (amount, currency and reference) before it counts, double payments are flagged, and the sign-in page never reveals who is a member.

== Installation ==

1. Install and activate the free **Harambee Donations** plugin, and turn on at least one way to pay under **Donations → Settings → Payments** (bank transfer, Paystack or Flutterwave).
2. Install and activate **Harambee Dues**. A **Pay your dues** page is created for you.
3. Go to **Dues → Members** and add your members, or import them from a CSV file.
4. Go to **Dues → Dues & levies** and create your first due.
5. Share the **Pay your dues** page with your members, or click **Remind everyone who hasn't paid**.

== Frequently Asked Questions ==

= Do members need an account or a password? =

No. They type the email address you have for them and get a sign-in link. That's all.

= What if a member has no email address? =

You can still add them and record their payments (cash, transfer, POS). They just can't pay online or get email reminders until you add an email address.

= Can a due apply to only some members? =

Yes. Give members a group (for example “Full member” or “Student”) and choose which groups pay each due.

= What happens if someone pays twice? =

The second payment is kept and marked as a duplicate, so you can decide whether to refund it.

= Can I use it without Paystack or Flutterwave? =

Yes. With bank transfer only, members see your account details and a unique reference, and you confirm the payment when it arrives.

= Where is the payment data stored? =

In your own WordPress database. Online payments are handled by Paystack or Flutterwave; card details never touch your site.

= What happens when I delete the plugin? =

Your members and payment records are kept, because they are financial records. Scheduled checks are removed.

== Screenshots ==

1. Who has paid: totals, transfers to confirm and one-click actions.
2. Members, with import from Excel or Google Sheets.
3. Creating a due for all members or some groups.
4. The member's page on a phone: sign in with an emailed link.

== Changelog ==

= 1.1.0 =
* New: balances. If a payment covers only part of a due, the member, the treasurer, receipts, reminders and the CSV all show what is paid and what is left.
* New: a member who chose bank transfer but hasn't sent the money can choose another way to pay.
* New: actions and filters for developers (due settings, amount to pay, recording a payment).
* Improved: a payment above what was owed is flagged for the treasurer.
* Fixed: a resent receipt shows the date of the payment.

= 1.0.1 =
* Security: the sign-in form is checked with a security token, and links are signed with the plugin's own secret. Members sign in once more after updating.

= 1.0.0 =
* First release: members and groups, dues and levies, password-free member page, Paystack, Flutterwave and bank transfer, one-click transfer confirmation, cash and POS records, reminders, CSV import and export, receipts, privacy export and erase.
