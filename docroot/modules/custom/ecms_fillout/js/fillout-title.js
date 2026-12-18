/**
 * @file
 * Names a Fillout form's iframe after the form.
 *
 * Fillout's script titles the iframe it adds with the form ID, which screen
 * readers announce as the frame's name. For embeds with
 * data-fillout-ecms-title, this replaces that title with the attribute's
 * value, usually the media item's name.
 *
 * This does not use once(): its data-once attribute would reach the form URL,
 * because Fillout adds each data attribute outside data-fillout-* to it as a
 * query parameter.
 */
((Drupal) => {
  const seen = new WeakSet();

  Drupal.behaviors.ecmsFilloutTitle = {
    attach(context) {
      const boxes = [];
      if (
        context instanceof Element &&
        context.matches('[data-fillout-ecms-title]')
      ) {
        boxes.push(context);
      }
      boxes.push(...context.querySelectorAll('[data-fillout-ecms-title]'));
      boxes
        .filter((box) => !seen.has(box))
        .forEach((box) => {
          seen.add(box);
          const title = box.dataset.filloutEcmsTitle;
          const name = () => {
            box.querySelectorAll('iframe').forEach((frame) => {
              if (frame.title !== title) {
                frame.title = title;
              }
            });
          };
          // Fillout adds the iframe after its script loads, which is after
          // this runs.
          new MutationObserver(name).observe(box, {
            childList: true,
            subtree: true,
          });
          name();
        });
    },
  };
})(Drupal);
