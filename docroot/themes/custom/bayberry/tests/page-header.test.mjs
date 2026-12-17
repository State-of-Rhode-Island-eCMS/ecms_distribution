/** Disclosure state, lifecycle and Governor contact placement regressions. */
import assert from "node:assert/strict";
import { readFileSync } from "node:fs";
import { describe, it } from "node:test";
import vm from "node:vm";
import { parse } from "yaml";

const read = (path) => readFileSync(new URL(`../${path}`, import.meta.url), "utf8");
const source = read("components/page-header/page-header.js");

function setup() {
  const document = Object.assign(new EventTarget(), {
    activeElement: null,
    getElementById: () => target,
  });
  class Element extends EventTarget {
    hidden = true;
    attrs = new Map();
    tabIndex = -1;
    setAttribute(name, value) {
      this.attrs.set(name, value);
    }
    getAttribute(name) {
      return this.attrs.get(name);
    }
    hasAttribute(name) {
      return this.attrs.has(name);
    }
    focus() {
      document.activeElement = this;
    }
    scrollIntoView() {
      this.scrolled = true;
    }
    contains(element) {
      return element === this;
    }
  }
  document.body = new Element();
  const button = new Element();
  button.setAttribute("aria-expanded", "false");
  const target = new Element();
  const link = new Element();
  link.href = "https://example.test/#need-help";
  link.closest = () => link;
  const menu = new Element();
  menu.contains = (element) => element === link;
  menu.querySelector = () => link;
  const header = new Element();
  header.querySelector = (selector) =>
    selector.includes("menu-button") ? button : selector.includes('"menu"') ? menu : null;
  const desktop = new EventTarget();
  desktop.matches = false;
  const window = new EventTarget();
  window.matchMedia = () => desktop;
  window.location = new URL("https://example.test/");
  let attached = false;
  const once = () => (attached ? [] : ((attached = true), [header]));
  once.remove = () => (attached ? ((attached = false), [header]) : []);
  const Drupal = { behaviors: {} };
  vm.runInNewContext(source, { Drupal, once, window, document, AbortController, URL });
  const behavior = Drupal.behaviors.bayberryPageHeader;
  return { behavior, button, header, menu, target, link, document, desktop, window };
}

