# Security policy

APEX follows the Drupal Security Team's process for handling security issues.

## Reporting a vulnerability

**Do not** report security issues in the public issue queue. Instead, report
them privately through the Drupal Security Team:

- <https://www.drupal.org/security-team/report-issue>

Please include the module version, Drupal core version, and clear reproduction
steps. Reports for stable releases covered by the Security Advisory policy are
triaged by the Security Team; see:

- <https://www.drupal.org/security-team>
- <https://www.drupal.org/drupal-security-team/security-advisory-process-and-permissions-policy>

## Supported versions

Security coverage applies to the latest stable release once the project opts
into Security Advisory coverage on drupal.org. Development and alpha/beta
releases are not covered by security advisories.

## Permissions that are equivalent to site takeover

Two APEX permissions are marked `restrict access: true`, which is Drupal's own
way of saying a role holding them is trusted with the site. They are named here
so that granting them is a deliberate act:

- **`administer apex code injection`** (`apex_injector`): *"Add custom CSS and
  JavaScript that runs on every page of the site."*
- **`administer apex ai`** (`apex_ai_gateway`): *"Configure AI providers, models and
  API keys."*

Grant them only to roles you would trust with full administrative access.
