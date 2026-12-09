<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_tabs\Functional;

use Drupal\apex\Form\ApexFormLocation;
use Drupal\apex_tabs\ApexTabsDefaults;
use Drupal\apex_tabs\Feature\ApexTabsFeatureProvider;
use Drupal\Tests\apex\Functional\ApexThemeBrowserTestBase;
use Drupal\Tests\apex_tabs\Traits\ApexTabsDeclarationTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * The form half: three selects whose values are library names in disguise.
 *
 * `apex_tabs` declares no route, block or form. Its admin surface is one event
 * subscriber that appends three `select`s to the Global > System Tabs tab,
 * and the coupling fails silently: `ApexFormLocation::exists()` returns FALSE
 * and `onThemeSettingsFormAlter()` adds nothing. A renamed tab key or an
 * unregistered listener leaves a page that renders perfectly without the
 * fields.
 *
 * The stored value is half of a library name:
 * `menu-local-tasks.html.twig` calls
 * `attach_library('apex_tabs/' ~ apex_tabs_primary_style)`, so a style in
 * `#options` but not in `apex_tabs.libraries.yml` silently loads no CSS. The
 * class therefore compares the form's options against the libraries file, not
 * only the schema.
 *
 * The eight style names live in the schema's `Choice` lists, the subscriber's
 * `$styleOptions` and one library each; `ApexTabsDefaults` owns them, and
 * `testEveryStyleIsDeclaredInAllThreePlaces()` and
 * `testTheFormFallsBackToTheSchemaDefaults()` are the drift tests.
 * Alignments are `start` / `justify` / `end` in form, schema and CSS;
 * `testEveryAlignmentOptionHasACssModifier()` pins them.
 * `getFormWeight()` (55) and the subscriber's listener priority (55) are
 * unrelated numbers that happen to match, so equality is not asserted.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_tabs')]
#[RunTestsInSeparateProcesses]
final class TabsSettingsFormTest extends ApexThemeBrowserTestBase {

  use ApexTabsDeclarationTrait;

  /**
   * {@inheritdoc}
   *
   * @var list<string>
   */
  protected static $modules = ['apex_tabs'];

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
   * The two settings that name a style.
   *
   * @var list<string>
   */
  private const STYLE_KEYS = [
    'tabs__style_value',
    'tabs__secondary_style_value',
  ];

  /**
   * All three settings the subscriber renders.
   *
   * @var list<string>
   */
  private const ALL_KEYS = [
    'tabs__style_value',
    'tabs__secondary_style_value',
    'tabs__align_value',
  ];

  /**
   * All three selects render.
   *
   * `addField()` returns FALSE silently when its target tab is missing, so a
   * field that stopped rendering leaves no other trace.
   */
  public function testAllThreeSelectsRender(): void {
    $this->loginAsThemeAdmin();

    $assert = $this->assertSession();
    $assert->statusCodeEquals(200);

    foreach (self::ALL_KEYS as $key) {
      $assert->fieldExists($key);
    }
  }

  /**
   * The subscriber writes into the tab the enum names, and no other.
   *
   * `ApexFormLocation::GLOBAL_TABS` is the whole contract with the form
   * builder in `apex_theme_settings`. Asserting the field is inside that tab's
   * container, not merely on the page, distinguishes "the subscriber targeted
   * the right location" from "another module builds a field with that name".
   */
  public function testTheSelectsLandInsideTheSystemTabsTab(): void {
    $this->loginAsThemeAdmin();

    // The pane sets an explicit '#id', so the selector comes from the same
    // helper that builds it. Do not hard-code 'edit-global-tabs': that is the
    // vertical-tabs container's derived id and the pane is its descendant, so
    // the lookup would pass whichever pane the field landed in. The pane is
    // named 'system_tabs' so the two ids differ.
    $selector = ApexFormLocation::paneId('global', 'system_tabs');

    $tab = $this->getSession()->getPage()->find(
      'css',
      '[data-drupal-selector="' . $selector . '"]',
    );
    $this->assertNotNull(
      $tab,
      sprintf(
        '%s does not render; the subscriber has nothing to write into.',
        ApexFormLocation::GLOBAL_TABS->value,
      ),
    );

    foreach (self::ALL_KEYS as $key) {
      $this->assertNotNull(
        $tab->find('css', '[name="' . $key . '"]'),
        sprintf('%s landed outside its tab.', $key),
      );
    }
  }

