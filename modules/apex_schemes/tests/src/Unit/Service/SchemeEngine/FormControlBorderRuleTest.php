<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_schemes\Unit\Service\SchemeEngine;

use Drupal\apex\Service\Color\HexColor;
use Drupal\apex\Service\RegionsProviderInterface;
use Drupal\apex_color\Service\Color\ColorFieldDefinitionProvider;
use Drupal\apex_color\Service\Color\ColorUtility;
use Drupal\apex_schemes\GroundSet;
use Drupal\apex_schemes\Service\SchemeEngine\BackgroundFirstFieldDeriver;
use Drupal\apex_schemes\Service\SchemeEngine\GroundSetProvider;
use Drupal\apex_schemes\Service\SchemeEngine\OklchConverter;
use Drupal\apex_schemes\Service\SchemeEngine\OklchTonalRampBuilder;
use Drupal\apex_schemes\Service\SchemeEngine\RoleToneMapper;
use Drupal\apex_schemes\Service\SchemeEngine\SchemeColorGenerator;
use Drupal\apex_schemes\Service\SchemeEngine\SchemeGradientCssService;
use Drupal\apex_schemes\Service\SchemeEngine\SchemeStyleRulesValidator;
use Drupal\apex_schemes\Service\SchemeEngine\SchemeTemplateParser;
use Drupal\Component\Serialization\Yaml;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Config\ImmutableConfig;
use Drupal\Core\Extension\ExtensionPathResolver;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Rule 16: the form control border reaches 3:1 in every region.
 *
 * Owner, 2026-10-06: "when the user create any dynamic schemes do we have
 * rules for form border". The border apex_theme draws around a field is the
 * sRGB mix of SchemeStyleRulesValidator::FORM_BORDER_TEXT_SHARE percent text
 * over the region border; a custom, AI or random scheme whose mix misses 3:1
 * against the field fill or the region background now warns at creation,
 * like the other style rules. Every shipped scheme must already pass: a shipped one
 * that fails is a finding about the scheme, never a reason to loosen this.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_schemes')]
final class FormControlBorderRuleTest extends TestCase {

  /**
   * The phrase every rule 16 warning carries.
   */
  private const MARK = 'form control border';

  /**
   * A border too close to its field and region warns.
   */
  public function testALowContrastBorderWarns(): void {
    $warnings = $this->ruleWarnings([
      'content' => $this->region('#ffffff', '#cccccc', '#dddddd', '#ffffff'),
    ]);
    $this->assertCount(2, $warnings, 'Expected a warning against the field fill and one against the region: ' . implode(' | ', $warnings));
    $this->assertStringContainsString(sprintf('region "content" form control border (%d%% text over border)', SchemeStyleRulesValidator::FORM_BORDER_TEXT_SHARE), $warnings[0]);
    $this->assertStringContainsString('WCAG AA requires 3.0:1', $warnings[0]);
  }

  /**
   * A border that reaches 3:1 on both grounds does not warn.
   */
  public function testAReadableBorderDoesNotWarn(): void {
    $this->assertSame([], $this->ruleWarnings([
      'content' => $this->region('#ffffff', '#111111', '#cccccc', '#f4f4f4'),
    ]));
  }

  /**
   * A transparent field fill is measured against the region background.
   */
  public function testATransparentFieldFillFallsBackToTheRegion(): void {
    $warnings = $this->ruleWarnings([
      'content' => $this->region('#ffffff', '#cccccc', '#dddddd', 'transparent'),
    ]);
    $this->assertCount(2, $warnings);
    $this->assertStringContainsString('on form_background (#ffffff)', $warnings[0]);
  }

  /**
   * The validator's mix equals CSS color-mix() in srgb, to the channel.
   */
  public function testTheMixMatchesCssColorMixExactly(): void {
    // CSS color-mix(in srgb, #000000 78%, #ffffff) is #383838 (0.22 * 255 =
    // 56.1, rounded). A dark field makes the rule warn, so the warning shows
    // the mix the validator computed.
    $warnings = $this->ruleWarnings([
      'probe' => $this->region('#303030', '#000000', '#ffffff', '#303030'),
    ]);
    $this->assertNotEmpty($warnings);
    $this->assertStringContainsString('(#383838)', $warnings[0]);
  }

