<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_copyright\Unit\Plugin\Block;

use Drupal\apex\Service\Security\CssClassValidator;
use Drupal\apex_copyright\CopyrightDefaults;
use Drupal\apex_copyright\Plugin\Block\CopyrightBlock;
use Drupal\apex_copyright\Service\Copyright\LinkTypeRegistryInterface;
use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Config\ImmutableConfig;
use Drupal\Core\Extension\ThemeSettingsProvider;
use Drupal\Core\Form\FormState;
use Drupal\Core\Theme\ActiveTheme;
use Drupal\Core\Render\RendererInterface;
use Drupal\Core\Theme\ThemeManagerInterface;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Psr\Log\NullLogger;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Yaml\Yaml;

/**
 * Tests CopyrightBlock output sanitization and its feature-toggle resets.
 *
 * Legal-link and developer URLs reach an href, and extra classes reach the
 * class list, so build() must strip dangerous protocols and sanitize
 * classes before they land in the component props. blockSubmit() must also
 * clear whatever a toggle gates when that toggle is off, since #states
 * hides an input without stopping it from POSTing (CLAUDE.md rule 27a).
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[CoversClass(CopyrightBlock::class)]
#[Group('apex_copyright')]
final class CopyrightBlockTest extends UnitTestCase {

  /**
   * The system.site name the mocked config factory reports.
   */
  private const SITE_NAME = 'Meridian Review';

  /**
   * Builds a CopyrightBlock over the given configuration.
   *
   * @param array<string, mixed> $config
   *   Block configuration overrides.
   * @param \Drupal\Core\Extension\ThemeSettingsProvider|null $themeSettings
   *   The settings provider to inject, or NULL for the test default.
   *
   * @return \Drupal\apex_copyright\Plugin\Block\CopyrightBlock
   *   The block under test.
   */
  private function block(
    array $config,
    ?ThemeSettingsProvider $themeSettings = NULL,
  ): CopyrightBlock {
    $linkTypeRegistry = $this->createMock(LinkTypeRegistryInterface::class);
    $linkTypeRegistry->method('getLinkTypes')->willReturn([]);
    $linkTypeRegistry->method('getLinkTypeOptions')->willReturn([]);

    $activeTheme = $this->createMock(ActiveTheme::class);
    $activeTheme->method('getName')->willReturn('apex_theme');
    $themeManager = $this->createMock(ThemeManagerInterface::class);
    $themeManager->method('getActiveTheme')->willReturn($activeTheme);

    // Mid-2026 in any timezone, so the "current year" is 2026.
    $time = $this->createMock(TimeInterface::class);
    $time->method('getRequestTime')->willReturn(gmmktime(12, 0, 0, 6, 15, 2026));

    $block = new CopyrightBlock(
      $config,
      'apex_copyright_block',
      ['provider' => 'apex_copyright'],
      $linkTypeRegistry,
      $this->siteNameConfigFactory(self::SITE_NAME),
      $this->createMock(RequestStack::class),
      $themeManager,
      $themeSettings ?? $this->createMock(ThemeSettingsProvider::class),
      new CssClassValidator(new NullLogger()),
      $this->createMock(RendererInterface::class),
      $time,
    );
    $block->setStringTranslation($this->getStringTranslationStub());

    return $block;
  }

  /**
   * Returns the base configuration exercised by the sanitization tests.
   *
   * @return array<string, mixed>
   *   The configuration.
   */
  private function baseConfig(): array {
    return [
      'copyright__legal_links' => [
        'terms' => [
          'type' => 'terms',
          'url' => 'javascript:alert(1)',
          'enabled' => 1,
          'weight' => 0,
          'label' => 'Terms',
        ],
        'privacy' => [
          'type' => 'privacy',
          'url' => 'https://example.com/privacy',
          'enabled' => 1,
          'weight' => 1,
          'label' => 'Privacy',
        ],
      ],
      'copyright__show_icons_on' => FALSE,
      'copyright__use_formatted_on' => FALSE,
      'copyright__developer_name' => 'Dev',
      'copyright__developer_url' => 'javascript:alert(2)',
      'copyright__show_logo_on' => FALSE,
      'copyright__schema_org_enabled_on' => FALSE,
      'copyright__extra_classes' => 'valid-class 123bad',
      'copyright__text' => '(c) Example',
      'copyright__organization_name' => 'Example Org',
      'copyright__auto_year_on' => FALSE,
      'copyright__layout' => 'inline',
      'copyright__separator' => '|',
      'copyright__alignment' => 'center',
    ];
  }

  /**
   * Dangerous protocols are stripped from legal-link URLs; safe ones stay.
   */
  public function testLegalLinkUrlsSanitized(): void {
    $props = $this->block($this->baseConfig())->build()['#props'];

    $links = $props['legal_links'];
    $this->assertStringNotContainsString('javascript:', $links[0]['url']);
    $this->assertSame('https://example.com/privacy', $links[1]['url']);
  }

  /**
   * The developer URL is protocol-stripped too.
   */
  public function testDeveloperUrlSanitized(): void {
    $props = $this->block($this->baseConfig())->build()['#props'];

    $this->assertStringNotContainsString(
      'javascript:',
      $props['branding']['developer']['url'],
    );
  }

  /**
   * Extra classes are run through the shared class validator.
   */
  public function testExtraClassesSanitized(): void {
    $props = $this->block($this->baseConfig())->build()['#props'];

    // '123bad' starts with a digit and is dropped; 'valid-class' survives.
    $this->assertSame('valid-class', $props['extra_classes']);
  }

  /**
   * Submits the block form with the given values and returns the config.
   *
   * #states is client-side only, so every gated input still POSTs. These
   * value arrays therefore carry the hidden branch's leftovers on purpose —
   * that is exactly the condition blockSubmit() has to clear.
   *
   * @param array<string, mixed> $values
   *   The submitted form values, keyed by tab.
   *
   * @return array<string, mixed>
   *   The resulting block configuration.
   */
  private function submit(array $values): array {
    $block = $this->block([]);
    $formState = new FormState();
    $formState->setValues($values);
    $form = [];

    $block->blockSubmit($form, $formState);

    return $block->getConfiguration();
  }

  /**
   * Turning the formatted-text toggle off clears the formatted text.
   *
   * Rule 27a: the simple fields are the active branch, so they are stored and
   * the formatted field returns to its default rather than lying in wait.
   */
  public function testFormattedToggleOffResetsFormattedText(): void {
    $config = $this->submit([
      'branding_tab' => [
        'copyright__use_formatted_on' => 0,
        'formatted_wrapper' => [
          'copyright__formatted_text' => [
            'value' => '<p>Leftover markup</p>',
            'format' => 'full_html',
          ],
        ],
        'copyright__powered_by_text' => 'Powered by APEX',
        'copyright__developer_name' => 'Flash Web Center',
        'copyright__developer_url' => 'https://example.com',
      ],
    ]);

    $this->assertFalse($config['copyright__use_formatted_on']);
    $this->assertSame(
      ['value' => '', 'format' => 'basic_html'],
      $config['copyright__formatted_text'],
    );
    // The active branch is untouched.
    $this->assertSame('Powered by APEX', $config['copyright__powered_by_text']);
    $this->assertSame('Flash Web Center', $config['copyright__developer_name']);
  }

  /**
   * Turning the formatted-text toggle on resets the three simple fields.
   *
   * The toggle picks one of two mutually exclusive branding branches, so the
   * other branch goes back to its defaults (rule 27a), never keeping what was
   * typed. The defaults are ON since 2026-10-24, so they are read from the
   * block rather than assumed empty.
   */
  public function testFormattedToggleOnResetsSimpleFields(): void {
    $config = $this->submit([
      'branding_tab' => [
        'copyright__use_formatted_on' => 1,
        'formatted_wrapper' => [
          'copyright__formatted_text' => [
            'value' => '<p>Built by us</p>',
            'format' => 'basic_html',
          ],
        ],
        'copyright__powered_by_text' => 'Leftover powered by',
        'copyright__developer_name' => 'Leftover dev',
        'copyright__developer_url' => 'https://leftover.example.com',
      ],
    ]);

    $defaults = $this->block([])->defaultConfiguration();
    $this->assertTrue($config['copyright__use_formatted_on']);
    $this->assertSame($defaults['copyright__powered_by_text'], $config['copyright__powered_by_text']);
    $this->assertSame($defaults['copyright__developer_name'], $config['copyright__developer_name']);
    $this->assertSame($defaults['copyright__developer_url'], $config['copyright__developer_url']);
    // Control: the typed values did not survive.
    $this->assertNotSame('Leftover powered by', $config['copyright__powered_by_text']);
    // The active branch is untouched.
    $this->assertSame(
      '<p>Built by us</p>',
      $config['copyright__formatted_text']['value'],
    );
  }

  /**
   * Turning Schema.org off clears the type and the registration number.
   *
   * Both are read only while the toggle is on, so leaving them stored would
   * park data nothing renders and make the toggle ambiguous on re-check.
   */
  public function testSchemaToggleOffResetsSchemaFields(): void {
    $config = $this->submit([
      'schema_tab' => [
        'copyright__schema_org_enabled_on' => 0,
        'copyright__schema_org_type' => 'LocalBusiness',
        'copyright__business_registration' => 'REG-12345',
      ],
    ]);

    $this->assertFalse($config['copyright__schema_org_enabled_on']);
    $this->assertSame('Organization', $config['copyright__schema_org_type']);
    $this->assertSame('', $config['copyright__business_registration']);
  }

  /**
   * Schema.org values are stored while the toggle is on.
   */
  public function testSchemaToggleOnStoresSchemaFields(): void {
    $config = $this->submit([
      'schema_tab' => [
        'copyright__schema_org_enabled_on' => 1,
        'copyright__schema_org_type' => 'LocalBusiness',
        'copyright__business_registration' => 'REG-12345',
      ],
    ]);

    $this->assertTrue($config['copyright__schema_org_enabled_on']);
    $this->assertSame('LocalBusiness', $config['copyright__schema_org_type']);
    $this->assertSame('REG-12345', $config['copyright__business_registration']);
  }

  /**
   * The collapse-breakpoint default derives from CopyrightDefaults.
   *
   * Guards against re-hardcoding the breakpoint default in
   * defaultConfiguration() out of sync with the canonical constant.
   */
  public function testCollapseBreakpointDefaultDerivesFromConstant(): void {
    $defaults = $this->block([])->defaultConfiguration();

    $this->assertSame(
      CopyrightDefaults::DEFAULT_BREAKPOINT,
      $defaults['copyright__collapse_breakpoint'],
    );
    // The default must fall within the clamp bounds.
    $this->assertGreaterThanOrEqual(
      CopyrightDefaults::MIN_BREAKPOINT,
      CopyrightDefaults::DEFAULT_BREAKPOINT,
    );
    $this->assertLessThanOrEqual(
      CopyrightDefaults::MAX_BREAKPOINT,
      CopyrightDefaults::DEFAULT_BREAKPOINT,
    );
  }

  /**
   * A stored breakpoint outside the bounds cannot jam the block form.
   *
   * The schema declares only "integer", so a value beyond MIN/MAX is legal
   * config and arrives through config import or drush. Fed unclamped into a
   * number element carrying #min/#max it makes checkValidity() false for the
   * whole block form, and the admin cannot save anything until they find the
   * field — while the page looks correct, because pageAttachments() clamps.
   */
  public function testAnOutOfBoundsStoredBreakpointIsClampedInTheForm(): void {
    foreach ([5000, 10, -1] as $stored) {
      $form = $this->buildBlockForm([
        'copyright__collapse_breakpoint' => $stored,
      ]);
      $value = $form['display_tab']['copyright__collapse_breakpoint']['#default_value'];

      $this->assertGreaterThanOrEqual(
        CopyrightDefaults::MIN_BREAKPOINT,
        $value,
        sprintf('Stored %d must not render below #min.', $stored),
      );
      $this->assertLessThanOrEqual(
        CopyrightDefaults::MAX_BREAKPOINT,
        $value,
        sprintf('Stored %d must not render above #max.', $stored),
      );
    }
  }

  /**
   * An in-bounds stored breakpoint is shown untouched.
   *
   * The positive control for the clamp above: without it a clamp that always
   * returned the default would pass that test and silently discard the
   * admin's value.
   */
  public function testAnInBoundsStoredBreakpointIsShownUnchanged(): void {
    $form = $this->buildBlockForm(['copyright__collapse_breakpoint' => 900]);

    $this->assertSame(
      900,
      $form['display_tab']['copyright__collapse_breakpoint']['#default_value'],
    );
  }

  /**
   * The logo alt text comes from the APEX setting, not core's logo array.
   *
   * Core's `logo` theme setting is {path, url, use_default} and has no `alt`
   * key at all (core.data_types.schema.yml, theme_settings.logo), so the old
   * `$logo['alt'] ?? 'Home'` could only ever produce "Home" — on every site,
   * whatever the owner typed into "Site Logo Alt Text".
   */
  public function testTheLogoAltComesFromTheApexSetting(): void {
    $markup = (string) $this->blockWithLogo(
      ['url' => '/themes/apex_theme/logo.svg'],
      'Meridian Review home',
    )->build()['#props']['site_logo'];

    $this->assertStringContainsString('alt="Meridian Review home"', $markup);
    $this->assertStringNotContainsString('alt="Home"', $markup);
  }

  /**
   * With no alt text set, the site name stands in rather than a literal.
   */
  public function testAnUnsetLogoAltFallsBackToTheSiteName(): void {
    $markup = (string) $this->blockWithLogo(
      ['url' => '/themes/apex_theme/logo.svg'],
      '   ',
    )->build()['#props']['site_logo'];

    $this->assertStringContainsString(
      'alt="' . self::SITE_NAME . '"',
      $markup,
    );
  }

  /**
   * The form's option keys equal the vocabularies CopyrightDefaults owns.
   */
  public function testFormOptionsEqualTheOwnedVocabularies(): void {
    $form = $this->buildBlockForm([]);
    $tabs = [
      'copyright__layout' => 'display_tab',
      'copyright__separator' => 'display_tab',
      'copyright__alignment' => 'display_tab',
      'copyright__schema_org_type' => 'schema_tab',
    ];
    self::assertSame(array_keys(CopyrightDefaults::VOCABULARIES), array_keys($tabs));

    foreach ($tabs as $key => $tab) {
      self::assertSame(
        CopyrightDefaults::VOCABULARIES[$key],
        array_map('strval', array_keys($form[$tab][$key]['#options'])),
        $key . ': the form options disagree with CopyrightDefaults.',
      );
    }
  }

  /**
   * The schema's Choice lists equal the same vocabularies.
   */
  public function testSchemaChoicesEqualTheOwnedVocabularies(): void {
    $schema = Yaml::parseFile(
      dirname(__DIR__, 5) . '/config/schema/apex_copyright.schema.yml',
    );
    $mapping = $schema['block.settings.apex_copyright_block']['mapping'];

    foreach (CopyrightDefaults::VOCABULARIES as $key => $owned) {
      self::assertSame(
        $owned,
        $mapping[$key]['constraints']['Choice']['choices'] ?? NULL,
        $key . ': the schema Choice list disagrees with CopyrightDefaults.',
      );
    }
  }

  /**
   * Start years the validator must accept and reject.
   *
   * @return array<string, array{string, bool}>
   *   The submitted year and whether it is valid.
   */
  public static function startYears(): array {
    return [
      'empty' => ['', TRUE],
      'past year' => ['2020', TRUE],
      'the current year' => ['2026', TRUE],
      'a future year' => ['2027', FALSE],
      'two digits' => ['20', FALSE],
      'not a number' => ['abcd', FALSE],
    ];
  }

  /**
   * The start year must be a four-digit year no later than the current one.
   */
  #[DataProvider('startYears')]
  public function testStartYearIsValidated(string $year, bool $valid): void {
    $block = $this->block([]);
    $form = ['copyright_tab' => ['copyright__start_year' => ['#parents' => ['copyright__start_year']]]];
    $state = new FormState();
    $state->setValue(['copyright_tab', 'copyright__start_year'], $year);

    $block->blockValidate($form, $state);

    self::assertSame(!$valid, $state->hasAnyErrors());
  }

  /**
   * Builds the block configuration form over the given configuration.
   *
   * @param array<string, mixed> $config
   *   Block configuration overrides, merged over the plugin defaults.
   *
   * @return array<string, mixed>
   *   The built block subform.
   */
  private function buildBlockForm(array $config): array {
    $block = $this->block([]);
    $block->setConfiguration($config + $block->defaultConfiguration());
    $form = [];

    return $block->blockForm($form, new FormState());
  }

  /**
   * Builds a block whose theme settings carry a logo and an alt string.
   *
   * @param array<string, string> $logo
   *   The core `logo` theme setting value.
   * @param string $alt
   *   The value of APEX's theme_settings__header_logo_alt.
   *
   * @return \Drupal\apex_copyright\Plugin\Block\CopyrightBlock
   *   The block under test, configured to render the logo.
   */
  private function blockWithLogo(array $logo, string $alt): CopyrightBlock {
    $themeSettings = $this->createMock(ThemeSettingsProvider::class);
    $themeSettings->method('getSetting')->willReturnCallback(
      static fn(string $name): mixed => match ($name) {
        'logo' => $logo,
        'theme_settings__header_logo_alt' => $alt,
        default => NULL,
      },
    );

    return $this->block(
      ['copyright__show_logo_on' => TRUE] + $this->baseConfig(),
      $themeSettings,
    );
  }

  /**
   * Returns a config factory whose system.site carries the given name.
   *
   * @param string $name
   *   The site name.
   *
   * @return \Drupal\Core\Config\ConfigFactoryInterface
   *   The mocked config factory.
   */
  private function siteNameConfigFactory(string $name): ConfigFactoryInterface {
    $config = $this->createMock(ImmutableConfig::class);
    $config->method('get')->willReturnCallback(
      static fn(?string $key = NULL): mixed => $key === 'name' ? $name : NULL,
    );
    $factory = $this->createMock(ConfigFactoryInterface::class);
    $factory->method('get')->willReturn($config);

    return $factory;
  }

}
