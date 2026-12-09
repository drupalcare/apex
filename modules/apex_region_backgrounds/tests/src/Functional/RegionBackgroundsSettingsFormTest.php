<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_region_backgrounds\Functional;

use Drupal\Tests\apex\Functional\ApexThemeBrowserTestBase;
use Drupal\Tests\apex_region_backgrounds\Traits\ApexRegionBackgroundsFixtureTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * The form half: what a site builder can reach, and what a submit stores.
 *
 * This module claims eighteen regions and twelve controls each, but does not
 * own the accordions they live in. `ThemeSettingsSubscriber` fills a
 * "Backgrounds" tab into a region accordion the parent `apex_theme_settings`
 * built, and skips any region not present in the form. Under `apex_theme` an
 * accordion exists only once the region has enabled blocks, so on a stock
 * install seven of the eighteen tabs do not exist (`highlight`, `hero`,
 * `top_container`, `breadcrumb`, `content_below`, `bottom_container`,
 * `footer_container`). Their stored values keep painting regardless, since
 * this module reads config, not the form.
 *
 * `overlay_login` is the deliberate hole in the roster (the Login Overlay block
 * owns those pixels). `RegionRosterDriftTest` pins the region lists to each
 * other and to `apex.regions.yml`, but only the rendered form can show it has
 * no tab even when the region is full, because
 * `ThemeSettingsSubscriber::buildFormFields()` unsets a placeholder the parent
 * built.
 *
 * Unchecking the gradient checkbox deletes the values it gates
 * (`testUncheckingTheGradientToggleDeletesItsValues()`, rule 27a).
 *
 * Open defect, pinned as it behaves today so a decision either way shows as
 * a failure:
 * - The image-detail controls render with no image uploaded, although the
 *   `RegionBackgroundFormBuilder` class docblock says they are conditional.
 *   The code comment and the code agree that they are always visible.
 *
 * Number fields declare no `#element_validate`, so they receive core's
 * `validateNumber` and their `#max` is real; `apex_typography` loses the bound
 * by overriding the callback.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_region_backgrounds')]
#[RunTestsInSeparateProcesses]
final class RegionBackgroundsSettingsFormTest extends ApexThemeBrowserTestBase {

  use ApexRegionBackgroundsFixtureTrait;

  /**
   * {@inheritdoc}
   *
   * @var list<string>
   */
  protected static $modules = ['apex_region_backgrounds', 'block'];

  /**
   * A region whose accordion apex_theme's default blocks already build.
   */
  private const SERVED_REGION = 'header';

  /**
   * A region with no default blocks, so no accordion until one is placed.
   */
  private const EMPTY_REGION = 'hero';

  /**
   * The one region deliberately subtracted from the roster.
   */
  private const EXCLUDED_REGION = 'overlay_login';

  /**
   * A tab exists only once its region has blocks, and then it is complete.
   *
   * Asserted causally: `hero` has no default block, so none of its twelve
   * controls is on the page; place one and all twelve appear.
   */
  public function testABackgroundsTabAppearsWithItsRegionsFirstBlock(): void {
    $this->loginAsThemeAdmin();
    $assert = $this->assertSession();
    $assert->statusCodeEquals(200);

    foreach ($this->declaredProperties() as $property) {
      $this->assertPropertyControl(self::EMPTY_REGION, $property, FALSE);
    }

    $this->placeRegionBlock(self::EMPTY_REGION, 'probe_hero');
    $this->loginAsThemeAdmin();

    foreach ($this->declaredProperties() as $property) {
      $this->assertPropertyControl(self::EMPTY_REGION, $property, TRUE);
    }
  }

  /**
   * Every property the schema hook declares has a control on a served region.
   *
   * The property list is read from the schema hook, so a setting added there
   * without a form control fails here.
   */
  public function testEveryDeclaredPropertyHasAControl(): void {
    $this->loginAsThemeAdmin();

    $properties = $this->declaredProperties();
    $this->assertNotEmpty($properties);

    foreach ($properties as $property) {
      $this->assertPropertyControl(self::SERVED_REGION, $property, TRUE);
    }
  }

