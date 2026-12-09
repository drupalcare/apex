<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_toast\Functional;

use Drupal\apex_toast\ApexToastDefaults;
use Drupal\Component\Serialization\Yaml;
use Drupal\Tests\apex\Functional\ApexThemeBrowserTestBase;
use Drupal\Tests\apex\Traits\UntouchedSaveTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * The form half: five fields, and the four places their defaults are declared.
 *
 * This module's admin surface is one event subscriber appending five elements
 * to a tab another module builds, which no Unit test reaches: an unregistered
 * listener or a tab whose owner stopped creating it yields a settings page that
 * renders and simply lacks this section. `ApexFormLocation::MESSAGES_TOAST`
 * resolves to `apex_settings.messages.toast`, and the subscriber returns early
 * when that path is absent, so the coupling to
 * `RegionFormStructureBuilder::buildRegionForm()` (which creates the tab only
 * for `$regionId === 'messages'`) fails silently by design.
 *
 * The rest is drift. The schema declares `default_value`, a `Range` per number
 * and a `Choice` list per string; the subscriber, `ToastSettingsBuilder` and
 * `js/apex-toast.js` restate them. Nothing reads the schema at runtime, so
 * every assertion is written against the schema file rather than a literal.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_toast')]
#[RunTestsInSeparateProcesses]
final class ToastSettingsFormTest extends ApexThemeBrowserTestBase {

  use UntouchedSaveTrait;

  /**
   * {@inheritdoc}
   *
   * @var list<string>
   */
  protected static $modules = ['apex_toast'];

  /**
   * The theme settings form this module writes into.
   */
  private const FORM_PATH = 'admin/appearance/settings/apex_theme';

  /**
   * The permissions needed to reach that form at all.
   *
   * @var list<string>
   */
  private const ADMIN_PERMISSIONS = [
    'administer themes',
    'access administration pages',
  ];

  /**
   * The five field names, in the order the subscriber adds them.
   *
   * A contract in four directions: the browser posts them,
   * `apex_theme.settings` stores them, `ToastSettingsBuilder` reads them back
   * by string, and `ApexToastFeatureProvider::getSettingsKeys()` names them.
   *
   * @var list<string>
   */
  private const FIELDS = [
    'toast__enabled_on',
    'toast__position_value',
    'toast__animation_value',
    'toast__delay_value',
    'toast__max_visible_value',
  ];

  /**
   * The tab and all five fields render on the theme settings form.
   *
   * The module declares no route, so its one page is the theme settings form.
   */
  public function testTheToastTabAndItsFiveFieldsRender(): void {
    $this->drupalLogin($this->drupalCreateUser(self::ADMIN_PERMISSIONS));
    $this->drupalGet(self::FORM_PATH);

    $assert = $this->assertSession();
    $assert->statusCodeEquals(200);
    $assert->pageTextContains('Toast Notifications');
    $assert->pageTextContains('Enable toast notifications');

    foreach (self::FIELDS as $field) {
      $assert->fieldExists($field);
    }
  }

  /**
   * Every field renders the default its schema declares.
   *
   * On a fresh install there is no `toast__*` key in `apex_theme.settings`,
   * so this compares the subscriber's copy of each default to the schema's.
   */
  public function testEveryFieldRendersTheDefaultItsSchemaDeclares(): void {
    $this->drupalLogin($this->drupalCreateUser(self::ADMIN_PERMISSIONS));
    $this->drupalGet(self::FORM_PATH);

    $defaults = $this->schemaDefaults();
    $this->assertCount(count(self::FIELDS), $defaults);

    // The checkbox is the one field whose rendered state is not a value.
    $this->assertSame(
      FALSE,
      $defaults['toast__enabled_on'],
      'The schema no longer defaults the feature to off.',
    );
    $this->assertSession()
      ->checkboxNotChecked('toast__enabled_on');

    foreach ($defaults as $field => $default) {
      if (!is_string($field) || $field === 'toast__enabled_on') {
        continue;
      }
      $this->assertSame(
        (string) $default,
        $this->fieldValue($field),
        sprintf('%s renders a default the schema does not declare.', $field),
      );
    }
  }

