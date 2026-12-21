/**
 * @file
 * Enhances the header with an expanding navigation disclosure.
 *
 * The stylesheet keeps the menu collapsed while the page loads. If this script
 * never runs, the navigation is shown instead. Closing an in-page link
 * happens before moving focus and scrolling, so the destination's position
 * reflects the collapsed header.
 */
((Drupal, once) => {
  const cleanups = new WeakMap();

  Drupal.behaviors.bayberryPageHeader = {
    attach(context) {
      once("bayberry-page-header", '[data-slot="page-header"]', context).forEach((header) => {
        const button = header.querySelector('[data-slot="menu-button"]');
        const menu = header.querySelector('[data-slot="menu"]');
        if (!button || !menu) {
          return;
        }

        const controller = new AbortController();
        const options = { signal: controller.signal };
        // Keep this in sync with tokens/scales.yml.
        const desktop = window.matchMedia("(min-width: 60rem)");
        const isOpen = () => button.getAttribute("aria-expanded") === "true";
        const close = () => button.setAttribute("aria-expanded", "false");

        button.addEventListener(
          "click",
          () => {
            button.setAttribute("aria-expanded", String(!isOpen()));
          },
          options,
        );

        // On the document, not the header: Safari leaves focus on the body when
        // a button is clicked. Focus elsewhere in the page stays where it is.
        document.addEventListener(
          "keydown",
          (event) => {
            const active = document.activeElement;
            const inScope = !active || active === document.body || header.contains(active);
            if (event.key === "Escape" && isOpen() && inScope) {
              close();
              button.focus();
            }
          },
          options,
        );

        menu.addEventListener(
          "click",
          (event) => {
            const link = event.target.closest("a[href]");
            if (
              !link ||
              event.defaultPrevented ||
              event.button !== 0 ||
              event.metaKey ||
              event.ctrlKey ||
              event.shiftKey ||
              event.altKey ||
              link.hasAttribute("download") ||
              (link.target && link.target !== "_self")
            ) {
              return;
            }
            const url = new URL(link.href, window.location.href);
            if (
              url.origin !== window.location.origin ||
              url.pathname !== window.location.pathname ||
              url.search !== window.location.search ||
              !url.hash
            ) {
              return;
            }
            let target;
            try {
              target = document.getElementById(decodeURIComponent(url.hash.slice(1)));
            } catch {
              return;
            }
            if (!target) {
              return;
            }
            // Keep a destination inside the navigation visible.
            if (!menu.contains(target)) {
              close();
            }
            event.preventDefault();
            if (!target.hasAttribute("tabindex") && target.tabIndex < 0) {
              target.setAttribute("tabindex", "-1");
            }
            target.focus({ preventScroll: true });
            // Native anchor navigation records the fragment in browser history.
            window.location.hash = url.hash;
            target.scrollIntoView();
          },
          options,
        );

        desktop.addEventListener(
          "change",
          (event) => {
            const active = document.activeElement;
            const footer = header.querySelector('[data-slot="menu-footer"]');
            close();
            if (event.matches && (active === button || footer?.contains(active))) {
              menu.querySelector("a[href]")?.focus();
            } else if (!event.matches && menu.contains(active)) {
              button.focus();
            }
          },
          options,
        );

        window.addEventListener(
          "pageshow",
          (event) => {
            if (event.persisted) {
              close();
              if (!desktop.matches && menu.contains(document.activeElement)) {
                button.focus();
              }
            }
          },
          options,
        );

        cleanups.set(header, () => {
          controller.abort();
          close();
          button.hidden = true;
        });
        button.hidden = false;
      });
    },

    detach(context, settings, trigger) {
      if (trigger === "unload") {
        once
          .remove("bayberry-page-header", '[data-slot="page-header"]', context)
          .forEach((header) => {
            cleanups.get(header)?.();
            cleanups.delete(header);
          });
      }
    },
  };
})(Drupal, once);
