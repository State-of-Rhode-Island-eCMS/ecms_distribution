# Bayberry Phase 2 baseline

**PR 0 · December 21, 2026 · Distribution `3531836` · Profile checkout `89b08768`**

This is the starting point for four experiments. The [Energy inventory](energy.md) records what visitors see on two public Quahog landing pages. The [Governor baseline](governor.md) records what must survive a Bayberry update. Implementation starts after the experiments and decision review.

The proposed pilot uses one shared Canvas page template, `bayberry_default`. A site setting selects Simple or Standard navigation. Bayberry controls typography. Energy should retain its identity through its name, logo, imagery, palette and approved settings. Both landing pages should use Standard and remain editable without agency-specific code.

## What the baseline changes

- **Test existing versions first.** The restored Governor site has 14 Dynamic Section placements on an older version, including the News article template. A fresh install alone would miss this case.
- **Use the actual navigation.** The ten top-level items include Home and nine expandable sections. The Transportation sidebar sends its first link to Alternative Fuels. Derive the pilot's overview from the main menu and confirm the correction with editorial.
- **Treat the gallery as a decision.** Renewable Energy has a six-slide carousel. Its introductory paragraph sits in the narrow column. The three-column links on both pages occupy a separate section below the sidebar. Test nesting separately from fidelity to the originals.

## Inputs to the four spikes

Run the spikes in order on disposable copies. Allow 4–7 developer days in total. Keep the original backups, screenshots, content exports and draft data in private local storage. Use sample content for prototypes so an author can build Renewable Energy independently later.

| Spike | Starting evidence | Decision and proof |
| --- | --- | --- |
| A · Canvas upgrades, 1–2 days | [Installed versions, revisions and drafts](governor.md#installed-canvas-state) | Isolate a ratio addition, optional Hero prop, changed example and template edit. Compare clean installs with upgrades. Document version changes, conflict detection, recovery and checks suitable for CI. |
| B · Agency data, 1–2 days | [Shared regions](energy.md#shared-regions) and [Governor dependencies](governor.md#shared-data) | Edit one agency contact in two placements. Preserve separate program contacts. Reinstall with different entity IDs and the same template. Record ownership, access, cache behavior and missing-data handling. |
| C · Navigation, 1–2 days | [Menu tree and destinations](energy.md#navigation) | Switch Simple → Standard → Simple on one template. Verify both pilot branches in preview and cached output. Compare menu data, page bodies, typography and template configuration before and after. |
| D · Design, 1 day | [Energy compositions](energy.md#page-compositions) and [Governor comparison views](governor.md#comparison-views) | Compare both modes and widths, the two introductions, sidebar ratios, gallery treatment and navigation surfaces. Try a small second palette sample. Identify reusable gaps and intentional differences. |

## Decisions for review

These recommendations await review. No stakeholder approval is implied.

| Reviewer | Proposed decision |
| --- | --- |
| Design | Preserve the agency mark and name, separate header and navigation treatments, recognizable imagery and visitor settings. Use [Bayberry type styles](../../../docroot/themes/custom/bayberry/tokens/type-styles.yml) for both navigation options. Review title contrast and the gallery alternative. |
| Editorial | Confirm the overview correction, descriptive link text, infographic data and currency of the event promotion. Decide whether visitors need carousel interaction or access to the six stories in a simpler layout. |
| Editorial and backend | Content Author maintains pages and program contacts. Site Admin maintains shared agency data and menu links. Drupal_Admin manages the template, brand and navigation setting. Confirm who publishes, who assigns aliases and which permissions need to change. |
| Backend | Confirm how to update installed templates without replacing local edits or drafts. Verify scoped access to shared data and menus across sites. |

The [Canvas recipe](../../../site-recipes/bayberry_canvas/recipe.yml) grants publishing to both Content Author and Content Publisher and template administration to Site Admin. The [access tests](../../../tests/src/ExistingSite/RoleAccessTest.php) expect Site Admin to lack menu administration. Test the proposed division of responsibilities with separate accounts in Canvas before changing shared permissions.

## Evidence and review procedure

The December 21 capture used logged-out sessions, 1440 × 900 and 390 × 844 CSS pixels, device pixel ratio 1, light and dark schemes, and default font size, line spacing and word spacing (1, 1, 0). The evidence set contains eight full-page Energy images, sixteen full-page Governor images and two open mobile menu views. Capture metadata includes the URL, time, viewport, scheme and text settings. Store these files outside Git.

For each spike, record the question, starting commit, test case, observed result, evidence location, decision, limitations and affected PRs. Review the four records together. Resolve any blocker to safe updates, reusable agency data, single-template navigation or accessible design before PR 1. Assign an owner and target PR to each remaining issue.
