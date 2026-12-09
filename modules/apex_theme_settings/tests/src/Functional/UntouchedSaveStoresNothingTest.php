<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_theme_settings\Functional;

use Drupal\Tests\apex\Functional\ApexThemeBrowserTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * An untouched save of the APEX theme-settings form stores nothing new.
 *
 * Core's ThemeSettingsForm::submitForm() writes every value the form rendered
 * (core/modules/system/src/Form/ThemeSettingsForm.php:533). APEX fields
 * render `stored ?? DEFAULT`, so one save of an untouched form copies each
 * module's defaults into apex_theme.settings. From then on a later change to
 * a module's default never reaches the site, and each fact has two owners.
 * SettingsDefaultDropper is the cure; this harness is what proves, suite-wide,
 * which modules still lack it.
 *
 * THREE CLAIMS, run for the stock form and again with the preloader switched
 * on (its fields only render then):
 *   - H1: the save adds no key to apex_theme.settings.
 *   - H1b: every key stored after the save has a schema entry.
 *   - H2: the front page renders the same before and after the save.
 *
 * THE ROSTERS MAY ONLY SHRINK, AND THEY ARE CHECKED BOTH WAYS. A key that
 * starts leaking fails by name; so does a roster entry that no longer leaks,
 * so the fix that cures it must also delete it here. The rosters were filled
 * from a measured run at the commit that added this file, not by hand.
 *
 * Every suite module is installed, read from the filesystem at run time, so a
 * new module joins the harness without an edit here. NOT_INSTALLED names the
 * exceptions and why.
 *
 * The admin holds `administer themes` only: no `administer filters` (see
 * apex_preloader's forced text format) and no `administer apex code
 * injection` (the injector leak is what an account without it can cause).
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_theme_settings')]
#[RunTestsInSeparateProcesses]
final class UntouchedSaveStoresNothingTest extends ApexThemeBrowserTestBase {

  /**
   * The APEX theme settings form.
   */
  private const SETTINGS_PATH = 'admin/appearance/settings/apex_theme';

  /**
   * The config object the form saves.
   */
  private const CONFIG_NAME = 'apex_theme.settings';

  /**
   * Suite modules this harness does not install, with the reason.
   *
   * @var array<string, string>
   */
  private const NOT_INSTALLED = [
    'apex_ai_bridge' => 'requires the contrib ai module',
    'apex_theme_test_kit' => 'fixture content; never auto-installed',
    'apex_widgets' => 'requires contrib paragraphs; another lane owns it',
    'apex_patterns' => 'requires paragraphs_bundles_apex; another lane owns it',
  ];

  /**
   * Keys an untouched save still adds, by owning module. May only shrink.
   *
   * Measured 2026-10-10 at HEAD a89793c6: 262 keys on the stock form (258
   * defaults in 16 modules, plus css_inline_content, css_dynamic_content,
   * js_dynamic_content and unavailable), and 29 more `preloader__` keys with
   * the preloader on. apex_preloader's keys are expected only in that run.
   * The three injector textareas left the roster with the B2 security fix,
   * and apex_search's `unavailable` with the B2 markup fix. apex_a11y,
   * apex_animation and apex_block left with B4's first group (the dropper),
   * and apex_comment and apex_toast with B4 group 1a, apex_share and
   * apex_style with B4 group 2, and apex_performance and apex_width with B4
   * group 3.
   *
   * @var array<string, list<string>>
   */
  private const KNOWN_OFFENDERS = [
    'apex_display' => [
      'display__clickable_images_on',
      'display__file_extensions_on',
    ],
    'apex_font' => [
      'font__site_name_local_on',
      'font__special_local_on',
      'font__title_local_on',
    ],
    'apex_form' => [
      'form__float_label_on',
    ],
    'apex_injector' => [
      'injector__css_dynamic_on',
      'injector__css_inline_on',
      'injector__js_dynamic_on',
    ],
    'apex_layout_builder' => [
      'layout_builder__2col_collapse_breakpoint',
      'layout_builder__3col_collapse_breakpoint',
      'layout_builder__4col_collapse_breakpoint',
    ],
    'apex_preloader' => [
      'preloader__animation',
      'preloader__background_color',
      'preloader__background_gradient_from',
      'preloader__background_gradient_to',
      'preloader__background_image_url',
      'preloader__background_opacity_value',
      'preloader__background_type',
      'preloader__disable_authenticated_on',
      'preloader__force_show_30s_on',
      'preloader__hide_below_width_value',
      'preloader__hide_on',
      'preloader__logo_height_value',
      'preloader__logo_opacity_value',
      'preloader__logo_url',
      'preloader__logo_use_default_on',
      'preloader__logo_width_value',
      'preloader__max_display_time_value',
      'preloader__message',
      'preloader__message_format',
      'preloader__min_display_time_value',
      'preloader__path_rules',
      'preloader__progress',
      'preloader__progress_position',
      'preloader__spinner_color',
      'preloader__style',
      'preloader__text_font_size_value',
      'preloader__text_text',
      'preloader__transition',
      'preloader__visibility',
    ],
    'apex_region_backgrounds' => [
      'region_backgrounds__apex_page__blend_mode',
      'region_backgrounds__apex_page__color_hex',
      'region_backgrounds__apex_page__color_opacity',
      'region_backgrounds__apex_page__gradient_on',
      'region_backgrounds__apex_page__image_position_x',
      'region_backgrounds__apex_page__image_position_y',
      'region_backgrounds__apex_page__image_repeat',
      'region_backgrounds__apex_page__image_size',
      'region_backgrounds__breadcrumb__blend_mode',
      'region_backgrounds__breadcrumb__color_hex',
      'region_backgrounds__breadcrumb__color_opacity',
      'region_backgrounds__breadcrumb__gradient_on',
      'region_backgrounds__breadcrumb__image_position_x',
      'region_backgrounds__breadcrumb__image_position_y',
      'region_backgrounds__breadcrumb__image_repeat',
      'region_backgrounds__breadcrumb__image_size',
      'region_backgrounds__content_above__blend_mode',
      'region_backgrounds__content_above__color_hex',
      'region_backgrounds__content_above__color_opacity',
      'region_backgrounds__content_above__gradient_on',
      'region_backgrounds__content_above__image_position_x',
      'region_backgrounds__content_above__image_position_y',
      'region_backgrounds__content_above__image_repeat',
      'region_backgrounds__content_above__image_size',
      'region_backgrounds__copyright__blend_mode',
      'region_backgrounds__copyright__color_hex',
      'region_backgrounds__copyright__color_opacity',
      'region_backgrounds__copyright__gradient_on',
      'region_backgrounds__copyright__image_position_x',
      'region_backgrounds__copyright__image_position_y',
      'region_backgrounds__copyright__image_repeat',
      'region_backgrounds__copyright__image_size',
      'region_backgrounds__header__blend_mode',
      'region_backgrounds__header__color_hex',
      'region_backgrounds__header__color_opacity',
      'region_backgrounds__header__gradient_on',
      'region_backgrounds__header__image_position_x',
      'region_backgrounds__header__image_position_y',
      'region_backgrounds__header__image_repeat',
      'region_backgrounds__header__image_size',
      'region_backgrounds__main_container__blend_mode',
      'region_backgrounds__main_container__color_hex',
      'region_backgrounds__main_container__color_opacity',
      'region_backgrounds__main_container__gradient_on',
      'region_backgrounds__main_container__image_position_x',
      'region_backgrounds__main_container__image_position_y',
      'region_backgrounds__main_container__image_repeat',
      'region_backgrounds__main_container__image_size',
      'region_backgrounds__messages__blend_mode',
      'region_backgrounds__messages__color_hex',
      'region_backgrounds__messages__color_opacity',
      'region_backgrounds__messages__gradient_on',
      'region_backgrounds__messages__image_position_x',
      'region_backgrounds__messages__image_position_y',
      'region_backgrounds__messages__image_repeat',
      'region_backgrounds__messages__image_size',
      'region_backgrounds__nav_footer__blend_mode',
      'region_backgrounds__nav_footer__color_hex',
      'region_backgrounds__nav_footer__color_opacity',
      'region_backgrounds__nav_footer__gradient_on',
      'region_backgrounds__nav_footer__image_position_x',
      'region_backgrounds__nav_footer__image_position_y',
      'region_backgrounds__nav_footer__image_repeat',
      'region_backgrounds__nav_footer__image_size',
      'region_backgrounds__nav_primary__blend_mode',
      'region_backgrounds__nav_primary__color_hex',
      'region_backgrounds__nav_primary__color_opacity',
      'region_backgrounds__nav_primary__gradient_on',
      'region_backgrounds__nav_primary__image_position_x',
      'region_backgrounds__nav_primary__image_position_y',
      'region_backgrounds__nav_primary__image_repeat',
      'region_backgrounds__nav_primary__image_size',
      'region_backgrounds__overlay_search__blend_mode',
      'region_backgrounds__overlay_search__color_hex',
      'region_backgrounds__overlay_search__color_opacity',
      'region_backgrounds__overlay_search__gradient_on',
      'region_backgrounds__overlay_search__image_position_x',
      'region_backgrounds__overlay_search__image_position_y',
      'region_backgrounds__overlay_search__image_repeat',
      'region_backgrounds__overlay_search__image_size',
      'region_backgrounds__title__blend_mode',
      'region_backgrounds__title__color_hex',
      'region_backgrounds__title__color_opacity',
      'region_backgrounds__title__gradient_on',
      'region_backgrounds__title__image_position_x',
      'region_backgrounds__title__image_position_y',
      'region_backgrounds__title__image_repeat',
      'region_backgrounds__title__image_size',
    ],
    'apex_schemes' => [
      'schemes__ground_set',
    ],
  ];

  /**
   * Keys stored after the save that have no schema entry. May only shrink.
   *
   * Empty since B2: the injector's three textareas left with the security
   * fix, and apex_search's `unavailable` message with its move from an
   * input-taking `item` to plain markup.
   *
   * @var list<string>
   */
  private const KNOWN_UNSCHEMAED = [];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    \Drupal::service('module_installer')->install($this->suiteModules());
    $this->rebuildAll();
  }

  /**
   * The stock form: an untouched save adds nothing and changes no page.
   */
  public function testUntouchedStockSaveStoresNothing(): void {
    $this->assertUntouchedSaveStoresNothing(FALSE);
  }

  /**
   * The preloader's fields render only when it is on; they must not leak.
   */
  public function testUntouchedSaveWithPreloaderOnStoresNothing(): void {
    $this->config(self::CONFIG_NAME)->set('preloader__on', TRUE)->save();
    $this->assertUntouchedSaveStoresNothing(TRUE);
  }

  /**
   * Saves the untouched form as a theme admin and checks H1, H1b and H2.
   *
   * @param bool $preloaderOn
   *   Whether the preloader was switched on before the save.
   */
  private function assertUntouchedSaveStoresNothing(bool $preloaderOn): void {
    $pageBefore = $this->renderedFrontPage();
    $keysBefore = $this->storedKeys();

    $this->drupalLogin($this->drupalCreateUser(['administer themes']));
    $this->drupalGet(self::SETTINGS_PATH);
    $this->assertSession()->statusCodeEquals(200);
    $this->submitForm([], 'Save configuration');
    $this->assertSession()->statusCodeEquals(200);
    // Control: a save that failed validation stores nothing and would pass
    // H1 for the wrong reason.
    $this->assertSession()
      ->pageTextContains('The configuration options have been saved.');
    $this->drupalLogout();

    // All three claims are measured before any fails, so one red run
    // reports every defect rather than the first.
    $added = array_values(array_diff($this->storedKeys(), $keysBefore));
    $failures = array_filter([
      $this->rosterDrift(
        'H1 (an untouched save added keys)',
        $added,
        $this->expectedOffenders($preloaderOn),
      ),
      $this->rosterDrift(
        'H1b (stored keys with no schema entry)',
        $this->unschemaedKeys(),
        self::KNOWN_UNSCHEMAED,
      ),
      $this->pageDrift($pageBefore, $this->renderedFrontPage()),
    ]);

    $this->assertSame([], $failures, implode("\n", $failures));
  }

  /**
   * Describes, by name and both ways, how a measured set differs from a roster.
   *
   * @param string $claim
   *   The claim being checked, for the message.
   * @param list<string> $actual
   *   The measured keys.
   * @param list<string> $roster
   *   The keys the roster allows.
   *
   * @return string
   *   The failure message, or '' when the two agree.
   */
  private function rosterDrift(string $claim, array $actual, array $roster): string {
    $new = array_values(array_diff($actual, $roster));
    $cured = array_values(array_diff($roster, $actual));
    sort($new);
    sort($cured);

    $message = '';
    if ($new !== []) {
      $message .= sprintf(
        "%s: %d not on the roster:\n  %s\n",
        $claim,
        count($new),
        implode("\n  ", $new),
      );
    }
    if ($cured !== []) {
      $message .= sprintf(
        "%s: %d on the roster no longer occur; delete them:\n  %s\n",
        $claim,
        count($cured),
        implode("\n  ", $cured),
      );
    }

    return $message;
  }

  /**
   * Describes how the front page changed across the save.
   *
   * @param string $before
   *   The normalized markup before the save.
   * @param string $after
   *   The normalized markup after the save.
   *
   * @return string
   *   The failure message, or '' when the two are identical.
   */
  private function pageDrift(string $before, string $after): string {
    if ($before === $after) {
      return '';
    }
    $beforeLines = explode("\n", $before);
    $afterLines = explode("\n", $after);

    return sprintf(
      "H2 (the front page changed after an untouched save):\n"
      . "  only before:\n    %s\n  only after:\n    %s\n",
      implode("\n    ", array_slice(array_diff($beforeLines, $afterLines), 0, 15)),
      implode("\n    ", array_slice(array_diff($afterLines, $beforeLines), 0, 15)),
    );
  }

  /**
   * The roster keys expected for one run.
   *
   * @param bool $preloaderOn
   *   Whether the preloader is switched on.
   *
   * @return list<string>
   *   The keys the run may add.
   */
  private function expectedOffenders(bool $preloaderOn): array {
    $expected = [];
    foreach (self::KNOWN_OFFENDERS as $module => $keys) {
      if ($module === 'apex_preloader' && !$preloaderOn) {
        continue;
      }
      array_push($expected, ...$keys);
    }

    return $expected;
  }

  /**
   * Every suite module under modules/apex/modules, minus NOT_INSTALLED.
   *
   * @return list<string>
   *   Module machine names.
   */
  private function suiteModules(): array {
    $moduleList = \Drupal::service('extension.list.module');
    $suitePath = $moduleList->getPath('apex') . '/modules/';

    $modules = [];
    foreach ($moduleList->getList() as $name => $extension) {
      if (!str_starts_with($extension->getPath(), $suitePath)) {
        continue;
      }
      if (isset(self::NOT_INSTALLED[$name])) {
        continue;
      }
      $modules[] = $name;
    }
    sort($modules);

    // Control: an empty or tiny list would make every claim vacuous.
    $this->assertGreaterThan(30, count($modules), 'Suite discovery failed.');

    return $modules;
  }

  /**
   * The keys apex_theme.settings holds right now, as stored.
   *
   * @return list<string>
   *   Top-level config keys.
   */
  private function storedKeys(): array {
    // Re-read: the save happened in the child site's request.
    $this->container->get('config.factory')->reset(self::CONFIG_NAME);
    $keys = [];
    foreach (array_keys($this->config(self::CONFIG_NAME)->getRawData()) as $key) {
      // Recursive domain guard: config data.
      if (is_string($key)) {
        $keys[] = $key;
      }
    }

    return $keys;
  }

  /**
   * Stored keys the merged apex_theme.settings schema does not declare.
   *
   * @return list<string>
   *   Keys without a schema entry.
   */
  private function unschemaedKeys(): array {
    $definition = $this->container->get('config.typed')
      ->getDefinition(self::CONFIG_NAME);
    $mapping = $definition['mapping'] ?? [];
    // Control: the merged mapping carries both core's and a module's keys.
    $this->assertArrayHasKey('logo', $mapping);
    $this->assertArrayHasKey('a11y__skip_main_on', $mapping);

    return array_values(array_diff(
      $this->storedKeys(),
      array_keys($mapping),
    ));
  }

  /**
   * The anonymous front page, from cold caches, minus per-request noise.
   *
   * Under the `testing` install profile that is core's login page rendered
   * by apex_theme, so H2 covers the page chrome (regions, blocks, head,
   * generated CSS), not node content.
   *
   * @return string
   *   The normalized markup.
   */
  private function renderedFrontPage(): string {
    $this->rebuildAll();
    $this->drupalGet('<front>');
    $this->assertSession()->statusCodeEquals(200);
    $html = $this->getSession()->getPage()->getContent();

    // A cache flush resets core's global asset query string, and every form
    // on the page gets a fresh build id per request ('form-' plus 43 random
    // base64url characters, FormBuilder.php:442). The id is printed twice:
    // verbatim as the hidden input's value, and through Html::getId() as its
    // data-drupal-selector, which lowercases it and collapses '_' and '--',
    // so the second copy has no fixed length.
    $queryString = $this->container->get('asset.query_string')->get();
    $html = str_replace($queryString, 'QUERY', $html);

    return (string) preg_replace(
      '/(name="form_build_id" value="|data-drupal-selector=")form-[A-Za-z0-9_-]{30,}"/',
      '$1form-ID"',
      $html,
    );
  }

}
