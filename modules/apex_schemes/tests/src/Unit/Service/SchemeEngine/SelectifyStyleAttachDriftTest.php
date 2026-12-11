<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_schemes\Unit\Service\SchemeEngine;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

/**
 * Selectify's stylesheet is defined, attached, and attached behind the gate.
 *
 * Pins the wiring chain, three links:
 * 1. `selectify-style.css` carries 28 of the 31 select-widget rules but ships
 *    only in Selectify's accent libraries, so in accent "None" (APEX's state)
 *    it is absent unless this module defines a library for it.
 * 2. A definition nothing attaches is dead weight; the attach is in
 *    `::pageAttachmentsAlter()`.
 * 3. The attach is gated, or it would load when the owner chose an accent and
 *    fight that choice with the `body.selectify-color-disabled` resets.
 *
 * A source-level test rather than Kernel: `ApexSchemesHooks` takes ten
 * services, and wiring is what a static read settles. Behavior is covered by
 * `SelectifyBridgeCssServiceTest`.
 *
 * Not asserted: that the file exists on a given site
 * (`::selectifyStyleLibrary()` fails soft and logs), nor the CSS itself, which
 * is Selectify's.
 *
 * @group apex_schemes
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_schemes')]
final class SelectifyStyleAttachDriftTest extends TestCase {

  /**
   * The bridge service, which owns the "is the feature active" question.
   */
  private const BRIDGE = '@apex_schemes.selectify_bridge_css';

  /**
   * The logger channel the fail-soft warning needs.
   */
  private const LOGGER = '@logger.channel.apex_schemes';

  /**
   * The hook class holding the definition and the attach.
   */
  private const HOOK_CLASS = 'Drupal\apex_schemes\Hook\ApexSchemesHooks';

  /**
   * The library is DEFINED, from Selectify's own resolved path.
   */
  public function testTheLibraryIsDefinedFromSelectifysOwnPath(): void {
    $source = $this->hookSource();

    self::assertStringContainsString(
      "getModule('selectify')->getPath()",
      $source,
      'The stylesheet path must be resolved through the module handler, not '
      . 'hardcoded: Selectify sits at modules/contrib on one site and '
      . 'somewhere else on another.',
    );
    self::assertStringContainsString(
      'SELECTIFY_STYLE_CSS',
      $source,
      'The filename belongs in a constant, not inline in the definition.',
    );
    self::assertMatchesRegularExpression(
      '/\$libraries\[self::SELECTIFY_STYLE_LIBRARY\]\s*=/',
      $source,
      'hook_library_info_build() must register the definition, or nothing '
      . 'can attach it.',
    );
  }

  /**
   * It fails soft and says so, rather than fataling or going quiet.
   */
  public function testAMissingStylesheetIsLoggedAndNotFatal(): void {
    $source = $this->hookSource();

    self::assertStringContainsString(
      'is_file(',
      $source,
      'The file must be checked before it is declared — a missing contrib '
      . 'file must never fatal a page.',
    );
    self::assertStringContainsString(
      '$this->logger->warning(',
      $source,
      'A feature that renders nothing and reports nothing is the defect '
      . 'class this module keeps meeting. The missing path must be logged.',
    );
    self::assertStringContainsString(
      '@path',
      $source,
      'The warning must name the path it looked for, or it is unactionable.',
    );
  }

  /**
   * The attach exists, and is gated on the bridge rather than on config.
   */
  public function testTheAttachIsGatedOnTheBridge(): void {
    $source = $this->hookSource();

    self::assertMatchesRegularExpression(
      '/if \(\$this->selectifyBridgeCss->render\(\) !== \'\'\) \{/',
      $source,
      'The attach must ask the BRIDGE whether the feature is active. Re-'
      . 'reading Selectify\'s config here would create a second copy of the '
      . 'gate, free to disagree with the CSS actually written into the '
      . 'scheme stylesheet.',
    );
    self::assertStringContainsString(
      "'apex_schemes/' . self::SELECTIFY_STYLE_LIBRARY",
      $source,
      'The attach must name the library this module defines.',
    );
  }

  /**
   * A page cached before the owner flips that radio is not served after it.
   */
  public function testTheAttachCarriesSelectifysCacheTag(): void {
    self::assertStringContainsString(
      "'config:selectify.settings'",
      $this->hookSource(),
      'The attach is a function of Selectify\'s settings, so those settings '
      . 'must be a cache dependency — otherwise the owner changes the radio, '
      . 'the page is served from cache, and the change appears not to work.',
    );
  }

  /**
   * The container gives the hook class what the two branches need.
   */
  public function testTheHookClassIsWiredWithTheBridgeAndTheLogger(): void {
    $services = $this->serviceDefinitions();

    self::assertArrayHasKey(
      self::HOOK_CLASS,
      $services,
      self::HOOK_CLASS . ' needs an explicit service entry: the autowirer '
      . 'cannot resolve this module\'s own logger channel, and a bare '
      . 'Psr\\Log\\LoggerInterface alias would be a global any other APEX '
      . 'module could overwrite.',
    );

    $arguments = $services[self::HOOK_CLASS]['arguments'] ?? [];
    self::assertContains(self::BRIDGE, $arguments, 'Gate is not injected.');
    self::assertContains(self::LOGGER, $arguments, 'Logger is not injected.');
  }

  /**
   * Control: a service that should NOT be given the bridge is not given it.
   *
   * A services file handing the bridge to everything would satisfy the
   * assertion above.
   */
  public function testTheControlServiceIsNotGivenTheBridge(): void {
    $services = $this->serviceDefinitions();
    $control = 'Drupal\apex_schemes\Hook\CustomSchemeHooks';

    self::assertArrayHasKey($control, $services, $control . ' is missing.');
    self::assertNotContains(
      self::BRIDGE,
      $services[$control]['arguments'] ?? [],
      $control . ' manages custom-scheme CSS lifetime and has no business '
      . 'with the Selectify gate. If it has the bridge, the assertion above '
      . 'is no longer discriminating.',
    );
  }

  /**
   * The hook class source.
   *
   * @return string
   *   File contents.
   */
  private function hookSource(): string {
    $path = $this->moduleRoot() . '/src/Hook/ApexSchemesHooks.php';
    $contents = file_get_contents($path);
    self::assertIsString($contents, 'Could not read ' . $path);

    return $contents;
  }

  /**
   * The module's service definitions.
   *
   * @return array<string, array<string, mixed>>
   *   Definitions keyed by service id.
   */
  private function serviceDefinitions(): array {
    $path = $this->moduleRoot() . '/apex_schemes.services.yml';
    self::assertFileExists($path);

    // PARSE_CUSTOM_TAGS: service files use `!tagged_iterator`, which the parser
    // otherwise rejects.
    $parsed = Yaml::parseFile($path, Yaml::PARSE_CUSTOM_TAGS);
    $services = is_array($parsed) && is_array($parsed['services'] ?? NULL)
      ? $parsed['services']
      : [];

    self::assertNotEmpty($services, 'No services parsed from ' . $path);

    return $services;
  }

  /**
   * The apex_schemes module root.
   *
   * @return string
   *   Absolute path.
   */
  private function moduleRoot(): string {
    return dirname(__DIR__, 5);
  }

}
