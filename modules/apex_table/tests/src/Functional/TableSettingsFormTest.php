<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_table\Functional;

use Drupal\apex\Form\ApexFormLocation;
use Drupal\apex_table\ApexTableDefaults;
use Drupal\apex_table\Feature\ApexTableFeatureProvider;
use Drupal\Tests\apex\Functional\ApexThemeBrowserTestBase;
use Drupal\Tests\apex_table\Traits\ApexTableFixtureTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * The form half: three tabs, twenty-one keys, and two toggles that reset.
 *
 * `apex_table` contributes one accordion to the theme settings form through
 * the `apex_theme_settings` event, with three vertical tabs (global, system
 * override, content override) holding its twenty-one fields.
 *
 * Each override tab is gated by one checkbox; unchecking must delete what the
 * tab wrote, because `#states` is client-side only and hidden inputs still
 * POST. Both resets are pinned through a real form submit.
 *
 * Nothing seeds these keys (`apex_theme`'s `config/install` carries no
 * `table__*` key), so "copied from global on first enable" is a property of
 * the form's `#default_value` fallbacks, asserted as such.
 *
 * Open findings are filed in the docblocks of the tests that pin them: (c) a
 * stored color the schema refuses still locks the whole form; (d) the
 * override selects cannot express the per-key inherit the resolver
 * implements.
 *
 * Harness fact: core's `WebAssert::statusMessageExists()` /
 * `::statusMessageNotExists()` match `@aria-label="Error message"`, which
 * `apex_theme`'s `status-messages.html.twig` does not emit, so the "not
 * exists" form always passes vacuously. Message assertions here use
 * `.messages--error`.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_table')]
#[RunTestsInSeparateProcesses]
final class TableSettingsFormTest extends ApexThemeBrowserTestBase {

  use ApexTableFixtureTrait;

  /**
   * {@inheritdoc}
   *
   * @var list<string>
   */
  protected static $modules = ['apex_table', 'block'];

  /**
   * The seven fields on the Global Table Style tab.
   *
   * @var list<string>
   */
  private const GLOBAL_FIELDS = [
    'table__style_value',
    'table__padding_value',
    'table__bg_odd',
    'table__bg_even',
    'table__bg_hover',
    'table__header_bg',
    'table__responsive_on',
  ];

  /**
   * The eight fields on the System Table Style tab.
   *
   * @var list<string>
   */
  private const SYSTEM_FIELDS = [
    'table__system_override_on',
    'table__system_style_value',
    'table__system_padding_value',
    'table__system_bg_odd',
    'table__system_bg_even',
    'table__system_bg_hover',
    'table__system_header_bg',
    'table__system_responsive_on',
  ];

  /**
   * The six fields on the Content Table Style tab.
   *
   * @var list<string>
   */
  private const CONTENT_FIELDS = [
    'table__content_override_on',
    'table__content_style_value',
    'table__content_padding_value',
    'table__content_bg_odd',
    'table__content_bg_even',
    'table__content_bg_hover',
  ];

  /**
   * All three tabs render, with every field on them.
   */
  public function testTheThreeTabsRenderWithEveryField(): void {
    $this->loginAsThemeAdmin();

    $assert = $this->assertSession();
    $assert->statusCodeEquals(200);
    $assert->pageTextContains('Table Styling');
    $assert->pageTextContains('Global Table Style');
    $assert->pageTextContains('System Table Style');
    $assert->pageTextContains('Content Table Style');

    foreach ([...self::GLOBAL_FIELDS, ...self::SYSTEM_FIELDS, ...self::CONTENT_FIELDS] as $field) {
      $assert->fieldExists($field);
    }
  }

