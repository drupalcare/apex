<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_font\Functional;

use Drupal\Component\Serialization\Yaml;
use Drupal\Tests\apex\Functional\ApexThemeBrowserTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * The admin half of apex_font: what the theme settings form offers and stores.
 *
 * ThemeSettingsSubscriber is the module's only administrative surface;
 * apex_font declares no routes, so a regression breaks
 * `/admin/appearance/settings/apex_theme`. Three claims need a real form build:
 *
 *   1. The subscriber adds two of its fields to accordions it does not own
 *      (`font__site_name` into Header's typography tab, `font__title` into
 *      Title's). An `isset()` returns silently when the tab is absent, so the
 *      failure is two quietly missing fields, not an error.
 *   2. The form is the only writer of these keys and the schema the only thing
 *      typing them; nothing else compares the two.
 *   3. Font lists are read from `data/fonts/**` at request time; a YAML file
 *      that never reaches a select is invisible elsewhere.
 *
 * apex_font stores through theme settings; the merged schema exists for
 * `apex_theme.settings` alone.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_font')]
#[RunTestsInSeparateProcesses]
final class FontSettingsFormTest extends ApexThemeBrowserTestBase {

  /**
   * {@inheritdoc}
   *
   * Apex_theme already depends on apex_font, so the fixture installs it
   * either way. Declared anyway: a future theme that dropped the dependency
   * would otherwise leave every negative assertion below passing for the
   * wrong reason.
   *
   * @var list<string>
   */
  protected static $modules = ['apex_font'];

  /**
   * The APEX theme's settings form — the module's whole admin surface.
   */
  private const APEX_SETTINGS_PATH = 'admin/appearance/settings/apex_theme';

  /**
   * A core theme's settings form, which apex_font must leave alone.
   */
  private const CORE_SETTINGS_PATH = 'admin/appearance/settings/stark';

  /**
   * The two fields the subscriber injects into other modules' accordions.
   */
  private const BORROWED_FIELDS = ['font__site_name', 'font__title'];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $this->drupalLogin($this->drupalCreateUser(['administer themes']));
  }

  /**
   * The Libraries & Fonts section is built for an APEX theme and no other.
   *
   * Both directions in one method (one site install). The negative half
   * regresses silently: core dispatches the theme settings alter for every
   * theme, so a generous check would grow font selects on stark's form.
   *
   * Borrowed fields are asserted separately because they fail differently: a
   * borrowed one disappears when somebody else's accordion is renamed.
   */
  public function testTheFontsSectionIsBuiltForApexThemesOnly(): void {
    $assert = $this->assertSession();

    $this->drupalGet(self::APEX_SETTINGS_PATH);
    $assert->statusCodeEquals(200);
    $assert->pageTextContains('Libraries & Fonts');

    // The six tabs of the section.
    $assert->pageTextContains('Font Awesome');
    $assert->pageTextContains('Material Symbols');
    // The tab's own fields too: FontDataProvider emits 'Material Symbols
    // Outlined/Rounded/Sharp' as option text whether or not the tab is built,
    // so the text alone does not prove it exists.
    $assert->fieldExists('font__material_symbols');
    $assert->fieldExists('font__material_symbols_local_on');
    $assert->pageTextContains('Global Site Fonts');
    $assert->pageTextContains('Heading Fonts');
    $assert->pageTextContains('Special Fonts');
    $assert->pageTextContains('Custom Import');

    // Removed libraries (see CHANGELOG.md); asserting absence stops them
    // creeping back.
    $assert->pageTextNotContains('Bootstrap');
    $assert->pageTextNotContains('Animate.css');
    $assert->pageTextNotContains('AOS');
    $assert->pageTextNotContains('GLightbox');

    // The two fields that live in accordions apex_font does not own.
    foreach (self::BORROWED_FIELDS as $field) {
      $assert->fieldExists($field);
    }

    // A core theme's settings form never sees any of it.
    $this->drupalGet(self::CORE_SETTINGS_PATH);
    $assert->statusCodeEquals(200);
    $assert->pageTextNotContains('Libraries & Fonts');
    $assert->fieldNotExists('font__global');
    $assert->fieldNotExists('font__site_name');
  }

  /**
   * Every schema key has a form field, and every form field has schema.
   *
   * The two are separate sources that must agree, and this is the only place
   * they meet. A schema key with no field is config a site can never set; a
   * field with no schema key writes untyped config, which is not validatable,
   * not translatable and unsafe to export — the same class of defect unit 9
   * found in apex_responsive_image's field formatter, in the other direction.
   *
   * The expectation is read out of the schema file rather than restated, so
   * adding a setting to one side and forgetting the other turns this red
   * without anyone remembering to update the test.
   */
  public function testEverySchemaKeyHasFieldAndEveryFieldHasSchema(): void {
    $this->drupalGet(self::APEX_SETTINGS_PATH);
    $this->assertSession()->statusCodeEquals(200);

    $schemaKeys = $this->schemaKeys();
    $this->assertGreaterThan(10, count($schemaKeys), 'Schema looks empty.');

    foreach ($schemaKeys as $key) {
      $this->assertSession()->fieldExists($key);
    }

    $this->assertSame(
      [],
      array_diff($this->renderedFontFieldNames(), $schemaKeys),
      'A font__ field on the form has no config schema entry.',
    );
  }

  /**
   * The selectable fonts are exactly the ones shipped in data/fonts/.
   *
   * FontDataProvider scans the directory at request time and is the canonical
   * owner of the list, so the expectation is read back from it rather than
   * restated here. Asserting the option values (`apex-{id}`) rather than the
   * labels is deliberate: the value is what gets stored and what the render
   * pipeline later splits on, and the label carries a classification suffix
   * that is free to change.
   *
   * Page title reuses the site-name list — that is the product's design, not
   * an oversight, so it is pinned rather than left to drift. The heading
   * select offers the heading list, then the body list, in that order.
   */
  public function testTheOfferedFontsAreTheOnesInTheDataDirectory(): void {
    $this->drupalGet(self::APEX_SETTINGS_PATH);
    $this->assertSession()->statusCodeEquals(200);

    $data = $this->container->get('apex_font.data_provider');
    // A list of [field, fonts] pairs rather than a field-keyed map: the
    // Recursive Domain Guard sniff cannot tell a local literal from a
    // Form/Render array and would otherwise demand an is_string() guard that
    // is provably dead here. Unit 6 set the precedent.
    $expected = [
      ['font__global', $data->getGlobalFonts()],
      // Heading fonts, then the body fonts ("Text fonts" group): the two
      // lists the heading slot reads (FontDataProviderInterface::SLOT_LISTS).
      ['font__heading', $data->getHeadingFonts() + $data->getGlobalFonts()],
      ['font__site_name', $data->getSiteNameFonts()],
      ['font__title', $data->getSiteNameFonts()],
      ['font__special', $data->getSpecialFonts()],
    ];

    foreach ($expected as [$field, $fonts]) {
      $this->assertNotEmpty(
        $fonts,
        sprintf('No font data was found for %s.', $field),
      );

      // The empty option the provider prepends, then one per shipped file.
      $values = [''];
      foreach (array_keys($fonts) as $fontId) {
        $values[] = 'apex-' . $fontId;
      }

      $this->assertSame(
        $values,
        $this->optionValues($field),
        sprintf('The %s select does not offer the shipped fonts.', $field),
      );
    }
  }

  /**
   * A selection made in the form is what the next page load reads back.
   *
   * The submit path is core's, but the values only exist because the
   * subscriber put the fields there, and they are only saved because
   * apex_theme_settings' normalize handler ran first. Six fields from four
   * different tabs, so the assertion covers the section as a whole rather
   * than one lucky element.
   *
   * The checkbox is the one worth posting: it arrives over HTTP as an
   * integer, and FontAttacher::shouldLoadLocally() casts whatever is stored
   * to bool. A value that stored as the string '1' would still work and would
   * still be wrong in a config export.
   */
  public function testSelectionsSurviveTheSubmitPipeline(): void {
    $this->drupalGet(self::APEX_SETTINGS_PATH);
    $this->submitForm([
      'font__global' => 'apex-josefin-sans',
      'font__global_local_on' => TRUE,
      'font__heading' => 'apex-anton',
      'font__site_name' => 'apex-acme',
      'font__title' => 'apex-acme',
      'font__special' => 'apex-akronim',
      'font__awesome' => 'fa7',
    ], 'Save configuration');
    $this->assertSession()->statusCodeEquals(200);

    $stored = $this->config('apex_theme.settings');
    $this->assertSame('apex-josefin-sans', $stored->get('font__global'));
    $this->assertSame('apex-anton', $stored->get('font__heading'));
    $this->assertSame('apex-acme', $stored->get('font__site_name'));
    $this->assertSame('apex-acme', $stored->get('font__title'));
    $this->assertSame('apex-akronim', $stored->get('font__special'));
    $this->assertSame('fa7', $stored->get('font__awesome'));
    $this->assertTrue(
      $stored->get('font__global_local_on'),
      'The local-loading checkbox did not store as boolean TRUE.',
    );

    // The form shows back what it stored, which is what an editor returning
    // to the page has to see before they can change one field without
    // silently resetting the other seven.
    $this->drupalGet(self::APEX_SETTINGS_PATH);
    $this->assertSession()
      ->fieldValueEquals('font__global', 'apex-josefin-sans');
    $this->assertSession()->checkboxChecked('font__global_local_on');
  }

  /**
   * Reads the setting keys apex_font declares schema for.
   *
   * @return list<string>
   *   The mapped key names, in the order the schema declares them.
   */
  private function schemaKeys(): array {
    $file = dirname(__DIR__, 3) . '/config/schema/apex_font.schema.yml';
    $schema = Yaml::decode((string) file_get_contents($file));
    $configName = (string) array_key_first($schema);
    $mapping = $schema[$configName]['mapping'] ?? [];

    $keys = [];
    foreach (array_keys($mapping) as $key) {
      // The Recursive Domain Guard (CLAUDE.md 23) — decoded YAML, traversed
      // exactly as the config system traverses it.
      if (!is_string($key)) {
        continue;
      }
      $keys[] = $key;
    }

    return $keys;
  }

  /**
   * Names every `font__` form control on the current page.
   *
   * @return list<string>
   *   Control names, deduplicated, in document order.
   */
  private function renderedFontFieldNames(): array {
    $names = [];
    $controls = $this->getSession()->getPage()->findAll(
      'css',
      'input[name^="font__"], select[name^="font__"], '
      . 'textarea[name^="font__"]',
    );
    foreach ($controls as $control) {
      $name = (string) $control->getAttribute('name');
      if (!in_array($name, $names, TRUE)) {
        $names[] = $name;
      }
    }

    return $names;
  }

  /**
   * Returns the option values of a select on the current page.
   *
   * @param string $field
   *   The select's control name.
   *
   * @return list<string>
   *   Option values in document order.
   */
  private function optionValues(string $field): array {
    $select = $this->assertSession()->selectExists($field);

    $values = [];
    foreach ($select->findAll('css', 'option') as $option) {
      $values[] = (string) $option->getAttribute('value');
    }

    return $values;
  }

}
