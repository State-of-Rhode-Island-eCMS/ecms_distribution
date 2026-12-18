# Role access testing

Each eCMS role is tested in CI, in `scripts/ci/test-bayberry-site.sh`.

| Layer | What it checks | Where |
| --- | --- | --- |
| Permissions | Each recipe grants its permissions | Smoke test assertions |
| Routes | Who can reach each admin and editing page | `scripts/ci/role-access.php` |
| Entities | Who can create, edit and delete content another user owns | `scripts/ci/role-access.php` |
| Accounts | A user of each role can be saved | `scripts/ci/role-access.php` |

`role-access.php` uses Drupal's access checks, so CI needs no web server. Its tables list the expected access per role. A route or bundle that the site lacks is skipped. The CI site has no News type, so News checks run only on Governor-style sites.

To run it on a local site:

```sh
ddev exec "ROLE_USER_PREFIX=test_ drush php:script scripts/ci/role-access.php"
```

To change what a role can do, change the recipe and the table row together.

Not covered yet: page rendering and the Canvas editor. Those need a browser test.

Generated with the help of an LLM.
