<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_schemes\Kernel;

use Drupal\apex\Service\Form\Schema\SchemaBoundResolverInterface;
use Drupal\apex_schemes\Service\Form\RegionColorFormBuilderInterface;
use Drupal\KernelTests\KernelTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Pins every apex_schemes form bound to the config schema that owns it.
 *
 * A form that declares `'#maxlength' => 7` on each hex field while the schema
 * has no matching `Length` constraint makes the form the stricter of the two.
 * Drupal enforces `#maxlength` on submit (`FormValidator.php:339`) but never
 * a schema constraint on write (`Config::save()`, `Config.php:201-219`;
 * `ConfigImporter::validate()`, `:594`). A longer value arriving by
 * `drush cset` or config import is stored, returns as the field's
 * `#default_value`, and every later save of the form fails on a field nobody
 * touched, a permanent lockout from a legal write. apex_schemes has 15 color
 * properties x 32 regions, 5 palette seeds and two labels to cover.
 *
 * The constraint is the declaration and the clamp the enforcement, so the
 * load-bearing test is ::testEveryRenderedColorFieldDerivesItsBound: it builds
 * the real grid and compares each `#maxlength` against the schema, not the
 * number 7. Negative assertions carry controls: a resolver that stopped
 * reading would also return NULL, so ::testAKeyWithNoConstraintReturnsNull
 * asserts a bounded key in the same call.
 */
#[Group('apex_schemes')]
#[RunTestsInSeparateProcesses]
final class SchemaBoundDriftTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   *
   * @var list<string>
   */
  protected static $modules = [
    'system',
    'block',
    'apex',
    'apex_color',
    'apex_theme_settings',
    'apex_schemes',
  ];

  /**
   * Every hex field in a color mapping is bounded at a 7-character hex.
   */
  public function testTheColorMappingsAreBoundedAtSevenCharacters(): void {
    $resolver = $this->resolver();

    foreach (['apex_schemes.region_colors', 'apex_schemes.engine_palette'] as $type) {
      $definition = \Drupal::service('config.typed')->getDefinition($type);
      $keys = array_keys($definition['mapping'] ?? []);

      // Control: an empty mapping would pass the loop below vacuously.
      $this->assertNotEmpty($keys, "{$type} declares no properties.");

      foreach ($keys as $key) {
        $this->assertSame(
          7,
          $resolver->maxLength($type, (string) $key),
          "{$type}.{$key} must declare Length 7 — '#RRGGBB' is 7 characters.",
        );
      }
    }
  }

  /**
   * Both config-entity labels are bounded at the 255 their forms enforce.
   */
  public function testBothConfigEntityLabelsAreBoundedAtTwoFiveFive(): void {
    $resolver = $this->resolver();

    foreach (['apex_schemes.scheme.*', 'apex_schemes.rule.*'] as $type) {
      $this->assertSame(
        255,
        $resolver->maxLength($type, 'label'),
        "{$type}.label must match the 255 its edit form enforces.",
      );
    }
  }

  /**
   * The resolver reports NULL for an unbounded key, not a substituted number.
   *
   * The bounded assertion in the same method is the control.
   */
  public function testAKeyWithNoConstraintReturnsNull(): void {
    $resolver = $this->resolver();

    // `description` is unconstrained free prose, so the answer is NULL and
    // the form imposes no bound of its own.
    $this->assertNull(
      $resolver->maxLength('apex_schemes.scheme.*', 'description'),
      'An unconstrained key must report NULL, never a substituted default.',
    );
    $this->assertNull(
      $resolver->maxLength('apex_schemes.region_colors', 'no_such_property'),
      'An absent key must report NULL.',
    );

    // The control: the same resolver, on the same call, still finds a bound.
    $this->assertSame(
      255,
      $resolver->maxLength('apex_schemes.scheme.*', 'label'),
      'Control: the resolver is still reading the schema.',
    );
  }

  /**
   * Every color field the region grid renders derives its bound.
   *
   * Compares the rendered `#maxlength` against the schema, so a hand-typed
   * number in the builder fails even if it equals 7 today.
   */
  public function testEveryRenderedColorFieldDerivesItsBound(): void {
    $resolver = $this->resolver();
    /** @var \Drupal\apex_schemes\Service\Form\RegionColorFormBuilderInterface $builder */
    $builder = \Drupal::service(RegionColorFormBuilderInterface::class);

    $section = $builder->buildRegionsSection([]);
    $checked = 0;

    foreach ($this->colorElements($section) as $key => $element) {
      $expected = $resolver->maxLength('apex_schemes.region_colors', $key);
      $this->assertNotNull(
        $expected,
        "The grid renders '{$key}', which the schema does not bound.",
      );
      $this->assertSame(
        $expected,
        $element['#maxlength'] ?? NULL,
        "Field '{$key}' renders a bound the schema does not declare.",
      );
      $checked++;
    }

    // Otherwise the test passes on a grid that rendered nothing.
    $this->assertGreaterThanOrEqual(
      15 * 10,
      $checked,
      'Expected the grid to render 15 color fields across many regions.',
    );
  }

  /**
   * An over-long stored value opens truncated instead of locking the form.
   *
   * The enforcement half: nothing validates constraints on write, so the value
   * is already in config by the time the form sees it.
   */
  public function testAnOverlongStoredColorOpensTruncatedRatherThanLocked(): void {
    /** @var \Drupal\apex_schemes\Service\Form\RegionColorFormBuilderInterface $builder */
    $builder = \Drupal::service(RegionColorFormBuilderInterface::class);

    $section = $builder->buildRegionsSection([
      'apex_page' => ['background' => '#aabbccddeeff'],
    ]);

    $found = NULL;
    foreach ($this->colorElements($section) as $key => $element) {
      if ($key === 'background' && ($element['#default_value'] ?? '') !== '') {
        $found = $element;
        break;
      }
    }

    $this->assertNotNull($found, 'Control: the stored value reached the grid.');
    $this->assertSame(
      '#aabbcc',
      $found['#default_value'],
      'A stored value longer than the bound must open truncated to it, or '
      . 'every later save of this form fails on a field nobody touched.',
    );
  }

  /**
   * Yields every color textfield in a built section, keyed by field id.
   *
   * @param array<string|int, mixed> $section
   *   The built region section.
   *
   * @return iterable<string, array<string, mixed>>
   *   Field id => element.
   */
  private function colorElements(array $section): iterable {
    foreach ($section as $key => $value) {
      if (!is_array($value)) {
        continue;
      }
      if (
        is_string($key)
        && ($value['#type'] ?? NULL) === 'textfield'
        && in_array(
          'apex-color-input',
          $value['#attributes']['class'] ?? [],
          TRUE,
        )
      ) {
        yield $key => $value;
        continue;
      }
      yield from $this->colorElements($value);
    }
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
