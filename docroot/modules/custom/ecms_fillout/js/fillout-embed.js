/**
 * @file
 * Loads Fillout's embed script for new Fillout embeds.
 *
 * Fillout's script sets up the embeds on the page once, when it runs. Canvas
 * inserts edited components into its preview without a page load, and then
 * attaches behaviors. once() finds the embeds that are new since the last
 * attach. For those, this adds the script again. Fillout's script skips
 * embeds it has already set up (data-fillout-initialized).
 */
((Drupal, once) => {
  const SRC = 'https://server.fillout.com/embed/v1/';

  Drupal.behaviors.ecmsFilloutEmbed = {
    attach(context) {
      if (!once('ecms-fillout-embed', '[data-fillout-id]', context).length) {
        return;
      }
      // Keep one copy of the script tag in the document.
      document
        .querySelectorAll('script[data-ecms-fillout-embed]')
        .forEach((script) => script.remove());
      const script = document.createElement('script');
      script.src = SRC;
      script.async = true;
      script.dataset.ecmsFilloutEmbed = '';
      document.body.appendChild(script);
    },
  };
})(Drupal, once);
