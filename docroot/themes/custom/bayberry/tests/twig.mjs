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

/** What each match of a pattern opens. The pattern ends at the opening bracket. */
const insideEach = (code, pattern) =>
  [...code.matchAll(pattern)].map(({ 0: opening, index }) =>
    enclosed(code, index + opening.length),
  );

/** The arguments of every addClass(), including any nested call. */
export const addClassArguments = (code) => insideEach(code, /addClass\(/g);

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
    ...[...source.matchAll(/class="([^"]*)"/g)].map(([, classes]) => classes),
    ...quoted(code),
    ...[...addClassArguments(code), ...insideEach(code, /class(?:es)?['"]?\s*[:=]\s*\[/g)].map(
      (list) => quoted(list).join(" "),
    ),
  ].map((classes) => classes.split(/\s+/));
}

/**
 * The class attributes with no {{ }}, which hold all of their element's classes.
 * An addClass() may not: another call can add more to the same element.
 */
export const completeClassLists = (source) =>
  [...source.matchAll(/class="([^"{]*)"/g)].map(([, classes]) =>
    classes.split(/\s+/).filter(Boolean),
  );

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
