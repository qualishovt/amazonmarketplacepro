# IntelliPresta Information Security Policy

| | |
|---|---|
| Version | 1.2 |
| Effective | 24 December 2026 (first version: 9 December 2026) |
| Owner and approver | Tehran Alishov, founder and sole operator |
| Review | At least every 12 months, after any incident, and after any major change to hosting or tooling |
| Next review due | 9 December 2027 |

This policy brings together the rules IntelliPresta follows. Detailed procedures
are in the companion documents, which are part of this policy:

| Document | Covers |
|---|---|
| `sp-api-security-controls.md` | Scope, network protection, encryption, logging, credentials, vulnerability management |
| `data-handling.md` | Classification, processing record (ROPA), retention, deletion, support access, sharing |
| `incident-response.md` | Incident response plan |
| `change-management.md` | Change, release and patch process |
| `vulnerability-management.md` | Scans, penetration test, findings register |
| `schedule.md` | Every recurring task, its due date and the review log |

---

## 1. Scope and organisation

IntelliPresta publishes PrestaShop modules, among them Amazon Marketplace Pro.
The module runs inside each merchant's own PrestaShop installation, on the
merchant's hosting. Amazon Information travels between the merchant's server and
Amazon and is stored only in the merchant's database. The merchant is the data
controller for their shop.

IntelliPresta operates:

- the website `intellipresta.com`;
- the OAuth relay `intellipresta.com/spapi/`, which completes Amazon
  authorisation and exchanges refresh tokens for access tokens; it holds no
  Amazon Information;
- the developer workstation and the accounts that administer the above.

These are the in-scope systems. IntelliPresta is one person, the founder, with
no employees and no subcontractors. Every role in this policy (owner,
approver, administrator, incident manager) is held by that person.

## 2. Risk management

A risk assessment is done at least once a year and after any major change. It is
recorded in section 17 of this policy. Senior management review is the founder's
review; it is recorded with the date in the review table at the end.

## 3. Information classification and handling

Data is classed as Secret, Merchant credential, Buyer PII, Operational or
Public. Handling rules for each class are in `data-handling.md`.

Rules that apply everywhere:

- Amazon Information is used only to provide the module's functions to the
  merchant who authorised it.
- Buyer PII is used only for fulfilment and legal or tax obligations. It is
  never used for marketing, profiling or analytics, and never aggregated across
  merchants.
- No Amazon Information is sold, shared with or disclosed to third parties.
- No insights about Amazon's business are created or published from SP-API data.
- No external services that vend Amazon information are used.

## 4. Acceptable use

The in-scope systems and accounts are used only for IntelliPresta business. The
following are prohibited and are refused as customer requests:

- brushing, fake reviews, review manipulation;
- features that help a merchant infringe intellectual property or violate their
  agreements with Amazon;
- circumventing Amazon's API restrictions, throttling or access controls;
- requesting or accepting a merchant's Seller Central password or access keys.
  Merchants authorise the application through Amazon's own consent flow.

**Suspected violations.** If we suspect that a merchant is violating their
agreements with Amazon, we stop supporting that use, notify Amazon at
spapi-abuse@amazon.com, and revoke the merchant's access to our relay, which
stops the application for that merchant.

## 5. Asset management

The asset inventory is in section 16. It is reviewed every three months. Only
supported software is used: systems that reach end of life are replaced.

## 6. Access management and least privilege

- One named account per person per system; no shared or generic accounts.
- The founder is the only person with access to any in-scope system.
- Access is granted only where a task needs it.
- Access is reviewed every three months and recorded in section 18. Access of a
  person who leaves or changes role is removed within 24 hours.
- Programmatic credentials (LWA client secret, SSH key) are revoked when no
  longer needed and immediately on suspected compromise.
- Accounts lock after 10 or fewer failed sign-in attempts (provider controls).
- Amazon Information is not stored on personal devices.

**Merchant back-office accounts for support** are given by the merchant, used
only for the requested task, and switched off by the merchant afterwards. The
rules are in `data-handling.md`, "Support access".

## 7. Credentials and authentication

The password and MFA rules are in `sp-api-security-controls.md` section 7:

