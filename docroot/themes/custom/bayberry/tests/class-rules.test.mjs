/**
 * Checks the class rules themselves. components.test.mjs applies them to the
 * theme's templates and stylesheets.
 */
import assert from "node:assert/strict";
import { describe, it } from "node:test";
import { readRoles } from "../scripts/tokens-to-css.mjs";
import {
  ROLES_FOR,
  applyProblems,
  bracketProblem,
  classProblem,
  classProblems,
  pairProblems,
} from "./class-rules.mjs";
import { withoutMapKeys } from "./twig.mjs";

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

describe("the class rules", () => {
  it("allow the classes the system is made of", () => {
    const allowed = [
      "text-h1",
      "text-heading",
      "hover:text-link-hover",
      "bg-status-open",
      "border-border",
      "border-t-accent",
      "border-transparent",
      "accent-action",
      "border",
      "border-0",
      "border-t-4",
      "ring-2",
      "w-1/2",
      "max-w-md",
      "w-full",
      "opacity-0",
      "grid-cols-2",
    ];
    assert.deepEqual(allowed.map(classProblem).filter(Boolean), []);
  });

  it("refuse classes Tailwind makes that step around the system", () => {
    const refused = [
      "leading-4",
      "lg:leading-none",
      "max-w-prose",
      "max-w-screen-md",
      "w-screen",
      "w-dvw",
      "lg:max-w-dvw",
      "min-w-svw",
      "size-lvw",
      "max-inline-dvw",
      "text-on-action/40",
      "hover:bg-action/[0.5]",
      "bg-current/50",
      "opacity-50",
      "border-3",
      "border-b-8",
      "ring-3",
    ];
    assert.deepEqual(
      refused.filter((name) => !classProblem(name)),
      [],
    );
  });

  it("refuse a role used for something it wasn't made for", () => {
    const refused = ["bg-heading", "bg-link", "text-border", "text-action", "border-t-tag"];
    refused.push("border-bs-tag", "border-be-heading");
    refused.push("fill-action", "shadow-accent", "accent-heading");
    assert.deepEqual(
      refused.filter((name) => !classProblem(name)),
      [],
    );
  });

  it("name only roles that surfaces.css defines", () => {
    const roles = readRoles();
    const unknown = Object.values(ROLES_FOR)
      .flat()
      .filter((role) => !roles.includes(`--color-${role}`));
    assert.deepEqual(unknown, []);
  });

  it("keep a fill and its text together, in the same state", () => {
    const paired = [
      "bg-action text-on-action hover:bg-action-hover hover:text-on-action-hover",
      "bg-action text-on-action hover:text-on-action",
      "text-on-surface hover:bg-on-surface hover:text-surface",
      "bg-accent h-1",
      "bg-status-open size-2",
      "text-heading before:bg-accent before:h-1",
      "bg-action text-on-action before:bg-accent before:h-1",
      "lg:bg-action lg:text-on-action lg:hover:text-on-action",
    ];
    const unpaired = [
      "text-on-action p-4",
      "bg-action text-heading",
      "bg-tag text-on-action",
      "text-on-surface hover:text-surface",
      "bg-on-surface hover:text-on-action-hover",
      // The state changes one of the two and keeps the other.
      "bg-action text-on-action hover:bg-action-hover",
      "bg-action text-on-action hover:text-heading",
      "bg-action text-on-action hover:bg-surface",
      "text-heading hover:bg-action",
      "bg-action text-on-action after:text-heading",
      "lg:bg-action lg:text-on-action lg:hover:bg-action-hover",
      // Status colors are tested as marks, not under text.
      "bg-status-closed text-on-surface",
      "text-heading hover:bg-status-open",
    ];
    const problems = (classes) => pairProblems(classes.split(" "));
    assert.deepEqual(paired.flatMap(problems), []);
    assert.deepEqual(
      unpaired.filter((classes) => problems(classes).length === 0),
      [],
    );
  });

  it("see a pair that is split over the arguments of addClass()", () => {
    const tag = (...classes) =>
      `<span{{ attributes.addClass(${classes.map((name) => `'${name}'`).join(", ")}) }}>`;
    assert.deepEqual(classProblems(tag("bg-icon-disc", "text-on-icon-disc")), []);
    assert.equal(classProblems(tag("flex", "text-on-icon-disc")).length, 1);
    assert.equal(classProblems(tag("text-on-icon-disc")).length, 1);
  });

  it("read an addClass() past a nested call", () => {
    const tag = (text) =>
      `<a{{ attributes.addClass('bg-action', sizes[size|default('md')]|default('p-4'), '${text}') }}>`;
    assert.deepEqual(classProblems(tag("text-on-action")), []);
    assert.equal(classProblems(tag("text-heading")).length, 1);
  });

  it("read an array of classes as one element's", () => {
    const link = (text) =>
      `{{ link(label, url, { class: ['data-[state=open]:flex', 'bg-action', '${text}'] }) }}`;
    assert.deepEqual(classProblems(link("text-on-action")), []);
    assert.equal(classProblems(link("text-heading")).length, 1);
    const set = (text) => `{% set classes = ['bg-action', '${text}'] %}`;
    assert.deepEqual(classProblems(set("text-on-action")), []);
    assert.equal(classProblems(set("text-heading")).length, 1);
  });

  it("judge a class attribute on its own, whatever the rest of the file pairs", () => {
    const pair = '<a class="bg-action text-on-action">';
    assert.deepEqual(classProblems(pair), []);
    assert.equal(classProblems(`${pair}<p class="text-on-action">`).length, 1);
    // Another call may add the fill, so a lone addClass() can't be judged.
    assert.deepEqual(
      classProblems(`${pair}<p{{ attributes.addClass('bg-action').addClass('text-on-action') }}>`),
      [],
    );
  });

  it("read both branches of a ternary, and no map keys", () => {
    assert.equal(withoutMapKeys("wide ? 'gap-7' : 'gap-4'"), "wide ? 'gap-7' : 'gap-4'");
    assert.equal(withoutMapKeys("{ 'gap-7': 'p-4', 'm-1': 'p-2' }"), "{  'p-4',  'p-2' }");
  });

  it("allow text-accent only where assistive technology skips it", () => {
    assert.deepEqual(classProblems('<span class="text-accent" aria-hidden="true">'), []);
    assert.deepEqual(classProblems("<span class='text-accent' aria-hidden='true'>"), []);
    assert.equal(classProblems("<span class='text-accent' data-aria-hidden='true'>").length, 1);
    assert.equal(classProblems('<p class="text-accent">').length, 1);
    const tag = (name, hidden) =>
      `<${name}{{ attributes.addClass('text-accent').setAttribute('aria-hidden', '${hidden}') }}>`;
    assert.deepEqual(classProblems(tag("span", "true")), []);
    assert.deepEqual(classProblems(tag("{{ tag }}", "true")), []);
    assert.equal(classProblems(tag("span", "false")).length, 1);
    assert.equal(classProblems("{% set note = 'text-accent flex' %}").length, 1);
    assert.equal(applyProblems(".note { @apply text-accent; }").length, 1);
  });

  it("read @apply", () => {
    assert.deepEqual(applyProblems(".a { @apply bg-action text-on-action border-2; }"), []);
    assert.equal(applyProblems(".a { @apply flex leading-none; }").length, 1);
    assert.equal(applyProblems(".a { @apply text-on-action; }").length, 1);
  });

  describe("check a class attribute's fixed classes with each value of its {{ }}", () => {
    const allowed = [
      // With no else branch, the fill may stand alone. It has no text to misread.
      "p-4 bg-action {{ x ? 'text-on-action' }}",
      "p-4 {{ on ? 'bg-action text-on-action' : 'bg-tag text-on-tag' }}",
      "bg-action {{ a ? 'text-on-action' : b ? 'text-on-action p-4' : 'text-on-action p-2' }}",
      "bg-action {{ (x ? 'text-on-action')|default('text-on-action p-4') }}",
      'bg-action {{ x ? "text-on-action" : "p-4" }}',
      "bg-action {{ { a: 'text-on-action', 'text-heading': 'p-4' }[tone] }}",
      // Compared strings, map keys and default() keys are not classes.
      "bg-action {{ tone == 'text-heading' ? 'text-on-action' }}",
      "bg-action {{ tone == 'text-on-tag' ? 'p-4' : 'p-2' }}",
      "bg-action {{ texts[tone|default('text-on-tag')] }}",
      // A variable, a map or another {{ }} may hold the other half.
      "text-on-action {{ fills[tone] }}",
      "text-on-action {{ fill }}",
      "bg-action text-on-action {{ x ? 'hover:bg-action-hover' }} {{ hover_text }}",
      "{{ x ? 'bg-action' : 'bg-tag' }} {{ x ? 'text-on-action' : 'text-on-tag' }}",
      "bg-action text-on-action {{ x ? 'hover:bg-action-hover' }} {{ x ? 'hover:text-on-action-hover' }}",
    ];
    const refused = [
      "text-heading {{ active ? 'bg-action' }}",
      "text-heading {{ active ? 'p-4' : 'bg-action' }}",
      "text-heading {{ a ? 'p-4' : b ? 'bg-action' : 'p-2' }}",
      "text-heading {{ fill|default('bg-action') }}",
      "text-heading {{ fill ?? 'bg-action' }}",
      "text-heading {{ { a: 'bg-action', b: 'p-4' }[tone] }}",
      // Without the fill, the text has nothing to sit on.
      "text-on-action {{ x ? 'bg-action' }}",
      "text-on-action {{ x ? 'bg-action' : false }}",
      "bg-action text-on-action {{ x ? 'hover:bg-action-hover' }} {{ wide ? 'p-4' : 'p-2' }}",
      // Nothing a variable adds takes a wrong pair away.
      "bg-action text-heading {{ size }}",
      "text-heading {{ active ? 'bg-action' }} {{ size }}",
      "text-on-action {{ { a: x ? 'bg-tag' : 'bg-action' }[tone] }}",
      // A wrong pair in one string is wrong however the string is printed.
      "{{ (x ? 'bg-action text-heading' : 'p-4')|trim }}",
      "p-4 {{ 'p-2 ' ~ (x ? 'bg-action text-heading' : 'p-1') }}",
    ];
    for (const classes of allowed) {
      it(`allow ${classes}`, () => {
        assert.deepEqual(classProblems(`<a class="${classes}">`), []);
      });
    }
    for (const classes of refused) {
      it(`refuse ${classes}`, () => {
        assert.equal(classProblems(`<a class="${classes}">`).length, 1);
      });
    }
  });

  it("check single-quoted attributes and ignore data-class", () => {
    assert.deepEqual(
      classProblems("<a data-class='bg-heading' class='bg-action text-on-action'>"),
      [],
    );
    assert.equal(classProblems("<a class='bg-heading'>").length, 1);
    assert.equal(classProblems("<a class='text-heading {{ active ? \"bg-action\" }}'>").length, 1);
  });

  it("allow half a pair in a map that an attribute with the other half prints", () => {
    const map = "{% set texts = { a: 'text-on-action', b: 'text-on-action p-4' } %}";
    assert.deepEqual(classProblems(`${map}<a class="bg-action {{ texts[tone] }}">`), []);
    assert.equal(classProblems(`${map}<a class="bg-tag {{ texts[tone] }}">`).length, 1);
    assert.equal(classProblems(`${map}<a class="bg-action">`).length, 1);
    // addClass() puts its classes on its own element.
    const added = "<p{{ attributes.addClass('text-on-action') }}>";
    assert.equal(classProblems(`${added}<a class="bg-action {{ size }}">`).length, 1);
  });

  describe("read the colors of one rule's @apply statements together", () => {
    const allowed = [
      ".a { @apply bg-action; @apply text-on-action; }",
      ".a { @apply bg-action text-on-action; &:hover { @apply bg-action-hover text-on-action-hover; } }",
      ".a { @apply bg-action text-on-action; &:hover { @apply bg-action-hover; @apply text-on-action-hover; } }",
      ".a { @apply bg-action text-on-action hover:bg-action-hover; &:hover { @apply text-on-action-hover; } }",
      ".a { @apply bg-action; @media (width >= 40rem) { @apply text-on-action; } }",
      ".a { @apply bg-action text-on-action; &:hover, &:focus-visible { @apply bg-action-hover; } &:hover { @apply text-on-action-hover; } &:focus-visible { @apply text-on-action-hover; } }",
      // The later statement wins.
      ".a { @apply bg-action text-on-action; @apply bg-tag text-on-tag; }",
      // It also wins over an earlier breakpoint, which is no more specific.
      ".a { @media print { @apply bg-tag; } @apply bg-action text-on-action; }",
      ".a { @variant lg { @apply bg-tag; } @apply bg-action text-on-action; }",
      ".a { @apply print:bg-tag; @apply bg-action text-on-action; }",
      ".a { &:hover { @apply lg:bg-tag; } @apply lg:hover:bg-action lg:hover:text-on-action; }",
      // Another element starts fresh.
      ".a { @apply bg-action text-on-action; & a { @apply text-heading; } }",
      ".a { @apply bg-action text-on-action; > span { @apply bg-tag text-on-tag; } }",
      ".a { @apply bg-action text-on-action; &:hover span { @apply text-heading; } }",
      ".a { @apply bg-action text-on-action; .b { @apply text-heading; } }",
      "@layer components { .a { @apply bg-action text-on-action; } .b { @apply text-heading; } }",
      // A box drawn beside the text.
      ".a { @apply text-heading; &::before { @apply bg-accent; } }",
      ".a { @apply bg-action text-on-action; &:hover::after { @apply bg-status-open; } }",
      // Braces and semicolons in a string are not the stylesheet's.
      `.a { @apply bg-action; content: "};"; @apply text-on-action; }`,
    ];
    const refused = [
      ".a { @apply bg-action; @apply text-heading; }",
      ".a { @apply bg-action; @apply text-heading }",
      ".a { @apply bg-action text-on-action; &:hover { @apply bg-action-hover; } }",
      ".a { @apply bg-action text-on-action; &:focus-visible { @apply text-heading; } }",
      ".a { @apply bg-action text-on-action; &[aria-current='page'] { @apply bg-tag; } }",
      ".a { @apply bg-action text-on-action; .open & { @apply bg-tag; } }",
      ".a { @apply bg-action text-heading; a& { @apply bg-action text-on-action; } }",
      ".a { @apply bg-action text-on-action; @media print { @apply bg-tag; } }",
      ".a { @apply bg-action text-on-action; @variant hover { @apply bg-action-hover; } }",
      ".a { @apply bg-action text-on-action; @media (width >= 40rem) { &:hover { @apply bg-action-hover; } } }",
      ".a { &:hover { @apply bg-action-hover; } @apply bg-action text-on-action; }",
      String.raw`.a { content: "\""; } .b { @apply bg-action text-heading; } .c { content: ""; }`,
      "@utility a { @apply bg-action text-on-action; &:hover { @apply bg-action-hover; } }",
      ".a { @apply bg-action text-on-action; & a { @apply text-on-action; } }",
      ".a { @apply bg-action text-on-action; &::after { @apply text-heading; } }",
    ];
    for (const css of allowed) {
      it(`allow ${css}`, () => assert.deepEqual(applyProblems(css), []));
    }
    for (const css of refused) {
      it(`refuse ${css}`, () => assert.equal(applyProblems(css).length, 1));
    }
  });
});
