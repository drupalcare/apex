<?php

declare(strict_types=1);

namespace Drupal\Tests\apex\Traits;

use Drupal\Component\Serialization\Yaml;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Config\ImmutableConfig;
use Drupal\apex\Service\RegionsProvider;

/**
 * Grades the "a region that writes --r-text also paints it" contract.
 *
 * A rule that writes `--r-text` on a region selector must also declare
 * `color: var(--r-text)` in that same rule, so text inherits the region's
 * color from the region boundary instead of needing a color on every
 * element. Without it, `color` resolves where some ancestor declared it,
 * against THAT ancestor's `--r-text`: dark text in a dark hero.
 *
 * One exception, and it is deliberate: a rule that also carries a
 * cascade-root companion (`.apex-skip-link`,
 * RegionsProvider::CASCADE_ROOT_COMPANIONS) must NOT declare `color`. The
 * scheme layers sit above `apex.base` (modules/apex/css/base/apex-layers.css),
 * so a scheme-layer `color` on the skip link would beat apex_a11y's
 * `.apex-skip-link:hover { color: var(--r-button-text) }` in `apex.base`
 * and paint body text on a button ground. The region selectors of such a
 * rule must instead get `color: var(--r-text)` from another rule in the same
 * at-rule context.
 *
 * Shared by the renderer's test (apex) and the signature-scheme test
 * (apex_schemes), which grade the two kinds of stylesheet that write
 * `--r-text` per region.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
trait RegionTextColorContractTrait {

  use CssRuleReaderTrait;

  /**
   * The declaration value every region color rule must carry.
   */
  protected const REGION_TEXT_COLOR = 'var(--r-text)';

  /**
   * Lists every rule that breaks the contract.
   *
   * @param string $css
   *   A stylesheet.
   * @param list<string> $companions
   *   Cascade-root companion selectors (never regions).
   *
   * @return list<string>
   *   One line per violation; empty when the stylesheet keeps the contract.
   */
  protected function regionTextColorViolations(string $css, array $companions): array {
    $rules = $this->cssRules($css);

    // Selectors painted `color: var(--r-text)`, keyed by at-rule context.
    $painted = [];
    foreach ($rules as $rule) {
      if ($this->ruleDeclares($rule['body'], 'color') === self::REGION_TEXT_COLOR) {
        $key = implode(' / ', $rule['context']);
        foreach ($this->splitSelectors($rule['selector']) as $selector) {
          $painted[$key][$selector] = TRUE;
        }
      }
    }

    $violations = [];
    foreach ($rules as $rule) {
      if ($this->ruleDeclares($rule['body'], '--r-text') === NULL) {
        continue;
      }
      $selectors = $this->splitSelectors($rule['selector']);
      $color = $this->ruleDeclares($rule['body'], 'color');
      $carried = array_values(array_intersect($selectors, $companions));

      if ($carried === []) {
        if ($color !== self::REGION_TEXT_COLOR) {
          $violations[] = $rule['selector'] . ' writes --r-text but declares color: '
            . ($color ?? '(none)');
        }
        continue;
      }

      if ($color !== NULL) {
        $violations[] = $rule['selector'] . ' carries ' . implode(', ', $carried)
          . ' and declares color, which beats the skip link hover color';
      }
      $key = implode(' / ', $rule['context']);
      foreach (array_diff($selectors, $companions) as $selector) {
        if (!isset($painted[$key][$selector])) {
          $violations[] = $selector . ' writes --r-text but no rule in the same '
            . 'context declares color: ' . self::REGION_TEXT_COLOR;
        }
      }
    }

    return $violations;
  }

  /**
   * Builds a RegionsProvider backed by the on-disk canonical roster.
   *
   * @return \Drupal\apex\Service\RegionsProvider
   *   The provider, reading the same YAML the module installs.
   */
  protected function canonicalRegionsProvider(): RegionsProvider {
    $path = dirname(__DIR__, 3) . '/config/install/apex.regions.yml';
    $this->assertFileExists($path, 'The canonical roster moved; this test is measuring nothing.');
    $decoded = Yaml::decode((string) file_get_contents($path));

    $config = $this->createMock(ImmutableConfig::class);
    $config->method('get')->willReturnCallback(
      static fn(?string $key = NULL) => $key === NULL ? $decoded : ($decoded[$key] ?? NULL),
    );
    $configFactory = $this->createMock(ConfigFactoryInterface::class);
    $configFactory->method('get')->willReturn($config);

    return new RegionsProvider($configFactory);
  }

  /**
   * Derives the cascade-root companions from a provider.
   *
   * A companion is a selector buildRegionSelectors() returns for a region that
   * is neither the region's own selector nor a descendant of it.
   *
   * @param \Drupal\apex\Service\RegionsProvider $regions
   *   The region provider.
   *
   * @return list<string>
   *   The companion selectors.
   */
  protected function cascadeRootCompanions(RegionsProvider $regions): array {
    $companions = [];
    foreach ($regions->getAllRegions() as $region) {
      $own = $regions->getRegionSelector($region);
      foreach ($regions->buildRegionSelectors($region) as $selector) {
        if ($selector !== $own && !str_starts_with($selector, $own . ' ')) {
          $companions[] = $selector;
        }
      }
    }
    return array_values(array_unique($companions));
  }

  /**
   * Counts the rules that write `--r-text`, as a read control.
   *
   * @param string $css
   *   A stylesheet.
   *
   * @return int
   *   The number of style rules declaring `--r-text`.
   */
  protected function regionTextRuleCount(string $css): int {
    $count = 0;
    foreach ($this->cssRules($css) as $rule) {
      if ($this->ruleDeclares($rule['body'], '--r-text') !== NULL) {
        $count++;
      }
    }
    return $count;
  }

  /**
   * Returns the last value a declaration block gives a property.
   *
   * @param string $body
   *   A declaration block.
   * @param string $property
   *   The property name.
   *
   * @return string|null
   *   The normalized value, or NULL when the block does not declare it.
   */
  private function ruleDeclares(string $body, string $property): ?string {
    $value = NULL;
    foreach ($this->cssDeclarations($body) as [$name, $declared]) {
      if ($name === $property) {
        $value = $declared;
      }
    }
    return $value;
  }

  /**
   * Splits a normalized selector list on its top-level commas.
   *
   * @param string $selectorList
   *   A whitespace-normalized selector list.
   *
   * @return list<string>
   *   The selectors.
   */
  private function splitSelectors(string $selectorList): array {
    return array_values(array_filter(array_map(
      'trim',
      explode(',', $selectorList),
    )));
  }

}