- passwords of at least 12 characters, generated randomly by a password manager;
- no part of the user's name in a password;
- 1-day minimum age, 365-day maximum age, no reuse of the last 10 passwords;
- two-factor authentication on every in-scope account;
- shell access by SSH key only.

API secrets are encrypted at rest and never hard-coded in source.

## 8. Cryptography

- Data in transit: TLS 1.2 or higher. HTTPS is enforced with HSTS on the website
  and the relay.
- Secrets at rest: AES-256-CBC with HMAC-SHA256 (encrypt-then-MAC). The key is
  stored outside the web root at mode 0600.

## 9. System hardening and configuration

Configuration baselines are kept in the repository:

- `.htaccess` deny rules for configuration and secret files;
- security headers;
- HTTPS redirect.

Changes follow `change-management.md`. Platform patching on the shared host is
done by the hosting provider. The workstation installs Windows and application
updates automatically.

### Unauthorised software

Installing or running unauthorised software on an in-scope system is
prohibited. Software is authorised only when all of these are true:

- it is needed for IntelliPresta's work or for running the device;
- it comes from the publisher's own site, the Microsoft Store or an official
  package source;
- its publisher still supports it with security updates;
- it is properly licensed;
- the founder has approved it.

Never allowed: pirated or cracked software and key generators; software past
its end of support; remote-control tools that let another person connect
unattended; browser extensions that read page content without a business need;
any tool that would copy Amazon Information to a third party.

**On the workstation:**

- only the founder's account is an administrator. Every other account is a
  standard user: an installation for the whole computer started there stops until
  the administrator password is entered, and only the founder has it;
- User Account Control asks before an installation, and Microsoft Defender scans
  in real time and blocks potentially unwanted applications;
- a remote-control tool may be used only in a session the founder starts and
  watches, and is closed afterwards.

**On the hosting account:**

- only sites and applications the founder has approved may run there; one-click
  application installers are not used without that approval;
- applications no longer needed are removed;
- a file in the relay directory that is not in the repository is treated as a
  possible incident;
- system packages belong to the hosting provider; the account cannot install any.

**Review:** the installed software is compared with these rules every three
months, with the asset review. Unauthorised software is removed at once,
software past its end of support within 7 days. The result is recorded in
section 22.

## 10. Secure development (SDLC)

- **Secure coding:** OWASP guidance; parameterised or escaped SQL; escaped
  output; no `eval`, no `unserialize` of external input; TLS verification never
  disabled.
- **Environments:** development and testing happen on a local PrestaShop install
  with synthetic data. Production data is never copied into it.
- **Static analysis (SAST):** `tools/security-scan.php` runs before every
  release and blocks it on any error. Semgrep with the OWASP Top 10, PHP and
  secrets rule sets runs at least every 6 months and after major changes.
- **Dynamic testing (DAST):** OWASP ZAP against the website and relay every 30
  days; an independent penetration test every year.
- **Dependencies (SCA):** no third-party code is bundled. There is no Composer or
  npm dependency tree. Trivy confirms this at least every 6 months, and any
  component added later is scanned before release.
- **Remediation:** critical findings within 7 days, high within 30 days, and
  always before release. No release goes out with an open critical or high
  finding.
- **Secrets:** never in source code and never committed. On the relay they are
  encrypted (AES-256-CBC with HMAC-SHA256) with a key kept outside the web root;
  in the module, the merchant's Amazon tokens are encrypted in the shop
  database.

## 11. Logging and monitoring

Covered in `sp-api-security-controls.md` section 5:

- relay logs of both relays are collected daily into one archive outside the
  web root (mode 0600) and kept for 12 months;
- query strings are removed, so the logs hold no codes, tokens or PII;
- the daily run e-mails an alert when a protected file is served or one address
  collects 50 or more refused requests; a weekly integrity check e-mails an
  alert when a secret is no longer encrypted;
- logs are reviewed every two weeks, and each review is recorded in `schedule.md`.

## 12. Anti-malware and endpoint security

- **Workstation:**
  - Microsoft Defender, with real-time protection, automatic updates and tamper
    protection on;
  - a password-protected screen saver locks the screen after 10 minutes;
  - Windows updates install automatically.