  /**
   * The form and the schema declare exactly the same keys, both ways.
   *
   * Keys are typed only because `ApexConfigSchemaInfo` merges every
   * `apex_*.theme_settings` fragment into `apex_theme.settings` by naming
   * convention. A drifted field name stores untyped with nothing logged; a
   * schema key with no field is unreachable.
   */
  public function testTheFormAndTheSchemaDeclareTheSameKeys(): void {
    $schema = $this->tableSettingsSchema();
    $fields = [...self::GLOBAL_FIELDS, ...self::SYSTEM_FIELDS, ...self::CONTENT_FIELDS];

    $this->loginAsThemeAdmin();
    foreach ($fields as $field) {
      $this->assertSession()->fieldExists($field);
      $this->assertArrayHasKey($field, $schema, $field);
    }

    $this->assertSame([], array_diff(array_keys($schema), $fields));
  }

  /**
   * The feature registry is told about every key the schema declares.
   *
   * `ApexFeatureRegistry::getSettingsOwnership()` builds its exact-key map
   * from `getSettingsKeys()`, so a key missing there is owned by nobody.
   */
  public function testTheFeatureProviderDeclaresEveryKeyTheSchemaDeclares(): void {
    $declared = (new ApexTableFeatureProvider())->getSettingsKeys();

    $this->assertSame(
      [],
      array_diff(array_keys($this->tableSettingsSchema()), $declared),
    );
    $this->assertSame(
      [],
      array_diff($declared, array_keys($this->tableSettingsSchema())),
    );
  }

  /**
   * A stock install shows both overrides off and responsive scroll on.
   *
   * What a site builder sees is the subscriber's fallbacks, which must match
   * the ones `TableStyleBuilder` uses on the render path.
   */
  public function testAStockInstallShowsBothOverridesOffAndScrollOn(): void {
    $this->loginAsThemeAdmin();

    $assert = $this->assertSession();
    $assert->checkboxNotChecked('table__system_override_on');
    $assert->checkboxNotChecked('table__content_override_on');
    $assert->checkboxChecked('table__responsive_on');
    $assert->checkboxChecked('table__system_responsive_on');
    $this->assertSame('default', $assert->selectExists('table__style_value')->getValue());
    $this->assertSame('default', $assert->selectExists('table__padding_value')->getValue());
  }

  /**
   * Each override tab's fields are gated by that tab's own checkbox.
   *
   * The selector is built from `ApexFormLocation`, whose derived id makes
   * `#states` work inside vertical tabs.
   */
  public function testEachOverrideTabIsGatedByItsOwnCheckbox(): void {
    $this->loginAsThemeAdmin();
    $html = $this->getSession()->getPage()->getHtml();

    foreach ([
      'table__system_override_on',
      'table__content_override_on',
    ] as $checkbox) {
      $this->assertStringContainsString(
        ApexFormLocation::fieldNameToId($checkbox),
        $html,
        $checkbox,
      );
      $this->assertNotSame(
        [],
        $this->getSession()->getPage()->findAll(
          'css',
          '[data-drupal-states*="' . $checkbox . '"]',
        ),
        $checkbox,
      );
    }
  }

  /**
   * An override's fields offer the global values before it is enabled.
   *
   * The checkbox description promises "values are copied from global on first
   * enable". The override keys are unset here, the state before anyone has
   * saved this form; the test below covers the stored-empty state.
   */
  public function testAnOverrideOffersTheGlobalValuesBeforeItIsEnabled(): void {
    $this->setTableSettings([
      ['table__style_value', 'separated'],
      ['table__padding_value', 'comfortable'],
      ['table__bg_odd', '#123456'],
    ]);
    $this->loginAsThemeAdmin();

    $this->assertOverridesOffer('separated', 'comfortable', '#123456');

    $this->assertNull($this->storedSetting('table__system_style_value'));
    $this->assertNull($this->storedSetting('table__system_bg_odd'));
  }

