<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_form\Functional;

use Drupal\apex_form\Service\Form\FormElementsFormBuilderInterface;
use Drupal\apex_form\Service\Form\MessageColorAnalyzerInterface;
use Drupal\Tests\apex_form\Traits\FormSchemaTrait;
use Drupal\Tests\apex\Functional\ApexThemeBrowserTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * The form half: three fieldsets in two tabs, and the numbers stated four ways.
 *
 * The module's only admin surface is an event subscriber that reaches into
 * tab groups another module builds. Each step returns early when its tab is
 * missing, so a renamed tab or unregistered listener renders a settings page
 * silently lacking this module's fields.
 *
 * The rest is drift. Each dimension is stated in four places: the schema
 * (`default_value`, `Range`, `Choice`), the `FormElementsFormBuilderInterface`
 * constants (the owner), the `#min`/`#max` literals in
 * `buildFormElementsFieldset()`, and the render clamp in `resolveValues()`
 * (pinned in FormStylingRenderTest). This class compares the schema `Range`
 * bounds against the form literals and the values a site builder sees.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_form')]
#[RunTestsInSeparateProcesses]
final class FormElementsSettingsFormTest extends ApexThemeBrowserTestBase {

  use FormSchemaTrait;

  /**
   * {@inheritdoc}
   *
   * @var list<string>
   */
  protected static $modules = ['apex_form'];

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
   * The four dimension fields, each named by the base the builder passes.
   *
   * Rendered element names are this base plus `_value` and `_unit`, a suffix
   * contract owned by the shared `DimensionFieldBuilder`.
   *
   * @var list<string>
   */
  private const DIMENSIONS = [
    'form__border_width',
    'form__border_radius',
    'form__padding_inline',
    'form__padding_block',
  ];

  /**
   * The px maxima `FormElementsFormBuilder` hardcodes, keyed by field.
   *
   * Restated here on purpose: the builder passes these to
   * `DimensionFieldRange::fromPx()` and separately to the render clamp in
   * `resolveValues()`, so a copy is the only way to notice one moved.
   *
   * @var array<string, int>
   */
  private const BUILDER_MAX_PX = [
    'form__border_width' => 10,
    'form__border_radius' => 50,
    'form__padding_inline' => 60,
    'form__padding_block' => 60,
  ];

  /**
   * The eight field types the inline-fields checkboxes offer.
   *
   * @var list<string>
   */
  private const INLINE_TYPES = [
    'entity_reference',
    'list_string',
    'list_integer',
    'list_float',
    'link',
    'email',
    'string',
  ];

  // `telephone` is absent: the option is gated on moduleExists('telephone'),
  // a core module that is optional on D11 and removed in D12.

  /**
   * All three fieldsets and every field they build render.
   *
   * The tabs are asserted through the fields the subscriber appends, because
   * it owns neither tab.
   */
  public function testAllThreeFieldsetsAndEveryFieldRender(): void {
    $this->drupalLogin($this->drupalCreateUser(self::ADMIN_PERMISSIONS));
    $this->drupalGet(self::FORM_PATH);

    $assert = $this->assertSession();
    $assert->statusCodeEquals(200);
    $assert->pageTextContains('Form Element Styling');
    $assert->pageTextContains('Message Colors');
    $assert->pageTextContains('Inline Multi-Value Fields');

    $assert->fieldExists('form__elements_auto_on');
    foreach (self::DIMENSIONS as $base) {
      $assert->fieldExists($base . '_value');
      $assert->fieldExists($base . '_unit');
    }
    $assert->fieldExists('form__border_style');
    foreach (['error', 'warning', 'status', 'info'] as $type) {
      $assert->fieldExists('form__msg_' . $type);
    }
    foreach (self::INLINE_TYPES as $type) {
      $assert->fieldExists('form__inline_field_types_list[' . $type . ']');
    }
  }