  /**
   * Both number fields render the bounds their schema constraints declare.
   *
   * `#min`/`#max` are the client-side guard on the two values; the builder's
   * clamp is what protects the payload and is pinned separately.
   */
  public function testBothNumberFieldsRenderTheirSchemaRange(): void {
    $this->drupalLogin($this->drupalCreateUser(self::ADMIN_PERMISSIONS));
    $this->drupalGet(self::FORM_PATH);

    foreach ($this->schemaRanges() as $field => $range) {
      $element = $this->assertSession()->fieldExists($field);
      $this->assertSame(
        (string) $range['min'],
        (string) $element->getAttribute('min'),
        sprintf('%s renders a minimum the schema does not declare.', $field),
      );
      $this->assertSame(
        (string) $range['max'],
        (string) $element->getAttribute('max'),
        sprintf('%s renders a maximum the schema does not declare.', $field),
      );
    }
  }

  /**
   * Both selects offer exactly the values their schema constraints allow.
   *
   * A `Choice` list and an `#options` array are the same fact written twice.
   * An option the schema forbids still saves (theme settings are not validated
   * against constraints), and the builder silently rewrites it to the
   * fallback.
   */
  public function testBothSelectsOfferExactlyTheSchemaChoices(): void {
    $this->drupalLogin($this->drupalCreateUser(self::ADMIN_PERMISSIONS));
    $this->drupalGet(self::FORM_PATH);

    foreach ($this->schemaChoices() as $field => $choices) {
      $element = $this->assertSession()->fieldExists($field);
      $rendered = [];
      foreach ($element->findAll('css', 'option') as $option) {
        $rendered[] = (string) $option->getAttribute('value');
      }
      $this->assertSame(
        $choices,
        $rendered,
        sprintf('%s offers options the schema does not allow.', $field),
      );
    }
  }

  /**
   * A save stores all five values under apex_theme.settings.
   *
   * The subscriber only builds the elements; the coordinator's submit handler
   * writes them, and a field it does not know about is posted and dropped
   * without a trace.
   */
  public function testASaveStoresAllFiveValues(): void {
    $this->drupalLogin($this->drupalCreateUser(self::ADMIN_PERMISSIONS));
    $this->drupalGet(self::FORM_PATH);
    $this->submitForm([
      'toast__enabled_on' => TRUE,
      'toast__position_value' => 'top-start',
      'toast__animation_value' => 'fade',
      'toast__delay_value' => 2500,
      'toast__max_visible_value' => 3,
    ], 'Save configuration');

    $this->assertSession()->statusCodeEquals(200);
    $settings = $this->config('apex_theme.settings');
    $this->assertTrue((bool) $settings->get('toast__enabled_on'));
    $this->assertSame('top-start', $settings->get('toast__position_value'));
    $this->assertSame('fade', $settings->get('toast__animation_value'));
    $this->assertSame(2500, (int) $settings->get('toast__delay_value'));
    $this->assertSame(3, (int) $settings->get('toast__max_visible_value'));
  }

  /**
   * Switching the toggle off deletes all four gated values.
   *
   * `#states` is client-side only, so the four hidden inputs are still
   * posted, and a value that outlives its toggle reappears when the box is
   * re-checked. Rule 27a: resetGatedSettingsSubmit() writes the defaults and
   * dropDefaultsSubmit() then clears the stored keys, so the site falls back
   * to the schema defaults. Inverted from the test that locked the old
   * behavior in (bug-class audit C3).
   */
  public function testSwitchingTheToggleOffDeletesTheGatedValues(): void {
    $this->drupalLogin($this->drupalCreateUser(self::ADMIN_PERMISSIONS));
    $this->drupalGet(self::FORM_PATH);
    $this->submitForm([
      'toast__enabled_on' => TRUE,
      'toast__position_value' => 'top-end',
      'toast__animation_value' => 'fade',
      'toast__delay_value' => 1500,
      'toast__max_visible_value' => 2,
    ], 'Save configuration');

    $this->drupalGet(self::FORM_PATH);
    $this->submitForm([
      'toast__enabled_on' => FALSE,
    ], 'Save configuration');

    $settings = $this->config('apex_theme.settings');
    $this->assertFalse(
      (bool) $settings->get('toast__enabled_on'),
      'The toggle itself did not switch off.',
    );
    $raw = $settings->getRawData();
    foreach (array_slice(self::FIELDS, 1) as $gated) {
      $this->assertArrayNotHasKey(
        $gated,
        $raw,
        "$gated outlived its switched-off toggle and would reappear when the "
        . 'toggle is re-checked (rule 27a).',
      );
    }

    // What the administrator sees on re-checking: the defaults, not the
    // abandoned values.
    $this->drupalGet(self::FORM_PATH);
    $this->assertSame(
      ApexToastDefaults::POSITION,
      $this->assertSession()->fieldExists('toast__position_value')->getValue(),
    );
    $this->assertSame(
      (string) ApexToastDefaults::DELAY,
      $this->assertSession()->fieldExists('toast__delay_value')->getValue(),
    );
  }

