/**
 * Builds the stylesheet and checks that the classes in the Twig files exist.
 *
 * The scales in src/css/base/theme.css are closed: a class for a value that
 * is off a scale (p-4.5, max-w-75), a breakpoint that isn't defined (xl:flex)
 * and a misspelled class all compile to nothing. Tailwind says nothing when
 * that happens, so this test does. Run with `npm test`, which writes the
 * generated CSS first.
 */
import assert from "node:assert/strict";
import { execFileSync } from "node:child_process";
import { mkdtempSync, readFileSync } from "node:fs";
import { tmpdir } from "node:os";
import { join } from "node:path";
import { describe, it } from "node:test";
import { fileURLToPath } from "node:url";
import { quoted, twigCode, twigFiles, withoutComments } from "./twig.mjs";

const root = fileURLToPath(new URL("../", import.meta.url));
const output = join(mkdtempSync(join(tmpdir(), "bayberry-")), "bayberry.css");
execFileSync(
  process.execPath,
  ["node_modules/@tailwindcss/cli/dist/index.mjs", "-i", "src/css/bayberry.css", "-o", output],
  { cwd: root, stdio: "pipe" },
);

/** Every class the built stylesheet has a rule for, with its CSS escapes removed. */
const built = new Set(
  [...readFileSync(output, "utf8").matchAll(/\.((?:\\[0-9a-f]{1,6} ?|\\.|[\w-])+)/gi)].map(
    ([, name]) =>
      name
        .replace(/\\([0-9a-f]{1,6}) ?/gi, (_, hex) => String.fromCodePoint(parseInt(hex, 16)))
        .replace(/\\(.)/g, "$1"),
  ),
);

/**
 * Classes that are meant to have no rule here: hooks for scripts and for other
 * stylesheets. group and peer only mark an element for a variant to find.
 */
const NOT_OURS = [/^notranslate$/, /^visually-hidden$/, /^js-/, /^(group|peer)(\/[\w-]+)?$/];
const ours = (name) => !NOT_OURS.some((pattern) => pattern.test(name));

/**
 * The classes a template puts on an element for certain: its class attributes
 * and its addClass() calls. A prop's default, as in sizes[size|default('md')],
 * is a key and not a class, and so is a {{ }} inside a class attribute.
 */
function definiteClasses(source) {
  const code = twigCode(source).replace(/default\(\s*(['"]).*?\1/g, "default(");
  return [
    ...[...source.matchAll(/class="([^"]*)"/g)].map(([, classes]) =>
      classes.replace(/\{\{[\s\S]*?\}\}/g, " "),
    ),
    ...[...code.matchAll(/addClass\(([^)]*)/g)].map(([, args]) => quoted(args).join(" ")),
  ].flatMap((classes) => classes.split(/\s+/).filter(Boolean));
}

/** A variant in front of a utility: lg:, max-md:, hover:, group-data-[state=open]/hours:. */
const VARIANT =
  /^(?:(?:max-|min-|not-|group-|peer-|in-)*(?:sm|md|lg|xl|2xl|hover|focus|focus-visible|focus-within|active|disabled|open|first|last|odd|even|empty|checked|before|after|placeholder|dark|print|motion-safe|motion-reduce|aria-[\w-]+|data-[\w-]+|has-[\w-]+)(?:\/[\w-]+)?|\*|\*\*|@[\w-]+|(?:[\w-]+-)?\[.+\](?:\/[\w-]+)?):/;
/** A utility that takes a step of a scale: gap-3.5, size-13, -mt-2, w-1/2, z-10. */
const STEPPED = /^-?[a-z][a-z-]*-(?:\d+(?:\.\d+)?|\d+\/\d+|px)$/;

/**
 * In the other strings of a template (a class map's values, mostly), the words
 * that can only be classes: one behind a variant, or one that names a step.
 * Most strings there are keys, labels and prop values, which is why this is
 * narrower than definiteClasses().
 */
function likelyClasses(source) {
  return quoted(twigCode(source))
    .flatMap((text) => text.split(/\s+/))
    .filter((word) => VARIANT.test(word) || STEPPED.test(word.replace(/^!|!$/g, "")));
}

describe("the built stylesheet", () => {
  it("has rules to check", () => {
    assert.ok(built.has("page-width") && built.has("flex"), "the build produced no utilities");
  });

  it("leaves out classes for values that are off the scales", () => {
    // If one of these appears, a scale in theme.css has been opened again.
    assert.deepEqual(
      ["p-4.5", "gap-7", "max-w-75", "min-h-11", "w-136"].filter((name) => built.has(name)),
      [],
    );
  });

  for (const [path, raw] of twigFiles()) {
    it(`has a rule for every class in ${path}`, () => {
      const source = withoutComments(raw);
      const missing = [...new Set([...definiteClasses(source), ...likelyClasses(source)])]
        .filter(ours)
        .filter((name) => !built.has(name));
      assert.deepEqual(
        missing,
        [],
        "These classes compile to nothing. Each is off a scale in src/css/base/theme.css, uses a breakpoint that isn't defined, or is misspelled.",
      );
    });
  }
});