  /**
   * Every style is declared in the form, the schema and a library.
   *
   * The third list is `apex_tabs.libraries.yml`, because the template turns
   * the stored value straight into `attach_library('apex_tabs/' ~ style)`. A
   * style with no library behind it loads no CSS: "I picked Neon and nothing
   * changed".
   */
  public function testEveryStyleIsDeclaredInAllThreePlaces(): void {
    $this->loginAsThemeAdmin();

    $libraries = $this->tabsStyleLibraryNames();
    sort($libraries);

    foreach (self::STYLE_KEYS as $key) {
      $rendered = $this->renderedOptions($key);
      sort($rendered);

      $schema = $this->tabsSchemaChoices($key);
      sort($schema);

      $this->assertSame(
        $schema,
        $rendered,
        sprintf('%s offers options its schema would reject.', $key),
      );
      $this->assertSame(
        $libraries,
        $rendered,
        sprintf('%s offers a style with no library behind it.', $key),
      );
    }
  }

  /**
   * Every alignment the form offers has a CSS modifier.
   *
   * `start` is the no-op default and ships no class (the hook emits
   * `apex-tabs--align-*` only otherwise), so the two that reach markup must
   * exist in the stylesheet.
   */
  public function testEveryAlignmentOptionHasACssModifier(): void {
    $this->loginAsThemeAdmin();

    $rendered = $this->renderedOptions('tabs__align_value');
    sort($rendered);

    $schema = $this->tabsSchemaChoices('tabs__align_value');
    sort($schema);
    $this->assertSame($schema, $rendered);

    $css = (string) file_get_contents(
      dirname(__DIR__, 3) . '/css/components/apex-tabs-align.css'
    );
    foreach ($rendered as $align) {
      if ($align === $this->tabsSchemaDefault('tabs__align_value')) {
        // The default emits no modifier at all; see ApexTabsHooks.
        $this->assertStringNotContainsString(
          '.apex-tabs--align-' . $align,
          $css,
          'The default alignment grew a modifier the hook never emits.',
        );
        continue;
      }
      $this->assertStringContainsString(
        '.apex-tabs--align-' . $align,
        $css,
        sprintf('%s is selectable but has no CSS.', $align),
      );
    }
  }

  /**
   * The form falls back to the value the schema declares.
   *
   * On a site that never saved these settings the subscriber's fallbacks
   * decide what the select shows, and the schema's `default_value` decides
   * what a config import validates against. Only this compares them.
   */
  public function testTheFormFallsBackToTheSchemaDefaults(): void {
    $this->loginAsThemeAdmin();

    foreach (self::ALL_KEYS as $key) {
      $this->assertNull(
        $this->themeSetting($key),
        sprintf('%s was already stored; the fallback is not what renders.', $key),
      );
      $field = $this->getSession()->getPage()->find(
        'css',
        '[name="' . $key . '"]',
      );
      $this->assertNotNull($field, sprintf('%s did not render.', $key));
      $this->assertSame(
        $this->tabsSchemaDefault($key),
        (string) $field->getValue(),
        sprintf('%s does not fall back to its schema default.', $key),
      );
    }
  }