  /**
   * Every styling field renders the default its schema declares.
   *
   * The browser-visible end of the defaults chain: what a site builder is
   * shown against the schema. The Unit drift test pins the constants against
   * the schema file.
   */
  public function testEveryStylingFieldRendersItsSchemaDefault(): void {
    $this->drupalLogin($this->drupalCreateUser(self::ADMIN_PERMISSIONS));
    $this->drupalGet(self::FORM_PATH);

    $defaults = $this->formSchemaDefaults();
    $assert = $this->assertSession();

    foreach (self::DIMENSIONS as $base) {
      $this->assertSame(
        (float) $defaults[$base . '_value'],
        (float) $assert->fieldExists($base . '_value')->getValue(),
        sprintf('%s renders a value the schema does not declare.', $base),
      );
      $this->assertSame(
        (string) $defaults[$base . '_unit'],
        (string) $assert->fieldExists($base . '_unit')->getValue(),
        sprintf('%s renders a unit the schema does not declare.', $base),
      );
    }

    $this->assertSame(
      (string) $defaults['form__border_style'],
      (string) $assert->fieldExists('form__border_style')->getValue(),
    );
    $this->assertSame(
      '1',
      (string) $assert->fieldExists('form__elements_auto_on')->getValue(),
      'Auto mode is not on by default; the schema says it is.',
    );
  }

  /**
   * The four message colors render the analyzer's constants, not the schema's.
   *
   * These settings declare `default_value: ~` (unset) and each reader falls
   * back to `MessageColorAnalyzerInterface`'s constants, so the constants, not
   * the schema, are the owner.
   */
  public function testTheMessageColorsRenderTheAnalyzerDefaults(): void {
    $this->drupalLogin($this->drupalCreateUser(self::ADMIN_PERMISSIONS));
    $this->drupalGet(self::FORM_PATH);

    $defaults = $this->formSchemaDefaults();
    $assert = $this->assertSession();
    $expected = [
      'form__msg_error' => MessageColorAnalyzerInterface::DEFAULT_ERROR,
      'form__msg_warning' => MessageColorAnalyzerInterface::DEFAULT_WARNING,
      'form__msg_status' => MessageColorAnalyzerInterface::DEFAULT_STATUS,
      'form__msg_info' => MessageColorAnalyzerInterface::DEFAULT_INFO,
    ];

    foreach ($expected as $field => $constant) {
      if (!is_string($field)) {
        continue;
      }
      $this->assertNull(
        $defaults[$field],
        sprintf('%s now declares a schema default; reconcile the two.', $field),
      );
      $this->assertSame(
        $constant,
        (string) $assert->fieldExists($field)->getValue(),
        sprintf('%s renders a color no reader falls back to.', $field),
      );
    }
  }

  /**
   * The border-style select offers exactly the values its schema allows.
   *
   * The schema `Choice` list, the `#options` array and the render allowlist
   * `FormElementsFormBuilder::BORDER_STYLES` are one fact written three times;
   * theme settings are not validated against schema on save, so they must
   * stay identical.
   */
  public function testTheBorderStyleSelectOffersTheSchemaChoices(): void {
    $this->drupalLogin($this->drupalCreateUser(self::ADMIN_PERMISSIONS));
    $this->drupalGet(self::FORM_PATH);

    $choices = $this->formSchemaChoices();
    $element = $this->assertSession()->fieldExists('form__border_style');
    $rendered = [];
    foreach ($element->findAll('css', 'option') as $option) {
      $rendered[] = (string) $option->getAttribute('value');
    }

    $allowed = $choices['form__border_style'];
    sort($allowed);
    sort($rendered);
    $this->assertSame($allowed, $rendered);
  }

  /**
   * Every unit select offers exactly px and rem, as its schema constrains it.
   *
   * `sanitizeDimension()` allowlists `['px', 'rem']` again at render; a unit
   * outside that pair makes the whole length fall back to the default.
   */
  public function testEveryUnitSelectOffersTheSchemaChoices(): void {
    $this->drupalLogin($this->drupalCreateUser(self::ADMIN_PERMISSIONS));
    $this->drupalGet(self::FORM_PATH);

    $choices = $this->formSchemaChoices();
    foreach (self::DIMENSIONS as $base) {
      $rendered = [];
      $element = $this->assertSession()->fieldExists($base . '_unit');
      foreach ($element->findAll('css', 'option') as $option) {
        $rendered[] = (string) $option->getAttribute('value');
      }
      $this->assertSame(
        $choices[$base . '_unit'],
        $rendered,
        sprintf('%s offers units its schema does not allow.', $base),
      );
    }
  }

