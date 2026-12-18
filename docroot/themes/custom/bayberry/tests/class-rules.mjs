/**
 * The rules for which classes Bayberry's templates and stylesheets may use.
 *
 * Closing a scale stops Tailwind from making most off-system classes, and
 * build.test.mjs checks that. Tailwind still makes some: leading-4 and
 * leading-none ignore the User Settings, border-3 takes any number, and
 * text-on-action/40 fades a color whose contrast was tested at full strength.
 * These rules refuse those, in Twig and in @apply.
 */
import { readRoles } from "../scripts/tokens-to-css.mjs";
import {
  classAttributeSets,
  classLists,
  quoted,
  splitOutside,
  twigCode,
  withoutClassAttributes,
} from "./twig.mjs";

/**
 * Splits a class into its variants and its utility, at the colons outside
 * brackets: "group-data-[state=open]/hours:bg-status-open" gives
 * ["group-data-[state=open]/hours", "bg-status-open"].
 */
const splitClass = (name) => splitOutside(name, /:/g).map(([part]) => part);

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
export function bracketProblem(name) {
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

/** The color roles, without --color-. */
const ROLES = readRoles().map((name) => name.slice("--color-".length));

/** Fills that text sits on, and the only text color each was tested with. */
const TEXT_ON = {
  action: "on-action",
  "action-hover": "on-action-hover",
  accent: "on-accent",
  tag: "on-tag",
  "icon-disc": "on-icon-disc",
  field: "on-field",
  // The surface turned inside out, as on a hovered outline button.
  "on-surface": "surface",
};
const FILL_UNDER = Object.fromEntries(Object.entries(TEXT_ON).map(([fill, text]) => [text, fill]));

/** Fills for a dot or a bar. Their contrast is tested as a mark's, not under text. */
const MARK_FILLS = ["status-open", "status-closed"];

const LINES = [
  "border",
  "border-strong",
  "field-border",
  "accent",
  "action",
  "action-hover",
  "error",
  "on-surface",
  "focus-ring",
  "focus-halo",
];

/**
 * The roles each kind of color utility may use. A kind that isn't listed, such
 * as fill, takes no role: icons and marks are drawn in currentColor.
 */
export const ROLES_FOR = {
  text: [
    "on-surface",
    "on-surface-muted",
    "heading",
    "link",
    "link-hover",
    "error",
    // Decoration only. See accentTextProblems().
    "accent",
    ...Object.values(TEXT_ON),
  ],
  bg: ["surface", ...MARK_FILLS, ...Object.keys(TEXT_ON)],
  border: LINES,
  divide: LINES,
  outline: LINES,
  ring: LINES,
  // The color of a native control, such as a range input.
  accent: ["action"],
};

const COLOR_KIND =
  "text|bg|border(?:-(?:[xytrblse]|b[se]))?|divide|outline|ring(?:-offset)?|inset-ring|shadow|inset-shadow|drop-shadow|text-shadow|fill|stroke|decoration|accent|caret|placeholder|from|via|to";
const ROLE_UTILITY = new RegExp(`^(${COLOR_KIND})-(${ROLES.join("|")})$`);
const FADED_COLOR = new RegExp(`^(?:${COLOR_KIND})-[a-z-]+/`);

/** Line widths in use: 1px is a plain border. */
const LINE_WIDTHS = ["0", "1", "2", "4"];
const LINE_WIDTH =
  /^(?:border(?:-[xytrblse])?|border-b[se]|divide-[xy]|outline|ring|inset-ring)-(\d+)$/;

/** A class as its variants, with their colon, and its utility without "!". */
function variantAndUtility(name) {
  const parts = splitClass(name);
  const utility = parts.pop().replace(/^!|!$/g, "");
  return [parts.map((part) => `${part}:`).join(""), utility];
}

/** What is wrong with one class on its own, or null. */
export function classProblem(name) {
  const bracket = bracketProblem(name);
  if (bracket) return bracket;
  const [, utility] = variantAndUtility(name);
  if (/^-?leading-/.test(utility)) {
    return `${name} ignores the line-height setting; use a type style, such as text-body`;
  }
  if (
    /^(?:(?:min-|max-)?(?:w|inline)|size)-(?:prose|screen(?:-[\w-]+)?|[dsl]v[wh])$/.test(utility)
  ) {
    return `${name} is not one of the theme's widths`;
  }
  if (FADED_COLOR.test(utility)) {
    return `${name} fades a color, which changes its contrast`;
  }
  if (/^opacity-/.test(utility) && !["opacity-0", "opacity-100"].includes(utility)) {
    return `${name} fades its content, which changes its contrast`;
  }
  const width = utility.match(LINE_WIDTH);
  if (width && !LINE_WIDTHS.includes(width[1])) {
    return `${name} is not a line width in use (${LINE_WIDTHS.join(", ")})`;
  }
  const color = utility.match(ROLE_UTILITY);
  if (color) {
    const [, kind, role] = color;
    if (!ROLES_FOR[kind.replace(/^border-.*/, "border")]?.includes(role)) {
      return `${name} uses the ${role} role for something it wasn't made for`;
    }
  }
  return null;
}

/** Variants for a box that is drawn beside the element's text, not behind it. */
const SEPARATE_BOX = ["before", "after", "backdrop"];

/** The fills and text colors among some classes, with the variants each is behind. */
const colorsIn = (classes) =>
  classes.flatMap((name) => {
    const variants = splitClass(name).slice(0, -1);
    const [prefix, utility] = variantAndUtility(name);
    const color = utility.match(ROLE_UTILITY);
    return color && ["bg", "text"].includes(color[1])
      ? [{ name, variants, prefix, kind: color[1], role: color[2] }]
      : [];
  });

/**
 * What is wrong with the colors that land on one element. Text made for a fill
 * needs that fill, and a fill takes only its own text.
 *
 * Each state is checked with the fill and the text it shows. A state that sets
 * only one of them keeps the other from the closest state it is part of:
 * lg:hover: from lg: or hover:, and then from the classes with no variant.
 *
 * An open list may be missing some of the element's classes. Only a fill and a
 * text set for the very same state are certain to meet then.
 */
export function pairProblems(classes, { open = false } = {}) {
  const colors = colorsIn(classes);
  /** The colors of one kind that a state shows: those with the most of its variants. */
  const shown = (kind, state) => {
    const applying = colors.filter(
      (color) => color.kind === kind && color.variants.every((variant) => state.includes(variant)),
    );
    const closest = Math.max(...applying.map(({ variants }) => variants.length));
    return applying.filter(
      ({ variants }) => variants.length === closest && (!open || closest === state.length),
    );
  };
  const problems = colors.flatMap(({ variants: state, prefix }) => {
    const box = state.filter((variant) => SEPARATE_BOX.includes(variant));
    const fills = shown("bg", state);
    const texts = shown("text", state).filter(({ variants }) =>
      box.every((variant) => variants.includes(variant)),
    );
    return texts.flatMap((text) => {
      const wrong = fills.flatMap(({ name, role }) => {
        if (MARK_FILLS.includes(role)) return [`${text.name} is on ${name}, which takes no text`];
        return role in TEXT_ON && text.role !== TEXT_ON[role]
          ? [`${text.name} is on ${name}, which takes text-${TEXT_ON[role]}`]
          : [];
      });
      const fill = FILL_UNDER[text.role];
      return !open && wrong.length === 0 && fill && !fills.some(({ role }) => role === fill)
        ? [`${text.name} needs ${prefix}bg-${fill} on the same element`]
        : wrong;
    });
  });
  return [...new Set(problems)];
}

/** aria-hidden="true", written in the tag or set on its attributes. */
const ARIA_HIDDEN =
  /\saria-hidden\s*=\s*(?:"true"|'true')|setAttribute\(\s*(['"])aria-hidden\1\s*,\s*(['"])true\2\s*\)/;

/**
 * text-accent is too light to read on a light surface, and no contrast pair
 * covers it. It may color only what assistive technology skips.
 */
function accentTextProblems(source) {
  const uses = (text) => text.match(/(?<![\w-])text-accent(?![\w-])/g)?.length ?? 0;
  const decorative = [...source.matchAll(/<(?:[a-z]|\{\{)[^>]*>/g)]
    .filter(([tag]) => ARIA_HIDDEN.test(tag))
    .reduce((total, [tag]) => total + uses(tag), 0);
  return uses(source) > decorative
    ? ['text-accent is for decoration; its tag needs aria-hidden="true"']
    : [];
}

/** The problems with every class in a template. Pass it without comments. */
export function classProblems(source) {
  const read = (code) => classLists(code).map((classes) => classes.filter(Boolean));
  const lists = read(source);
  const attributes = classAttributeSets(source, (text) => colorsIn(text.split(/\s+/)).length > 0);
  // A lone class in a string is one argument of addClass() or one item of an
  // array. classLists() also returns the whole call, so a pair that is split
  // over arguments counts as together. Such a class is judged alone only if it
  // is never seen beside another. A plain class attribute is always judged.
  const grouped = lists.filter((classes) => classes.length > 1);
  const strings = read(withoutClassAttributes(source)).filter(
    (classes) => classes.length > 1 || !grouped.some((together) => together.includes(classes[0])),
  );
  // An open attribute may print a string from a {% set %}. The string is fine if
  // one completes it. addClass() says where its classes go, so it gets no pass.
  const set = [...source.matchAll(/\{%-?\s*set\s[\s\S]*?%\}/g)].flatMap(([tag]) => quoted(tag));
  const completed = (classes) =>
    set.includes(classes.join(" ")) &&
    attributes.some(
      (attribute) =>
        attribute.open && pairProblems([...attribute.classes, ...classes]).length === 0,
    );
  return [
    ...new Set([
      ...lists.flat().map(classProblem).filter(Boolean),
      ...strings
        .filter((classes) => !completed(classes))
        .flatMap((classes) => pairProblems(classes)),
      ...attributes.flatMap(({ classes, open }) => pairProblems(classes, { open })),
      // A wrong pair in one string is wrong wherever the string is printed.
      ...quoted(twigCode(source)).flatMap((text) =>
        pairProblems(text.split(/\s+/), { open: true }),
      ),
      ...accentTextProblems(source),
    ]),
  ];
}

/**
 * The states of the parent's element that a nested block styles, each as a list
 * of variants: &:hover::before gives [["hover", "before"]]. A selector for
 * another element, such as "& a", gives null in place of a state.
 */
function nestedStates(prelude) {
  if (prelude.startsWith("@variant")) {
    return splitOutside(prelude.slice("@variant".length).trim(), /\s*,\s*/g).map(([variants]) =>
      splitClass(variants),
    );
  }
  if (prelude.startsWith("@")) return [[`[${prelude}]`]];
  return splitOutside(prelude, /,/g).map(([part]) => {
    const selector = part.trim();
    const own = splitOutside(selector, /[\s>+~]/g).at(-1)[0];
    if (splitOutside(own, /&/g).length === 1) return null;
    const around = selector.slice(0, -own.length).trim();
    const conditions =
      own.match(/^[a-z][\w-]*|::?[\w-]+(?:\((?:[^()]|\([^()]*\))*\))?|\[[^\]]*\]|[.#][\w-]+/g) ??
      [];
    return [
      ...(around ? [`[${around} &]`] : []),
      ...conditions.map((condition) =>
        /^::?[\w-]+$/.test(condition) ? condition.replace(/^::?/, "") : `[&${condition}]`,
      ),
    ];
  });
}

/** A variant that is an at-rule, which makes its rule no more specific. */
const AT_RULE_VARIANT =
  /^(?:\[?@.*|(?:max-)?(?:md|lg)|print|forced-colors|(?:motion|contrast|supports)-.+)$/s;

/**
 * The classes every rule applies to its element, over all its @apply statements.
 * A class from a nested state has that state as its variants, so it reads like
 * the same class in Twig.
 */
function appliedLists(css) {
  const elements = [];
  // The blocks that are open, each as the elements it styles and in which state.
  const blocks = [[]];
  let text = "";
  for (const [token] of css.matchAll(/(["'])(?:\\[\s\S]|(?!\1)[^\\])*\1|[{};]|[^{};"']+/g)) {
    if (!/^[{};]$/.test(token)) {
      text += token;
      continue;
    }
    const statement = text.trim();
    text = "";
    if (token === "{") {
      const parents = blocks.at(-1);
      const styled = nestedStates(statement).flatMap((state) => {
        if (state && parents.length > 0) {
          const added = state.map((variant) => `${variant}:`).join("");
          return parents.map(({ element, prefix }) => ({ element, prefix: prefix + added }));
        }
        const element = { classes: [] };
        elements.push(element);
        return [{ element, prefix: "" }];
      });
      blocks.push(styled);
      continue;
    }
    const applied = statement.match(/^@apply\s+([\s\S]+)$/)?.[1].split(/\s+/) ?? [];
    for (const { element, prefix } of blocks.at(-1)) {
      const classes = applied.map((name) => prefix + name);
      // A later statement replaces the color an earlier one set for the same
      // state, or for that state in an at-rule.
      const key = (variants, kind) => [...variants].sort().concat(kind).join(":");
      const set = new Set(colorsIn(classes).map(({ variants, kind }) => key(variants, kind)));
      const replaced = (name) =>
        colorsIn([name]).some(
          ({ variants, kind }) =>
            set.has(key(variants, kind)) ||
            set.has(
              key(
                variants.filter((variant) => !AT_RULE_VARIANT.test(variant)),
                kind,
              ),
            ),
        );
      element.classes = [...element.classes.filter((name) => !replaced(name)), ...classes];
    }
    if (token === "}") blocks.pop();
  }
  return elements.map(({ classes }) => classes);
}

/** The problems with every @apply in a stylesheet. Pass it without comments. */
export function applyProblems(css) {
  const single = [...css.matchAll(/@apply\s+([^;}]+)/g)].flatMap(([, list]) => {
    const classes = list.trim().split(/\s+/);
    return [
      ...classes.map(classProblem).filter(Boolean),
      ...classes
        .filter((name) => variantAndUtility(name)[1] === "text-accent")
        .map((name) => `${name} is for decoration; put it on an aria-hidden tag in Twig`),
    ];
  });
  return [
    ...new Set([...single, ...appliedLists(css).flatMap((classes) => pairProblems(classes))]),
  ];
}
