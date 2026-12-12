/**
 * @file
 * Office Hours: says whether the office is open now, and if not, when it opens.
 *
 * The hours come from the component's data-hours attribute: weekly slots and
 * dated exceptions, with times in minutes after midnight in data-timezone.
 * A slot that runs past midnight closes after 1440 and carries into the next
 * day. An exception replaces that date's weekly hours; one without times means
 * closed all day. The message is rebuilt every minute.
 *
 * Messages go in with textContent, so their placeholders use "!" (passed
 * through) rather than "@" (HTML-escaped, which would show "&amp;").
 */
((Drupal, once) => {
  /** How many days ahead to look for the next opening. */
  const LOOKAHEAD_DAYS = 14;

  /**
   * The date, weekday and time now in a time zone.
   *
   * @param {Date} now
   * @param {string} timeZone
   * @return {{date: string, day: number, minutes: number}}
   */
  function zonedNow(now, timeZone) {
    const parts = Object.fromEntries(
      new Intl.DateTimeFormat("en-US", {
        timeZone,
        year: "numeric",
        month: "2-digit",
        day: "2-digit",
        weekday: "short",
        hour: "numeric",
        minute: "numeric",
        hourCycle: "h23",
      })
        .formatToParts(now)
        .map(({ type, value }) => [type, value]),
    );
    return {
      date: `${parts.year}-${parts.month}-${parts.day}`,
      day: ["Sun", "Mon", "Tue", "Wed", "Thu", "Fri", "Sat"].indexOf(parts.weekday),
      minutes: (Number(parts.hour) % 24) * 60 + Number(parts.minute),
    };
  }

  /**
   * Adds days to a YYYY-MM-DD date. Calendar arithmetic, so no time zone.
   *
   * @param {string} date
   * @param {number} days
   * @return {{date: string, day: number}}
   */
  function addDays(date, days) {
    const next = new Date(`${date}T00:00:00Z`);
    next.setUTCDate(next.getUTCDate() + days);
    return { date: next.toISOString().slice(0, 10), day: next.getUTCDay() };
  }

  /**
   * Formats minutes after midnight as "8am" or "5:30pm", as the theme's PHP
   * does for the weekly hours.
   *
   * @param {number} minutes
   * @return {string}
   */
  function formatTime(minutes) {
    const hour = Math.floor(minutes / 60) % 24;
    const minute = minutes % 60;
    const hour12 = hour % 12 || 12;
    const suffix = hour < 12 ? "am" : "pm";
    return minute ? `${hour12}:${String(minute).padStart(2, "0")}${suffix}` : `${hour12}${suffix}`;
  }

  /**
   * The time slots for one date, and the exception that set them, if any.
   *
   * @param {{week: Array, exceptions: Array}} hours
   * @param {string} date
   * @param {number} day
   * @return {{slots: Array<{open: number, close: number}>, exception: ?Object}}
   */
  function slotsFor(hours, date, day) {
    const exceptions = hours.exceptions.filter((item) => item.date === date);
    if (exceptions.length) {
      return {
        slots: exceptions.filter((item) => item.open !== null && item.close !== null),
        exception: exceptions.find((item) => item.comment) ?? exceptions[0],
      };
    }
    return { slots: hours.week.filter((item) => item.day === day), exception: null };
  }

  /**
   * The slot open now: one of today's, or the rest of one of yesterday's that
   * ran past midnight.
   *
   * @param {{week: Array, exceptions: Array}} hours
   * @param {{date: string, day: number, minutes: number}} now
   * @param {Array<{open: number, close: number}>} todaySlots
   * @return {{open: number, close: number}|undefined}
   */
  function currentSlot(hours, now, todaySlots) {
    const yesterday = addDays(now.date, -1);
    const carried = slotsFor(hours, yesterday.date, yesterday.day)
      .slots.filter((slot) => slot.close > 1440)
      .map((slot) => ({ open: 0, close: slot.close - 1440 }));
    return [...carried, ...todaySlots].find(
      (slot) => slot.open <= now.minutes && now.minutes < slot.close,
    );
  }

  /**
   * When an open spell ends: the current slot's close, carried on through any
   * slot that starts by then, today or on the coming days.
   *
   * @param {{week: Array, exceptions: Array}} hours
   * @param {{date: string, day: number, minutes: number}} now
   * @param {number} close
   *   The current slot's close, in minutes after today's midnight.
   * @return {number}
   *   Minutes after today's midnight, or Infinity when the office stays open
   *   past the days this looks ahead.
   */
  function openUntil(hours, now, close) {
    const horizon = (LOOKAHEAD_DAYS + 1) * 1440;
    const slots = [];
    for (let offset = 0; offset <= LOOKAHEAD_DAYS; offset += 1) {
      const { date, day } = offset ? addDays(now.date, offset) : now;
      slotsFor(hours, date, day).slots.forEach((slot) => {
        slots.push({ open: slot.open + offset * 1440, close: slot.close + offset * 1440 });
      });
    }
    let end = close;
    let next = slots.find((slot) => slot.open <= end && slot.close > end);
    while (next && end < horizon) {
      end = next.close;
      next = slots.find((slot) => slot.open <= end && slot.close > end);
    }
    return end < horizon ? end : Infinity;
  }

  /**
   * Names a coming day: "today", "tomorrow", a weekday, or past a week a date.
   *
   * @param {number} offset
   *   Days from today.
   * @param {string} date
   *   The day as YYYY-MM-DD.
   * @param {string} locale
   * @return {string}
   */
  function dayName(offset, date, locale) {
    if (offset === 0) {
      return Drupal.t("today");
    }
    if (offset === 1) {
      return Drupal.t("tomorrow");
    }
    const noon = new Date(`${date}T12:00:00Z`);
    return offset < 7
      ? noon.toLocaleDateString(locale, { weekday: "long", timeZone: "UTC" })
      : noon.toLocaleDateString(locale, {
          weekday: "long",
          month: "long",
          day: "numeric",
          timeZone: "UTC",
        });
  }

  /**
   * The sentence for an office that is open now.
   *
   * @param {{week: Array, exceptions: Array}} hours
   * @param {{date: string, day: number, minutes: number}} now
   * @param {{open: number, close: number}} current
   * @param {string} locale
   * @return {string}
   */
  function openMessage(hours, now, current, locale) {
    const end = openUntil(hours, now, current.close);
    if (end === Infinity) {
      return Drupal.t("Open now");
    }
    if (end === 1440) {
      return Drupal.t("Open now until midnight");
    }
    // Within a day a time is enough; past that, name the day too.
    if (end - now.minutes <= 1440) {
      return Drupal.t("Open now until !time", { "!time": formatTime(end) });
    }
    const offset = Math.floor(end / 1440);
    return Drupal.t("Open now until !when at !time", {
      "!when": dayName(offset, addDays(now.date, offset).date, locale),
      "!time": formatTime(end % 1440),
    });
  }

  /**
   * Whether the office is open, and the sentence that says so.
   *
   * @param {{week: Array, exceptions: Array}} hours
   * @param {{date: string, day: number, minutes: number}} now
   * @param {string} locale
   * @return {{open: boolean, message: string}}
   */
  function status(hours, now, locale) {
    const today = slotsFor(hours, now.date, now.day);
    const current = currentSlot(hours, now, today.slots);
    if (current) {
      return { open: true, message: openMessage(hours, now, current, locale) };
    }

    // Why today is different, when an exception closed the office all day.
    const reason =
      today.exception && !today.slots.length && today.exception.comment
        ? Drupal.t("Closed today for !reason.", { "!reason": today.exception.comment })
        : Drupal.t("Closed now.");

    // The next opening: later today, then the coming days.
    for (let offset = 0; offset <= LOOKAHEAD_DAYS; offset += 1) {
      const { date, day } = offset ? addDays(now.date, offset) : now;
      const next = slotsFor(hours, date, day)
        .slots.filter((slot) => offset || slot.open > now.minutes)
        .sort((a, b) => a.open - b.open)[0];
      if (next) {
        return {
          open: false,
          message: Drupal.t("!reason We open !when at !time", {
            "!reason": reason,
            "!when": dayName(offset, date, locale),
            "!time": formatTime(next.open),
          }),
        };
      }
    }
    return { open: false, message: reason };
  }

  Drupal.behaviors.bayberryOfficeHours = {
    attach(context) {
      once("bayberry-office-hours", '[data-slot="office-hours"]', context).forEach((element) => {
        let hours;
        try {
          hours = JSON.parse(element.dataset.hours);
        } catch {
          return;
        }
        if (!(hours?.week?.length || hours?.exceptions?.length) || !window.Intl) {
          return;
        }
        const text = element.querySelector('[data-slot="status"]');
        const timeZone = element.dataset.timezone || "America/New_York";
        const locale = document.documentElement.lang || "en";

        const update = () => {
          const now = zonedNow(new Date(), timeZone);
          const result = status(hours, now, locale);
          element.dataset.state = result.open ? "open" : "closed";
          text.textContent = result.message;
        };
        update();
        window.setInterval(update, 60000);
      });
    },
  };
})(Drupal, once);
