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
  /** How long a choice waits for GTranslate's script: 100 tries of 100ms. */
  const WAIT_TRIES = 100;
  const WAIT_MS = 100;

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

        // Shows the language the page is in. A cookie code that is not an
        // option leaves the select empty, so fall back to the site's language.
        const showCurrent = () => {
          select.value = currentLanguage() || source;
          if (!select.value) {
            select.value = source;
          }
        };
        showCurrent();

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

        // GTranslate's script loads after the page. A choice made before it
        // is ready waits for it, then translates to the select's value at
        // that time. The script's wake-up listener only exists once it has
        // run, so wake it again just before translating. If the script never
        // loads, the select goes back to the page's language, so the same
        // choice fires "change" again when tried later.
        let pending = null;
        const translate = (tries = 0) => {
          if (typeof window.doGTranslate === "function") {
            pending = null;
            wake();
            window.doGTranslate(`${source}|${select.value}`);
          } else if (tries < WAIT_TRIES) {
            pending = setTimeout(() => translate(tries + 1), WAIT_MS);
          } else {
            pending = null;
            showCurrent();
          }
        };

        select.addEventListener("change", () => {
          clearTimeout(pending);
          translate();
        });
      });
    },
  };
})(Drupal, once);
