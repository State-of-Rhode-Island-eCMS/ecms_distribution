/**
 * @file
 * Page Header: opens and closes the navigation on small screens.
 *
 * The button's aria-expanded is the only state. The stylesheet shows the
 * navigation while it is "true". Escape closes the menu and returns focus to
 * the button.
 */
((Drupal, once) => {
  Drupal.behaviors.bayberryPageHeader = {
    attach(context) {
      once("bayberry-page-header", '[data-slot="page-header"]', context).forEach((header) => {
        const button = header.querySelector('[data-slot="menu-button"]');
        if (!button) {
          return;
        }
        const isOpen = () => button.getAttribute("aria-expanded") === "true";

        button.addEventListener("click", () => {
          button.setAttribute("aria-expanded", String(!isOpen()));
        });

        document.addEventListener("keydown", (event) => {
          if (event.key === "Escape" && isOpen()) {
            button.setAttribute("aria-expanded", "false");
            button.focus();
          }
        });
      });
    },
  };
})(Drupal, once);