- **Hosting:** Imunify360 real-time malware scanning, with ClamAV on demand.

## 13. Mobile devices, BYOD and removable media

- Merchant back offices, Seller Central and the Solution Provider Portal are
  opened only on the encrypted workstation, never on a phone.
- The founder's phone receives e-mail, so merchant messages can be read there.
  Replies are written on the workstation. A message or screenshot containing
  buyer details is deleted after reading. The phone has device encryption, a
  passcode and screen lock, and the mail account has 2-Step Verification.
- Amazon Information is not copied to USB drives or other removable media.
- The developer workstation holds no Amazon Information. Development uses
  synthetic data only.

## 14. Data loss prevention

Amazon Information is kept off IntelliPresta systems by design: the module
sends it only between the merchant's server and Amazon. The controls are:

- no Amazon Information is stored on the relay or the workstation;
- logs are filtered so that e-mail addresses are removed;
- buyer details are never copied into notes, tickets, the repository, test data
  or an AI assistant;
- screenshots containing buyer details are deleted after reading;
- there is no file sharing of Amazon Information.

There is no DLP product; with no Amazon Information held, there is nothing for
one to watch.

## 15. Physical security

There are no IntelliPresta premises or servers. The servers are in the hosting
provider's data centre, under its physical controls. The workstation is used at
the founder's home office and is locked when unattended.

## 16. Asset inventory

Reviewed: 24 December 2026. Next review: 24 March 2027. Previous review: 9 December
2026.

| Asset | Type | Purpose | Access to Amazon Information |
|---|---|---|---|
| Developer workstation (Windows 11 Home) | Hardware | Development, administration | None stored. Support sessions in merchants' back offices are viewed in the browser |
| Founder's phone | Hardware | E-mail | Merchant messages can be read there (section 13) |
| Shared hosting account (A2 Hosting, CloudLinux, cPanel) | Hosting | Website, relay, demo shops | None stored |
| OAuth relay (`intellipresta.com/spapi/`) | Application (PHP) | Amazon authorisation and token exchange | Tokens pass through in memory; nothing stored |
| Website (`intellipresta.com`) | Application (static) | Information, privacy policy | None |
| Demo shops on the hosting account | Application (PrestaShop) | Product demonstration | None; made-up data |
| eBay relay, sign-in service and scheduler for other IntelliPresta modules | Application (PHP) | Services for modules that do not use Amazon | None |
| Other sites on the hosting account (`pentoza.com` and small test pages) | Application | Other sites of the founder, not part of the Amazon service | None |
| Source repository (GitHub) | SaaS | Source code, documentation | None |
| Password manager | SaaS | Credentials | None |
| Amazon Solution Provider Portal and Seller Central accounts | SaaS | Application registration | Own account only |
| Google account (e-mail) | SaaS | Communication with Amazon and merchants | Merchant messages; buyer details are not requested |
| Amazon Marketplace Pro module 1.7.1 | Software product | Runs in merchants' shops | Processes the merchant's own data on the merchant's server |

### Status against the baseline

Each asset that can access Amazon Information, or that protects or delivers the
service, is checked against its baseline every three months, with the inventory
review. Demo shops and other sites have no access to Amazon Information and are
listed in the inventory only. "Deviation" means the asset does not fully meet the baseline;
the deviation and its deadline are written in the table.

