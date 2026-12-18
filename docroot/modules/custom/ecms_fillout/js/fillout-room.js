/**
 * @file
 * Adds space under a Fillout form.
 *
 * With dynamic resize, Fillout sets the embed div's height to fit the form.
 * Its iframe is 100% of that height, so long dropdowns open past the bottom
 * and get cut off. For embeds with data-ecms-fillout-room, this adds that
 * many pixels to each height Fillout sets.
 */
((Drupal, once) => {
  Drupal.behaviors.ecmsFilloutRoom = {
    attach(context) {
      once('ecms-fillout-room', '[data-ecms-fillout-room]', context).forEach(
        (box) => {
          const room = parseInt(box.dataset.ecmsFilloutRoom, 10) || 0;
          if (!room) {
            return;
          }
          // The height this behavior set last. A different height comes from
          // Fillout.
          let ours = '';
          const fit = () => {
            const height = box.style.height;
            if (!height || height === ours) {
              return;
            }
            const pixels = parseInt(height, 10);
            if (!pixels) {
              return;
            }
            ours = `${pixels + room}px`;
            box.style.height = ours;
          };
          new MutationObserver(fit).observe(box, {
            attributes: true,
            attributeFilter: ['style'],
          });
        },
      );
    },
  };
})(Drupal, once);
