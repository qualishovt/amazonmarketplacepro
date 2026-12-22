# Answers for Amazon's Data Security Assessment (Talos, VRD-0SE8BARD514Z3)

Drafted 9 December 2026. One block per task, in the portal's order:

- **Tick** is what to select in the portal.
- **Answer** is the text to paste.
- **Evidence** is what to upload.

⚠ marks something only you can confirm or provide.

Evidence files are in `docs/security/`. Upload each `.md` as a PDF (print to PDF).

The scope sentence used in many answers:

> SCOPE: Amazon Marketplace Pro is a PrestaShop module that runs on each merchant's own server. Amazon Information goes directly between the merchant's server and Amazon and is stored only in the merchant's database. IntelliPresta operates an OAuth relay that exchanges tokens and stores no Amazon Information, plus one developer workstation. IntelliPresta is one person, the founder.

---

### 1. Account Scoping & Disclosure (High)
**Answer:** IntelliPresta holds one SP-API developer account (Solution Provider Portal, IntelliPresta) with one application, Amazon Marketplace Pro. There are no other SP-API accounts under any other business entity, and no other applications. Nothing is shared with other accounts.
**Evidence:** none needed beyond this statement. ⚠ Confirm there is no other SP-API developer account.

### 2. Affiliated Entities (High)
**Tick:** No.
**Answer:** IntelliPresta has no affiliated companies. It is run by its founder alone.
⚠ Confirm.

### 3. AI / ML Data Usage (Medium)
**Tick:** AI/ML usage: No. Training: "Yes, we confirm Amazon Information is NOT used for AI/ML model training".
**Answer:** The module and the relay have no AI or ML features and send no Amazon Information to any AI service. The founder uses an AI coding assistant for development. Since 3 December 2026 the rule is that no buyer details are given to it. On 30 November 2026 one merchant's screenshot with a buyer's details was opened in it during support; this is recorded in our data handling policy. Amazon Information is never used to train any model.
**Evidence:** `information-security-policy.md` (section 21), `data-handling.md` ("Support access").

### 4. Alerts and Notifications - Selling Partner Agreement Violations (Medium)
**Tick:** detect and report: Yes. Notify Amazon: Yes. Block: Yes. Monitoring: Yes.
**Answer:** If we suspect that a merchant is violating their agreements with Amazon (for example through support requests or how the module is used), we stop supporting that use, notify spapi-abuse@amazon.com, and revoke the merchant's access to our relay, which stops the application for that merchant. Detection relies on support contact, which covers every merchant, and on the fortnightly relay log review. With four connected merchants, no automated tooling is used.
**Evidence:** `information-security-policy.md` (section 4).

### 5. Amazon Portal / Seller Central Access (High)
**Tick:** Yes. Tick all three: no credential sharing, no password storage, Amazon-approved methods only.
**Answer:** The founder uses only IntelliPresta's own Seller Central and Solution Provider Portal accounts, with a unique generated password and two-factor authentication. We never ask merchants for Seller Central passwords or access keys. Merchants authorise the application through Amazon's consent flow (OAuth). Passwords are kept only in the password manager.
**Evidence:** screenshot of two-step verification enabled in Seller Central / the Solution Provider Portal ⚠.

### 6. Application Security: Application Layer Protection (High)
**Tick:** Partially. Tick: WAF, rate limiting / throttling, bot or brute-force protections, DDoS protections, OWASP attack protections.
**Answer:** The relay runs on shared hosting. The hosting provider runs ModSecurity (a WAF with the OWASP Core Rule Set), Imunify360 (IDS/IPS, brute-force and bot protection) and CSF, which block malicious HTTP/S traffic for every site on the server. The relay speaks only HTTPS; there are no gRPC, GraphQL or WebSocket endpoints. The provider confirmed these controls in writing on 1 September 2026. There is no cloud console, because no AWS, Azure or GCP account is used.
**Evidence:** cPanel screenshots of ModSecurity enabled for intellipresta.com and of the Imunify360 dashboard ⚠, plus the provider's written confirmation ⚠ (ticket of 1 Sep 2026).

