# Data handling, classification and retention

Companion to `sp-api-security-controls.md`. That document answers Amazon's
questions; this one is the underlying policy, and states which data exists,
where it lives, who controls it, and how long it stays.

Last reviewed: 3 December 2026 (support access added); processing record rewritten
24 December 2026. Reviewed every six months with the incident
response plan — see `schedule.md`.

---

## The distinction this policy turns on

Two different systems are involved, and conflating them is what makes most
answers to a security questionnaire wrong:

| | IntelliPresta systems | The merchant's PrestaShop |
|---|---|---|
| What it is | The website and the OAuth relay | The merchant's own shop, on their own hosting |
| Operated by | IntelliPresta | The merchant |
| Amazon Information held | **None** | Their own orders, imported from Amazon |
| Controller | — | The merchant |

The module is software the merchant installs and runs. IntelliPresta does not
host it, has no standing access to it, and receives no copy of what it
processes. The one way we come into contact with a merchant's data is support
the merchant asks for - see "Support access" below. The relay
exchanges an OAuth code for a token and returns it; it has no database and
keeps no session.

One exception, added in module 1.5.0 and deliberately narrow. A merchant whose
hosting has no crontab may ask our scheduler to call their shop on a timer.
Doing so stores two things on the relay: the shop's cron URL and its cron
token. That token can start a sync on that shop, so the registry is treated as
a credential store - outside the web root, 0600, written atomically. It is
opt-in, shown as a choice with its trade-offs on the screen where it is made,
and removed when the merchant switches back.

It holds no Amazon Information. The relay asks a shop to run its own schedule;
the shop talks to Amazon itself, and no order, buyer or product data passes
through us.

Everything below therefore splits into what we hold (almost nothing) and what
the software we publish causes the merchant to hold (their own customer data,
under their own control).

## Classification