| Asset | Baseline | Status | Last check |
|---|---|---|---|
| Developer workstation | Supported Windows with automatic updates; device encryption; Defender real-time and tamper protection; firewall on; screen lock after 10 minutes; password rules (12 characters, complexity, 1 to 365 days, last 10 remembered) and lockout after 10 failed attempts; one administrator; only authorised, supported software (section 9) | Windows 11 Home 26H2, last security update 11 Dec 2026: meets. Encryption, Defender (signatures of 24 Dec 2026), firewall, screen lock and administrators: meet. Software: unsupported programs removed or updated the same day (section 22). AnyDesk unattended access was found on and was turned off the same day. Windows password rules and lockout were not set and were turned on the same day. No open deviation | 24 Dec 2026 |
| OAuth relay | Protected files and the directory index answer 403; `token.php` answers 405 to GET, `callback.php` 400, `login.php` 200; HTTPS redirect; HSTS, CSP, X-Frame-Options, nosniff and cross-origin headers present | Meets. Program files compared with the repository by checksum: all match | 24 Dec 2026 |
| OAuth relay secrets | Both LWA secrets encrypted; key outside the web root, mode 0600; rotated within 180 days | Meets; rotated 22 Dec 2026 | 22 Dec 2026 |
| Shared hosting account | One SSH key; no extra FTP accounts; only mailboxes in use; two-factor authentication; ModSecurity on for every domain; Imunify360 Proactive Defense on | Meets. Accounts and access checked 22 Dec 2026. On 24 Dec 2026 Proactive Defense was found disabled and was switched to Kill Mode the same day | 24 Dec 2026 |
| Website | HTTPS redirect; security headers; monthly OWASP ZAP scan with no open critical, high or medium finding | Meets | 22 Dec 2026 |
| Source repository | Founder is the only collaborator; no secrets in the code | Meets | 24 Dec 2026 |
| Founder's phone | Device encryption; passcode and screen lock; no Seller Central or merchant back office opened on it | Meets, confirmed by the founder | 24 Dec 2026 |
| Google account (e-mail) | 2-Step Verification on | Meets | 9 Dec 2026 |
| Amazon portals | Founder is the only user; two-step verification | Meets | 22 Dec 2026 |
| Amazon Marketplace Pro module | Release scan, Semgrep and Trivy without open findings | Meets (version 1.7.1) | 22 Dec 2026 |

## 17. Business continuity, backup and disaster recovery

- **What is backed up:**
  - the hosting account, daily by JetBackup, incrementally, to an off-site
    destination over SSH, keeping about 30 daily restore points;
  - the source code, in the hosted Git repository on separate infrastructure;
  - the encryption key, in the password manager.
- **Amazon Information:** none is held, so none is backed up.
- **RPO and RTO:** the RPO is effectively zero, because the code is committed on
  every change. The RTO for the relay is under 1 hour (redeploy plus one
  configuration file).
- **Restore testing:** a restore is tested at least once a year. It has been
  exercised in practice (see `sp-api-security-controls.md` section 4).

## 18. Third-party risk management

Before a third party is given any access, it is assessed against Amazon's
requirements, and each assessment is recorded here. It is repeated every year.

| Third party | What it does for us | Access to Amazon Information | Assessment |
|---|---|---|---|
| A2 Hosting | Shared hosting for website and relay | None stored | Controls confirmed in writing 1 Sep 2026 (firewall, ModSecurity WAF, Imunify360 IDS/IPS and anti-malware, CageFS isolation, JetBackup). Re-assess by 1 Sep 2027 |
| GitHub | Source repository | None | Two-factor authentication on the account; no Amazon Information in the repository. Re-assess by 9 Dec 2027 |

No subcontractor has access to Amazon Information.

## 19. Security awareness and training

The founder completes data protection and security training at least once a
year:

- handling of Amazon Information and PII under Amazon's Data Protection Policy
  and Acceptable Use Policy;
- phishing and social engineering;
- incident identification and reporting.

Each completion is recorded in section 22. The topics of each training are listed
in `training-outline.md`.

## 20. Organisational change notification