  /**
   * Every dimension field renders the bounds the form builder hardcodes.
   *
   * Asserts form `#max`, the `data-apex-dim-max-rem` bounds the unit toggle
   * reads, and the schema `Range`; the render clamp is pinned in
   * FormStylingRenderTest against the same numbers.
   */
  public function testEveryDimensionFieldRendersTheBuilderBounds(): void {
    $ranges = $this->formSchemaRanges();
    $this->assertCount(4, $ranges, 'The schema no longer ranges four numbers.');

    $this->drupalLogin($this->drupalCreateUser(self::ADMIN_PERMISSIONS));
    $this->drupalGet(self::FORM_PATH);

    $page = $this->getSession()->getPage();
    foreach (self::BUILDER_MAX_PX as $base => $maxPx) {
      if (!is_string($base)) {
        continue;
      }
      $element = $this->assertSession()->fieldExists($base . '_value');
      $this->assertSame('0', (string) $element->getAttribute('min'));
      $this->assertSame(
        (string) $maxPx,
        (string) $element->getAttribute('max'),
        sprintf('%s renders a maximum the builder does not declare.', $base),
      );

      $this->assertSame(0.0, $ranges[$base . '_value']['min']);
      $this->assertSame(
        (float) $maxPx,
        $ranges[$base . '_value']['max'],
        sprintf(
          '%s: the schema Range and the builder maximum disagree, so config '
          . 'can import a value the form will not accept back.',
          $base,
        ),
      );

      $wrapper = $page->find('css', '[data-apex-form-field="' . $base . '"]');
      $this->assertNotNull($wrapper, $base . ' has no dimension wrapper.');
      $this->assertSame(
        (string) $maxPx,
        (string) $wrapper->getAttribute('data-apex-dim-max-px'),
      );
      $this->assertSame(
        (string) ($maxPx / 16),
        (string) $wrapper->getAttribute('data-apex-dim-max-rem'),
        sprintf('%s rem bound is not the px bound converted.', $base),
      );
    }
  }

  /**
   * A save stores every styling value the fieldset builds.
   *
   * The subscriber only builds the elements; `apex_theme_settings`'
   * coordinator writes them, and a field it does not know is dropped without
   * a trace. Dimension fields nest two containers deep, which would produce a
   * nested value tree if a `#tree` appeared above them.
   */
  public function testASaveStoresEveryStylingValue(): void {
    $this->drupalLogin($this->drupalCreateUser(self::ADMIN_PERMISSIONS));
    $this->drupalGet(self::FORM_PATH);
    $this->submitForm([
      'form__elements_auto_on' => FALSE,
      'form__border_width_value' => 3,
      'form__border_width_unit' => 'px',
      'form__border_style' => 'dashed',
      'form__border_radius_value' => 12,
      'form__border_radius_unit' => 'px',
      'form__padding_inline_value' => 20,
      'form__padding_inline_unit' => 'px',
      'form__padding_block_value' => 6,
      'form__padding_block_unit' => 'px',
      'form__msg_error' => '#aa0011',
    ], 'Save configuration');

    $this->assertSession()->statusCodeEquals(200);
    $settings = $this->config('apex_theme.settings');
    $this->assertFalse((bool) $settings->get('form__elements_auto_on'));
    $this->assertSame(3.0, (float) $settings->get('form__border_width_value'));
    $this->assertSame('dashed', $settings->get('form__border_style'));
    $this->assertSame(
      12.0,
      (float) $settings->get('form__border_radius_value'),
    );
    $this->assertSame(
      20.0,
      (float) $settings->get('form__padding_inline_value'),
    );
    $this->assertSame(6.0, (float) $settings->get('form__padding_block_value'));
    $this->assertSame('#aa0011', $settings->get('form__msg_error'));
  }

