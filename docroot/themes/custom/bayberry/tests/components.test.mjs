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

const componentsDir = new URL("../components/", import.meta.url);
const names = readdirSync(componentsDir, { withFileTypes: true })
  .filter((entry) => entry.isDirectory())
  .map((entry) => entry.name);

const file = (name, extension) => new URL(`${name}/${name}.${extension}`, componentsDir);
const twig = (name) => readFileSync(file(name, "twig"), "utf8");
const definition = (name) => parse(readFileSync(file(name, "component.yml"), "utf8"));

/** Props that would let an editor set a color directly, bypassing surfaces. */
const COLOR_PROP_NAMES = ["color", "theme", "dark", "background", "bg"];

/** A utility with an arbitrary value, such as lg:grid-cols-[1fr_1.2fr], with any variants. */
const ARBITRARY_VALUE = /[a-z][\w:-]*-\[[^\]]+\]/g;

/** Arbitrary values are allowed only for grid geometry. */
const isGridGeometry = (utility) => /^(grid-cols|grid-rows)-\[/.test(utility.split(":").pop());

/** A display utility behind a variant, such as md:block or group-open:table-cell. */
const SHOWN_BY_VARIANT =
  /:(block|inline|inline-block|flex|inline-flex|grid|inline-grid|contents|flow-root|list-item|table(-[\w-]+)?)$/;

/** The strings in Twig code, in either quote style. */
const quoted = (code) => [...code.matchAll(/(['"])(.*?)\1/g)].map(([, , text]) => text);

/**
 * Sets of classes that land on one element: a class attribute, a Twig string
 * (one value of a class map), or all the arguments of one addClass(). This
 * reads the template as text, so it does not follow classes added to the same
 * element in separate steps.
 */
function classLists(source) {
  // Only {{ }} and {% %}. An apostrophe in the page's text is not a quote.
  const code = [...source.matchAll(/\{[{%][\s\S]*?[%}]\}/g)].map(([tag]) => tag).join("\n");
  return [
    ...[...source.matchAll(/class="([^"]*)"/g)].map(([, classes]) => classes),
    ...quoted(code),
    ...[...code.matchAll(/addClass\(([^)]*)/g)].map(([, args]) => quoted(args).join(" ")),
  ].map((classes) => classes.split(/\s+/));
}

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

describe("components", () => {
  it("exist", () => {
    assert.ok(names.length > 0);
  });

  it("have every data-slot the stylesheets select", () => {
    const cssDir = new URL("../src/css/", import.meta.url);
    const selected = readdirSync(cssDir, { recursive: true })
      .filter((path) => path.endsWith(".css") && !path.startsWith("generated"))
      .flatMap((path) => [
        ...readFileSync(new URL(path, cssDir), "utf8").matchAll(/\[data-slot="([\w-]+)"\]/g),
      ])
      .map(([, slot]) => slot);
    // Theme templates also set slots, for markup Drupal renders.
    const templatesDir = new URL("../templates/", import.meta.url);
    const templates = readdirSync(templatesDir, { recursive: true })
      .filter((path) => path.endsWith(".twig"))
      .map((path) => readFileSync(new URL(path, templatesDir), "utf8"));
    const markup = [...names.map(twig), ...templates].join("\n");
    const missing = [...new Set(selected)].filter(
      (slot) =>
        !markup.includes(`data-slot="${slot}"`) && !markup.includes(`'data-slot', '${slot}'`),
    );
    assert.deepEqual(missing, []);
  });

  for (const name of names) {
    describe(name, () => {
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

      it("uses role utilities, never raw colors or arbitrary values", () => {
        const source = twig(name).replace(/\{#[\s\S]*?#\}/g, "");
        const problems = [
          ...(source.match(/#[0-9a-f]{3,8}\b/gi) ?? []).map((value) => `hex color ${value}`),
          ...(source.match(/--bb-[\w-]+/g) ?? []).map((value) => `palette variable ${value}`),
          ...(source.match(ARBITRARY_VALUE) ?? [])
            .filter((value) => !isGridGeometry(value))
            .map((value) => `arbitrary value ${value}`),
          ...(source.match(/[a-z][\w:-]*-\(--[\w-]+\)/g) ?? []).map(
            (value) => `variable shorthand ${value}`,
          ),
        ];
        assert.deepEqual(problems, []);
      });
    });
  }
});
