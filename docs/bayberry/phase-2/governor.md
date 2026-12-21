# Governor regression baseline

[Phase 2 baseline](README.md) · December 21, 2026 · Drupal 11.4.15 · Canvas 1.14.2

The source was the local Governor beta with its inaugural brand active. The database and public and private files were backed up and restored under a different local hostname with an isolated database, files, configuration directory and cache prefix. All observations below come from the restored copy. No production or Acquia database was used.

## Comparison views

Use the [capture settings](README.md#evidence-and-review-procedure) and check the saved state before comparing any update. A clean [Governor installation](../../../docroot/themes/custom/bayberry/README.md#the-local-governor-site) uses the original brand. The [inaugural recipe and manual edits](../../../docroot/themes/custom/bayberry/README.md#the-governors-inaugural-brand) describe a target that differs from this snapshot. Keep those two cases separate.

| View | Captured behavior to preserve |
| --- | --- |
| Header on all four routes | Official Bar, seal, site name, slogan, four top-level links and one skip target. Header backgrounds are `#162565` in light mode and `#0F1A4A` in dark mode. At 390px check both Menu and Close, the contact shortcut and office hours. |
| Home `/` (alias `/home`) | Portrait Hero. The Help CTA is primary and Get Involved is outlined. Both three-card sections use the default surface. The shared help band uses `primary-light` without an accent rule. |
| Help `/how-can-we-help` | Three choices, `#problem` with contact and form cards, then the `#find-help` accordion. **The saved problem section still uses `primary-light`.** The rollout guide calls for `default`. Record this difference before comparing screenshots. |
| News `/news` | Heading, type filter and three linked sample entries. Verify ordering, heading wrapping and destinations. |
| Article `/news/sample-press-release-headline-goes-here` | News type, H1, date, copy, press contact and return link. This route exercises the installed News template. |
| Shared footer | Help band, wave, identity, related sites, social links, signup region and legal link. Treat time-dependent hours and third-party form contents as variable. |

Each of the 16 full-page captures had one `#main-content` and document width equal to viewport width. Two additional mobile views show the expanded menu. Third-party form interiors were blank in the captures. Check embed placement separately from form availability. No forms were submitted.

## Installed Canvas state

The default variant is `governor`. The brand uses `governor_inaugural`, Montserrat for display and body, uppercase headings, outline cards, plain icons, a wave footer, the seal and a custom favicon. At a standard 16px root, the five heading overrides give H1 a 28–56px range, H2 a 24–32px range and H3 a 20px size.

| Storage | Placements | Match active version | Use an available older version |
| --- | ---: | ---: | ---: |
| 10 published Canvas pages | 94 | 81 | 13 |
| [Governor page variant](../../../docroot/themes/custom/bayberry/recipes/bayberry_governor_page_template/config/canvas.page_variant.governor.yml) | 24 | 24 | 0 |
| [Full News template](../../../recipes/ecms_news/config/canvas.content_template.node.news.full.yml) | 5 | 4 | 1 |
| Total | 123 | 109 | 14 |

All 14 older references use Dynamic Section `4bc6e721a99a135d`. Its active version is `e1271cc7284cd461`, which the checked-in News recipe also uses. The installed News template still uses the older version. All referenced versions were present. Compare existing content before and after the change and check clean-install recipe pins separately.

| Component | Active version before spike A |
| --- | --- |
| Dynamic Section | `e1271cc7284cd461` |
| Hero | `b9502a6719035f5c` |
| Text | `2f08b28fec24380b` |
| CTA | `a265f690b5621a6b` |
| Page Header | `af46f750b69bc8df` |
| Page Footer | `d249bcecfbd56fd4` |

The [component checker](../../../docroot/themes/custom/bayberry/scripts/check-canvas-components.php) accepted all 18 current Bayberry components exposed to Canvas. The installed registry also contains a legacy Sticky Help Link entry. Database update status reported no pending updates.

There is one stored revision per Canvas page, two page autosave entries and no template autosave entry. Retain both page autosaves unchanged. **Spike A needs separate test cases for older revisions and a template draft.** Create these on a disposable working copy before testing changes. Keep an untouched restore point. Do not rerun the inaugural recipe over an unpublished template draft.

## Shared data

The existing variant combines structure and Governor content. Its header menu requests depth one. The mobile contact area and shared help band repeat the phone number and refer to the same Office Hours block. Footer text includes contact details, and the signup block references specific media. Use these examples to identify which values should resolve from agency data in spike B. Leave the Governor variant intact during the Energy pilot.

## Repeat the baseline

1. Record the code revision, built assets and active brand. Back up the source database and both file stores to private local storage. Check the archive contents and checksums.
2. Restore into an unused database and separate site directory. Verify the host, site path, database, public and private paths, configuration directory and cache prefix before rebuilding caches. Keep the source site untouched.
3. Check Drupal bootstrap, pending updates, enabled component versions, page and template references, revisions and autosave keys. Compare counts with the tables above. Preserve the full inventory privately.
4. Capture all four logged-out routes in each scheme and viewport. Open the mobile menu on Home in both schemes. Verify the scheme and page title for every capture. Record external embed variability and local changes alongside the evidence.
5. Start each spike A experiment from an independent restore. Compare the same routes and stored references after each change. A default-content reimport drops page version references and cannot substitute for the installed copy.
