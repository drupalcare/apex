<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_widgets\Unit;

use Drupal\apex_widgets\ApexWidgetsDefaults;
use Drupal\apex_widgets\MilestoneStates;
use Drupal\apex_widgets\Plugin\Field\FieldType\ApexMilestoneItem;
use Drupal\apex_widgets\Plugin\Block\MenuPagerBlock;
use Drupal\apex_widgets\Plugin\Block\OnThisPageBlock;
use Drupal\apex_widgets\Plugin\Field\FieldFormatter\ApexDateStatusFormatter;
use Drupal\apex_widgets\Plugin\Field\FieldFormatter\ApexFigureFormatter;
use Drupal\apex_widgets\Plugin\Field\FieldType\ApexDefinitionItem;
use Drupal\apex_widgets\Plugin\Field\FieldType\ApexFigureItem;
use Drupal\Component\Serialization\Yaml;
use Drupal\Core\Field\FieldStorageDefinitionInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Every copy of an apex_widgets default equals ApexWidgetsDefaults (rule 34).
 *
 * Config schema YAML, plugin defaultSettings()/defaultConfiguration() and
 * field storage schema() cannot reference one another, so each is compared
 * to the constant here.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[CoversClass(ApexWidgetsDefaults::class)]
#[Group('apex_widgets')]
#[Group('apex')]
final class ApexWidgetsDefaultsDriftTest extends TestCase {

  /**
   * The three spellings of the `wg` owner prefix name one fact.
   *
   * `wg_` (Drupal), `apex-wg-` (front end) and `apexWg` (JS behaviors) are
   * the same prefix in three casings; deriving each from `wg_` here means
   * none of them can be renamed alone.
   */
  public function testThePrefixesAreOneFact(): void {
    $stem = rtrim(ApexWidgetsDefaults::DRUPAL_PREFIX, '_');

    $this->assertSame('wg', $stem);
    $this->assertSame(
      'apex-' . $stem . '-',
      ApexWidgetsDefaults::FRONT_END_PREFIX,
    );
    $this->assertSame(
      'apex' . ucfirst($stem),
      ApexWidgetsDefaults::BEHAVIOR_PREFIX,
    );
  }

  /**
   * Schema default, Choice list and defaultSettings() equal the constants.
   */
  public function testFigureFormatterDefaults(): void {
    $arrangement = $this->schema()['field.formatter.settings.wg_figure_default']['mapping']['arrangement'];

    $this->assertSame(
      ApexWidgetsDefaults::FIGURE_ARRANGEMENT,
      $arrangement['default_value'],
    );
    $this->assertSame(
      ApexWidgetsDefaults::FIGURE_ARRANGEMENTS,
      $arrangement['constraints']['Choice']['choices'],
    );
    $this->assertSame(
      ['arrangement' => ApexWidgetsDefaults::FIGURE_ARRANGEMENT],
      ApexFigureFormatter::defaultSettings(),
    );
    $this->assertContains(
      ApexWidgetsDefaults::FIGURE_ARRANGEMENT,
      ApexWidgetsDefaults::FIGURE_ARRANGEMENTS,
    );
  }

  /**
   * Storage column lengths equal the constants that cap the input.
   */
  public function testFigureStorageLengths(): void {
    $columns = ApexFigureItem::schema(
      $this->createMock(FieldStorageDefinitionInterface::class),
    )['columns'];

    $this->assertSame([
      'value' => ApexWidgetsDefaults::FIGURE_VALUE_MAX,
      'prefix' => ApexWidgetsDefaults::FIGURE_PREFIX_MAX,
      'unit' => ApexWidgetsDefaults::FIGURE_UNIT_MAX,
      'label' => ApexWidgetsDefaults::FIGURE_LABEL_MAX,
      'source_url' => ApexWidgetsDefaults::SOURCE_URL_MAX,
      'source_date' => ApexWidgetsDefaults::SOURCE_DATE_LENGTH,
    ], array_map(
      static fn (array $column): int => (int) $column['length'],
      array_filter($columns, static fn (array $c): bool => isset($c['length'])),
    ));
  }

