/**
 * Guards the approved fonts, the brand settings and the files they load.
 *
 * A site's brand is its own choices on top of its palette. The palettes and
 * their contrast are checked in tokens.test.mjs.
 */
import assert from "node:assert/strict";
import { existsSync, readdirSync, readFileSync } from "node:fs";
import { describe, it } from "node:test";
import { parse } from "yaml";
import {
  CARD_STYLES,
  ICON_STYLES,
  FOOTER_EDGES,
  HEADING_CASES,
  ROLES,
  SETTABLE_ROLES,
  fontFaces,
  readFonts,
  settingsFiles,
} from "../scripts/brand-to-css.mjs";
import { loadTokens, readTypeStyles } from "../scripts/tokens-to-css.mjs";

const read = (path) => readFileSync(new URL(`../${path}`, import.meta.url), "utf8");

const FONTS = readFonts();
const brandResolver = read("src/BrandResolver.php");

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

  it("exist for every font in every role it allows, every heading case and every footer edge", () => {
    const expected = [
      ...Object.entries(FONTS).flatMap(([name, font]) =>
        font.roles.map((role) => `font-${role}-${name}.css`),
      ),
      ...HEADING_CASES.map((headingCase) => `heading-case-${headingCase}.css`),
      ...Object.keys(FOOTER_EDGES).map((edge) => `footer-edge-${edge}.css`),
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
    assert.match(read("components/page-footer/page-footer.tailwind.css"), /--footer-edge: 0px;/);
  });
});

