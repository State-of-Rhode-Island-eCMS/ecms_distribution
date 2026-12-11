<?php

declare(strict_types=1);

namespace Drupal\ecms_authentication\Hook;

use Drupal\Core\Hook\Attribute\Hook;
use Drupal\ecms_authentication\EcmsUserAuthentication;
use Drupal\user\UserInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * OpenID Connect hooks for the eCMS Azure AD login.
 */
class EcmsAuthenticationHooks {

  /**
   * Constructs an EcmsAuthenticationHooks object.
   *
   * @param \Drupal\ecms_authentication\EcmsUserAuthentication $userAuthentication
   *   The eCMS user authentication service.
   */
  public function __construct(
    #[Autowire(service: 'ecms_user_authentication')]
    protected EcmsUserAuthentication $userAuthentication,
  ) {}

  /**
   * Implements hook_openid_connect_pre_authorize().
   *
   * Allows the login only when the user's AAD groups grant access to the site.
   */
  #[Hook('openid_connect_pre_authorize')]
  public function openidConnectPreAuthorize($account, array $context): bool {
    $userGroups = [];

    // Get the user groups from the OIDC user information.
    if ($context['plugin_id'] === 'windows_aad' && !empty($context['userinfo']['aad_groups'])) {
      $userGroups = array_column($context['userinfo']['aad_groups'], 'displayName');
    }

    return $this->userAuthentication->checkGroupAccess($userGroups);
  }

  /**
   * Implements hook_openid_connect_userinfo_save().
   *
   * Removes the drupal_admin role when the user is not in the AAD admin group.
   */
  #[Hook('openid_connect_userinfo_save')]
  public function openidConnectUserinfoSave(UserInterface $account, array $context): void {
    if ($context['plugin_id'] !== 'windows_aad' || empty($context['userinfo']['aad_groups'])) {
      return;
    }

    // Get the active directory groups from the claim.
    $userAadGroups = array_column($context['userinfo']['aad_groups'], 'displayName');

    $this->userAuthentication->removeAdminGroup($userAadGroups, $account);
  }

}
