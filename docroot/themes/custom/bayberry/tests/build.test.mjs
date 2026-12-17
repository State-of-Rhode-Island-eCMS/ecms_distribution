/**
 * Builds the stylesheet with the real compiler and checks two things.
 *
 * The scales in tokens/scales.yml are closed: a class for a value that
 * is off a scale (p-4.5, max-w-75), a breakpoint that isn't defined (xl:flex)
 * and a misspelled class all compile to nothing. Tailwind says nothing when
 * that happens, so this test fails when a Twig file has such a class.
 *
 * Tailwind only makes a class it finds in the source, so a class that is
 * missing from the build may just be unused. To test the scales themselves,
 * this also builds a copy that asks for classes by name, on and off the scales.
 * A Tailwind upgrade that reopens a scale fails here. Run with `npm test`,
 * which writes the generated CSS first.
 */
import assert from "node:assert/strict";
import { execFileSync } from "node:child_process";
import { mkdtempSync, readdirSync, readFileSync, writeFileSync } from "node:fs";
import { tmpdir } from "node:os";
import { join } from "node:path";
import { describe, it } from "node:test";
import { fileURLToPath } from "node:url";
import { loadTokens, readTypeStyles } from "../scripts/tokens-to-css.mjs";
import { classProblem } from "./class-rules.mjs";
import {
  addClassArguments,
  classAttributes,
  quoted,
  twigCode,
  twigFiles,
  withoutComments,
  withoutMapKeys,
} from "./twig.mjs";

const root = fileURLToPath(new URL("../", import.meta.url));
const scratch = mkdtempSync(join(tmpdir(), "bayberry-"));

/** Compiles a stylesheet with the theme's own Tailwind. */
function compile(input, name) {
  const output = join(scratch, name);
  execFileSync(
    process.execPath,
    ["node_modules/@tailwindcss/cli/dist/index.mjs", "-i", input, "-o", output],
    { cwd: root, stdio: "pipe" },
  );
  return readFileSync(output, "utf8");
}

/** Every class a stylesheet has a rule for, with its CSS escapes removed. */
const classesIn = (css) =>
  new Set(
    [...css.matchAll(/\.((?:\\[0-9a-f]{1,6} ?|\\.|[\w-])+)/gi)].map(([, name]) =>
      name
        .replace(/\\([0-9a-f]{1,6}) ?/gi, (_, hex) => String.fromCodePoint(parseInt(hex, 16)))
        .replace(/\\(.)/g, "$1"),
    ),
  );

const entry = join(root, "src/css/bayberry.css");
const stylesheet = compile(entry, "bayberry.css");
const built = classesIn(stylesheet);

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
    ...classAttributes(source).map((classes) => classes.replace(/\{\{[\s\S]*?\}\}/g, " ")),
    ...addClassArguments(code).map((args) => quoted(args).join(" ")),
  ].flatMap((classes) => classes.split(/\s+/).filter(Boolean));
}

/** A variant in front of a utility: lg:, max-md:, hover:, group-data-[state=open]/hours:. */
const VARIANT =
  /^(?:(?:max-|min-|not-|group-|peer-|in-)*(?:sm|md|lg|xl|2xl|hover|focus|focus-visible|focus-within|active|disabled|open|first|last|odd|even|empty|checked|before|after|placeholder|dark|print|motion-safe|motion-reduce|aria-[\w-]+|data-[\w-]+|has-[\w-]+)(?:\/[\w-]+)?|\*|\*\*|@[\w-]+|(?:[\w-]+-)?\[.+\](?:\/[\w-]+)?):/;
/** A utility that takes a step of a scale: gap-3.5, size-13, -mt-2, w-1/2, z-10. */
const STEPPED = /^-?[a-z][a-z-]*-(?:\d+(?:\.\d+)?|\d+\/\d+|px)$/;

