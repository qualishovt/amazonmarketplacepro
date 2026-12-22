# Security operations schedule

Every cadence claimed in `sp-api-security-controls.md` and
`incident-response.md` is listed here with a due date, so that a claim and the
evidence it rests on live in the same place. A control described in a document
but not carried out is worse than no control, because it is also a false
statement to Amazon.

Scope is the OAuth relay at `intellipresta.com/spapi/` and `/ebay/` and the
accounts that administer it. See the scope statement in
`sp-api-security-controls.md`.

---

## Automated

Run by cron on the hosting account. Silent when healthy, so mail arriving
means something.

| Task | Cadence | Command | Installed |
|---|---|---|---|
| Verify secrets remain encrypted | Weekly | `secret-tool.php check --quiet` | Yes |
| Archive relay access logs | Daily 03:17 | `log-archive.php archive` | Yes |
| Call registered shops' schedules | Every 5 min | `schedule-run.php` | Yes |

First archive run on 1 September 2026 recovered 4,334 relay requests already
present in the host's live logs, so the 12-month window starts with history
behind it rather than from zero.

Cron does not expand `~` or `$HOME`, and does not necessarily set `HOME`
either. The archive job needs it for both the log location and the archive
location, so it is set in the command itself. Add via cPanel → Cron Jobs,
substituting the real user:

```
17 3 * * *  HOME=/home/USER /usr/local/bin/php /home/USER/public_html/spapi/log-archive.php archive >/dev/null
*/5 * * * * cd /home/USER/public_html/spapi && HOME=/home/USER /usr/local/bin/php schedule-run.php >> /home/USER/schedule.log 2>&1
```

Test a cron command under a stripped environment before trusting it:
`env -i HOME=/home/USER /usr/local/bin/php .../log-archive.php archive`.
That is stricter than cron actually is, so passing it is conclusive. Doing
this caught a real failure: without `HOME` the job refused to run at all.

`check --quiet` prints nothing and exits 0 when every configured secret is
encrypted and decryptable; on any failure it prints and exits non-zero, which
cron delivers by mail. `archive` discards its output because a failure there
shows up as a gap in the archive at the next review, and a daily success mail
would train the operator to ignore mail from this account.

After installing the archive job, confirm it the next day with
`php log-archive.php status` — it reports what is archived and how far back.

## Manual

| Task | Cadence | Command / reference | Last done | Next due |
|---|---|---|---|---|
| Review relay access logs | Fortnightly | `php log-archive.php review` | 22 Dec 2026 | 5 Jan 2027 |
| Static security scan | Before each release | `php tools/security-scan.php` | 22 Dec 2026 | each release |
| Semgrep (SAST) and Trivy (SCA) scan | Every 6 months and after major changes | Docker, see `scans/2026-12-22-sast/` | 22 Dec 2026 | 22 Jun 2027 |
| Dark web monitoring (Have I Been Pwned, intellipresta.com) | Continuous, e-mail alerts; dashboard checked monthly with the scan | haveibeenpwned.com dashboard | 22 Dec 2026 | 21 Jan 2027 |
| Vulnerability scan | Every 30 days | `tools/vuln-scan.sh` | 22 Dec 2026 | 21 Jan 2027 |
| Penetration test | Annually | Independent tester; plus `tools/vuln-scan.sh --full` + manual checklist | 21 Dec 2026 | Dec 2027 |
| Review incident response plan | Every 6 months | `incident-response.md` | 1 Sep 2026 | 1 Mar 2027 |
| Rotate passwords on in-scope accounts | Annually | Password manager | 1 Sep 2026 | 1 Sep 2027 |
| Rotate LWA client secrets (production and sandbox app) | Every 180 days, Amazon's rule; Amazon blocks SP-API calls after the deadline | Developer Console, then encrypt in `config.php` and `secret-tool.php check` | 22 Dec 2026 | before 20 Jun 2027 |
| Review SSH authorised keys | Annually and on any hosting change | `~/.ssh/authorized_keys` | 1 Sep 2026 | 1 Sep 2027 |

The log review was deferred until the first merchant connected, because the
relay carried no merchant traffic. That happened on 21 September 2026, so the
first review was due on 5 October. It and the ones after it were missed. The
archive runs daily by cron regardless, so the window could still be reviewed in
full, and was on 3 December.

## What each review actually checks

**Relay access log review.** `log-archive.php review` ends with a list of every
request for `config.php`, `secrets.php`, `secret-tool.php`, `*.key` or `*.env`.
Those requests are expected — the internet scans for them constantly. The only
question the review asks is whether each was answered **403**. A 200 there is an
incident and starts `incident-response.md` at containment.

**Security scan.** `tools/security-scan.php` exits non-zero on any ERROR, so it
gates a release rather than producing a report someone has to remember to read.

**Vulnerability scan.** `tools/vuln-scan.sh` runs OWASP ZAP against the relay
and the site, writes its reports into `docs/security/scans/<date>/`, and they
are committed. Findings are triaged against the deadlines in
`vulnerability-management.md`: 7 days critical, 30 days high. The report is the
evidence the scan happened - an uncommitted one proves nothing later.

