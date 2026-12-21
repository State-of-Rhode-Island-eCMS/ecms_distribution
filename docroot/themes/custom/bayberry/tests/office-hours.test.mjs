/**
 * Runs components/office-hours/office-hours.js against a fixed clock.
 *
 * The script runs in a sandbox with stand-ins for Drupal, once and the DOM,
 * and with a Date that always returns the instant under test.
 */
import assert from "node:assert/strict";
import { readFileSync } from "node:fs";
import { describe, it } from "node:test";
import vm from "node:vm";

const source = readFileSync(
  new URL("../components/office-hours/office-hours.js", import.meta.url),
  "utf8",
);

/** Monday to Friday, 8am to 5pm, as the theme's preprocess writes it. */
const WEEKDAYS = [1, 2, 3, 4, 5].map((day) => ({ day, open: 480, close: 1020 }));

/**
 * Runs the behavior once at an instant and returns what it shows.
 *
 * @param {string} instant An ISO 8601 date and time with an offset.
 * @param {{week?: Array, exceptions?: Array, timezone?: string}} [hours]
 * @return {{state: string, text: string}}
 */
function showAt(instant, { week = WEEKDAYS, exceptions = [], timezone = "America/New_York" } = {}) {
  const RealDate = Date;
  class FixedDate extends RealDate {
    constructor(...args) {
      super(...(args.length ? args : [instant]));
    }
  }

  const text = { textContent: "" };
  const element = {
    dataset: { hours: JSON.stringify({ week, exceptions }), timezone },
    querySelector: () => text,
  };
  const sandbox = {
    Date: FixedDate,
    Intl,
    Drupal: {
      behaviors: {},
      t: (string, args = {}) => string.replace(/![a-z]+/g, (key) => args[key] ?? key),
    },
    once: () => [element],
    document: { documentElement: { lang: "en" } },
    window: { Intl, setInterval: () => 0 },
  };
  vm.runInNewContext(source, sandbox);
  sandbox.Drupal.behaviors.bayberryOfficeHours.attach({});
  return { state: element.dataset.state, text: text.textContent };
}