### 7. Application Security: Internet Facing Endpoints (High)
**Tick:** Yes.
**Answer:** These endpoints are reachable over HTTPS only:
- https://intellipresta.com/spapi/login.php (start of authorisation)
- https://intellipresta.com/spapi/callback.php (OAuth redirect)
- https://intellipresta.com/spapi/token.php (token exchange)
- https://intellipresta.com/spapi/schedule.php (optional scheduler registration)

None of them stores Amazon Information. The module itself runs on each merchant's own server, under the merchant's domain.
**Evidence:** this list.

### 8. Asset Management (Medium)
**Tick:** inventory maintained and updated quarterly; inventory includes all devices, systems and applications; all systems are supported and not end of life.
**Answer:** The inventory covers the workstation, the hosting account, the relay, the website, GitHub, the password manager, the Amazon and Google accounts, and the module. It is reviewed every three months, most recently on 9 December 2026.
**Evidence:** `information-security-policy.md` (section 16).

### 9. Backup, Restore & Disaster Recovery (High)
**Tick:** documented backup schedules; integrity checks; annual restore testing; defined RTO/RPO; backup encryption ⚠ (only if JetBackup encrypts); secure disposal.
**Answer:** No Amazon Information is held, so none is backed up. The hosting account is backed up daily by JetBackup to an off-site destination over SSH, with 30 daily restore points. The source code is held in GitHub and the encryption key in the password manager. The RPO is effectively zero; the RTO for the relay is under 1 hour. A restore has been done in practice and is tested yearly.
**Evidence:** `information-security-policy.md` (section 17); JetBackup screenshot from cPanel showing the schedule and the restore points ⚠.

### 10. Cloud Security: Shared Responsibility & Configuration Monitoring (Medium)
**Tick:** Part A: Public (shared hosting). Part B: Other: A2 Hosting shared hosting (cPanel, CloudLinux). Part C/D: none of the listed.
**Answer:** No AWS, Azure or GCP services are used, and there is no cloud storage bucket. The relay runs on A2 Hosting shared hosting. The provider manages the server configuration and patching, and isolates each account with CloudLinux CageFS. Equivalent controls: the configuration (`.htaccess`, headers) is kept in Git, and an external check after each change confirms that protected files return 403. No Amazon Information is stored.
**Evidence:** provider confirmation ⚠; `sp-api-security-controls.md` (section 2).

### 11. Configuration Management (Medium)
**Tick:** baseline configurations; change management process; regular patching. Do NOT tick segregation of duties.
**Answer:** The baselines (`.htaccess` deny rules, security headers, HTTPS redirect) are in the repository. Every change goes from development to test, to the static scan, then release, as described in our change management document. IntelliPresta is one person, so requester, approver and implementer are the same. The compensating controls are: the release scan blocks a release on any error, every change is committed with its reason, and changes are tested on a separate development install. Patching: the provider patches the server; the workstation updates automatically.
**Evidence:** `change-management.md`.

### 12. Credential Management: Programmatic Credentials (High)
**Tick:** stored encrypted; accessible only to authorised personnel; rotated at least annually; rotated on compromise; no hard-coded secrets.
**Answer:** The only programmatic credential is the LWA client secret. It is stored encrypted (AES-256-CBC with HMAC-SHA256) and the key is kept outside the web root at mode 0600. It is rotated every 180 days, as Amazon requires (last 22 Dec 2026), and at once on suspicion. Only the founder has access. A weekly automated check confirms it is still encrypted. The release scan blocks hard-coded secrets. Merchant refresh tokens stay in each merchant's own shop.
**Evidence:** `sp-api-security-controls.md` (sections 3 and 7); `scans/2026-12-09-sast/security-scan.txt`.

