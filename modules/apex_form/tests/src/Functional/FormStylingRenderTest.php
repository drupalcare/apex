<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_form\Functional;

use Drupal\apex_form\Service\Form\FieldDisplayClassBuilderInterface;
use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\Tests\apex_form\Traits\FormSchemaTrait;
use Drupal\Tests\apex\Functional\ApexThemeBrowserTestBase;
use Drupal\Tests\apex\Traits\LadderParseOrderTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * The runtime half: one eager path, one auto-gated path, one lazy path.
 *
 * `ApexFormHooks` attaches the form-elements library on every APEX page,
 * injects five CSS custom properties only when auto mode is off, and sets
 * field classes whose library is attached from `field.html.twig`. Message
 * colors are injected regardless of auto mode. None of this is reachable from
 * a Unit test.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_form')]
#[RunTestsInSeparateProcesses]
final class FormStylingRenderTest extends ApexThemeBrowserTestBase {

  use FormSchemaTrait;
  use LadderParseOrderTrait;

  /**
   * {@inheritdoc}
   *
   * The core modules supply a configurable field for `hook_preprocess_field()`.
   *
   * @var list<string>
   */
  protected static $modules = ['apex_form', 'node', 'field'];

  /**
   * The style tag carrying the form element variable overrides.
   */
  private const ELEMENTS_TAG = 'style[data-apex-form="elements"]';

  /**
   * The style tag carrying the message colors.
   */
  private const COLORS_TAG = 'style[data-apex-form="msg-colors"]';

  /**
   * The selector the element overrides are written against.
   */
  private const ELEMENTS_SELECTOR = '.apex-page';

  /**
   * The selector the message colors are written against.
   *
   * Doubled by `MessageColorAnalyzer` to reach (0,2,0) and beat the theme's
   * single-class defaults without `!important`.
   */
  private const COLORS_SELECTOR = '.apex-page.apex-page';

  /**
   * The multi-value field this class adds to prove the field classes.
   */
  private const FIELD_NAME = 'field_apex_form_test';

  /**
   * The form-elements stylesheet ships on every APEX page.
   *
   * Attached ungated from PHP: forms can appear anywhere (search block, login,
   * exposed filter), including blocks this module cannot see.
   */
  public function testTheFormElementsStylesheetShipsOnEveryApexPage(): void {
    $this->drupalGet('<front>');

    $this->assertSession()->statusCodeEquals(200);
    $this->assertContains(
      'apex-form-elements.css',
      $this->moduleAssetFiles(),
      'The form element styling did not reach an APEX page.',
    );
  }

  /**
   * Auto mode injects no variable overrides at all.
   *
   * Asserted as an absence: on a default site the theme's fluid tokens apply
   * and no style tag is emitted. The message-color tag is absent too, because
   * the analyzer omits unset values and the theme's `@layer apex.tokens`
   * declaration is the only one in play.
   */
  public function testAutoModeInjectsNoVariableOverrides(): void {
    $this->drupalGet('<front>');

    $this->assertTrue(
      (bool) $this->config('apex_theme.settings')
        ->get('form__elements_auto_on'),
      'The fixture is not in auto mode; this assertion proves nothing.',
    );
    $this->assertSession()->elementNotExists('css', self::ELEMENTS_TAG);
    $this->assertSession()->elementNotExists('css', self::COLORS_TAG);
  }

  /**
   * Auto off injects exactly the five properties, at the schema's defaults.
   *
   * Asserts the emitted CSS against the schema file, closing the drift loop
   * FormElementsSettingsFormTest opens. The property names are an exact set:
   * they are the contract with `apex_theme`'s `apex-base.css`.
   */
  public function testAutoOffInjectsTheFivePropertiesAtSchemaDefaults(): void {
    $this->setValues(['form__elements_auto_on' => FALSE]);
    $this->drupalGet('<front>');

    $defaults = $this->formSchemaDefaults();
    $this->assertSame(
      [
        '--apex-form-border-width' => $this->length($defaults, 'border_width'),
        '--apex-form-border-style' => (string) $defaults['form__border_style'],
        '--apex-form-radius' => $this->length($defaults, 'border_radius'),
        '--apex-form-padding-x' => $this->length($defaults, 'padding_inline'),
        '--apex-form-padding-y' => $this->length($defaults, 'padding_block'),
      ],
      $this->declarations(self::ELEMENTS_TAG, self::ELEMENTS_SELECTOR),
      'The emitted CSS variables and the schema defaults have drifted.',
    );
  }

