<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_overlay_search\Kernel;

use Drupal\apex\Service\Form\Schema\SchemaBoundResolverInterface;
use Drupal\KernelTests\KernelTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Pins this module's form bounds to the schema that owns them.
 *
 * Drupal enforces `#min` server-side on submit (`Number.php:76-88`) but never
 * enforces a schema constraint on write (`Config::save()`,
 * `Config.php:201-219`, casts and returns). A form floor above the schema
 * floor (`overlay_search__z_index`: schema `Range: min 1`) lets a `drush cset`
 * or import store a value that then fails every later save of the form. The
 * form therefore derives its bounds from the schema, which only widens what a
 * builder may enter. `overlay_search__custom_triggers` is the `Length` case.
 */
#[Group('apex_overlay_search')]
#[RunTestsInSeparateProcesses]
final class SchemaBoundDriftTest extends KernelTestBase {

  /**
   * The schema type that owns this module's theme settings.
   */
  private const TYPE = 'apex_apex_overlay_search.theme_settings';

  /**
   * {@inheritdoc}
   *
   * @var list<string>
   */
  protected static $modules = [
    'system',
    'block',
    'apex',
    'apex_theme_settings',
    'apex_overlay_search',
  ];

  /**
   * Every numeric bound the form shows comes from the schema.
   */
  public function testTheNumericBoundsAreTheSchemaS(): void {
    $resolver = $this->resolver();

    $expected = [
      'overlay_search__z_index' => ['min' => 1, 'max' => 99999],
      'overlay_search__animation_duration' => ['min' => 0, 'max' => 2000],
      'overlay_search__background_opacity' => ['min' => 0, 'max' => 100],
    ];

    foreach ($expected as $key => $range) {
      // @phpstan-ignore function.alreadyNarrowedType
      if (!is_string($key)) {
        continue;
      }
      $this->assertSame(
        $range,
        $resolver->range(self::TYPE, $key),
        "{$key} must report exactly the schema's Range.",
      );
    }
  }

  /**
   * The z-index floor is 1, not the 100 the form used to type.
   *
   * A form floor above the schema floor locks a builder out of a value the
   * schema let them store.
   */
  public function testTheZIndexFloorIsNoStricterThanStorage(): void {
    $range = $this->resolver()->range(self::TYPE, 'overlay_search__z_index');

    $this->assertNotNull($range['min'], 'The schema declares a floor.');
    $this->assertLessThanOrEqual(
      $range['min'],
      1,
      'A form floor above the schema floor locks a legal stored value out.',
    );
    $this->assertSame(1, $range['min']);
  }

  /**
   * The custom-trigger selector list is bounded at the 512 its form enforced.
   */
  public function testTheTriggerSelectorListIsBounded(): void {
    $this->assertSame(
      512,
      $this->resolver()->maxLength(self::TYPE, 'overlay_search__custom_triggers'),
      'The form typed 512; the schema must declare it.',
    );
  }

  /**
   * An unbounded key reports NULL, with a bounded one as the control.
   *
   * Without the control a resolver returning NULL for everything would pass.
   */
  public function testAnUnboundedKeyReportsNull(): void {
    $resolver = $this->resolver();

    // The SVG field is unbounded: it is sanitized, and truncated markup would
    // be invalid SVG.
    $this->assertNull(
      $resolver->maxLength(self::TYPE, 'overlay_search__trigger_svg'),
      'A deliberately unbounded key must report NULL, not a substitute.',
    );
    $this->assertSame(
      ['min' => NULL, 'max' => NULL],
      $resolver->range(self::TYPE, 'overlay_search__close_on_escape'),
      'A boolean has no numeric range.',
    );

    // Control: the same resolver, in the same test, still finds real bounds.
    $this->assertSame(
      512,
      $resolver->maxLength(self::TYPE, 'overlay_search__custom_triggers'),
      'Control: the resolver is still reading the schema.',
    );
  }

  /**
   * The resolver under test.
   *
   * @return \Drupal\apex\Service\Form\Schema\SchemaBoundResolverInterface
   *   The schema bound resolver.
   */
  private function resolver(): SchemaBoundResolverInterface {
    /** @var \Drupal\apex\Service\Form\Schema\SchemaBoundResolverInterface $resolver */
    $resolver = \Drupal::service('apex.form.schema_bound_resolver');
    return $resolver;
  }

}