describe("brand settings", () => {
  const settings = parse(read("config/install/bayberry.settings.yml"));
  const recipesDir = new URL("../recipes/", import.meta.url);
  const recipeSettings = readdirSync(recipesDir)
    .map((recipe) => [recipe, new URL(`${recipe}/recipe.yml`, recipesDir)])
    .filter(([, file]) => existsSync(file))
    .map(([recipe, file]) => [
      recipe,
      parse(readFileSync(file, "utf8"))?.config?.actions?.["bayberry.settings"],
    ])
    .filter(([, actions]) => actions);

  /** The settings with a fixed list of choices, and BrandResolver's constant for each. */
  const CHOICES = {
    heading_case: HEADING_CASES,
    card_style: CARD_STYLES,
    icon_style: ICON_STYLES,
    footer_edge: Object.keys(FOOTER_EDGES),
  };
  const CONSTANTS = {
    heading_case: "HEADING_CASES",
    card_style: "CARD_STYLES",
    icon_style: "ICON_STYLES",
    footer_edge: "FOOTER_EDGES",
  };

  /** What is wrong with a set of brand settings, if anything. */
  const problems = (values) => [
    ...SETTABLE_ROLES.filter((role) => `font_${role}` in values)
      .filter((role) => !FONTS[values[`font_${role}`]]?.roles.includes(role))
      .map((role) => `font_${role}: "${values[`font_${role}`]}" is not an approved ${role} font`),
    ...Object.entries(CHOICES)
      .filter(([key, choices]) => key in values && !choices.includes(values[key]))
      .map(([key]) => `${key}: "${values[key]}"`),
  ];

  it("default to approved fonts and listed choices", () => {
    assert.deepEqual(problems(settings), []);
    for (const key of ["font_display", "font_body", ...Object.keys(CHOICES)]) {
      assert.ok(key in settings, `config/install/bayberry.settings.yml has no ${key}`);
    }
  });

  it("default to the same values BrandResolver falls back to", () => {
    const defaults = Object.fromEntries(
      [
        ...(brandResolver.match(/DEFAULTS = \[([^\]]*)\]/)?.[1] ?? "").matchAll(
          /'(\w+)' => '(\w+)'/g,
        ),
      ].map(([, key, value]) => [key, value]),
    );
    assert.deepEqual(defaults, {
      palette: settings.palette,
      font_display: settings.font_display,
      font_body: settings.font_body,
      heading_case: settings.heading_case,
      card_style: settings.card_style,
      icon_style: settings.icon_style,
      footer_edge: settings.footer_edge,
    });
  });

  it("use the validated action for brand choices in recipes", () => {
    const keys = ["palette", "font_display", "font_body", ...Object.keys(CHOICES)];
    for (const [recipe, actions] of recipeSettings) {
      for (const [action, values] of Object.entries(actions)) {
        if (action === "setBayberryBrand") {
          assert.ok(Object.keys(values).length > 0, recipe);
          for (const key of Object.keys(values)) assert.ok(keys.includes(key), recipe);
        } else {
          for (const key of keys) assert.ok(!Object.hasOwn(values, key), recipe);
        }
      }
    }
    const governor = recipeSettings.find(([recipe]) => recipe === "bayberry_governor_site");
    assert.deepEqual(Object.keys(governor[1].setBayberryBrand).sort(), keys.sort());
  });

  it("checks the same Canvas section before installing the inaugural tokens", () => {
    const recipe = parse(read("recipes/bayberry_governor_inaugural/recipe.yml"));
    const check = parse(read("recipes/bayberry_governor_brand_check/recipe.yml"));
    assert.deepEqual(recipe.recipes, ["bayberry_governor_brand_check"]);
    const name = "canvas.page_variant.governor";
    const target = check.config.actions[name].checkBayberryBrandTarget;
    const prefix = "component_tree." + target.uuid + ".inputs.";
    assert.deepEqual(recipe.config.actions[name].setProperties, {
      [prefix + "surface"]: "primary-light",
      [prefix + "accent_rule"]: false,
    });
    assert.deepEqual(
      Object.keys(recipe.config.actions["bayberry.settings"].setBayberryBrand).sort(),
      ["palette", "font_display", "font_body", ...Object.keys(CHOICES)].sort(),
    );
  });

  it("are approved in every recipe that sets them", () => {
    assert.deepEqual(
      recipeSettings.flatMap(([recipe, actions]) =>
        problems(actions.setBayberryBrand ?? {}).map((problem) => `${recipe}: ${problem}`),
      ),
      [],
    );
  });

  it("name a logo and favicon the theme has, in every recipe that sets them", () => {
    // Drupal doesn't check the path: a wrong one is a broken image on every page.
    const missing = recipeSettings.flatMap(([recipe, actions]) =>
      ["logo.path", "favicon.path"]
        .map((key) => actions.simpleConfigUpdate?.[key])
        .filter((path) => path !== undefined)
        .filter(
          (path) =>
            !path.startsWith("themes/custom/bayberry/") ||
            !existsSync(new URL(`../../../../${path}`, import.meta.url)),
        )
        .map((path) => `${recipe}: ${path}`),
    );
    assert.deepEqual(missing, []);
  });

  it("use an approved script font for the Signature", () => {
    const script = brandResolver.match(/SCRIPT_FONT = '([a-z0-9_]+)'/)?.[1];
    assert.ok(
      FONTS[script]?.roles.includes("script"),
      `"${script}" is not an approved script font`,
    );
  });

  it("agree with BrandResolver on the roles and the listed choices", () => {
    const roles = [
      ...(brandResolver.match(/ROLES = \[([^\]]*)\]/)?.[1] ?? "").matchAll(/'([a-z]+)' =>/g),
    ].map(([, role]) => role);
    assert.deepEqual(roles, SETTABLE_ROLES);
    for (const [key, choices] of Object.entries(CHOICES)) {
      const list = brandResolver.match(new RegExp(`${CONSTANTS[key]} = \\[([^\\]]*)\\]`))?.[1];
      assert.deepEqual(
        [...(list ?? "").matchAll(/'([a-z]+)'/g)].map(([, value]) => value),
        choices,
      );
    }
  });

  it("agree with the settings' schema on the listed choices", () => {
    const { mapping } = parse(read("config/schema/bayberry.schema.yml"))["bayberry.settings"];
    for (const [key, choices] of Object.entries(CHOICES)) {
      assert.deepEqual(mapping[key].constraints.Choice.choices, choices);
    }
  });
});

