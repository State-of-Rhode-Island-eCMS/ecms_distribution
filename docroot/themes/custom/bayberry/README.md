# Bayberry

Bayberry is the Tailwind and Canvas theme for State of Rhode Island sites, and the successor to Quahog (the `ecms` theme). Its first site is the Office of the Governor.

It is built on these rules:

- **Pages are built in Drupal Canvas** from the single-directory components in `components/`. There are no Paragraphs and no Features modules.
- **Styling is Tailwind CSS v4**, configured in CSS under `src/css/`.
- **Site configuration ships as recipes** in `recipes/`.
- **Design tokens are the source.** Values are written once, in `bayberry.tokens.yml` and `tokens/`, and the build writes the Tailwind theme from them. A token has one name: its path, its CSS variable and its class match (see "Design tokens and the core patch" below).

## Requirements

- Node 24 on your own machine (`.nvmrc`). The DDEV container stays on Node 10 for the distribution's older build, so run the commands below on the host.
- Drupal core 11.4 with the Design Tokens patch in `patches/` (applied by Composer), and Canvas 1.14.
- The distribution's `ecms_brand` module. Both the Governor and shared site recipes install it through the dependency in `bayberry.info.yml`. The theme's hook classes use its services, so Drupal can't rebuild the container of a Bayberry site that lacks the module, and `drush en ecms_brand` may then fail too. Before launch, reinstall a site that had Bayberry before this dependency. To keep such a site, enable the module before deploying the token stylesheet code.

## Commands

Run these in this directory.

| Command                | What it does                                                                |
| ---------------------- | --------------------------------------------------------------------------- |
| `npm ci`               | Installs the build tools.                                                   |
| `npm run build`        | Builds `dist/bayberry.css`. CI runs this; `dist/` is not committed.         |
| `npm run dev`          | Rebuilds the CSS when a Twig or CSS file changes.                           |
| `npm test`             | Builds the stylesheet, then checks tokens, scales, contrast and components. |
| `npm run icons`        | Copies the Lucide icons listed in `scripts/icons.mjs` into `assets/icons`.  |
| `npm run format`       | Formats CSS, JavaScript, YAML and Markdown with Prettier.                   |
| `npm run format:check` | Fails if anything is unformatted.                                           |

`npm run dev` does not watch `bayberry.tokens.yml`, `tokens/` or `src/css/base/surfaces.css`. After changing any of them, or `bayberry.fonts.yml`, run `npm run generate`. Palettes need no build step.

## The local Governor site

The Governor site runs as a second site in the `ecms` DDEV project, at <https://ecms-governor.ddev.site>. Your existing ecms site is not touched.

```sh
npm ci && npm run build      # in this directory, on the host
ddev governor-install        # anywhere in the project; also rebuilds from scratch
ddev governor-drush uli      # drush against the Governor site
```

`ddev governor-install` drops and recreates the `governor` database, installs the `minimal` profile, applies core's `standard` recipe, then applies `recipes/bayberry_governor_site`. Set `GOVERNOR_PROFILE` to install from a different profile.

## Layout

```
bayberry.tokens.yml      the design tokens a site may override (weights, widths, spaces, type sizes and line heights)
tokens/                  the scales every site shares, and the type styles; core does not read these
logo.svg                 the logo, drawn in surface roles (see "The logo" below)
bayberry.icons.yml       the "bayberry" icon pack for core's Icon API (see "Icons" below)
assets/icons/            the pack's icons, copied from Lucide by `npm run icons`
assets/social/           social media marks for the social-links component (see "Social media links" below)
bayberry.fonts.yml       the approved fonts a site's brand can choose (see "Palettes and brand" below)
src/css/palettes/        one file per palette; each site loads only its own
src/css/card-styles/     card borders, one file per style
src/css/icon-styles/     content icons, one file per style
src/css/base/            the shared system: surfaces, system colors, letter spacing, User Settings, page widths, elements
src/css/generated/       the Tailwind theme, type styles and font faces, built from the tokens, the fonts and base/surfaces.css; not committed
components/<name>/       one folder per component: .component.yml, .twig, optional .js, optional .tailwind.css
templates/               Drupal template overrides; block and menu templates hand off to components
recipes/                 the Governor site's recipes; the shared ones are in the repository's site-recipes/
scripts/                 the generators and the icon copier
src/BrandResolver.php    the available palette and brand choices and their fallbacks
src/DesignTokenResolver.php  validates site overrides and calculates fluid sizes
src/Hook/                hook classes: palette and brand, logo, design tokens, page, menu, office hours, news, GTranslate
src/OfficeHours.php      converts Office Hours values for the office-hours component
tests/                   Node tests; PHP unit and kernel tests in tests/src/
dist/                    built CSS, and dist/settings/: one small file per font and heading case choice; not committed
```

## Color: surfaces

Color comes from the surface a component sits on, never from a prop.

- Putting `data-surface="primary"` on an element redefines every color role for everything inside it. The surfaces are `default`, `primary`, `primary-light`, `inverse` and `official`. The names match the section themes of Quahog's Dynamic Section, so Quahog pages map onto them.
- Components use role utilities such as `bg-surface`, `text-heading` and `border-border`. Tailwind's default palette is removed, so there is no `bg-blue-500`.
- `src/css/base/surfaces.css` defines the roles, the same on every site. A role is named in Tailwind's color namespace, so `--color-heading` is the variable `text-heading` reads. Hand-written CSS uses the same name: `var(--color-heading)`. Each value is written `light-dark(<light>, <dark>)`, so a role cannot have a light value without a dark one. The build expands these into rules that older browsers understand.
- Each role points at a primitive, such as `--bb-primary-600`. The site's palette gives the primitives their values (see "Palettes and brand" below).
- `npm test` fails if a surface is missing a role, or if a text, control or focus pair falls below WCAG 2.1 AA in either scheme with any palette.

With no class on `<html>` the page follows the operating system's color scheme. The User Settings menu forces one with `html.light` or `html.dark`.

## Palettes and brand

Bayberry is one design system. A site's look has two layers:

- **Its palette**, the starting place: the colors, chosen from the palettes developers add to the theme.
- **Its brand**, the site's own choices on top of the palette: its heading font, its body font, its heading case, its card and icon styles and its footer edge.

Everything else is the same on every site: the scales, the type styles, the color roles, the breakpoints and the components.

The goal is an editor that customizes the brand in a UI, starting from a palette, with a check in the backend that no choice breaks contrast. That UI doesn't exist yet. The palettes are meant to be the same starting places the ecms (Quahog) sites have today.

### Palettes

A palette is a file in `src/css/palettes/` that gives the color primitives their values. It holds nothing else: no roles, no rules for a surface. The shared stylesheet doesn't include any palette; each site loads only its own (see "How it loads" below).

| Palette              | Used by                                                          |
| -------------------- | ---------------------------------------------------------------- |
| `evergreen`          | New sites, until they get their own. Default.                    |
| `governor`           | The Office of the Governor.                                      |
| `governor_inaugural` | The Office of the Governor, once its inaugural brand is adopted. |

