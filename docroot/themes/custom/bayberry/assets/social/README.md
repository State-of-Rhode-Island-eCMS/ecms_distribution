# Social media icons

Brand marks for the `social-links` component, which picks one by a link's web address. They are kept here, not in the `bayberry` icon pack in `assets/icons`, so editors don't see them in the Canvas icon picker.

- `facebook`, `instagram`, `x`, `youtube`, `bluesky`, `threads`, `tiktok`, `flickr`: [Simple Icons](https://simpleicons.org/) 16.41.0, CC0 (`LICENSE-simple-icons.md`). Each file had its `role` and `<title>` removed and `fill="currentColor"` added, so it takes the link's color. The component hides them from assistive technology; the link's text names it.
- `website`: Lucide's `globe` (ISC, `../icons/LICENSE`), for any other address. Lucide removed its brand icons in version 1.0.

Simple Icons has no LinkedIn mark, so a LinkedIn link shows the globe.

To add a network: copy its SVG from Simple Icons, make the same three changes, and add its domain to the map in `components/social-links/social-links.twig`. Check the brand's own guidelines before changing a mark's shape or color.