describe("office hours", () => {
  it("is open on a weekday morning", () => {
    // Wednesday, December 16, 2026, 10:00 Eastern.
    assert.deepEqual(showAt("2026-12-16T10:00:00-05:00"), {
      state: "open",
      text: "Open now until 5pm",
    });
  });

  it("is closed at closing time, and opens tomorrow", () => {
    assert.deepEqual(showAt("2026-12-16T17:00:00-05:00"), {
      state: "closed",
      text: "Closed now. We open tomorrow at 8am",
    });
  });

  it("is closed a minute before opening, and opens today", () => {
    assert.deepEqual(showAt("2026-12-16T07:59:00-05:00"), {
      state: "closed",
      text: "Closed now. We open today at 8am",
    });
  });

  it("opens on Monday after a Friday evening", () => {
    assert.equal(showAt("2026-12-18T18:00:00-05:00").text, "Closed now. We open Monday at 8am");
  });

  it("opens on Monday from a Saturday", () => {
    assert.deepEqual(showAt("2026-12-19T12:00:00-05:00"), {
      state: "closed",
      text: "Closed now. We open Monday at 8am",
    });
  });

  it("is closed on an exception day, and says why", () => {
    const exceptions = [{ date: "2026-12-25", open: null, close: null, comment: "Christmas Day" }];
    assert.deepEqual(showAt("2026-12-25T10:00:00-05:00", { exceptions }), {
      state: "closed",
      text: "Closed today for Christmas Day. We open Monday at 8am",
    });
  });

  it("skips an exception day when looking for the next opening", () => {
    const exceptions = [{ date: "2026-12-25", open: null, close: null, comment: "Christmas Day" }];
    assert.equal(
      showAt("2026-12-24T17:30:00-05:00", { exceptions }).text,
      "Closed now. We open Monday at 8am",
    );
  });

  it("uses an exception day's own hours", () => {
    const exceptions = [{ date: "2026-12-24", open: 480, close: 720, comment: "Christmas Eve" }];
    assert.deepEqual(showAt("2026-12-24T11:00:00-05:00", { exceptions }), {
      state: "open",
      text: "Open now until 12pm",
    });
    assert.equal(
      showAt("2026-12-24T13:00:00-05:00", { exceptions }).text,
      "Closed now. We open tomorrow at 8am",
    );
  });

  it("stays open past midnight on a slot that runs into the next day", () => {
    // Friday, 10pm to 2am.
    const week = [{ day: 5, open: 1320, close: 1560 }];
    assert.deepEqual(showAt("2026-12-18T23:00:00-05:00", { week }), {
      state: "open",
      text: "Open now until 2am",
    });
    assert.deepEqual(showAt("2026-12-19T01:00:00-05:00", { week }), {
      state: "open",
      text: "Open now until 2am",
    });
    assert.deepEqual(showAt("2026-12-19T02:00:00-05:00", { week }), {
      state: "closed",
      text: "Closed now. We open Friday at 10pm",
    });
  });

  it("says midnight when a slot ends at midnight", () => {
    const week = [{ day: 3, open: 1080, close: 1440 }];
    assert.equal(showAt("2026-12-16T23:00:00-05:00", { week }).text, "Open now until midnight");
  });

  it("gives the end of back-to-back slots, not of the first", () => {
    const week = [
      { day: 3, open: 480, close: 720 },
      { day: 3, open: 720, close: 1020 },
    ];
    assert.equal(showAt("2026-12-16T10:00:00-05:00", { week }).text, "Open now until 5pm");
  });

  it("names the day when it stays open past tomorrow's midnight", () => {
    // Wednesday all day, then Thursday until 5pm.
    const week = [
      { day: 3, open: 0, close: 1440 },
      { day: 4, open: 0, close: 1020 },
    ];
    assert.equal(
      showAt("2026-12-16T10:00:00-05:00", { week }).text,
      "Open now until tomorrow at 5pm",
    );
  });

  it("gives no closing time when it is open all day every day", () => {
    const week = [0, 1, 2, 3, 4, 5, 6].map((day) => ({ day, open: 0, close: 1440 }));
    assert.deepEqual(showAt("2026-12-16T10:00:00-05:00", { week }), {
      state: "open",
      text: "Open now",
    });
  });

  it("works from exception days alone", () => {
    const exceptions = [{ date: "2026-12-16", open: 480, close: 720, comment: "" }];
    assert.deepEqual(showAt("2026-12-16T10:00:00-05:00", { week: [], exceptions }), {
      state: "open",
      text: "Open now until 12pm",
    });
  });

  it("follows daylight saving time", () => {
    // Wednesday, July 15, 2026, 08:30 Eastern daylight time is 12:30 UTC.
    assert.equal(showAt("2026-07-15T12:30:00Z").state, "open");
    assert.equal(showAt("2026-07-15T11:30:00Z").state, "closed");
  });

  it("uses the office's time zone, not the visitor's", () => {
    // 10:00 Eastern is 07:00 in Los Angeles and 00:00 the next day in Tokyo.
    const instant = "2026-12-16T15:00:00Z";
    const original = process.env.TZ;
    try {
      for (const zone of ["America/Los_Angeles", "Asia/Tokyo", "UTC"]) {
        process.env.TZ = zone;
        assert.equal(showAt(instant).text, "Open now until 5pm", zone);
      }
    } finally {
      process.env.TZ = original;
    }
  });

  it("names the date when the next opening is more than a week away", () => {
    const exceptions = [];
    for (let day = 21; day <= 31; day += 1) {
      exceptions.push({ date: `2026-12-${day}`, open: null, close: null, comment: "" });
    }
    assert.equal(
      showAt("2026-12-19T12:00:00-05:00", { exceptions }).text,
      "Closed now. We open Friday, January 1 at 8am",
    );
  });

  it("leaves the weekly hours in place when there are none to check", () => {
    assert.deepEqual(showAt("2026-12-16T10:00:00-05:00", { week: [] }), {
      state: undefined,
      text: "",
    });
  });
});
