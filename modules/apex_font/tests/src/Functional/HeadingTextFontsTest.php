<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_font\Functional;

use Drupal\apex_font\Service\Font\FontDataProviderInterface;
use Drupal\Tests\apex\Functional\ApexThemeBrowserTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * A global site font chosen for headings, from the form to h1-h3.
 *
 * The heading select lists the heading fonts only. A global font is chosen
 * behind the "Use a global site font for headings instead" checkbox, in its
 * own select; headingSourceSubmit() stores it in font__heading, the one
 * setting the heading slot reads (FontDataProviderInterface::SLOT_LISTS).
 * Three things can break without any schema noticing:
 *
 *   1. A list offers the wrong fonts, or the two lists mix.
 *   2. The form-only checkbox and select must store nothing of their own,
 *      and an untouched save must store nothing new.
 *   3. The page must declare the chosen global font for the heading slot and
 *      load its file once when the text uses the same font;
 *      assets/css/base/reset.css applies that variable to h1, h2 and h3.
 *
 * Expectations are read from FontDataProvider, the owner of the font lists.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_font')]
#[RunTestsInSeparateProcesses]
final class HeadingTextFontsTest extends ApexThemeBrowserTestBase {

  /**
   * {@inheritdoc}
   *
   * @var list<string>
   */
  protected static $modules = ['apex_font'];

  /**
   * The APEX theme's settings form.
   */
  private const SETTINGS_PATH = 'admin/appearance/settings/apex_theme';

  /**
   * A page rendered through the theme, for the front-end assertions.
   */
  private const PAGE = 'user/login';

  /**
   * A body font that is not in the heading list.
   *
   * Abel is also the body font with no 700 face (weights: [400]), which the
   * help text must name.
   */
  private const BODY_FONT = 'abel';

  /**
   * The form-only checkbox (ThemeSettingsSubscriber::HEADING_USE_GLOBAL).
   */
  private const USE_GLOBAL = 'heading_font_use_global';