  /**
   * The same promise holds once the override keys are stored as ''.
   *
   * '' is a value, so a `??` chain does not fall through it; the selects
   * would fall back to their first option instead of the global one. The
   * assertion matches the test above; only the fixture differs.
   */
  public function testAnOverrideOffersTheGlobalValuesWhenItsKeysAreStoredEmpty(): void {
    $this->setTableSettings([
      ['table__style_value', 'separated'],
      ['table__padding_value', 'comfortable'],
      ['table__bg_odd', '#123456'],
      ['table__system_style_value', ''],
      ['table__system_padding_value', ''],
      ['table__system_bg_odd', ''],
      ['table__content_style_value', ''],
      ['table__content_padding_value', ''],
      ['table__content_bg_odd', ''],
    ]);
    $this->loginAsThemeAdmin();

    $this->assertOverridesOffer('separated', 'comfortable', '#123456');

    $this->assertSame('', $this->storedSetting('table__system_style_value'));
  }

  /**
   * Ticking an override stores the global values, not each select's first.
   *
   * The two tests above, taken through a real POST. Padding is the sharpest:
   * the first option is 'compact', the opposite of the 'spacious' rendered.
   */
  public function testTickingAnOverrideStoresTheGlobalValuesItWasShowing(): void {
    $this->setTableSettings([
      ['table__style_value', 'separated'],
      ['table__padding_value', 'spacious'],
      ['table__bg_odd', '#123456'],
      ['table__content_style_value', ''],
      ['table__content_padding_value', ''],
      ['table__content_bg_odd', ''],
    ]);
    $this->loginAsThemeAdmin();
    $this->submitForm(['table__content_override_on' => TRUE], 'Save configuration');

    $this->assertSession()->elementNotExists('css', '.messages--error');
    $this->assertSame('separated', $this->storedSetting('table__content_style_value'));
    $this->assertSame('spacious', $this->storedSetting('table__content_padding_value'));
    $this->assertSame('#123456', $this->storedSetting('table__content_bg_odd'));
  }

  /**
   * Asserts both override tabs display the given global values.
   *
   * @param string $style
   *   The style value both style selects should show.
   * @param string $padding
   *   The padding value both padding selects should show.
   * @param string $color
   *   The hex both odd-row color fields should show.
   */
  private function assertOverridesOffer(string $style, string $padding, string $color): void {
    $assert = $this->assertSession();
    $this->assertSame($style, $assert->selectExists('table__system_style_value')->getValue());
    $this->assertSame($style, $assert->selectExists('table__content_style_value')->getValue());
    $this->assertSame($padding, $assert->selectExists('table__system_padding_value')->getValue());
    $this->assertSame($padding, $assert->selectExists('table__content_padding_value')->getValue());
    $this->assertSame($color, $assert->fieldExists('table__system_bg_odd')->getValue());
    $this->assertSame($color, $assert->fieldExists('table__content_bg_odd')->getValue());
  }

  /**
   * A submitted override round-trips into the stored settings.
   */
  public function testASubmittedOverrideReachesTheStoredSettings(): void {
    $this->loginAsThemeAdmin();
    $this->submitForm([
      'table__style_value' => 'bordered',
      'table__system_override_on' => TRUE,
      'table__system_style_value' => 'minimal',
      'table__system_bg_hover' => '#abcdef',
    ], 'Save configuration');

    $this->assertSession()->elementNotExists('css', '.messages--error');
    $this->assertSame('bordered', $this->storedSetting('table__style_value'));
    $this->assertTrue((bool) $this->storedSetting('table__system_override_on'));
    $this->assertSame('minimal', $this->storedSetting('table__system_style_value'));
    $this->assertSame('#abcdef', $this->storedSetting('table__system_bg_hover'));
  }

