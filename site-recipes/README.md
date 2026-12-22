# Site recipes

Recipes in this directory set up a new site. The Site Factory
post-site-install hook applies `bayberry_site`, which applies the others:
`ecms_baseline`, `ecms_acquia` and the default Bayberry recipes (`bayberry_theme`,
`bayberry_media`, `bayberry_canvas` and `bayberry_social`).

They are not Composer packages, and Project Browser does not list them.
Catalog recipes that site admins apply go in `/recipes`.

Generated with the help of an LLM.
