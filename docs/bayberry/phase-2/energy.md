# Office of Energy Resources source inventory

[Phase 2 baseline](README.md) · Public pages inspected December 21, 2026

[Clean Transportation](https://energy.ri.gov/transportation) and [Renewable Energy](https://energy.ri.gov/renewable-energy) both rendered with `qh__t__scarborough` and `page-node-type-landing-page`. The markup shows Layout Builder output, Quahog sections, header image actions and content component blocks. The profile's `block--inline-block--header-image-action.html.twig` and `components/02-organisms/paragraphs/gallery/gallery.twig` match the observed presentation. Exact block IDs, field ownership and reuse across the live site remain unknown without the agency configuration.

Each row below describes an observed element or repeated group. The Bayberry treatments are candidates. During the pilot, record the chosen treatment, any editorial change, reuse on page two and unresolved dependencies against these IDs.

## Shared regions

| ID | Observed on both pages | Proposed owner and Bayberry treatment |
| --- | --- | --- |
| S1 | Skip link, official state bar, language and display controls | Platform. Keep one skip target, Official Bar and User Settings. Verify language capability separately. |
| S2 | Round agency mark linked home, state identifier, office name, social links and search | Drupal_Admin configures branding. Site Admin maintains social destinations. Use Site Branding and Page Header. Reserve realistic search space. The mark and Home lead to the live agency homepage. |
| S3 | Home plus nine menu disclosures. Home and current section breadcrumb | Site Admin maintains the main menu. Use Standard navigation. Review breadcrumb placement and current-section semantics. |
| S4 | Contact link, office name, address, phone, fax and email | Site Admin maintains one agency record. Reference it in Page Footer. Preserve the [contact destination](https://energy.ri.gov/resources/contact-us). |
| S5 | Two related-site columns with five links each, four state links and a legal strip | Use shared footer menus. Preserve the state mark, update date, policy link and back-to-top behavior. Review the two state guide links sharing one destination. |

Both headers link to Facebook, LinkedIn, X, YouTube and RI Jobs. The local link inventory preserves the observed URLs, including legacy HTTP links. Recheck those links before using them in fixtures.

## Navigation

These are the ten items in desktop order. The first is a Home link. The remaining nine open a child list whose first item is Overview. Paths below are relative to [the Energy site](https://energy.ri.gov/). Only the two pilot overviews stay local. Preserve the other destinations as absolute URLs.

| Item | Home or Overview path | Item | Home or Overview path |
| --- | --- | --- | --- |
| 1. Home | `/` | 6. Energy Justice | `/energy-justice` |
| 2. Energy Incentives | `/energy-incentives` | 7. Lead by Example | `/leadbyexample` |
| 3. Energy Efficiency | `/energy-efficiency` | 8. Transportation | `/transportation` |
| 4. Renewable Energy | `/renewable-energy` | 9. Climate Change | `/climate-change` |
| 5. Energy Storage | `/storage` | 10. Resources | `/resources` |

### Pilot branches in menu order

| Transportation | Target | Renewable Energy | Target |
| --- | --- | --- | --- |
| Overview | `/transportation` | Overview | `/renewable-energy` |
| Electric Vehicles | `/transportation/electric-vehicles` | Wind | `/renewable-energy/wind-0` |
| EV Charging | `/transportation/ev-charging` | Solar | `/renewable-energy/solar` |
| Electric Bicycles (E-Bikes) | `/transportation/electric-bicycles-e-bikes` | Hydro | `/renewable-energy/hydro-0` |
| RI NEVI Program | `/rinevi` | Biomass | `/renewable-energy/biomass` |
| Transportation Alternative Fuels | `/transportation/transportation-alternative-fuels` | RI’s Clean Energy Portfolio | `/renewable-energy/ris-clean-energy-portfolio` |
| Policy Guides and Other Resources | `/transportation/policy-guides-and-other-resources` | Energy Resilience | `/renewable-energy/energy-resilience` |

**Confirmed destination conflict.** The Transportation sidebar's first and sixth links both use [node 2286](https://energy.ri.gov/node/2286), which resolves to [Transportation Alternative Fuels](https://energy.ri.gov/transportation/transportation-alternative-fuels). The global Overview leads to [Transportation](https://energy.ri.gov/transportation). Use the local overview for the first link pending editorial confirmation.

The other sidebar aliases `/node/2291`, `/node/2271`, `/node/2276` and `/node/2281` resolved to the vehicles, charging, bicycles and policy destinations above. The [Solar sidebar link](https://energy.ri.gov/renewable-energy/solar-0) resolved to the [main menu destination](https://energy.ri.gov/renewable-energy/solar). Test the long NEVI label and active branch with real menu data. Its destination sits outside the Transportation path prefix.

## Page compositions

Both pages use four successive sections. At narrow widths the first column precedes the second. The later three-column groups stack by column. Keep that reading order visible during review. The source heading sequence skips from H1 to H3 on both pages. Use semantic headings in Bayberry and choose visual styles independently.

### Clean Transportation

| ID | Source and hierarchy | Bayberry candidate and owner |
| --- | --- | --- |
| T1 | Full-width forest road photograph, overlay with H1 and short tagline | Author. Test Hero versus Page Title and Image. Check crop and readability in both modes. |
| T2 | 25/75 split. Seven sidebar links and two paragraphs of explanatory copy | Author places Dynamic Section and Text. Site Admin maintains the section links through the shared menu. |
| T3 | Separate three-column icon links. Vehicles and NEVI, charging and fuels, bicycles and policy | Author. Compare Icon Card with CTA for six links without descriptions. Preserve the menu destinations even where labels differ. |
| T4 | Full-width H3 contact with name, role and email | Author. Heading and Text with an email link. Keep the program contact independent of S4. |

### Renewable Energy

| ID | Source and hierarchy | Bayberry candidate and owner |
| --- | --- | --- |
| R1 | Full-width rooftop solar photograph with H1 only | Author. Reuse T1 without its tagline. Test contrast over a light roof. |
| R2 | 33/67 split. Tinted introduction above seven section links on the left, gallery on the right | Author. Reuse Dynamic Section and section navigation with Text on a light surface. Verify the introduction precedes the gallery on mobile. |
| R3 | Separate three-column topic cards with H3s and links. Solar and resilience, wind and biomass, then hydro | Author. Test Card, Heading and CTA with five items and no empty sixth card. Replace generic link wording with descriptive destinations. |
| R4 | Full-width H3 contact with name, role and email | Author. Reuse the T4 composition with independent content. |

### R2 gallery

The right column has six slides with previous, next and numbered controls. Count each slide once and exclude the slider's cloned end items. Capture the first slide for visual comparison. The linked video is an outbound destination.

| Slide | Material and destination | Editorial check |
| --- | --- | --- |
| 1 | [2023 portfolio infographic](https://energy.ri.gov/renewable-energy/ris-clean-energy-portfolio) | Preserve an uncropped graphic and text equivalent. The total in its alternative text is 1,268 MW. The five listed figures sum to 1,267 MW. Check rounding or source data. |
| 2 | [Affordable solar announcement](https://energy.ri.gov/press-releases/governor-mckee-office-energy-resources-commerce-ri-announce-launch-affordable-solar) | Preserve the image and news link. |
| 3 | [Pascoag battery video](https://youtu.be/dk8feF-D2GU) | Keep a descriptive video link. |
| 4 | [Newport wastewater solar project](https://energy.ri.gov/newsroom/energy-profiles/newport-wastewater-treatment-facility-adds-7-solar-pv-systems-its) | Preserve the profile destination. |
| 5 | [Echo Valley rooftop solar project](https://energy.ri.gov/newsroom/energy-profiles/echo-valley-apartment-complex-installs-rooftop-solar-its-residents-and) | Preserve the profile destination. |
| 6 | [RE+ event](https://connect.re-plus.events/event/re-26/planning/UGxhbm5pbmdfNDcxNTMxNQ==) | Confirm whether the November promotion should remain. |

For spike D, compare the gallery with a readable sequence of Image, Text and CTA components. Ask design and editorial to decide whether the interaction itself is required. Record a gap if the approved treatment needs new engineering. Preserve all six items in the inventory regardless of that choice.
