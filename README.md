# CSS Timeclock

Private WordPress timeclock work for Carolina Sports and Spine / BioFunctional / True Radiance.

## Layout

- `css-timeclock-addon/` — WordPress plugin (PIN + name-list kiosks, public who's-working board, employee timecards, supervisor-approved corrections on AIO Time Clock Lite). Version 1.12.6 in this branch. Live carolinasportsandspine.com is still 1.12.4 (office-IP gate on since 9:56 PM ET, Dec 14, 2026).
- `mu-plugins/` — must-use plugins running on live (time clock no-cache/noindex headers, old kiosk URL redirect).
- `docs/CSS-Timeclock-Whitepaper.md` — developer whitepaper
- `docs/PRODUCTION-INSTALL.md` — install on a new empty site
- `dist/css-timeclock-addon.zip` — WP Engine upload zip (1.12.6). Rebuild with `css-timeclock-addon/bin/make-zip.sh`.

## 1.12.6 changes (not yet on live)

- Per-employee **Salaried / Exempt (no time clock)** on USOTC → Employee and the user profile. Independent of Eligible for paid holidays. Blocks clock-in, hides the person from the kiosk name list and Who's working now (unless an open shift still needs closing), and leaves them out of hourly pay-period totals. Time off stays on. Admin access is unchanged.
- Employee Set PIN row: **Clear PIN** sits next to the PIN field, before Save PIN.

## 1.12.4 changes (live since 9:56 PM ET, Dec 14, 2026)

- Office IP gate: when the Office IP allowlist checkbox (ip_allowlist_enabled) is on, the whole /timeclock/ page and every kiosk AJAX action, including css_tc_roster, only work from the office networks listed in ip_allowlist (IPs, CIDR ranges, or dynamic-DNS hostnames). Off-site visitors see only "The time clock is available only on office networks."; PIN submits and punches get the generic "Unable to clock in. Please see your manager."; the board returns no data. Logged-in administrators (manage_options) bypass the gate. Hostnames are re-checked every 5 minutes, and the last good addresses (css_tc_dns_last_good) are used if a lookup fails.
- PIN lockout: 5 failed PINs per IP within 10 minutes locks that IP for 15 minutes (defaults).
- TC-Config shows "Office IP gate status" and "Blocked and failed kiosk attempts" (css_tc_kiosk_attempts).
- Kill switch: wp option patch update css_tc_addon_settings ip_allowlist_enabled 0, then flush caches.

The plugin's own README.md and readme.txt are kept exactly as on live, so the zip matches live byte for byte.

## Install

Upload `dist/css-timeclock-addon.zip` via **Plugins → Add New → Upload**. Keep AIO Time Clock Lite active.

Changes to live sites need Alvin's explicit approval.
