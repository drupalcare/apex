<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_share\Kernel;

use Drupal\apex\Service\Form\Schema\SchemaBoundResolverInterface;
use Drupal\KernelTests\KernelTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Pins this module's form bounds to the config schema that owns them.
 *
 * THE DEFECT THIS EXISTS FOR. A settings form declares `#maxlength` / `#min` /
 * `#max`; the schema declares no matching constraint. Drupal enforces the form
 * bound server-side on submit (`FormValidator.php:339`, `Number.php:76-88`) but
 * NEVER enforces a schema constraint on write — `Config::save()`
 * (`Config.php:201-219`) casts and returns, and `ConfigImporter::validate()`
 * (`:594`) never reaches typed config. So a value that is legal per schema
 * arrives by `drush cset` or config import, comes back as that field's
 * `#default_value`, and **every later save of the form fails on a field the
 * administrator never touched.**
 *
 * All four keys here were unconstrained in schema while the form typed a bound:
 * share__heading at 100, share__custom_color at 7, and the two float numerics
 * at 1-20 and 320-1400. None had a Regex standing in for the bound either,
 * which is what separates them from apex_preloader's color keys — those carry a
 * '/^#[0-9a-fA-F]{6}$/' pattern that is strictly tighter than a Length 7, so
 * they were a false positive from the audit tool and were left alone.
 *
 * The constraint is the DECLARATION and the clamp is the ENFORCEMENT; this
 * test is what keeps the two equal.
 */
#[Group('apex_share')]
#[RunTestsInSeparateProcesses]
final class SchemaBoundDriftTest extends KernelTestBase {

  /**
   * The schema type that owns this module's settings.
   */
  private const TYPE = 'apex_apex_share.theme_settings';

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
    'apex_social',
    'apex_share',
  ];

  /**
   * Every bound the form shows is the one the schema declares.
   */
  public function testTheFormBoundsAreTheSchemaS(): void {
    $resolver = $this->resolver();

    $lengths = [
      'share__heading' => 100,
      'share__custom_color' => 7,
    ];
    $ranges = [
      'share__float_visible_count' => ['min' => 1, 'max' => 20],
      'share__float_breakpoint_value' => ['min' => 320, 'max' => 1400],
    ];

    $this->assertNotEmpty(
      $lengths + $ranges,
      'A bound roster that is empty would pass this test having checked nothing.',
    );

    foreach ($lengths as $key => $max) {
      // @phpstan-ignore function.alreadyNarrowedType
      if (!is_string($key)) {
        continue;
      }
      $this->assertSame(
        $max,
        $resolver->maxLength(self::TYPE, $key),
        "{$key} must declare the Length its form enforces.",
      );
    }

    foreach ($ranges as $key => $range) {
      // @phpstan-ignore function.alreadyNarrowedType
      if (!is_string($key)) {
        continue;
      }
      $this->assertSame(
        $range,
        $resolver->range(self::TYPE, $key),
        "{$key} must declare the Range its form enforces.",
      );
    }
  }

  /**
   * A deliberately unbounded key reports NULL, with a bounded one as control.
   *
   * Without the control this passes on a resolver that has stopped reading the
   * schema and returns NULL for everything — the empty-result failure mode
   * that looks exactly like success.
   */
  public function testAnUnboundedKeyReportsNull(): void {
    $resolver = $this->resolver();

    $this->assertNull(
      $resolver->maxLength(self::TYPE, 'share__position'),
      'An unconstrained key must report NULL, never a substituted default.',
    );

    // Control: the same resolver, same call, still finds a real bound.
    $this->assertSame(
      100,
      $resolver->maxLength(self::TYPE, 'share__heading'),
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
