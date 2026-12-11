<?php

declare(strict_types=1);

namespace Drupal\apex_patterns\Service\Library;

use Drupal\apex\Service\FluidScale\FluidScaleCalculatorInterface;
use Drupal\apex\Service\RegionsProviderInterface;
use Drupal\apex_schemes\PaletteRole;
use Drupal\Core\Template\Attribute;
use Drupal\Core\StringTranslation\StringTranslationTrait;

/**
 * Shows design tokens: each custom property, named, beside a specimen of it.
 *
 * ONE SOURCE FOR THE NAMES. Color roles, the scheme palette, the type scale,
 * line heights and space come from their PHP owners and are never copied
 * here. The other families are listed once in the registry, and
 * FoundationTokensDriftTest holds that list against the theme CSS.
 *
 * Values are not read here: a specimen reads `var(--name)` in the browser, so
 * it always shows what the active theme and scheme resolve to.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class FoundationSampleBuilder implements FoundationSampleBuilderInterface {

  use StringTranslationTrait;

  /**
   * The region whose contrast pairs show when `?region` is absent.
   */
  public const DEFAULT_REGION = 'content';

  /**
   * What a custom property name must look like before it reaches markup.
   */
  public const NAME_PATTERN = '/^--(apex|r)-[a-z0-9-]+$/';

  /**
   * Text-on-ground pairs of the color roles: [foreground key, ground key].
   *
   * Keys are the keys of `color_attributes` in apex.regions.yml.
   * FoundationSampleBuilderTest fails when a key stops existing there.
   */
  public const COLOUR_PAIRS = [
    ['text', 'background'],
    ['heading', 'background'],
    ['link', 'background'],
    ['link_hover', 'background'],
    ['menu_link_text', 'menu_link_bg'],
    ['menu_link_text_hover', 'menu_link_bg_hover'],
    ['button_text', 'button_bg'],
    ['button_text_hover', 'button_bg_hover'],
  ];

  /**
   * Constructs the builder.
   *
   * @param \Drupal\apex\Service\RegionsProviderInterface $regions
   *   Owns the region color role names.
   * @param \Drupal\apex_patterns\Service\Library\ContrastPairsBuilderInterface|null $contrast
   *   Measures the contrast pairs of a region; NULL shows no pairs.
   */
  public function __construct(
    private readonly RegionsProviderInterface $regions,
    private readonly ?ContrastPairsBuilderInterface $contrast = NULL,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function tokenNames(array $foundation): array {
    $names = match ($foundation['source']) {
      'css' => array_map('strval', (array) ($foundation['tokens'] ?? [])),
      'regions' => array_values($this->regions->getColorAttributes()),
      'palette' => $this->paletteNames(),
      'contrast' => [],
      'scale' => array_merge(
        $this->scaleNames((string) ($foundation['scale'] ?? '')),
        array_map('strval', (array) ($foundation['extra'] ?? [])),
      ),
      default => throw new \InvalidArgumentException(sprintf('Unknown foundation source "%s".', (string) $foundation['source'])),
    };
    foreach ($names as $name) {
      if (preg_match(self::NAME_PATTERN, $name) !== 1) {
        throw new \InvalidArgumentException(sprintf('"%s" is not a valid token name.', $name));
      }
    }
    return $names;
  }

  /**
   * {@inheritdoc}
   */
  public function availability(array $foundation): array {
    $missing = match ($foundation['source']) {
      'palette' => enum_exists(PaletteRole::class) ? [] : ['apex_schemes'],
      'contrast' => $this->contrast?->isAvailable() === TRUE ? [] : ['apex_schemes', 'apex_color'],
      default => [],
    };
    return [
      'available' => $missing === [],
      'missing_modules' => $missing,
      'missing_bundles' => [],
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function build(array $foundation, ?string $region = NULL): array {
    $kind = (string) $foundation['kind'];
    $names = $this->tokenNames($foundation);
    $build = [
      '#theme' => 'apex_patterns_foundation',
      '#kind' => $kind,
      '#tokens' => [],
      '#pairs' => [],
      '#table' => NULL,
      '#contrast' => NULL,
      '#attached' => ['library' => ['apex_patterns/foundations']],
    ];
    if ($foundation['source'] === 'contrast') {
      return $this->withContrast($build, $region ?? self::DEFAULT_REGION);
    }
    if ($kind === 'z') {
      $build['#table'] = $this->layerTable($names);
      return $build;
    }
    foreach ($names as $name) {
      $build['#tokens'][] = [
        'name' => $name,
        'part' => $kind === 'focus' ? substr($name, strlen('--apex-focus-ring-')) : '',
        'attributes' => new Attribute(['style' => '--apex-patterns-token: var(' . $name . ')']),
      ];
    }
    if ($foundation['source'] === 'regions') {
      $build['#pairs'] = $this->colourPairs();
    }
    return $build;
  }

  /**
   * Adds the measured contrast pairs of a region to a foundation build.
   *
   * @param array<string, mixed> $build
   *   The foundation render array.
   * @param string $region
   *   The region whose pairs are measured.
   *
   * @return array<string, mixed>
   *   The render array with `#contrast` and the scheme's cacheability.
   */
  private function withContrast(array $build, string $region): array {
    $result = $this->contrast?->pairs($region);
    if ($result === NULL) {
      $build['#contrast'] = ['region' => $region, 'scheme' => NULL, 'measured' => FALSE, 'rows' => []];
      return $build;
    }
    $rows = [];
    foreach ($result['rows'] as $row) {
      $row['attributes'] = new Attribute(['style' => $row['style']]);
      unset($row['style']);
      $rows[] = $row;
    }
    $build['#contrast'] = [
      'region' => $region,
      'scheme' => $result['scheme'],
      'measured' => $result['measured'],
      'rows' => $rows,
    ];
    $result['cacheability']->applyTo($build);
    return $build;
  }

  /**
   * The scheme palette's custom property names, from the PaletteRole enum.
   *
   * @return list<string>
   *   Names such as `--apex-scheme-ink-light`; empty without apex_schemes.
   */
  private function paletteNames(): array {
    if (!enum_exists(PaletteRole::class)) {
      return [];
    }
    return array_map(
      static fn (PaletteRole $role): string => '--apex-scheme-' . str_replace('_', '-', $role->value),
      PaletteRole::cases(),
    );
  }

  /**
   * Names of a fluid scale family, from the calculator's own constants.
   *
   * @param string $scale
   *   One of type, leading, space.
   *
   * @return list<string>
   *   The custom property names.
   */
  private function scaleNames(string $scale): array {
    $steps = array_map('strval', array_keys(FluidScaleCalculatorInterface::LEADING));
    return match ($scale) {
      'type' => array_map(static fn (string $step): string => '--apex-text-' . $step, $steps),
      'leading' => array_map(static fn (string $step): string => '--apex-leading-' . $step, $steps),
      'space' => array_merge(
        array_map(static fn (string $size): string => '--apex-space-' . $size, array_map('strval', array_keys(FluidScaleCalculatorInterface::SPACE_MULTIPLIERS))),
        array_map(static fn (array $pair): string => '--apex-space-' . $pair[0] . '-' . $pair[1], FluidScaleCalculatorInterface::ONE_UP_PAIRS),
        array_map(static fn (array $pair): string => '--apex-space-' . $pair[0] . '-' . $pair[1], FluidScaleCalculatorInterface::CUSTOM_PAIRS),
      ),
      default => throw new \InvalidArgumentException(sprintf('Unknown scale "%s".', $scale)),
    };
  }

  /**
   * The text-on-ground pairs whose two keys both exist in the regions file.
   *
   * @return list<array<string, mixed>>
   *   Each with foreground, ground (names) and the attributes handing both to
   *   the specimen.
   */
  private function colourPairs(): array {
    $attributes = $this->regions->getColorAttributes();
    $pairs = [];
    foreach (self::COLOUR_PAIRS as [$foreground, $ground]) {
      if (!isset($attributes[$foreground], $attributes[$ground])) {
        continue;
      }
      $pairs[] = [
        'foreground' => $attributes[$foreground],
        'ground' => $attributes[$ground],
        'attributes' => new Attribute(['style' => '--apex-patterns-fg: var(' . $attributes[$foreground] . '); --apex-patterns-bg: var(' . $attributes[$ground] . ')']),
      ];
    }
    return $pairs;
  }

  /**
   * The z-index tokens as a table: a layer has no picture, only an order.
   *
   * @param list<string> $names
   *   The custom property names.
   *
   * @return array<string, mixed>
   *   A table render array.
   */
  private function layerTable(array $names): array {
    $rows = [];
    foreach ($names as $name) {
      $rows[] = [
        ['data' => ['#type' => 'html_tag', '#tag' => 'code', '#value' => $name]],
        [
          'data' => [
            '#type' => 'html_tag',
            '#tag' => 'output',
            '#value' => '',
            '#attributes' => ['class' => ['apex-patterns-token__value'], 'aria-live' => 'off'],
          ],
        ],
      ];
    }
    return [
      '#type' => 'table',
      '#header' => [$this->t('Token'), $this->t('Value')],
      '#rows' => $rows,
      '#attributes' => ['class' => ['apex-patterns-tokens__table']],
    ];
  }

}
