# Role access testing

Each eCMS role is tested in CI by `scripts/ci/test-bayberry-site.sh`.

| Layer | What it checks | Where |
| --- | --- | --- |
| Permissions | Each recipe grants its permissions | Smoke test assertions |
| Pages | Who gets 200 or 403 on each admin and editing page | `tests/src/ExistingSite/RoleAccessTest.php` |
| Content | Who can create, edit and delete content another user owns | `tests/src/ExistingSite/RoleAccessTest.php` |

`RoleAccessTest` uses Drupal Test Traits. It makes real HTTP requests to the installed site. Each role gets a new user, who signs in with a one-time login link. Its tables list the expected access per role. A route or bundle that the site lacks is skipped. The CI site has no News type, so News checks run only on Governor-style sites.

The smoke test starts PHP's built-in server when `DTT_BASE_URL` is not set. To run the tests on the local site:

```sh
ddev exec "DTT_BASE_URL=http://localhost vendor/bin/phpunit -c phpunit.xml --testsuite existing-site"
```

To change what a role can do, change the recipe and the table row together.

Not covered yet: the Canvas editor. It needs a browser test, such as Playwright.

Generated with the help of an LLM.
