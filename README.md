# CSS Timeclock

Private WordPress timeclock work for Carolina Sports and Spine / BioFunctional / True Radiance.

## Layout

- `css-timeclock-addon/` — WordPress plugin (PIN + name-list kiosks, public who's-working board, employee timecards, supervisor-approved corrections on AIO Time Clock Lite). Version 1.12.5 on this branch; 1.12.4 is the code running on live carolinasportsandspine.com (office-IP gate on since 9:56 PM ET, Dec 14, 2026).
- `mu-plugins/` — must-use plugins running on live (time clock no-cache/noindex headers, old kiosk URL redirect).
- `docs/CSS-Timeclock-Whitepaper.md` — developer whitepaper
- `docs/PRODUCTION-INSTALL.md` — install on a new empty site
- `dist/css-timeclock-addon.zip` — WP Engine upload zip (1.12.5 on this branch). Rebuild with `css-timeclock-addon/bin/make-zip.sh`.

## 1.12.5 changes (branch cursor/activity-report-1-12-5, not deployed)

- Activity report: a new **Activity** tab on USOTC -> Reports (admin.php?page=css-tc-reports&report=activity). Range defaults to yesterday (Eastern); Yesterday / Current pay period / Previous pay period buttons and a pay period dropdown. Shows punches (in/out, Eastern time, source IP, location), timecard edits (old -> new, who, when), time off, failed PINs, lockouts and office-gate refusals from the 1.12.4 attempts log, and per-employee daily and range totals in decimal hours (Regular, Holiday, PTO, Sick, Total paid). **Download CSV** (same permission as Reports, nonce-protected).
- Reuses the Reports screen and its employee list, the Timecard shift query (shifts_for_period) and Timecard calculation (Css_Tc_Timecard::build), leave records, pay periods, and the Reports CSV cell guard.
- Timecard edit audit: USOTC corrections and manager edits already record old/new times, who and when. New: changes to an existing clock in/out, or deletion of a shift, made outside USOTC (for example the AIO shift editor, wp-admin or WP-CLI) are logged from 1.12.5 on in option css_tc_shift_edit_log (latest 5000). Earlier outside edits cannot be recovered.
- Nightly pulls: GET /wp-json/css-tc/v1/activity-report?from=YYYY-MM-DD&to=YYYY-MM-DD&format=csv (or period=current|previous, format=json; no dates = yesterday). Token in Authorization: Bearer <token> or X-CSS-TC-Token header, not in the URL. Token is shown and can be regenerated on TC-Config (administrators only), stored in option css_tc_activity_report_token. 5 wrong tokens per IP in 10 minutes locks that IP for 15 minutes (429). Responses send no-store cache headers. The office IP gate does not apply to REST.
- Tests: php css-timeclock-addon/bin/check-activity-report.php.

## 1.12.4 changes (live since 9:56 PM ET, Dec 14, 2026)

- Office IP gate: when the Office IP allowlist checkbox (ip_allowlist_enabled) is on, the whole /timeclock/ page and every kiosk AJAX action, including css_tc_roster, only work from the office networks listed in ip_allowlist (IPs, CIDR ranges, or dynamic-DNS hostnames). Off-site visitors see only "The time clock is available only on office networks."; PIN submits and punches get the generic "Unable to clock in. Please see your manager."; the board returns no data. Logged-in administrators (manage_options) bypass the gate. Hostnames are re-checked every 5 minutes, and the last good addresses (css_tc_dns_last_good) are used if a lookup fails.
- PIN lockout: 5 failed PINs per IP within 10 minutes locks that IP for 15 minutes (defaults).
- TC-Config shows "Office IP gate status" and "Blocked and failed kiosk attempts" (css_tc_kiosk_attempts).
- Kill switch: wp option patch update css_tc_addon_settings ip_allowlist_enabled 0, then flush caches.

The plugin's own README.md and readme.txt are kept exactly as on live, so the zip matches live byte for byte.

## Install

Upload `dist/css-timeclock-addon.zip` via **Plugins → Add New → Upload**. Keep AIO Time Clock Lite active.

Changes to live sites need Alvin's explicit approval.
