<?php

declare(strict_types=1);

namespace Drupal\apex_theme_settings\Service\Settings;

use Drupal\apex\Service\RegionBlockStatusServiceInterface;
use Drupal\apex\Service\RegionsProviderInterface;
use Drupal\Core\Extension\Exception\UnknownExtensionException;
use Drupal\Core\Extension\ThemeHandlerInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\Url;

/**
 * Provides theme settings helper service.
 *
 * Handles region organization, block status detection, and status messaging
 * for the APEX theme settings form.
 *
 * @package Drupal\apex_theme_settings\Service\Settings
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
  */
final class ThemeSettingsHelper implements ThemeSettingsHelperInterface {

  use StringTranslationTrait;

  /**
   * Constructs a ThemeSettingsHelper service.
   *
   * @param \Drupal\apex\Service\RegionBlockStatusServiceInterface $regionBlockStatus
   *   The region block status service.
   * @param \Drupal\apex\Service\RegionsProviderInterface $regionsProvider
   *   The canonical region roster, which owns container membership.
   * @param \Drupal\Core\Extension\ThemeHandlerInterface $themeHandler
   *   The theme handler, which owns the list of a theme's regions.
   */
  public function __construct(
    private readonly RegionBlockStatusServiceInterface $regionBlockStatus,
    private readonly RegionsProviderInterface $regionsProvider,
    private readonly ThemeHandlerInterface $themeHandler,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function getRegionsWithBlocks(string $themeName): array {
    $regions = [];
    $allRegions = $this->getThemeRegions($themeName);
    foreach (array_keys($allRegions) as $regionId) {
      if (!is_string($regionId)) {
        continue;
      }
      if ($this->regionBlockStatus->regionHasBlocks(
        $regionId,
        $themeName,
      )) {
        $regions[] = $regionId;
      }
    }
    return $regions;
  }

  /**
   * {@inheritdoc}
   */
  public function countEnabledRegionsPerContainer(
    string $themeName,
  ): array {
    return $this->regionBlockStatus
      ->countEnabledRegionsPerContainer($themeName);
  }

  /**
   * {@inheritdoc}
   */
  public function getRegionStatus(
    string $region,
    string $themeName,
  ): string {
    return $this->regionBlockStatus
      ->getRegionStatus($region, $themeName);
  }

  /**
   * {@inheritdoc}
   */
  public function regionHasEnabledBlocks(
    string $region,
    string $themeName,
  ): bool {
    return $this->regionBlockStatus
      ->regionHasEnabledBlocks($region, $themeName);
  }

  /**
   * {@inheritdoc}
   */
  public function buildStatusDashboard(string $themeName): array {
    $themeRegions = $this->getThemeRegions($themeName);
    $containerLabels = $this->containerGroupLabels();
    $stateLabels = [
      RegionBlockStatusServiceInterface::STATUS_ENABLED => $this->t('Enabled'),
      RegionBlockStatusServiceInterface::STATUS_DISABLED => $this->t('Disabled'),
      RegionBlockStatusServiceInterface::STATUS_EMPTY => $this->t('Empty'),
    ];

    // One card per container: its regions in page order, each with its
    // state, so the card is a small map of the container rather than a bare
    // number. The three state names and colors match the Solo theme's own
    // region message (Enabled green, Disabled blue, Empty red).
    // `apex.regions.yml` owns membership; regions the theme does not declare
    // are skipped.
    $cards = [];
    foreach ($this->regionsProvider->getContainerRegions() as $group => $regionIds) {
      if (!isset($containerLabels[$group])) {
        continue;
      }
      $regions = [];
      $active = 0;
      foreach ($regionIds as $regionId) {
        if (!isset($themeRegions[$regionId])) {
          continue;
        }
        $state = $this->getRegionStatus($regionId, $themeName);
        if ($state === RegionBlockStatusServiceInterface::STATUS_ENABLED) {
          $active++;
        }
        $regions[] = [
          'state' => $state,
          'wide' => $regionId === 'content',
          'title' => $this->t('@region: @state', [
            '@region' => $themeRegions[$regionId],
            '@state' => $stateLabels[$state] ?? $state,
          ]),
        ];
      }
      $cards[] = [
        'label' => $containerLabels[$group],
        'zero' => $active === 0,
        'summary' => $this->t('@active of @total enabled', [
          '@active' => $active,
          '@total' => count($regions),
        ]),
        'regions' => $regions,
      ];
    }

    return [
      '#type' => 'inline_template',
      '#template' => '<section class="apex-admin-status" aria-labelledby="apex-admin-status-title" data-apex-section="apex_status_dashboard" data-apex-group="{{ group }}"{{ current ? \' data-apex-current\' }}>
  <div class="apex-admin-status__header">
    <h3 class="apex-admin-status__title" id="apex-admin-status-title">{{ title }}</h3>
    <a href="{{ blocks_url }}" class="apex-admin-status__link">{{ link_text }}</a>
  </div>
  <ul class="apex-admin-status__grid">
{% for card in cards %}    <li class="apex-admin-status__card">
      <div class="apex-admin-status__card-head">
        <span class="apex-admin-status__label">{{ card.label }}</span>
        <span class="apex-admin-status__count{{ card.zero ? \' apex-admin-status__count--zero\' }}">{{ card.summary }}</span>
      </div>
      <ul class="apex-admin-status__map">
{% for region in card.regions %}        <li class="apex-admin-status__region apex-admin-status__region--{{ region.state }}{{ region.wide ? \' apex-admin-status__region--wide\' }}" title="{{ region.title }}"><span class="visually-hidden">{{ region.title }}</span></li>
{% endfor %}      </ul>
    </li>
{% endfor %}  </ul>
  <ul class="apex-admin-status__legend">
{% for definition in definitions %}    <li class="apex-admin-status__key apex-admin-status__key--{{ definition.state }}"><strong>{{ definition.label }}</strong> {{ definition.text }}</li>
{% endfor %}  </ul>
  <p class="apex-admin-status__help">{{ help }}</p>
</section>',
      '#context' => [
        'title' => $this->t('Grouped Region Overview'),
        'link_text' => $this->t('Manage Blocks'),
        'group' => AccordionIconRegistry::groupOf('apex_status_dashboard'),
        'help' => $this->t('Every region has its own settings. Empty regions are not shown on this page.'),
        'blocks_url' => Url::fromRoute('block.admin_display')->toString(),
        'cards' => $cards,
        'definitions' => [
          [
            'state' => RegionBlockStatusServiceInterface::STATUS_ENABLED,
            'label' => $this->t('Enabled'),
            'text' => $this->t('at least one active block'),
          ],
          [
            'state' => RegionBlockStatusServiceInterface::STATUS_DISABLED,
            'label' => $this->t('Disabled'),
            'text' => $this->t('has blocks, all inactive'),
          ],
          [
            'state' => RegionBlockStatusServiceInterface::STATUS_EMPTY,
            'label' => $this->t('Empty'),
            'text' => $this->t('no blocks'),
          ],
        ],
      ],
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function getThemeRegions(string $themeName): array {
    // Replaces the deprecated `system_region_list($themeName,
    // REGIONS_VISIBLE)`, which delegated to this method
    // (`core/modules/system/system.module:348`). The catch is needed:
    // system_region_list() caught `UnknownExtensionException` and returned `[]`
    // (`core/modules/system/system.module:343-346`), while `getTheme()` throws.
    try {
      $extension = $this->themeHandler->getTheme($themeName);
    }
    catch (UnknownExtensionException) {
      return [];
    }
    // Drupal 11.4+ returns a Theme, which lists its own regions.
    // @phpstan-ignore function.alreadyNarrowedType (true on 11.4+, not 11.3)
    if (is_callable([$extension, 'listVisibleRegions'])) {
      return $extension->listVisibleRegions();
    }
    // Drupal 11.3 returns a plain Extension and has no Theme class. Same
    // result as 11.3's system_region_list($themeName, REGIONS_VISIBLE)
    // (11.3.x core/modules/system/system.module:309-328). Keep in step with
    // RegionBlockStatusService::listVisibleRegions() in the apex module.
    // @phpstan-ignore deadCode.unreachable (reached on Drupal 11.3)
    $hidden = array_flip($extension->info['regions_hidden'] ?? []);
    $regions = [];
    foreach ($extension->info['regions'] ?? [] as $name => $label) {
      if (!isset($hidden[$name])) {
        // phpcs:ignore Drupal.Semantics.FunctionT.NotLiteralString
        $regions[$name] = new TranslatableMarkup($label);
      }
    }
    return $regions;
  }

  /**
   * {@inheritdoc}
   */
  public function getOrganizedRegions(string $themeName): array {
    $allRegions = $this->getThemeRegions($themeName);
    $regionsWithBlocks = $this->getRegionsWithBlocks($themeName);

    // Filter out hidden regions that should never show settings.
    $allRegions = array_filter(
      $allRegions,
      static fn($regionId) => !in_array($regionId, self::HIDDEN_REGIONS, TRUE),
      ARRAY_FILTER_USE_KEY
    );

    // `apex.regions.yml` owns container membership; only the container labels
    // (UI strings this form owns) are local.
    $containerLabels = $this->containerGroupLabels();

    $containerDefinitions = [];
    foreach ($this->regionsProvider->getContainerRegions() as $group => $regions) {
      $containerDefinitions[$group . '_container'] = [
        'label' => $containerLabels[$group] ?? $this->t('@group Container', [
          '@group' => ucfirst(str_replace('_', ' ', $group)),
        ]),
        'regions' => $regions,
      ];
    }

    // Track which regions belong to containers.
    $containerRegionIds = [];
    foreach ($containerDefinitions as $containerDef) {
      $containerRegionIds = array_merge($containerRegionIds, $containerDef['regions']);
    }

    // Build containers with only regions that exist in the theme.
    $containers = [];
    foreach ($containerDefinitions as $containerId => $containerDef) {
      $containerRegions = [];
      foreach ($containerDef['regions'] as $regionId) {
        if (isset($allRegions[$regionId])) {
          $hasEnabledBlocks = $this->regionHasEnabledBlocks($regionId, $themeName);
          $containerRegions[$regionId] = [
            'label' => (string) $allRegions[$regionId],
            'has_blocks' => $hasEnabledBlocks,
            'status' => $this->getRegionStatus($regionId, $themeName),
          ];
        }
      }

      // Only include container if it has at least one region with enabled
      // blocks.
      $hasBlocks = !empty(array_filter($containerRegions, static fn($r) => $r['has_blocks']));
      if ($hasBlocks) {
        $containers[$containerId] = [
          'label' => $containerDef['label'],
          'regions' => $containerRegions,
        ];
      }
    }

    // Build singles (regions not in containers).
    // Only include regions with enabled blocks.
    $singles = [];
    foreach ($allRegions as $regionId => $label) {
      if (!is_string($regionId)) {
        continue;
      }
      if (!in_array($regionId, $containerRegionIds, TRUE)) {
        $hasEnabledBlocks = $this->regionHasEnabledBlocks($regionId, $themeName);
        if ($hasEnabledBlocks) {
          $singles[$regionId] = [
            'label' => (string) $label,
            'has_blocks' => TRUE,
            'status' => $this->getRegionStatus($regionId, $themeName),
          ];
        }
      }
    }

    return [
      'all' => $allRegions,
      'with_blocks' => $regionsWithBlocks,
      'containers' => $containers,
      'singles' => $singles,
    ];
  }

  /**
   * Returns the translated container labels, keyed by container group.
   *
   * Documented exception to "apex.regions.yml owns the roster": the roster
   * (which regions belong to which container) is read from that file, but
   * these labels are UI strings this form owns and must be translatable, so
   * they are not read from the YAML. A group missing here falls back to a
   * generated label at the call site. Roster drift is guarded by
   * RegionRosterDriftTest.
   *
   * @return array<string, \Drupal\Core\StringTranslation\TranslatableMarkup|string>
   *   Labels keyed by container group (top, main, bottom, footer).
   */
  private function containerGroupLabels(): array {
    return [
      'top' => $this->t('Top Container'),
      'main' => $this->t('Main Container'),
      'bottom' => $this->t('Bottom Container'),
      'footer' => $this->t('Footer Container'),
    ];
  }

}