  /**
   * The default-value schema names every property, and only those.
   */
  public function testFigureValueSchemaCoversEveryProperty(): void {
    $properties = array_keys(ApexFigureItem::propertyDefinitions(
      $this->createMock(FieldStorageDefinitionInterface::class),
    ));
    $schema = array_keys($this->schema()['field.value.wg_figure']['mapping']);
    sort($properties);
    sort($schema);

    $this->assertSame($properties, $schema);
  }

  /**
   * The definition term column and its schema follow the constant.
   */
  public function testDefinitionStorageAndSchema(): void {
    $storage = $this->createMock(FieldStorageDefinitionInterface::class);
    $columns = ApexDefinitionItem::schema($storage)['columns'];
    $this->assertSame(
      ApexWidgetsDefaults::DEFINITION_TERM_MAX,
      $columns['term']['length'],
    );

    $properties = array_keys(ApexDefinitionItem::propertyDefinitions($storage));
    $schema = array_keys($this->schema()['field.value.wg_definition']['mapping']);
    sort($properties);
    sort($schema);
    $this->assertSame($properties, $schema);
  }

  /**
   * Every component that takes a figure declares exactly toProps()'s keys.
   *
   * FigurePropsBuilder::props() is the one owner of the render shape:
   * ApexFigureItem::toProps() (keys pinned by
   * ApexFigureFieldTest::testRoundTrip()) plus `source_date_label` (pinned
   * by UnvalidatedSourceUrlTest). The figure component's props and the
   * compare component's three figure objects restate it in YAML, so each
   * is compared to it.
   */
  public function testComponentFigureShapesMatchToProps(): void {
    $keys = [
      'value', 'prefix', 'unit', 'unit_is_word',
      'label', 'source_url', 'source_date', 'source_date_label',
    ];
    $figure = $this->component('figure')['props']['properties'];
    $this->assertSame([], array_values(array_diff($keys, array_keys($figure))));

    $compare = $this->component('compare')['props']['properties'];
    foreach (['before', 'after', 'third'] as $side) {
      $declared = array_keys($compare[$side]['properties']);
      sort($declared);
      $expected = $keys;
      sort($expected);
      $this->assertSame($expected, $declared, $side);
    }
  }

  /**
   * Milestone columns, states and schema follow the constants.
   */
  public function testMilestoneStorageStatesAndSchema(): void {
    $storage = $this->createMock(FieldStorageDefinitionInterface::class);
    $columns = ApexMilestoneItem::schema($storage)['columns'];
    $this->assertSame(ApexWidgetsDefaults::MILESTONE_TEXT_MAX, $columns['text']['length']);
    $this->assertSame(ApexWidgetsDefaults::SOURCE_DATE_LENGTH, $columns['date']['length']);
    $this->assertSame(ApexWidgetsDefaults::MILESTONE_STATE_LENGTH, $columns['state']['length']);
    foreach (ApexWidgetsDefaults::MILESTONE_STATES as $state) {
      $this->assertLessThanOrEqual(ApexWidgetsDefaults::MILESTONE_STATE_LENGTH, strlen($state));
    }

    $mapping = $this->schema()['field.value.wg_milestone']['mapping'];
    $this->assertSame(
      ApexWidgetsDefaults::MILESTONE_STATES,
      $mapping['state']['constraints']['Choice']['choices'],
    );
    $this->assertSame(
      ApexWidgetsDefaults::MILESTONE_STATES,
      array_keys(MilestoneStates::options()),
    );
    $properties = array_keys(ApexMilestoneItem::propertyDefinitions($storage));
    $this->assertSame($properties, array_keys($mapping));
  }

  /**
   * Date status: schema default and Range == constants == defaultSettings().
   */
  public function testDateStatusDefaults(): void {
    $soon = $this->schema()['field.formatter.settings.wg_date_status']['mapping']['soon_days'];
    $this->assertSame(ApexWidgetsDefaults::DATE_STATUS_SOON_DAYS, $soon['default_value']);
    $this->assertSame(ApexWidgetsDefaults::DATE_STATUS_SOON_MIN, $soon['constraints']['Range']['min']);
    $this->assertSame(ApexWidgetsDefaults::DATE_STATUS_SOON_MAX, $soon['constraints']['Range']['max']);
    $this->assertSame(
      ['soon_days' => ApexWidgetsDefaults::DATE_STATUS_SOON_DAYS],
      ApexDateStatusFormatter::defaultSettings(),
    );
  }

