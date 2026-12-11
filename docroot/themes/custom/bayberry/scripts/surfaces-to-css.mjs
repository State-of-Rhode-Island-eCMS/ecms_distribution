/**
 * Writes src/css/generated/surfaces.css from src/css/brand/surfaces.css.
 *
 * surfaces.css is authored with light-dark(<light>, <dark>) so each role
 * states both schemes on one line. Browsers before Safari 17.5, Chrome 123 and
 * Firefox 120 don't support light-dark(), and the Tailwind build does not
 * lower it inside custom properties. This script expands each surface rule
 * into three rules that every browser understands:
 *
 *   <surface>                                  light values
 *   @media (prefers-color-scheme: dark)        dark values, unless html.light
 *   html.dark <surface>                        dark values, forced
 *
 * Everything else in the file passes through unchanged.
 */
import { mkdirSync, readFileSync, writeFileSync } from "node:fs";
import { fileURLToPath } from "node:url";

const root = new URL("../", import.meta.url);
const source = new URL("src/css/brand/surfaces.css", root);
const target = new URL("src/css/generated/surfaces.css", root);

const RULE =
  /(^|\n)((?::root|\[data-surface="[\w-]+"\])(?:,\s*(?::root|\[data-surface="[\w-]+"\]))*)\s*\{([^}]*light-dark\([^}]*)\}/g;
const DECLARATION = /(--[\w-]+):\s*light-dark\(\s*([^,]+?)\s*,\s*([^)]+\))\s*\);/g;

/** Scopes a surface selector under a condition on the root element. */
function under(rootSelector, selectors) {
  return selectors
    .map((selector) => (selector === ":root" ? rootSelector : `${rootSelector} ${selector}`))
    .join(",\n");
}

function block(selector, declarations, indent = "") {
  const body = declarations.map(([name, value]) => `${indent}  ${name}: ${value};`).join("\n");
  return `${selector
    .split("\n")
    .map((line) => indent + line)
    .join("\n")} {\n${body}\n${indent}}`;
}

export function expand(css) {
  return css.replace(RULE, (_, lead, selectorList, body) => {
    const selectors = selectorList.split(",").map((selector) => selector.trim());
    const roles = [...body.matchAll(DECLARATION)];
    const declared = (body.match(/--[\w-]+\s*:/g) ?? []).length;
    if (roles.length !== declared) {
      throw new Error(
        `Every role in "${selectors.join(", ")}" must be light-dark(<light>, <dark>).`,
      );
    }
    const light = roles.map(([, name, value]) => [name, value]);
    const dark = roles.map(([, name, , value]) => [name, value]);
    return [
      lead + block(selectors.join(",\n"), light),
      `@media (prefers-color-scheme: dark) {\n${block(under(":root:not(.light)", selectors), dark, "  ")}\n}`,
      block(under(":root.dark", selectors), dark),
    ].join("\n\n");
  });
}

if (process.argv[1] === fileURLToPath(import.meta.url)) {
  const header =
    "/* Generated from src/css/brand/surfaces.css by scripts/surfaces-to-css.mjs. Do not edit. */\n";
  mkdirSync(new URL("./", target), { recursive: true });
  writeFileSync(target, header + expand(readFileSync(source, "utf8")));
  console.log(`Wrote ${fileURLToPath(target)}`);
}
