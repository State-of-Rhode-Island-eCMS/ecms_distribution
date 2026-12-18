/**
 * Writes src/css/generated/tokens.css, the Tailwind theme, from the tokens.
 *
 * Sources:
 *   bayberry.tokens.yml       the tokens a site may override (core reads it)
 *   tokens/scales.yml         the closed scales every site shares
 *   tokens/fonts.yml          the font roles, with fallbacks only
 *   tokens/type-styles.yml    the type styles, one utility each
 *   src/css/base/surfaces.css the names of the color roles
 *
 * A token's variable is its path with the dots as hyphens, the rule core's
 * Design Tokens API uses (DesignToken::getCssVariableName()), and each value
 * is serialized as core's DesignTokenValue plugins do. So the defaults built
 * into the stylesheet and a site's override write the same variable, and the
 * theme renders the same with or without the core patch.
 *
 * The output has four parts:
 *   @theme             Tailwind's defaults removed, then every token whose
 *                      namespace Tailwind makes utilities from
 *   @theme reference   the color roles, so bg-surface reads var(--color-surface)
 *                      while surfaces.css gives the role its value
 *   :root              the tokens that only Bayberry's own utilities read, and
 *                      the line each fluid type style follows
 *   @utility text-*    one rule per type style
 */
import { mkdirSync, readFileSync, writeFileSync } from "node:fs";
import { fileURLToPath } from "node:url";
import { parse } from "yaml";

const root = new URL("../", import.meta.url);
const target = new URL("src/css/generated/tokens.css", root);

/** Token files, and the key pattern each allows. */
export const SOURCES = {
  // Only this script reads scales.yml. "_" is Tailwind's decimal point.
  "tokens/scales.yml": /^[a-z0-9_-]+$/,
  // The font roles' fallbacks. The site's brand settings choose the fonts.
  "tokens/fonts.yml": /^[a-z0-9-]+$/,
  // Core reads this one, and writes "_" as "-", so no underscores.
  "bayberry.tokens.yml": /^[a-z0-9-]+$/,
};

/**
 * Parses YAML into Maps, which keep the file's order. A plain object would
 * move keys such as "0" and "4" ahead of "px" and "0_5".
 */
const readYaml = (path) => parse(readFileSync(new URL(path, root), "utf8"), { mapAsMap: true });

/**
 * Tailwind namespaces whose tokens go into @theme, so Tailwind makes utilities
 * from them, in the order the theme lists them.
 */
const THEME_NAMESPACES = ["breakpoint", "spacing", "container", "font", "font-weight"];

/**
 * Tailwind defaults to remove. Text sizes and line heights are removed and
 * not put back, because Tailwind's text- and leading- utilities would ignore
 * the User Settings. The type styles take their place.
 */
const RESETS = [
  "--color-*",
  "--text-*",
  "--font-*",
  "--font-weight-*",
  "--radius-*",
  "--leading-*",
  "--tracking-*",
  "--breakpoint-*",
  "--container-*",
  // Turns off "any number" spacing: p-4 compiles, p-4.5 does not.
  "--spacing",
];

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

/** The variable this theme writes: core's rule, except "_" stays Tailwind's decimal point. */
function themeVariableName(path) {
  return `--${path.replace(/\./g, "-")}`;
}

/**
 * Flattens a DTCG tree into tokens. A group's $type is inherited.
 *
 * @return {{path: string, name: string, value: string, type: string}[]}
 */
export function flatten(node, path = [], inheritedType = undefined, keyPattern = /^[a-z0-9_-]+$/) {
  const plain = (value) =>
    value instanceof Map
      ? Object.fromEntries([...value].map(([key, child]) => [key, plain(child)]))
      : Array.isArray(value)
        ? value.map(plain)
        : value;
  const entries = node instanceof Map ? [...node] : Object.entries(node);
  const get = (key) => (node instanceof Map ? node.get(key) : node[key]);
  const type = get("$type") ?? inheritedType;
  const dotted = path.join(".");
  if (entries.some(([key]) => key === "$value")) {
    const serialize = SERIALIZERS[type];
    if (!serialize) {
      throw new Error(`Token "${dotted}" has type "${type}", which core cannot serialize yet.`);
    }
    return [
      {
        path: dotted,
        name: themeVariableName(dotted),
        value: serialize(plain(get("$value"))),
        type,
      },
    ];
  }
  return entries
    .map(([key, child]) => [String(key), child])
    .filter(([key]) => !key.startsWith("$"))
    .flatMap(([key, child]) => {
      if (!keyPattern.test(key)) {
        throw new Error(`Token key "${[...path, key].join(".")}" does not match ${keyPattern}.`);
      }
      return flatten(child, [...path, key], type, keyPattern);
    });
}

/**
 * Throws if two tokens write the same variable. That is a path declared twice,
 * or two paths that differ only in where the dots are, such as a.b-c and a-b.c.
 */
export function checkVariableNames(tokens) {
  const seen = new Map();
  for (const { path, name, source } of tokens) {
    const other = seen.get(name);
    if (other) {
      throw new Error(
        `Tokens "${other.path}" (${other.source}) and "${path}" (${source}) both write ${name}.`,
      );
    }
    seen.set(name, { path, source });
  }
}

/**
 * Every token in every source, each with the file it comes from.
 *
 * @return {{path: string, name: string, value: string, type: string, source: string}[]}
 */
export function loadTokens() {
  const tokens = Object.entries(SOURCES).flatMap(([source, keyPattern]) =>
    flatten(readYaml(source), [], undefined, keyPattern).map((token) => ({ ...token, source })),
  );
  checkVariableNames(tokens);
  return tokens;
}

/** [variable, value] pairs, for tests that only need those. */
export function readTokens() {
  return loadTokens().map(({ name, value }) => [name, value]);
}