### 13. Credential Management: User Authentication (High)
**Tick:** all six.
**Answer:** Every password is at least 12 characters (in practice 20 or more random characters, generated by the password manager) and includes upper case, lower case, numbers and symbols. It never contains any part of the user's name. Minimum age 1 day, maximum 365 days, no reuse of the last 10.
**Evidence:** `sp-api-security-controls.md` (section 7).

### 14. Cross-Border Data Transfers (High)
**Tick:** No ⚠ (see note).
**Answer:** IntelliPresta stores and transfers no Amazon Information. The merchant's data goes directly between the merchant's server and Amazon. The relay only passes tokens through, in memory, over TLS.
⚠ Note: the relay is hosted outside your country of registration. If Amazon counts the tokens or the support access as a transfer, answer Yes and describe it. Check where IntelliPresta is registered and where the A2 Hosting server is located.

### 15. Dark Web Monitoring (Medium)
**Tick:** No ⚠ (or Yes once set up).
**Answer:** (if set up) We monitor the intellipresta.com domain and the founder's e-mail addresses with Have I Been Pwned domain monitoring, which alerts on credentials found in breaches.
⚠ This is free to set up at haveibeenpwned.com (domain search, verified by a DNS record or an e-mail).

### 16. Data Access Management - Internal & Third-Party (High)
**Tick:** "Yes, only internal teams have access".
**Answer:** Internal access: the founder only. The purpose is to give support in a merchant's back office when the merchant asks for it. Access controls: the merchant creates the account, it is used only for the requested task, and the merchant switches it off afterwards. Buyer details are never copied anywhere. No third party has access.
**Evidence:** `data-handling.md` ("Support access").

### 17. Data Attribution (High)
**Tick:** Yes. Tick both.
**Answer:** In the merchant's database, the module keeps Amazon data in its own tables (prefix `amazonmarketplacepro_`), separate from PrestaShop's tables. Orders created from Amazon carry the Amazon order ID and the marketplace, so their origin can always be traced. IntelliPresta systems hold no Amazon Information.
**Evidence:** list of the module's tables ⚠ (I can produce it).

### 18. Data Deletion (High)
**Tick:** first three. Secure deletion: Yes.
**Answer:** IntelliPresta holds no Amazon Information. In the merchant's shop, the module deletes buyer PII automatically 30 days after an order is finished. If Amazon requests deletion, we tell merchants to delete, and we revoke the relay access within 30 days. On uninstall, the module drops its tables. We can certify deletion in writing.
**Evidence:** `data-handling.md` (Retention, Disposal).

### 19. Data Import Sources & External Data Services (High)
**Tick:** Part A: "Seller-provided data imports". Part B: No.
**Answer:** Besides SP-API, the merchant can upload their own order report from Seller Central into the module, in their own shop, to fill in buyer addresses the API does not return. It is stored in the merchant's database like API data, and the same 30-day deletion applies. No web scraping, no external data services, and no partners supply Amazon data.
**Evidence:** user guide section on the order report upload.

### 20. Data Loss Prevention (DLP) (Medium)
**Tick:** Partially. Tick: Storage-level, File-sharing restrictions.
**Answer:** No DLP product is used. Amazon Information is kept off our systems by design. The rules: buyer details are not copied to notes, the repository, test data or an AI assistant; screenshots with buyer details are deleted after reading; e-mail addresses are filtered out of logs; no file sharing.
**Evidence:** `information-security-policy.md` (section 14).

### 21. Data Protection Authority Registration (Medium)
**Tick:** "No (other reason)".
**Answer:** IntelliPresta does not process buyer personal data on its own systems; each merchant is the controller for their shop. ⚠ Check whether your country of registration requires registration.