  /**
   * The excluded region gets no tab even when it is full of blocks.
   *
   * `overlay_login` is the roster's one sanctioned hole: the parent builds a
   * placeholder for it and the subscriber unsets it. Its sibling
   * `overlay_search` is asserted in the same request so the test cannot pass
   * by the form having failed to build.
   */
  public function testTheExcludedRegionHasNoTabEvenWithBlocks(): void {
    $this->placeRegionBlock(self::EXCLUDED_REGION, 'probe_overlay_login');
    $this->placeRegionBlock('overlay_search', 'probe_overlay_search');
    $this->loginAsThemeAdmin();

    foreach ($this->declaredProperties() as $property) {
      $this->assertPropertyControl(self::EXCLUDED_REGION, $property, FALSE);
      $this->assertPropertyControl('overlay_search', $property, TRUE);
    }
  }

  /**
   * A submitted color and opacity reach config under the flat keys.
   */
  public function testSubmittingAColorStoresTheFlatKeys(): void {
    $this->loginAsThemeAdmin();

    $this->submitForm([
      $this->settingKey(self::SERVED_REGION, 'color_hex') => '#123456',
      $this->settingKey(self::SERVED_REGION, 'color_opacity') => 60,
    ], 'Save configuration');

    $this->assertSession()->statusCodeEquals(200);
    $this->assertSame(
      '#123456',
      $this->storedSetting(
        $this->settingKey(self::SERVED_REGION, 'color_hex'),
      ),
    );
    $this->assertSame(
      60,
      $this->storedSetting(
        $this->settingKey(self::SERVED_REGION, 'color_opacity'),
      ),
    );
  }

  /**
   * The opacity ceiling is enforced on the server, not only in the browser.
   *
   * The number elements declare no `#element_validate`, so `FormBuilder::
   * doBuildForm()`'s `$element += $info` merge gives them `Number::getInfo()`'s
   * `validateNumber` and their `#max` is real.
   */
  public function testTheOpacityCeilingIsEnforcedServerSide(): void {
    $key = $this->settingKey(self::SERVED_REGION, 'color_opacity');
    $this->loginAsThemeAdmin();

    $this->submitForm([$key => 999], 'Save configuration');

    $this->assertSession()->statusCodeEquals(200);
    $this->assertSession()->pageTextContains('Opacity (%)');
    $this->assertNull(
      $this->storedSetting($key),
      'A value above #max was stored despite failing validation.',
    );
  }

  /**
   * The gradient angle has its own, wider ceiling and it is also real.
   *
   * The toggle is ticked: with it off, the angle is reset (rule 27a).
   */
  public function testTheGradientAngleAcceptsItsFullRange(): void {
    $key = $this->settingKey(self::SERVED_REGION, 'gradient_angle');
    $this->loginAsThemeAdmin();

    $this->submitForm([
      $this->settingKey(self::SERVED_REGION, 'gradient_on') => TRUE,
      $key => 315,
    ], 'Save configuration');

    $this->assertSame(315, $this->storedSetting($key));
  }

  /**
   * The hex check runs on the server.
   *
   * The HTML `pattern` attribute is browser-side only; an invalid value must
   * be refused and nothing written.
   */
  public function testAnInvalidHexIsRefusedOnTheServer(): void {
    $key = $this->settingKey(self::SERVED_REGION, 'color_hex');
    $this->loginAsThemeAdmin();

    $this->submitForm([$key => 'notahex'], 'Save configuration');

    $this->assertSession()
      ->statusMessageContains('must be a six-digit hex color such as #1a2b3c');
    $this->assertNotSame(
      'notahex',
      $this->storedSetting($key),
      'A rejected form must not write anything.',
    );
  }