  /**
   * The feature provider names exactly the settings the form renders.
   *
   * `getSettingsKeys()` is what the settings coordinator and the uninstall
   * path read, so a missed key is a value that outlives the module.
   */
  public function testTheFeatureProviderNamesExactlyTheRenderedSettings(): void {
    $this->loginAsThemeAdmin();

    $declared = (new ApexTabsFeatureProvider())->getSettingsKeys();
    sort($declared);

    $expected = self::ALL_KEYS;
    sort($expected);

    $this->assertSame($expected, $declared);

    // Sorted: only set equality matters.
    $schemaKeys = array_keys($this->tabsSchema());
    sort($schemaKeys);
    $this->assertSame(
      $declared,
      $schemaKeys,
      'The feature provider and the schema name different settings.',
    );

    foreach ($declared as $key) {
      $this->assertSession()->fieldExists($key);
    }
  }

  /**
   * The library the feature provider advertises is one the module ships.
   *
   * `getLibraries()` names `apex_tabs/base`, the one library the template
   * never attaches directly because every style depends on it.
   */
  public function testTheFeatureProviderAdvertisesALibraryThatExists(): void {
    $provider = new ApexTabsFeatureProvider();
    $this->assertSame('apex_tabs', $provider->getModuleName());

    foreach ($provider->getLibraries() as $library) {
      [$extension, $name] = explode('/', $library, 2);
      $this->assertSame('apex_tabs', $extension);
      $this->assertContains($name, $this->tabsLibraryNames());
    }
  }

  /**
   * Saved values reach theme config under their own top-level keys.
   *
   * The accordion is not `#tree`d, so the values post flat and core's theme
   * settings submit writes them.
   */
  public function testSavedValuesReachThemeConfig(): void {
    $this->loginAsThemeAdmin();

    $this->submitForm([
      'tabs__style_value' => 'pills',
      'tabs__secondary_style_value' => 'neon',
      'tabs__align_value' => 'end',
    ], 'Save configuration');

    $this->assertSession()->statusMessageContains(
      'The configuration options have been saved',
    );
    $this->assertSame('pills', $this->themeSetting('tabs__style_value'));
    $this->assertSame('neon', $this->themeSetting('tabs__secondary_style_value'));
    $this->assertSame('end', $this->themeSetting('tabs__align_value'));
  }

  /**
   * A saved value is what the form shows the next time it is opened.
   *
   * `#default_value` is read back through `ThemeSettingsProvider::
   * getSetting()`, a different path from the write, and a select that always
   * redisplays its fallback looks identical on first load.
   */
  public function testASavedValueIsWhatTheFormShowsNextTime(): void {
    $this->loginAsThemeAdmin();
    $this->submitForm([
      'tabs__style_value' => 'boxed',
      'tabs__align_value' => 'justify',
    ], 'Save configuration');

    $this->drupalGet(self::FORM_PATH);

    $this->assertSame('boxed', $this->renderedValue('tabs__style_value'));
    $this->assertSame('justify', $this->renderedValue('tabs__align_value'));
    $this->assertSame(
      $this->tabsSchemaDefault('tabs__secondary_style_value'),
      $this->renderedValue('tabs__secondary_style_value'),
      'The untouched setting moved.',
    );
  }

  /**
   * Every select is tagged with the module that built it.
   *
   * `data-module` is what the settings page's admin JavaScript filters on; a
   * field that loses it vanishes from the module filter while still rendering.
   */
  public function testEverySelectIsTaggedWithItsModule(): void {
    $this->loginAsThemeAdmin();

    foreach (self::ALL_KEYS as $key) {
      $field = $this->getSession()->getPage()->find(
        'css',
        '[name="' . $key . '"]',
      );
      $this->assertNotNull($field);
      $this->assertSame('apex_tabs', $field->getAttribute('data-module'));
    }
  }