  /**
   * The message colors are not shipped when none is set.
   *
   * The theme's `@layer apex.tokens` declaration in `apex-variables.css` applies.
   * The constants survive only for the settings form, pinned against the
   * theme's CSS by `MessageColorThemeDefaultsDriftTest`.
   */
  public function testTheMessageColorsAreNotShippedWhenNoneIsSet(): void {
    $this->drupalGet('<front>');

    $this->assertSession()->elementNotExists('css', self::COLORS_TAG);
  }

  /**
   * The cascade ladder is parsed before the elements tag opens its layer.
   *
   * Drupal emits `html_head` entries before the CSS `<link>` tags, so an
   * inline `@layer apex.components { ... }` parsed alone would fix the nested
   * layer order wrongly. `ApexInlineCssInjector` emits the ladder once, in a
   * `style[data-apex-layers="ladder"]` tag at `#weight => -1000`; it must be
   * parsed before any tag that opens a layer.
   */
  public function testTheCascadeLadderIsParsedBeforeTheElementsLayer(): void {
    $this->setValues(['form__elements_auto_on' => FALSE]);
    $this->drupalGet('<front>');

    $css = $this->styleTagContents(self::ELEMENTS_TAG);
    $this->assertStringContainsString(
      '@layer apex.components{',
      $css,
      self::ELEMENTS_TAG . ': no cascade layer.',
    );

    $this->assertLadderDeclaredOnce();

    // Position in the response, not in the DOM tree: what decides the nested
    // layer order is the order the browser PARSES them, and `#weight => -1000`
    // is what puts the ladder first.
    $this->assertLadderPrecedes('data-apex-form="elements"');
  }

  /**
   * The message colors sit in a layer that outranks the theme default.
   *
   * The theme's default in `apex-variables.css` opens `@layer apex.tokens`, so the
   * site builder's values in `apex.components` win. A default left un-layered
   * would beat every layered value and make the color pickers inert.
   */
  public function testTheMessageColorsAreLayeredAndStillOutrankTheThemeDefault(): void {
    // A color must actually be SET now, or nothing is emitted at all.
    $this->setValues(['form__msg_error' => '#00ff00']);
    $this->drupalGet('<front>');

    $css = $this->styleTagContents(self::COLORS_TAG);
    $this->assertStringContainsString(
      '@layer apex.components{',
      $css,
      self::COLORS_TAG . ': the escape hatch is gone and this must now sit in '
      . 'a layer that outranks apex.tokens. Read this test docblock.',
    );
    $this->assertStringContainsString('.apex-page.apex-page{', $css);

    // The half that makes the layer choice meaningful rather than arbitrary:
    // the theme's default lives in apex.tokens, and apex.components is above
    // it on the ladder, so the owner's value still wins.
    $ladderPath = dirname(__DIR__, 5) . '/css/base/apex-layers.css';
    // Assert the path before reading it: a moved ladder would otherwise make
    // file_get_contents() return FALSE and every comparison below vacuous.
    $this->assertFileExists($ladderPath);
    $ladder = file_get_contents($ladderPath);
    $this->assertIsString($ladder);
    $tokens = strpos($ladder, 'apex.tokens');
    $components = strpos($ladder, 'apex.components');
    $this->assertIsInt($tokens);
    $this->assertIsInt($components);
    $this->assertLessThan(
      $components,
      $tokens,
      'apex.tokens is no longer declared before apex.components in the '
      . 'ladder, so the layer this test just asserted no longer outranks the '
      . "theme's default and every color picker is inert again.",
    );
  }

