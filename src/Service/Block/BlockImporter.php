<?php

declare(strict_types=1);

namespace Drupal\apex\Service\Block;

use Drupal\apex\Service\ThemeDetectionServiceInterface;
use Drupal\block\BlockInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Extension\ModuleHandlerInterface;
use Drupal\Core\Extension\ThemeHandlerInterface;
use Drupal\Core\Language\LanguageManagerInterface;
use Drupal\Core\State\StateInterface;
use Drupal\language\ConfigurableLanguageManagerInterface;
use Psr\Log\LoggerInterface;

/**
 * Copies another theme's block placements into an APEX theme.
 *
 * Built on core's Block::createDuplicateBlock(), the same call core's
 * block_theme_initialize() uses. Core only does that when the new theme ships
 * no blocks of its own; APEX ships its defaults, so this fills that gap.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class BlockImporter implements BlockImporterInterface {

  /**
   * Core block plugins an APEX theme places itself.
   *
   * A source block with one of these plugins is skipped only when the target
   * theme already has an equivalent block; APEX's own versions are styled and
   * integrated. A target that ships no blocks (a custom sub-theme) gets the
   * source block instead. APEX sub-modules add their own equivalents through
   * hook_apex_block_import_equivalents_alter().
   */
  public const CORE_PROVIDED_PLUGINS = [
    'system_main_block',
    'system_messages_block',
    'page_title_block',
    'local_tasks_block',
    'local_actions_block',
    'system_breadcrumb_block',
    'system_branding_block',
    'system_menu_block:main',
    'system_menu_block:account',
    'system_menu_block:footer',
    'search_form_block',
    'user_login_block',
  ];

  /**
   * State key holding imports already done: target theme => source theme.
   */
  private const STATE_KEY = 'apex.block_imports';

  /**
   * The region an unmatched block is copied into, disabled.
   */
  public const FALLBACK_REGION = 'content';

  /**
   * Constructs a BlockImporter.
   *
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entityTypeManager
   *   The entity type manager.
   * @param \Drupal\Core\Extension\ModuleHandlerInterface $moduleHandler
   *   The module handler, for the equivalents alter hook.
   * @param \Drupal\Core\Extension\ThemeHandlerInterface $themeHandler
   *   The theme handler.
   * @param \Drupal\apex\Service\Block\RegionMapperInterface $regionMapper
   *   The region mapper.
   * @param \Drupal\Core\Language\LanguageManagerInterface $languageManager
   *   The language manager.
   * @param \Drupal\Core\State\StateInterface $state
   *   The state store.
   * @param \Drupal\apex\Service\ThemeDetectionServiceInterface $themeDetection
   *   The theme detection service.
   * @param \Psr\Log\LoggerInterface $logger
   *   The logger.
   */
  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly ModuleHandlerInterface $moduleHandler,
    private readonly ThemeHandlerInterface $themeHandler,
    private readonly RegionMapperInterface $regionMapper,
    private readonly LanguageManagerInterface $languageManager,
    private readonly StateInterface $state,
    private readonly ThemeDetectionServiceInterface $themeDetection,
    private readonly LoggerInterface $logger,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function isImportableSource(string $theme): bool {
    if ($theme === '' || !$this->themeHandler->themeExists($theme)) {
      return FALSE;
    }
    if (str_starts_with($this->themeHandler->getTheme($theme)->getPath(), 'core/')) {
      return FALSE;
    }
    return !$this->themeDetection->isApexBasedTheme($theme);
  }

  /**
   * {@inheritdoc}
   */
  public function forget(string $theme): void {
    $done = $this->state->get(self::STATE_KEY, []);
    if (is_array($done) && isset($done[$theme])) {
      unset($done[$theme]);
      $this->state->set(self::STATE_KEY, $done);
    }
  }

  /**
   * {@inheritdoc}
   */
  public function hasImported(string $theme): bool {
    $done = $this->state->get(self::STATE_KEY, []);
    return is_array($done) && isset($done[$theme]);
  }

  /**
   * {@inheritdoc}
   */
  public function import(string $sourceTheme, string $targetTheme): array {
    $report = [
      'copied' => [],
      'disabled' => [],
      'skipped' => [],
      'errors' => [],
      'translations' => 0,
    ];

    if ($sourceTheme === $targetTheme
      || !$this->themeHandler->themeExists($sourceTheme)
      || !$this->themeHandler->themeExists($targetTheme)
      || !$this->themeDetection->isApexBasedTheme($targetTheme)) {
      $report['errors'][] = sprintf('Cannot import from %s into %s.', $sourceTheme, $targetTheme);
      return $report;
    }

    $sourceRegions = $this->regionLabels($sourceTheme, TRUE);
    $targetRegions = $this->regionLabels($targetTheme, FALSE);
    $storage = $this->entityTypeManager->getStorage('block');
    /** @var list<\Drupal\block\BlockInterface> $targetBlocks */
    $targetBlocks = array_values($storage->loadByProperties(['theme' => $targetTheme]));
    $skipPlugins = $this->pluginsAlreadyPlaced($targetBlocks);

    /** @var array<string, \Drupal\block\BlockInterface> $blocks */
    $blocks = $storage->loadByProperties(['theme' => $sourceTheme]);
    uasort($blocks, static fn (BlockInterface $a, BlockInterface $b): int => $a->getWeight() <=> $b->getWeight());

    foreach ($blocks as $id => $block) {
      // Recursive domain guard: entity storage keys are IDs, but never assume.
      // @phpstan-ignore function.alreadyNarrowedType
      if (!is_string($id)) {
        continue;
      }
      try {
        $this->importOne($block, $id, $sourceTheme, $targetTheme, $sourceRegions, $targetRegions, $skipPlugins, $report);
      }
      catch (\Throwable $e) {
        $report['errors'][] = sprintf('%s: %s', $id, $e->getMessage());
        $this->logger->error('APEX block import: @id failed: @message', [
          '@id' => $id,
          '@message' => $e->getMessage(),
        ]);
      }
    }

    $done = $this->state->get(self::STATE_KEY, []);
    $done = is_array($done) ? $done : [];
    $done[$targetTheme] = $sourceTheme;
    $this->state->set(self::STATE_KEY, $done);
    return $report;
  }

  /**
   * Copies one block.
   *
   * @param \Drupal\block\BlockInterface $block
   *   The source block.
   * @param string $id
   *   The source block ID.
   * @param string $sourceTheme
   *   The source theme.
   * @param string $targetTheme
   *   The target theme.
   * @param array<string, string> $sourceRegions
   *   Source regions, machine name => label.
   * @param array<string, string> $targetRegions
   *   Target visible regions, machine name => label.
   * @param array<string, list<\Drupal\block\BlockInterface>> $skipPlugins
   *   Source plugin ID => the target's blocks that already do its job.
   * @param array{copied: list<string>, disabled: list<string>, skipped: list<string>, errors: list<string>, translations: int} $report
   *   The report, updated in place.
   */
  private function importOne(BlockInterface $block, string $id, string $sourceTheme, string $targetTheme, array $sourceRegions, array $targetRegions, array $skipPlugins, array &$report): void {
    $plugin = $block->getPluginId();

    if (isset($skipPlugins[$plugin])) {
      // Keep the source order: APEX's own block in the same region takes the
      // skipped block's weight, so it lands where the site had it.
      $sourceRegion = $block->getRegion();
      $mapped = $this->regionMapper->map($sourceRegion, $sourceRegions[$sourceRegion] ?? '', $targetRegions);
      $moved = [];
      foreach ($skipPlugins[$plugin] as $apexBlock) {
        if ($apexBlock->getRegion() === $mapped && $apexBlock->getWeight() !== $block->getWeight()) {
          $apexBlock->setWeight($block->getWeight())->save();
          $moved[] = $apexBlock->id();
        }
      }
      $report['skipped'][] = sprintf('%s: APEX already provides this block%s', $id, $moved === [] ? '' : ' (' . implode(', ', $moved) . ' moved to its position)');
      return;
    }
    // Core loads a missing plugin as its 'broken' fallback (BlockManager).
    if ($block->getPlugin()->getPluginId() === 'broken') {
      $report['skipped'][] = sprintf('%s: its module is not installed (%s)', $id, $plugin);
      return;
    }

    $sourceRegion = $block->getRegion();
    $target = $this->regionMapper->map($sourceRegion, $sourceRegions[$sourceRegion] ?? '', $targetRegions);

    $newId = $this->uniqueId($id, $sourceTheme, $targetTheme);
    $copy = $block->createDuplicateBlock($newId, $targetTheme);
    $copy->setRegion($target ?? self::FALLBACK_REGION);
    if ($target === NULL) {
      $copy->disable();
    }
    // Sub-modules may adapt the copy, e.g. apex_menu turns a core menu block
    // into its own; the values carry the target region.
    $values = $copy->toArray();
    $this->moduleHandler->alter('apex_block_import_values', $values);
    $copy = $this->entityTypeManager->getStorage('block')->create($values);
    $copy->save();

    try {
      $report['translations'] += $this->copyTranslations($id, $newId);
    }
    catch (\Throwable $e) {
      // The block itself was copied; only its translations are missing.
      $report['errors'][] = sprintf('%s: translations not copied: %s', $newId, $e->getMessage());
    }

    if ($target === NULL) {
      $report['disabled'][] = sprintf('%s: region "%s" has no match, copied disabled into Content', $newId, $sourceRegion);
    }
    else {
      $report['copied'][] = sprintf('%s: %s -> %s', $newId, $sourceRegion, $target);
    }
  }

  /**
   * Finds the source plugins whose job the target theme already does.
   *
   * @param list<\Drupal\block\BlockInterface> $targetBlocks
   *   The blocks the target theme already has.
   *
   * @return array<string, list<\Drupal\block\BlockInterface>>
   *   Source plugin ID => the target's blocks that do its job.
   */
  private function pluginsAlreadyPlaced(array $targetBlocks): array {
    $equivalents = [];
    foreach (self::CORE_PROVIDED_PLUGINS as $plugin) {
      $equivalents[$plugin] = [$plugin];
    }
    $this->moduleHandler->alter('apex_block_import_equivalents', $equivalents);

    $skip = [];
    foreach ($equivalents as $plugin => $list) {
      if (!is_string($plugin) || !is_array($list)) {
        continue;
      }
      $matches = array_values(array_filter(
        $targetBlocks,
        static fn (BlockInterface $existing): bool => in_array($existing->getPluginId(), $list, TRUE),
      ));
      if ($matches !== []) {
        $skip[$plugin] = $matches;
      }
    }
    return $skip;
  }

  /**
   * Returns a theme's regions.
   *
   * @param string $theme
   *   The theme machine name.
   * @param bool $includeHidden
   *   Whether to include regions listed in regions_hidden.
   *
   * @return array<string, string>
   *   Region machine name => label.
   */
  private function regionLabels(string $theme, bool $includeHidden): array {
    $info = $this->themeHandler->getTheme($theme)->info;
    $regions = [];
    foreach ($info['regions'] ?? [] as $machine => $label) {
      $regions[(string) $machine] = (string) $label;
    }
    if (!$includeHidden) {
      $regions = array_diff_key($regions, array_flip($info['regions_hidden'] ?? []));
    }
    return $regions;
  }

  /**
   * Builds a block ID that is free in the block storage.
   *
   * @param string $id
   *   The source block ID.
   * @param string $sourceTheme
   *   The source theme.
   * @param string $targetTheme
   *   The target theme.
   *
   * @return string
   *   An unused block ID.
   */
  private function uniqueId(string $id, string $sourceTheme, string $targetTheme): string {
    $base = str_starts_with($id, $sourceTheme . '_') ? substr($id, strlen($sourceTheme) + 1) : $id;
    $base = $targetTheme . '_' . $base;
    $storage = $this->entityTypeManager->getStorage('block');
    $candidate = $base;
    $n = 2;
    while ($storage->load($candidate) !== NULL) {
      $candidate = $base . '_' . $n++;
    }
    return $candidate;
  }

  /**
   * Copies a block's config translations to its copy.
   *
   * @param string $sourceId
   *   The source block ID.
   * @param string $newId
   *   The copy's block ID.
   *
   * @return int
   *   The number of translations copied.
   */
  private function copyTranslations(string $sourceId, string $newId): int {
    if (!$this->languageManager instanceof ConfigurableLanguageManagerInterface) {
      return 0;
    }
    $copied = 0;
    foreach (array_keys($this->languageManager->getLanguages()) as $langcode) {
      $override = $this->languageManager->getLanguageConfigOverride($langcode, 'block.block.' . $sourceId);
      $data = $override->get();
      if ($override->isNew() || $data === [] || $data === NULL) {
        continue;
      }
      $this->languageManager->getLanguageConfigOverride($langcode, 'block.block.' . $newId)
        ->setData($data)
        ->save();
      $copied++;
    }
    return $copied;
  }

}