  /**
   * Block defaults: constant == schema default == defaultConfiguration().
   */
  public function testOnThisPageBlockDefaults(): void {
    $block = (new \ReflectionClass(OnThisPageBlock::class))
      ->newInstanceWithoutConstructor();
    $defaults = $block->defaultConfiguration();
    $mapping = $this->schema()['block.settings.wg_on_this_page']['mapping'];

    $this->assertSame([
      'label_display' => ApexWidgetsDefaults::TOC_LABEL_DISPLAY,
      'wg_toc_cta_title' => ApexWidgetsDefaults::TOC_CTA_TITLE,
      'wg_toc_cta_uri' => ApexWidgetsDefaults::TOC_CTA_URI,
      'wg_toc_orientation' => ApexWidgetsDefaults::TOC_ORIENTATION,
      'wg_toc_sticky' => ApexWidgetsDefaults::TOC_STICKY,
      'wg_toc_heading_level' => ApexWidgetsDefaults::TOC_HEADING_LEVEL,
    ], $defaults);
    $this->assertSame(ApexWidgetsDefaults::TOC_ORIENTATIONS, $mapping['wg_toc_orientation']['constraints']['Choice']['choices']);
    $this->assertSame(ApexWidgetsDefaults::HEADING_LEVELS, $mapping['wg_toc_heading_level']['constraints']['Choice']['choices']);
    // label_display is core's block_settings key; the module schema maps
    // only the module's own keys.
    $own = array_diff_key($defaults, ['label_display' => TRUE]);
    $this->assertSame(array_keys($own), array_keys($mapping));
    foreach ($own as $key => $value) {
      $this->assertSame($value, $mapping[$key]['default_value'], $key);
    }
    $this->assertGreaterThanOrEqual(2, ApexWidgetsDefaults::TOC_MIN_LINKS);
  }

  /**
   * Pager defaults: constant == schema default == defaultConfiguration().
   */
  public function testMenuPagerBlockDefaults(): void {
    $block = (new \ReflectionClass(MenuPagerBlock::class))
      ->newInstanceWithoutConstructor();
    $defaults = $block->defaultConfiguration();
    $mapping = $this->schema()['block.settings.wg_menu_pager']['mapping'];

    $this->assertSame([
      'label_display' => ApexWidgetsDefaults::PAGER_LABEL_DISPLAY,
      'wg_pager_menu' => ApexWidgetsDefaults::PAGER_MENU,
      'wg_pager_scope' => ApexWidgetsDefaults::PAGER_SCOPE,
    ], $defaults);
    $own = array_diff_key($defaults, ['label_display' => TRUE]);
    $this->assertSame(array_keys($own), array_keys($mapping));
    foreach ($own as $key => $value) {
      $this->assertSame($value, $mapping[$key]['default_value'], $key);
    }
    $this->assertSame(ApexWidgetsDefaults::PAGER_SCOPES, $mapping['wg_pager_scope']['constraints']['Choice']['choices']);
  }

  /**
   * A component's metadata, decoded.
   *
   * @param string $name
   *   The component directory name.
   *
   * @return array<string, mixed>
   *   The component.yml content.
   */
  private function component(string $name): array {
    $file = dirname(__DIR__, 3) . "/components/$name/$name.component.yml";
    $data = Yaml::decode((string) file_get_contents($file));
    $this->assertIsArray($data);
    return $data;
  }

  /**
   * The module's config schema, decoded.
   *
   * @return array<string, mixed>
   *   Schema keyed by type name.
   */
  private function schema(): array {
    $file = dirname(__DIR__, 3) . '/config/schema/apex_widgets.schema.yml';
    $schema = Yaml::decode((string) file_get_contents($file));
    $this->assertIsArray($schema);
    return $schema;
  }

}
