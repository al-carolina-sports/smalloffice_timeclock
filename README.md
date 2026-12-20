# CSS Timeclock

Private WordPress timeclock work for Carolina Sports and Spine / BioFunctional / True Radiance.

## Layout

- `css-timeclock-addon/` — standalone WordPress plugin **Ultimate Small Office Time Clock** (USOTC). Version 2.0.0 in this branch. Folder and file stay `css-timeclock-addon` / `css-timeclock-addon.php` so 1.12.6 updates in place.
- `mu-plugins/` — must-use plugins running on live (time clock no-cache/noindex headers, old kiosk URL redirect).
- `docs/CSS-Timeclock-Whitepaper.md` — developer whitepaper
- `docs/PRODUCTION-INSTALL.md` — install on a new empty site
- `dist/css-timeclock-addon.zip` — WP Engine upload zip. Rebuild with `css-timeclock-addon/bin/make-zip.sh`.

## 2.0.0 changes

- Standalone plugin. No longer depends on All in One Time Clock Lite.
- Registers `shift`, `department`, and staff roles itself so existing production data stays intact.
- USOTC admin menu has one Settings item and no leftover AIO Settings, Base clock settings, or TC-Config label. The Settings page slug stays `css-tc-addon`.
- Every USOTC admin page shows the full plugin name at the top. Sidebar label stays USOTC.

## Install

Upload `dist/css-timeclock-addon.zip` via **Plugins → Add New → Upload**. Activate **Ultimate Small Office Time Clock**. After confirming employees and shifts still appear, deactivate and remove All in One Time Clock Lite if it is still installed.

Changes to live sites need Alvin's explicit approval.