Amazon is told through SP-API Solution Provider Support
(https://developer.amazonservices.com/support) within 30 days of any change that
affects security controls or Amazon Information handling, for example:

- a new hosting provider or data location;
- a new subcontractor;
- a merger or acquisition;
- a major infrastructure change.

The founder is responsible for sending the notification.

### Planned projects, next 12 months

Significant IT and information security projects planned for the next 12 months
are listed here. The list is reviewed every six months and whenever a project is
added.

Last reviewed: 24 December 2026.

| Project | Planned for | Effect on the control environment and Amazon Information |
|---|---|---|
| Amazon integration app for Shopify, under the same developer profile | Expected ready by 31 December 2026; not used with restricted roles before Amazon confirms how it is assessed | New infrastructure: a cloud server managed by IntelliPresta. Unlike the PrestaShop module, which runs on the merchant's own server, this app would process Amazon Information on a system IntelliPresta operates. That brings requirements that do not apply today: encryption of Amazon Information at rest, database access control, network segmentation, backups, 30-day deletion of buyer data, and logging and monitoring of that server. It needs its own risk assessment and penetration test |

The Shopify app does not change the PrestaShop module, the OAuth relay or their
controls. No other significant IT or security project is planned. Before the app
handles Amazon Information, this policy, the asset inventory, the network diagram
and the processing record are updated and Amazon is notified. Amazon was first
told of the project in case 23914842611 on 19 December 2026.

## 21. AI use

The module has no AI or ML features and sends no Amazon Information to an AI
service. Amazon Information is never used to train or improve any model. The
operator uses an AI coding assistant for development; buyer details are not
given to it (rule from 3 December 2026; see `data-handling.md`).

## 22. Records

### Risk assessment — 9 December 2026

| Risk | Likelihood | Impact | Treatment |
|---|---|---|---|
| Compromise of the hosting account | Low | High | 2FA, SSH key only, random passwords, provider IDS/WAF |
| Disclosure of the LWA client secret | Low | High | Encrypted at rest, key outside the web root, weekly integrity check, rotation |
| Compromise of the source repository | Low | High | 2FA, release scan, history reviewed before release |
| Buyer data exposed during support | Medium | Medium | Support access rules of 3 December 2026 |
| Single person unavailable | Medium | Medium | Documented procedures; backups; Amazon's own revocation |

### Access review

| Date | Systems reviewed | Users | Changes | Reviewer |
|---|---|---|---|---|
| 1 Sep 2026 | Hosting, SSH keys | 1 (founder) | 3 stale SSH keys removed | Tehran Alishov |
| 9 Dec 2026 | Planned: hosting, SSH keys, GitHub, Amazon portals, password manager, merchant support accounts | 1 (founder) | Not completed that day; done on 22 Dec 2026, next row | Tehran Alishov |
| 22 Dec 2026 | Hosting account (SSH keys, FTP accounts, mailboxes), GitHub repository, Seller Central and Solution Provider Portal | 1 (founder) | 1 SSH key, 1 FTP account plus cPanel's built-in log account, GitHub: founder only, Amazon portals: founder only. Unused mailbox qurban@intellipresta.com deleted; passwords of admin@, office@, support@ changed (finding 37) | Tehran Alishov |

### Software review

| Date | System | Result | Reviewer |
|---|---|---|---|
| 24 Dec 2026 | Developer workstation | Installed programs compared with the rules; licences not checked. Past end of support: Microsoft Silverlight, .NET runtime 6.0.13, Google Backup and Sync, LibreOffice 7.3. Outdated: 7-Zip 19.00. .NET runtime 8.0.23 also past end of support. Remote-control tools with a background service: AnyDesk, UltraViewer. Done the same day: Silverlight, both .NET runtimes, Backup and Sync and UltraViewer uninstalled; LibreOffice updated to 26.8.4 and 7-Zip to 26.06; AnyDesk kept, its unattended access turned off and the password removed. One unused standard user account removed | Tehran Alishov |

### Training

| Date | Training | Completed by |
|---|---|---|
| 9 Dec 2026 | Amazon SP-API Security & Compliance Essentials (YouTube playlist) and Data Security Assessment walk-through | Tehran Alishov |
| 24 Dec 2026 | Amazon Cybersecurity Awareness Training (phishing, social engineering, protecting information, reporting security events); certificate kept | Tehran Alishov |

### Policy reviews

| Date | Version | Change | Approved by |
|---|---|---|---|
| 9 Dec 2026 | 1.0 | First consolidated policy | Tehran Alishov |
| 24 Dec 2026 | 1.2 | Unauthorised software (section 9), asset status against baseline (16), planned projects (20) | Tehran Alishov |
| 22 Dec 2026 | 1.1 | SDLC: Semgrep, Trivy, independent penetration test, module tokens encrypted. Logging: daily alerts | Tehran Alishov |