  /**
   * Unchecking the system override deletes every value it gated.
   *
   * Through a real POST: `#states` hides the fields but the browser still
   * posts them, so the submit handler must overwrite the old values. The
   * reset handler hands `$form_state` to `apex.form.settings_default_dropper`,
   * so the keys end up absent. The assertion that must never weaken is the
   * last one: the rendered answer for the system context is the global one.
   */
  public function testUncheckingTheSystemOverrideResetsEveryValueItGated(): void {
    $this->setTableSettings([
      ['table__style_value', 'separated'],
      ['table__system_override_on', TRUE],
      ['table__system_style_value', 'minimal'],
      ['table__system_padding_value', 'spacious'],
      ['table__system_bg_odd', '#111111'],
      ['table__system_bg_even', '#222222'],
      ['table__system_bg_hover', '#333333'],
      ['table__system_header_bg', '#444444'],
      ['table__system_responsive_on', FALSE],
    ]);

    $this->loginAsThemeAdmin();
    $this->submitForm(['table__system_override_on' => FALSE], 'Save configuration');

    $this->assertNull($this->storedSetting('table__system_override_on'));
    foreach ([
      'table__system_style_value',
      'table__system_padding_value',
      'table__system_bg_odd',
      'table__system_bg_even',
      'table__system_bg_hover',
      'table__system_header_bg',
      'table__system_responsive_on',
    ] as $key) {
      $this->assertNull($this->storedSetting($key), $key);
    }

    // The behavior, not the storage: with nothing stored the system context
    // must answer with the global value.
    $builder = \Drupal::service('apex_table.style_builder');
    $this->assertTrue($builder->isResponsive('apex_theme', 'system'));
    $this->assertSame(
      'separated',
      $builder->resolveSetting('apex_theme', 'system', 'style_value'),
      'A system table falls back to the global style once the override is off.',
    );
  }

  /**
   * Unchecking the content override deletes every value it gated.
   *
   * The content tab has five gated fields, not seven: no responsive checkbox
   * (raw HTML in a text field has no wrapper to scroll) and no header color.
   * The reset list has to match that shape. Keys end up absent, as in the
   * system test above.
   */
  public function testUncheckingTheContentOverrideResetsEveryValueItGated(): void {
    $this->setTableSettings([
      ['table__content_override_on', TRUE],
      ['table__content_style_value', 'bordered'],
      ['table__content_padding_value', 'compact'],
      ['table__content_bg_odd', '#555555'],
      ['table__content_bg_even', '#666666'],
      ['table__content_bg_hover', '#777777'],
    ]);

    $this->loginAsThemeAdmin();
    $this->submitForm(['table__content_override_on' => FALSE], 'Save configuration');

    $this->assertFalse((bool) $this->storedSetting('table__content_override_on'));
    foreach ([
      'table__content_style_value',
      'table__content_padding_value',
      'table__content_bg_odd',
      'table__content_bg_even',
      'table__content_bg_hover',
    ] as $key) {
      $this->assertNull($this->storedSetting($key), $key);
    }
  }

  /**
   * Turning one override off leaves the other one's values alone.
   *
   * A site builder switching off the system override must not lose the
   * content colors set on the other tab.
   */
  public function testTurningOneOverrideOffLeavesTheOtherAlone(): void {
    $this->setTableSettings([
      ['table__system_override_on', TRUE],
      ['table__system_bg_odd', '#111111'],
      ['table__content_override_on', TRUE],
      ['table__content_bg_odd', '#999999'],
    ]);

    $this->loginAsThemeAdmin();
    $this->submitForm([
      'table__system_override_on' => FALSE,
      'table__content_override_on' => TRUE,
    ], 'Save configuration');

    // The half that carries the weight: the other tab's color is still
    // stored, so neither the reset nor the drop reaches across.
    $this->assertNull($this->storedSetting('table__system_bg_odd'));
    $this->assertSame('#999999', $this->storedSetting('table__content_bg_odd'));
  }

