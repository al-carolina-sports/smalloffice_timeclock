=== Ultimate Small Office Time Clock ===
Contributors: css
Tags: time clock, kiosk, pin, employee, timesheet
Requires at least: 5.0
Tested up to: 6.8
Requires PHP: 7.4
Stable tag: 2.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Standalone PIN kiosk, who's-working board, employee timecards, corrections, time off, holidays, and reports.

== Description ==

Ultimate Small Office Time Clock (USOTC) is a standalone WordPress time clock. Employees enter a PIN on a shared tablet and clock in or out without a WordPress login. Managers use the USOTC admin menu for timecards, reports, corrections, time off, holidays, locations, and Settings.

The plugin folder stays `css-timeclock-addon`. Existing shift posts, department terms, employee roles, PINs, PTO, holidays, and settings keep working when this version replaces 1.12.6. All in One Time Clock Lite is no longer required.

== Installation ==

1. Upload the `css-timeclock-addon` folder to `/wp-content/plugins/`.
2. Activate Ultimate Small Office Time Clock.
3. If All in One Time Clock Lite is still active from an older install, deactivate and remove it after confirming shifts and employees still appear.
4. Set employee PINs under USOTC → Employee.

== Changelog ==

= 2.0.0 =
* Standalone plugin. Registers the shift post type, department taxonomy, and staff roles itself so historical punches and users stay intact after AIO Time Clock Lite is removed.
* Admin menu is USOTC only. There is no Base clock settings, leftover AIO Settings, or TC-Config item. The configuration submenu is Settings. The existing page slug `css-tc-addon` still opens that screen. Company, location, and department setup stay on Locations & departments. Pay periods stay on Settings and Pay & Payday. A stored AIO company name is copied into Locations & departments when USOTC has no companies yet.
* Every USOTC admin page shows the full name Ultimate Small Office Time Clock at the top. The sidebar label stays USOTC.
* [show_aio_time_clock_lite] renders the employee dashboard when AIO Lite is inactive, so leftover shortcodes never print as raw text. /time-clock/ still opens the PIN kiosk. /my-time-clock/ stays the employee dashboard.

= 1.12.6 =
* Per-employee "Salaried / Exempt (no time clock)" checkbox on USOTC → Employee and on the user profile (Time clock employment). Independent of Eligible for paid holidays. When checked, the employee is left off the kiosk name list, cannot clock in, is hidden from Who's working now unless an open shift still needs closing, and is omitted from hourly pay-period totals and CSVs. Time off stays available. Admin capabilities are unchanged. Historical shifts stay on the timecard.
* Employee PIN row: the Clear button is labeled Clear PIN and sits immediately next to the PIN field, before Save PIN.
