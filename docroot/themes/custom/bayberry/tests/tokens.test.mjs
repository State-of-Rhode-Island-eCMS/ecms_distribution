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
import { readTokens } from "../scripts/tokens-to-css.mjs";

const read = (path) => readFileSync(new URL(`../${path}`, import.meta.url), "utf8");
const withoutComments = (css) => css.replace(/\/\*[\s\S]*?\*\//g, "");

const colorsCss = read("src/css/base/colors.css");
const surfacesCss = read("src/css/base/surfaces.css");
const themeCss = read("src/css/base/theme.css");
const typographyCss = read("src/css/base/typography.css");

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
  ["--on-surface", "--surface", 4.5],
  ["--on-surface-muted", "--surface", 4.5],
  ["--heading", "--surface", 4.5],
  ["--link", "--surface", 4.5],
  ["--link-hover", "--surface", 4.5],
  ["--error", "--surface", 4.5],
  ["--on-action", "--action", 4.5],
  ["--on-action-hover", "--action-hover", 4.5],
  ["--on-accent", "--accent", 4.5],
  ["--on-tag", "--tag", 4.5],
  ["--on-icon-disc", "--icon-disc", 4.5],
  ["--on-field", "--field", 4.5],
  // Controls, focus and status indicators: 3:1.
  ["--action", "--surface", 3],
  ["--border-strong", "--surface", 3],
  // A field is found by its edge against the surface it sits on.
  ["--field-border", "--surface", 3],
  ["--focus-ring", "--surface", 3],
  ["--focus-halo", "--focus-ring", 3],
  ["--status-open", "--surface", 3],
  ["--status-closed", "--surface", 3],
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
      .flatMap((actions) => (actions ? [actions.simpleConfigUpdate?.palette] : []));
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

    it(`${palette} defines nothing but primitives`, () => {
      // A palette ships as its own file on its own sites, so anything else in
      // it, such as a role or a rule for one surface, would escape the tests.
      const declared = [...withoutComments(paletteCss(palette)).matchAll(/(--[\w-]+)\s*:/g)].map(
        ([, name]) => name,
      );
      assert.deepEqual(declared.sort(), PALETTE_PRIMITIVES);
      assert.match(withoutComments(paletteCss(palette)).trim(), /^:root\s*\{[^{}]*\}$/);
    });
  }
});

describe("Tailwind theme mapping", () => {
  const mapped = [...themeCss.matchAll(/--color-([\w-]+):\s*var\(--([\w-]+)\);/g)];

  it("maps every role to a color utility, and nothing else", () => {
    assert.deepEqual(mapped.map(([, utility]) => `--${utility}`).sort(), [...ROLES].sort());
  });

  it("maps each color utility to the role of the same name", () => {
    assert.deepEqual(
      mapped.filter(([, utility, role]) => utility !== role),
      [],
    );
  });
});

describe("type styles", () => {
  const utilities = [...typographyCss.matchAll(/@utility (text-[\w-]+)\s*\{([^}]*)\}/g)];

  it("has type styles to check", () => {
    assert.ok(utilities.length > 0);
  });

  it("scale with the font-size and line-height settings", () => {
    const fixed = utilities
      .filter(([, , body]) => !body.includes("var(--fs)") || !body.includes("var(--lh)"))
      .map(([, name]) => name);
    assert.deepEqual(fixed, []);
  });

  it("never share a name with a color utility", () => {
    const colorNames = ROLES.map((role) => `text-${role.slice(2)}`);
    assert.deepEqual(
      utilities.map(([, name]) => name).filter((name) => colorNames.includes(name)),
      [],
    );
  });
});

