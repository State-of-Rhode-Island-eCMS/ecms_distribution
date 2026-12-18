/**
 * Reads classes out of Twig files as text, for the tests.
 */
import { readdirSync, readFileSync } from "node:fs";

/** The strings in Twig code, in either quote style. */
export const quoted = (code) => [...code.matchAll(/(['"])(.*?)\1/g)].map(([, , text]) => text);

/** The {{ }} and {% %} parts of a template. An apostrophe in the page's text is not a quote. */
export const twigCode = (source) =>
  [...source.matchAll(/\{[{%][\s\S]*?[%}]\}/g)].map(([tag]) => tag).join("\n");

/** A template without its {# #} comments. */
export const withoutComments = (source) => source.replace(/\{#[\s\S]*?#\}/g, "");

/** The code inside a bracket, from just after it to the one that closes it. */
function enclosed(code, start) {
  let depth = 1;
  let quote = null;
  for (let i = start; i < code.length; i++) {
    if (quote) {
      if (code[i] === quote) quote = null;
    } else if (code[i] === "'" || code[i] === '"') quote = code[i];
    else if ("([{".includes(code[i])) depth++;
    else if (")]}".includes(code[i]) && --depth === 0) return code.slice(start, i);
  }
  return code.slice(start);
}

/** Code with what is inside its quotes and brackets, and what closes them, as "_". */
function outline(code) {
  let depth = 0;
  let quote = null;
  return code.replace(/[\s\S]/g, (char) => {
    const nested = depth > 0 || quote;
    if (quote) {
      if (char === quote) quote = null;
    } else if (char === "'" || char === '"') quote = char;
    else if ("([{".includes(char)) depth++;
    else if (")]}".includes(char)) depth--;
    return nested ? "_" : char;
  });
}

/**
 * Splits code at a separator, but not inside quotes or brackets. Gives each
 * piece with the separator after it, which is "" for the last one.
 */
export function splitOutside(code, separator) {
  let start = 0;
  return [...outline(code).matchAll(separator), { 0: "", index: code.length }].map(
    ({ 0: after, index }) => {
      const piece = code.slice(start, index);
      start = index + after.length;
      return [piece, after];
    },
  );
}

/** What each match of a pattern opens. The pattern ends at the opening bracket. */
const insideEach = (code, pattern) =>
  [...code.matchAll(pattern)].map(({ 0: opening, index }) =>
    enclosed(code, index + opening.length),
  );

/** The arguments of every addClass(), including any nested call. */
export const addClassArguments = (code) => insideEach(code, /addClass\(/g);

/** Either quote can delimit a class attribute. Skip quotes inside {{ }}. */
const CLASS_ATTRIBUTE =
  /(?<![\w:-])class\s*=\s*(["'])((?:\{\{(?:(?!\}\})[\s\S])*\}\}|\{(?!\{)|(?!\1)[^{])*)\1/gi;

export const classAttributes = (source) =>
  [...source.matchAll(CLASS_ATTRIBUTE)].map(([, , classes]) => classes);

/** A template without its class attributes. */
export const withoutClassAttributes = (source) => source.replace(CLASS_ATTRIBUTE, "");

/**
 * Sets of classes that land on one element: a class attribute, a Twig string
 * (one value of a class map), all the arguments of one addClass(), or an array
 * named class or classes, as in link(text, url, { class: [...] }). This reads the
 * template as text, so it does not follow classes added to the same element in
 * separate steps.
 */
export function classLists(source) {
  const code = twigCode(source);
  return [
    ...classAttributes(source),
    ...quoted(code),
    ...[...addClassArguments(code), ...insideEach(code, /class(?:es)?['"]?\s*[:=]\s*\[/g)].map(
      (list) => quoted(list).join(" "),
    ),
  ].map((classes) => classes.split(/\s+/));
}

/** A value that can't be read from the template, such as a variable or a map lookup. */
const UNKNOWN = { text: "", open: true };

/**
 * The values a Twig expression can print. Each has the text that is known, and
 * is open if there may be more.
 */
function possibleValues(expression) {
  const code = expression.trim();
  const printed = (values) => values.filter(({ text, open }) => open || text.trim());

  // a ? b : c, a ? b, and a ?: c. What stands before a plain "?" is a condition.
  const operands = splitOutside(code, /(?<!\?)\?(?![?.]):?|:/g);
  if (operands.length > 1) {
    const count = (separator) => operands.filter(([, after]) => after === separator).length;
    const values = operands
      .filter(([, after]) => after !== "?")
      .flatMap(([operand, after]) =>
        after === "?:" ? printed(possibleValues(operand)) : possibleValues(operand),
      );
    return count("?") > count(":") ? [...values, { text: "", open: false }] : values;
  }

  const joined = splitOutside(code, /~/g);
  if (joined.length > 1) {
    const parts = joined.map(([part]) => possibleValues(part));
    const known = parts.map((values) => (values.length === 1 ? values[0] : UNKNOWN));
    return [{ text: known.map(({ text }) => text).join(""), open: known.some((v) => v.open) }];
  }

  const choices = splitOutside(code, /\?\?/g);
  if (choices.length > 1) return choices.flatMap(([choice]) => possibleValues(choice));

  const [[base], ...filters] = splitOutside(code, /\|/g);
  if (filters.length > 0) {
    return filters.reduce((values, [filter]) => {
      const fallback = filter.match(/^\s*default\(([\s\S]*)\)\s*$/);
      return fallback ? [...printed(values), ...possibleValues(fallback[1])] : [UNKNOWN];
    }, possibleValues(base));
  }

  const shape = outline(code);
  if (/^\(_+$/.test(shape)) return possibleValues(code.slice(1, -1));
  if (/^['"]_+$/.test(shape)) return [{ text: code.slice(1, -1), open: code.includes("#{") }];
  if (/^(?:null|none|false)?$/i.test(code)) return [{ text: "", open: false }];
  // A map written in place: { a: 'p-4', b: 'p-2' }[size].
  if (/^\{_+\[_+$/.test(shape)) {
    return splitOutside(enclosed(code, 1), /,/g)
      .filter(([entry]) => entry.trim())
      .flatMap(([entry]) => {
        const [[key, colon]] = splitOutside(entry, /:/g);
        return possibleValues(colon ? entry.slice(key.length + 1) : entry);
      });
  }
  return [UNKNOWN];
}

/**
 * The classes each class attribute can have: its fixed classes with each value
 * of each {{ }}, one at a time. A set is open if something else in the
 * attribute may add classes that matter to it.
 */
export function classAttributeSets(source, matters) {
  return classAttributes(source).flatMap((attribute) => {
    // The fixed text is at the even places, and the code of each {{ }} at the odd ones.
    const parts = attribute.split(/\{\{[-~]?((?:(?!\}\})[\s\S])*?)[-~]?\}\}/);
    const choices = parts.map((part, i) =>
      i % 2 ? possibleValues(part) : [{ text: part, open: false }],
    );
    const set = (chosen, { text, open }) => ({
      classes: parts
        .map((part, i) => (i === chosen ? text : i % 2 ? "" : part))
        .join("")
        .split(/\s+/)
        .filter(Boolean),
      open:
        open ||
        choices.some(
          (values, i) =>
            i % 2 && i !== chosen && values.some((value) => value.open || matters(value.text)),
        ),
    });
    return choices.flatMap((values, i) =>
      i % 2 || parts.length === 1 ? values.map((value) => set(i, value)) : [],
    );
  });
}

/**
 * Twig code without the quoted keys of its maps. A key follows "{" or ",". In
 * wide ? 'gap-6' : 'gap-4', the first string also stands before a colon, but it
 * is a value.
 */
export const withoutMapKeys = (code) => code.replace(/([{,]\s*)(['"])[\w-]+\2\s*:/g, "$1");

/** Every Twig file in components/ and templates/, as [path from the theme root, source]. */
export function twigFiles() {
  const root = new URL("../", import.meta.url);
  return ["components", "templates"].flatMap((dir) =>
    readdirSync(new URL(`${dir}/`, root), { recursive: true })
      .filter((path) => path.endsWith(".twig"))
      .map((path) => [`${dir}/${path}`, readFileSync(new URL(`${dir}/${path}`, root), "utf8")]),
  );
}
