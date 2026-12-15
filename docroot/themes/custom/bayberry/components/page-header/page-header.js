/**
 * @file
 * Page Header: opens and closes the phone menu.
 *
 * The button's aria-expanded is the only state the stylesheet reads: while it
 * is "true", the header fills the screen. While the menu is open, everything
 * else on the page is inert, so the keyboard and screen readers stay in the
 * header, as they would in a modal dialog.
 *
 * The menu closes on Escape (focus goes back to the button), on a click on a
 * link in it, when the window grows past the lg breakpoint, and when the page
 * comes back from the back-forward cache.
 */
((Drupal, once) => {
  // The theme's lg breakpoint (src/css/base/theme.css). The menu exists only
  // below it.
  const desktop = window.matchMedia("(min-width: 60rem)");

  /**
   * Makes everything outside the element inert.
   *
   * Walks up from the element to the body and marks the siblings at each
   * level. Elements that were already inert are left alone.
   *
   * @param {Element} element
   *   The element to keep usable.
   *
   * @return {Element[]}
   *   The elements made inert, for release().
   */
  const isolate = (element) => {
    const marked = [];
    for (let node = element; node && node !== document.body; node = node.parentElement) {
      for (const sibling of node.parentElement?.children ?? []) {
        if (
          sibling !== node &&
          !sibling.inert &&
          !["SCRIPT", "STYLE", "TEMPLATE"].includes(sibling.tagName)
        ) {
          sibling.inert = true;
          marked.push(sibling);
        }
      }
    }
    return marked;
  };

  Drupal.behaviors.bayberryPageHeader = {
    attach(context) {
      once("bayberry-page-header", '[data-slot="page-header"]', context).forEach((header) => {
        const button = header.querySelector('[data-slot="menu-button"]');
        const menu = header.querySelector('[data-slot="menu"]');
        if (!button || !menu) {
          return;
        }
        let inertElements = [];
        const isOpen = () => button.getAttribute("aria-expanded") === "true";

        const open = () => {
          // The open header leaves the page's flow. Its height holds the
          // header's place, so the page behind doesn't move.
          header.style.height = `${header.offsetHeight}px`;
          button.setAttribute("aria-expanded", "true");
          inertElements = isolate(header);
        };

        const close = ({ focusButton = false } = {}) => {
          if (!isOpen()) {
            return;
          }
          button.setAttribute("aria-expanded", "false");
          header.style.removeProperty("height");
          inertElements.forEach((element) => {
            element.inert = false;
          });
          inertElements = [];
          if (focusButton) {
            button.focus();
          }
        };

        button.addEventListener("click", () => {
          if (isOpen()) {
            close();
          } else {
            open();
          }
        });

        // A link to a place on the same page would otherwise leave the menu
        // open over it.
        menu.addEventListener("click", (event) => {
          if (event.target.closest("a[href]")) {
            close();
          }
        });

        document.addEventListener("keydown", (event) => {
          if (event.key === "Escape" && isOpen()) {
            close({ focusButton: true });
          }
        });

        desktop.addEventListener("change", (event) => {
          if (event.matches) {
            close();
          }
        });

        window.addEventListener("pageshow", (event) => {
          if (event.persisted) {
            close();
          }
        });
      });
    },
  };
})(Drupal, once);