  /**
   * Every shipped template passes, in every mode and bound ground set.
   *
   * `GroundSet::Random` is left out: its grounds are drawn per generation,
   * so no shipped value exists to check.
   */
  public function testEveryShippedTemplatePasses(): void {
    $generator = $this->generator();
    $root = dirname(__DIR__, 5) . '/scheme_templates';
    $failures = [];
    $runs = 0;
    $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS));
    foreach ($files as $file) {
      if ($file->getExtension() !== 'yml') {
        continue;
      }
      $template = Yaml::decode((string) file_get_contents($file->getPathname()));
      if (!is_array($template) || ($template['schema_version'] ?? NULL) !== 3) {
        continue;
      }
      foreach (['light', 'dark', 'mixed'] as $mode) {
        foreach (GroundSet::cases() as $groundSet) {
          if (!$groundSet->isBound()) {
            continue;
          }
          $result = $generator->generate($template, $mode, $groundSet);
          $runs++;
          foreach ($result->constraintWarnings as $warning) {
            if (str_contains($warning, self::MARK)) {
              $failures[] = basename($file->getPathname()) . " ($mode, {$groundSet->value}): $warning";
            }
          }
        }
      }
    }
    // Control: 50 templates x 3 modes x 4 bound ground sets.
    $this->assertGreaterThanOrEqual(600, $runs, 'Fewer generations than shipped templates x modes x ground sets.');
    $this->assertSame([], $failures, "A shipped template fails rule 16:\n" . implode("\n", $failures));
  }

  /**
   * Every shipped signature scheme passes.
   *
   * Signature schemes are hand-authored stylesheets, never generated, so
   * each region block's `--r-*` values are read and validated as a scheme. A
   * value a block omits is what the cascade gives it: `--r-border` and
   * `--r-form-background` derive at every color boundary from the region's
   * own text and background (apex-variables-regions.css), the rest inherit
   * from the page block.
   */
  public function testEverySignatureSchemePasses(): void {
    $validator = new SchemeStyleRulesValidator(new ColorUtility());
    $root = dirname(__DIR__, 5) . '/signature_schemes';
    $failures = [];
    $regions = 0;
    $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS));
    foreach ($files as $file) {
      if ($file->getExtension() !== 'css') {
        continue;
      }
      $css = (string) preg_replace('#/\*.*?\*/#s', '', (string) file_get_contents($file->getPathname()));
      preg_match_all('/([^{}]+)\{([^{}]*--r-[^{}]*)\}/', $css, $blocks, PREG_SET_ORDER);
      $page = [];
      $scheme = [];
      foreach ($blocks as $index => [, $selector, $body]) {
        preg_match_all('/(--r-[a-z-]+)\s*:\s*([^;]+);/', $body, $declared);
        $values = array_combine($declared[1], array_map('trim', $declared[2]));
        if ($index === 0) {
          $page = $values;
        }
        $text = $values['--r-text'] ?? $page['--r-text'] ?? NULL;
        $background = $values['--r-background'] ?? $page['--r-background'] ?? NULL;
        if ($text === NULL || $background === NULL) {
          continue;
        }
        $scheme[trim(explode(',', $selector)[0]) . " #$index"] = $this->region(
          $background,
          $text,
          // A block with no --r-border inherits the theme default, which is
          // var(--r-text) (apex-variables-regions.css), so text is the
          // value CSS actually draws, not a weaker stand-in.
          $values['--r-border'] ?? $text,
          $values['--r-form-background'] ?? $background,
        );
      }
      $regions += count($scheme);
      foreach ($validator->validate($scheme) as $warning) {
        if (str_contains($warning, self::MARK)) {
          $failures[] = basename($file->getPathname()) . ": $warning";
        }
      }
    }
    // Control: 36 signature stylesheets of 32 regions each.
    $this->assertGreaterThanOrEqual(1000, $regions, 'The signature stylesheets were not read.');
    $this->assertSame([], $failures, "A shipped signature scheme fails rule 16:\n" . implode("\n", $failures));
  }

  /**
   * Runs the validator with real contrast and keeps the rule 16 warnings.
   *
   * @param array<string, array<string, string>> $scheme
   *   A resolved scheme.
   *
   * @return list<string>
   *   The rule 16 warnings.
   */
  private function ruleWarnings(array $scheme): array {
    $validator = new SchemeStyleRulesValidator(new ColorUtility());
    return array_values(array_filter(
      $validator->validate($scheme),
      static fn (string $warning): bool => str_contains($warning, self::MARK),
    ));
  }

  /**
   * Builds a region record with the fields rule 16 reads.
   *
   * @param string $background
   *   The region background.
   * @param string $text
   *   The region text.
   * @param string $border
   *   The region border.
   * @param string $formBackground
   *   The field fill.
   *
   * @return array<string, string>
   *   The region's fields.
   */
  private function region(string $background, string $text, string $border, string $formBackground): array {
    return [
      'background' => $background,
      'text' => $text,
      'border' => $border,
      'form_background' => $formBackground,
    ];
  }

  /**
   * Builds the scheme engine with the real ground sets.
   */
  private function generator(): SchemeColorGenerator {
    $regionsYaml = dirname(__DIR__, 7) . '/config/install/apex.regions.yml';
    $decoded = Yaml::decode((string) file_get_contents($regionsYaml));
    $this->assertIsArray($decoded['regions'] ?? NULL);
    $regionsProvider = $this->createMock(RegionsProviderInterface::class);
    $regionsProvider->method('getRegions')->willReturn($decoded['regions']);

    $fieldsConfig = $this->createMock(ImmutableConfig::class);
    $fieldsConfig->method('get')->willReturn(NULL);
    $configFactory = $this->createMock(ConfigFactoryInterface::class);
    $configFactory->method('get')->with('apex_color.fields')->willReturn($fieldsConfig);
    $fieldProvider = new ColorFieldDefinitionProvider($configFactory);

    $colorUtility = new ColorUtility();
    $converter = new OklchConverter();
    $moduleDir = dirname(__DIR__, 5);
    $roleMappings = Yaml::decode((string) file_get_contents($moduleDir . '/data/role_tone_mappings.yml'));
    $pathResolver = $this->createMock(ExtensionPathResolver::class);
    $pathResolver->method('getPath')->willReturn($moduleDir);

    return new SchemeColorGenerator(
      new SchemeTemplateParser(),
      $regionsProvider,
      $colorUtility,
      new OklchTonalRampBuilder($converter),
      new RoleToneMapper($fieldProvider, $roleMappings),
      new SchemeStyleRulesValidator($colorUtility),
      new BackgroundFirstFieldDeriver($converter, $colorUtility),
      new GroundSetProvider($pathResolver, $converter, $colorUtility),
      new SchemeGradientCssService($regionsProvider, $converter, $colorUtility, new HexColor()),
    );
  }

}
