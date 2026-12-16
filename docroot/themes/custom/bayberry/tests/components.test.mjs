/**
 * Guards the component conventions described in the theme README.
 *
 * The Tailwind lint plugins have no Twig parser, so these checks stand in for
 * them. Run with `npm test`.
 */
import assert from "node:assert/strict";
import { existsSync, readdirSync, readFileSync } from "node:fs";
import { describe, it } from "node:test";
import { parse } from "yaml";
import { ICONS, lucideDir } from "../scripts/icons.mjs";
import { classLists, twigFiles, withoutComments } from "./twig.mjs";

const componentsDir = new URL("../components/", import.meta.url);
const names = readdirSync(componentsDir, { withFileTypes: true })
  .filter((entry) => entry.isDirectory())
  .map((entry) => entry.name);

const file = (name, extension) => new URL(`${name}/${name}.${extension}`, componentsDir);
const twig = (name) => readFileSync(file(name, "twig"), "utf8");
const definition = (name) => parse(readFileSync(file(name, "component.yml"), "utf8"));

const cssWithoutComments = (source) => source.replace(/\/\*[\s\S]*?\*\//g, "");
const selectedSlots = (css) => [
  ...new Set([...css.matchAll(/\[data-slot\s*=\s*["']([\w-]+)["']\]/g)].map(([, slot]) => slot)),
];
const missingSlots = (css, markup) =>
  selectedSlots(css).filter(
    (slot) => !markup.includes(`data-slot="${slot}"`) && !markup.includes(`'data-slot', '${slot}'`),
  );

/** Props that would let an editor set a color directly, bypassing surfaces. */
const COLOR_PROP_NAMES = ["color", "theme", "dark", "background", "bg"];

/**
 * Splits a class into its variants and its utility, at the colons outside
 * brackets: "group-data-[state=open]/hours:bg-status-open" gives
 * ["group-data-[state=open]/hours", "bg-status-open"].
 */
function splitClass(name) {
  const parts = [];
  let depth = 0;
  let start = 0;
  for (let i = 0; i < name.length; i++) {
    if (name[i] === "[" || name[i] === "(") depth++;
    else if (name[i] === "]" || name[i] === ")") depth--;
    else if (name[i] === ":" && depth === 0) {
      parts.push(name.slice(start, i));
      start = i + 1;
    }
  }
  parts.push(name.slice(start));
  return parts;
}

/** Utilities that set a color when given one in brackets. */
const COLOR_UTILITY =
  /^-?(?:bg|border(?:-[a-z]+)?|divide|outline|ring(?:-offset)?|inset-ring|shadow|inset-shadow|drop-shadow|text-shadow|fill|stroke|decoration|accent|caret|placeholder|from|via|to)-\[(?<value>.+)\]$/;

/** Utilities that set type. Every type size must scale with the User Settings. */
const TYPE_UTILITY = /^-?(text|font|leading)-\[/;

/** Utilities whose bracket value is a grid template, where a length is layout. */
const GRID_TEMPLATE = /^-?(grid-cols|grid-rows|auto-cols|auto-rows)-\[/;
/** A length: 3px, 40ch, 1.5rem, 2em, 10vw. */
const LENGTH = /(?:^|[^\w.])\d*\.?\d+(?:px|r?em|ch|ex|[dsl]?v[wh]|cm|mm|pt)\b/;

/** An arbitrary property, such as [mask-type:luminance]. */
const ARBITRARY_PROPERTY = /^\[([\w-]+):(.+)\]$/;

/**
 * A value that is, or contains, a color: a hex, a color function, a variable,
 * a color type hint or a bare color name.
 */
const isColor = (value) =>
  /#|var\(|--|\b(rgba?|hsla?|hwb|lab|lch|oklab|oklch|color|color-mix|light-dark)\(|^color:|^[a-z]+$/i.test(
    value,
  );

/**
 * What is wrong with one class, or null.
 *
 * Brackets are allowed for grid templates and for variants, which is how
 * Tailwind styles state: data-[state=open]:, has-[[aria-expanded=true]]:,
 * group-data-[…]/name:. They are not allowed where they would step outside
 * the design system: a color that isn't a role, a type size that ignores the
 * User Settings, a breakpoint that isn't in tokens/scales.yml, or a length that isn't
 * a step of a scale.
 */
function bracketProblem(name) {
  const parts = splitClass(name);
  const utility = parts.pop().replace(/^!|!$/g, "");
  const breakpoint = parts.find((variant) => /^(min|max)-\[/.test(variant));
  if (breakpoint) return `arbitrary breakpoint ${name}`;
  if (TYPE_UTILITY.test(utility)) return `arbitrary type ${name}`;
  const color = utility.match(COLOR_UTILITY);
  if (color && isColor(color.groups.value)) return `arbitrary color ${name}`;
  const bracket = utility.match(/^-?[\w-]+-\[(.+)\]$/);
  if (bracket && !GRID_TEMPLATE.test(utility) && LENGTH.test(bracket[1])) {
    return `arbitrary length ${name}`;
  }
  const property = utility.match(ARBITRARY_PROPERTY);
  if (property) {
    const [, key, value] = property;
    if (/^(font|line-height)/.test(key)) return `arbitrary type ${name}`;
    if (LENGTH.test(value)) return `arbitrary length ${name}`;
    if (
      (key.startsWith("--") ||
        /color|background|border|outline|fill|stroke|shadow|decoration|rule/.test(key)) &&
      isColor(value)
    ) {
      return `arbitrary color ${name}`;
    }
  }
  return null;
}

/** The problems with every class in a template. */
const classProblems = (source) =>
  [...new Set(classLists(source).flat())].map(bracketProblem).filter(Boolean);

/** A display utility behind a variant, such as md:block or group-open:table-cell. */
const SHOWN_BY_VARIANT =
  /:(block|inline|inline-block|flex|inline-flex|grid|inline-grid|contents|flow-root|list-item|table(-[\w-]+)?)$/;

const iconsDir = new URL("../assets/icons/", import.meta.url);
const iconFiles = readdirSync(iconsDir)
  .filter((name) => name.endsWith(".svg"))
  .map((name) => name.replace(/\.svg$/, ""))
  .sort();

describe("icons", () => {
  it("are offered by every component with an icon prop, and nothing else is", () => {
    const problems = [];
    for (const name of names) {
      const properties = definition(name).props?.properties ?? {};
      for (const key of ["icon", "name"]) {
        const prop = properties[key];
        if (!prop?.enum || (key === "name" && name !== "icon")) continue;
        const offered = prop.enum.filter((value) => value !== "none").sort();
        if (JSON.stringify(offered) !== JSON.stringify(iconFiles)) {
          problems.push(`${name}.${key} does not list exactly the files in assets/icons`);
        }
        const unlabeled = prop.enum.filter((value) => !prop["meta:enum"]?.[value]);
        if (unlabeled.length) problems.push(`${name}.${key} has no label for: ${unlabeled}`);
      }
    }
    assert.deepEqual(problems, []);
  });

  it("are stroked with currentColor so they follow the surface", () => {
    const fixed = iconFiles.filter((name) => {
      const svg = readFileSync(new URL(`${name}.svg`, iconsDir), "utf8");
      return !svg.includes('stroke="currentColor"') || /#[0-9a-f]{3,8}\b/i.test(svg);
    });
    assert.deepEqual(fixed, []);
  });

  it("are the Lucide icons scripts/icons.mjs lists, unchanged", () => {
    assert.deepEqual(iconFiles, Object.keys(ICONS).sort(), "run npm run icons");
    const changed = iconFiles.filter((name) => {
      const ours = readFileSync(new URL(`${name}.svg`, iconsDir), "utf8");
      const lucide = readFileSync(new URL(`icons/${ICONS[name]}.svg`, lucideDir), "utf8");
      return ours !== lucide;
    });
    assert.deepEqual(changed, [], "run npm run icons");
  });

  it("ship with Lucide's license", () => {
    assert.match(readFileSync(new URL("LICENSE", iconsDir), "utf8"), /^ISC License/);
  });

  it("are one icon pack, read from assets/icons", () => {
    const packs = parse(readFileSync(new URL("../bayberry.icons.yml", import.meta.url), "utf8"));
    assert.deepEqual(packs.bayberry?.config?.sources, ["assets/icons/*.svg"]);
  });

  it("are stroked from a group inside the svg, so the picker's previews keep the stroke", () => {
    const packs = parse(readFileSync(new URL("../bayberry.icons.yml", import.meta.url), "utf8"));
    const template = packs.bayberry.template;
    const root = template.match(/<svg[^>]*>/)[0];
    assert.doesNotMatch(root, /\b(fill|stroke)=/, "move fill and stroke off the <svg>");
    assert.match(
      template,
      /<g [^>]*fill="none"[^>]*stroke="currentColor"[^>]*>\{\{ content \}\}<\/g>/,
    );
  });

  it("are picked with the icon picker wherever an editor chooses one", () => {
    const problems = names
      .filter((name) => !definition(name).noUi)
      .filter((name) => definition(name).props?.properties?.icon)
      .filter((name) => {
        const pick = definition(name).props.properties.icon["x-canvas-icon"];
        return !Array.isArray(pick) || !pick.includes("bayberry");
      });
    assert.deepEqual(problems, [], "add x-canvas-icon: [bayberry] to the icon prop");
  });
});

const socialDir = new URL("../assets/social/", import.meta.url);

describe("social media marks", () => {
  const map = twig("social-links").match(/\{% set networks = \{([\s\S]*?)\} %\}/)[1];
  const networks = [...map.matchAll(/'[^']+': '([a-z]+)'/g)].map(([, network]) => network);
  const marks = readdirSync(socialDir)
    .filter((name) => name.endsWith(".svg"))
    .map((name) => name.replace(/\.svg$/, ""));

  it("exist for every network social-links maps, and the globe for the rest", () => {
    assert.ok(networks.length > 0, "the networks map was not found in social-links.twig");
    const missing = [...new Set([...networks, "website"])].filter((name) => !marks.includes(name));
    assert.deepEqual(missing, []);
  });

  it("are only the ones social-links can show", () => {
    const unused = marks.filter((name) => name !== "website" && !networks.includes(name));
    assert.deepEqual(unused, []);
  });

  it("take the link's color and carry no name of their own", () => {
    const problems = marks.filter((name) => {
      const svg = readFileSync(new URL(`${name}.svg`, socialDir), "utf8");
      return (
        !/(fill|stroke)="currentColor"/.test(svg) ||
        /#[0-9a-f]{3,8}\b/i.test(svg) ||
        /<title|role=/.test(svg)
      );
    });
    assert.deepEqual(problems, []);
  });

  it("ship with Simple Icons' license", () => {
    assert.match(
      readFileSync(new URL("LICENSE-simple-icons.md", socialDir), "utf8"),
      /^# CC0 1\.0/,
    );
  });
});

describe("the bracket rule", () => {
  it("allows state variants and grid templates", () => {
    const allowed = [
      "lg:grid-cols-[1fr_1.2fr]",
      "md:grid-cols-[10rem_1fr]",
      "group-data-[state=open]/hours:bg-status-open",
      "has-[[aria-expanded=true]]:overflow-hidden",
      "max-lg:group-has-[[aria-expanded=true]]/header:fixed",
      "aria-[current=page]:underline",
      "[&>p]:mt-4",
      "@min-[30rem]:flex",
      "bg-[url(/images/band.jpg)]",
      "[mask-type:luminance]",
    ];
    assert.deepEqual(allowed.map(bracketProblem).filter(Boolean), []);
  });

  it("refuses colors that aren't roles, type that ignores the settings, breakpoints and lengths", () => {
    const refused = [
      "bg-[#fff]",
      "hover:bg-[var(--color-surface)]",
      "border-t-[oklch(70%_0.1_200)]",
      "bg-[red]",
      "shadow-[0_0_0_2px_#000]",
      "ring-[color:var(--x)]",
      "text-[1.3rem]",
      "text-[var(--color-on-surface)]",
      "font-[Inter]",
      "leading-[1.2]",
      "[color:red]",
      "[--color-surface:white]",
      "[font-size:2rem]",
      "min-[800px]:flex",
      "max-[40rem]:hidden",
      "max-w-[40ch]",
      "border-[3px]",
      "mt-[1.375rem]",
      "lg:w-[calc(100%-2rem)]",
      "[margin:3px]",
    ];
    assert.deepEqual(
      refused.filter((name) => !bracketProblem(name)),
      [],
    );
  });
});

describe("templates", () => {
  const templatesDir = new URL("../templates/", import.meta.url);
  const templates = readdirSync(templatesDir, { recursive: true }).filter((path) =>
    path.endsWith(".twig"),
  );
  for (const path of templates) {
    it(`${path} follows the bracket rule`, () => {
      const source = readFileSync(new URL(path, templatesDir), "utf8").replace(
        /\{#[\s\S]*?#\}/g,
        "",
      );
      assert.deepEqual(classProblems(source), []);
    });
  }
});

describe("components", () => {
  it("exist", () => {
    assert.ok(names.length > 0);
  });

  it("keep component and template selectors out of element defaults", () => {
    const defaults = readFileSync(new URL("../src/css/base/elements.css", import.meta.url), "utf8");
    assert.doesNotMatch(cssWithoutComments(defaults), /\[data-(?:slot|state|active)\b/);
  });

  it("have every data-slot that shared and Drupal stylesheets select", () => {
    const cssDir = new URL("../src/css/", import.meta.url);
    const markup = twigFiles()
      .map(([, source]) => withoutComments(source))
      .join("\n");
    const missing = ["base", "drupal"].flatMap((dir) =>
      readdirSync(new URL(`${dir}/`, cssDir))
        .filter((path) => path.endsWith(".css"))
        .flatMap((path) =>
          missingSlots(
            cssWithoutComments(readFileSync(new URL(`${dir}/${path}`, cssDir), "utf8")),
            markup,
          ).map((slot) => `${dir}/${path}: ${slot}`),
        ),
    );
    assert.deepEqual(missing, []);
  });

  it("style Drupal's fields and buttons in form.css alone", () => {
    const fields = /\.form-(?:item|text|select|submit|actions)\b|\[type\s*=\s*["']?submit/;
    const sheets = [
      ...["base", "drupal"].flatMap((dir) =>
        readdirSync(new URL(`../src/css/${dir}/`, import.meta.url)).map(
          (path) => `../src/css/${dir}/${path}`,
        ),
      ),
      ...names
        .filter((name) => existsSync(file(name, "tailwind.css")))
        .map((name) => `../components/${name}/${name}.tailwind.css`),
    ];
    const styled = sheets.filter((path) =>
      fields.test(cssWithoutComments(readFileSync(new URL(path, import.meta.url), "utf8"))),
    );
    assert.deepEqual(styled, ["../src/css/drupal/form.css"]);
  });

  it("opt every form template into the shared form styles", () => {
    const forms = twigFiles().filter(([path]) =>
      /(?:^|\/)(?:form|views-exposed-form)--[\w-]+\.html\.twig$/.test(path),
    );
    assert.ok(forms.length >= 2, "no form templates found");
    assert.deepEqual(
      forms
        .filter(([, source]) => !/\bdrupal-form\b/.test(withoutComments(source)))
        .map(([path]) => path),
      [],
    );
  });

  for (const name of names) {
    describe(name, () => {
      const stylesheet = file(name, "tailwind.css");
      if (existsSync(stylesheet)) {
        it("uses its own root and slot names in component CSS", () => {
          const css = cssWithoutComments(readFileSync(stylesheet, "utf8"));
          const slots = selectedSlots(css);
          if (slots.length > 0) {
            assert.match(css, /@layer\s+components\s*\{/);
            assert.ok(slots.includes(name), `Scope slot selectors to ${name}`);
          }
          assert.deepEqual(missingSlots(css, withoutComments(twig(name))), []);
        });
      }

      it("has a definition and a template named after its folder", () => {
        assert.ok(existsSync(file(name, "component.yml")), `${name}.component.yml is missing`);
        assert.ok(existsSync(file(name, "twig")), `${name}.twig is missing`);
      });

      it("meets Canvas's rules: titles on every prop and slot, examples on required props", () => {
        const { props = {}, slots = {} } = definition(name);
        const properties = props.properties ?? {};
        const problems = [
          ...Object.entries(properties)
            .filter(([, prop]) => !prop.title)
            .map(([key]) => `prop "${key}" has no title`),
          ...Object.entries(slots)
            .filter(([, slot]) => !slot.title)
            .map(([key]) => `slot "${key}" has no title`),
          ...(props.required ?? [])
            .filter((key) => !properties[key]?.examples?.length)
            .map((key) => `required prop "${key}" has no example`),
        ];
        assert.deepEqual(problems, []);
      });

      it("takes its colors from the surface, not from a prop", () => {
        const properties = Object.keys(definition(name).props?.properties ?? {});
        assert.deepEqual(
          properties.filter((key) => COLOR_PROP_NAMES.includes(key)),
          [],
        );
      });

      it("marks its root with data-slot", () => {
        assert.match(twig(name), /data-slot/);
      });

      it("does not pair hidden or invisible with a variant that shows the element", () => {
        // Drupal core ships unlayered .hidden and .invisible rules, which beat
        // every Tailwind utility. "hidden md:block" stays hidden. Write it
        // the other way around: "max-md:hidden".
        const problems = classLists(twig(name).replace(/\{#[\s\S]*?#\}/g, ""))
          .filter(
            (classes) =>
              (classes.includes("hidden") && classes.some((c) => SHOWN_BY_VARIANT.test(c))) ||
              (classes.includes("invisible") && classes.some((c) => /:visible$/.test(c))),
          )
          .map((classes) => classes.join(" "));
        assert.deepEqual(problems, []);
      });

      it("does not default a prop to true", () => {
        // Twig's default filter treats false as empty, so "show|default(true)"
        // is true even when false is passed. Write "show ?? true".
        const source = twig(name).replace(/\{#[\s\S]*?#\}/g, "");
        assert.doesNotMatch(source, /\|\s*default\(\s*true\s*\)/);
      });

      it("uses role utilities, never raw colors, arbitrary colors or arbitrary type", () => {
        const source = twig(name).replace(/\{#[\s\S]*?#\}/g, "");
        const problems = [
          ...(source.match(/#[0-9a-f]{3,8}\b/gi) ?? []).map((value) => `hex color ${value}`),
          ...(source.match(/--bb-[\w-]+/g) ?? []).map((value) => `color primitive ${value}`),
          ...classProblems(source),
          ...(source.match(/[a-z][\w:-]*-\(--[\w-]+\)/g) ?? []).map(
            (value) => `variable shorthand ${value}`,
          ),
        ];
        assert.deepEqual(problems, []);
      });
    });
  }
});
