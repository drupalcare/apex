<?php

declare(strict_types=1);

namespace Drupal\apex_schemes\Service\ColorScheme;

use Drupal\apex_schemes\ApexSchemesDefaults;
use Drupal\apex_schemes\ColorSchemeRuleInterface;
use Drupal\apex_schemes\GroundSet;
use Drupal\apex_schemes\SchemeMode;
use Drupal\Component\Plugin\Exception\ContextException;
use Drupal\Component\Plugin\Exception\MissingValueContextException;
use Drupal\Core\Cache\CacheableDependencyInterface;
use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Condition\ConditionAccessResolverTrait;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Extension\ThemeHandlerInterface;
use Drupal\Core\Extension\ThemeSettingsProvider;
use Drupal\Core\Plugin\Context\ContextHandlerInterface;
use Drupal\Core\Plugin\Context\ContextRepositoryInterface;
use Drupal\Core\Plugin\ContextAwarePluginInterface;
use Drupal\apex\Service\ThemeDetectionServiceInterface;

/**
 * Evaluates color scheme rules and determines which scheme to load.
 *
 * @package Drupal\apex_schemes\Service\ColorScheme
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
  */
final class ColorSchemeNegotiator implements ColorSchemeNegotiatorInterface {

  use ConditionAccessResolverTrait;