  /**
   * The form-only select (ThemeSettingsSubscriber::HEADING_GLOBAL_FONT).
   */
  private const GLOBAL_FONT = 'heading_font_global';

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $this->drupalLogin($this->drupalCreateUser(['administer themes']));
  }

  /**
   * Each select offers its own list, and the two lists never mix.
   *
   * Also asserts the preview metadata (drupalSettings.apexFontInfo, read by
   * assets/js/admin/apex-font-preview.js by option value) has an entry for
   * every option of both selects.
   */
  public function testHeadingAndGlobalFontsAreSeparateLists(): void {
    $data = $this->container->get('apex_font.data_provider');
    $this->assertArrayHasKey(self::BODY_FONT, $data->getGlobalFonts());
    $this->assertArrayNotHasKey(self::BODY_FONT, $data->getHeadingFonts());

    $this->drupalGet(self::SETTINGS_PATH);
    $this->assertSession()->statusCodeEquals(200);
    $this->assertSession()->checkboxNotChecked(self::USE_GLOBAL);

    $heading = $this->optionValues('font__heading');
    $global = $this->optionValues(self::GLOBAL_FONT);
    $this->assertSame(
      array_merge([''], $this->optionValuesFor($data->getHeadingFonts())),
      $heading,
      'The heading select does not offer exactly the heading fonts.',
    );
    $this->assertSame(
      array_merge([''], $this->optionValuesFor($data->getGlobalFonts())),
      $global,
      'The global font select does not offer exactly the global fonts.',
    );
    $this->assertSame([''], array_values(array_intersect($heading, $global)));

    $metadata = $this->getDrupalSettings()['apexFontInfo'] ?? [];
    foreach (array_filter(array_merge($heading, $global)) as $value) {
      $this->assertArrayHasKey(
        $value,
        $metadata,
        sprintf('The admin preview has no metadata for %s.', $value),
      );
    }

    // The help text names the global font that has no bold face.
    $abel = $data->getFontDefinition(
      self::BODY_FONT,
      FontDataProviderInterface::CATEGORY_GLOBAL,
    );
    $this->assertNotContains(700, $abel['weights']);
    $this->assertSession()->pageTextContains(
      $abel['label'] . ' has no bold face',
    );
  }

  /**
   * A global font picked behind the checkbox reaches the headings.
   */
  public function testGlobalFontSavedForHeadingsReachesTheHeadings(): void {
    // Untouched save first: the value must be what it was before, and the
    // form-only controls store nothing.
    $before = $this->config('apex_theme.settings')->get('font__heading');
    $this->drupalGet(self::SETTINGS_PATH);
    $this->submitForm([], 'Save configuration');
    $this->assertSession()->statusCodeEquals(200);
    $this->assertSame(
      $before,
      $this->config('apex_theme.settings')->get('font__heading'),
      'An untouched save changed font__heading.',
    );

    // The same global font for the text and, behind the checkbox, for the
    // headings.
    $this->drupalGet(self::SETTINGS_PATH);
    $this->submitForm(
      [
        'font__global' => 'apex-' . self::BODY_FONT,
        self::USE_GLOBAL => TRUE,
        self::GLOBAL_FONT => 'apex-' . self::BODY_FONT,
      ],
      'Save configuration',
    );
    $this->assertSession()->statusCodeEquals(200);
    $stored = $this->config('apex_theme.settings');
    $this->assertSame('apex-' . self::BODY_FONT, $stored->get('font__heading'));
    $this->assertNull($stored->get(self::USE_GLOBAL), 'The checkbox was stored.');
    $this->assertNull($stored->get(self::GLOBAL_FONT), 'The form-only select was stored.');

    // The form opens with the checkbox ticked and the global font selected.
    $this->drupalGet(self::SETTINGS_PATH);
    $this->assertSession()->checkboxChecked(self::USE_GLOBAL);
    $this->assertSession()
      ->fieldValueEquals(self::GLOBAL_FONT, 'apex-' . self::BODY_FONT);
    $this->assertSession()->fieldValueEquals('font__heading', '');

    // The page loads the font file once and declares it for both slots.
    $definition = $this->container->get('apex_font.data_provider')
      ->getFontDefinition(
        self::BODY_FONT,
        FontDataProviderInterface::CATEGORY_GLOBAL,
      );
    $this->drupalGet(self::PAGE);
    $this->assertSession()->statusCodeEquals(200);

    $hrefs = [];
    foreach ($this->getSession()->getPage()->findAll('css', 'link[rel="stylesheet"]') as $link) {
      $hrefs[] = (string) $link->getAttribute('href');
    }
    $this->assertCount(
      1,
      array_keys($hrefs, $definition['google_url'], TRUE),
      'The font used for text and headings was not requested exactly once.',
    );

    $style = $this->getSession()->getPage()->find(
      'css',
      'style[data-apex-font="typography"]',
    );
    $this->assertNotNull($style, 'No typography CSS was published.');
    $this->assertStringContainsString(
      "--apex-font-heading:'" . $definition['family'] . "'",
      $style->getText(),
    );
    $this->assertStringContainsString(
      "--apex-font-global:'" . $definition['family'] . "'",
      $style->getText(),
    );

    // The variable is what h1, h2 and h3 use.
    $reset = (string) file_get_contents(
      dirname(__DIR__, 3) . '/assets/css/base/reset.css',
    );
    $this->assertMatchesRegularExpression(
      '/h1,\s*h2,\s*h3\s*\{[^}]*font-family:\s*var\(--apex-font-heading\)/',
      $reset,
    );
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
    $values = [];
    foreach ($this->assertSession()->selectExists($field)->findAll('css', 'option') as $option) {
      $values[] = (string) $option->getAttribute('value');
    }
    return $values;
  }

  /**
   * Builds the expected option values for a font list.
   *
   * @param array<string, array<string, mixed>> $fonts
   *   Fonts keyed by id.
   *
   * @return list<string>
   *   'apex-<id>' per font, in list order.
   */
  private function optionValuesFor(array $fonts): array {
    $values = [];
    foreach (array_keys($fonts) as $fontId) {
      $values[] = 'apex-' . $fontId;
    }
    return $values;
  }

}
