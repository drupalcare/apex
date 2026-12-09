<?php

declare(strict_types=1);

namespace Drupal\apex_blueprint\Service\Blueprint;

use Drupal\apex\Service\Feature\ApexFeatureRegistryInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\StringTranslation\TranslatableMarkup;

/**
 * Lists what a region or container can do, from settings that really exist.
 *
 * Each feature is an EXACT setting-key pattern with the region (or container
 * group) put in `{id}`, and it is listed only when that exact key is owned by
 * an installed module on this site
 * (ApexFeatureRegistryInterface::getSettingsOwnership()). Matching a region
 * name anywhere in a key would claim false features: `table__header_bg` is a
 * table's header, `search__highlight_on` is search highlighting. The public
 * blueprint page sells these lines, so a feature is never shown that the site
 * cannot actually do.
 *
 * Known debt: the patterns live here, not with the modules that own the
 * settings. The intended home is a declaration each module makes beside its
 * feature provider (docs/planning/NEXT-SESSION.md, item 6a);
 * RegionFeaturesPatternDriftTest fails if a pattern stops matching any
 * shipped setting, so a rename cannot leave a stale claim.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class RegionFeatures implements RegionFeaturesInterface {

  use StringTranslationTrait;

  /**
   * Region features: the exact key pattern and its label key (see label()).
   *
   * Lists rather than maps, so no foreach key reaches a method call (the
   * recursive-domain-guard sniff) — the same shape BlueprintRenderer uses.
   *
   * @var list<array{pattern: string, label: string}>
   */
  private const REGION = [
    ['pattern' => 'region_backgrounds__{id}__color_hex', 'label' => 'background'],
    ['pattern' => 'display__{id}_visibility', 'label' => 'visibility'],
    ['pattern' => 'style__{id}_align', 'label' => 'align'],
    // One line for both axes: the block key always ships beside this one
    // (SchemaDefaultsDriftTest::testPaddingOffDefaultsMatchOwner).
    ['pattern' => 'width__{id}_padding_inline_off_on', 'label' => 'padding'],
    ['pattern' => 'a11y__aria_{id}_on', 'label' => 'landmark'],
  ];

  /**
   * Container features.
   *
   * @var list<array{pattern: string, label: string}>
   */
  private const CONTAINER = [
    ['pattern' => 'layout__{id}_2col', 'label' => 'columns'],
    ['pattern' => 'layout__{id}_collapse_breakpoint', 'label' => 'breakpoint'],
    ['pattern' => 'width__{id}_container_fullwidth_on', 'label' => 'fullwidth'],
    ['pattern' => 'animation__region_{id}_border_on', 'label' => 'border'],
  ];

  /**
   * Site-wide container features, with the containers they apply to.
   *
   * Smart collapse leaves main alone (LayoutCssGenerator::buildCollapseCss);
   * mobile order and the sidebar toggle are main's alone.
   *
   * @var list<array{pattern: string, label: string, groups: list<string>}>
   */
  private const CONTAINER_GLOBAL = [
    ['pattern' => 'layout__collapse_on', 'label' => 'smart_collapse', 'groups' => ['top', 'bottom', 'footer']],
    ['pattern' => 'layout__mobile_order', 'label' => 'mobile_order', 'groups' => ['main']],
    ['pattern' => 'layout__sidebar_collapse_on', 'label' => 'sidebar_toggle', 'groups' => ['main']],
  ];

  /**
   * The owned setting keys, once per request.
   *
   * @var array<string, true>|null
   */
  private ?array $owned = NULL;

  /**
   * Constructs a RegionFeatures service.
   *
   * @param \Drupal\apex\Service\Feature\ApexFeatureRegistryInterface $featureRegistry
   *   Answers which setting keys installed modules own.
   */
  public function __construct(
    private readonly ApexFeatureRegistryInterface $featureRegistry,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function forRegion(string $regionId): array {
    return $this->collect(self::REGION, $regionId);
  }

  /**
   * {@inheritdoc}
   */
  public function forContainer(string $group): array {
    $lines = $this->collect(self::CONTAINER, $group);
    foreach (self::CONTAINER_GLOBAL as $feature) {
      if (in_array($group, $feature['groups'], TRUE) && $this->owns($feature['pattern'])) {
        $lines[] = (string) $this->label($feature['label']);
      }
    }
    return $lines;
  }

  /**
   * {@inheritdoc}
   */
  public function patterns(): array {
    return array_column(
      [...self::REGION, ...self::CONTAINER, ...self::CONTAINER_GLOBAL],
      'pattern',
    );
  }

  /**
   * The translated lines whose exact key exists for this id.
   *
   * @param list<array{pattern: string, label: string}> $patterns
   *   The features to test.
   * @param string $id
   *   The region or container group.
   *
   * @return list<string>
   *   Translated feature lines.
   */
  private function collect(array $patterns, string $id): array {
    $lines = [];
    foreach ($patterns as $feature) {
      if ($this->owns(str_replace('{id}', $id, $feature['pattern']))) {
        $lines[] = (string) $this->label($feature['label']);
      }
    }
    return $lines;
  }

  /**
   * Whether an installed module owns this exact setting key.
   *
   * @param string $key
   *   The setting key.
   *
   * @return bool
   *   TRUE when the key is owned on this site.
   */
  private function owns(string $key): bool {
    if ($this->owned === NULL) {
      $this->owned = array_fill_keys(
        array_keys($this->featureRegistry->getSettingsOwnership()),
        TRUE,
      );
    }
    return isset($this->owned[$key]);
  }

  /**
   * The marketing line for a feature, as a literal for translators.
   *
   * @param string $key
   *   The label key.
   *
   * @return \Drupal\Core\StringTranslation\TranslatableMarkup
   *   The line.
   */
  private function label(string $key): TranslatableMarkup {
    return match ($key) {
      'background' => $this->t('Its own background: color, gradient or image'),
      'visibility' => $this->t('Show it everywhere, on the home page only, or everywhere but home'),
      'align' => $this->t('Its own content alignment'),
      'padding' => $this->t('Side padding and top and bottom padding, each on or off'),
      'landmark' => $this->t('Its own accessible landmark label'),
      'columns' => $this->t('Split into the columns you choose'),
      'breakpoint' => $this->t('Stacks into one column at its own breakpoint'),
      'fullwidth' => $this->t('Full width or boxed'),
      'border' => $this->t('Animated border'),
      'smart_collapse' => $this->t('Smart 2+1 or 2x2 grid on tablets'),
      'mobile_order' => $this->t('You choose the order on phones'),
      'sidebar_toggle' => $this->t('Sidebars can be hidden with a button'),
      default => $this->t('@key', ['@key' => $key]),
    };
  }

}
