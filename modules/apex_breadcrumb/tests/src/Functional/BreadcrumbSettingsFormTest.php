<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_breadcrumb\Functional;

use Drupal\apex_breadcrumb\Feature\ApexBreadcrumbFeatureProvider;
use Drupal\Tests\apex\Functional\ApexThemeBrowserTestBase;
use Drupal\Tests\apex_breadcrumb\Traits\ApexBreadcrumbFixtureTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * The form half: the two checkboxes and where they land.
 *
 * `apex_breadcrumb` has no admin route; its UI is two checkboxes that
 * `ThemeSettingsSubscriber` injects at priority 55 into the parent's
 * `apex_settings.breadcrumb.region_configuration` tab. If the parent renames
 * that path the subscriber returns silently and the feature vanishes from the
 * form, so placement is asserted as well as field names.
 *
 * Neither checkbox gates a stored sub-value (the config surface is just the
 * two booleans, see ::testTheFormTheSchemaAndTheFeatureProviderAgree), so
 * there is nothing for a toggle to reset.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_breadcrumb')]
#[RunTestsInSeparateProcesses]
final class BreadcrumbSettingsFormTest extends ApexThemeBrowserTestBase {

  use ApexBreadcrumbFixtureTrait;

  /**
   * {@inheritdoc}
   *
   * @var list<string>
   */
  protected static $modules = [
    'apex_breadcrumb',
    'block',
    'node',
  ];

  /**
   * The two checkboxes exist, on the breadcrumb region's own tab.
   *
   * The selector is two levels deep: the region's vertical-tabs wrapper
   * `edit-breadcrumb-tabs` makes the assertion mean "the breadcrumb region"
   * rather than any region's configuration pane.
   */
  public function testBothCheckboxesLandOnTheBreadcrumbRegionTab(): void {
    $this->loginAsBreadcrumbAdmin();
    $this->drupalGet(self::SETTINGS_FORM);

    // The pane selector is parent-prefixed: region panes carry an explicit
    // '#id' from ApexFormLocation::paneId($regionId, $paneKey), which core
    // mirrors into 'data-drupal-selector' (FormBuilder.php:1052).
    $tab = '[data-drupal-selector="edit-breadcrumb-tabs"] '
      . 'details[data-drupal-selector="edit-breadcrumb-region-configuration"]';
    foreach (['breadcrumb__current_page_on', 'breadcrumb__scroll_on'] as $key) {
      $this->assertSession()->elementExists(
        'css',
        $tab . ' input[name="' . $key . '"]',
      );
    }
  }

  /**
   * The checkboxes open showing what is stored, which the theme seeds ON.
   *
   * `ApexBreadcrumbDefaults` declares both FALSE; `apex_theme`'s
   * `config/install` writes both TRUE. The form reads the stored value and
   * only falls back to the constant when nothing is stored, so a seeded
   * install shows two ticked boxes — asserting the constants here instead
   * would be asserting the wrong layer.
   */
  public function testTheCheckboxesOpenShowingTheStoredValues(): void {
    $this->loginAsBreadcrumbAdmin();
    $this->drupalGet(self::SETTINGS_FORM);

    $this->assertSession()->checkboxChecked('breadcrumb__current_page_on');
    $this->assertSession()->checkboxChecked('breadcrumb__scroll_on');
  }

  /**
   * The help text does not promise taxonomy terms, because it cannot keep it.
   *
   * The other end of BreadcrumbRenderTest::testTheTaxonomyBranchIsUnreachable:
   * core's `TermBreadcrumbBuilder` (1002) outranks this builder (100), so it
   * is never consulted on a term route. The four surviving nouns are asserted
   * too, or deleting the whole sentence would pass.
   */
  public function testTheHelpTextDoesNotPromiseTaxonomyTerms(): void {
    $this->loginAsBreadcrumbAdmin();
    $this->drupalGet(self::SETTINGS_FORM);

    $page = $this->getSession()->getPage()->getContent();
    $this->assertStringContainsString(
      'Applies to nodes, users, webforms, and views pages.',
      $page,
    );
    $this->assertStringNotContainsString(
      'nodes, taxonomy terms, users',
      $page,
    );
  }

