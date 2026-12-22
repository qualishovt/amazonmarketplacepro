# IntelliPresta Information Security Policy

| | |
|---|---|
| Version | 1.1 |
| Effective | 9 December 2026 |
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

Reviewed: 9 December 2026. Next review: 9 March 2027.

| Asset | Type | Purpose | Access to Amazon Information | Status |
|---|---|---|---|---|
| Developer workstation (Windows 11 Home) | Hardware | Development, administration | None stored. Support sessions in merchants' back offices are viewed in the browser | Supported, updated automatically |
| Shared hosting account (A2 Hosting, CloudLinux, cPanel) | Hosting | Website and OAuth relay | None stored | Supported, patched by the provider |
| OAuth relay (`intellipresta.com/spapi/`) | Application (PHP) | Amazon authorisation and token exchange | Tokens pass through in memory; nothing stored | Current |
| Website (`intellipresta.com`) | Application (static) | Information, privacy policy | None | Current |
| Source repository (GitHub) | SaaS | Source code, documentation | None | Supported |
| Password manager | SaaS | Credentials | None | Supported |
| Amazon Solution Provider Portal and Seller Central accounts | SaaS | Application registration | Own account only | Supported |
| Google account (e-mail) | SaaS | Communication with Amazon and merchants | Merchant messages; buyer details are not requested | Supported |
| Amazon Marketplace Pro module | Software product | Runs in merchants' shops | Processes the merchant's own data on the merchant's server | Current release |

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

Each completion is recorded in section 22.

## 20. Organisational change notification

Amazon is told through SP-API Solution Provider Support
(https://developer.amazonservices.com/support) within 30 days of any change that
affects security controls or Amazon Information handling, for example:

- a new hosting provider or data location;
- a new subcontractor;
- a merger or acquisition;
- a major infrastructure change.

The founder is responsible for sending the notification.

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

### Training

| Date | Training | Completed by |
|---|---|---|
| 9 Dec 2026 | Amazon SP-API Security & Compliance Essentials (YouTube playlist) and Data Security Assessment walk-through | Tehran Alishov |

### Policy reviews

| Date | Version | Change | Approved by |
|---|---|---|---|
| 9 Dec 2026 | 1.0 | First consolidated policy | Tehran Alishov |
| 22 Dec 2026 | 1.1 | SDLC: Semgrep, Trivy, independent penetration test, module tokens encrypted. Logging: daily alerts | Tehran Alishov |