/** A word that starts as a utility does, so text-ttile is a misspelled class. */
const PREFIXED =
  /^-?(?:text|bg|border|divide|outline|ring|shadow|fill|stroke|accent|decoration|underline|font|tracking|leading|rounded|opacity|[pm][xytrblse]?|gap(?:-[xy])?|space-[xy]|(?:min-|max-)?[wh]|size|basis|inset(?:-[xy])?|grid|col|row|flex|items|justify|content|self|place|order|overflow|object|aspect|whitespace|page-width|prose)-[a-z]/;

/**
 * In the other strings of a template (a class map's values, mostly), the words
 * that can only be classes: one behind a variant, one that names a step, or one
 * that starts as a utility does. The keys of a map, a default and the arguments
 * of setAttribute() are not classes, so they are left out.
 */
function likelyClasses(source) {
  const code = withoutMapKeys(
    twigCode(source)
      .replace(/setAttribute\([^)]*\)/g, "")
      .replace(/default\(\s*(['"]).*?\1/g, "default("),
  );
  return quoted(code)
    .flatMap((text) => text.split(/\s+/))
    .filter((word) => {
      const utility = word.replace(/^!|!$/g, "");
      return VARIANT.test(word) || STEPPED.test(utility) || PREFIXED.test(utility);
    });
}

describe("the built stylesheet", () => {
  it("checks fixed classes on both sides of Twig expressions in either quote style", () => {
    for (const quote of ["'", '"']) {
      const source = `<div data-class="other" class = ${quote}flex {{ size|default(${quote}md${quote}) }} p-4.5${quote}>`;
      assert.deepEqual(definiteClasses(source), ["flex", "p-4.5"]);
    }
  });

  it("has rules to check", () => {
    assert.ok(built.has("page-width") && built.has("flex"), "the build produced no utilities");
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
        "These classes compile to nothing. Each is off a scale in tokens/scales.yml, uses a breakpoint that isn't defined, or is misspelled.",
      );
    });
  }
});

describe("files a site loads beside the stylesheet", () => {
  it("read only spacing the stylesheet defines", () => {
    // Tailwind leaves out a theme variable nothing in the build uses. Card styles,
    // icon styles and settings files aren't in the build, so a step only they
    // use would be missing, and an icon would lose its size.
    const folders = ["src/css/card-styles/", "src/css/icon-styles/", "dist/settings/"];
    const missing = folders.flatMap((folder) =>
      readdirSync(join(root, folder)).flatMap((file) =>
        [...readFileSync(join(root, folder, file), "utf8").matchAll(/var\((--spacing-[\w-]+)\)/g)]
          .map(([, name]) => name)
          .filter((name) => !stylesheet.includes(`${name}:`))
          .map((name) => `${folder}${file}: ${name}`),
      ),
    );
    assert.deepEqual(missing, []);
  });
});

describe("the compiler, asked for classes by name", () => {
  const tokens = loadTokens();
  const keys = (group) =>
    tokens
      .filter(({ path }) => path.startsWith(`${group}.`))
      .map(({ path, name, value }) => ({
        key: path.slice(group.length + 1).replace("_", "."),
        variable: name,
        value,
      }));
  const spacing = keys("spacing");
  const widths = keys("container");
  const breakpoints = keys("breakpoint");
  const styles = Object.keys(readTypeStyles(tokens));

  /** Every half step up to 40 that tokens/scales.yml leaves out. */
  const offSpacing = Array.from({ length: 81 }, (_, i) => String(i / 2))
    .filter((step) => !spacing.some(({ key }) => key === step))
    .flatMap((step) => [`p-${step}`, `gap-${step}`, `w-${step}`]);

  /** Classes that must not be usable: Tailwind's defaults and off-scale values. */
  const OFF_SYSTEM = [
    ...offSpacing,
    ...["-mt-7", "max-w-75", "min-h-11", "w-136", "size-13", "inset-7"],
    ...["max-w-xl", "max-w-7xl", "max-w-prose", "max-w-screen-md", "w-screen"],
    ...["w-dvw", "max-w-dvw", "min-w-svw", "w-lvw", "w-dvh", "size-dvw", "inline-dvw"],
    ...["sm:flex", "xl:flex", "2xl:flex", "max-xl:flex"],
    ...["text-sm", "text-base", "text-2xl", "text-h1/6", "font-sans", "font-thin"],
    ...["leading-4", "leading-6", "leading-none", "leading-tight", "tracking-tight"],
    ...["bg-blue-500", "text-white", "bg-black", "rounded", "rounded-lg"],
    ...["border-3", "ring-3", "text-on-action/40", "bg-action/40", "bg-heading", "opacity-50"],
    ...["border-bs-tag", "border-be-heading"],
  ];

  const candidates = [
    ...spacing.map(({ key }) => `p-${key}`),
    ...widths.map(({ key }) => `max-w-${key}`),
    ...breakpoints.flatMap(({ key }) => [`${key}:flex`, `max-${key}:flex`]),
    ...styles.map((style) => `text-${style}`),
    ...["text-heading", "bg-action", "-mt-4", "w-1/2"],
    ...OFF_SYSTEM,
  ];
  const input = join(scratch, "by-name.css");
  writeFileSync(
    input,
    `@import ${JSON.stringify(entry)};\n@source inline(${JSON.stringify(candidates.join(" "))});\n`,
  );
  const css = compile(input, "by-name.out.css");
  const made = classesIn(css);

  /** A class's rule as one line, to its closing brace at the same depth. */
  function rule(name) {
    const start = css.indexOf(`.${name.replace(/[^\w-]/g, "\\$&")} {`);
    assert.notEqual(start, -1, `${name} has no rule`);
    let depth = 0;
    for (let i = css.indexOf("{", start); i < css.length; i++) {
      if (css[i] === "{") depth++;
      if (css[i] === "}" && --depth === 0) {
        return css.slice(start, i + 1).replace(/\s+/g, " ");
      }
    }
    return assert.fail(`${name}'s rule is not closed`);
  }

  it("makes every step of the spacing scale from its token", () => {
    for (const { key, variable } of spacing) {
      assert.ok(rule(`p-${key}`).includes(`padding: var(${variable});`), rule(`p-${key}`));
    }
    assert.ok(rule("-mt-4").includes("margin-top: calc(var(--spacing-4) * -1);"));
  });

  it("makes every width from its token, and keeps fractions", () => {
    for (const { key, variable } of widths) {
      assert.ok(rule(`max-w-${key}`).includes(`max-width: var(${variable});`));
    }
    assert.match(rule("w-1/2"), /width: calc\(1 \/ 2 \* 100%\);/);
  });

  it("puts each breakpoint at its token's width", () => {
    /** The line that opens the block a class's rule is in: the last one indented less. */
    const query = (name) => {
      const lines = css.slice(0, css.indexOf(rule(name).split(" {")[0])).split("\n");
      const indent = lines.pop().length;
      return lines.findLast((line) => line.trim() && line.search(/\S/) < indent)?.trim();
    };
    for (const { key, value } of breakpoints) {
      assert.equal(query(`${key}:flex`), `@media (width >= ${value}) {`);
      assert.equal(query(`max-${key}:flex`), `@media (width < ${value}) {`);
    }
  });

  it("makes every type style follow the User Settings", () => {
    for (const style of styles) {
      assert.match(rule(`text-${style}`), /font-size: [^;]*var\(--fs\)/);
      assert.match(rule(`text-${style}`), /line-height: [^;]*var\(--lh\)/);
    }
  });

  it("makes a color utility read its role from the surface", () => {
    assert.match(rule("text-heading"), /color: var\(--color-heading\b/);
    assert.match(rule("bg-action"), /background-color: var\(--color-action\b/);
  });

  it("makes nothing off the system, unless class-rules.mjs refuses it", () => {
    // A class listed here compiles, and no rule stops a template from using it.
    // After a Tailwind upgrade, that means a scale has been opened again.
    assert.deepEqual(
      OFF_SYSTEM.filter((name) => made.has(name) && !classProblem(name)),
      [],
    );
  });
});
