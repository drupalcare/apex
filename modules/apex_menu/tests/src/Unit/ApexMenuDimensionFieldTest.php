<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_menu\Unit;

use Drupal\Tests\apex\Traits\SourceTreeWalkerTrait;
use Drupal\apex\Service\Form\Color\ColorFieldBuilder;
use Drupal\apex\Service\Form\Schema\SchemaBoundResolverInterface;
use Drupal\apex\Service\Form\Dimension\DimensionFieldBuilder;
use Drupal\apex\Service\Form\Dimension\DimensionFieldRange;
use Drupal\apex\Service\Security\CssColorSanitizer;
use Drupal\apex\Service\Security\CssDimensionSanitizer;
use Drupal\apex\Service\Security\SvgSanitizerInterface;
use Drupal\apex_menu\ApexMenuDefaults;
use Drupal\apex_menu\Plugin\Block\ApexMenuBlock;
use Drupal\apex_menu\Service\Menu\MenuTypeManagerInterface;
use Drupal\Component\Serialization\Yaml;
use Drupal\Core\DependencyInjection\ContainerBuilder;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Menu\MenuActiveTrailInterface;
use Drupal\Core\Menu\MenuLinkTreeInterface;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Psr\Log\NullLogger;

/**
 * Tests the block form's px/rem dimension fields and their one owner.
 *
 * The three style dimensions are rendered by the shared
 * apex.form.dimension_field_builder and driven by the one generic admin
 * behavior, which reads its bounds from the "data-apex-dim-*" attributes. That
 * only works while every layer reads the same numbers, so these tests pin the
 * chain: ApexMenuDefaults owns the px bounds, the rem bounds derive from them,
 * the emitted attributes carry them, the emitted input keys are the real config
 * keys, and the config schema Range agrees with the owner.
 *
 * @group apex_menu
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_menu')]
final class ApexMenuDimensionFieldTest extends UnitTestCase {

  use SourceTreeWalkerTrait;

  /**
   * The three dimension containers, keyed by their form element key.
   *
   * @var array<string, array<string, mixed>>
   */
  private array $fields;

  /**
   * The block under test.
   */
  private ApexMenuBlock $block;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $translation = $this->getStringTranslationStub();
    $container = new ContainerBuilder();
    $container->set('string_translation', $translation);
    \Drupal::setContainer($container);

    $sanitizer = new CssDimensionSanitizer(new NullLogger());
    $typeManager = $this->createMock(MenuTypeManagerInterface::class);

    // The real color builder over a pass-through resolver: a mocked
    // applyStringBound() would return [] and erase the color fields.
    $bounds = $this->createMock(SchemaBoundResolverInterface::class);
    $bounds->method('applyStringBound')->willReturnArgument(0);
    $this->block = new ApexMenuBlock(
      [],
      'apex_menu_block:main',
      ['provider' => 'apex_menu', 'admin_label' => ''],
      $this->createMock(MenuLinkTreeInterface::class),
      $this->createMock(MenuActiveTrailInterface::class),
      $typeManager,
      $this->createMock(SvgSanitizerInterface::class),
      new CssColorSanitizer(),
      $sanitizer,
      new DimensionFieldBuilder($translation, $sanitizer),
      new ColorFieldBuilder($bounds),
    );

    $form = $this->block
      ->blockForm([], $this->createMock(FormStateInterface::class));
    $this->fields = $form['menu_style']['dimensions']['dimensions_row'];
  }

  /**
   * Every dimension field is a shared-builder container.
   */
  public function testFieldsUseTheSharedContainerContract(): void {
    foreach ($this->dimensionFields() as $key => $field) {
      $classes = $field['#attributes']['class'];

      self::assertContains('apex-admin-dim', $classes, $key);
      self::assertContains('apex-admin-dim--unit-px', $classes, $key);
      self::assertSame(
        ['apex-admin-dim__inputs'],
        $field['inputs']['#attributes']['class'],
        $key,
      );
    }
  }

  /**
   * The emitted input keys are the block's own config keys.
   *
   * The menu block stores the value under the bare key, not the builder's
   * "{name}_value" convention, which is why it composes buildGroup() directly.
   * A drift here would silently stop the field from saving.
   */
  public function testEmittedKeysAreTheConfigKeys(): void {
    $defaults = $this->block->defaultConfiguration();

    foreach ($this->dimensionFields() as $name => $field) {
      self::assertArrayHasKey($name, $field['inputs'], $name);
      self::assertSame('number', $field['inputs'][$name]['#type'], $name);
      self::assertArrayHasKey($name . '_unit', $field['inputs'], $name);
      self::assertSame(
        'select',
        $field['inputs'][$name . '_unit']['#type'],
        $name,
      );
      // A field the block has no config key for could never save.
      self::assertArrayHasKey($name, $defaults, $name);
      self::assertArrayHasKey($name . '_unit', $defaults, $name);
    }
  }

  /**
   * The range attributes come from the owner, with rem derived from px.
   */
  public function testRangeAttributesComeFromTheOwner(): void {
    foreach ($this->dimensionFields() as $name => $field) {
      $bounds = ApexMenuDefaults::PX_RANGES[ApexMenuDefaults::FIELD_CATEGORIES[$name]];
      $attributes = $field['#attributes'];

      self::assertSame($bounds['min'], $attributes['data-apex-dim-min-px'], $name);
      self::assertSame($bounds['max'], $attributes['data-apex-dim-max-px'], $name);
      // The rem pair is derived, never hand-typed: 100px is exactly 6.25rem.
      self::assertSame(
        (float) $bounds['min'] / 16,
        $attributes['data-apex-dim-min-rem'],
        $name,
      );
      self::assertSame(
        (float) $bounds['max'] / 16,
        $attributes['data-apex-dim-max-rem'],
        $name,
      );
      self::assertSame(16, $attributes['data-apex-dim-root'], $name);
      // One arrow press moves one px, or a round tenth of a rem. The rem step
      // is deliberately NOT one px worth (0.0625): that was the previous
      // contract, retired 2026-08-16 because nobody reasons about type in
      // sixteenths. Asserted against the owning constant, never a literal, so
      // the two sides cannot drift apart again.
      self::assertSame(1, $attributes['data-apex-dim-step-px'], $name);
      self::assertSame(
        DimensionFieldRange::DEFAULT_STEP_REM,
        $attributes['data-apex-dim-step-rem'],
        $name,
      );
    }
  }

  /**
   * The default value is inside the bounds the field renders.
   *
   * The builder clamps every emitted value to the active unit's range, so a
   * default outside it would be silently rewritten on first page load.
   */
  public function testDefaultValueIsWithinBounds(): void {
    foreach ($this->dimensionFields() as $name => $field) {
      self::assertSame(
        ApexMenuDefaults::STYLE_DIMENSION_VALUE,
        $field['inputs'][$name]['#default_value'],
        $name,
      );
      self::assertSame(
        ApexMenuDefaults::STYLE_DIMENSION_UNIT,
        $field['inputs'][$name . '_unit']['#default_value'],
        $name,
      );
    }
  }

  /**
   * The config schema bounds agree with the owner.
   *
   * Config that arrives by import never passes through the form, so the schema
   * is the only gate on it — if its Range disagreed with ApexMenuDefaults the
   * two sides would disagree about what is storable.
   */
  public function testSchemaRangeMatchesTheOwner(): void {
    $mapping = $this->schemaMapping();

    foreach (ApexMenuDefaults::FIELD_CATEGORIES as $name => $category) {
      $bounds = ApexMenuDefaults::PX_RANGES[$category];
      $range = $mapping[$name]['constraints']['Range'] ?? NULL;

      self::assertSame('float', $mapping[$name]['type'] ?? NULL, $name);
      self::assertSame($bounds['min'], $range['min'] ?? NULL, $name);
      self::assertSame($bounds['max'], $range['max'] ?? NULL, $name);
      self::assertSame(
        ['px', 'rem'],
        $mapping[$name . '_unit']['constraints']['Choice']['choices'] ?? NULL,
        $name,
      );
    }
  }

  /**
   * Returns the dimension containers keyed by config key.
   *
   * Read from ApexMenuBlock::DIMENSION_FIELDS rather than re-listed here, so
   * the test cannot silently cover a different set than the code does.
   *
   * @return array<string, array<string, mixed>>
   *   The dimension field render arrays.
   */
  private function dimensionFields(): array {
    $fields = [];
    foreach ($this->declaredFields() as [$name, $element]) {
      self::assertArrayHasKey(
        $element,
        $this->fields,
        'DIMENSION_FIELDS declares ' . $element . ', but the form has no such element.',
      );
      $fields[$name] = $this->fields[$element];
    }
    // Nothing in the row may be un-declared either. Render-array properties
    // are not children, so only the '#'-free keys count.
    $children = array_filter(
      array_keys($this->fields),
      static fn (string $key): bool => !str_starts_with($key, '#'),
    );
    self::assertSameSize($children, $fields);

    return $fields;
  }

  /**
   * Reads the block's own [config key, form element key] pairs.
   *
   * @return list<array{0: string, 1: string}>
   *   The declared dimension fields.
   */
  private function declaredFields(): array {
    $constant = new \ReflectionClassConstant(
      ApexMenuBlock::class,
      'DIMENSION_FIELDS',
    );

    return $constant->getValue();
  }

  /**
   * Every emitted custom property is one the module's CSS actually reads.
   *
   * An override is only an override if it lands on a variable some rule
   * consults. Emitting a name nothing reads is silent — the field saves, the
   * style attribute shows the value, and the page does not change — which is
   * exactly how the menu ended up with a private color trio beside the region
   * variables the stylesheets were really using.
   *
   * @param string $constant
   *   The block constant holding [key, …, property] rows.
   * @param int $propertyIndex
   *   Which row offset carries the CSS custom property.
   */
  #[DataProvider('emittedPropertySets')]
  public function testEmittedPropertiesAreConsumedByCss(
    string $constant,
    int $propertyIndex,
  ): void {
    $rows = (new \ReflectionClassConstant(ApexMenuBlock::class, $constant))
      ->getValue();
    $css = $this->allModuleCss();

    foreach ($rows as $row) {
      $property = $row[$propertyIndex];
      self::assertStringContainsString(
        'var(' . $property,
        $css,
        $property . ' is emitted but no CSS rule reads it.',
      );
    }
  }

  /**
   * The constants that map a setting to a CSS custom property.
   *
   * @return list<array{0: string, 1: int}>
   *   Constant name and the offset of the property in each row.
   */
  public static function emittedPropertySets(): array {
    return [
      'dimensions' => ['DIMENSION_FIELDS', 2],
      'colors' => ['COLOR_FIELDS', 1],
    ];
  }

  /**
   * Concatenates every stylesheet the module ships.
   *
   * @return string
   *   The combined CSS source.
   */
  private function allModuleCss(): string {
    $css = '';
    foreach (self::sourceTreeWalker(dirname(__DIR__, 3) . '/css') as $file) {
      if ($file->isFile() && $file->getExtension() === 'css') {
        $css .= (string) file_get_contents($file->getPathname());
      }
    }

    return $css;
  }

  /**
   * Decodes the config schema mapping for the block's settings.
   *
   * @return array<string, array<string, mixed>>
   *   The schema mapping keyed by setting name.
   */
  private function schemaMapping(): array {
    $path = dirname(__DIR__, 3)
      . '/config/schema/apex_menu.schema.yml';
    $decoded = Yaml::decode((string) file_get_contents($path));

    return $decoded['block.settings.apex_menu_block:*']['mapping'] ?? [];
  }

}
