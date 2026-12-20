(function () {
  "use strict";

  var cfg = window.cssTcAdmin || {};

  function notice(message, isError) {
    var box = document.querySelector(".css-tc-notice");
    if (!box) {
      window.alert(message);
      return;
    }
    box.hidden = false;
    box.textContent = message;
    box.classList.toggle("is-error", !!isError);
    box.classList.toggle("is-success", !isError);
  }

  function post(action, payload) {
    var body = new URLSearchParams();
    body.set("action", action);
    body.set("nonce", cfg.nonce || "");
    Object.keys(payload || {}).forEach(function (key) {
      body.set(key, String(payload[key]));
    });

    return fetch(cfg.ajaxUrl, {
      method: "POST",
      credentials: "same-origin",
      headers: { "Content-Type": "application/x-www-form-urlencoded; charset=UTF-8" },
      body: body.toString(),
    }).then(function (res) {
      return res.json().then(function (json) {
        if (!json || !json.success) {
          throw new Error((json && json.data && json.data.message) || (cfg.strings && cfg.strings.error) || "Error");
        }
        return json.data || {};
      });
    });
  }

  function bindSettings() {
    var form = document.querySelector(".css-tc-settings-form");
    if (!form) {
      return;
    }

    function capOvertimeHours() {
      if (!form.overtime_hours) {
        return;
      }
      var perWeek = parseInt(form.overtime_hours.getAttribute("data-hours-per-week") || "168", 10);
      var weeks = form.overtime_weeks ? parseInt(form.overtime_weeks.value, 10) : 1;
      if (weeks !== 2) {
        weeks = 1;
      }
      var max = perWeek * weeks;
      form.overtime_hours.max = String(max);
      var current = parseFloat(form.overtime_hours.value);
      if (!isNaN(current) && current > max) {
        form.overtime_hours.value = String(max);
      }
    }
    capOvertimeHours();
    if (form.overtime_weeks) {
      form.overtime_weeks.addEventListener("change", capOvertimeHours);
    }

    form.addEventListener("submit", function (event) {
      event.preventDefault();
      var data = {
        pin_kiosk_enabled: form.pin_kiosk_enabled && form.pin_kiosk_enabled.checked ? 1 : 0,
        name_kiosk_enabled: form.name_kiosk_enabled && form.name_kiosk_enabled.checked ? 1 : 0,
        pin_min_length: form.pin_min_length.value,
        pin_max_length: form.pin_max_length.value,
        rate_limit_max: form.rate_limit_max.value,
        rate_limit_window: form.rate_limit_window.value,
        ip_allowlist_enabled: form.ip_allowlist_enabled && form.ip_allowlist_enabled.checked ? 1 : 0,
        ip_allowlist: form.ip_allowlist ? form.ip_allowlist.value : "",
        trusted_proxies: form.trusted_proxies ? form.trusted_proxies.value : "",
        idle_reset_ms: form.idle_reset_ms.value,
        times_lookback_days: form.times_lookback_days ? form.times_lookback_days.value : 21,
        pay_period_length: form.pay_period_length ? form.pay_period_length.value : "biweekly",
        pay_period_anchor: form.pay_period_anchor ? form.pay_period_anchor.value : "2026-09-07",
        missed_clock_out_hours: form.missed_clock_out_hours ? form.missed_clock_out_hours.value : 16,
        long_shift_hours: form.long_shift_hours ? form.long_shift_hours.value : 16,
        lunch_alert_enabled: form.lunch_alert_enabled && form.lunch_alert_enabled.checked ? 1 : 0,
        lunch_alert_hours: form.lunch_alert_hours ? form.lunch_alert_hours.value : 4,
        lunch_alert_break_minutes: form.lunch_alert_break_minutes ? form.lunch_alert_break_minutes.value : 30,
        lunch_alert_email_employee: form.lunch_alert_email_employee && form.lunch_alert_email_employee.checked ? 1 : 0,
        lunch_alert_email_admins: form.lunch_alert_email_admins && form.lunch_alert_email_admins.checked ? 1 : 0,
        lunch_alert_extra: form.lunch_alert_extra ? form.lunch_alert_extra.value : "",
        lunch_alert_subject: form.lunch_alert_subject ? form.lunch_alert_subject.value : "",
        lunch_alert_body: form.lunch_alert_body ? form.lunch_alert_body.value : "",
        quote_enabled: form.quote_enabled && form.quote_enabled.checked ? 1 : 0,
        quote_source: form.quote_source ? form.quote_source.value : "builtin",
        quote_custom: form.quote_custom ? form.quote_custom.value : "",
        wide_layout: form.wide_layout && form.wide_layout.checked ? 1 : 0,
        reach_dashboard: form.reach_dashboard && form.reach_dashboard.checked ? 1 : 0,
        reach_admin_menu: form.reach_admin_menu && form.reach_admin_menu.checked ? 1 : 0,
        reach_admin_bar: form.reach_admin_bar && form.reach_admin_bar.checked ? 1 : 0,
        reach_nav_menu: form.reach_nav_menu && form.reach_nav_menu.checked ? 1 : 0,
        reach_nav_location: form.reach_nav_location ? form.reach_nav_location.value : "primary",
        my_times_url_override: form.my_times_url_override ? form.my_times_url_override.value : "",
        overtime_enabled: form.overtime_enabled && form.overtime_enabled.checked ? 1 : 0,
        overtime_hours: form.overtime_hours ? form.overtime_hours.value : 40,
        overtime_weeks: form.overtime_weeks ? form.overtime_weeks.value : 1,
        overtime_scope: form.overtime_scope ? form.overtime_scope.value : "combined",
        assignments_enabled: form.assignments_enabled && form.assignments_enabled.checked ? 1 : 0,
        switch_enabled: form.switch_enabled && form.switch_enabled.checked ? 1 : 0,
      };
      post("css_tc_save_settings", data)
        .then(function (result) {
          notice(result.message || (cfg.strings && cfg.strings.saved));
        })
        .catch(function (err) {
          notice(err.message, true);
        });
    });

    var createBtn = document.querySelector(".css-tc-create-pages");
    if (createBtn) {
      createBtn.addEventListener("click", function () {
        post("css_tc_create_pages", {})
          .then(function (result) {
            notice(result.message || (cfg.strings && cfg.strings.saved));
          })
          .catch(function (err) {
            notice(err.message, true);
          });
      });
    }
  }

  function resetReveal(row, hasPin, viewable) {
    var mask = row.querySelector("[data-pin-mask]");
    var btn = row.querySelector(".css-tc-pin-reveal-btn");
    var note = row.querySelector(".css-tc-pin-note");
    if (mask) {
      mask.textContent = hasPin ? "••••" : "—";
    }
    if (btn) {
      btn.hidden = !viewable;
      btn.setAttribute("aria-pressed", "false");
      btn.setAttribute("aria-label", (cfg.strings && cfg.strings.showPin) || "Show PIN");
    }
    if (note) {
      note.hidden = !(hasPin && !viewable);
    }
  }

  function bindReveal() {
    document.querySelectorAll(".css-tc-pin-reveal-btn").forEach(function (btn) {
      var timer = null;
      btn.addEventListener("click", function () {
        var row = btn.closest("tr");
        var mask = row ? row.querySelector("[data-pin-mask]") : null;
        if (!mask) {
          return;
        }
        if (btn.getAttribute("aria-pressed") === "true") {
          window.clearTimeout(timer);
          resetReveal(row, true, true);
          return;
        }
        post("css_tc_reveal_pin", { user_id: btn.getAttribute("data-user-id") })
          .then(function (data) {
            mask.textContent = data.pin || "";
            btn.setAttribute("aria-pressed", "true");
            btn.setAttribute("aria-label", (cfg.strings && cfg.strings.hidePin) || "Hide PIN");
            window.clearTimeout(timer);
            timer = window.setTimeout(function () {
              resetReveal(row, true, true);
            }, 20000);
          })
          .catch(function (err) {
            notice(err.message, true);
          });
      });
    });
  }

  function updateStatus(row, hasPin) {
    resetReveal(row, hasPin, hasPin);
    var cell = row.querySelector(".css-tc-pin-status");
    var clearBtn = row.querySelector(".css-tc-clear-pin");
    if (cell) {
      cell.innerHTML = hasPin
        ? '<span class="css-tc-pill css-tc-pill-set">' + ((cfg.strings && cfg.strings.set) || "Set") + "</span>"
        : '<span class="css-tc-pill css-tc-pill-unset">' + ((cfg.strings && cfg.strings.notSet) || "Not set") + "</span>";
    }
    if (clearBtn) {
      clearBtn.disabled = !hasPin;
    }
  }

  function setPinRevealed(input, toggle, revealed) {
    if (!input || !toggle) {
      return;
    }
    var strings = cfg.strings || {};
    // A text field masked with CSS, not type=password, so password managers
    // do not autofill or replace the PIN.
    input.classList.toggle("is-masked", !revealed);
    toggle.setAttribute("aria-pressed", revealed ? "true" : "false");
    toggle.setAttribute("aria-label", revealed ? strings.hidePin || "Hide PIN" : strings.showPin || "Show PIN");
  }

  function bindPins() {
    document.querySelectorAll(".css-tc-pin-form").forEach(function (form) {
      var input = form.querySelector(".css-tc-pin-input");
      var toggle = form.querySelector(".css-tc-pin-toggle");

      if (input && toggle) {
        toggle.addEventListener("mousedown", function (event) {
          event.preventDefault();
        });
        toggle.addEventListener("click", function () {
          setPinRevealed(input, toggle, input.classList.contains("is-masked"));
        });
      }

      var rowMsg = form.querySelector(".css-tc-pin-row-msg");
      function rowNotice(message, isError) {
        if (!rowMsg) {
          return;
        }
        rowMsg.hidden = !message;
        rowMsg.textContent = message || "";
        rowMsg.classList.toggle("is-error", !!isError);
      }
      if (input) {
        input.addEventListener("input", function () {
          // Keep digits only, so a stray character never reaches the server.
          var digits = input.value.replace(/\D+/g, "");
          if (digits !== input.value) {
            input.value = digits;
          }
          rowNotice("");
        });
      }

      form.addEventListener("submit", function (event) {
        event.preventDefault();
        var pin = input ? input.value : "";
        post("css_tc_save_pin", { user_id: form.getAttribute("data-user-id"), pin: pin })
          .then(function (result) {
            if (input) {
              input.value = "";
              setPinRevealed(input, toggle, false);
            }
            updateStatus(form.closest("tr"), true);
            notice(result.message || (cfg.strings && cfg.strings.saved));
            rowNotice(result.message || (cfg.strings && cfg.strings.saved) || "Saved.");
          })
          .catch(function (err) {
            notice(err.message, true);
            rowNotice(err.message, true);
          });
      });

      var clearBtn = form.querySelector(".css-tc-clear-pin");
      if (clearBtn) {
        clearBtn.addEventListener("click", function () {
          if (!window.confirm((cfg.strings && cfg.strings.confirmClear) || "Clear this PIN?")) {
            return;
          }
          post("css_tc_clear_pin", { user_id: form.getAttribute("data-user-id") })
            .then(function (result) {
              updateStatus(form.closest("tr"), false);
              notice(result.message || (cfg.strings && cfg.strings.saved));
            })
            .catch(function (err) {
              notice(err.message, true);
            });
        });
      }
    });

    var filter = document.getElementById("css-tc-pin-filter");
    if (filter) {
      filter.addEventListener("input", function () {
        var q = filter.value.toLowerCase();
        document.querySelectorAll(".css-tc-pin-row").forEach(function (row) {
          var name = row.getAttribute("data-name") || "";
          var showInactive = document.querySelector("[data-css-tc-show-inactive]");
          var hideInactive = row.hasAttribute("data-inactive") && !(showInactive && showInactive.checked);
          row.hidden = hideInactive || (q !== "" && name.indexOf(q) === -1);
        });
      });
    }
  }


  function bindBoardVisibility() {
    document.querySelectorAll(".css-tc-board-show").forEach(function (box) {
      box.addEventListener("change", function () {
        var row = box.closest(".css-tc-pin-row");
        var msg = row ? row.querySelector(".css-tc-board-vis-msg") : null;
        post("css_tc_save_board_visibility", {
          user_id: box.getAttribute("data-user-id"),
          show: box.checked ? "1" : "0",
        })
          .then(function (result) {
            if (msg) {
              msg.hidden = false;
              msg.textContent = result.message || "";
              msg.classList.remove("is-error");
            }
          })
          .catch(function (err) {
            box.checked = !box.checked;
            if (msg) {
              msg.hidden = false;
              msg.textContent = err.message;
              msg.classList.add("is-error");
            }
            notice(err.message, true);
          });
      });
    });
  }

  function bindSalariedExempt() {
    document.querySelectorAll(".css-tc-salaried-exempt").forEach(function (box) {
      box.addEventListener("change", function () {
        var row = box.closest(".css-tc-pin-row");
        var msg = row ? row.querySelector(".css-tc-salaried-msg") : null;
        post("css_tc_save_salaried", {
          user_id: box.getAttribute("data-user-id"),
          salaried: box.checked ? "1" : "0",
        })
          .then(function (result) {
            if (msg) {
              msg.hidden = false;
              msg.textContent = result.message || "";
              msg.classList.remove("is-error");
            }
          })
          .catch(function (err) {
            box.checked = !box.checked;
            if (msg) {
              msg.hidden = false;
              msg.textContent = err.message;
              msg.classList.add("is-error");
            }
            notice(err.message, true);
          });
      });
    });
  }

  function bindHolidayEligibility() {
    document.querySelectorAll(".css-tc-holiday-eligible").forEach(function (box) {
      box.addEventListener("change", function () {
        var row = box.closest(".css-tc-pin-row");
        var msg = row ? row.querySelector(".css-tc-holiday-elig-msg") : null;
        post("css_tc_save_holiday_eligibility", {
          user_id: box.getAttribute("data-user-id"),
          eligible: box.checked ? "1" : "0",
        })
          .then(function (result) {
            if (msg) {
              msg.hidden = false;
              msg.textContent = result.message || "";
              msg.classList.remove("is-error");
            }
          })
          .catch(function (err) {
            box.checked = !box.checked;
            if (msg) {
              msg.hidden = false;
              msg.textContent = err.message;
              msg.classList.add("is-error");
            }
            notice(err.message, true);
          });
      });
    });
  }

  function bindCorrections() {
    var root = document.querySelector(".css-tc-admin");
    if (!root) {
      return;
    }

    root.addEventListener("click", function (event) {
      var button = event.target.closest("[data-decision]");
      if (!button) {
        return;
      }
      var form = button.closest(".css-tc-review-form");
      var card = button.closest(".css-tc-correction");
      if (!form || !card) {
        return;
      }
      var decision = button.getAttribute("data-decision");
      if (decision === "reject" && !window.confirm((cfg.strings && cfg.strings.confirmReject) || "Reject?")) {
        return;
      }
      var note = form.querySelector("[name='review_note']");
      post("css_tc_review_correction", {
        correction_id: card.getAttribute("data-correction-id"),
        decision: decision,
        review_note: note ? note.value : "",
      })
        .then(function (result) {
          notice(result.message || (cfg.strings && cfg.strings.saved));
          if (result.queue) {
            window.location.reload();
          }
        })
        .catch(function (err) {
          notice(err.message, true);
        });
    });
  }

  document.addEventListener("DOMContentLoaded", function () {
    bindSettings();
    bindPins();
    bindReveal();
    bindBoardVisibility();
    bindHolidayEligibility();
    bindSalariedExempt();
    bindCorrections();
  });
})();
