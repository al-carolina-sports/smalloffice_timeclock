# Ultimate Small Office Time Clock (USOTC)

Standalone WordPress time clock. The plugin folder, file (`css-timeclock-addon.php`), code prefixes (`css_tc_`), and saved-settings names are unchanged, so existing sites update in place from 1.12.6.

WP Engine upload zip (plugin wrapped in a `css-timeclock-addon/` folder):

- In-repo: `dist/css-timeclock-addon.zip`
- Rebuild: `./bin/make-zip.sh`

All in One Time Clock Lite is no longer required. USOTC registers the same `shift` post type, `department` user taxonomy, and staff roles (`employee`, `volunteer`, `manager`, `contractor`, `time_clock_admin`, plus older `aio_tc_*` aliases). Historical punches, PINs, PTO, holidays, and salaried flags stay in place.

| Requirement | Status |
| --- | --- |
| PHP | 7.4+ (also checked on 8.2) |
| WordPress | 5.0+ |
| License | GPLv2 or later |
| AIO Lite | Not required. Safe to leave active for a moment during upgrade. |

## What this plugin includes

1. **PIN kiosk** — `[css_tc_pin_kiosk]`
2. **Who's working board** — on the kiosk page
3. **My Time Clock** — `[css_tc_my_times]`. Leftover `[show_aio_time_clock_lite]` renders this dashboard when AIO Lite is inactive.
4. Admin **USOTC** menu: Timecards, Reports, Who's working, Shifts, Corrections, Time off, Employee, Locations & departments, Holidays, Settings. No AIO Settings, Base clock settings, or TC-Config item. The Settings page slug stays `css-tc-addon`.
5. Every USOTC admin page shows **Ultimate Small Office Time Clock** at the top. The sidebar label stays **USOTC**.
6. Hashed PINs, PIN lockout, and the office IP gate.

## How punches are stored

| Field | Value |
| --- | --- |
| Post type | `shift` |
| `post_title` | `Employee Shift` |
| `post_status` | `publish` |
| `post_author` | the employee’s WordPress user ID |
| `employee_clock_in_time` | `Y-m-d H:i:s` UTC instant |
| `employee_clock_out_time` | UTC instant, or empty while the shift is open |
