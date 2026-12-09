<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_breadcrumb\Kernel;

use Drupal\KernelTests\KernelTestBase;
use Drupal\apex_breadcrumb\ApexBreadcrumbDefaults;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Every mapped parameter name is the one core's canonical route actually uses.
 *
 * `ENTITY_ROUTES` maps a route to the parameter name `addEntityCacheTags()`
 * passes to `getParameter()`. The roster drift test only asserts a non-empty
 * string, which a wrong name satisfies: `getParameter()` then returns NULL and
 * the breadcrumb ships without the entity's cache tag, silently.
 *
 * The name is therefore checked against core's canonical link template
 * (`/node/{node}`, `/user/{user}`, `/taxonomy/term/{taxonomy_term}`), read
 * live from the entity type definition so a core rename fails here.
 *
 * Contrib entity types (`webform`) are skipped when not installed, and the
 * floor assertion refuses to pass by checking nothing.
 */
#[Group('apex_breadcrumb')]
#[RunTestsInSeparateProcesses]
final class EntityRouteParameterNamesMatchCoreTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   *
   * @var list<string>
   */
  protected static $modules = [
    'system',
    'user',
    'node',
    'taxonomy',
    'field',
    'text',
    'apex',
    'apex_theme_settings',
    'apex_breadcrumb',
  ];

  /**
   * Each route's parameter name equals core's canonical link-template slug.
   */
  public function testEachParameterNameMatchesCoresLinkTemplate(): void {
    $manager = $this->container->get('entity_type.manager');
    $checked = 0;

    foreach (ApexBreadcrumbDefaults::ENTITY_ROUTES as $route => $parameter) {
      // Recursive domain guard: prove the key is a string before using it.
      if (!is_string($route)) {
        continue;
      }
      $entityTypeId = $this->entityTypeIdForRoute($route);

      if (!$manager->hasDefinition($entityTypeId)) {
        // Contrib, not installed here. Not verifiable, so not claimed.
        continue;
      }

      $template = $manager->getDefinition($entityTypeId)
        ->getLinkTemplate('canonical');

      $this->assertIsString(
        $template,
        $entityTypeId . ' has no canonical link template, so the route named '
        . 'in ENTITY_ROUTES cannot exist.',
      );
      $this->assertSame(
        1,
        preg_match('/\{([^}]+)\}$/', $template, $slug),
        'Could not read a parameter out of ' . $template . '. If this fires, '
        . 'the pattern is wrong and every comparison below is vacuous.',
      );

      $this->assertSame(
        $slug[1],
        $parameter,
        "ENTITY_ROUTES maps '" . $route . "' to the parameter '" . $parameter
        . "', but core's canonical route for " . $entityTypeId . ' is '
        . $template . ", so getParameter('" . $parameter . "') returns NULL. "
        . 'addEntityCacheTags() then adds nothing and the breadcrumb ships '
        . "without " . $entityTypeId . "'s cache tag — the title goes stale "
        . 'on edit and nothing anywhere reports it.',
      );
      $checked++;
    }

    $this->assertGreaterThanOrEqual(
      3,
      $checked,
      'Fewer than the three core entity types were verified. An empty or '
      . 'near-empty loop is exactly what a wrong route-to-entity-type '
      . 'derivation produces, and it looks identical to a pass.',
    );
  }

  /**
   * Derives the entity type id from an `entity.*.canonical` route name.
   *
   * @param string $route
   *   The route name.
   *
   * @return string
   *   The entity type id.
   */
  private function entityTypeIdForRoute(string $route): string {
    $parts = explode('.', $route);
    $this->assertCount(
      3,
      $parts,
      "'" . $route . "' is not shaped like entity.TYPE.canonical, so this "
      . 'test cannot say which entity type it belongs to.',
    );

    return $parts[1];
  }

}