  /**
   * Unchecking the gradient toggle deletes the values it gates (rule 27a).
   *
   * `#states` only hides the second stop, its opacity and the angle; they
   * still post. Without a reset they stay stored and re-checking the box
   * restores the old gradient. The solid color is not gated and survives.
   */
  public function testUncheckingTheGradientToggleDeletesItsValues(): void {
    $region = self::SERVED_REGION;
    $gated = [
      $this->settingKey($region, 'gradient_color_2'),
      $this->settingKey($region, 'gradient_opacity_2'),
      $this->settingKey($region, 'gradient_angle'),
    ];
    $this->loginAsThemeAdmin();

    $this->submitForm([
      $this->settingKey($region, 'gradient_on') => TRUE,
      $this->settingKey($region, 'color_hex') => '#112233',
      $this->settingKey($region, 'gradient_color_2') => '#445566',
      $this->settingKey($region, 'gradient_opacity_2') => 40,
      $this->settingKey($region, 'gradient_angle') => 45,
    ], 'Save configuration');

    $raw = $this->rawSettings();
    $this->assertTrue((bool) $raw[$this->settingKey($region, 'gradient_on')]);
    foreach ($gated as $key) {
      $this->assertArrayHasKey($key, $raw, $key . ' was not stored at all.');
    }

    $this->drupalGet(self::SETTINGS_FORM);
    $this->submitForm([
      $this->settingKey($region, 'gradient_on') => FALSE,
    ], 'Save configuration');

    $raw = $this->rawSettings();
    $this->assertFalse(
      (bool) $raw[$this->settingKey($region, 'gradient_on')],
      'The toggle itself did not go off.',
    );
    foreach ($gated as $key) {
      $this->assertArrayNotHasKey(
        $key,
        $raw,
        sprintf('%s is still stored behind the unchecked gradient toggle.', $key),
      );
    }
    $this->assertSame(
      '#112233',
      $raw[$this->settingKey($region, 'color_hex')],
      'The solid color is not gated by the toggle and must survive.',
    );
  }

  /**
   * The image-detail controls render with no image uploaded (open defect).
   *
   * Size / position / repeat / blend should be hidden without an image. All
   * five render on a stock install, unlike the conditional `_remove` checkbox.
   */
  public function testTheImageDetailControlsRenderWithNoImage(): void {
    $this->loginAsThemeAdmin();

    $assert = $this->assertSession();
    $details = [
      'image_size',
      'image_repeat',
      'blend_mode',
      'image_position_x',
      'image_position_y',
    ];
    foreach ($details as $property) {
      $assert->fieldExists($this->settingKey(self::SERVED_REGION, $property));
    }
    $this->assertSame(
      '',
      (string) $this->storedSetting(
        $this->settingKey(self::SERVED_REGION, 'image_file_uri'),
      ),
      'The fixture already has an image, so this proves nothing.',
    );
  }

  /**
   * The remove checkbox and the tab marker appear only once an image is stored.
   *
   * Both derive from the stored URI through conditional rendering rather than
   * `#states`, so a non-JS request is enough.
   */
  public function testTheRemoveControlAppearsOnlyWithAStoredImage(): void {
    $uriKey = $this->settingKey(self::SERVED_REGION, 'image_file_uri');
    $removeKey = $uriKey . '_remove';

    $this->loginAsThemeAdmin();
    $this->assertSession()->fieldNotExists($removeKey);

    $this->setBackgroundSettings([
      [$uriKey, 'public://apex-region-backgrounds/header/probe.png'],
    ]);
    $this->drupalGet(self::SETTINGS_FORM);

    $this->assertSession()->fieldExists($removeKey);
    $this->assertSession()->pageTextContains('Backgrounds ●');
  }