### 22. Data Retention: Non-PII Data Retention (High)
**Tick:** Yes, compliant. Documented: Yes. Tick all six.
**Answer:** IntelliPresta holds no Amazon data. Relay request logs, which contain no Amazon data, are kept 12 months and then deleted automatically. In the merchant's shop, order records stay as long as the merchant's tax law requires. On uninstall the module drops its tables.
**Evidence:** `data-handling.md`.

### 23. Data Retention: PII Data Retention (High)
**Tick:** Yes (the software processes PII in the merchant's shop). "Yes, compliant with 30-day retention limit".
**Answer:** The module clears the buyer's name, e-mail, address and phone, and the raw Amazon payload, 30 days after an order is finished. The window can be set between 1 and 365 days. It runs after every order import and has its own scheduled task. Each cleared order is stamped with a date. Invoices the merchant must keep by law are the exception.
**Evidence:** `data-handling.md` (Retention); screenshot of the module's retention setting ⚠.

### 24. Data Usage Restrictions (High)
**Tick:** all eight.
**Answer:** SP-API data is used only to run the module for the merchant who authorised it: listings, prices, stock, orders, shipping confirmations, invoices. No marketing, no aggregation across merchants, no insights about Amazon's business, no external data services. PII is used only for fulfilment and tax. Only the roles the features need are requested.
**Evidence:** `information-security-policy.md` (section 3); `data-handling.md`.

### 25. Encryption in Rest (High)
**Tick:** Yes. AES-128 or stronger. Centralised key management: not ticked (see answer).
**Answer:** No Amazon Information is stored at rest on our systems. The one secret we store, the LWA client secret, is encrypted with AES-256-CBC and HMAC-SHA256. The 256-bit key is held outside the web root at mode 0600, with a backup copy in the password manager, and is rotated yearly. No KMS is used; for one key, file-based key management with rotation is the equivalent.
**Evidence:** `sp-api-security-controls.md` (section 3).

### 26. Encryption in Transit (High)
**Tick:** Yes. TLS 1.2 or higher; SSH-2; TLS 1.1 or lower not used; external networks.
**Answer:** The relay and the website accept HTTPS only (HTTP is redirected with 301, and HSTS is set). Calls to Amazon use TLS 1.2+. Administration is over SSH with keys and the cPanel interface over HTTPS.
**Evidence:** an SSL Labs report for intellipresta.com ⚠ (I can run it).

### 27. Endpoint Security: Endpoint Device Protection Controls (High)
**Tick:** full disk encryption; local admin restricted; screen lock (15 min).
**Answer:** One workstation (Windows 11 Home). Disk encryption: Windows Device encryption (XTS-AES 128, TPM). The screen turns off after 15 minutes on power and 10 on battery, and a sign-in is required on wake ⚠. USB media is not used for Amazon Information.
**Evidence:** screenshots listed in the task ⚠. Done 9 Dec 2026: the second local account (a family member's) was removed from Administrators; the founder's account is the only admin. Disk encryption: Windows Device encryption (BitLocker, XTS-AES 128, TPM + recovery password, recovery key in the Microsoft account) switched on 9 Dec 2026. Tick full disk encryption; screenshot Settings > Privacy & security > Device encryption.

### 28. Endpoint Security: Malware Protection (Medium)
**Tick:** anti-virus with automatic updates; cloud-native infrastructure protection (Imunify360 on the server); automatic quarantine; users cannot disable protection (tamper protection).
**Answer:** The workstation runs Microsoft Defender with real-time protection, automatic updates and tamper protection (checked 9 Dec 2026). The server runs Imunify360 real-time malware scanning, with ClamAV on demand.
**Evidence:** screenshot of Windows Security > Virus & threat protection ⚠; Imunify360 screenshot ⚠.

### 29. Endpoint Security: Personal / Mobile Device Access (BYOD) (Medium)
**Tick:** "Yes, personal/mobile devices are prohibited".
**Answer:** Amazon Information is not accessed from personal or mobile devices. Only the workstation is used.
**Evidence:** `information-security-policy.md` (section 13). ⚠ True only if you don't open merchant back offices or Seller Central on your phone.

### 30. Identity & Access Management (IAM) Controls (High)
**Tick:** all seven.
**Answer:** One person, one named account per system, no shared accounts. Access is reviewed quarterly and removed within 24 hours of a change. Accounts lock after 10 or fewer failed attempts. No Amazon Information is stored on personal devices. Credentials are revoked when no longer needed or on compromise.
**Evidence:** `information-security-policy.md` (sections 6 and 22, access review of 9 Dec 2026 ⚠ do the review and fill in the row).

### 31. Incident Response Plan (High)
**Tick:** all eight.
**IMPOC:** Tehran Alishov, tehran.alishov@gmail.com, Founder, +994 50 427 25 88.
**Answer:** Our plan covers detection, containment (rotate the LWA secret, revoke authorisations), assessment, notification to security@amazon.com within 24 hours of detection, notification of merchants, remediation and recording. Evidence is kept with timestamps and its chain of custody. The plan is reviewed every 6 months (last 1 Sep 2026, next 1 Mar 2027) and after major changes.
**Evidence:** `incident-response.md`.

### 32. Information Security Policies (Medium)
**Tick:** all topics.
**Answer:** One consolidated policy with companion documents, version 1.0, approved 9 December 2026, reviewed yearly.
**Evidence:** `information-security-policy.md`.

### 33. Logging and Monitoring (High)
**Tick:** automated monitoring; alerting on suspicious activity; logs protected from tampering; logs retained ≥ 12 months; no PII in logs; all security events investigated and documented; audit trail maintained; log reviews every 2 weeks. Not ticked: SIEM, daily analysis.
**Answer:** Relay logs are archived daily into files outside the web root (mode 0600) and kept 12 months. A weekly automated check alerts by e-mail if a secret is no longer protected. A review every two weeks lists every request for protected files, each of which must be refused; any 200 starts the incident plan. Each review is recorded. There is no SIEM.
**Evidence:** `sp-api-security-controls.md` (section 5); the review log in `schedule.md`.

### 34. Multi-Factor Authentication & Authentication Protection (High)
**Tick:** Part A: Yes. Part B: remote access, privileged access, cloud environment (hosting) access, developer/admin login. Part C: rate limiting / lockout.
**Answer:** Two-factor authentication is on for cPanel, GitHub, Google, the password manager, Seller Central and the Solution Provider Portal. Shell access uses SSH keys. The relay has no end-user login; merchants sign in with Amazon itself.
**Evidence:** one screenshot per account showing 2FA on ⚠.

### 35. Network Architecture (High)
**Evidence:** diagram `network-architecture.svg` ⚠ (I will draw it, dated and versioned).

### 36. Network Protection: IDS / IPS and Network Monitoring (High)
**Tick:** Yes.
**Answer:** Imunify360 (IDS/IPS) and the CSF firewall run on the hosting server, operated by the provider, as confirmed in writing on 1 September 2026.
**Evidence:** Imunify360 screenshot from cPanel ⚠; provider's confirmation ⚠.

### 37. Organizational Change Notification (Medium)
**Tick:** Yes. Planned projects: No ⚠.
**Answer:** Amazon is notified through SP-API Solution Provider Support within 30 days of any change affecting security controls or Amazon Information handling. The founder is responsible.
**Evidence:** `information-security-policy.md` (section 20).

### 38. Penetration Testing (High)
**Tick:** Yes. Scope: network infrastructure (as far as shared hosting allows), application-layer assets. Non-web: not applicable. Method: industry methodology (OWASP), manual and automated, external-facing components.
**Answer:** The yearly penetration test is done by an independent tester. The most recent was on 19-20 December 2026 by Adil Khan (Vulnix, OSCP), with a retest on 21 December 2026: a white-box test of the module and the relay, manual and automated (Burp Suite Professional), following the OWASP Web Security Testing Guide, the OWASP Top 10 and the OWASP API Security Top 10. It found 21 issues, none critical (3 high, 12 medium, 4 low, 2 informational). All were fixed within two days and the retest confirmed every fix. The test ran on an isolated copy with dummy data, because our hosting provider refused in writing to allow active tests of the shared server; the live relay got light manual checks. Between tests we run our own OWASP ZAP scans and a manual checklist.
**Evidence:** the tester's final report (version 2.0, 22 December 2026), `vulnerability-management.md`.

### 39. Personnel Security: Security Awareness and Training (Medium)
**Tick:** Yes. Annually. Topics: all five.
**Answer:** The founder, the only person with access, completes security training once a year, covering Amazon's DPP and AUP, phishing and incident reporting.
**Evidence:** `information-security-policy.md` (section 19). ⚠ Watch Amazon's SP-API Security & Compliance Essentials playlist and record the date.

### 40. Policy Governance Process (Medium)
**Tick:** all.
**Answer:** The policy is reviewed every year, after incidents and after major changes. The review and the risk assessment are recorded in the policy itself, with the version history.
**Evidence:** `information-security-policy.md` (sections 2 and 22).

### 41. Privacy and Compliance for PII (High)
**Tick:** privacy policy; ROPA; process to comply with laws; technical processes for subject requests. Employment contracts: not applicable (no employees).
**Answer:** Our privacy policy is at https://intellipresta.com/privacy.html. The processing record is in our data handling policy. Merchants are the controllers of buyer data; PrestaShop's GDPR tools handle subject requests in their shops. There are no employees.
**Evidence:** privacy policy page (PDF); `data-handling.md`.

### 42. Product Infringement & Agreement Violations (High)
**Tick:** None of the above. Confirmed.
**Evidence:** `information-security-policy.md` (section 4).

### 43. Secure Development Lifecycle (SDLC) (High)
**Tick:** all eight.
**Answer:** OWASP-based coding rules; separate development install with synthetic data; production data never used in testing; static scan before every release (blocking); ZAP dynamic scan every 30 days; no third-party dependencies (nothing for a dependency scan to cover, checked every release); vulnerabilities fixed before release; secrets encrypted, never in source.
**Evidence:** `scans/2026-12-09-sast/security-scan.txt` (0 findings); `scans/2026-12-03/summary.md` (ZAP, 0 failures); `information-security-policy.md` (section 10).

### 44. Selling Partners/Vendors Transparency & Communication (High)
**Tick:** all four. Messaging: Yes. Tick both.
**Answer:** The module does what its PrestaShop Addons page and user guide describe. The privacy policy explains what data is used and why. Buyer messages use Amazon's Messaging API templates.
**Evidence:** user guide (PDF); privacy policy.

### 45. Supply Chain Risk Management - Third-Party Assessments (Medium)
**Tick:** Yes. Tick all four.
**Answer:** No subcontractor has access to Amazon Information. Our hosting provider and GitHub were assessed, and the assessments are recorded and repeated every year.
**Evidence:** `information-security-policy.md` (section 18).

### 46. Vulnerability Management (High)
**Tick:** Yes. At least monthly. Critical ≤ 7 days, high ≤ 30 days.
**Answer:** OWASP ZAP scans the website and relay every 30 days. The latest was 3 December 2026: 0 failures, 5 low-risk warnings triaged. The register and the deadlines are in our vulnerability management document.
**Evidence:** `scans/2026-12-03/`, `vulnerability-management.md`. Note: the scan must be dated within 30 days of submission, so submit before 2 January or scan again.


---
Portal status 9 Dec 2026: all 46 responses entered (the portal text is authoritative where it differs from the drafts above, e.g. BYOD is "Partially", screen lock is a 10-minute password-protected screen saver). Evidence uploaded to 45 tasks.