  /**
   * Constructs a ColorSchemeNegotiator object.
   *
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entityTypeManager
   *   The entity type manager.
   * @param \Drupal\Core\Plugin\Context\ContextHandlerInterface $contextHandler
   *   The context handler.
   * @param \Drupal\Core\Plugin\Context\ContextRepositoryInterface $contextRepository
   *   The context repository.
   * @param \Drupal\apex\Service\ThemeDetectionServiceInterface $themeDetection
   *   The theme detection service.
   * @param \Drupal\Core\Extension\ThemeSettingsProvider $themeSettingsProvider
   *   The theme settings provider.
   * @param \Drupal\apex_schemes\Service\ColorScheme\ColorSchemeRegistryInterface $registry
   *   The scheme registry, used to skip rules whose scheme no longer exists
   *   and to tell a predefined scheme from one that owns its own answers.
   * @param \Drupal\Core\Extension\ThemeHandlerInterface $themeHandler
   *   Lists the installed themes for ::usedSelections() and answers
   *   ColorSchemeRuleInterface::resolveTheme().
   * @param \Drupal\Core\Config\ConfigFactoryInterface $configFactory
   *   Names the default theme, whose answers a rule without its own takes.
   */
  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly ContextHandlerInterface $contextHandler,
    private readonly ContextRepositoryInterface $contextRepository,
    private readonly ThemeDetectionServiceInterface $themeDetection,
    private readonly ThemeSettingsProvider $themeSettingsProvider,
    private readonly ColorSchemeRegistryInterface $registry,
    private readonly ThemeHandlerInterface $themeHandler,
    private readonly ConfigFactoryInterface $configFactory,
  ) {}

  /**
   * This request's negotiation results, keyed by theme name.
   *
   * @var array<string, \Drupal\apex_schemes\Service\ColorScheme\ColorSchemeNegotiationResult>
   */
  private array $negotiated = [];

  /**
   * {@inheritdoc}
   */
  public function getOverridingRules(): array {
    try {
      $storage = $this->entityTypeManager
        ->getStorage('color_scheme_rule');
    }
    catch (\Exception) {
      return [];
    }

    $ids = $storage->getQuery()
      ->condition('status', TRUE)
      ->sort('weight')
      ->accessCheck(FALSE)
      ->execute();

    if (empty($ids)) {
      return [];
    }

    return array_values(array_filter(
      $storage->loadMultiple($ids),
      static fn($rule): bool => $rule instanceof ColorSchemeRuleInterface,
    ));
  }

  /**
   * {@inheritdoc}
   *
   * Memoized per theme for the life of this service, which is one request:
   * the page attachments and the html preprocess both ask, and the rules,
   * their conditions and the theme settings cannot change between the two.
   * The result is immutable, so sharing it is safe.
   */
  public function negotiate(
    ?string $themeName = NULL,
  ): ColorSchemeNegotiationResult {
    $themeName ??= $this->themeDetection->getActiveThemeName();

    return $this->negotiated[$themeName] ??= $this->negotiateFor($themeName);
  }

  /**
   * {@inheritdoc}
   */
  public function reset(): void {
    $this->negotiated = [];
  }

  /**
   * Negotiates the scheme for one theme, uncached.
   *
   * @param string $themeName
   *   The theme being rendered.
   *
   * @return \Drupal\apex_schemes\Service\ColorScheme\ColorSchemeNegotiationResult
   *   The result.
   */
  private function negotiateFor(string $themeName): ColorSchemeNegotiationResult {
    $cacheability = new CacheableMetadata();

    // Always depend on theme settings config.
    $cacheability->addCacheTags([
      'config:' . $themeName . '.settings',
      'apex_color_schemes',
    ]);

    // Not an APEX theme — return early with metadata.
    if (!$this->themeDetection->isApexTheme()) {
      return new ColorSchemeNegotiationResult(
        NULL,
        $cacheability,
      );
    }

    $rules = $this->getOverridingRules();

    foreach ($rules as $rule) {
      // Collect cache metadata from every rule entity.
      $cacheability->addCacheableDependency($rule);

      $schemeId = $rule->getSchemeId();
      if (empty($schemeId)) {
        continue;
      }

      $conditions = $rule->getVisibilityConditions();
      $conjunction = $rule->getConjunction();

      // Resolve context-aware conditions.
      $resolved = [];
      $skipRule = FALSE;
      foreach ($conditions as $conditionId => $condition) {
        if ($condition instanceof ContextAwarePluginInterface) {
          try {
            $contexts = $this->contextRepository
              ->getRuntimeContexts(
                array_values(
                  $condition->getContextMapping(),
                ),
              );
            $this->contextHandler
              ->applyContextMapping($condition, $contexts);
          }
          catch (MissingValueContextException) {
            // The context exists but has no value: stays cacheable, as in
            // core (BlockAccessControlHandler.php:96-98, :113-118).
            $this->collectConditionCacheability($cacheability, $condition);
            // An unavailable context cannot be evaluated. Under AND skip the
            // whole rule; under OR drop only this condition, since the rest
            // can still satisfy it. Any other conjunction is treated as AND.
            if ($conjunction !== 'or') {
              $skipRule = TRUE;
              break;
            }
            continue;
          }
          catch (ContextException) {
            // A missing context may hide cacheable metadata, so the result
            // must not be cached (BlockAccessControlHandler.php:99-101 sets
            // the flag, :107-111 applies max-age 0).
            $cacheability->setCacheMaxAge(0);
            $this->collectConditionCacheability($cacheability, $condition);
            if ($conjunction !== 'or') {
              $skipRule = TRUE;
              break;
            }
            continue;
          }
        }
        // Collect cacheability AFTER context mapping: user_role and
        // entity_bundle report user.roles / route only once their contexts
        // are applied (core: BlockAccessControlHandler::checkAccess() maps at
        // :92, then mergeCacheabilityFromConditions() at :145). The repository
        // contexts are deliberately NOT merged: applyContextMapping() already
        // copies their cacheability onto the plugin's own context
        // (ContextHandler.php:100-103), and core merges only the conditions
        // (:145-168); merging them would leak e.g. 'user' (added by
        // CurrentUserContext.php:64-66) into the result.
        $this->collectConditionCacheability($cacheability, $condition);
        $resolved[$conditionId] = $condition;
      }

      if ($skipRule) {
        continue;
      }

      if ($this->resolveConditions($resolved, $conjunction)) {
        // Skip a rule whose scheme was deleted or renamed so a lower-
        // priority rule or the global default still applies — an orphaned
        // rule must not swallow the page's scheme.
        if (!$this->registry->schemeExists($schemeId)) {
          continue;
        }
        return $this->result(
          $this->select($schemeId, $rule, $themeName, $cacheability),
          $cacheability,
          $themeName,
        );
      }
    }

    // Fallback: the theme's own setting.
    $fallbackId = $this->themeSchemeId($themeName);

    return $this->result(
      $fallbackId === NULL ? NULL : $this->select($fallbackId, NULL, $themeName),
      $cacheability,
      $themeName,
    );
  }

  /**
   * Merges a condition's cache tags, contexts and max-age into the result.
   *
   * @param \Drupal\Core\Cache\CacheableMetadata $cacheability
   *   Receives the condition's metadata.
   * @param object $condition
   *   The condition plugin.
   */
  private function collectConditionCacheability(CacheableMetadata $cacheability, object $condition): void {
    if ($condition instanceof CacheableDependencyInterface) {
      $cacheability->addCacheableDependency($condition);
    }
  }

  /**
   * {@inheritdoc}
   */
  public function usedSelections(): array {
    $used = [];

    foreach ($this->getOverridingRules() as $rule) {
      $schemeId = $rule->getSchemeId();
      if ($schemeId === NULL || $schemeId === '' || !$this->registry->schemeExists($schemeId)) {
        continue;
      }
      $selection = $this->select($schemeId, $rule, '');
      $used[$selection->key()] = $selection;
    }

    foreach (array_keys($this->themeHandler->listInfo()) as $themeName) {
      if (!is_string($themeName) || !$this->themeDetection->isApexBasedTheme($themeName)) {
        continue;
      }
      $schemeId = $this->themeSchemeId($themeName);
      if ($schemeId === NULL) {
        continue;
      }
      $selection = $this->select($schemeId, NULL, $themeName);
      $used[$selection->key()] = $selection;
    }

    return array_values($used);
  }

  /**
   * The scheme a theme's own settings choose, or NULL for none.
   *
   * @param string $themeName
   *   The theme.
   *
   * @return string|null
   *   An existing scheme id, or NULL when unset, cleared or deleted.
   */
  private function themeSchemeId(string $themeName): ?string {
    $setting = $this->themeSettingsProvider->getSetting(
      'schemes__active',
      $themeName,
    );
    if (!is_string($setting) || in_array($setting, ['', 'none', '_none'], TRUE)) {
      return NULL;
    }

    // A global default pointing at a removed scheme yields no scheme rather
    // than a broken link.
    return $this->registry->schemeExists($setting) ? $setting : NULL;
  }

  /**
   * Resolves a scheme to the selection a page renders: the one resolver.
   *
   * Shared by ::negotiate() and ::usedSelections(), so "what this page shows"
   * and "what is in use" cannot be worked out two ways.
   *
   * - A custom or signature scheme owns its mode and backgrounds: NULL.
   * - A predefined scheme chosen by a rule takes the rule's own answers. A
   *   rule saved before it stored them (NULL), or holding a value the
   *   vocabulary does not know, takes the answers of the theme
   *   ColorSchemeRuleInterface::resolveTheme() names (owner ruling A1).
   * - A predefined scheme chosen by theme settings takes that theme's
   *   answers (assumption A2: the active theme, not the default).
   *
   * Every answer is coerced, so a value imported past the schema's Choice
   * constraint still names a real style sheet.
   *
   * @param string $schemeId
   *   An existing scheme id.
   * @param \Drupal\apex_schemes\ColorSchemeRuleInterface|null $rule
   *   The rule that chose it, or NULL for theme settings.
   * @param string $themeName
   *   The theme whose settings choose it; unused for a rule.
   * @param \Drupal\Core\Cache\CacheableMetadata|null $cacheability
   *   Receives the settings a rule's answers were read from, when it had to
   *   borrow them; NULL when the caller is not rendering a page.
   *
   * @return \Drupal\apex_schemes\Service\ColorScheme\SchemeSelection
   *   The selection.
   */
  private function select(
    string $schemeId,
    ?ColorSchemeRuleInterface $rule,
    string $themeName,
    ?CacheableMetadata $cacheability = NULL,
  ): SchemeSelection {
    $type = $this->registry->getScheme($schemeId)['type'] ?? NULL;
    if ($type !== 'predefined') {
      return new SchemeSelection($schemeId, NULL, NULL);
    }

    $mode = $rule?->getSchemeMode();
    $groundSet = $rule?->getGroundSet();
    if ($rule !== NULL && ($mode === NULL || $groundSet === NULL)) {
      $default = $this->configFactory->get('system.theme')->get('default');
      $themeName = $rule->resolveTheme(
        $this->themeHandler,
        is_string($default) ? $default : NULL,
      );
      $cacheability?->addCacheTags([
        'config:system.theme',
        'config:' . $themeName . '.settings',
      ]);
    }

    return new SchemeSelection(
      $schemeId,
      $mode ?? $this->themeMode($themeName),
      $groundSet ?? GroundSet::coerce(
        $themeName === ''
          ? NULL
          : $this->themeSettingsProvider->getSetting('schemes__ground_set', $themeName),
      ),
    );
  }

  /**
   * A theme's own page mode setting, coerced to a real mode.
   *
   * @param string $themeName
   *   The theme, or '' for none.
   *
   * @return \Drupal\apex_schemes\SchemeMode
   *   The mode; the shipped default when unset or unknown.
   */
  private function themeMode(string $themeName): SchemeMode {
    return SchemeMode::coerce(
      $themeName === ''
        ? NULL
        : $this->themeSettingsProvider->getSetting('schemes__mode', $themeName),
      SchemeMode::from(ApexSchemesDefaults::MODE),
    );
  }

  /**
   * Builds the result for a selection, or for no scheme.
   *
   * @param \Drupal\apex_schemes\Service\ColorScheme\SchemeSelection|null $selection
   *   The selection, or NULL when no scheme applies.
   * @param \Drupal\Core\Cache\CacheableMetadata $cacheability
   *   The metadata collected so far.
   * @param string $themeName
   *   The theme being rendered.
   *
   * @return \Drupal\apex_schemes\Service\ColorScheme\ColorSchemeNegotiationResult
   *   The result. Its page mode is the selection's mode, else the theme's own
   *   setting (owner ruling Q3).
   */
  private function result(
    ?SchemeSelection $selection,
    CacheableMetadata $cacheability,
    string $themeName,
  ): ColorSchemeNegotiationResult {
    return new ColorSchemeNegotiationResult(
      $selection?->schemeId,
      $cacheability,
      $selection?->mode,
      $selection?->groundSet,
      $selection->mode ?? $this->themeMode($themeName),
    );
  }

}