  /**
   * Turning auto mode on deletes the manual values it hides (rule 27a).
   *
   * `#states` only hides the border and padding rows; their values still
   * post. Without a reset, the old custom values stay stored and come back
   * when auto mode is turned off again.
   */
  public function testTurningAutoModeOnDeletesTheManualValues(): void {
    $this->drupalLogin($this->drupalCreateUser(self::ADMIN_PERMISSIONS));
    $this->drupalGet(self::FORM_PATH);
    $this->submitForm([
      'form__elements_auto_on' => FALSE,
      'form__border_width_value' => 3,
      'form__border_width_unit' => 'rem',
      'form__border_style' => 'dashed',
      'form__border_radius_value' => 12,
      'form__border_radius_unit' => 'rem',
      'form__padding_inline_value' => 20,
      'form__padding_inline_unit' => 'rem',
      'form__padding_block_value' => 6,
      'form__padding_block_unit' => 'rem',
    ], 'Save configuration');

    $manualKeys = ['form__border_style'];
    foreach (self::DIMENSIONS as $base) {
      $manualKeys[] = $base . '_value';
      $manualKeys[] = $base . '_unit';
    }

    $raw = $this->config('apex_theme.settings')->getRawData();
    foreach ($manualKeys as $key) {
      $this->assertArrayHasKey($key, $raw, $key . ' was not stored at all.');
    }

    $this->drupalGet(self::FORM_PATH);
    $this->submitForm(['form__elements_auto_on' => TRUE], 'Save configuration');
    $this->assertSession()->statusCodeEquals(200);

    $raw = $this->config('apex_theme.settings')->getRawData();
    $this->assertTrue((bool) $raw['form__elements_auto_on']);
    foreach ($manualKeys as $key) {
      $this->assertArrayNotHasKey(
        $key,
        $raw,
        sprintf('%s is still stored behind the auto toggle.', $key),
      );
    }
  }

  /**
   * The module's own submit handler stores a clean sequence, not a checkbox map.
   *
   * A `checkboxes` element posts `['link' => 'link', 'email' => 0]` while the
   * schema types the setting as a `sequence` of strings, so
   * `apex_form_theme_settings_submit()` normalizes it. It is registered with
   * `array_unshift()` to run before the coordinator writes.
   */
  public function testTheSubmitHandlerStoresACleanSequence(): void {
    $this->drupalLogin($this->drupalCreateUser(self::ADMIN_PERMISSIONS));
    $this->drupalGet(self::FORM_PATH);
    $this->submitForm([
      'form__inline_field_types_list[link]' => TRUE,
      'form__inline_field_types_list[email]' => TRUE,
      'form__inline_field_types_list[entity_reference]' => FALSE,
      'form__inline_field_types_list[list_string]' => FALSE,
      'form__inline_field_types_list[list_integer]' => FALSE,
      'form__inline_field_types_list[list_float]' => FALSE,
      'form__inline_field_types_list[string]' => FALSE,
    ], 'Save configuration');

    $stored = $this->config('apex_theme.settings')
      ->get('form__inline_field_types_list');
    $this->assertSame(
      ['link', 'email'],
      $stored,
      'The stored value is not a clean, reindexed list of the checked types.',
    );
  }

  /**
   * Unchecking every field type stores an empty list, not a list of zeroes.
   *
   * Guards `array_values()`: `array_filter()` alone would pass the test above
   * but fail here. The empty list is the runtime's "inline nothing" state and
   * must not revert to the all-checked default on the next load.
   */
  public function testUncheckingEveryFieldTypeStoresAnEmptyList(): void {
    $this->drupalLogin($this->drupalCreateUser(self::ADMIN_PERMISSIONS));
    $this->drupalGet(self::FORM_PATH);

    $values = [];
    foreach (self::INLINE_TYPES as $type) {
      $values['form__inline_field_types_list[' . $type . ']'] = FALSE;
    }
    $this->submitForm($values, 'Save configuration');

    $this->assertSame(
      [],
      $this->config('apex_theme.settings')
        ->get('form__inline_field_types_list'),
      'Unchecking every type did not store an empty list.',
    );
    $this->drupalGet(self::FORM_PATH);
    $this->assertSession()
      ->checkboxNotChecked('form__inline_field_types_list[link]');
  }

