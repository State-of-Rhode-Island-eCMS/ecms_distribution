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

/**
 * Sets of classes that land on one element: a class attribute, a Twig string
 * (one value of a class map), or all the arguments of one addClass(). This
 * reads the template as text, so it does not follow classes added to the same
 * element in separate steps.
 */
export function classLists(source) {
  const code = twigCode(source);
  return [
    ...[...source.matchAll(/class="([^"]*)"/g)].map(([, classes]) => classes),
    ...quoted(code),
    ...[...code.matchAll(/addClass\(([^)]*)/g)].map(([, args]) => quoted(args).join(" ")),
  ].map((classes) => classes.split(/\s+/));
}

/**
 * The sets of classes that are known in full: a class attribute with no {{ }},
 * or an addClass() whose arguments are all strings.
 */
export function completeClassLists(source) {
  return [
    ...[...source.matchAll(/class="([^"{]*)"/g)].map(([, classes]) => classes),
    ...[...twigCode(source).matchAll(/addClass\(((?:\s*(['"])[^'"()]*\2\s*,?)+)\s*\)/g)].map(
      ([, args]) => quoted(args).join(" "),
    ),
  ].map((classes) => classes.split(/\s+/).filter(Boolean));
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
