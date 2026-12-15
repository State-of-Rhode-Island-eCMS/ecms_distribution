/**
 * @file
 * User Settings: opens the panel, and applies and saves each setting.
 *
 * The cookies match the ecms (Quahog) theme's, so a visitor's settings carry
 * between state sites. On a .ri.gov host they are shared across .ri.gov. On
 * any other host, such as a local site, they stay on that host, because a
 * browser refuses a cookie for a domain the page is not on.
 * templates/layout/html.html.twig reads them before the first paint.
 *
 * The panel closes on Escape (focus goes back to the button), on a click
 * outside it, and when focus leaves it.
 */
((Drupal, once) => {
  const root = document.documentElement;
  const domain = /(^|\.)ri\.gov$/.test(window.location.hostname) ? "; domain=.ri.gov" : "";

  /**
   * Saves a setting for a year.
   *
   * @param {string} name
   *   The cookie name.
   * @param {string} value
   *   The value.
   */
  const save = (name, value) => {
    document.cookie = `${name}=${value}; max-age=31536000; path=/; samesite=strict${domain}`;
  };

  /**
   * Applies a color scheme: "light", "dark", or "auto" to follow the system.
   *
   * @param {string} scheme
   *   The scheme.
   */
  const applyScheme = (scheme) => {
    root.classList.remove("light", "dark");
    if (scheme === "light" || scheme === "dark") {
      root.classList.add(scheme);
    }
  };

  Drupal.behaviors.bayberryUserSettings = {
    attach(context) {
      once("bayberry-user-settings", '[data-slot="user-settings"]', context).forEach((settings) => {
        const button = settings.querySelector('[data-slot="toggle"]');
        const panel = settings.querySelector('[data-slot="panel"]');
        if (!button || !panel) {
          return;
        }
        const isOpen = () => button.getAttribute("aria-expanded") === "true";

        // The page width and the bar height grow with the settings, so the
        // panel would move under the pointer while a slider is dragged. The
        // slider would then read a new value, and the panel would move again.
        // Hold the panel where it is on screen until it closes.
        let shiftX = 0;
        let shiftY = 0;
        const unpin = () => {
          shiftX = 0;
          shiftY = 0;
          panel.style.removeProperty("translate");
        };
        const pinWhile = (change) => {
          const before = panel.getBoundingClientRect();
          change();
          const after = panel.getBoundingClientRect();
          shiftX += before.left - after.left;
          shiftY += before.top - after.top;
          panel.style.translate = `${shiftX}px ${shiftY}px`;
        };
        window.addEventListener("resize", unpin);

        const close = ({ focusButton = false } = {}) => {
          if (!isOpen()) {
            return;
          }
          unpin();
          button.setAttribute("aria-expanded", "false");
          if (focusButton) {
            button.focus();
          }
        };

        button.addEventListener("click", () => {
          if (isOpen()) {
            close();
          } else {
            button.setAttribute("aria-expanded", "true");
          }
        });

        settings.addEventListener("keydown", (event) => {
          if (event.key === "Escape" && isOpen()) {
            event.stopPropagation();
            close({ focusButton: true });
          }
        });

        settings.addEventListener("focusout", (event) => {
          if (event.relatedTarget && !settings.contains(event.relatedTarget)) {
            close();
          }
        });

        document.addEventListener("click", (event) => {
          if (!settings.contains(event.target)) {
            close();
          }
        });

        // Show the settings in force: html.html.twig has applied the cookies.
        const scheme = root.classList.contains("dark")
          ? "dark"
          : root.classList.contains("light")
            ? "light"
            : "auto";
        panel.querySelectorAll('input[type="radio"]').forEach((radio) => {
          radio.checked = radio.value === scheme;
          radio.addEventListener("change", () => {
            applyScheme(radio.value);
            save("lightMode", radio.value);
          });
        });

        panel.querySelectorAll("input[data-setting]").forEach((slider) => {
          const name = slider.dataset.setting;
          const current = parseFloat(root.style.getPropertyValue(`--${name}`));
          if (!Number.isNaN(current)) {
            slider.value = String(current);
          }
          // Apply while dragging; save once the value is chosen.
          slider.addEventListener("input", () => {
            pinWhile(() => root.style.setProperty(`--${name}`, slider.value));
          });
          slider.addEventListener("change", () => {
            pinWhile(() => root.style.setProperty(`--${name}`, slider.value));
            save(name, slider.value);
          });
        });
      });
    },
  };
})(Drupal, once);