  /**
   * The style and padding selects offer exactly the choices they should.
   *
   * Reads the choices from the schema `Choice` constraints rather than
   * retyping them, so this stays a wiring check.
   */
  public function testTheSelectsOfferExactlyTheChoicesTheSchemaAllows(): void {
    $schema = $this->tableSettingsSchema();
    $this->loginAsThemeAdmin();

    foreach ([
      'table__style_value',
      'table__padding_value',
      'table__system_style_value',
      'table__content_padding_value',
    ] as $field) {
      $choices = $schema[$field]['constraints']['Choice']['choices'] ?? [];
      $this->assertNotEmpty($choices, $field);

      foreach (array_filter($choices) as $choice) {
        $this->assertSession()->optionExists($field, $choice);
      }
    }
  }

  /**
   * Finding (d): an override tab cannot express per-key inherit.
   *
   * The resolver reads an empty override value as "not set for this context"
   * and the schema lists `''` as a legal choice for the four override
   * selects, but the form builds all six selects from two option lists with
   * no inherit entry. The only way back to "use the global padding here" is
   * to uncheck the whole tab. The assertion is written as the absence it is,
   * so it goes red when an inherit option appears.
   */
  public function testTheOverrideSelectsOfferNoInheritOption(): void {
    $schema = $this->tableSettingsSchema();
    $this->assertContains('', $schema['table__system_style_value']['constraints']['Choice']['choices']);
    $this->assertNotContains('', $schema['table__style_value']['constraints']['Choice']['choices']);

    $this->loginAsThemeAdmin();

    foreach ([
      'table__system_style_value',
      'table__system_padding_value',
      'table__content_style_value',
      'table__content_padding_value',
    ] as $field) {
      $options = array_map(
        static fn ($option): string => (string) $option->getValue(),
        $this->assertSession()->selectExists($field)->findAll('css', 'option'),
      );
      $this->assertNotContains('', $options, $field);
    }
  }

  /**
   * The form and the schema agree on a seven-character bound.
   *
   * `apex.form.color_field_builder` derives `#maxlength` from the schema's
   * `Length: 7`, beside the hex `Regex` on all eleven color keys. A longer
   * value can still arrive by config import or `drush cset` (`Config::save()`
   * casts without validating; `ApexTableFixtureTrait::setTableSettings():90-94`
   * does the same), and is refused on the next save.
   *
   * Split from the lock test below because two mechanisms are at work: core's
   * `#maxlength` refusal (`FormValidator.php:339`) is unreachable here since
   * the clamp posts seven characters, and the form is locked instead by
   * `FieldValueReporter::validateHexColor()`, the `#element_validate` every
   * color field carries (`ColorFieldBuilder:133-135`).
   */
  public function testAnOverlongStoredColorIsClampedInTheFormButNotInConfig(): void {
    $color = 'rgba(255, 255, 255, 0.5)';
    $this->setTableSettings([['table__bg_odd', $color]]);

    $this->loginAsThemeAdmin();

    // What the form shows is clamped to the schema's `Length: 7`.
    self::assertSame(
      'rgba(25',
      $this->assertSession()->fieldExists('table__bg_odd')->getValue(),
    );

    // What config stores is untouched. The unit pin
    // (`SchemaBoundResolverTest::testAnOverlongDefaultIsClamped()`) uses a
    // synthetic type, not this module's real schema wiring.
    self::assertSame($color, $this->storedSetting('table__bg_odd'));
  }

  /**
   * Finding (c), open: the whole form stays locked.
   *
   * The clamp fixes only values that truncation can repair.
   * `rgba(255, 255, 255, 0.5)` becomes `rgba(25`, seven characters and still
   * not hex, so saving an unrelated sibling field is refused. The refusing
   * mechanism is the element validator, not `#maxlength`.
   */
  public function testAStoredColorTheSchemaRefusesStillLocksTheWholeForm(): void {
    $this->setTableSettings([['table__bg_odd', 'rgba(255, 255, 255, 0.5)']]);

    $this->loginAsThemeAdmin();
    $this->submitForm(['table__style_value' => 'bordered'], 'Save configuration');

    $this->assertSession()->elementExists('css', '.messages--error');
    $this->assertSession()->pageTextContains('must be a six-digit hex color');

    // The sibling field the administrator DID edit is not stored.
    $this->assertNull($this->storedSetting('table__style_value'));
  }