for (const [kind, choices, source] of [
  ["card", CARD_STYLES, "src/css/base/cards.css"],
  ["icon", ICON_STYLES, "components/icon/icon.tailwind.css"],
]) {
  describe(kind + " styles", () => {
    const dir = new URL("../src/css/" + kind + "-styles/", import.meta.url);
    const withoutComments = (css) => css.replace(/\/\*[\s\S]*?\*\//g, "").trim();
    const styles = Object.fromEntries(
      choices.map((style) => [
        style,
        withoutComments(readFileSync(new URL(`${style}.css`, dir), "utf8")),
      ]),
    );
    const variables = (css) =>
      Object.fromEntries(
        [...css.matchAll(/(--[\w-]+):\s*([^;]+);/g)].map(([, name, value]) => [name, value]),
      );

    it("match the available styles exactly", () => {
      assert.deepEqual(
        readdirSync(dir).sort(),
        choices.map((style) => `${style}.css`),
      );
    });

    it("set the same variables, and every one the stylesheet reads", () => {
      const readByCss = [...read(source).matchAll(/var\((--(?:card|icon)-[\w-]+)\)/g)].map(
        ([, name]) => name,
      );
      for (const [style, css] of Object.entries(styles)) {
        assert.deepEqual(Object.keys(variables(css)).sort(), [...new Set(readByCss)].sort(), style);
      }
    });

    it("set only variables: colors on every surface, sizes once", () => {
      // Like a palette, the file isn't compiled, so a rule of its own would
      // escape the other tests.
      for (const [style, css] of Object.entries(styles)) {
        const [, colors, sizes] =
          css.match(/^:root,\s*\[data-surface\] \{([^{}]*)\}\s*:root \{([^{}]*)\}$/) ?? [];
        assert.ok(colors && sizes, `${style}.css needs one rule for colors and one for sizes`);
        for (const value of Object.values(variables(colors))) {
          assert.match(value, /^var\(--color-[\w-]+\)$/, style);
        }
        for (const value of Object.values(variables(sizes))) {
          assert.match(value, /^([124]px|var\(--spacing-\d+\))$/, style);
        }
      }
    });

    if (kind === "icon") {
      it("draw icons with a pair of colors whose contrast is tested", () => {
        // tokens.test.mjs tests these pairs at 4.5:1 on every surface.
        const tested = {
          "--color-icon-disc": "--color-on-icon-disc",
          "--color-surface": "--color-link",
        };
        for (const [style, css] of Object.entries(styles)) {
          const { "--icon-fill": fill, "--icon-color": color } = variables(css);
          const name = (value) => value.slice("var(".length, -1);
          assert.equal(name(color), tested[name(fill)], style);
        }
      });
    }
  });
}

describe("brand treatments", () => {
  it("keeps explicit Card borders independent of the automatic Icon Card rule", () => {
    const card = read("components/card/card.twig");
    assert.match(card, /'accent-top': \['card-border', 'border-t-4', 'border-t-accent'\]/);
    assert.match(card, /none: \[\]/);
    assert.match(read("components/icon-card/icon-card.twig"), /'card-border', 'card-rule'/);
  });

  it("keeps the wave within the footer regardless of the last component", () => {
    assert.match(
      read("components/page-footer/page-footer.twig"),
      /<footer[^>]*>\s*<div data-slot="footer-edge"/,
    );
    assert.doesNotMatch(read("src/css/base/layout.css"), /--footer-edge/);
    assert.doesNotMatch(
      read("components/page-footer/page-footer.tailwind.css"),
      /position:\s*absolute/,
    );
  });

  it("marks the current menu item with the surface action color", () => {
    const css = read("components/main-navigation/main-navigation.tailwind.css");
    assert.match(css, /a\[aria-current\]\s*\{[^}]*text-decoration-color: var\(--color-action\)/);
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
