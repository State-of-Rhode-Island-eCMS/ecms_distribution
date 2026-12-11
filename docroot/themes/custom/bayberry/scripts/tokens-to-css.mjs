/**
 * Writes src/css/generated/tokens.css from bayberry.tokens.yml.
 *
 * The output mirrors what Drupal core's Design Tokens API produces: the same
 * variable names (DesignToken::getCssVariableName()) and the same value
 * serialization (each DesignTokenValue plugin's toCss()). Building the defaults
 * into the stylesheet means the theme does not depend on the core patch.
 */
import { mkdirSync, readFileSync, writeFileSync } from "node:fs";
import { fileURLToPath } from "node:url";
import { parse } from "yaml";

const root = new URL("../", import.meta.url);
const source = new URL("bayberry.tokens.yml", root);
const target = new URL("src/css/generated/tokens.css", root);

/** Named font weights core accepts, from its FontWeightAlias enum. */
const FONT_WEIGHT_ALIASES = {
  thin: 100,
  hairline: 100,
  "extra-light": 200,
  "ultra-light": 200,
  light: 300,
  normal: 400,
  regular: 400,
  book: 400,
  medium: 500,
  "semi-bold": 600,
  "demi-bold": 600,
  bold: 700,
  "extra-bold": 800,
  "ultra-bold": 800,
  black: 900,
  heavy: 900,
  "extra-black": 950,
  "ultra-black": 950,
};

/** One serializer per token type core supports today. */
const SERIALIZERS = {
  dimension: ({ value, unit }) => {
    if (!["rem", "px"].includes(unit)) {
      throw new Error(`Unsupported dimension unit "${unit}". Core allows rem and px.`);
    }
    return `${value}${unit}`;
  },
  fontFamily: (value) => [].concat(value).join(", "),
  fontWeight: (value) => {
    const weight = typeof value === "string" ? FONT_WEIGHT_ALIASES[value] : value;
    if (!Number.isInteger(weight) || weight < 1 || weight > 1000) {
      throw new Error(`Invalid font weight "${value}".`);
    }
    return String(weight);
  },
  number: (value) => String(value),
};

/** Same rule as core: underscores, spaces and dots in the path become hyphens. */
export function cssVariableName(path) {
  if (!/^[a-z0-9_\s\-.]+$/.test(path)) {
    throw new Error(
      `Token path "${path}" must be lowercase letters, digits, "_", "-", "." or spaces.`,
    );
  }
  return `--${path.replace(/[_ .]/g, "-")}`;
}

/** Flattens the DTCG tree into [variable, value] pairs. A group's $type is inherited. */
export function flatten(node, path = [], inheritedType = undefined) {
  const type = node.$type ?? inheritedType;
  if ("$value" in node) {
    const serialize = SERIALIZERS[type];
    if (!serialize) {
      throw new Error(
        `Token "${path.join(".")}" has type "${type}", which core cannot serialize yet.`,
      );
    }
    return [[cssVariableName(path.join(".")), serialize(node.$value)]];
  }
  return Object.entries(node)
    .filter(([key]) => !key.startsWith("$"))
    .flatMap(([key, child]) => flatten(child, [...path, key], type));
}

export function readTokens() {
  return flatten(parse(readFileSync(source, "utf8")));
}

if (process.argv[1] === fileURLToPath(import.meta.url)) {
  const declarations = readTokens()
    .map(([name, value]) => `    ${name}: ${value};`)
    .join("\n");
  const css = `/* Generated from bayberry.tokens.yml by scripts/tokens-to-css.mjs. Do not edit. */
@layer theme {
  :root {
${declarations}
  }
}
`;
  mkdirSync(new URL("./", target), { recursive: true });
  writeFileSync(target, css);
  console.log(`Wrote ${fileURLToPath(target)}`);
}