  /**
   * A value above the ceiling is clamped to the builder's own maximum.
   *
   * `resolveValues()` re-types the four maxima the fieldset builder passes to
   * `DimensionFieldRange::fromPx()`. Config also arrives by import, drush or
   * recipe, so the render clamp is the last word; a disagreement between the
   * two copies shows only here.
   */
  public function testAValueAboveTheCeilingIsClampedToTheBuilderMaximum(): void {
    $this->setValues([
      'form__elements_auto_on' => FALSE,
      'form__border_width_value' => 999,
      'form__border_radius_value' => 999,
      'form__padding_inline_value' => 999,
      'form__padding_block_value' => 999,
    ]);
    $this->drupalGet('<front>');

    $declarations = $this->declarations(
      self::ELEMENTS_TAG,
      self::ELEMENTS_SELECTOR,
    );
    $this->assertSame('10px', $declarations['--apex-form-border-width']);
    $this->assertSame('50px', $declarations['--apex-form-radius']);
    $this->assertSame('60px', $declarations['--apex-form-padding-x']);
    $this->assertSame('60px', $declarations['--apex-form-padding-y']);
  }

  /**
   * A rem value is clamped against the rem bound, not the px one.
   *
   * `sanitizeDimension()` uses `DimensionFieldRange::maxFor($unit)`, not
   * `maxPx`: a stored `8rem` border must be measured against 0.625rem, and
   * `(float) NULL` is `0.0` and would clamp everything to nothing.
   */
  public function testARemValueIsClampedAgainstTheRemBound(): void {
    $this->setValues([
      'form__elements_auto_on' => FALSE,
      'form__border_width_value' => 8,
      'form__border_width_unit' => 'rem',
    ]);
    $this->drupalGet('<front>');

    $this->assertSame(
      '0.625rem',
      $this->declarations(self::ELEMENTS_TAG, self::ELEMENTS_SELECTOR)['--apex-form-border-width'],
      'A rem value was measured against the px ceiling.',
    );
  }

  /**
   * Hostile config cannot escape the style tag it is written into.
   *
   * Values go through `Markup::create()` and nothing escapes them downstream.
   * The number is cast by `getFloatSetting()`; the unit is a raw string, so
   * the sanitizer's grammar is the guard and an unparseable value falls back
   * whole to the default. The border style is defended by an allowlist.
   */
  public function testHostileConfigCannotEscapeTheStyleTag(): void {
    $this->setValues([
      'form__elements_auto_on' => FALSE,
      'form__border_width_value' => '</style><script>alert(1)</script>',
      'form__border_radius_unit' => 'px}html{display:none',
      'form__padding_inline_unit' => 'vw',
      'form__border_style' => 'solid;background:url(//evil.test)',
    ]);
    $this->drupalGet('<front>');

    $declarations = $this->declarations(
      self::ELEMENTS_TAG,
      self::ELEMENTS_SELECTOR,
    );
    // The cast disarms the number, so the length still parses — as zero.
    $this->assertSame('0px', $declarations['--apex-form-border-width']);
    // An unparseable unit and a unit outside the allowlist both fall back to
    // the whole default length, not to a repaired one.
    $this->assertSame('4px', $declarations['--apex-form-radius']);
    $this->assertSame('12px', $declarations['--apex-form-padding-x']);
    $this->assertSame('solid', $declarations['--apex-form-border-style']);
    $this->assertStringNotContainsString(
      'alert(1)',
      $this->getSession()->getPage()->getContent(),
    );
  }

  /**
   * A message color outside the hex grammar is OMITTED, not substituted.
   *
   * `MessageColorAnalyzer` writes values into a `<style>` with no escaping of
   * its own, so `isValidHex()` is the whole guard. The form's HTML `pattern`
   * is client-side only and config can arrive by import, so this test writes
   * config directly. A rejected value is absent and the theme default paints.
   */
  public function testAHostileMessageColorIsOmittedAndTheGoodSiblingSurvives(): void {
    $this->setValues([
      'form__msg_error' => '#dc3545;} body {display:none',
      'form__msg_warning' => 'red',
      'form__msg_status' => '#00ff00',
    ]);
    $this->drupalGet('<front>');

    $declarations = $this->declarations(
      self::COLORS_TAG,
      self::COLORS_SELECTOR,
    );
    $this->assertArrayNotHasKey(
      '--apex-msg-error',
      $declarations,
      'A rejected value was still declared. Substituting the constant here is '
      . "what made the theme's own default unreachable.",
    );
    $this->assertArrayNotHasKey('--apex-msg-warning', $declarations);
    // The control, and the reason the two assertions above mean something: a
    // buildCss() that returned '' for everything would satisfy them entirely.
    $this->assertSame('#00ff00', $declarations['--apex-msg-status']);
    $this->assertStringNotContainsString(
      'display:none',
      $this->styleTagContents(self::COLORS_TAG),
    );
  }

