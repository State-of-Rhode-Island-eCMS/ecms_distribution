/**
 * Writes the CSS for the approved fonts and the brand settings.
 *
 * Sources:
 *   bayberry.fonts.yml    the approved fonts
 *   bayberry.brands.yml   each brand's default fonts and heading case
 *
 * Output:
 *   src/css/generated/fonts.css   every approved font's @font-face rules,
 *                                 imported into the shared stylesheet. A
 *                                 browser downloads a face only when text
 *                                 uses it, so unused fonts cost nothing.
 *   dist/settings/*.css           one small file per choice a site can make:
 *                                 font-<role>-<font>.css sets --font-<role>,
 *                                 heading-case-<case>.css sets --heading-case.
 *                                 BrandHooks::libraryInfoAlter() adds the
 *                                 site's choices to the global library, after
 *                                 the shared stylesheet, so the page and the
 *                                 Canvas previews both get them.
 *
 * The settings files put their rule in the theme cascade layer, after the
 * defaults the stylesheet carries, so a site's design token override
 * (unlayered) still wins.
 */
import { existsSync, mkdirSync, readFileSync, writeFileSync } from "node:fs";
import { fileURLToPath } from "node:url";
import { parse } from "yaml";

const root = new URL("../", import.meta.url);

/** What a font can be used for, and which of those a site setting can change. */
export const ROLES = ["display", "body", "script"];
export const SETTABLE_ROLES = ["display", "body"];

/** The heading cases: uppercase, or none to show headings as written. */
export const HEADING_CASES = ["uppercase", "none"];

/** Same pattern as the settings' schema, so a name can be part of a file path. */
export const MACHINE_NAME = /^[a-z][a-z0-9_]*$/;

/** The unicode ranges of the two subsets, as Fontsource splits them. */
const SUBSETS = {
  latin:
    "U+0000-00FF, U+0131, U+0152-0153, U+02BB-02BC, U+02C6, U+02DA, U+02DC, U+0304, U+0308, U+0329, U+2000-206F, U+20AC, U+2122, U+2191, U+2193, U+2212, U+2215, U+FEFF, U+FFFD",
  "latin-ext":
    "U+0100-02BA, U+02BD-02C5, U+02C7-02CC, U+02CE-02D7, U+02DD-02FF, U+0304, U+0308, U+0329, U+1D00-1DBF, U+1E00-1E9F, U+1EF2-1EFF, U+2020, U+20A0-20AB, U+20AD-20C0, U+2113, U+2C60-2C7F, U+A720-A7FF",
};

const readYaml = (path) => parse(readFileSync(new URL(path, root), "utf8"));

/** A font-family value: names with spaces are quoted, generic families are not. */
export const fontFamily = (stack) =>
  stack.map((name) => (/\s/.test(name) ? `"${name}"` : name)).join(", ");

/**
 * The approved fonts, checked.
 *
 * @return {Record<string, {label: string, stack: string[], roles: string[], faces: {file: string, weight: string, subset: string}[], license?: string}>}
 */
export function readFonts() {
  const fonts = readYaml("bayberry.fonts.yml");
  for (const [name, font] of Object.entries(fonts)) {
    const problem = (message) => new Error(`bayberry.fonts.yml: ${name}: ${message}`);
    if (!MACHINE_NAME.test(name)) throw problem("the name must match " + MACHINE_NAME);
    if (!font.label) throw problem("no label");
    if (!Array.isArray(font.stack) || font.stack.length === 0) throw problem("no stack");
    if (!font.roles?.length || font.roles.some((role) => !ROLES.includes(role))) {
      throw problem(`roles must be some of ${ROLES.join(", ")}`);
    }
    font.faces ??= [];
    for (const face of font.faces) {
      if (!existsSync(new URL(`assets/fonts/${face.file}`, root))) {
        throw problem(`assets/fonts/${face.file} does not exist`);
      }
      if (!SUBSETS[face.subset]) throw problem(`unknown subset "${face.subset}"`);
      if (!/^\d{3}( \d{3})?$/.test(String(face.weight))) {
        throw problem(`weight "${face.weight}" must be one weight or a range`);
      }
    }
    if (font.faces.length && !existsSync(new URL(`assets/fonts/${font.license}`, root))) {
      throw problem("a font with files needs its license file in assets/fonts");
    }
  }
  return fonts;
}

/**
 * The brands, checked against the fonts.
 *
 * @return {Record<string, {label: string, fonts: Record<string, string>, heading_case: string}>}
 */
export function readBrands(fonts = readFonts()) {
  const brands = readYaml("bayberry.brands.yml");
  for (const [name, brand] of Object.entries(brands)) {
    const problem = (message) => new Error(`bayberry.brands.yml: ${name}: ${message}`);
    if (!MACHINE_NAME.test(name)) throw problem("the name must match " + MACHINE_NAME);
    if (!brand.label) throw problem("no label");
    if (!existsSync(new URL(`src/css/brands/${name}.css`, root))) {
      throw problem(`src/css/brands/${name}.css does not exist`);
    }
    for (const role of ROLES) {
      const font = brand.fonts?.[role];
      if (!fonts[font]?.roles.includes(role)) {
        throw problem(`its ${role} font "${font}" is not an approved ${role} font`);
      }
    }
    if (!HEADING_CASES.includes(brand.heading_case)) {
      throw problem(`heading_case must be one of ${HEADING_CASES.join(", ")}`);
    }
  }
  return brands;
}

/** The @font-face rules for every approved font. URLs are relative to dist/bayberry.css. */
export function fontFaces(fonts = readFonts()) {
  const rules = Object.values(fonts).flatMap((font) =>
    font.faces.map(
      (face) => `@font-face {
  font-family: "${font.stack[0]}";
  font-style: normal;
  font-weight: ${face.weight};
  font-display: swap;
  src: url("../assets/fonts/${face.file}") format("woff2");
  unicode-range: ${SUBSETS[face.subset]};
}`,
    ),
  );
  return `/* Generated by scripts/brands-to-css.mjs from bayberry.fonts.yml. Do not edit. */

${rules.join("\n\n")}
`;
}

/** One rule in the theme layer, after the stylesheet's defaults. */
const settingRule = (property, value) => `/* Generated by scripts/brands-to-css.mjs. Do not edit. */
@layer theme {
  :root {
    ${property}: ${value};
  }
}
`;

/**
 * The settings files: { "font-display-montserrat.css": "...", ... }.
 */
export function settingsFiles(fonts = readFonts()) {
  const files = {};
  for (const [name, font] of Object.entries(fonts)) {
    for (const role of font.roles) {
      files[`font-${role}-${name}.css`] = settingRule(`--font-${role}`, fontFamily(font.stack));
    }
  }
  for (const headingCase of HEADING_CASES) {
    files[`heading-case-${headingCase}.css`] = settingRule("--heading-case", headingCase);
  }
  return files;
}

if (process.argv[1] === fileURLToPath(import.meta.url)) {
  const fonts = readFonts();
  readBrands(fonts);

  const facesTarget = new URL("src/css/generated/fonts.css", root);
  mkdirSync(new URL("./", facesTarget), { recursive: true });
  writeFileSync(facesTarget, fontFaces(fonts));
  console.log(`Wrote ${fileURLToPath(facesTarget)}`);

  const settingsDir = new URL("dist/settings/", root);
  mkdirSync(settingsDir, { recursive: true });
  for (const [file, css] of Object.entries(settingsFiles(fonts))) {
    writeFileSync(new URL(file, settingsDir), css);
  }
  console.log(`Wrote ${fileURLToPath(settingsDir)}`);
}