**Choosing one.** The `bayberry.settings:palette` setting names the palette. Drupal_Admin changes it at Appearance → Bayberry → Palette; a site recipe sets it with a config action, as `bayberry_governor_site` does. A setting that names no palette falls back to `evergreen`.

**The primitives.** Every palette defines exactly these, as hex values. The steps are lightness: 100 is near white, 950 near black.

| Primitive                      | What it's for                                                                                                                                                 |
| ------------------------------ | ------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `primary-600`, `primary-700`   | The main color: headings on light surfaces, and the primary surface (600 in light mode, 700 in dark). 700 is also the hover color of links on light surfaces. |
| `primary-800`                  | Official Bar background in light mode. Choose a darker shade than the primary header.                                                                         |
| `action-600`                   | Links and buttons on light surfaces. The same as `primary-600`, unless the brand gives them a color of their own.                                             |
| `action-light`, `-light-hover` | Buttons on the primary surface and their hover. The active navigation underline also uses the action color.                                                   |
| `primary-300`                  | Headings, links and buttons on dark surfaces.                                                                                                                 |
| `primary-400`                  | Borders on the primary surface.                                                                                                                               |
| `secondary-500`, `-200`        | The footer's button, and its hover.                                                                                                                           |
| `accent`                       | Card rules, icon discs, the hero underline and the focus halo.                                                                                                |
| `ink-900`                      | Text on light surfaces, and the dark-mode page.                                                                                                               |
| `ink-950`, `ink-800`           | In dark mode, 950 colors the Official Bar and footer, and 800 colors the primary-light surface.                                                               |
| `ink-600`                      | Borders in dark mode and on the inverse surfaces.                                                                                                             |
| `neutral-100` to `-400`        | The primary-light surface (100), borders (200, 300) and strong borders in dark mode (400).                                                                    |
| `neutral-600`                  | Muted text, strong borders and field borders in light mode.                                                                                                   |

White, the status colors (open, closed, error) and the tag color are in `src/css/base/colors.css`. They mean the same thing on every site, so a palette can't change them. Choose a palette's colors so that they work with them: `npm test` checks every pair.

**Adding a palette.**

1. Copy `src/css/palettes/evergreen.css` to `src/css/palettes/<name>.css`. The name is lowercase letters, digits and underscores, starting with a letter.
2. Set every primitive. Keep each step at about the same lightness as in the other palettes; the roles assume it.
3. Run `npm test`. It fails if a primitive is missing or extra, if the file holds anything but six-digit hex primitives, or if any text, control or focus pair falls below WCAG 2.1 AA on any surface in either scheme. A failure names the pair, its ratio and the minimum.
4. Check it in a browser: set the palette at Appearance → Bayberry, then look at the home page in light and dark mode.
5. Set it from the site's recipe with `setBayberryBrand` as shown below.

### Brand

The brand settings, at Appearance → Bayberry → Brand:

| Setting        | Values                                                                                                 | Theme default |
| -------------- | ------------------------------------------------------------------------------------------------------ | ------------- |
| `font_display` | An approved heading font (see below)                                                                   | `system`      |
| `font_body`    | An approved body font                                                                                  | `system`      |
| `heading_case` | `uppercase`, or `none` to show them as written                                                         | `none`        |
| `card_style`   | `accent` gives cards 2px borders and Icon Cards a thick accent edge. `outline` gives them 1px borders. | `accent`      |
| `icon_style`   | `disc` puts content icons on a disc. `plain` draws line icons in the link color.                       | `disc`        |
| `footer_edge`  | `wave`, a line of waves above the footer, or `none`                                                    | `none`        |

A site recipe sets them with the same config action as the palette. `bayberry_governor_site` sets Barlow Semi Condensed, Montserrat and `uppercase`, and the default card, icon and footer settings. The heading case applies to `text-h1`, `text-h2` and the site name; labels, eyebrows and the slogan are uppercase on every site. The script font, used only by the Signature, is Allura on every site.

### Cards, icons and the footer

Card borders and content icons are independent. For example, an agency can select `outline` cards with `disc` icons. Card honors each saved Border choice. **None** stays borderless and **Border with an accent top edge** always has a 4px accent edge. Icon Card uses the site's automatic edge. The icon setting also sizes accordion and phone icons, and the accordion indent follows the icon width.

Each site loads one file from `src/css/card-styles/` and one from `src/css/icon-styles/`. They set sizes once and rebind colors to roles on every surface. To add a choice, add its file and update `BrandResolver`, the schema, the form and `scripts/brand-to-css.mjs`. The tests check that the lists and variables agree, that the shared build supplies the spacing steps and that icon colors use tested contrast pairs.

The footer reserves its own decorative edge in normal flow. The wave sits on a `primary-light` strip and takes its color from the inverse footer. With `none` the strip has zero height. Any component can finish the page above it.

### Approved fonts

`bayberry.fonts.yml` lists the fonts a site's brand can use. Each is served from the theme, so no visitor data goes to a font service.

| Font                  | Roles         | License    | Notes                                       |
| --------------------- | ------------- | ---------- | ------------------------------------------- |
| System                | display, body |            | The visitor's own fonts; downloads nothing. |
| Barlow Semi Condensed | display       | OFL 1.1    | Only the extrabold weight ships.            |
| Montserrat            | display, body | OFL 1.1    |                                             |
| Roboto Slab           | display, body | Apache 2.0 | The ecms (Quahog) theme's heading font.     |
| Work Sans             | display, body | OFL 1.1    | The ecms (Quahog) theme's body font.        |
| Allura                | script        | OFL 1.1    | The Signature.                              |

Every approved font's `@font-face` rules are in the shared stylesheet (`npm run generate` writes them to `src/css/generated/fonts.css`). A browser downloads a face only when text on the page uses it, so the fonts a site doesn't use cost nothing.