/** The role names surfaces.css declares for the default surface, such as --color-surface. */
export function readRoles() {
  const css = readFileSync(new URL("src/css/base/surfaces.css", root), "utf8");
  const block = css.match(/(?:^|\n):root,\s*\[data-surface="default"\]\s*\{([^}]*)\}/);
  if (!block) {
    throw new Error("surfaces.css has no rule for the default surface.");
  }
  return [...block[1].matchAll(/(--[\w-]+)\s*:/g)].map(([, name]) => name);
}

const round = (number) => Number(number.toFixed(4));

/** A size in rem. A px size counts 16 to the rem, the browser default. */
export const inRem = (size) => parseFloat(size) / (size.endsWith("px") ? 16 : 1);

/**
 * The line a fluid size follows: its min at a 20rem viewport, its max at 60rem.
 *
 * DesignTokenResolver::fluidLine() works out the same line when a site overrides
 * either size. tests/fixtures/fluid-type.json holds cases for both.
 */
export function fluidLine(min, max) {
  const slope = (inRem(max) - inRem(min)) / (60 - 20);
  return `calc(${round(inRem(min) - slope * 20)}rem + ${round(slope * 100)}vw)`;
}

/**
 * The line of every fluid type style, as [variable, value] pairs. Each is a
 * variable so that a site's override of a size can bring its own line.
 */
export function readFluidLines(tokens = loadTokens()) {
  const value = (path) => tokens.find((token) => token.path === path).value;
  return tokens
    .map(({ path }) => /^text\.(.+)-min$/.exec(path)?.[1])
    .filter(Boolean)
    .map((style) => [
      `--text-${style}-fluid`,
      fluidLine(value(`text.${style}-min`), value(`text.${style}-max`)),
    ]);
}

/**
 * The type styles as { name: [[property, value], ...] }, each value ready for
 * CSS, with the User Settings multipliers in place.
 */
export function readTypeStyles(tokens = loadTokens()) {
  const byPath = new Map(tokens.map((token) => [token.path, token]));
  const alias = (style, value) => {
    const match = /^\{([^}]+)\}$/.exec(String(value).trim());
    if (!match) {
      return null;
    }
    const token = byPath.get(match[1]);
    if (!token) {
      throw new Error(`Type style "${style}" refers to "${value}", which is not a token.`);
    }
    return token;
  };
  const resolve = (style, value) => {
    const token = alias(style, value);
    return token ? `var(${token.name})` : String(value);
  };
  const tokenOnly = (style, property, value) => {
    const token = alias(style, value);
    if (!token) {
      throw new Error(`Type style "${style}": ${property} must be a token, such as "{text.body}".`);
    }
    return token;
  };

  const styles = parse(readFileSync(new URL("tokens/type-styles.yml", root), "utf8"));
  return Object.fromEntries(
    Object.entries(styles).map(([style, properties]) => {
      for (const required of ["font-size", "line-height"]) {
        if (!(required in properties)) {
          throw new Error(`Type style "${style}" has no ${required}.`);
        }
      }
      const declarations = Object.entries(properties).map(([property, value]) => {
        if (property === "font-size" && typeof value === "object") {
          const min = tokenOnly(style, "font-size min", value.min);
          const max = tokenOnly(style, "font-size max", value.max);
          // DesignTokenResolver finds a style's two sizes by these names.
          if (min.path !== `text.${style}-min` || max.path !== `text.${style}-max`) {
            throw new Error(
              `Type style "${style}" must grow from {text.${style}-min} to {text.${style}-max}.`,
            );
          }
          return [
            property,
            `clamp(${[min.name, `--text-${style}-fluid`, max.name].map((name) => `calc(var(${name}) * var(--fs))`).join(", ")})`,
          ];
        }
        if (property === "font-size") {
          return [property, `calc(var(${tokenOnly(style, property, value).name}) * var(--fs))`];
        }
        if (property === "line-height") {
          return [property, `calc(var(${tokenOnly(style, property, value).name}) * var(--lh))`];
        }
        return [property, resolve(style, value)];
      });
      return [style, declarations];
    }),
  );
}

/** The whole generated stylesheet. */
export function generate() {
  const tokens = loadTokens();
  const namespace = (token) =>
    THEME_NAMESPACES.find((name) => token.path === name || token.path.startsWith(`${name}.`));
  const theme = THEME_NAMESPACES.flatMap((name) =>
    tokens.filter((token) => namespace(token) === name),
  );
  const plain = tokens.filter((token) => !namespace(token));
  const fluid = readFluidLines(tokens).map(([name, value]) => ({ name, value }));
  const declarations = (list, indent) =>
    list.map(({ name, value }) => `${indent}${name}: ${value};`).join("\n");

  const utilities = Object.entries(readTypeStyles(tokens))
    .map(
      ([style, properties]) =>
        `@utility text-${style} {\n${properties.map(([property, value]) => `  ${property}: ${value};`).join("\n")}\n}`,
    )
    .join("\n\n");

  return `/* Generated by scripts/tokens-to-css.mjs from bayberry.tokens.yml, tokens/ and the roles in src/css/base/surfaces.css. Do not edit. */

@theme {
${RESETS.map((name) => `  ${name}: initial;`).join("\n")}

${declarations(theme, "  ")}
}

@theme reference {
${readRoles()
  .map((name) => `  ${name}: currentcolor;`)
  .join("\n")}
}

@layer theme {
  :root {
${declarations([...plain, ...fluid], "    ")}
  }
}

${utilities}
`;
}

if (process.argv[1] === fileURLToPath(import.meta.url)) {
  mkdirSync(new URL("./", target), { recursive: true });
  writeFileSync(target, generate());
  console.log(`Wrote ${fileURLToPath(target)}`);
}