  /**
   * A rendered field carries the APEX classes and lazy-loads their stylesheet.
   *
   * `preprocessField()` sets classes plus an `apex_modules.apex_form` flag
   * that `field.html.twig` reads to `attach_library()`; both halves need a
   * real page.
   */
  public function testARenderedFieldCarriesTheClassesAndItsStylesheet(): void {
    $this->createFieldFixture();
    $this->drupalGet('node/1');

    $assert = $this->assertSession();
    $assert->statusCodeEquals(200);
    $selector = '.' . FieldDisplayClassBuilderInterface::CLASS_PREFIX;
    $assert->elementExists('css', $selector);
    $assert->elementExists(
      'css',
      $selector . '.' . FieldDisplayClassBuilderInterface::CLASS_TEXT_PLAIN,
    );
    $assert->elementExists(
      'css',
      $selector . '.' . FieldDisplayClassBuilderInterface::CLASS_LABEL_ABOVE,
    );
    $this->assertContains(
      'apex-form-field-display.css',
      $this->moduleAssetFiles(),
      'The field-display stylesheet did not reach a page that has fields.',
    );
  }

  /**
   * The inline list decides items direction, and the empty state is a branch.
   *
   * An empty list must stack. `ThemeSettingsSubscriber` treats a non-array as
   * first install and checks all eight boxes while `preprocessField()` inlines
   * nothing; they agree only because `apex_theme.settings.yml` seeds the
   * eight, which the form test pins.
   *
   * @see \Drupal\Tests\apex_form\Functional\FormElementsSettingsFormTest::testTheSeededListMatchesEveryOptionTheFormOffers()
   */
  public function testTheInlineListDecidesTheItemsDirection(): void {
    $this->createFieldFixture();
    $assert = $this->assertSession();
    $inline = '.' . FieldDisplayClassBuilderInterface::CLASS_ITEMS_INLINE;
    $stacked = '.' . FieldDisplayClassBuilderInterface::CLASS_ITEMS_STACKED;

    // Seeded: `string` is listed, so a multi-value string field goes inline,
    // and it picks up the label-position combination class as well.
    $this->drupalGet('node/1');
    $assert->elementExists('css', $inline);
    $assert->elementExists(
      'css',
      '.' . FieldDisplayClassBuilderInterface::CLASS_LABEL_ABOVE_ITEMS_INLINE,
    );

    // Listed but not this type: the setting is consulted per field type, not
    // as an on/off switch.
    $this->setValues(['form__inline_field_types_list' => ['link']]);
    $this->drupalGet('node/1');
    $assert->elementExists('css', $stacked);
    $assert->elementNotExists('css', $inline);

    // Empty: the state a site builder reaches by unchecking every box, and the
    // one the two readers of this setting disagree about. Stacking is correct.
    $this->setValues(['form__inline_field_types_list' => []]);
    $this->drupalGet('node/1');
    $assert->elementExists('css', $stacked);
    $assert->elementNotExists('css', $inline);
  }

  /**
   * A page with no fields carries no field-display stylesheet.
   *
   * The login page is form-heavy but renders no entity field, so only the
   * eager form-elements stylesheet belongs there; both on one page
   * distinguishes "lazy" from "broken".
   */
  public function testAPageWithNoFieldsCarriesNoFieldStylesheet(): void {
    $this->drupalGet('user/login');

    $assets = $this->moduleAssetFiles();
    $this->assertContains('apex-form-elements.css', $assets);
    $this->assertNotContains(
      'apex-form-field-display.css',
      $assets,
      'The field-display stylesheet shipped to a page with no fields.',
    );
  }

