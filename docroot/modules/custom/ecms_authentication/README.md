# ECMS Authentication

The ecms_authentication module will handle customizations to 
authenticating with Active Directory. Specifically, it ties into the
`hook_openid_connect_pre_authorize` method to check the AAD groups to which a
user currently belongs. If that group is the Drupal Admin, the user is
allowed to authenticate. If not, the user's groups are checked against the 
hostname of the current site. If no group matches, the user is not allowed
to authenticate.

## Password expiration for non-SSO accounts

Accounts that do not sign in through Azure AD SSO (no `externalauth` authmap
entry) must change their password every 90 days. The `password_rules` policy
from password_policy enforces this: its cron flags the expired local accounts,
and on their next login those users are redirected to their edit form until
they choose a new password. SSO accounts are never expired. No reminder or
expiration emails are sent.

The eCMS syndication API accounts are exempt too: any account holding the
`ecms_api_publisher` or `ecms_api_recipient` role. They authenticate with OAuth
client credentials, never a password. password_policy has no hook to exclude
accounts, so `PasswordExpirationHooks::userPresave()` clears the expiration
flag its cron sets on them and restarts their 90-day clock.

`ecms_authentication_post_update_expire_local_passwords()` flags every active
non-SSO account once, so all existing local users must change their password
at their next login.