  /**
   * Current page title is offered before scrolling.
   *
   * Weights 10 and 20 in the subscriber; a tab is a shared surface, so the
   * only way to know the order held is to read it back off the page.
   */
  public function testCurrentPageIsOfferedBeforeScrolling(): void {
    $this->loginAsBreadcrumbAdmin();
    $this->drupalGet(self::SETTINGS_FORM);

    $names = [];
    foreach ($this->getSession()->getPage()->findAll('css', 'input[data-module="apex_breadcrumb"]') as $input) {
      $names[] = (string) $input->getAttribute('name');
    }

    $this->assertSame(
      ['breadcrumb__current_page_on', 'breadcrumb__scroll_on'],
      $names,
      'Both fields must be tagged with the module, and in weight order.',
    );
  }

  /**
   * Unticking both boxes persists, and the trail goes back to core's.
   *
   * The form half and the render half meet here: a stored FALSE is only
   * meaningful if the builder then declines, so the node page is re-read after
   * the save rather than trusting the config value alone.
   */
  public function testUntickingBothBoxesPersistsAndChangesThePage(): void {
    $node = $this->breadcrumbNode('Fixture node');
    $this->loginAsBreadcrumbAdmin();
    $this->drupalGet(self::SETTINGS_FORM);

    $this->submitForm([
      'breadcrumb__current_page_on' => FALSE,
      'breadcrumb__scroll_on' => FALSE,
    ], 'Save configuration');

    $this->assertFalse((bool) $this->storedSetting('breadcrumb__current_page_on'));
    $this->assertFalse((bool) $this->storedSetting('breadcrumb__scroll_on'));

    $this->drupalGet($node->toUrl());
    $this->assertNotContains('Fixture node', $this->breadcrumbTexts());
    $this->assertSame([], $this->breadcrumbStylesheets());
  }

  /**
   * Saving the form untouched leaves both settings where they were.
   *
   * A shared theme-settings form is submitted by every module's fields at
   * once; a foreign key that the submit path drops would be invisible until
   * somebody saved an unrelated tab. This is that guard.
   */
  public function testSavingTheFormUntouchedKeepsBothSettings(): void {
    $this->loginAsBreadcrumbAdmin();
    $this->drupalGet(self::SETTINGS_FORM);
    $this->submitForm([], 'Save configuration');

    $this->assertTrue((bool) $this->storedSetting('breadcrumb__current_page_on'));
    $this->assertTrue((bool) $this->storedSetting('breadcrumb__scroll_on'));
  }

  /**
   * The form, the schema and the feature provider name the same keys.
   *
   * Asserted in both directions: a key in the schema but not on the form is
   * unreachable, and a key on the form but not in the schema is dropped by
   * config export. This also establishes that the config surface is exactly
   * the two toggles.
   */
  public function testTheFormTheSchemaAndTheFeatureProviderAgree(): void {
    $this->loginAsBreadcrumbAdmin();
    $this->drupalGet(self::SETTINGS_FORM);

    $onForm = [];
    foreach ($this->getSession()->getPage()->findAll('css', 'input[data-module="apex_breadcrumb"]') as $input) {
      $onForm[] = (string) $input->getAttribute('name');
    }
    sort($onForm);

    $inSchema = array_keys($this->breadcrumbSettingsSchema());
    sort($inSchema);

    $declared = (new ApexBreadcrumbFeatureProvider())->getSettingsKeys();
    sort($declared);

    $this->assertSame($inSchema, $onForm);
    $this->assertSame($inSchema, $declared);
  }

  /**
   * Every declared library resolves.
   *
   * Drupal drops an unresolvable library silently, so a phantom entry in
   * `getLibraries()` would be a silent no-op for any consumer attaching from
   * it. The whole list is checked, not one known-bad entry.
   */
  public function testEveryDeclaredLibraryResolves(): void {
    $declared = (new ApexBreadcrumbFeatureProvider())->getLibraries();
    $discovery = $this->container->get('library.discovery');

    $this->assertSame(['apex_breadcrumb/breadcrumb-scroll'], $declared);

    foreach ($declared as $library) {
      [$extension, $name] = explode('/', $library, 2);
      $this->assertIsArray(
        $discovery->getLibraryByName($extension, $name),
        sprintf('%s is declared but defined nowhere.', $library),
      );
    }

    // Control: an undefined name returns FALSE, so the loop above is not inert.
    $this->assertFalse(
      $discovery->getLibraryByName('apex_breadcrumb', 'breadcrumb'),
    );
  }

}