  /**
   * The eight seeded field types are exactly the eight the form offers.
   *
   * The list has two declarations and no owner: the `#options` keys in
   * `ThemeSettingsSubscriber` and the seed in `apex_theme.settings.yml`. The
   * seed is load-bearing because `buildFieldDisplaySettings()` treats a
   * non-array as first install while `preprocessField()` inlines nothing.
   *
   * Red by design while the seed still lists `telephone` (under
   * `form__inline_field_types_list`): the option is offered only when
   * `moduleExists('telephone')`, which a static seed cannot express. The fix
   * is theme-side, deleting `- telephone` from the seed; the module's
   * fallback `array_keys($translatedOptions)` already yields every option.
   */
  public function testTheSeededListMatchesEveryOptionTheFormOffers(): void {
    $seeded = $this->config('apex_theme.settings')
      ->get('form__inline_field_types_list');
    $this->assertSame(
      self::INLINE_TYPES,
      $seeded,
      'apex_theme.settings.yml seeds a field type the form no longer offers '
      . 'unconditionally (telephone), under form__inline_field_types_list. '
      . 'Delete that entry theme-side. The line number is deliberately not '
      . 'quoted here: it drifts, and this message is what names the fix.',
    );
    $this->assertArrayNotHasKey(
      'form__inline_field_types_list',
      $this->formSchemaDefaults(),
      'The schema now declares a default; make it the owner of the eight.',
    );

    $this->drupalLogin($this->drupalCreateUser(self::ADMIN_PERMISSIONS));
    $this->drupalGet(self::FORM_PATH);

    // Read the options off the page so a ninth option is caught.
    $rendered = [];
    $boxes = $this->getSession()->getPage()->findAll(
      'css',
      'input[name^="form__inline_field_types_list["]',
    );
    foreach ($boxes as $box) {
      $name = (string) $box->getAttribute('name');
      $rendered[] = substr($name, strpos($name, '[') + 1, -1);
      $this->assertTrue($box->isChecked(), $name . ' is not seeded checked.');
    }
    $this->assertSame(
      $seeded,
      $rendered,
      'The form offers options the theme does not seed, or the reverse.',
    );
  }

  /**
   * The manual fields are gated by #states, and the auto toggle owns the gate.
   *
   * Both rows carry a `#states` visibility rule keyed on the auto checkbox's
   * pinned id (`ApexFormLocation::fieldNameToId()`); a default-generated id
   * would leave the selector pointing at nothing and the rows never hiding.
   */
  public function testTheManualRowsAreGatedOnTheAutoToggleId(): void {
    $this->drupalLogin($this->drupalCreateUser(self::ADMIN_PERMISSIONS));
    $this->drupalGet(self::FORM_PATH);

    $page = $this->getSession()->getPage();
    $toggle = $this->assertSession()->fieldExists('form__elements_auto_on');
    $id = (string) $toggle->getAttribute('id');
    $this->assertNotSame('', $id);

    foreach (['border', 'padding'] as $row) {
      $element = $page->find('css', '.apex-admin-row--' . $row);
      $this->assertNotNull($element, $row . ' row did not render.');
      $states = (string) $element->getAttribute('data-drupal-states');
      $this->assertStringContainsString(
        $id,
        $states,
        sprintf('The %s row is not gated on the auto toggle.', $row),
      );
      $this->assertStringContainsString('checked', $states);
    }
  }