**Attestation review.** Re-read `attestations.md` against reality. An answer
whose practice has lapsed is no longer true, and either the practice or the
answer has to change - telling Amazon something that stopped being true is
worse than having declared the gap in the first place.

**Incident response plan review.** Not a re-read. It checks that the contacts
still work, that each containment step still matches how the systems are
actually administered, and that the scope statement is still true. Recorded in
the table at the foot of `incident-response.md`.

**Password rotation.** Every password is generated, not remembered, so rotation
means replacement rather than incrementing a suffix.

## Recording

Anything found by any of these is recorded in the repository — an issue, or a
commit message that says what was found and what changed. That includes reviews
that found nothing worth acting on, because "we looked and it was clean" is
itself the evidence the cadence was kept.

### Review log

| Date | Review | Result |
|---|---|---|
| 1 Sep 2026 | Relay access logs, first run, 30-day window | 4,334 requests. 4,308 were eBay's own account-deletion notifications from its published IP ranges, answered 200 — legitimate. One host walked the full list of sensitive filenames: 4 refused 403, 3 absent 404, nothing served. **That host was us** ( 37.114.181.112, the operator's own address ) running the external verification checks earlier the same day -- not a third party. The first review misread it as hostile scanning, which is worth recording: a review that cannot tell its own traffic from an attacker's is not yet a control. **The review itself was defective**: it listed six of the seven probes, omitting the GET for `.ipresta-key` because the pattern matched `.key` and the filename contains `-key`. Fixed in `b139b03`; the matcher now works from named rules and the report grades 403/404 as correct rather than asserting all must be 403. |
| 2 Sep 2026 | Production verification after the firewall block was lifted | The host unblocked 37.114.181.112 and named the trigger: `CAPTCHA_DOS_ALERT` after 101 CAPTCHA requests — the spider answering an interstitial challenge repeatedly, not request volume as such. Reachability confirmed (site 200, relay endpoints unchanged). **TRACE re-checked against production and closed**: the site answers 501, and `/spapi/login.php` answers 200 with the page itself, byte-identical to GET, `Content-Type: text/html` — a probe header sent with the request appears nowhere in the response. LiteSpeed does not echo, so Cross-Site Tracing is not possible; the finding raised on the staging Apache does not carry over. Headers verified live: HSTS, CSP, X-Frame-Options, Permissions-Policy, COOP/CORP present on both, COEP on the relay, no `X-Powered-By`. **Level 2 support refused the active scan outright**, so the annual test stays on the staging replica and `tools/vuln-scan.sh --full` now refuses production. Seven requests total; no further block. |
| 3 Dec 2026 | Lapse found while preparing for Amazon's Data Security Assessment | **The 30-day vulnerability scan was not run in October or November**, and **the fortnightly log review was not started** when the first merchant connected on 21 September. Nothing reminded the operator: both were dates in this file and nothing else. The scan was run the same day: 0 failures, nothing new, reports in `scans/2026-12-03/`. The manual checklist found that plain HTTP was served (finding 12). Finding 11 passed its 30 November date unfixed; it was fixed the same day. The policy documents were corrected where they said no Amazon Information had ever been retrieved and did not mention support access. |
| 3 Dec 2026 | Relay access logs, 95-day window | 283,142 requests. **Protected files:** 28 requests, all answered 403 or 404. They came from addresses in the operator's own provider range; the later ones are the checks of 3 December, and the rest fit earlier ones. **Token endpoint:** 103,166 requests, nearly all from two addresses, which looked wrong and was followed up. Each is a connected shop: the requests are POSTs answered 200, which needs a valid merchant refresh token, and each address starts on the day of an authorisation. The volume is ours: the module asks for a new access token in every process and does not keep one for the hour it is valid. **Errors:** 126 answers of 502, 105 of them on 3 November, when the token exchange with Amazon failed for part of that day; the rest are single failures. **302:** eBay's account-deletion notifications in September. Nothing to act on as an incident. Finding 12 closed the same day. |
| 19 Dec 2026 | Relay access logs, 30 Aug to 19 Dec, checked for misuse of finding 13 | Every callback named the module's own page on a real shop or a local test shop; no token went anywhere else. The two invalid states were our own checks. See finding 13 in `vulnerability-management.md`. |
| 22 Dec 2026 | Relay access logs, 19-day window (both relays) | 71,928 requests. **Protected files:** 36 requests, all answered 403 or 404: our own checks after the deployments of 21 December (37.114.x, the operator's provider range), four from an address in Pakistan that match the penetration tester's light manual checks of the live relay, the rest internet scanners. **Refused token and scheduler requests:** 6, five of them our own tests, one refusal by Amazon for a shop. **502:** 160, of which 153 on 9 December on the Amazon `token.php`: the relay answers 502 only when Amazon's token service does not answer properly, and nothing on the relay changed that day; the other days had one each. Traffic otherwise as known: connected shops fetching tokens, eBay's account-deletion notifications. Nothing to act on as an incident. The daily archive job now also e-mails alerts (deployed today). The check of 17 December was not run; the misuse check of 19 December covered the window. |