| Class | Examples | Where it lives | Handling |
|---|---|---|---|
| **Secret** | LWA client secret, master encryption key, account passwords, SSH private key | Relay `config.php` (encrypted), key file outside the web root at 0600, password manager | Never in source, never in documentation, never in logs. Encrypted at rest. LWA client secret rotated every 180 days (Amazon's rule), the others annually; all at once on suspicion |
| **Merchant credential** | Refresh token | The merchant's own PrestaShop configuration, encrypted from version 1.7.0 | Passes through the relay in a POST body; not logged, not stored. The relay keeps a SHA-256 hash of the tokens of shops that sign their requests |
| **Buyer PII** | Buyer and recipient name, buyer e-mail, delivery and invoice address, phone numbers, buyer messages | The merchant's PrestaShop database only | Never transmitted to IntelliPresta. See Retention |
| **Operational** | Relay access log lines: path, status, client address, user agent | Monthly archives outside the web root at 0600 | Retained 12 months, then deleted. Contains no Amazon Information |
| **Public** | Module source, documentation, website | Repository, website | — |

Request bodies are not logged by the web server, which is why the operational
class stays free of the credential class rather than merely being assumed to.

## Processing record

Record of processing activities (ROPA). Last updated: 24 December 2026.

| | |
|---|---|
| Controller | The merchant who installs the module, for the buyer data in their shop |
| Software provider | IntelliPresta (Tehran Alishov, founder), support@intellipresta.com |
| People concerned | Buyers and recipients of the merchant's Amazon orders |
| Where it is stored | The merchant's own server, in the country the merchant chose |
| Recipients | Amazon; the merchant's staff; the carrier and other parties the merchant engages |
| Protection | TLS in transit; access through PrestaShop's employee permissions; Amazon tokens and report files encrypted (1.7.0 and later) |

### Every buyer data field

| Field | Where it comes from | Used for | Kept in |
|---|---|---|---|
| Buyer name | Orders API; order report | Customer record, invoice | Module order table; PrestaShop customer and address |
| Buyer e-mail (Amazon's anonymised relay address) | Orders API | Customer record, order messages | Module order table; PrestaShop customer |
| Recipient name | Order report | Delivery address, shipping label made by the merchant | Module order table; PrestaShop address |
| Delivery address: lines 1 to 3, city, state or region, postcode, country | Orders API with a Restricted Data Token; order report | Delivery | Module order table; PrestaShop address |
| Buyer phone number | Order report, used only when the report has no recipient phone | Delivery, contact by the carrier | Module order table; PrestaShop address |
| Recipient phone number | Orders API; order report | Delivery, contact by the carrier | Module order table; PrestaShop address |
| Billing name and address | Not received separately from Amazon. PrestaShop needs an invoice address, so the module uses the recipient's name and the delivery address for it | Invoice | PrestaShop address; the invoice made by PrestaShop |
| VAT invoice (contains the invoice name and address) | Made by the merchant's PrestaShop | Sent to Amazon, if the merchant switches invoice upload on | PrestaShop; Amazon |
| Messages from buyers (free text, may contain personal data) | The merchant's own mailbox, if the merchant connects it | Answering the buyer | PrestaShop customer service |
| Raw order record as Amazon sent it (contains the fields above when Amazon returns them) | Orders API | Refunds and support | Module order table |
| Order report file (contains every column Amazon puts in it) | Reports API, or uploaded by the merchant | Filling in the fields above | Encrypted file on the merchant's server |

Amazon order number, items, amounts, taxes and dates are also processed. They do
not identify a buyer on their own.

### Purposes

| Purpose | Data | Source | Destination | Basis | Kept for |
|---|---|---|---|---|---|
| Import Amazon orders into PrestaShop | Order, items, buyer name and e-mail, recipient name, delivery address, phone | Amazon | Merchant's PrestaShop database | Necessary to fulfil the buyer's order | Module copy: 30 days by default (see Retention) |
| Invoicing | Name and address used for the invoice, amounts, tax | Merchant's PrestaShop | Invoice in the shop; Amazon, if upload is on | Legal obligation of the merchant | As the merchant's tax law requires |
| Buyer messaging | Relay e-mail address, message text | Merchant's mailbox; merchant | PrestaShop customer service; Amazon | Necessary to service the order | Set by the merchant |

**No processing occurs on IntelliPresta systems.** The relay's only processing
is a token exchange, which involves no Amazon Information.

Buyer PII is retrieved with a Restricted Data Token, not with the ordinary
access token, so the elevated grant is scoped to the call that needs it rather
than held open.

The module offers an **anonymised customer** setting, which creates the
PrestaShop customer under an anonymised address rather than the buyer's real
one where Amazon permits it — so a merchant who does not need buyer identity
in their shop can avoid holding it at all.

## Retention

**IntelliPresta systems.** No Amazon Information is held, so none is retained.
Relay access logs are retained 12 months and pruned automatically.

**The merchant's PrestaShop.** Imported order data persists in the merchant's
database. The merchant is the controller: it is their shop, their hosting and
their legal obligation, and PrestaShop's own GDPR tooling operates on it.

**The module's imported copy is deleted automatically.** The Data Protection
Policy caps retention of buyer personal data at 30 days after delivery, except
where a law obliges the merchant to keep it. `AmazonPiiPurger` clears the buyer
name, e-mail, street, city, region, postcode, phone and the stored raw Amazon
payload from the module's order table once an order is in a finished state and
older than the retention window. The window defaults to 30 days and is
configurable between 1 and 365.

It runs after every order import as well as from its own cron entry, so a
merchant who never schedules the extra job is still compliant as long as orders
are importing. Each cleared row is stamped with `pii_purged_at`, which is the
evidence that the control actually ran.

Report files the merchant downloaded are deleted after the same window (from
version 1.7.0), and all of them on uninstall.

What survives is what carries no identifying value and what the merchant needs
to keep: Amazon order id, dates, status, totals, tax, fees, marketplace and
destination country. The country stays because it determines the VAT treatment
the merchant must be able to justify afterwards.

**The anchor date is the purchase date, not delivery.** Amazon does not return a
delivery date on the order record. Purchase is necessarily on or before
dispatch, and so before delivery, which makes the effective window at least as
strict as the policy requires and never looser. Only finished orders are
touched, so nothing is stripped from an order still being fulfilled.

**PrestaShop's own customer and address records are a separate question, and the
module leaves them alone by default.** A PrestaShop invoice is rendered from the
stored address, so anonymising it alters documents the merchant may be legally
obliged to keep - and that obligation is precisely the exception the policy
allows. A merchant who has taken their own advice can switch it on, and even
then a customer is anonymised only when every order they have is an Amazon order
already cleared: someone who also buys directly from the shop is never touched,
because that relationship is not Amazon's data.

## Support access

Added 3 December 2026, because support work had started and this policy did
not mention it.

**What happens.** A merchant who wants help can give the operator an account in
their own PrestaShop back office. That account shows what the merchant's own
staff see, which can include imported Amazon orders. The module is installed,
configured and checked there. Nothing is exported to our systems.

**Rules from 3 December 2026:**

- Access is given by the merchant, with an account of its own that they can
  switch off at any time. We ask them to switch it off when the work is done.
- It is used for the task the merchant asked for, and for nothing else.
- Buyer names, addresses, phone numbers and e-mail addresses are not copied
  into notes, tickets, the repository or test data. Orders are referred to by
  Amazon order number.
- Merchants are asked to black out buyer details in screenshots. One that
  arrives with them is deleted as soon as it has been read.
- Buyer details are not given to an AI assistant.
- Login details are never stored in the repository or in notes.

**What had happened before these rules.** Between 12 November and 2 December
2026 the operator worked in one merchant's back office, using an AI assistant
(Claude, by Anthropic) to do it. On 30 November the merchant sent a screenshot
of one Amazon order showing the buyer's name, address and phone number, and it
was opened in that assistant. The working copy was deleted on 3 December; the
conversation it was part of is still held in the operator's account. It is
recorded here because the statement below was not accurate while that was
going on.

## Requests from buyers and other people

The rights to access, correct, delete, and restrict or stop processing are in the
published privacy policy, section 9. How each one is carried out:

| Request | Data in a merchant's shop (merchant decides) | Data IntelliPresta holds (support messages, scheduler registration) |
|---|---|---|
| Access | PrestaShop's GDPR module exports the customer's data | We send a copy |
| Correction | The merchant edits the customer or address | We correct it |
| Deletion | The merchant erases the customer with PrestaShop's GDPR tools; the module's own copy is cleared by the automatic clean-up | We delete it |
| Restrict or stop processing | The merchant stops using the record: the customer account is disabled and the order is taken out of further handling, except what the law requires | We stop using it, and keep it only if the person asks or the law requires |

Requests to IntelliPresta go to support@intellipresta.com and are answered within
30 days. A request about an order in a merchant's shop is passed on: the person is
told which shop to contact.

## Sharing

The software shares Amazon Information with **no outside party**. The exception
on our side is the support case recorded above. There are no
sub-processors, no analytics on any page that handles it, no third-party
error-reporting service, and no external system that receives it. The only
external destination in the processing record is Amazon itself.

## Disposal

- Relay log archives: deleted automatically past 12 months
- Secrets: rotated and superseded; the previous value is invalidated at Amazon,
  which is what makes it unusable rather than merely deleted
- Development install: holds test data only, never merchant or buyer data
- On module uninstall: the module's tables are dropped from the merchant's
  database

## Testing

Development and testing use a local PrestaShop install with synthetic products
and orders. **Production buyer data is never copied into it.** `live-verify.php`
runs read-only checks against the real SP-API and creates, updates and deletes
nothing; it is CLI-only and refuses to answer over HTTP.

## Published privacy policy

The public statement of what the software collects and why is at
<https://intellipresta.com/privacy.html>.