  /**
   * Saving the defaults stores nothing; a real choice still survives.
   *
   * The three selects render `stored ?? ApexTabsDefaults::*` and core's
   * `ThemeSettingsForm::submitForm()` saves every value it rendered, so one
   * save of this tab would write all three constants into
   * `apex_theme.settings`.
   *
   * These keys are keywords that become a CSS class and a library name
   * (`ApexTabsHooks::preprocessMenuLocalTasks():66-75`), not custom
   * properties, and `apex_theme`'s `--apex-tabs-*` declarations are fed by no
   * setting here. The cost is a second owner for `ApexTabsDefaults`.
   *
   * `tabs__style_value` is the control: a handler that dropped all three keys
   * would satisfy the two absence assertions and be wrong.
   */
  public function testSavingTheDefaultsStoresNothingWhileAChoiceSurvives(): void {
    $this->loginAsThemeAdmin();

    $this->submitForm([
      'tabs__style_value' => 'pills',
      'tabs__secondary_style_value' => ApexTabsDefaults::STYLE,
      'tabs__align_value' => ApexTabsDefaults::ALIGN,
    ], 'Save configuration');

    $this->assertSame(
      'pills',
      $this->themeSetting('tabs__style_value'),
      'An owner choice was not stored, so the select cannot change the tab '
      . 'style at all.',
    );

    foreach (['tabs__secondary_style_value', 'tabs__align_value'] as $key) {
      $this->assertNull(
        $this->themeSetting($key),
        sprintf(
          '%s was persisted at the module constant, so ApexTabsDefaults is no '
          . 'longer the only owner of that keyword.',
          $key,
        ),
      );
    }
  }

  /**
   * A default an earlier save already stored is cleared by the next save.
   *
   * `$form_state->unsetValue()` alone cannot reach a key already stored, and
   * that is the state of every site that has opened this tab. Without the
   * `clear()` the test above passes and this one fails.
   *
   * Nothing is typed: the form re-renders the stored constants and posts them
   * back, the "opened the tab and pressed Save" case.
   */
  public function testDefaultsStoredByAnEarlierSaveAreClearedOnTheNextSave(): void {
    $config = $this->config('apex_theme.settings');
    foreach (ApexTabsDefaults::SCHEMA_DEFAULTS as $key => $default) {
      $config->set($key, $default);
    }
    $config->save();

    $this->loginAsThemeAdmin();
    $this->submitForm([], 'Save configuration');

    foreach (self::ALL_KEYS as $key) {
      $this->assertNull(
        $this->themeSetting($key),
        sprintf(
          '%s survived the save, so a site that saved this tab once keeps a '
          . 'second copy of the constant forever.',
          $key,
        ),
      );
    }
  }

  /**
   * The values a `select` renders, in document order.
   *
   * @param string $key
   *   The setting name.
   *
   * @return list<string>
   *   The option values.
   */
  private function renderedOptions(string $key): array {
    $options = $this->getSession()->getPage()->findAll(
      'css',
      'select[name="' . $key . '"] option',
    );
    $this->assertNotEmpty($options, sprintf('%s renders no options.', $key));

    return array_map(
      static fn ($option): string => (string) $option->getValue(),
      $options,
    );
  }

  /**
   * The value a rendered field currently holds.
   *
   * @param string $key
   *   The setting name.
   *
   * @return string
   *   The selected value.
   */
  private function renderedValue(string $key): string {
    $field = $this->getSession()->getPage()->find(
      'css',
      '[name="' . $key . '"]',
    );
    $this->assertNotNull($field, sprintf('%s did not render.', $key));

    return (string) $field->getValue();
  }

  /**
   * Logs in a theme administrator and opens the settings form.
   */
  private function loginAsThemeAdmin(): void {
    $this->drupalLogin($this->drupalCreateUser(self::ADMIN_PERMISSIONS));
    $this->drupalGet(self::FORM_PATH);
  }

  /**
   * Reads a stored theme setting, bypassing every default.
   *
   * @param string $key
   *   The setting name.
   *
   * @return mixed
   *   The stored value, or NULL when the key was never written.
   */
  private function themeSetting(string $key): mixed {
    return $this->config('apex_theme.settings')->get($key);
  }

}
