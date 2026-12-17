/**
 * Guards the token system: surfaces, color roles, contrast and type styles.
 *
 * Adapted from the Crystal Coast project's tests/tokens.test.ts. Run with
 * `npm test`.
 */
import assert from "node:assert/strict";
import { existsSync, readdirSync, readFileSync } from "node:fs";
import { describe, it } from "node:test";
import { parse } from "yaml";
import {
  checkVariableNames,
  cssVariableName,
  fluidLine,
  inRem,
  loadTokens,
  readFluidLines,
  readRoles,
  readTypeStyles,
} from "../scripts/tokens-to-css.mjs";

const read = (path) => readFileSync(new URL(`../${path}`, import.meta.url), "utf8");
const withoutComments = (css) => css.replace(/\/\*[\s\S]*?\*\//g, "");

const colorsCss = read("src/css/base/colors.css");
const surfacesCss = read("src/css/base/surfaces.css");
const themeCss = read("src/css/base/theme.css");
// Written by `npm run generate`, which `npm test` runs first.
const generatedCss = read("src/css/generated/tokens.css");
const entryCss = read("src/css/bayberry.css");

/** Tailwind source that lives in a component folder. */
const componentsDir = new URL("../components/", import.meta.url);
const COMPONENT_STYLES = readdirSync(componentsDir, { recursive: true })
  .filter((file) => file.endsWith(".tailwind.css"))
  .sort();
const componentCss = COMPONENT_STYLES.map((file) =>
  readFileSync(new URL(file, componentsDir), "utf8"),
).join("\n");

const TOKENS = loadTokens();

const DEFAULT_SURFACE = "default";
const SCHEMES = ["light", "dark"];

/** Every --bb-* primitive a stylesheet defines, and its hex value. */
function primitives(css) {
  return Object.fromEntries(
    [...css.matchAll(/(--bb-[\w-]+):\s*(#[0-9a-f]{6});/gi)].map(([, name, hex]) => [name, hex]),
  );
}

const system = primitives(colorsCss);

const palettesDir = new URL("../src/css/palettes/", import.meta.url);
const PALETTES = readdirSync(palettesDir)
  .filter((file) => file.endsWith(".css"))
  .map((file) => file.slice(0, -".css".length))
  .sort();
const paletteCss = (name) => read(`src/css/palettes/${name}.css`);

/** The custom properties declared in the rule for one surface. */
function surfaceBlock(surface) {
  const selector =
    surface === DEFAULT_SURFACE
      ? String.raw`:root,\s*\[data-surface="default"\]`
      : String.raw`\[data-surface="${surface}"\]`;
  const match = surfacesCss.match(new RegExp(String.raw`(?:^|\n)${selector}\s*\{([^}]*)\}`));
  assert.ok(match, `No rule for the ${surface} surface`);
  return Object.fromEntries(
    [...match[1].matchAll(/(--[\w-]+):\s*([^;]+);/g)].map(([, name, value]) => [
      name,
      value.trim(),
    ]),
  );
}

const SURFACES = [
  ...new Set([...surfacesCss.matchAll(/\[data-surface="([\w-]+)"\]/g)].map(([, name]) => name)),
];
const ROLES = Object.keys(surfaceBlock(DEFAULT_SURFACE));

/** The primitives surfaces.css uses that a palette, not colors.css, must define. */
const PALETTE_PRIMITIVES = [
  ...new Set(
    [...withoutComments(surfacesCss).matchAll(/var\((--bb-[\w-]+)\)/g)].map(([, name]) => name),
  ),
]
  .filter((name) => !(name in system))
  .sort();

/** A surface's roles resolved to hex for one palette and scheme. */
function resolved(palette, surface, scheme) {
  const colors = { ...system, ...primitives(paletteCss(palette)) };
  return Object.fromEntries(
    Object.entries(surfaceBlock(surface)).map(([role, value]) => {
      const match = value.match(/^light-dark\(var\((--bb-[\w-]+)\),\s*var\((--bb-[\w-]+)\)\)$/);
      assert.ok(
        match,
        `${role} on ${surface} must be light-dark(var(--bb-…), var(--bb-…)), got "${value}"`,
      );
      const primitive = match[scheme === "light" ? 1 : 2];
      assert.ok(
        colors[primitive],
        `${role} on ${surface} uses ${primitive}, which neither colors.css nor the ${palette} palette defines`,
      );
      return [role, colors[primitive]];
    }),
  );
}

function luminance(hex) {
  const [r, g, b] = [1, 3, 5].map((i) => {
    const channel = parseInt(hex.slice(i, i + 2), 16) / 255;
    return channel <= 0.03928 ? channel / 12.92 : ((channel + 0.055) / 1.055) ** 2.4;
  });
  return 0.2126 * r + 0.7152 * g + 0.0722 * b;
}

function contrast(a, b) {
  const [hi, lo] = [luminance(a), luminance(b)].sort((x, y) => y - x);
  return (hi + 0.05) / (lo + 0.05);
}

/** [foreground role, background role, minimum ratio]. WCAG 2.1 AA. */
const PAIRS = [
  // Text: 4.5:1.
  ["--color-on-surface", "--color-surface", 4.5],
  ["--color-on-surface-muted", "--color-surface", 4.5],
  ["--color-heading", "--color-surface", 4.5],
  ["--color-link", "--color-surface", 4.5],
  ["--color-link-hover", "--color-surface", 4.5],
  ["--color-error", "--color-surface", 4.5],
  ["--color-on-action", "--color-action", 4.5],
  ["--color-on-action-hover", "--color-action-hover", 4.5],
  ["--color-on-accent", "--color-accent", 4.5],
  ["--color-on-tag", "--color-tag", 4.5],
  ["--color-on-icon-disc", "--color-icon-disc", 4.5],
  ["--color-on-field", "--color-field", 4.5],
  // Controls, focus and status indicators: 3:1.
  ["--color-action", "--color-surface", 3],
  ["--color-border-strong", "--color-surface", 3],
  // A field is found by its edge against the surface it sits on.
  ["--color-field-border", "--color-surface", 3],
  ["--color-focus-ring", "--color-surface", 3],
  ["--color-focus-halo", "--color-focus-ring", 3],
  ["--color-status-open", "--color-surface", 3],
  ["--color-status-closed", "--color-surface", 3],
];

describe("surfaces", () => {
  it("includes the default surface", () => {
    assert.ok(SURFACES.includes(DEFAULT_SURFACE));
  });

  for (const surface of SURFACES) {
    it(`${surface} defines every role, so it nests safely`, () => {
      assert.deepEqual(Object.keys(surfaceBlock(surface)).sort(), [...ROLES].sort());
    });

    for (const palette of PALETTES) {
      for (const scheme of SCHEMES) {
        it(`${surface} meets WCAG AA contrast with the ${palette} palette in ${scheme} mode`, () => {
          const colors = resolved(palette, surface, scheme);
          const failures = PAIRS.map(([fg, bg, min]) => [
            fg,
            bg,
            min,
            contrast(colors[fg], colors[bg]),
          ])
            .filter(([, , min, ratio]) => ratio < min)
            .map(([fg, bg, min, ratio]) => `${fg} on ${bg}: ${ratio.toFixed(2)}:1, needs ${min}:1`);
          assert.deepEqual(failures, []);
        });
      }
    }
  }

  it("keeps the Official Bar darker than the header in both schemes", () => {
    for (const palette of PALETTES) {
      for (const scheme of SCHEMES) {
        const bar = resolved(palette, "official", scheme)["--color-surface"];
        const header = resolved(palette, "primary", scheme)["--color-surface"];
        assert.ok(luminance(bar) < luminance(header), palette + " in " + scheme);
      }
    }
  });

  it("uses the approved light-mode bar colors without recoloring the footer", () => {
    for (const [palette, color] of Object.entries({
      evergreen: "#0b241b",
      governor: "#040d40",
      governor_inaugural: "#0f1a4a",
    })) {
      assert.equal(resolved(palette, "official", "light")["--color-surface"], color);
      assert.equal(
        resolved(palette, "inverse", "light")["--color-surface"],
        primitives(paletteCss(palette))["--bb-ink-900"],
      );
    }
  });

  it("matches the Theme options of the Dynamic Section component", () => {
    const file = new URL(
      "../components/dynamic-section/dynamic-section.component.yml",
      import.meta.url,
    );
    if (!existsSync(file)) return;
    const options = parse(readFileSync(file, "utf8")).props.properties.surface.enum;
    // "inherit" sets no surface. "official" is the top bar's alone, not an editor choice.
    const expected = SURFACES.filter((name) => name !== "official");
    assert.deepEqual(options.filter((name) => name !== "inherit").sort(), expected.sort());
  });
});

describe("palettes", () => {
  it("include the default palette", () => {
    const settings = parse(read("config/install/bayberry.settings.yml"));
    assert.ok(PALETTES.includes(settings.palette), `No palette named "${settings.palette}"`);
  });

  it("include every palette a recipe chooses", () => {
    const recipesDir = new URL("../recipes/", import.meta.url);
    const chosen = readdirSync(recipesDir)
      .map((recipe) => new URL(`${recipe}/recipe.yml`, recipesDir))
      .filter((file) => existsSync(file))
      .map((file) => parse(readFileSync(file, "utf8"))?.config?.actions?.["bayberry.settings"])
      .flatMap((actions) => {
        const brand = actions?.setBayberryBrand;
        return brand && "palette" in brand ? [brand.palette] : [];
      });
    assert.deepEqual(
      chosen.filter((name) => !PALETTES.includes(name)),
      [],
    );
  });

  for (const palette of PALETTES) {
    it(`${palette} has a machine name the theme setting accepts`, () => {
      // Same pattern as bayberry.settings:palette in config/schema/bayberry.schema.yml.
      assert.match(palette, /^[a-z][a-z0-9_]*$/);
    });

    it(`${palette} defines exactly the primitives surfaces.css needs`, () => {
      assert.deepEqual(Object.keys(primitives(paletteCss(palette))).sort(), PALETTE_PRIMITIVES);
    });

    it(`${palette} defines nothing but primitives, each a six-digit hex color`, () => {
      // A palette ships as its own file on its own sites, so anything else in
      // it, such as a role, a plain property or a rule for one surface, would
      // escape the tests.
      const rule = withoutComments(paletteCss(palette))
        .trim()
        .match(/^:root\s*\{([^{}]*)\}$/);
      assert.ok(rule, "A palette is one :root rule");
      const declarations = rule[1]
        .split(";")
        .map((declaration) => declaration.trim())
        .filter(Boolean);
      assert.deepEqual(
        declarations.filter((text) => !/^--bb-[\w-]+:\s*#[0-9a-f]{6}$/i.test(text)),
        [],
      );
      assert.deepEqual(
        declarations.map((text) => text.split(":")[0]).sort(),
        PALETTE_PRIMITIVES,
        "A primitive is missing, extra or declared twice",
      );
    });
  }
});

describe("Tailwind theme", () => {
  const reference = generatedCss.match(/@theme reference\s*\{([^}]*)\}/);

  it("names every role in Tailwind's color namespace", () => {
    assert.deepEqual(
      ROLES.filter((role) => !role.startsWith("--color-")),
      [],
    );
  });

  it("registers every role as a color utility, and nothing else", () => {
    // "reference" makes bg-surface read var(--color-surface) without Tailwind
    // writing a value of its own at :root, so surfaces.css sets every role.
    assert.ok(reference, "The generated theme has no @theme reference block");
    const registered = [...reference[1].matchAll(/(--[\w-]+):/g)].map(([, name]) => name);
    assert.deepEqual(registered.sort(), [...ROLES].sort());
    assert.deepEqual(readRoles().sort(), [...ROLES].sort());
  });

  it("removes Tailwind's own colors, sizes, fonts, radii and line heights", () => {
    for (const reset of ["--color-*", "--text-*", "--font-*", "--radius-*", "--leading-*"]) {
      assert.ok(
        generatedCss.includes(`${reset}: initial;`),
        `The generated theme does not remove ${reset}`,
      );
    }
  });
});

describe("type styles", () => {
  const utilities = [
    ...`${generatedCss}\n${componentCss}`.matchAll(/@utility (text-[\w-]+)\s*\{([\s\S]*?)\n\}/g),
  ];

  it("has type styles to check", () => {
    assert.ok(utilities.length > 0);
    assert.deepEqual(
      Object.keys(readTypeStyles(TOKENS)).map((style) => `text-${style}`),
      utilities.map(([, name]) => name).filter((name) => !componentCss.includes(`${name} {`)),
    );
  });

  it("scale with the font-size and line-height settings", () => {
    const fixed = utilities
      .filter(([, , body]) => !body.includes("var(--fs)") || !body.includes("var(--lh)"))
      .map(([, name]) => name);
    assert.deepEqual(fixed, []);
  });

  it("never share a name with a color utility", () => {
    const colorNames = ROLES.map((role) => `text-${role.slice("--color-".length)}`);
    assert.deepEqual(
      utilities.map(([, name]) => name).filter((name) => colorNames.includes(name)),
      [],
    );
  });

  it("import each component stylesheet exactly once", () => {
    const imports = [
      ...withoutComments(entryCss).matchAll(/@import\s+["']\.\.\/\.\.\/components\/([^"']+)["']/g),
    ]
      .map(([, file]) => file)
      .sort();
    assert.deepEqual(imports, COMPONENT_STYLES);
  });
});

describe("design tokens", () => {
  const siteTokens = TOKENS.filter(({ source }) => source === "bayberry.tokens.yml");

  it("have one name: a token's variable is the one core writes for its path", () => {
    // Core turns font.display into --font-display, the variable the
    // font-display class reads, so a site's override needs no mapping.
    assert.ok(siteTokens.length > 0);
    assert.deepEqual(
      siteTokens
        .filter(({ path, name }) => cssVariableName(path) !== name)
        .map(({ path, name }) => `${path}: ${name}`),
      [],
    );
  });

  it("never write the same variable twice", () => {
    const token = (path) => ({ path, name: cssVariableName(path), source: "test" });
    assert.throws(() => checkVariableNames([token("a.b-c"), token("a-b.c")]), /both write --a-b-c/);
    assert.throws(() => checkVariableNames([token("a.b"), token("a.b")]), /both write --a-b/);
    assert.doesNotThrow(() => checkVariableNames(TOKENS));
  });

  it("start with no provider name, so the variable matches Tailwind's", () => {
    assert.deepEqual(
      TOKENS.filter(({ path }) => path.startsWith("bayberry.")).map(({ path }) => path),
      [],
    );
  });

  it("keep the --bb- prefix for primitives, and primitives out of the token files", () => {
    assert.deepEqual(
      TOKENS.filter(({ name }) => name.startsWith("--bb-")).map(({ path }) => path),
      [],
    );
  });

  it("define every variable the hand-written CSS and the logo read", () => {
    const cssDir = new URL("../src/css/", import.meta.url);
    const sources = [
      ...readdirSync(cssDir, { recursive: true })
        .filter((file) => file.endsWith(".css") && !file.startsWith("generated"))
        .map((file) => [`src/css/${file}`, readFileSync(new URL(file, cssDir), "utf8")]),
      ...COMPONENT_STYLES.map((file) => [
        `components/${file}`,
        readFileSync(new URL(file, componentsDir), "utf8"),
      ]),
      ["logo.svg", read("logo.svg")],
    ];
    const declared = new Set([
      ...TOKENS.map(({ name }) => name),
      ...ROLES,
      // Set on <html> by the User Settings menu.
      "--fontSizeModifier",
      "--lineHeightModifier",
      "--wordSpaceModifier",
      ...sources.flatMap(([, text]) =>
        [...withoutComments(text).matchAll(/(--[\w-]+)\s*:/g)].map(([, name]) => name),
      ),
    ]);
    const missing = sources.flatMap(([file, text]) =>
      [...withoutComments(text).matchAll(/var\(\s*(--[\w-]+)/g)]
        .map(([, name]) => name)
        .filter((name) => !declared.has(name) && !name.startsWith("--tw-"))
        .map((name) => `${file}: ${name}`),
    );
    assert.deepEqual(missing, []);
  });

  describe("the site contract: a recipe's token overrides", () => {
    // bayberry.tokens.yml is the contract: the only tokens a site may
    // override, and only for the whole page. A core.design_token entity whose
    // path matches no token writes a variable nothing reads, and the override
    // silently does nothing. Fonts and colors are not tokens a site overrides:
    // the palette and the brand settings choose them.
    const recipesDir = new URL("../recipes/", import.meta.url);
    const overrides = readdirSync(recipesDir, { recursive: true })
      .filter((file) => /(^|\/)core\.design_token\.[\w]+\.yml$/.test(file))
      .map((file) => [file, parse(readFileSync(new URL(file, recipesDir), "utf8"))]);
    const byPath = new Map(siteTokens.map((token) => [token.path, token]));

    it("name a token in bayberry.tokens.yml, with its type", () => {
      const wrong = overrides
        .filter(([, config]) => byPath.get(config.path)?.type !== config.type)
        .map(([file, config]) => `${file}: ${config.path} (${config.type})`);
      assert.deepEqual(wrong, []);
    });

    // Core's Dimension::defaultConfiguration() supplies px on config import.
    function headingSize(fallback, override) {
      if (override === undefined) return inRem(fallback);
      const { value, unit = "px" } = override;
      assert.ok(Number.isFinite(value), "A heading size needs a number");
      assert.ok(["px", "rem"].includes(unit), `Unsupported heading unit: ${unit}`);
      return inRem(`${value}${unit}`);
    }

    it("read an omitted heading unit as px, matching Drupal's config import", () => {
      assert.equal(headingSize("4rem", { value: 48 }), 3);
      assert.equal(headingSize("4rem", { value: 3 }), 3 / 16);
      assert.equal(headingSize("4rem", { value: 3, unit: "rem" }), 3);
      assert.equal(headingSize("64px"), 4);
      assert.throws(() => headingSize("4rem", { value: 3, unit: "em" }), /Unsupported/);
    });

    it("keep each fluid heading's sizes in order, and within what zoom can make up for", () => {
      for (const recipe of readdirSync(recipesDir)) {
        const size = (path) => {
          const own = overrides.find(
            ([file, config]) => file.startsWith(`${recipe}/`) && config.path === path,
          );
          return headingSize(byPath.get(path).value, own?.[1].scopes?.[":root"]);
        };
        for (const style of ["h1", "h2"]) {
          const [min, max] = [size(`text.${style}-min`), size(`text.${style}-max`)];
          assert.ok(min <= max, `${recipe}: text.${style}-min is larger than its max`);
          // Text that grows more than 2.5 times with the viewport can fail
          // WCAG 1.4.4, because zooming in also narrows the viewport.
          assert.ok(max <= min * 2.5, `${recipe}: text.${style} grows too far for WCAG 1.4.4`);
        }
      }
    });

    it("apply to the whole page, at :root", () => {
      // To change one band, use a component option, such as the Dynamic
      // Section's Spacing.
      for (const [file, config] of overrides) {
        assert.deepEqual(Object.keys(config.scopes ?? {}), [":root"], file);
      }
    });
  });
});

describe("scales", () => {
  const value = (path) => TOKENS.find((token) => token.path === path)?.value;
  const rem = (path) => {
    assert.match(value(path) ?? "", /^[\d.]+rem$/, `${path} is not a rem value`);
    return parseFloat(value(path));
  };
  const under = (group) =>
    TOKENS.filter(({ path }) => path.startsWith(`${group}.`)).map((token) => ({
      ...token,
      key: token.path.slice(group.length + 1),
    }));
  const STEP = /^\d+(_\d+)?$/;
  const spacing = under("spacing");
  const steps = spacing.filter(({ key }) => STEP.test(key));

  it("closes Tailwind's spacing scale and its widths", () => {
    // Without these two lines every number is a valid step again: p-4.5, w-136.
    assert.match(generatedCss, /^\s*--spacing:\s*initial;/m);
    assert.match(generatedCss, /^\s*--container-\*:\s*initial;/m);
  });

  it("keeps the scales out of the file core reads, so no site changes them", () => {
    assert.deepEqual(
      TOKENS.filter(
        ({ path, source }) =>
          source === "bayberry.tokens.yml" && /^(breakpoint|container)\.|^spacing\.\d/.test(path),
      ).map(({ path }) => path),
      [],
    );
  });

  it("numbers each spacing step by its size: a step is 4px, so --spacing-4 is 1rem", () => {
    assert.ok(steps.length > 10);
    const wrong = steps
      .filter(({ key, value }) => {
        const expected = Number(key.replace("_", ".")) * 0.25;
        return expected === 0 ? value !== "0px" : value !== `${expected}rem`;
      })
      .map(({ name, value }) => `${name}: ${value}`);
    assert.deepEqual(wrong, []);
  });

  it("keeps spacing steps whole: 2 and 6px at the small end, then multiples of 4px", () => {
    const off = steps
      .map(({ key }) => Number(key.replace("_", ".")) * 4)
      .filter((px) => ![0, 2, 6].includes(px) && px % 4 !== 0);
    assert.deepEqual(off, []);
  });

  it("names no spacing step after a width, which it would replace", () => {
    const widths = under("container").map(({ key }) => key);
    assert.ok(widths.length > 0);
    assert.deepEqual(
      spacing.map(({ key }) => key).filter((key) => widths.includes(key)),
      [],
    );
  });

  it("takes every type size from the size scale, none under 12px", () => {
    const SIZES = [12, 14, 16, 18, 20, 24, 28, 32, 40, 48, 56, 64];
    const tokens = under("text").map(({ name, value }) => [name, value]);
    // A component's own sizes, written in its .tailwind.css.
    const literal = [
      ...withoutComments(componentCss).matchAll(/font-size:\s*calc\(([\d.]+rem)/g),
    ].map(([, size]) => ["component", size]);
    assert.ok(literal.length > 0);
    const off = [...tokens, ...literal]
      .filter(([, size]) => !SIZES.includes(parseFloat(size) * 16))
      .map(([name, size]) => `${name}: ${size}`);
    assert.deepEqual(off, []);
  });

  it("takes every line height from the line-height scale", () => {
    const LEADING = ["1", "1.1", "1.25", "1.625"];
    const literal = [
      ...withoutComments(componentCss).matchAll(/line-height:\s*calc\(([\d.]+) \*/g),
    ].map(([, height]) => ["component", height]);
    const off = [...under("leading").map(({ name, value }) => [name, value]), ...literal]
      .filter(([, height]) => !LEADING.includes(height))
      .map(([name, height]) => `${name}: ${height}`);
    assert.deepEqual(off, []);
  });

  it("takes letter spacing from the two steps in theme.css", () => {
    assert.match(themeCss, /--tracking-wide:\s*0\.025em;/);
    assert.match(themeCss, /--tracking-caps:\s*0\.15em;/);
    const used = [
      ...Object.values(readTypeStyles(TOKENS))
        .flat()
        .filter(([property]) => property === "letter-spacing")
        .map(([, value]) => value),
      ...[...withoutComments(componentCss).matchAll(/letter-spacing:\s*([^;]+);/g)].map(
        ([, value]) => value.trim(),
      ),
    ];
    assert.ok(used.length > 0);
    assert.deepEqual(
      used.filter((value) => !/^var\(--tracking-(wide|caps)\)$/.test(value)),
      [],
    );
  });

  it("sets the page widths in multiples of 4rem, and the named spaces on the spacing scale", () => {
    assert.deepEqual(
      ["page-width", "page-width-narrow", "prose-width"].filter((path) => rem(path) % 4 !== 0),
      [],
    );
    const stepValues = steps.map(({ value }) => value);
    assert.deepEqual(
      spacing
        .filter(({ source, key }) => source === "bayberry.tokens.yml" && !STEP.test(key))
        .filter(({ value }) => !stepValues.includes(value))
        .map(({ path, value }) => `${path}: ${value}`),
      [],
    );
  });

  it("works out a fluid heading's line from its two sizes", () => {
    // DesignTokenHooksTest runs the same cases through the PHP version.
    const { cases } = JSON.parse(read("tests/fixtures/fluid-type.json"));
    assert.ok(cases.length > 0);
    for (const { name, min, max, line } of cases) {
      assert.equal(fluidLine(min, max), line, name);
    }
  });

  it("scales the fluid headings from a 20rem to a 60rem viewport", () => {
    const lines = readFluidLines(TOKENS);
    assert.deepEqual(
      lines.map(([name]) => name),
      ["--text-h1-fluid", "--text-h2-fluid"],
    );
    for (const [name, line] of lines) {
      const style = name.slice(2, -"-fluid".length).replace("text-", "text.");
      const [, start, slope] = line.match(/^calc\((-?[\d.]+)rem \+ (-?[\d.]+)vw\)$/).map(Number);
      const at = (viewport) => start + (slope * viewport) / 100;
      assert.ok(Math.abs(at(20) - rem(`${style}-min`)) < 0.001, `${name} at 20rem`);
      assert.ok(Math.abs(at(60) - rem(`${style}-max`)) < 0.001, `${name} at 60rem`);
      assert.ok(generatedCss.includes(`${name}: ${line};`), `${name} is not in the stylesheet`);
      // The rule reads the line from its variable, so a site can replace it.
      assert.ok(generatedCss.includes(`calc(var(${name}) * var(--fs))`), `${name} is not used`);
    }
  });

  it("uses tokens instead of literal rem lengths in handwritten CSS", () => {
    const sources = [
      ...readdirSync(new URL("../src/css/", import.meta.url), { recursive: true })
        .filter((file) => /^(?:base|drupal)\/.*\.css$/.test(file))
        .map((file) => `src/css/${file}`),
      ...COMPONENT_STYLES.map((file) => `components/${file}`),
    ];
    const raw = sources.flatMap((file) =>
      [
        ...withoutComments(read(file))
          // The component typography test checks these sizes against the scale.
          .replace(/font-size:\s*calc\([\d.]+rem\s*\*\s*var\(--fs\)\);/g, "")
          .matchAll(/[\d.]+rem\b/g),
      ].map(([value]) => `${file}: ${value}`),
    );
    assert.deepEqual(raw, []);
  });

  it("keeps primitives out of everything but the color files", () => {
    // Components and hand-written CSS use roles and system tokens. Only
    // colors.css, the palettes and surfaces.css may name a --bb-* primitive.
    const cssDir = new URL("../src/css/", import.meta.url);
    const allowed = /^(base\/colors\.css|base\/surfaces\.css|palettes\/|generated\/)/;
    const leaks = readdirSync(cssDir, { recursive: true })
      .filter((file) => file.endsWith(".css") && !allowed.test(file))
      .filter((file) => /var\(\s*--bb-/.test(readFileSync(new URL(file, cssDir), "utf8")))
      .concat(/var\(\s*--bb-/.test(componentCss) ? ["components/*.tailwind.css"] : []);
    assert.deepEqual(leaks, []);
  });
});
