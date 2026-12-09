<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_layout\Unit\Schema;

use Drupal\Tests\UnitTestCase;
use Drupal\apex_layout\Service\Layout\LayoutCssGenerator;
use Drupal\apex_style\ApexStyleDefaults;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\Yaml\Yaml;

/**
 * This module reads an `apex_style` setting it is not coupled to.
 *
 * Same shape as `FullwidthSettingKeyDriftTest`. `buildHeaderResponsiveCss()`
 * reads `style__header_layout`, a key `apex_style` owns
 * (`ApexStyleDefaults::SCHEMA_DEFAULTS`), and branches on two of its values,
 * whose spelling lives in that module's schema `Choice` list. `apex_style` is
 * not a declared dependency, so only these literals connect the two.
 *
 * Renaming `default-center` upstream would make `buildHeaderResponsiveCss()`
 * return '' while `apex_style` keeps emitting its `apex-header--layout-*`
 * class: the header stops stacking and nothing goes red. The handoff is
 * documented at `apex_style/src/Hook/ApexStyleHooks.php:246-249`.
 *
 * The constants are private, so the test reads them by reflection; a retyped
 * copy would go green against itself.
 *
 * @group apex_layout
 */
#[CoversClass(LayoutCssGenerator::class)]
#[Group('apex_layout')]
final class HeaderLayoutSettingKeyDriftTest extends UnitTestCase {

  /**
   * The setting key this module reads is one apex_style actually declares.
   */
  public function testTheSettingKeyIsOneTheOwnerDeclares(): void {
    $key = $this->constant('HEADER_LAYOUT_SETTING');

    $this->assertNotEmpty(
      ApexStyleDefaults::SCHEMA_DEFAULTS,
      'apex_style declares settings. An empty owner would make the assertion '
      . 'below pass by comparing against nothing.',
    );
    $this->assertArrayHasKey(
      $key,
      ApexStyleDefaults::SCHEMA_DEFAULTS,
      "LayoutCssGenerator reads '" . $key . "', which apex_style no longer "
      . 'declares. getSetting() then returns NULL, the value falls back to '
      . "'default', and the responsive header CSS is never emitted — with the "
      . 'layout class still on the page.',
    );
  }

  /**
   * Both responsive values still exist in the owner's Choice list.
   */
  public function testTheResponsiveValuesAreStillOfferedByTheOwner(): void {
    $choices = $this->ownerChoices();
    $responsive = $this->constant('RESPONSIVE_HEADER_LAYOUTS');

    $this->assertNotEmpty($responsive, 'This module names responsive layouts.');

    foreach ($responsive as $value) {
      $this->assertContains(
        $value,
        $choices,
        "This module emits stacking CSS for the header layout '" . $value
        . "', but apex_style's schema no longer offers that choice. Nobody can "
        . 'select it, so the CSS is dead — or worse, it was renamed and the '
        . 'people who select the new name get no stacking.',
      );
    }
  }

  /**
   * The legacy alias agrees with the owner's own normalizer.
   */
  public function testTheAliasAgreesWithTheOwnersNormalizer(): void {
    $aliases = $this->constant('HEADER_LAYOUT_ALIASES');
    $choices = $this->ownerChoices();
    $normalizer = $this->ownerNormalizerSource();

    $this->assertNotEmpty($aliases, 'At least one alias is declared.');

    foreach ($aliases as $from => $to) {
      // Scalar gate on the key.
      if (!is_string($from)) {
        continue;
      }
      $this->assertContains(
        $to,
        $choices,
        "The alias maps '" . $from . "' to '" . $to . "', which apex_style "
        . 'does not offer as a choice.',
      );
      $this->assertStringContainsString(
        "'" . $from . "'",
        $normalizer,
        "This module translates '" . $from . "' but apex_style's "
        . 'normalizeHeaderLayout() no longer mentions it, so the two modules '
        . 'disagree about what that stored value means.',
      );
    }
  }

  /**
   * Reads one of the generator's private constants.
   *
   * @param string $name
   *   Constant name.
   *
   * @return mixed
   *   Its value.
   */
  private function constant(string $name): mixed {
    return (new \ReflectionClassConstant(
      LayoutCssGenerator::class,
      $name,
    ))->getValue();
  }

  /**
   * Returns the owner's declared choices for the header layout.
   *
   * @return list<string>
   *   Allowed values.
   */
  private function ownerChoices(): array {
    $path = dirname(__DIR__, 5)
      . '/apex_style/config/schema/apex_style.schema.yml';
    // Fail loudly on a moved file: an empty list would make every
    // assertContains() above pass against nothing.
    $this->assertFileExists($path, "apex_style's schema is at " . $path);

    $decoded = Yaml::parseFile($path);
    $this->assertIsArray($decoded);

    foreach ($decoded as $definition) {
      $mapping = $definition['mapping']['style__header_layout'] ?? NULL;
      if (is_array($mapping)) {
        $choices = $mapping['constraints']['Choice']['choices'] ?? NULL;
        $this->assertIsArray($choices, 'The owner declares a Choice list.');

        return array_map('strval', $choices);
      }
    }

    $this->fail('apex_style no longer declares style__header_layout at all.');
  }

  /**
   * Returns the source of the owner's normalizer.
   *
   * @return string
   *   File contents.
   */
  private function ownerNormalizerSource(): string {
    $path = dirname(__DIR__, 5)
      . '/apex_style/src/ApexStyleDefaults.php';
    $this->assertFileExists($path, "apex_style's layout owner is at " . $path);
    $source = file_get_contents($path);
    $this->assertIsString($source);

    return $source;
  }

}