  /**
   * The form's own constants are the ones the fieldset renders.
   *
   * Asserted directly rather than through the schema, so a change to both the
   * schema and the constants still faces the rendered page.
   */
  public function testTheRenderedDefaultsAreTheInterfaceConstants(): void {
    $this->drupalLogin($this->drupalCreateUser(self::ADMIN_PERMISSIONS));
    $this->drupalGet(self::FORM_PATH);

    $assert = $this->assertSession();
    $expected = [
      'form__border_width_value' =>
      FormElementsFormBuilderInterface::DEFAULT_BORDER_WIDTH,
      'form__border_radius_value' =>
      FormElementsFormBuilderInterface::DEFAULT_BORDER_RADIUS,
      'form__padding_inline_value' =>
      FormElementsFormBuilderInterface::DEFAULT_PADDING_X,
      'form__padding_block_value' =>
      FormElementsFormBuilderInterface::DEFAULT_PADDING_Y,
    ];

    foreach ($expected as $field => $constant) {
      if (!is_string($field)) {
        continue;
      }
      $this->assertSame(
        (float) $constant,
        (float) $assert->fieldExists($field)->getValue(),
        sprintf('%s does not render the constant that owns it.', $field),
      );
    }
  }

  /**
   * Saving a default color stores nothing; a real choice still survives.
   *
   * `MessageColorAnalyzer::buildCss()` omits an unset color so the theme's
   * `@layer apex.tokens` declaration owns the default, but the pickers render
   * `stored ?? constant` and core's `ThemeSettingsForm::submitForm()` saves
   * every rendered value. The `error` field is the control: a handler that
   * dropped every `form__msg_*` would pass the absence assertions.
   */
  public function testSavingADefaultColorStoresNothingWhileAChoiceSurvives(): void {
    $this->drupalLogin($this->drupalCreateUser(self::ADMIN_PERMISSIONS));
    $this->drupalGet(self::FORM_PATH);
    $this->submitForm([
      'form__msg_error' => '#aa0011',
      'form__msg_warning' => MessageColorAnalyzerInterface::DEFAULT_WARNING,
      'form__msg_status' => MessageColorAnalyzerInterface::DEFAULT_STATUS,
      'form__msg_info' => MessageColorAnalyzerInterface::DEFAULT_INFO,
    ], 'Save configuration');

    $settings = $this->config('apex_theme.settings');
    $this->assertSame(
      '#aa0011',
      $settings->get('form__msg_error'),
      'An owner choice was not stored, so the picker cannot override the '
      . 'theme default at all.',
    );

    foreach (['warning', 'status', 'info'] as $type) {
      $this->assertNull(
        $settings->get('form__msg_' . $type),
        sprintf(
          'form__msg_%s was persisted at the module constant, so the theme '
          . 'default in @layer apex.tokens is unreachable again.',
          $type,
        ),
      );
    }
  }

  /**
   * A default an earlier save already stored is cleared by the next save.
   *
   * `$form_state->unsetValue()` alone cannot clear a key already stored, so
   * the handler calls `clear()`. The empty field is the owner's way to say
   * "use the theme default"; the schema keys are `nullable: true` under
   * `AtLeastOneOf: [IsNull, Regex]`.
   */
  public function testADefaultStoredByAnEarlierSaveIsClearedOnTheNextSave(): void {
    $this->config('apex_theme.settings')
      ->set('form__msg_error', MessageColorAnalyzerInterface::DEFAULT_ERROR)
      ->set('form__msg_warning', MessageColorAnalyzerInterface::DEFAULT_WARNING)
      ->set('form__msg_status', MessageColorAnalyzerInterface::DEFAULT_STATUS)
      ->set('form__msg_info', MessageColorAnalyzerInterface::DEFAULT_INFO)
      ->save();

    $this->drupalLogin($this->drupalCreateUser(self::ADMIN_PERMISSIONS));
    $this->drupalGet(self::FORM_PATH);

    // Posting the rendered constants back is the ordinary "opened the tab and
    // saved" case; `info` is emptied as the "use the theme default" gesture.
    $this->submitForm([
      'form__msg_info' => '',
    ], 'Save configuration');

    $settings = $this->config('apex_theme.settings');
    foreach (['error', 'warning', 'status', 'info'] as $type) {
      $this->assertNull(
        $settings->get('form__msg_' . $type),
        sprintf(
          'form__msg_%s survived the save, so a site that saved this tab once '
          . 'keeps overriding the theme default forever.',
          $type,
        ),
      );
    }
  }

}