describe("design tokens", () => {
  const defined = new Set(readTokens().map(([name]) => name));
  const cssDir = new URL("../src/css/", import.meta.url);
  const files = readdirSync(cssDir, { recursive: true }).filter(
    (file) => file.endsWith(".css") && !file.startsWith("generated"),
  );

  it("are read directly, not through a Tailwind theme name", () => {
    // Tailwind writes --font-display, --color-surface and the rest once at
    // :root, so var(--font-display) ignores a token override or a surface
    // scoped to part of the page.
    const aliases = [...themeCss.matchAll(/^\s*(--[\w-]+):\s*var\(/gm)].map(([, name]) => name);
    assert.ok(aliases.length > 0);
    const indirect = files.flatMap((file) =>
      [
        ...withoutComments(readFileSync(new URL(file, cssDir), "utf8")).matchAll(
          /var\(\s*(--[\w-]+)/g,
        ),
      ]
        .map(([, name]) => name)
        .filter((name) => aliases.includes(name))
        .map((name) => `${file}: ${name}`),
    );
    assert.deepEqual(indirect, []);
  });

  it("defines every --bayberry-* variable the stylesheets use", () => {
    const missing = files.flatMap((file) =>
      [
        ...withoutComments(readFileSync(new URL(file, cssDir), "utf8")).matchAll(
          /var\(\s*(--bayberry-[\w-]+)/g,
        ),
      ]
        .map(([, name]) => name)
        .filter((name) => !defined.has(name))
        .map((name) => `${file}: ${name}`),
    );
    assert.deepEqual(missing, []);
  });
});

describe("scales", () => {
  const tokens = Object.fromEntries(readTokens());
  const rem = (name) => {
    assert.match(tokens[name] ?? "", /^[\d.]+rem$/, `${name} is not a rem value`);
    return parseFloat(tokens[name]);
  };
  const names = (prefix) => Object.keys(tokens).filter((name) => name.startsWith(prefix));

  /** The steps theme.css gives a namespace, as { step: value }. */
  const themeSteps = (namespace) =>
    Object.fromEntries(
      [
        ...withoutComments(themeCss).matchAll(
          new RegExp(String.raw`^\s*--${namespace}-([\w]+):\s*([^;]+);`, "gm"),
        ),
      ].map(([, step, value]) => [step, value.trim()]),
    );
  const spacing = themeSteps("spacing");

  it("closes Tailwind's spacing scale and its widths", () => {
    // Without these two lines every number is a valid step again: p-4.5, w-136.
    assert.match(themeCss, /^\s*--spacing:\s*initial;/m);
    assert.match(themeCss, /^\s*--container-\*:\s*initial;/m);
  });

  it("numbers each spacing step by its size: a step is 4px, so --spacing-4 is 1rem", () => {
    const numbered = Object.entries(spacing).filter(([step]) => /^\d+(_\d+)?$/.test(step));
    assert.ok(numbered.length > 10);
    const wrong = numbered
      .filter(([step, value]) => {
        const expected = Number(step.replace("_", ".")) * 0.25;
        return expected === 0 ? value !== "0" : value !== `${expected}rem`;
      })
      .map(([step, value]) => `--spacing-${step}: ${value}`);
    assert.deepEqual(wrong, []);
  });

  it("keeps spacing steps whole: 2 and 6px at the small end, then multiples of 4px", () => {
    const off = Object.entries(spacing)
      .filter(([step]) => /^\d+(_\d+)?$/.test(step))
      .map(([step]) => Number(step.replace("_", ".")) * 4)
      .filter((px) => ![0, 2, 6].includes(px) && px % 4 !== 0);
    assert.deepEqual(off, []);
  });

  it("names no spacing step after a width, which it would replace", () => {
    const widths = Object.keys(themeSteps("container"));
    assert.ok(widths.length > 0);
    assert.deepEqual(
      Object.keys(spacing).filter((step) => widths.includes(step)),
      [],
    );
  });

  it("takes every type size from the size scale, none under 12px", () => {
    const SIZES = [12, 14, 16, 18, 20, 24, 28, 32, 40, 48, 56, 64];
    const off = names("--bayberry-text-")
      .filter((name) => !SIZES.includes(rem(name) * 16))
      .map((name) => `${name}: ${tokens[name]}`);
    assert.deepEqual(off, []);
  });

  it("takes every line height from the line-height scale", () => {
    const LEADING = ["1", "1.1", "1.25", "1.625"];
    const off = names("--bayberry-leading-")
      .filter((name) => !LEADING.includes(tokens[name]))
      .map((name) => `${name}: ${tokens[name]}`);
    assert.deepEqual(off, []);
  });

  it("takes letter spacing from the two steps in theme.css", () => {
    const literal = [...withoutComments(typographyCss).matchAll(/letter-spacing:\s*([^;]+);/g)]
      .map(([, value]) => value.trim())
      .filter((value) => !/^var\(--tracking-(wide|caps)\)$/.test(value));
    assert.deepEqual(literal, []);
  });

  it("sets the page widths in multiples of 4rem, and the space tokens on the spacing scale", () => {
    const steps = Object.values(spacing);
    assert.deepEqual(
      ["page", "narrow", "prose"].filter((name) => rem(`--bayberry-width-${name}`) % 4 !== 0),
      [],
    );
    assert.deepEqual(
      ["--bayberry-width-gutter", ...names("--bayberry-space-")].filter(
        (name) => !steps.includes(tokens[name]),
      ),
      [],
    );
  });

  it("scales the fluid headings from a 20rem to a 60rem viewport", () => {
    // The middle of each clamp() is the line between the two sizes. It is
    // written out in typography.css, so it has to follow the tokens.
    for (const style of ["h1", "h2"]) {
      const min = rem(`--bayberry-text-${style}-min`);
      const max = rem(`--bayberry-text-${style}-max`);
      const slope = (max - min) / (60 - 20);
      const middle = `calc((${min - slope * 20}rem + ${slope * 100}vw) * var(--fs))`;
      assert.ok(typographyCss.includes(middle), `text-${style} should use ${middle}`);
      assert.ok(max <= min * 2.5, `text-${style} grows too far for WCAG 1.4.4`);
    }
  });

  it("writes no rem value by hand in elements.css or layout.css", () => {
    // Spacing comes from var(--spacing-*) or a token. Em is fine: it follows
    // the text it sits in.
    const raw = ["base/elements.css", "base/layout.css"].flatMap((file) =>
      [...withoutComments(read(`src/css/${file}`)).matchAll(/[\d.]+rem\b/g)].map(
        ([value]) => `${file}: ${value}`,
      ),
    );
    assert.deepEqual(raw, []);
  });
});