  /**
   * Builds the fallback length a schema default describes.
   *
   * @param array<string, mixed> $defaults
   *   The decoded schema defaults.
   * @param string $name
   *   The setting base name, without the `form__` prefix or the suffix.
   *
   * @return string
   *   The value and unit concatenated, as the module emits them.
   */
  private function length(array $defaults, string $name): string {
    $value = (float) $defaults['form__' . $name . '_value'];
    $number = $value === floor($value) ? (string) (int) $value : (string) $value;

    return $number . (string) $defaults['form__' . $name . '_unit'];
  }

  /**
   * Creates a node type with a multi-value string field, and one node.
   *
   * Multi-value, because `preprocessField()` only consults the inline list
   * when `$variables['multiple']` is TRUE.
   */
  private function createFieldFixture(): void {
    $this->drupalCreateContentType(['type' => 'page', 'name' => 'Page']);
    FieldStorageConfig::create([
      'field_name' => self::FIELD_NAME,
      'entity_type' => 'node',
      'type' => 'string',
      'cardinality' => FieldStorageConfig::CARDINALITY_UNLIMITED,
    ])->save();
    FieldConfig::create([
      'field_name' => self::FIELD_NAME,
      'entity_type' => 'node',
      'bundle' => 'page',
      'label' => 'APEX form test',
    ])->save();

    $this->container->get('entity_display.repository')
      ->getViewDisplay('node', 'page')
      ->setComponent(self::FIELD_NAME, ['type' => 'string', 'label' => 'above'])
      ->save();

    $this->drupalCreateNode([
      'type' => 'page',
      'title' => 'APEX form test node',
      self::FIELD_NAME => ['alpha', 'beta'],
    ]);
    $this->resetAll();
  }

  /**
   * Writes theme settings directly, bypassing the form.
   *
   * Bypasses the form because config can also arrive by import, drush or a
   * recipe, none of which run its validation.
   *
   * @param array<string, mixed> $values
   *   Settings keyed by their `form__*` name.
   */
  private function setValues(array $values): void {
    $settings = $this->config('apex_theme.settings');
    foreach ($values as $key => $value) {
      if (!is_string($key)) {
        continue;
      }
      $settings->set($key, $value);
    }
    $settings->save();
    $this->resetAll();
  }

  /**
   * The contents of one of the module's injected style tags.
   *
   * @param string $tag
   *   The CSS selector for the tag.
   *
   * @return string
   *   The CSS text, or the empty string if no such tag was emitted.
   */
  private function styleTagContents(string $tag): string {
    $element = $this->getSession()->getPage()->find('css', $tag);

    return $element === NULL ? '' : $element->getText();
  }

  /**
   * The custom properties one style tag declared, parsed.
   *
   * @param string $tag
   *   The CSS selector for the style tag.
   * @param string $selector
   *   The CSS selector the declarations are written against.
   *
   * @return array<string, string>
   *   Declaration values keyed by property name, in emitted order.
   */
  private function declarations(string $tag, string $selector): array {
    $css = $this->styleTagContents($tag);
    $start = strpos($css, $selector . '{');
    if ($start === FALSE) {
      return [];
    }
    $body = substr($css, $start + strlen($selector) + 1);
    $body = substr($body, 0, (int) strpos($body, '}'));

    $declarations = [];
    foreach (explode(';', $body) as $declaration) {
      $parts = explode(':', $declaration, 2);
      if (count($parts) === 2) {
        $declarations[trim($parts[0])] = trim($parts[1]);
      }
    }

    return $declarations;
  }

  /**
   * Every stylesheet basename on the page that belongs to this module.
   *
   * The library *name* never appears in the response — core renders resolved
   * asset URLs — so an attachment is asserted on the file, which is also what
   * actually has to arrive for the styling to apply.
   *
   * @return list<string>
   *   Stylesheet basenames, in document order.
   */
  private function moduleAssetFiles(): array {
    $files = [];
    $links = $this->getSession()->getPage()
      ->findAll('css', 'link[rel="stylesheet"]');
    foreach ($links as $link) {
      $url = (string) $link->getAttribute('href');
      if (str_contains($url, 'apex_form')) {
        $files[] = basename((string) parse_url($url, PHP_URL_PATH));
      }
    }

    return $files;
  }

}