  /**
   * The stored URI is never rendered, not even as a hidden input.
   *
   * The roster loops assert this for a region with no image; this asserts it
   * for a region with a URI in config, where a hidden input would leak.
   *
   * Absence is the whole fix: core starts form values empty
   * (`FormBuilder::processForm()`, FormBuilder.php:575) and populates them only
   * from declared elements' `#parents` (FormBuilder.php:1381-1384), so a POST
   * key with no element cannot reach {theme}.settings.
   */
  public function testTheStoredUriIsNeverRenderedAsAField(): void {
    $uriKey = $this->settingKey(self::SERVED_REGION, 'image_file_uri');

    $this->setBackgroundSettings([
      [$uriKey, 'public://apex-region-backgrounds/header/probe.png'],
    ]);
    $this->loginAsThemeAdmin();

    // The marker proves the region holds the image, so an absent input is not
    // an absent region.
    $this->assertSession()->pageTextContains('Backgrounds ●');
    $this->assertSession()->hiddenFieldNotExists($uriKey);
    $this->assertSession()->fieldNotExists($uriKey);
  }

  /**
   * The upload element posts under core's `files[]` namespace, not its own key.
   *
   * This is why `processImageUploads()` reads the element from
   * `$form[...]['bg_image_wrapper'][$uploadKey]` instead of form state: a
   * `#type => file` element's data never arrives under `#parents`.
   */
  public function testTheUploadElementPostsUnderTheFilesNamespace(): void {
    $uploadKey = $this->settingKey(self::SERVED_REGION, 'image_file_uri')
      . '_upload';

    $this->loginAsThemeAdmin();

    $this->assertSession()->fieldNotExists($uploadKey);
    $this->assertSession()->fieldExists('files[' . $uploadKey . ']');
  }

  /**
   * Asserts one declared property's presence, whatever kind of input it is.
   *
   * Eleven of the twelve declared properties are controls. `image_file_uri` is
   * server state written by the upload handler, so its assertion ignores
   * `$expected` and asserts absence in every case. Dispatching here keeps the
   * roster loops sweeping all twelve.
   *
   * @param string $regionId
   *   The region machine name.
   * @param string $property
   *   The property suffix.
   * @param bool $expected
   *   Whether the input should be on the page.
   */
  private function assertPropertyControl(
    string $regionId,
    string $property,
    bool $expected,
  ): void {
    $assert = $this->assertSession();
    $name = $this->settingKey($regionId, $property);

    if ($property === 'image_file_uri') {
      $assert->hiddenFieldNotExists($name);
      $assert->fieldNotExists($name);
      return;
    }

    $expected ? $assert->fieldExists($name) : $assert->fieldNotExists($name);
  }

  /**
   * The twelve property names this module declares in its schema hook.
   *
   * Read from the hook class so the form assertions track the schema.
   *
   * @return list<string>
   *   The property suffixes.
   */
  private function declaredProperties(): array {
    $fields = (new \ReflectionClass(
      'Drupal\apex_region_backgrounds\Hook\ApexRegionBackgroundsConfigSchema'
    ))->getConstant('FIELDS');
    $this->assertIsArray($fields);

    return array_keys($fields);
  }

  /**
   * Returns the stored theme settings exactly as saved, bypassing get().
   *
   * `Config::get()` cannot tell an absent key from a stored NULL, so a reset
   * is proved against the raw data.
   *
   * @return array<string, mixed>
   *   The raw `apex_theme.settings` data.
   */
  private function rawSettings(): array {
    $factory = $this->container->get('config.factory');
    $factory->reset('apex_theme.settings');

    return $factory->get('apex_theme.settings')->getRawData();
  }

  /**
   * Builds the flat setting key for a region / property pair.
   *
   * @param string $regionId
   *   The region machine name.
   * @param string $property
   *   The property suffix.
   *
   * @return string
   *   The full setting key.
   */
  private function settingKey(string $regionId, string $property): string {
    return 'region_backgrounds__' . $regionId . '__' . $property;
  }

}