  /**
   * An untouched save stores none of this module's settings.
   *
   * Without the default dropper one save copied all five rendered defaults
   * into apex_theme.settings. With the keys cleared first the check also pins
   * form default == schema default; the schema == constant half is
   * ApexToastDefaultsDriftTest.
   */
  public function testAnUntouchedSaveStoresNoneOfTheModulesKeys(): void {
    $this->clearKeysWithPrefix('toast__');
    $this->drupalLogin($this->drupalCreateUser(self::ADMIN_PERMISSIONS));
    $this->drupalGet(self::FORM_PATH);

    $this->assertUntouchedSaveStoresNothing('toast__', self::FIELDS);
  }

  /**
   * Posting every field at its default clears the values stored before.
   *
   * The site starts with all five keys stored away from their defaults, so
   * the drop has to clear stored keys, not only skip writing new ones. The
   * numbers post as strings, so this also pins the numeric comparison.
   */
  public function testASubmissionAtTheDefaultsDropsEveryKey(): void {
    $this->config('apex_theme.settings')
      ->set('toast__enabled_on', TRUE)
      ->set('toast__position_value', 'top-start')
      ->set('toast__animation_value', 'fade')
      ->set('toast__delay_value', 2500)
      ->set('toast__max_visible_value', 3)
      ->save();
    // Control: all five are stored, so an empty result below is the drop.
    $this->assertCount(5, $this->storedKeysWithPrefix('toast__'));

    $this->drupalLogin($this->drupalCreateUser(self::ADMIN_PERMISSIONS));
    $this->drupalGet(self::FORM_PATH);
    $this->submitForm([
      'toast__enabled_on' => ApexToastDefaults::ENABLED_ON,
      'toast__position_value' => ApexToastDefaults::POSITION,
      'toast__animation_value' => ApexToastDefaults::ANIMATION,
      'toast__delay_value' => ApexToastDefaults::DELAY,
      'toast__max_visible_value' => ApexToastDefaults::MAX_VISIBLE,
    ], 'Save configuration');
    $this->assertSession()
      ->pageTextContains('The configuration options have been saved.');

    $this->assertSame([], $this->storedKeysWithPrefix('toast__'));
  }

  /**
   * The value a field currently renders, as a string.
   *
   * @param string $field
   *   The field name.
   *
   * @return string
   *   The rendered value.
   */
  private function fieldValue(string $field): string {
    return (string) $this->assertSession()->fieldExists($field)->getValue();
  }

  /**
   * The module's own config schema, decoded.
   *
   * @return array<string, mixed>
   *   The mapping under the single top-level schema key.
   */
  private function schema(): array {
    $file = dirname(__DIR__, 3) . '/config/schema/apex_toast.schema.yml';
    $schema = Yaml::decode((string) file_get_contents($file));
    $mapping = $schema[(string) array_key_first($schema)]['mapping'] ?? [];
    $this->assertNotEmpty($mapping, 'The schema defines no mapping.');

    return $mapping;
  }

  /**
   * Every declared default, keyed by field name.
   *
   * @return array<string, mixed>
   *   The `default_value` of each mapped key.
   */
  private function schemaDefaults(): array {
    $defaults = [];
    foreach ($this->schema() as $key => $definition) {
      $this->assertArrayHasKey(
        'default_value',
        $definition,
        sprintf('%s declares no default.', $key),
      );
      $defaults[$key] = $definition['default_value'];
    }

    return $defaults;
  }

  /**
   * Every declared `Range` constraint, keyed by field name.
   *
   * @return array<string, array{min: int, max: int}>
   *   The bounds of each ranged key.
   */
  private function schemaRanges(): array {
    $ranges = [];
    foreach ($this->schema() as $key => $definition) {
      $range = $definition['constraints']['Range'] ?? NULL;
      if (is_array($range)) {
        $ranges[$key] = ['min' => $range['min'], 'max' => $range['max']];
      }
    }
    $this->assertNotEmpty($ranges, 'The schema declares no ranges.');

    return $ranges;
  }

  /**
   * Every declared `Choice` constraint, keyed by field name.
   *
   * @return array<string, list<string>>
   *   The allowed values of each constrained key.
   */
  private function schemaChoices(): array {
    $choices = [];
    foreach ($this->schema() as $key => $definition) {
      $choice = $definition['constraints']['Choice']['choices'] ?? NULL;
      if (is_array($choice)) {
        $choices[$key] = array_values($choice);
      }
    }
    $this->assertNotEmpty($choices, 'The schema declares no choices.');

    return $choices;
  }

}
