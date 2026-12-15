/**
 * Guards the approved fonts, the brands and the files a site's choices load.
 *
 * The brands' colors and their contrast are checked in tokens.test.mjs.
 */
import assert from "node:assert/strict";
import { existsSync, readdirSync, readFileSync } from "node:fs";
import { describe, it } from "node:test";
import { parse } from "yaml";
import {
  HEADING_CASES,
  ROLES,
  SETTABLE_ROLES,
  fontFaces,
  readBrands,
  readFonts,
  settingsFiles,
} from "../scripts/brands-to-css.mjs";
import { loadTokens, readTypeStyles } from "../scripts/tokens-to-css.mjs";

const read = (path) => readFileSync(new URL(`../${path}`, import.meta.url), "utf8");

const FONTS = readFonts();
const BRANDS = readBrands(FONTS);
const brandHooks = read("src/Hook/BrandHooks.php");

/** The weights a face covers, from "800" or "100 900". */
const weights = (face) => {
  const [low, high = low] = String(face.weight).split(" ").map(Number);
  return { low, high };
};
const covers = (font, weight) =>
  font.faces.some((face) => weights(face).low <= weight && weight <= weights(face).high);

describe("approved fonts", () => {
  it("have a system font that downloads nothing", () => {
    assert.deepEqual(FONTS.system.faces, []);
  });

  it("use every font file and license in assets/fonts, and nothing else", () => {
    const listed = Object.values(FONTS).flatMap((font) => [
      ...font.faces.map((face) => face.file),
      ...(font.license ? [font.license] : []),
    ]);
    const files = readdirSync(new URL("../assets/fonts/", import.meta.url)).sort();
    assert.deepEqual([...new Set(listed)].sort(), files);
  });

  for (const [name, font] of Object.entries(FONTS).filter(([, font]) => font.faces.length)) {
    it(`${name} has the weights its roles need`, () => {
      // Display text is extrabold; body text runs from normal to extrabold;
      // the script font is only used at its regular weight.
      const needed = {
        display: [800],
        body: [400, 500, 700, 800],
        script: [400],
      };
      const missing = font.roles.flatMap((role) =>
        needed[role].filter((weight) => !covers(font, weight)).map((weight) => `${role} ${weight}`),
      );
      assert.deepEqual(missing, []);
    });

    it(`${name} names its own family first in its stack`, () => {
      const faces = fontFaces({ [name]: font });
      assert.equal(
        [...faces.matchAll(/font-family: "([^"]+)"/g)].every(
          ([, family]) => family === font.stack[0],
        ),
        true,
      );
    });
  }

  it("are all in the stylesheet as @font-face rules", () => {
    // Written by `npm run generate`, which `npm test` runs first.
    const generated = read("src/css/generated/fonts.css");
    const files = Object.values(FONTS).flatMap((font) => font.faces.map((face) => face.file));
    assert.deepEqual(
      files.filter((file) => !generated.includes(`url("../assets/fonts/${file}")`)),
      [],
    );
    assert.match(read("src/css/bayberry.css"), /@import "\.\/generated\/fonts\.css";/);
  });
});

describe("settings files", () => {
  const files = settingsFiles(FONTS);

  it("exist for every font in every role it allows, and every heading case", () => {
    const expected = [
      ...Object.entries(FONTS).flatMap(([name, font]) =>
        font.roles.map((role) => `font-${role}-${name}.css`),
      ),
      ...HEADING_CASES.map((headingCase) => `heading-case-${headingCase}.css`),
    ].sort();
    assert.deepEqual(Object.keys(files).sort(), expected);
    for (const file of expected) {
      assert.ok(
        existsSync(new URL(`../dist/settings/${file}`, import.meta.url)),
        `dist/settings/${file} was not generated`,
      );
    }
  });

  it("each set one variable, in the theme layer", () => {
    // In the theme layer, after the stylesheet's defaults, so they win over
    // the defaults and lose to a site's unlayered design token override.
    for (const [file, css] of Object.entries(files)) {
      const body = css.replace(/\/\*[\s\S]*?\*\//g, "").trim();
      assert.match(body, /^@layer theme \{\s*:root \{\s*--[\w-]+: [^;{}]+;\s*\}\s*\}$/, file);
    }
  });

  it("set the variables the stylesheet reads", () => {
    const fontTokens = loadTokens()
      .filter(({ source }) => source === "tokens/fonts.yml")
      .map(({ name }) => name)
      .sort();
    assert.deepEqual(fontTokens, ROLES.map((role) => `--font-${role}`).sort());
    assert.match(read("src/css/base/typography.css"), /--heading-case: none;/);
  });
});

describe("brands", () => {
  it("name an approved font for every role, and a heading case", () => {
    // readBrands() throws otherwise; this states the rule.
    for (const brand of Object.values(BRANDS)) {
      assert.deepEqual(Object.keys(brand.fonts).sort(), [...ROLES].sort());
      assert.ok(HEADING_CASES.includes(brand.heading_case));
    }
  });

  it("include the default brand BrandHooks falls back to", () => {
    const fallback = brandHooks.match(/DEFAULT_BRAND = '([a-z0-9_]+)'/)?.[1];
    assert.ok(fallback in BRANDS, `No brand named "${fallback}"`);
  });

  it("agree with BrandHooks on the roles and heading cases", () => {
    const list = (constant) =>
      [
        ...(brandHooks.match(new RegExp(`${constant} = \\[([^\\]]*)\\]`))?.[1] ?? "").matchAll(
          /'([a-z]+)'/g,
        ),
      ].map(([, value]) => value);
    assert.deepEqual(list("SETTABLE_ROLES"), SETTABLE_ROLES);
    assert.deepEqual(list("HEADING_CASES"), HEADING_CASES);
  });

  it("agree with the settings' schema on the heading cases", () => {
    const schema = parse(read("config/schema/bayberry.schema.yml"));
    const choices = schema["bayberry.settings"].mapping.heading_case.constraints.Choice.choices;
    assert.deepEqual(choices, ["", ...HEADING_CASES]);
  });
});

describe("heading case", () => {
  const styles = readTypeStyles();

  it("sets the case of H1 and H2", () => {
    for (const style of ["h1", "h2"]) {
      assert.deepEqual(
        styles[style].filter(([property]) => property === "text-transform"),
        [["text-transform", "var(--heading-case)"]],
      );
    }
  });

  it("is the only case a heading style sets", () => {
    // A heading style with its own text-transform would ignore the setting.
    const fixed = ["h1", "h2", "h3", "title", "title-sm"].filter((style) =>
      styles[style].some(
        ([property, value]) => property === "text-transform" && value !== "var(--heading-case)",
      ),
    );
    assert.deepEqual(fixed, []);
  });
});
