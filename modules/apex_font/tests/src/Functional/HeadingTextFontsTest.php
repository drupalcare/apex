<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_font\Functional;

use Drupal\apex_font\Service\Font\FontDataProviderInterface;
use Drupal\Tests\apex\Functional\ApexThemeBrowserTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * A body font chosen for headings, from the form to h1-h3.
 *
 * The heading select reads two lists (FontDataProviderInterface::SLOT_LISTS):
 * the heading fonts, then the body fonts as a "Text fonts" group. The stored
 * value keeps its format ('apex-<id>' under font__heading), so three things
 * can break without any schema noticing:
 *
 *   1. The select loses a group, or a group offers the wrong list.
 *   2. Core's select validation must accept a value inside an optgroup, and
 *      an untouched save must store nothing new.
 *   3. The page must declare the chosen body font for the heading slot;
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
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $this->drupalLogin($this->drupalCreateUser(['administer themes']));
  }

  /**
   * The heading select offers two groups, each its own list, in order.
   *
   * Also asserts the preview metadata (drupalSettings.apexFontInfo, read by
   * assets/js/admin/apex-font-preview.js by option value) has an entry for
   * every heading option, and that no value repeats: the metadata is one flat
   * map keyed by value, so a body id equal to a heading id would overwrite it.
   */
  public function testTheHeadingSelectOffersHeadingAndTextFonts(): void {
    $data = $this->container->get('apex_font.data_provider');
    $this->assertArrayHasKey(self::BODY_FONT, $data->getGlobalFonts());
    $this->assertArrayNotHasKey(self::BODY_FONT, $data->getHeadingFonts());

    $this->drupalGet(self::SETTINGS_PATH);
    $this->assertSession()->statusCodeEquals(200);
    $select = $this->assertSession()->selectExists('font__heading');

    $groups = [];
    foreach ($select->findAll('css', 'optgroup') as $optgroup) {
      $values = [];
      foreach ($optgroup->findAll('css', 'option') as $option) {
        $values[] = (string) $option->getAttribute('value');
      }
      $groups[(string) $optgroup->getAttribute('label')] = $values;
    }

    $this->assertSame(
      ['Heading fonts', 'Text fonts'],
      array_keys($groups),
      'The heading select does not offer exactly the two groups, in order.',
    );
    $this->assertSame(
      $this->optionValuesFor($data->getHeadingFonts()),
      $groups['Heading fonts'],
    );
    $this->assertSame(
      $this->optionValuesFor($data->getGlobalFonts()),
      $groups['Text fonts'],
    );

    $all = array_merge($groups['Heading fonts'], $groups['Text fonts']);
    $this->assertSame(
      $all,
      array_values(array_unique($all)),
      'A font id appears in both the heading and the body list.',
    );

    $metadata = $this->getDrupalSettings()['apexFontInfo'] ?? [];
    foreach ($all as $value) {
      $this->assertArrayHasKey(
        $value,
        $metadata,
        sprintf('The admin preview has no metadata for %s.', $value),
      );
    }

    // The help text names the body font that has no bold face.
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
   * Saving stores 'apex-<id>'; an untouched save stores nothing new.
   */
  public function testBodyFontSavedForHeadingsReachesTheHeadings(): void {
    // Untouched save first: the value must be what it was before.
    $before = $this->config('apex_theme.settings')->get('font__heading');
    $this->drupalGet(self::SETTINGS_PATH);
    $this->submitForm([], 'Save configuration');
    $this->assertSession()->statusCodeEquals(200);
    $this->assertSame(
      $before,
      $this->config('apex_theme.settings')->get('font__heading'),
      'An untouched save changed font__heading.',
    );

    // A body font chosen from the Text fonts group.
    $this->drupalGet(self::SETTINGS_PATH);
    $this->submitForm(
      ['font__heading' => 'apex-' . self::BODY_FONT],
      'Save configuration',
    );
    $this->assertSession()->statusCodeEquals(200);
    $this->assertSame(
      'apex-' . self::BODY_FONT,
      $this->config('apex_theme.settings')->get('font__heading'),
    );
    $this->drupalGet(self::SETTINGS_PATH);
    $this->assertSession()
      ->fieldValueEquals('font__heading', 'apex-' . self::BODY_FONT);

    // The page loads the body font and declares it for the heading slot.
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
    $this->assertContains(
      $definition['google_url'],
      $hrefs,
      'The page never requested the body font chosen for headings.',
    );

    $style = $this->getSession()->getPage()->find(
      'css',
      'style[data-apex-font="typography"]',
    );
    $this->assertNotNull($style, 'No typography CSS was published.');
    $this->assertStringContainsString(
      "--apex-font-heading:'" . $definition['label'] . "'",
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