  /**
   * The color fields advertise the hex pattern they are built for.
   *
   * The `pattern` attribute is the browser-side hex validation; the shared
   * `apex/admin-color-picker` library binds to the class beside it.
   */
  public function testTheColorFieldsCarryTheHexPatternAndPickerClass(): void {
    $this->loginAsThemeAdmin();

    foreach ([
      'table__bg_odd',
      'table__system_header_bg',
      'table__content_bg_hover',
    ] as $field) {
      $element = $this->assertSession()->fieldExists($field);
      $this->assertSame('^#[a-fA-F0-9]{6}$', $element->getAttribute('pattern'), $field);
      $this->assertStringContainsString(
        'apex-color-input',
        (string) $element->getAttribute('class'),
        $field,
      );
    }
  }

  /**
   * Every field on the tabs is stamped with the module that owns it.
   *
   * `data-module="apex_table"` is how the theme settings form's filtering and
   * the admin JS find a module's controls; a missing stamp breaks nothing
   * visibly, hence the assertion.
   */
  public function testEveryFieldIsStampedWithTheOwningModule(): void {
    $this->loginAsThemeAdmin();

    foreach ([...self::GLOBAL_FIELDS, ...self::SYSTEM_FIELDS, ...self::CONTENT_FIELDS] as $field) {
      $this->assertSame(
        'apex_table',
        $this->assertSession()->fieldExists($field)->getAttribute('data-module'),
        $field,
      );
    }
  }

  /**
   * A save nobody typed in stores none of the twenty-one defaults.
   *
   * Every field renders `'#default_value' => stored ?? CONSTANT`, and core's
   * `ThemeSettingsForm::submitForm()` saves every value it rendered
   * (ThemeSettingsForm.php:482-484, :533), which would persist each default
   * and give it a second owner. The four color keys need no special case:
   * apex_theme declares the `--apex-table-*` colors in `@layer apex.tokens`
   * (css/base/apex-base.css:199-202) and `buildCssVariables()` omits an
   * unset one.
   *
   * The seeding assertion is the control: a fixture that stored nothing would
   * pass the per-key loop without the drop existing.
   */
  public function testAnUnchangedSaveStoresNoneOfTheDefaults(): void {
    $this->setTableSettings(
      array_map(
        static fn (string $key, string|bool $value): array => [$key, $value],
        array_keys(ApexTableDefaults::SCHEMA_DEFAULTS),
        array_values(ApexTableDefaults::SCHEMA_DEFAULTS),
      )
    );
    $this->assertSame(
      'default',
      $this->storedSetting('table__style_value'),
      'The fixture must actually seed, or the loop below proves nothing.',
    );

    $this->loginAsThemeAdmin();
    $this->submitForm([], 'Save configuration');

    $this->assertSession()->elementNotExists('css', '.messages--error');
    $stillStored = [];
    foreach (array_keys(ApexTableDefaults::SCHEMA_DEFAULTS) as $key) {
      if ($this->storedSetting($key) !== NULL) {
        $stillStored[] = $key;
      }
    }
    $this->assertSame([], $stillStored);
  }

  /**
   * A real choice outranks the drop, on the same save that clears the rest.
   *
   * The negative half of the test above, on the same submit, so a drop that
   * simply cleared everything is caught.
   */
  public function testARealChoiceSurvivesTheSaveThatDropsTheDefaults(): void {
    $this->loginAsThemeAdmin();
    $this->submitForm([
      'table__style_value' => 'bordered',
      'table__bg_odd' => '#123456',
      'table__responsive_on' => FALSE,
    ], 'Save configuration');

    $this->assertSame('bordered', $this->storedSetting('table__style_value'));
    $this->assertSame('#123456', $this->storedSetting('table__bg_odd'));
    $this->assertFalse($this->storedSetting('table__responsive_on'));
    $this->assertNull($this->storedSetting('table__padding_value'));
    $this->assertNull($this->storedSetting('table__bg_even'));
  }