**Adding a font.** Put its Latin and Latin Extended `woff2` files and its license in `assets/fonts` ([Fontsource](https://fontsource.org/)'s variable packages have both), add an entry to `bayberry.fonts.yml`, and run `npm test`. A display font needs the extrabold weight (800); a body font needs 400 to 800. The tests check the weights, the files and the licenses.

### How Bayberry resolves a brand

`src/BrandResolver.php` lists the choices the settings form offers. It finds palettes in `src/css/palettes/`, filters `bayberry.fonts.yml` by font role and lists the supported heading cases, card styles, icon styles and footer edges. `BrandResolver::resolve()` takes an array of settings and returns seven keys in the same format as `bayberry.settings` — `palette`, `font_display`, `font_body`, `heading_case`, `card_style`, `icon_style` and `footer_edge`. The logo and design token overrides are handled separately.

Each missing or invalid choice falls back independently to its value in `BrandResolver::DEFAULTS`, which matches the theme's install config. For example, if a site selects Barlow Semi Condensed for both roles, the heading keeps Barlow and the body uses System. The palette and heading case stay in effect. Resolution leaves the saved settings untouched.

### Upgrading installed sites

Run Drupal database updates and rebuild caches before applying a brand recipe. `ecms_brand_update_11401` fills only missing style keys. Older sites get `accent` cards, `disc` icons and no footer edge. Sites that already selected `outline` keep plain icons. Explicit choices and logo settings survive. Include all seven choices in any staged `bayberry.settings` import. A database update only changes active configuration.

### Validating and saving a brand

Use **Appearance → Bayberry** for manual changes. In a site recipe, include `bayberry_theme` first, directly or through another recipe. The theme installs `ecms_brand`, which provides the `setBayberryBrand` action. For example, the Governor recipe uses these choices.

```yaml
config:
  actions:
    bayberry.settings:
      setBayberryBrand:
        palette: governor
        font_display: barlow_semi_condensed
        font_body: montserrat
        heading_case: uppercase
        card_style: accent
        icon_style: disc
        footer_edge: none
```

The action accepts any nonempty subset of these seven keys. It merges the proposed choices with the stored settings and checks the complete brand before saving once. An invalid choice or an unknown key stops the action without changing the brand. A partial update must also correct any invalid choices already present. Keep logo, favicon and other core settings outside this action. A failure does not undo earlier steps in the recipe.

The form, action and import checks use `BrandResolver::validate()`. The allowed choices are the same ones used for rendering. During a configuration import on a site with `ecms_brand` enabled, a change to `bayberry.settings` must supply a complete valid brand. Errors stop the import before any staged configuration is written. The import also rejects deletion of the settings while Bayberry remains installed. An unrelated import leaves existing brand choices alone. An import that also installs Bayberry is not checked, because the theme holds the rules. Check the status report after it.

Direct writes such as `drush cset` and `simpleConfigUpdate` can bypass these checks. A deployment can also remove a previously valid choice. Check **Reports → Status report → Bayberry brand configuration** for unavailable choices and their fallbacks. The settings form warns when it shows fallback values. Review all the selections before saving to repair the stored settings. These checks cover the brand choices only. Design token overrides have their own rules below.

### How it loads

`src/Hook/BrandHooks.php` reads Drupal configuration and uses the resolver for form defaults, the global library and font preloads. It adds the selected palette, the selected card and icon files, and the small files for the fonts, heading case and footer edge from `dist/settings/` to `bayberry/global` after the shared stylesheet. The public page and Canvas component previews both load that library. A page preloads the first face of each selected heading and body font once. System fonts need no download.

### When a brand changes

Drupal's theme settings form saves the seven choices in `bayberry.settings`. The `ecms_brand` module listens for configuration saves and deletions. A change to any of them clears Drupal's in-memory library definitions and invalidates the `library_info` cache tag. That refreshes the list of stylesheets even when the save happens outside the theme form, such as through `drush cset`, a recipe action or a config import. Reload the page or preview to see the change. No manual cache rebuild or Tailwind build is needed to switch between existing choices.

Saving the same choices or changing only the logo leaves library discovery alone. Drupal handles the rendered branding block separately. When adding a setting that changes the files in `bayberry/global`, update `BrandConfigSubscriber` in `docroot/modules/custom/ecms_brand/src/EventSubscriber/` and cover it in `tests/src/Kernel/BrandHooksTest.php`.

## Type

Use the type utilities (`text-h1`, `text-title`, `text-lead`, `text-label`, and so on) for all text. Each one scales with the visitor's font-size and line-height settings. Tailwind's `text-sm`-style sizes are removed, and `npm test` refuses its `leading-` utilities, so a fixed size can't be used by accident.

The styles are defined in `tokens/type-styles.yml`, which puts tokens together: a font role, a weight, a size and a line height, and the text case. `text-h1`, `text-h2` and the site name take the site's heading case, `--heading-case`. The build turns each style into one utility and multiplies its size and line height by the settings, so a style can't forget them. A style that only one component uses lives in that component's folder as `<name>.tailwind.css`, imported by `src/css/bayberry.css`; the site name and the signature are written that way.

Every style takes its values from a short scale:

| Scale          | Steps                                                                   |
| -------------- | ----------------------------------------------------------------------- |
| Size           | 12, 14, 16, 18, 20, 24, 28, 32, 40, 48, 56, 64px. Nothing is under 12px |
| Line height    | 1.1 for display headings, 1.25 for titles and labels, 1.625 for text    |
| Letter spacing | `--tracking-wide` (0.025em) for labels, `--tracking-caps` (0.15em)      |

`text-h1` and `text-h2` are fluid. Each grows from its smallest size at a 20rem viewport to its largest at 60rem. Write the unit (`rem` or `px`) explicitly in recipe overrides. Drupal treats an omitted unit as `px`, so a value of `3` alone means `3px`.

A site can override either size or both. The sizes in between follow the pair in effect, through a variable for the line between them, such as `--text-h1-fluid`. The build writes the default line, and `DesignTokenResolver` writes a new one with the override. The line is not a token, so a site can't set it. Both work it out the same way, and `tests/fixtures/fluid-type.json` holds the cases that the Node and PHP tests share. If the smallest size is larger than the largest, the heading stays at the smallest. Keep the largest within 2.5 times the smallest, so that a visitor who zooms in still gets larger text. `npm test` checks both in a recipe's overrides.

## Spacing, widths and breakpoints

The scales are closed. A class for a value that isn't a step, such as `p-4.5` or `max-w-75`, produces no CSS, and `npm test` fails on it (`tests/build.test.mjs`). The same test asks Tailwind for classes on and off the scales, so an upgrade that reopens one fails too. The steps are in `tokens/scales.yml`. The named spaces a site may tune (`gutter`, `section`, `stack`) and the page widths are in `bayberry.tokens.yml`.

| Scale       | Steps                                                                                         |
| ----------- | --------------------------------------------------------------------------------------------- |
| Spacing     | `0`, `px`, `0.5`, `1`, `1.5`, `2`, `3`, `4`, `5`, `6`, `8`, `10`, `12`, `16`, `20`, `24`      |
| Tap target  | `target` (44px): `min-h-target`, `min-w-target`                                               |
| Widths      | `xs` 16rem, `sm` 20rem, `md` 28rem, `lg` 36rem: `max-w-sm`, `w-xs`                            |
| Page widths | `page-width` 72rem, `page-width-narrow` 52rem, `prose-width` 44rem. These grow with font size |
| Breakpoints | `md` 48rem (768px), `lg` 60rem (960px, where the main navigation goes inline)                 |

- A spacing step is 4px, as in Tailwind, so `p-4` is 16px. The same steps serve padding, margin, gap, width, height, size and inset.
- Pick the nearest step. If a design calls for 22px, use `5` or `6`.
- In hand-written CSS, write `var(--spacing-4)`. A half step uses an underscore there: `var(--spacing-1_5)`. Tailwind's `--spacing()` function is not available, because the scale is closed.
- Bands use `py-section` for their padding and `gap-stack` between the items in a cell. Content uses `px-gutter` from the page edge.
- To add a step, add it to `tokens/scales.yml` and say why in the pull request. A step is shared by every site.

## Writing a component

1. Create `components/<name>/<name>.component.yml` and `<name>.twig`. Add `<name>.js` only if it needs behavior; Drupal attaches it wherever the component renders.
2. Give every prop and slot a `title`, and every required prop an `examples` entry. Canvas rejects the component otherwise.
3. Map each enum prop to classes with a Twig hash, and look the value up:
   ```twig
   {% set width_classes = { default: 'page-width', narrow: 'page-width-narrow' } %}
   <div class="{{ width_classes[width|default('default')] }}">
   ```
   Tailwind finds classes by scanning the Twig as text. Always write a class name whole; never build one from parts, and never put one in the YAML.
4. Put `data-slot="<name>"` on the root. Give any part selected by CSS, JavaScript or tests a local slot name.
5. Variants describe a role (`primary`, `outline`), never a color. Only components that are a band or box of their own set `data-surface`.
6. Read optional props with `|default()`. Canvas leaves an empty optional prop undefined.
7. Never write `hidden md:block` or `invisible md:visible`. Drupal core has its own `.hidden` and `.invisible` rules outside any cascade layer, and they beat every Tailwind utility, so the element stays hidden. Write the opposite: `max-md:hidden`.
8. Brackets are fine for grid templates, such as `lg:grid-cols-[1fr_1.2fr]`, and for state variants, such as `group-data-[state=open]/hours:`, `has-[[aria-expanded=true]]:` and `aria-[current=page]:`. Use variants in the component's Twig for straightforward states. When an element can sit inside another of its kind, name the exact relation, as the Accordion Item's markers do with `[details[open]>summary>&]:hidden`; `group-open` would also match a closed row inside an open one. Brackets are refused where they would step outside the system:
   - a color that isn't a role: `bg-[#fff]`, `bg-[var(--x)]`, `[color:red]`;
   - type: `text-[1.3rem]`, `font-[…]`, `leading-[…]`. These sizes would ignore the visitor's User Settings;
   - a breakpoint: `min-[800px]:`. Use the breakpoints in `tokens/scales.yml`;
   - a length: `max-w-[40ch]`, `border-[3px]`, `mt-[1.375rem]`. Use a step of a scale. A grid template may hold one, as in `md:grid-cols-[10rem_1fr]`.

9. Some classes compile but still step around the system, so `npm test` refuses them too:
   - `leading-*`. Use a type style, whose line height follows the User Settings;
   - a faded color or element: `text-on-action/40`, `opacity-50`. Contrast is tested at full strength. `opacity-0` and `opacity-100` are fine;
   - `max-w-prose`, `max-w-screen-*`, and viewport widths such as `w-screen` and `w-dvw`. Use a width from the scale. Fractions such as `w-1/2` are fine;
   - a border or ring that isn't 0, 1, 2 or 4px;
   - a color role used for something else, such as `bg-heading`;
   - text made for a fill without that fill, or a fill with any other text color. `text-on-action` goes with `bg-action` on the same element. An inverted control pairs `bg-on-surface` with `text-surface`. Each state is checked with the colors it shows, so a new fill on hover usually needs its text too: `hover:bg-action-hover hover:text-on-action-hover`;
   - any text on `bg-status-open` or `bg-status-closed`. They color marks, such as the dot beside the office hours;
   - `text-accent` on anything but an `aria-hidden="true"` tag. It is too light to read on a light surface.

   The rules are in `tests/class-rules.mjs`, and they cover Twig and `@apply`. The compiler and color checks read both single- and double-quoted class attributes. They read the template as text, so check the rendered result when the classes depend on runtime data. If a design needs something they refuse, change the rule in the same pull request and say why.

`components/dynamic-section/` is the worked example.

### Where styles belong

| Location                                | Responsibility                                                                                                                   |
| --------------------------------------- | -------------------------------------------------------------------------------------------------------------------------------- |
| Component Twig                          | Start with Tailwind utilities and native HTML state. Use variants for straightforward interactions and keep class names literal. |
| `components/<name>/<name>.tailwind.css` | Component states and slot markup that benefit from selectors.                                                                    |
| `src/css/drupal/`                       | Markup supplied by Drupal templates, scoped to the template's wrapper.                                                           |
| `src/css/base/`                         | Element defaults and reduced motion in `elements.css`. Shared focus, page layout and opt-in rich text in dedicated files.        |

Import each `<name>.tailwind.css` once in `src/css/bayberry.css` to compile it into the shared build. Drupal attaches a file named `<name>.css` directly as an SDC asset. Use `@apply` where Drupal supplies the controls and link markup.

Keep the default and alternate values for a stateful property in the same layer. A normal utility wins over a rule in `@layer components`, even when the component selector is more specific. For example, Office Hours keeps all three dot backgrounds and the open-state halo in its component stylesheet. Twig supplies the dot's size and shape. Ordinary component selectors use `@layer components`. Define a component-only type utility with `@utility`. The shared focus ring in `base/focus.css` deliberately sits outside the layers so it stays visible over component shadows and rings.

Scope component CSS to its root and match the part it owns as narrowly as the markup allows. Use `data-slot` for structure, native attributes or `aria-*` for exposed state, and `data-*` for state such as open office hours. Parents own the space between children and the surrounding surface. Children own their internal layout, typography and interactive appearance. Use approved scales, type styles that respond to User Settings, and semantic color roles from the active surface throughout.

### Drupal forms

Drupal renders a form's labels, fields, errors and buttons, so `src/css/drupal/form.css` styles them. Nothing is styled until a template opts in: put `drupal-form` on the element around the fields, and arrange the fields with utilities on the same element.

```twig
<div class="drupal-form flex flex-wrap items-end gap-3">{{ form }}</div>
```

Give each form that needs its own arrangement a template in `templates/form/` or `templates/views/`. Don't restyle fields or buttons for one form. A field is never wider than its form, and a long choice, label or button wraps. Check a new form at 320px and 390px with 2× text, with its longest option chosen and with an error.

`templates/misc/status-messages.html.twig` shows Drupal's messages, such as a failed log in. Errors have a bar in the error color. Other messages have the accent color.

Long words break instead of widening the page. `overflow-wrap` on `body` (`elements.css`) does this for all text, so a page title needs no rule of its own.

### Blocks in the page template

The page template places Drupal's own blocks for the site branding and the menus. Their templates hand off to components that are hidden from editors (`noUi`):

| Block           | Template                                                 | Renders with                         |
| --------------- | -------------------------------------------------------- | ------------------------------------ |
| Site branding   | `templates/block/block--system-branding-block.html.twig` | `site-branding`                      |
| Any menu        | `templates/block/block--system-menu-block.html.twig`     | a `<nav>` named by the block's label |
| Main navigation | `templates/navigation/menu--main.html.twig`              | `main-navigation`                    |
| Footer          | `templates/navigation/menu--footer.html.twig`            | a plain list of links                |
| Social media    | `templates/navigation/menu--social.html.twig`            | `social-links`                       |
| Office hours    | `templates/field/field--office-hours.html.twig`          | `office-hours`                       |
| GTranslate      | `templates/block/gtranslate.html.twig`                   | `language-select`                    |

A menu block with "Display title" on shows its label as a heading that names the `<nav>`, as "Related sites" does in the footer. With it off, the label names the `<nav>` through `aria-label`, so name the main menu block "Main".

### User account pages

Canvas does not offer the Page title or Primary tabs blocks, so the page template can't show them. On the log in, password reset and registration pages, `UserFormHooks` wraps the form in `templates/form/form--user-account.html.twig`. With the `ecms_sso` recipe, the log in page holds the Azure AD button form, which is wrapped the same way. That template adds the `page-title` band and the primary tabs. A log in form shown in a block on another page is left as it is. Without a Canvas page variant, core's block layout prints the theme's Page title and Primary tabs blocks, so the form is left as it is there too. `templates/navigation/menu-local-tasks.html.twig` and `menu-local-task.html.twig` mark the tabs with `data-slot="tabs"` and `data-active`. The tabs' styles live in `src/css/drupal/local-tasks.css`. The fields use the [shared form styles](#drupal-forms).

The GTranslate block comes from the `ecms_gtranslate` recipe in Project Browser. Once it is installed, the Official Bar shows the block on every page; there is nothing to place. It shows a globe and "Select Language", as in the ecms theme. Under them is a select of greetings, one for each language in the GTranslate settings. `src/Hook/GtranslateHooks.php` passes those languages to the `language-select` component. `language-select.js` calls GTranslate's own script to translate the page.

### Header and navigation

At the lg breakpoint (60rem, normally 960px), the site name grows from 16px to 18px. The navigation switches to inline links using `text-body` at medium weight (16px at standard settings). Both respond to User Settings.

On narrow screens the branding can wrap. When the Menu or Close button needs a separate row, its auto margin keeps it at the end of the row. Canvas inserts a drop target in the empty Tools slot. The header gives that placeholder a separate row in the editor so it stays available without shifting the menu. Real tools keep their normal place beside the menu.

Below the lg breakpoint (60rem), the Page Header's Menu button expands navigation below the branding and pushes the page down. Mobile links use `text-title`, the 20px bold body type style that responds to User Settings. The page scrolls naturally. A long menu can carry the Close button above the screen.

The toggle is rendered with the native `hidden` attribute. `page-header.js` reveals it after installing handlers. The component stylesheet collapses navigation when the toggle is ready and `aria-expanded="false"`. It also collapses navigation while the page loads, so the open menu doesn't flash and push the page down. The inline script in `html.html.twig` marks that time with `js-loading` on `<html>`, and ends it when the page's scripts have run or failed. If the toggle isn't ready by then, the navigation and mobile contact details are shown. Desktop navigation is always visible. Escape closes an open menu and returns focus to the toggle, unless focus is elsewhere in the page. Changing breakpoints resets the disclosure and moves focus out of content being hidden. Drupal's unload detach removes the instance's listeners and restores the fallback.

The Governor template places a CTA labeled "Contact this office" in `menu_footer`, followed by the phone number and Office Hours. It links to the existing `#need-help` band. The behavior closes navigation before focusing and scrolling to that destination. Ordinary links retain native browser navigation, including modified clicks. The main menu's "How can we help you" link opens the constituent services page. The contact shortcut is available by opening Menu or reaching the contact band further down the page.

Check the public page and Canvas mobile preview at 320px, 390px, 480px, 768px, 840px and 959px. With empty Tools, check the right gutter with Menu open and closed, including at 2× text. Check that the placeholder still accepts content. At 960px, 1024px and wider, check that the Governor name and inline navigation fit together at standard settings. Also test increased line and word spacing, a narrow page-width token, keyboard navigation, failed scripts and Drupal toolbars. Run `npm test` for disclosure behavior, recipe placement and component conventions.

### The Official Bar and User Settings

The Official Bar uses `primary-800` in light mode and `ink-950` in dark mode. Both are darker than the header in their respective schemes. The Governor inaugural palette pairs the bar and header as `#0F1A4A` over `#162565` in light mode and `#0A1236` over `#0F1A4A` in dark mode. The header, hero and page title share the primary surface without a divider. Mobile menu links keep their separators.

Every page starts with the Official Bar, the strip that reads "Official State of Rhode Island website". `PageHooks::preprocessHtml()` adds it to `page_top`, outside the Canvas page template, so editors can't remove it. With GTranslate installed, it also holds the language select. The language select and Settings stay at the end of the row, also when it wraps.

Its Settings button opens the `user-settings` panel: color scheme, font size, line spacing and word spacing. The cookies have the same names, values and ranges as in ecms, so a visitor's settings carry between state sites. On a `.ri.gov` host they are set for all of `.ri.gov`. On any other host, such as the local site, they stay on that host. `templates/layout/html.html.twig` applies them before the first paint. Below md the language select shows only the globe, and Settings only the cog. Without JavaScript the button is hidden.

### Office hours and the "Need help?" band

The "Need help?" band near the bottom of every page is built in the page template from ordinary components: a Dynamic Section, Heading, Text, Phone Link, CTA, and the Office hours content block. Sticky Help Link is the button that jumps to the band on small screens.

The band is shorter than the others, as in the mockup: its Dynamic Section's Spacing is Compact, which gives it 32px of padding, an 8px gap between items and a section heading at the H3 size. `src/css/base/layout.css` has the rule.

Its Gap is Spacious, 48px, so the sentence on the left stays clear of the phone number on the right. A Dynamic Section's Gap is the space between columns side by side: Default 16px, None, Condensed 8px or Spacious 48px. Stacked columns on a phone always keep 16px, so None and Condensed never crowd them.

Cards side by side in a Dynamic Section are always the same height, whatever the Cell vertical alignment. Each cell fills its row, and Card and Icon Card grow to fill their cell. Center moves other content to the middle of its row; Top and Stretch look the same.

The Office hours block type comes from the `ecms_office_hours` recipe, which is also in Project Browser. The Governor's block comes from `bayberry_governor_office_hours`. Its hours field is the [Office Hours](https://www.drupal.org/project/office_hours) module's. Site Admin edits the weekly hours and adds exception days, such as holidays, at Content → Blocks; an exception day without times means closed all day. The block has a fixed UUID, because Canvas names its component after it (`block.block_content.<uuid>`) and the page template refers to that name. Canvas switches off content block components; the block type's `enable_component` setting has `ecms_canvas_components` switch each new one on.

The module's own display is not used. `src/Hook/OfficeHoursHooks.php` turns the field into data for the `office-hours` component, and `office-hours.js` works out in the browser whether the office is open, in the site's time zone. Pages can stay cached all day that way. The module's formatter still runs and adds cache metadata, so its display keeps "Show closed" on all days and shows no status line. With either changed, an exception day gives every page a short cache max-age. `tests/src/Unit/OfficeHoursDisplayTest.php` checks the setting. Without JavaScript the component shows the weekly hours ("Open Monday to Friday, 8am to 5pm"). `tests/office-hours.test.mjs` runs the script against a fixed clock.

### News

`ecms_news`, a catalog recipe in the repository's `recipes/`, sets up one News content type for all three kinds of news: press releases, executive orders and legislative transmittal messages. The kinds share a date, a summary and a body, so one Canvas template, one teaser and one list serve them all.

- **Type and Governor's action are terms** in the News type and Governor's action vocabularies. The terms ship as default content in `recipes/ecms_news/content`, with fixed UUIDs. Site Admin adds and renames terms at Structure → Taxonomy, and a new type shows up in the list's dropdown at once. Only Drupal_Admin deletes terms, because deleting one leaves the items that use it without a type.
- **An item's page** is the Canvas content template `node.news.full`: the Page Title ("News · Executive Order", then the date), the body, News Details (number, Governor's action, signed document, press contact) and an "All news" link. News Details drops any empty row, so each kind shows only its own facts. The document's link text is the media item's name.
- **Paths** come from pathauto: `news/[node:title]`.
- **The News list** is the `news` view's block, "News list", placed in Canvas. The Governor's News page (`/news`) is a Canvas page in `bayberry_governor_content`: a Page Title, then a Dynamic Section holding the block. Another site builds its own News page around the same block. It shows published items, newest date first (then the newest created), 10 to a page, with a Type dropdown above it (`?type=<term ID>`). The dropdown sends with its Filter button, not on change: a select that reloads the page when it changes fails WCAG 3.2.2 for keyboard and screen reader users.

The list hands off to components hidden from editors, as the blocks above do:

| Part           | Template                                                 | Renders with                                       |
| -------------- | -------------------------------------------------------- | -------------------------------------------------- |
| The view       | `templates/views/views-view--news.html.twig`             | `news-list`: filter, items, empty text, pager      |
| Its rows       | `templates/views/views-view-unformatted--news.html.twig` | one `<li>` per item                                |
| Each item      | `templates/content/node--news--teaser.html.twig`         | `news-teaser`                                      |
| The filter     | `templates/views/views-exposed-form--news.html.twig`     | the label, select and button in a row              |
| Any full pager | `templates/navigation/pager.html.twig`                   | numbered links, 44px square, `aria-current` marked |

- The teaser display (Manage display → Teaser) shows no fields on purpose. `NewsHooks::preprocessNode()` reads the fields for `news-teaser` and adds the type term's cache tags, so renaming a type updates every cached teaser.
- The filter's label, select and button use the [shared form styles](#drupal-forms).
- `NewsHooks::formViewsExposedFormAlter()` labels the dropdown's empty choice "All types" in place of Views' "- Any -". It also adds the `taxonomy_term_list:news_type` cache tag, which core's term filter leaves out, so cached News lists drop when a type is added or renamed.

### The Governor's pages

`bayberry_governor_content` holds the site's starting Canvas pages, built to match the prototype with no content entry. Each one is a page in its own right, and editors change it in Canvas like any other.

- **Home** (`/home`, the front page): the Hero, with the Governor's photo and two buttons, then two Dynamic Sections of three Icon Cards each ("How can we help you?", then "Get involved" on the primary-light surface).
- **About** (`/about`): a Page Title, then a two-column Dynamic Section with two photos beside the Governor's letter and her Signature. The letter is the prototype's draft, written for the Governor and her communications team to review.
- **How Can We Help You** (`/how-can-we-help`): three Icon Cards, then a "Call us" Card with the Office hours block and the "Tell us about your problem" form (`#problem`), then "Find state services" (`#find-help`): an Accordion of ten agencies, each listing its links.
- **Invite the Governor** (`/how-can-we-help/invite-the-governor`): the event request form and a "Questions?" Card.
- **News** (`/news`): see "News" above.
- **Get Involved** (`/get-involved`) and its three pages, **Share an idea**, **Be part of the team** and **Join a board or commission** (`/get-involved/share-an-idea`, `/join-the-team`, `/boards-and-commissions`). Each of the three holds its form.
- **Page not found** (`/page-not-found`): the 404 page, with links to Home and How can we help you.

The recipe sets `/home` as the front page and `/page-not-found` as the 404 page by alias, since a page's ID differs from site to site. `PageHooks::preprocessHtml()` drops "Home" from the front page's browser tab, so it reads "Governor Helena Foulkes".

The main menu uses the surface action color to underline the current page or section. Drupal marks routed links with `aria-current="page"`. `MenuHooks::preprocessMenu()` also handles local aliases cached as `base:` URLs. A child page such as `/get-involved/share-an-idea` marks its parent section with `aria-current="true"`.

The photos come from the prototype, which is public.

### The Governor's inaugural brand

Deploying the code makes the brand available. Apply `bayberry_governor_inaugural` separately on the existing Governor site to activate it. Use `bayberry_governor_site` only for the initial build.

1. Coordinate with the template editor, publish or reconcile pending template edits and take a site backup. Applying the recipe deletes any unpublished Canvas draft of the page template. Record the active `bayberry.settings`, heading token entities and the Need help section's surface and accent rule.
2. Run database updates and rebuild caches. Check **Reports → Status report → Bayberry brand configuration**. Repair any invalid choices so Drupal can import the old settings if a recipe fails.
3. Apply the inaugural recipe once, targeting the correct site. These commands use the local DDEV Governor site.

```sh
ddev governor-drush updatedb -y
ddev governor-drush cr
ddev governor-drush recipe themes/custom/bayberry/recipes/bayberry_governor_inaugural
```

The read-only prerequisite `bayberry_governor_brand_check` runs before the five heading token files install. It checks the saved brand and the UUID, component type and `need-help` anchor in `canvas.page_variant.governor`. If that section has changed, review the template with its editor before proceeding. A different existing value for one of the recipe's token entities also needs review. Applying the recipe again resets the choices it manages.

The recipe selects `governor_inaugural`, uppercase Montserrat headings, Montserrat body text, outline cards, plain icons, the wave, seal and favicon. It changes only the surface and accent rule on the shared Need help section. It leaves individual pages alone.

Make these changes in Canvas and publish the edited pages.

| Page                | Component                                                              | Setting                                                       |
| ------------------- | ---------------------------------------------------------------------- | ------------------------------------------------------------- |
| Home                | First Hero CTA                                                         | Style → Button for the gold action. Keep the second outlined. |
| Home                | Get involved section                                                   | Theme → Default                                               |
| How can we help you | Section containing Call us and Tell us about your problem (`#problem`) | Theme → Default                                               |

Verify the single pale Need help band, gold current menu underline, hero action and footer on mobile and desktop. Compare a cached public page, Canvas editor and component picker after a reload. Check the embedded forms separately.

**Rollback.** Restore the recorded brand, logo, favicon and previous token values, removing only token entities introduced by this rollout. Publish or reconcile pending template edits again, because saving the template outside Canvas deletes its draft. Then restore the two previous Need help inputs and undo the page edits in Canvas. Preserve any intervening editorial changes. A palette switch alone leaves the heading overrides and artwork active.

The seal and favicon are in `assets/brand/governor/`. They come from the prototype, which took the paths from the brand style sheet. Replace both files with the designers' final artwork when it arrives. The seal is the version for navy, because the header and footer are navy in light and dark mode.

Each form is a bordered Card holding a heading and the Fillout form block, which points at a Fillout form media item in `content/media`. The Card is the form's frame, as in the prototype. Fillout draws its own gray panel and white card inside its iframe, which our CSS can't reach. The gray panel is a setting in each Fillout form's theme: make its outer background transparent and only the Card and Fillout's white card remain. Fillout forms are light-only, so that white card stays on a dark surface too. The prototype's "Have a problem" form, which posted to a Cloudflare Worker, is the Fillout form "Tell us about your problem" under "Call us".

The Signature component writes a name in the script face (Allura, `text-signature`), with an optional title under it. Screen readers hear "Signed, Helena Foulkes".

### The logo

A site picks its logo in Drupal's theme settings, under "Logo image". Each Site branding block has its own "Site logo" setting, which shows or hides it there. In the Governor's template, the header's logo sits beside the site name and links home. The footer's is decorative.

| Theme setting                              | What Site Branding prints                              |
| ------------------------------------------ | ------------------------------------------------------ |
| "Use the logo supplied by the theme" on    | `logo.svg`, inlined                                    |
| Off, with a custom logo                    | An `<img>` with that URL and empty alt text            |
| Off, with no custom logo, or a hidden logo | No logo. A block with nothing else left prints nothing |

`logo.svg` is the Rhode Island anchor and stars with the HOPE banner. Each fill is a surface role with a fallback, such as `var(--color-accent, #a87a00)`. Inlined, it takes the colors of the band it sits on, in light and dark mode. Loaded as an image file, it falls back to the colors for a white background.

A custom logo is never inlined, because an uploaded SVG can hold scripts. `LogoHooks` tells the two apart by the theme setting, not by the filename. Beside the site name a custom logo is 40px high, and 64px from the lg breakpoint. On its own it is at most 96px high. That is larger than the theme's own logo, because a custom one is often a seal with lettering in it. It keeps its proportions. A wide one is scaled down to at most 80px wide beside the name on a phone, 192px from lg, and the width of its column in the footer.

A custom logo keeps its own colors, so one file has to be readable on both the header (`primary`) and the footer (`inverse`), in light and dark mode. There is no separate upload for dark surfaces.

### Social media links

The footer's Follow column is the "Social media" menu, from the `bayberry_social` recipe. Each link shows its network's mark beside its title. `social-links` picks the mark from the link's host, so a link to `x.com` or `twitter.com` gets X's. Any address not in its map gets a globe. Name each link after its network: the mark is hidden from screen readers, so the title names the link.

The recipe starts the menu with RI.gov's Facebook, X and YouTube accounts. Replace them with the site's own at Structure → Menus → Social media. Only administrators can edit menus for now, the same as the main and footer menus.

The marks are in `assets/social`, outside the icon pack, so editors don't see them in the icon picker. They come from [Simple Icons](https://simpleicons.org/) (CC0), because Lucide removed its brand icons in 1.0. The folder's README says how to add a network. `npm test` checks that every network in the map has a mark, and that every mark takes the link's color.

### Icons

The icons are [Lucide](https://lucide.dev) line icons, served as the `bayberry` pack of Drupal core's Icon API. `bayberry.icons.yml` defines the pack and `assets/icons` holds the files. Render one in Twig with `{{ icon('bayberry', 'phone') }}`, or through the `icon` component.

Each icon has a Bayberry name, such as `capitol`, mapped to a Lucide icon, such as `landmark`, in `scripts/icons.mjs`. To add or swap an icon, change the map and run `npm run icons`. The script copies the files from the `lucide-static` package and removes any icon no longer in the map. `npm test` fails if a file and the map differ. Lucide is ISC licensed, and `assets/icons/LICENSE` carries its notice.

Editors pick icons with [Canvas Icon Picker](https://www.drupal.org/project/canvas_icon_picker). A prop marked `x-canvas-icon: [bayberry]` gets the picker in place of a dropdown, offering the icons in the pack. `bayberry_canvas` installs the module and limits it to the `bayberry` pack. The picker saves `bayberry:phone`, so components take the part after the colon. A bare `phone` works too.

An icon prop with the picker has no `enum`, because Canvas Icon Picker 1.0.3 cannot use one. The pack limits the choice instead.

After adding a component or changing its props, run the check below. It fails if Canvas rejected the component or stored it in a form that later breaks a recipe.

```sh
ddev governor-drush php:script themes/custom/bayberry/scripts/check-canvas-components.php
```

Things Canvas is particular about. These were found on 1.12, and the templates and recipes still work unchanged on 1.14:

- **Don't give a `format: date` prop an example.** Canvas stores it in a form its own config schema rejects, and the next recipe that touches the component fails.
- **A required prop only binds to a required field.** In a content template, Canvas offers a field for a required prop only if the field is required too. This is why the News body field is required.
- **For a file, use Canvas's own prop shapes**, such as `$ref: json-schema-definitions://canvas.module/document` or `.../image`. A plain URL prop will not bind to a media field.
- **A list field binds by its label**, so a component gets "Executive Order", not `executive_order`.
- **A reference binds through the entity it points to.** For a term, pick "Type → Taxonomy term → Name"; for a media item's name, "Document → Media → Name". The News template does both.
- **Changing how a prop is stored strands saved instances.** Each instance keeps the component version it was saved with. If a new version stores the prop in a different field type, such as an `enum` dropdown becoming the icon picker, Canvas cannot move the instance forward, and its settings form fails. The page still renders. Pages exported into recipes are fine, because they take the current version on import. Pages saved on a site need moving by hand.

## Recipes

`recipes/bayberry_governor_site` builds a new site. It lists the others in order. Every new Bayberry site gets `ecms_baseline` and the four `bayberry_*` recipes through `bayberry_site`. They are in the repository's `site-recipes/`.

| Recipe                            | What it sets up                                                                                         |
| --------------------------------- | ------------------------------------------------------------------------------------------------------- |
| `ecms_baseline`                   | The four roles and the shared eCMS profile settings. A site recipe in the repository's `site-recipes/`. |
| `bayberry_theme`                  | Installs Bayberry and makes it the default theme.                                                       |
| `bayberry_media`                  | Image and document media types.                                                                         |
| `bayberry_canvas`                 | Canvas, limited to Bayberry's components, and the icon picker limited to the `bayberry` pack.           |
| `ecms_news`                       | The News content type, the News list and its Canvas template. A catalog recipe in `recipes/`.           |
| `ecms_office_hours`               | The Office hours block type, which Site Admin edits. A catalog recipe in the repository's `recipes/`.   |
| `bayberry_governor_office_hours`  | The Governor's Office hours block, Monday to Friday, 8am to 5pm.                                        |
| `bayberry_social`                 | The Social media menu, starting with RI.gov's accounts.                                                 |
| `bayberry_governor_page_template` | The Canvas page template (header, main content, "Need help?" band, footer), the menu links, the slogan. |
| `bayberry_governor_content`       | The starting pages and their photos, sample news, and the front page and 404 page settings.             |

`bayberry_governor_site` also sets the site's time zone to America/New_York, which the office hours follow.

Apply a recipe with `DRUPAL_DEV_SITE_PATH` set to the site's directory (`ddev governor-drush` sets it). Core's recipe command ignores `--uri`, and without the variable, imported files land in `sites/default/files`.

### Component versions

Canvas gives each component a version: a hash of its props and of how each prop is edited. What refers to that version differs by kind:

- **Pages are content and carry no version.** An exported page picks up the current version when it is imported. Changing a component's props does not break exported pages, as long as the values they hold are still valid.
- **The page template and content templates are config and pin a version.** After changing the props of a component that a template uses, export the template again (below). Otherwise a fresh install fails with "is not a version that exists on component config entity".

A version can also change when the site around the component changes. A document prop is edited with the media library, so its version depends on the document media type existing. `bayberry_canvas` applies `bayberry_media` first for that reason. Keep that order.

### Changing a template or the News content type

Make the change on the local site, then export it into the recipe:

```sh
ddev governor-drush config:export -y      # writes to private/governor/config-sync
```

Copy the changed files into the recipe's `config/` directory and delete the `uuid:` line and any `_core:` block from each. Then run `ddev governor-install` to prove the recipes still apply from scratch.

### Exporting content

```sh
ddev governor-drush content:export canvas_page <id> --with-dependencies \
  --dir=themes/custom/bayberry/recipes/bayberry_governor_content/content
```

`--with-dependencies` brings the media and files a page uses. Check what it writes: an image file exports under a month folder (`public://2026-12/`); change its `uri` to `public://images/`. A media item's name can come out as its file name; give it a readable one. Use `node` in place of `canvas_page` for a news item, `menu_link_content` for a menu link (menu links go in `bayberry_governor_page_template/content`), and `taxonomy_term` for a News type or Governor's action term (terms go in `recipes/ecms_news/content`). On a news item, `--with-dependencies` also copies its terms. Delete those copies: the terms belong to `ecms_news`.

The exporter leaves out a node's created time, so every imported item would get the same second. The sample news items have `created` added by hand, a minute apart, which keeps the list in the mockup's order. Add it again after re-exporting one.

## Design tokens and the core patch

`bayberry.tokens.yml` is the site contract: the tokens a site may override, of the types the core API can serialize today. Fonts and colors are not in it: the palette and the brand settings choose them, so a site can only use an approved font, and the API has no color type yet. `tokens/fonts.yml` declares the three font roles with fallbacks only. `tokens/scales.yml` holds the closed scales every site shares; core does not read it.

A token has one name. Its path is its CSS variable with the dots as hyphens, which is the rule core uses, and the first part of the path is the Tailwind namespace:

| Path                      | Variable                      | Used by                                               |
| ------------------------- | ----------------------------- | ----------------------------------------------------- |
| `font-weight.extrabold`   | `--font-weight-extrabold`     | `font-extrabold`, and the heading and label styles    |
| `spacing.section`         | `--spacing-section`           | `py-section`, and any other spacing utility           |
| `text.h3`, `leading.body` | `--text-h3`, `--leading-body` | the type styles only (`text-h3`, `text-body`)         |
| `page-width`              | `--page-width`                | the `page-width` utility in `src/css/base/layout.css` |

So a site's override reaches the class with nothing in between. Token paths carry no provider name, because a Bayberry site runs no other theme that declares tokens. A key in `bayberry.tokens.yml` has no underscore: core writes `_` as `-`, and Tailwind uses `_` as a decimal point (`--spacing-1_5` is `p-1.5`), so the half steps stay in `tokens/scales.yml`. The build fails on either mistake, and on two tokens that would write the same variable.

The build writes every token's default into the stylesheet, so the theme renders the same with or without the patch. With the patch, a site can override a token through a `design_token` config entity. This example changes the weight used by the H1 and H2 styles.

```yaml
# config: core.design_token.font_weight_extrabold
id: font_weight_extrabold
path: font-weight.extrabold
type: fontWeight
scopes:
  ":root": 900
```

An override applies to the whole site. To change one band, use a component option such as the Dynamic Section's Compact spacing. Keep colors in the palette and choose approved fonts in the brand settings.

### How overrides reach Canvas

`DesignTokenResolver` accepts one entity per path declared in `bayberry.tokens.yml`, with the declared type and exactly one scope (`:root`). Dimensions accept `rem` or `px`. An omitted unit means `px`, as in core. Sizes, widths and line heights must be positive, spacing can be zero and font weights are integers from 1 through 1000. Invalid entries and conflicting definitions of the same path produce a warning in the `bayberry` log. Those paths keep their shared defaults. Valid entries are serialized in declaration order, including recalculated fluid sizes.

`DesignTokenHooks` adds the resulting stylesheet to `bayberry/global`. Published pages, Canvas page previews and the component picker all load that library. A page-head style would miss the picker's iframe. The overrides are unlayered, so they take precedence over the shared defaults in Tailwind's theme layer. A site with no valid overrides has no extra stylesheet.

Adding, changing or deleting a `core.design_token.*` override refreshes the library definition and cached pages. Reload an open Canvas editor to see the change. No manual cache rebuild or Tailwind build is needed. Removing the last override restores the shared defaults.

### Generated assets and recovery

The `ecms_brand` module writes `assets://ecms_brand/tokens-<sha256>.css` on library discovery. The filename changes with the CSS even when aggregation is off. Drupal registers the file by its path relative to the Drupal root so Canvas can also fetch it directly. Use a writable, web-accessible Drupal asset directory specific to the site and shared across that site's web servers. Deploy the configuration and shared build. Leave generated token files out of Git and recipes.

Cron with Bayberry active removes inactive versions after Drupal's aggregate retention interval (`aggregate_gc_threshold`, 45 days by default). The interval starts over whenever library discovery selects a stylesheet or cron finds it in use. This protects cached pages that reference a version briefly restored between cron runs.

If a write fails, the site keeps its built-in styles and logs an `ecms_brand` error. Check the site's asset directory and permissions. Cron with Bayberry active retries failed writes and recreates missing files. Whenever a file is written, pages cached without it are refreshed. For immediate recovery after restoring storage, rebuild Drupal's caches and reload the page.

To check delivery on a disposable site, override `text.h2-min` with `2.25rem`. Reload the published page, the Canvas editor and the Heading preview in the component library. Check `--text-h2-min` on each document root. With standard text settings, a normal H2 at a 640px viewport should grow from 34px to 38px. A compact band keeps its own H2 size. Delete the override and verify the default returns with warm caches.

The patch is `patches/drupal-core-3531854-design-tokens-api-mr17039.patch`. It is the 11.x merge request trimmed for 11.4: tests are left out, and so is the update hook `system_update_11501()`. A site installed after the patch gets the `design_token` entity type automatically. On a site that already existed, `drush updatedb` installs it through `system_post_update_install_design_token_entity_type()`, which the patch adds. The ACSF deploy hook runs `drush updatedb` on every site.

Remove the patch when the distribution moves to core 11.5, which includes the API.

## For CI

- Build job, after the existing gulp steps: Node from this directory's `.nvmrc`, then `npm ci && npm run build` here. `dist/` must be in the deployed artifact; `node_modules/` must not.
- Test job: `npm ci && npm test && npm run format:check` here.
- PHP tests: the `unit` and `kernel` suites in the root `phpunit.xml` include `tests/src/`. `composer test:php` runs every suite in the Test Drupal job, which has a MySQL service for the kernel tests. Locally: `ddev exec 'SIMPLETEST_DB="mysql://root:root@db/kt?module=mysql57" vendor/bin/phpunit --testsuite unit,kernel'`, after creating the `kt` database.
- Composer skips a patch that fails to apply without failing the build. Add a step that fails if `docroot/core/lib/Drupal/Core/Theme/Entity/DesignToken.php` is missing.
