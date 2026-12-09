<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_schemes\Functional;

use Drupal\apex_schemes\Entity\ColorSchemeRule;
use Drupal\Tests\apex\Functional\ApexThemeBrowserTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * A page renders the scheme, mode and backgrounds its matching rule says.
 *
 * Scheme rules step (c): a rule's own page mode and region backgrounds reach
 * the page, through the attached stylesheet (whose library name carries the
 * mode and ground set) and `data-apex-scheme-mode`, while a page the rule
 * does not match keeps the theme's settings. The page varies on the rule's
 * condition context, and a theme setting written outside the settings form
 * (ThemeSettingsWriter, as the AI bridge does) still reaches the page: the
 * plan's P1, where a cached library kept serving the old mode.
 *
 * Functional, not Kernel: the page must render through apex_theme, whose
 * module dependencies ApexThemeBrowserTestBase installs.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_schemes')]
#[RunTestsInSeparateProcesses]
final class SchemeRulePageModeTest extends ApexThemeBrowserTestBase {

  /**
   * {@inheritdoc}
   *
   * @var list<string>
   */
  protected static $modules = ['apex_schemes', 'block'];

  /**
   * The page the rule matches.
   */
  private const RULE_PAGE = 'user/login';

  /**
   * A page it does not.
   */
  private const OTHER_PAGE = 'user/password';

  /**
   * The site's predefined scheme.
   */
  private string $siteScheme;

  /**
   * The rule's predefined scheme.
   */
  private string $ruleScheme;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->setContainerParameter('http.response.debug_cacheability_headers', TRUE);
    $this->rebuildContainer();

    $predefined = [];
    foreach ($this->container->get('apex_schemes.registry')->getAllSchemesByCategory() as $schemes) {
      foreach ($schemes as $id => $scheme) {
        if (($scheme['type'] ?? NULL) === 'predefined') {
          $predefined[] = (string) $id;
        }
      }
    }
    self::assertGreaterThanOrEqual(2, count($predefined));
    [$this->siteScheme, $this->ruleScheme] = $predefined;

    $this->config('apex_theme.settings')
      ->set('schemes__active', $this->siteScheme)
      ->set('schemes__mode', 'light')
      ->set('schemes__ground_set', 'neutral')
      ->save();

    ColorSchemeRule::create([
      'id' => 'login_dark',
      'label' => 'Login is dark',
      'status' => TRUE,
      'weight' => 0,
      'scheme_id' => $this->ruleScheme,
      'scheme_category' => 'any',
      'scheme_mode' => 'dark',
      'ground_set' => 'saturated',
      'conjunction' => 'and',
      'conditions' => [
        'request_path' => [
          'id' => 'request_path',
          'pages' => '/' . self::RULE_PAGE,
          'negate' => FALSE,
        ],
      ],
    ])->save();
  }

  /**
   * The rule's page and another page render different selections.
   */
  public function testTheRulesPageRendersTheRulesModeAndBackgrounds(): void {
    $this->drupalGet(self::RULE_PAGE);
    $this->assertPageRenders('dark', $this->ruleScheme, 'dark', 'saturated');
    $this->assertSession()->responseHeaderContains('X-Drupal-Cache-Contexts', 'url.path');

    $this->drupalGet(self::OTHER_PAGE);
    $this->assertPageRenders('light', $this->siteScheme, 'light', 'neutral');
  }

  /**
   * A mode written outside the settings form reaches the page.
   */
  public function testAModeWrittenByTheSettingsWriterReachesThePage(): void {
    $this->drupalGet(self::OTHER_PAGE);
    $this->assertPageRenders('light', $this->siteScheme, 'light', 'neutral');

    $written = $this->container->get('apex_theme_settings.settings_writer')
      ->write(['schemes__mode' => 'dark'], 'apex_theme');
    self::assertSame(['schemes__mode' => 'dark'], $written['applied']);

    $this->drupalGet(self::OTHER_PAGE);
    $this->assertPageRenders('dark', $this->siteScheme, 'dark', 'neutral');
  }

  /**
   * Switching the default theme reaches a rule without its own answers.
   *
   * Such a rule (saved before rules stored a mode) takes the default
   * theme's answers (ColorSchemeRuleInterface::resolveTheme()). The page
   * here renders in apex_theme as the admin theme, so its library cache is
   * the same before and after: only clearing library discovery on the
   * `system.theme:default` change defines the new stylesheet's library.
   */
  public function testADefaultThemeSwitchReachesARuleWithoutItsOwnAnswers(): void {
    $subtheme = 'apex_block_import_test_subtheme';
    $this->container->get('theme_installer')->install([$subtheme]);
    $this->config($subtheme . '.settings')
      ->set('schemes__active', $this->siteScheme)
      ->set('schemes__mode', 'dark')
      ->set('schemes__ground_set', 'tinted')
      ->save();
    $this->config('system.theme')->set('admin', 'apex_theme')->save();

    // No scheme_mode or ground_set: the rule borrows the default theme's.
    ColorSchemeRule::create([
      'id' => 'everywhere',
      'label' => 'Everywhere',
      'status' => TRUE,
      'weight' => 10,
      'scheme_id' => $this->ruleScheme,
      'scheme_category' => 'any',
      'conjunction' => 'and',
      'conditions' => [],
    ])->save();

    // Core renders an admin route in the admin theme only for an account
    // that may view it; without the permission the page would follow the
    // default theme and get a fresh library cache of its own.
    $this->drupalLogin($this->drupalCreateUser([
      'access administration pages',
      'view the administration theme',
    ]));
    $this->drupalGet('admin');
    $this->assertPageRenders('light', $this->ruleScheme, 'light', 'neutral');

    $this->config('system.theme')->set('default', $subtheme)->save();

    $this->drupalGet('admin');
    // Control: the page is still rendered by apex_theme, so the library
    // cache it reads is the one built before the switch.
    $path = $this->container->get('extension.list.theme')
      ->getPath('apex_theme');
    $this->assertSession()->responseContains('/' . $path . '/');
    $this->assertPageRenders('dark', $this->ruleScheme, 'dark', 'tinted');
  }

  /**
   * Asserts the page's scheme mode attribute and its scheme stylesheet.
   *
   * @param string $pageMode
   *   The expected `data-apex-scheme-mode`.
   * @param string $schemeId
   *   The scheme whose stylesheet must be linked.
   * @param string $mode
   *   The stylesheet's page mode.
   * @param string $groundSet
   *   The stylesheet's ground set.
   */
  private function assertPageRenders(string $pageMode, string $schemeId, string $mode, string $groundSet): void {
    $this->assertSession()->elementAttributeContains('css', 'html', 'data-apex-scheme-mode', $pageMode);
    // Generated files are `<category>-<id>--<mode>--<ground>--<hash>.css`.
    $this->assertSession()->elementExists(
      'xpath',
      sprintf(
        '//link[@rel="stylesheet"][contains(@href, "-%s--%s--%s--")]',
        $schemeId,
        $mode,
        $groundSet,
      ),
    );
  }

}