  /**
   * The system responsive choice is not compared against a flat constant.
   *
   * With the override on, `table__system_responsive_on` falls back to the
   * global `table__responsive_on` (`TableStyleBuilder::isResponsive()`). When
   * global scroll is off and system is ticked on, the submitted value equals
   * `ApexTableDefaults::RESPONSIVE` yet is a real choice, so
   * `submissionDefaults()` compares against the global value. The global-off
   * fixture is essential: with global on the two rules agree.
   */
  public function testTheSystemResponsiveChoiceSurvivesWhenGlobalScrollIsOff(): void {
    $this->loginAsThemeAdmin();
    $this->submitForm([
      'table__responsive_on' => FALSE,
      'table__system_override_on' => TRUE,
      'table__system_responsive_on' => TRUE,
    ], 'Save configuration');

    $this->assertTrue(
      $this->storedSetting('table__system_responsive_on'),
      'Ticking system scroll while global scroll is off is a real choice.',
    );

    $builder = \Drupal::service('apex_table.style_builder');
    $this->assertTrue($builder->isResponsive('apex_theme', 'system'));
    $this->assertFalse($builder->isResponsive('apex_theme', 'views'));
  }

  /**
   * And it agrees for a state only a config import can produce.
   *
   * The form and the style builder agree for everything the form can store,
   * but part on imported config: an override that is off with a stale system
   * key underneath. The renderer ignores the key, and the checkbox must show
   * what the renderer does.
   */
  public function testTheCheckboxFollowsTheRendererOnImportedConfig(): void {
    $this->setTableSettings([
      ['table__responsive_on', TRUE],
      ['table__system_override_on', FALSE],
      ['table__system_responsive_on', FALSE],
    ]);
    $this->loginAsThemeAdmin();

    $builder = \Drupal::service('apex_table.style_builder');
    $this->assertTrue(
      $builder->isResponsive('apex_theme', 'system'),
      'With the override off the system context follows global.',
    );
    $this->assertSession()->checkboxChecked('table__system_responsive_on');
  }

  /**
   * The responsive checkbox shows what the site renders, both ways.
   *
   * Both states are asserted because a checkbox hard-coded either way passes
   * one of them; the second is the case where the override is on, the system
   * key is absent and global says no.
   *
   * The second submit turns both boxes off on purpose: global off with the
   * system box still ticked is a real divergence and stores TRUE, so reaching
   * "system absent, global FALSE" means submitting both as off.
   */
  public function testTheSystemResponsiveCheckboxAgreesWithTheRenderedTable(): void {
    $this->loginAsThemeAdmin();
    $this->submitForm([
      'table__responsive_on' => TRUE,
      'table__system_override_on' => TRUE,
    ], 'Save configuration');

    $builder = \Drupal::service('apex_table.style_builder');
    $this->assertNull($this->storedSetting('table__system_responsive_on'));
    $this->assertTrue($builder->isResponsive('apex_theme', 'system'));
    $this->assertSession()->checkboxChecked('table__system_responsive_on');

    $this->submitForm([
      'table__responsive_on' => FALSE,
      'table__system_responsive_on' => FALSE,
    ], 'Save configuration');

    $this->assertNull(
      $this->storedSetting('table__system_responsive_on'),
      'Off where global is off says nothing, so nothing is stored.',
    );
    $this->assertFalse(
      $builder->isResponsive('apex_theme', 'system'),
      'With nothing stored for the system context, global has to reach it.',
    );
    $this->assertSession()->checkboxNotChecked('table__system_responsive_on');
  }

}