describe("page header disclosure", () => {
  it("reveals the toggle only after attachment and attaches once", () => {
    const { behavior, button } = setup();
    assert.equal(button.hidden, true);
    behavior.attach({});
    behavior.attach({});
    assert.equal(button.hidden, false);
    button.dispatchEvent(new Event("click"));
    assert.equal(button.getAttribute("aria-expanded"), "true");
  });

  it("closes on Escape and returns focus to the toggle", () => {
    const { behavior, button, header, document } = setup();
    behavior.attach({});
    button.dispatchEvent(new Event("click"));
    document.activeElement = header;
    document.dispatchEvent(Object.assign(new Event("keydown"), { key: "Escape" }));
    assert.equal(button.getAttribute("aria-expanded"), "false");
    assert.equal(document.activeElement, button);
  });

  it("closes on Escape when the click left focus on the body, as in Safari", () => {
    const { behavior, button, document } = setup();
    behavior.attach({});
    button.dispatchEvent(new Event("click"));
    document.activeElement = document.body;
    document.dispatchEvent(Object.assign(new Event("keydown"), { key: "Escape" }));
    assert.equal(button.getAttribute("aria-expanded"), "false");
    assert.equal(document.activeElement, button);
  });

  it("ignores Escape while focus is elsewhere in the page", () => {
    const { behavior, button, target, document } = setup();
    behavior.attach({});
    button.dispatchEvent(new Event("click"));
    target.focus();
    document.dispatchEvent(Object.assign(new Event("keydown"), { key: "Escape" }));
    assert.equal(button.getAttribute("aria-expanded"), "true");
    assert.equal(document.activeElement, target);
  });

  it("collapses before focusing the contact destination", () => {
    const { behavior, button, menu, link, target, document, window } = setup();
    behavior.attach({});
    button.dispatchEvent(new Event("click"));
    const click = Object.assign(new Event("click", { cancelable: true }), { button: 0 });
    Object.defineProperty(click, "target", { value: link });
    menu.dispatchEvent(click);
    assert.equal(click.defaultPrevented, true);
    assert.equal(button.getAttribute("aria-expanded"), "false");
    assert.equal(document.activeElement, target);
    assert.equal(target.getAttribute("tabindex"), "-1");
    assert.equal(target.scrolled, true);
    assert.equal(window.location.hash, "#need-help");
  });

  it("preserves modified link clicks", () => {
    const { behavior, button, menu, link, document } = setup();
    behavior.attach({});
    button.dispatchEvent(new Event("click"));
    const click = Object.assign(new Event("click", { cancelable: true }), {
      button: 0,
      ctrlKey: true,
    });
    Object.defineProperty(click, "target", { value: link });
    menu.dispatchEvent(click);
    assert.equal(click.defaultPrevented, false);
    assert.equal(document.activeElement, null);
    assert.equal(button.getAttribute("aria-expanded"), "true");
  });

  it("leaves a missing fragment destination to native navigation", () => {
    const { behavior, button, menu, link, document } = setup();
    document.getElementById = () => null;
    behavior.attach({});
    button.dispatchEvent(new Event("click"));
    const click = Object.assign(new Event("click", { cancelable: true }), { button: 0 });
    Object.defineProperty(click, "target", { value: link });
    menu.dispatchEvent(click);
    assert.equal(click.defaultPrevented, false);
    assert.equal(button.getAttribute("aria-expanded"), "true");
  });

  it("resets a restored mobile page and returns focus out of hidden links", () => {
    const { behavior, button, link, window, document } = setup();
    behavior.attach({});
    button.dispatchEvent(new Event("click"));
    link.focus();
    window.dispatchEvent(Object.assign(new Event("pageshow"), { persisted: true }));
    assert.equal(button.getAttribute("aria-expanded"), "false");
    assert.equal(document.activeElement, button);
  });

  it("moves focus out of navigation when entering the collapsed breakpoint", () => {
    const { behavior, button, desktop, document, link } = setup();
    behavior.attach({});
    link.focus();
    desktop.dispatchEvent(Object.assign(new Event("change"), { matches: false }));
    assert.equal(document.activeElement, button);
  });

  it("releases listeners and restores the fallback on unload", () => {
    const { behavior, button } = setup();
    behavior.attach({});
    behavior.detach({}, {}, "unload");
    assert.equal(button.hidden, true);
    button.dispatchEvent(new Event("click"));
    assert.equal(button.getAttribute("aria-expanded"), "false");
    behavior.attach({});
    button.dispatchEvent(new Event("click"));
    assert.equal(button.getAttribute("aria-expanded"), "true");
  });

  it("joins the header to the primary band while keeping mobile link separators", () => {
    const header = read("components/page-header/page-header.twig").match(/<header[^>]*>/)[0];
    assert.match(header, /setAttribute\('data-surface', 'primary'\)/);
    assert.doesNotMatch(header, /\bborder(?:-|\b)/);
    const navigation = read("components/main-navigation/main-navigation.twig");
    assert.match(navigation, /\bborder-b\b/);
    assert.match(navigation, /\blg:border-0\b/);
  });

  it("pairs the inline body links with a scaled 18px site name", () => {
    const navigation = read("components/main-navigation/main-navigation.twig");
    const classes = navigation.match(/set link_classes = '([^']+)'/)?.[1].split(/\s+/);
    assert.ok(classes.includes("max-lg:text-title"));
    assert.ok(classes.includes("lg:text-body"));
    assert.ok(classes.includes("lg:font-medium"));
    const branding = read("components/site-branding/site-branding.tailwind.css");
    const name = branding.split("@utility text-site-name {")[1].split("@utility")[0];
    assert.match(name, /font-size: calc\(1rem \* var\(--fs\)\)/);
    assert.match(name, /@variant lg \{\s*font-size: calc\(1\.125rem \* var\(--fs\)\)/);
  });

  it("aligns Menu on its own flex line and preserves the Canvas Tools drop target", () => {
    const header = read("components/page-header/page-header.twig");
    const button = header.match(/<button[^>]*data-slot="menu-button"[^>]*>/)?.[0];
    assert.match(button, /\bms-auto\b/);
    const css = read("components/page-header/page-header.tailwind.css");
    const rule = css.match(
      /\[data-slot="tools"\]:has\(> \.canvas--slot-empty-placeholder:only-child\)\s*\{([^}]+)\}/,
    )?.[1];
    assert.match(rule, /width: 100%/);
    assert.doesNotMatch(rule, /display:\s*none|visibility:\s*hidden/);
  });

  it("keeps the JavaScript breakpoint aligned with the shared scale", () => {
    const scales = parse(read("tokens/scales.yml"));
    assert.equal(scales.breakpoint.lg.$value.unit, "rem");
    assert.ok(source.includes(`(min-width: ${scales.breakpoint.lg.$value.value}rem)`));
  });

  it("places a contact CTA in the Governor menu with a matching destination", () => {
    const recipe = parse(
      read("recipes/bayberry_governor_page_template/config/canvas.page_variant.governor.yml"),
    );
    const tree = Object.values(recipe.component_tree);
    const contact = tree.find((item) => item.inputs.url === "#need-help");
    assert.equal(contact.component_id, "sdc.bayberry.cta");
    assert.equal(contact.slot, "menu_footer");
    assert.equal(
      recipe.component_tree[contact.parent_uuid].component_id,
      "sdc.bayberry.page-header",
    );
    assert.ok(tree.some((item) => item.inputs.anchor_id === "need-help"));
    assert.ok(!JSON.stringify(recipe).includes("sticky-help-link"));
  });
});
