/**
 * @file
 * Language Select: translates the page when a greeting is chosen.
 *
 * GTranslate's own script, in the hidden widget slot, defines
 * window.doGTranslate(), loads Google's library and keeps the chosen language
 * in Google's "googtrans" cookie (/en/es). The select starts on that language,
 * so it still shows the right greeting after a reload. Choosing the site's own
 * language restores the original text.
 */
((Drupal, once) => {
  /** Google's codes that differ from GTranslate's. */
  const fromGoogle = { "pt-PT": "pt-pt" };

  /** The language in the googtrans cookie, or null. */
  const currentLanguage = () => {
    const match = document.cookie.match(/(?:^|;\s*)googtrans=([^;]*)/);
    const code = match ? decodeURIComponent(match[1]).split("/")[2] : null;
    return code ? fromGoogle[code] || code : null;
  };

  Drupal.behaviors.bayberryLanguageSelect = {
    attach(context) {
      once("bayberry-language-select", '[data-slot="language-select"]', context).forEach((root) => {
        const select = root.querySelector('[data-slot="select"]');
        if (!select) {
          return;
        }
        const source = root.dataset.defaultLanguage || "en";

        select.value = currentLanguage() || source;
        if (!select.value) {
          select.value = source;
        }

        // GTranslate loads Google's library when the pointer or focus enters
        // its own widget. That widget is hidden, so pass the select's events
        // on to it.
        const wake = () => {
          root
            .querySelector('[data-slot="widget"] .gtranslate_wrapper')
            ?.dispatchEvent(new Event("focusin"));
        };
        select.addEventListener("pointerenter", wake);
        select.addEventListener("focus", wake);

        select.addEventListener("change", () => {
          wake();
          if (typeof window.doGTranslate === "function") {
            window.doGTranslate(`${source}|${select.value}`);
          }
        });
      });
    },
  };
})(Drupal, once);
