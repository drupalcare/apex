<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_schemes\Unit\Service\ColorScheme;

use PHPUnit\Framework\Attributes\Group;
use Drupal\apex\Service\ThemeDetectionServiceInterface;
use Drupal\apex_schemes\ColorSchemeRuleInterface;
use Drupal\apex_schemes\GroundSet;
use Drupal\apex_schemes\SchemeMode;
use Drupal\apex_schemes\Service\ColorScheme\ColorSchemeNegotiationResult;
use Drupal\apex_schemes\Service\ColorScheme\SchemeSelection;
use Drupal\apex_schemes\Service\ColorScheme\ColorSchemeNegotiator;
use Drupal\apex_schemes\Service\ColorScheme\ColorSchemeRegistryInterface;
use Drupal\Component\Plugin\Exception\ContextException;
use Drupal\Core\Condition\ConditionInterface;
use Drupal\Core\Condition\ConditionPluginBase;
use Drupal\Core\Condition\ConditionPluginCollection;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Config\ImmutableConfig;
use Drupal\Core\Entity\EntityStorageInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Entity\Query\QueryInterface;
use Drupal\Core\Extension\Extension;
use Drupal\Core\Extension\ThemeHandlerInterface;
use Drupal\Core\Extension\ThemeSettingsProvider;
use Drupal\Core\Plugin\Context\ContextHandlerInterface;
use Drupal\Core\Plugin\Context\ContextRepositoryInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Tests color scheme negotiation and cache metadata.
 *
 * Verifies that negotiate() evaluates rules correctly,
 * collects cache metadata from rule entities and condition
 * plugins, and returns it in the negotiation result.
 *
 * @group apex_schemes
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[CoversClass(ColorSchemeNegotiator::class)]
#[Group('apex_schemes')]
class ColorSchemeNegotiatorTest extends TestCase {

  /**
   * The theme detection mock.
   */
  private ThemeDetectionServiceInterface $themeDetection;

  /**
   * The entity type manager mock.
   */
  private EntityTypeManagerInterface $entityTypeManager;

  /**
   * The entity storage mock.
   */
  private EntityStorageInterface $storage;

  /**
   * The scheme registry mock.
   */
  private ColorSchemeRegistryInterface $registry;

  /**
   * Scheme ids the registry should report as missing (orphaned).
   *
   * @var list<string>
   */
  private array $missingSchemes = [];

  /**
   * Scheme id => type the registry reports; anything else is predefined.
   *
   * @var array<string, string>
   */
  private array $schemeTypes = [];

  /**
   * Theme => setting => value, as ThemeSettingsProvider answers.
   *
   * @var array<string, array<string, string>>
   */
  private array $settings = [];

  /**
   * The installed themes ThemeHandler lists, all APEX-based.
   *
   * @var list<string>
   */
  private array $themes = ['apex_theme'];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $this->registry = $this->createMock(
      ColorSchemeRegistryInterface::class,
    );
    $this->registry->method('getScheme')->willReturnCallback(
      fn(string $id): ?array => in_array($id, $this->missingSchemes, TRUE)
        ? NULL
        : ['id' => $id, 'type' => $this->schemeTypes[$id] ?? 'predefined'],
    );
    // All schemes exist unless a test flags one as missing.
    $this->registry->method('schemeExists')->willReturnCallback(
      fn(string $id): bool => !in_array(
        $id,
        $this->missingSchemes,
        TRUE,
      ),
    );

    $this->themeDetection = $this->createMock(
      ThemeDetectionServiceInterface::class,
    );
    $this->themeDetection->method('isApexTheme')
      ->willReturn(TRUE);
    $this->themeDetection->method('getActiveThemeName')
      ->willReturn('apex_theme');
    $this->themeDetection->method('isApexBasedTheme')
      ->willReturn(TRUE);

    $this->storage = $this->createMock(
      EntityStorageInterface::class,
    );

    $this->entityTypeManager = $this->createMock(
      EntityTypeManagerInterface::class,
    );
    $this->entityTypeManager->method('getStorage')
      ->with('color_scheme_rule')
      ->willReturn($this->storage);
  }

  /**
   * Creates a negotiator instance.
   *
   * @return \Drupal\apex_schemes\Service\ColorScheme\ColorSchemeNegotiator
   *   The negotiator.
   */
  private function createNegotiator(
    ?ContextRepositoryInterface $contextRepository = NULL,
  ): ColorSchemeNegotiator {
    $settings = $this->createMock(ThemeSettingsProvider::class);
    $settings->method('getSetting')->willReturnCallback(
      fn(string $name, ?string $theme = NULL): ?string => $this->settings[(string) $theme][$name] ?? NULL,
    );

    $themeHandler = $this->createMock(ThemeHandlerInterface::class);
    $themeHandler->method('listInfo')->willReturnCallback(
      fn(): array => array_fill_keys(
        $this->themes,
        $this->createMock(Extension::class),
      ),
    );

    $systemTheme = $this->createMock(ImmutableConfig::class);
    $systemTheme->method('get')->willReturn('apex_theme');
    $configFactory = $this->createMock(ConfigFactoryInterface::class);
    $configFactory->method('get')->willReturn($systemTheme);

    return new ColorSchemeNegotiator(
      $this->entityTypeManager,
      $this->createMock(ContextHandlerInterface::class),
      $contextRepository
      ?? $this->createMock(ContextRepositoryInterface::class),
      $this->themeDetection,
      $settings,
      $this->registry,
      $themeHandler,
      $configFactory,
    );
  }

  /**
   * Creates a mock rule entity.
   *
   * @param string $schemeId
   *   The scheme ID to return.
   * @param bool $conditionResult
   *   Whether conditions evaluate to TRUE.
   * @param string[] $cacheTags
   *   Cache tags for this rule.
   * @param \Drupal\apex_schemes\SchemeMode|null $mode
   *   The rule's stored page mode.
   * @param \Drupal\apex_schemes\GroundSet|null $groundSet
   *   The rule's stored region backgrounds.
   * @param string $resolvedTheme
   *   What resolveTheme() answers.
   *
   * @return \Drupal\apex_schemes\ColorSchemeRuleInterface
   *   The mock rule.
   */
  private function createRule(
    string $schemeId,
    bool $conditionResult = TRUE,
    array $cacheTags = [],
    ?SchemeMode $mode = NULL,
    ?GroundSet $groundSet = NULL,
    string $resolvedTheme = 'apex_theme',
  ): ColorSchemeRuleInterface {
    $condition = $this->createMock(ConditionInterface::class);
    $condition->method('evaluate')->willReturn($conditionResult);
    // The core ConditionAccessResolverTrait uses execute()
    // which calls evaluate() + isNegated() internally.
    $condition->method('execute')->willReturn($conditionResult);
    $condition->method('isNegated')->willReturn(FALSE);
    $condition->method('getConfiguration')
      ->willReturn(['negate' => FALSE]);
    // CacheableDependency interface methods.
    $condition->method('getCacheTags')->willReturn([]);
    $condition->method('getCacheContexts')->willReturn([]);
    $condition->method('getCacheMaxAge')->willReturn(-1);

    // ConditionPluginCollection is iterable; create a mock
    // that yields our conditions when iterated.
    $collection = $this->createMock(
      ConditionPluginCollection::class,
    );
    $collection->method('getIterator')
      ->willReturn(
        new \ArrayIterator(['condition_1' => $condition]),
      );

    $rule = $this->createMock(ColorSchemeRuleInterface::class);
    $rule->method('getSchemeId')->willReturn($schemeId);
    $rule->method('getConjunction')->willReturn('and');
    $rule->method('getVisibilityConditions')
      ->willReturn($collection);
    $rule->method('getSchemeMode')->willReturn($mode);
    $rule->method('getGroundSet')->willReturn($groundSet);
    $rule->method('resolveTheme')->willReturn($resolvedTheme);

    // CacheableDependency methods.
    $rule->method('getCacheTags')->willReturn($cacheTags);
    $rule->method('getCacheContexts')->willReturn([]);
    $rule->method('getCacheMaxAge')->willReturn(-1);

    return $rule;
  }

  /**
   * Sets up entity query to return given IDs.
   *
   * @param string[] $ids
   *   The entity IDs.
   * @param \Drupal\apex_schemes\ColorSchemeRuleInterface[] $rules
   *   The rule entities indexed by ID.
   */
  private function setUpQuery(
    array $ids,
    array $rules,
  ): void {
    $query = $this->createMock(QueryInterface::class);
    $query->method('condition')->willReturnSelf();
    $query->method('sort')->willReturnSelf();
    $query->method('accessCheck')->willReturnSelf();
    $query->method('execute')->willReturn($ids);

    $this->storage->method('getQuery')->willReturn($query);
    $this->storage->method('loadMultiple')
      ->with($ids)
      ->willReturn($rules);
  }

  /**
   * Tests negotiation returns matching scheme.
   */
  public function testMatchingRuleReturnsScheme(): void {
    $rule = $this->createRule('ocean-blue');
    $this->setUpQuery(['rule_1'], ['rule_1' => $rule]);

    $result = $this->createNegotiator()->negotiate();

    self::assertSame('ocean-blue', $result->schemeId);
  }

  /**
   * Tests negotiation returns NULL when no rules match.
   */
  public function testNoMatchReturnsNull(): void {
    $rule = $this->createRule('ocean-blue', FALSE);
    $this->setUpQuery(['rule_1'], ['rule_1' => $rule]);

    $result = $this->createNegotiator()->negotiate();

    self::assertNull($result->schemeId);
  }

  /**
   * Tests negotiation returns NULL with no rules.
   */
  public function testNoRulesReturnsNull(): void {
    $this->setUpQuery([], []);

    $result = $this->createNegotiator()->negotiate();

    self::assertNull($result->schemeId);
  }

  /**
   * Tests result carries theme settings cache tag.
   */
  public function testResultHasThemeSettingsCacheTag(): void {
    $this->setUpQuery([], []);

    $result = $this->createNegotiator()->negotiate();

    self::assertContains(
      'config:apex_theme.settings',
      $result->cacheability->getCacheTags(),
    );
  }

  /**
   * Tests result carries the scheme cache tag.
   */
  public function testResultHasSchemeCacheTag(): void {
    $this->setUpQuery([], []);

    $result = $this->createNegotiator()->negotiate();

    self::assertContains(
      'apex_color_schemes',
      $result->cacheability->getCacheTags(),
    );
  }

  /**
   * Tests cache metadata is collected from rule entities.
   */
  public function testCacheMetadataFromRules(): void {
    $rule = $this->createRule(
      'ocean-blue',
      TRUE,
      ['config:apex_schemes.rule.homepage'],
    );
    $this->setUpQuery(['rule_1'], ['rule_1' => $rule]);

    $result = $this->createNegotiator()->negotiate();

    self::assertContains(
      'config:apex_schemes.rule.homepage',
      $result->cacheability->getCacheTags(),
      'Rule entity cache tags should be in the result.',
    );
  }

  /**
   * Tests non-APEX theme returns NULL with metadata.
   */
  public function testNonApexThemeReturnsNull(): void {
    $this->themeDetection = $this->createMock(
      ThemeDetectionServiceInterface::class,
    );
    $this->themeDetection->method('isApexTheme')
      ->willReturn(FALSE);
    $this->themeDetection->method('getActiveThemeName')
      ->willReturn('bartik');

    $result = $this->createNegotiator()->negotiate();

    self::assertNull($result->schemeId);
    self::assertNotEmpty(
      $result->cacheability->getCacheTags(),
      'Non-APEX result should still carry cache tags.',
    );
  }

  /**
   * Tests first matching rule wins (priority by weight).
   */
  public function testFirstMatchWins(): void {
    $rule1 = $this->createRule('first-scheme');
    $rule2 = $this->createRule('second-scheme');
    $this->setUpQuery(
      ['rule_1', 'rule_2'],
      ['rule_1' => $rule1, 'rule_2' => $rule2],
    );

    $result = $this->createNegotiator()->negotiate();

    self::assertSame('first-scheme', $result->schemeId);
  }

  /**
   * Tests fallback to theme setting when no rules match.
   */
  public function testFallbackToThemeSetting(): void {
    $rule = $this->createRule('ocean-blue', FALSE);
    $this->setUpQuery(['rule_1'], ['rule_1' => $rule]);

    // The mocked ThemeSettingsProvider returns NULL for the fallback
    // setting, so with no matching rule the result carries no scheme.
    $result = $this->createNegotiator()->negotiate();
    self::assertNull($result->schemeId);
  }

  /**
   * Tests an orphaned rule is skipped so the next rule applies.
   */
  public function testOrphanedRuleIsSkippedToNextRule(): void {
    $this->missingSchemes = ['deleted-scheme'];
    $rule1 = $this->createRule('deleted-scheme');
    $rule2 = $this->createRule('real-scheme');
    $this->setUpQuery(
      ['rule_1', 'rule_2'],
      ['rule_1' => $rule1, 'rule_2' => $rule2],
    );

    $result = $this->createNegotiator()->negotiate();

    self::assertSame(
      'real-scheme',
      $result->schemeId,
      'A rule whose scheme was removed must not win; the next rule does.',
    );
  }

  /**
   * Creates a rule whose conditions and conjunction are given.
   *
   * @param string $schemeId
   *   The scheme ID to return.
   * @param array<string, \Drupal\Core\Condition\ConditionInterface> $conditions
   *   The visibility conditions, keyed by condition ID.
   * @param string $conjunction
   *   The conjunction, 'and' or 'or'.
   *
   * @return \Drupal\apex_schemes\ColorSchemeRuleInterface
   *   The mock rule.
   */
  private function createRuleWith(
    string $schemeId,
    array $conditions,
    string $conjunction,
  ): ColorSchemeRuleInterface {
    $collection = $this->createMock(ConditionPluginCollection::class);
    $collection->method('getIterator')
      ->willReturn(new \ArrayIterator($conditions));

    $rule = $this->createMock(ColorSchemeRuleInterface::class);
    $rule->method('getSchemeId')->willReturn($schemeId);
    $rule->method('getConjunction')->willReturn($conjunction);
    $rule->method('getVisibilityConditions')->willReturn($collection);
    $rule->method('getCacheTags')->willReturn([]);
    $rule->method('getCacheContexts')->willReturn([]);
    $rule->method('getCacheMaxAge')->willReturn(-1);

    return $rule;
  }

  /**
   * Creates a plain condition that passes and needs no context.
   *
   * @return \Drupal\Core\Condition\ConditionInterface
   *   The condition mock.
   */
  private function createPassingCondition(): ConditionInterface {
    $condition = $this->createMock(ConditionInterface::class);
    $condition->method('execute')->willReturn(TRUE);
    $condition->method('isNegated')->willReturn(FALSE);
    $condition->method('getCacheTags')->willReturn([]);
    $condition->method('getCacheContexts')->willReturn([]);
    $condition->method('getCacheMaxAge')->willReturn(-1);

    return $condition;
  }

  /**
   * Creates a context-aware condition whose context cannot be resolved.
   *
   * @return \Drupal\Core\Condition\ConditionPluginBase
   *   The condition mock.
   */
  private function createContextAwareCondition(): ConditionPluginBase {
    $condition = $this->createMock(ConditionPluginBase::class);
    $condition->method('getContextMapping')
      ->willReturn(['node' => '@node.node_route_context:node']);
    $condition->method('execute')->willReturn(TRUE);
    $condition->method('getCacheTags')->willReturn([]);
    $condition->method('getCacheContexts')->willReturn([]);
    $condition->method('getCacheMaxAge')->willReturn(-1);

    return $condition;
  }

  /**
   * Creates a context repository that cannot supply any context.
   *
   * @return \Drupal\Core\Plugin\Context\ContextRepositoryInterface
   *   The context repository mock.
   */
  private function createFailingContextRepository(): ContextRepositoryInterface {
    $repository = $this->createMock(ContextRepositoryInterface::class);
    $repository->method('getRuntimeContexts')
      ->willThrowException(new ContextException('No context here.'));

    return $repository;
  }

  /**
   * Tests an OR rule survives one condition whose context is missing.
   */
  public function testOrRuleSurvivesAMissingContext(): void {
    $passing = $this->createPassingCondition();

    $rule = $this->createRuleWith(
      'ocean-blue',
      [
        'no_context' => $this->createContextAwareCondition(),
        'passing' => $passing,
      ],
      'or',
    );
    $this->setUpQuery(['rule_1'], ['rule_1' => $rule]);

    $result = $this->createNegotiator(
      $this->createFailingContextRepository(),
    )->negotiate();

    self::assertSame(
      'ocean-blue',
      $result->schemeId,
      'Under OR an unresolvable condition drops out; the rule still fires '
      . 'on the condition that did pass.',
    );
  }

  /**
   * Tests an AND rule is skipped when one context is missing.
   */
  public function testAndRuleIsSkippedOnAMissingContext(): void {
    $passing = $this->createPassingCondition();

    $rule = $this->createRuleWith(
      'ocean-blue',
      [
        'no_context' => $this->createContextAwareCondition(),
        'passing' => $passing,
      ],
      'and',
    );
    $this->setUpQuery(['rule_1'], ['rule_1' => $rule]);

    $result = $this->createNegotiator(
      $this->createFailingContextRepository(),
    )->negotiate();

    self::assertNull(
      $result->schemeId,
      'Under AND a condition that cannot be evaluated cannot be satisfied, '
      . 'so the rule must not fire.',
    );
  }

  /**
   * Tests an OR rule whose every context is missing does not fire.
   */
  public function testOrRuleWithNoResolvableConditionDoesNotFire(): void {
    $rule = $this->createRuleWith(
      'ocean-blue',
      ['no_context' => $this->createContextAwareCondition()],
      'or',
    );
    $this->setUpQuery(['rule_1'], ['rule_1' => $rule]);

    $result = $this->createNegotiator(
      $this->createFailingContextRepository(),
    )->negotiate();

    self::assertNull(
      $result->schemeId,
      'Dropping the only condition must not turn an OR rule into one that '
      . 'matches everything.',
    );
  }

  /**
   * Tests a sole orphaned rule falls through to no scheme.
   */
  public function testAllRulesOrphanedReturnsNull(): void {
    $this->missingSchemes = ['deleted-scheme'];
    $rule = $this->createRule('deleted-scheme');
    $this->setUpQuery(['rule_1'], ['rule_1' => $rule]);

    $result = $this->createNegotiator()->negotiate();

    self::assertNull(
      $result->schemeId,
      'An orphaned rule with no fallback yields no scheme, not a dead id.',
    );
  }

  /**
   * Two asks for one theme in one request reach the rules once.
   *
   * The page attachments and the html preprocess both negotiate.
   */
  public function testASecondNegotiationIsServedFromTheFirst(): void {
    $rule = $this->createRule('ocean-blue');
    $query = $this->createMock(QueryInterface::class);
    $query->method('condition')->willReturnSelf();
    $query->method('sort')->willReturnSelf();
    $query->method('accessCheck')->willReturnSelf();
    $query->method('execute')->willReturn(['rule_1']);
    $this->storage->expects($this->once())->method('getQuery')->willReturn($query);
    $this->storage->method('loadMultiple')->willReturn(['rule_1' => $rule]);

    $negotiator = $this->createNegotiator();
    $first = $negotiator->negotiate();
    $second = $negotiator->negotiate('apex_theme');

    self::assertSame($first, $second);
  }

  /**
   * After reset() the next ask reads the rules again.
   *
   * A rule save or a schemes__* settings change calls it, so a later ask in
   * the same request (an AI tool loop) is not served a stale scheme.
   */
  public function testResetForgetsTheMemoizedResult(): void {
    $rule = $this->createRule('ocean-blue');
    $query = $this->createMock(QueryInterface::class);
    $query->method('condition')->willReturnSelf();
    $query->method('sort')->willReturnSelf();
    $query->method('accessCheck')->willReturnSelf();
    $query->method('execute')->willReturn(['rule_1']);
    $this->storage->expects($this->exactly(2))->method('getQuery')->willReturn($query);
    $this->storage->method('loadMultiple')->willReturn(['rule_1' => $rule]);

    $negotiator = $this->createNegotiator();
    $negotiator->negotiate();
    $negotiator->reset();
    $negotiator->negotiate();
  }

  /**
   * A matching rule's own page mode and backgrounds decide the page.
   */
  public function testARulesOwnModeAndGroundWin(): void {
    $this->settings['apex_theme'] = ['schemes__mode' => 'light', 'schemes__ground_set' => 'neutral'];
    $rule = $this->createRule('ocean-blue', TRUE, [], SchemeMode::Dark, GroundSet::Saturated);
    $this->setUpQuery(['rule_1'], ['rule_1' => $rule]);

    $result = $this->createNegotiator()->negotiate();

    self::assertSame(SchemeMode::Dark, $result->mode);
    self::assertSame(GroundSet::Saturated, $result->groundSet);
    self::assertSame(SchemeMode::Dark, $result->pageMode);
  }

  /**
   * Without a matching rule, the theme's settings decide, coerced.
   */
  public function testTheFallbackUsesTheThemeSettings(): void {
    $this->settings['apex_theme'] = [
      'schemes__active' => 'harbor',
      'schemes__mode' => 'dark',
      'schemes__ground_set' => 'not-a-ground-set',
    ];
    $this->setUpQuery([], []);

    $result = $this->createNegotiator()->negotiate();

    self::assertSame('harbor', $result->schemeId);
    self::assertSame(SchemeMode::Dark, $result->mode);
    // An imported value the vocabulary does not know is coerced.
    self::assertSame(GroundSet::DEFAULT, $result->groundSet);
  }

  /**
   * A custom scheme owns its answers; the page still says the site's mode.
   */
  public function testACustomSchemeOwnsItsModeAndGround(): void {
    $this->schemeTypes['custom:harbor'] = 'custom';
    $this->settings['apex_theme'] = ['schemes__mode' => 'mixed'];
    $rule = $this->createRule('custom:harbor', TRUE, [], SchemeMode::Dark, GroundSet::Tinted);
    $this->setUpQuery(['rule_1'], ['rule_1' => $rule]);

    $result = $this->createNegotiator()->negotiate();

    self::assertNull($result->mode);
    self::assertNull($result->groundSet);
    self::assertSame(SchemeMode::Mixed, $result->pageMode, 'Owner ruling Q3.');
  }

  /**
   * A predefined rule with no stored answers takes its theme's.
   *
   * Rules saved before they stored a mode (Amendment 3) resolve through
   * ColorSchemeRuleInterface::resolveTheme(), never pass NULL on.
   */
  public function testAPredefinedRuleWithoutAnswersTakesItsThemes(): void {
    $this->settings['apex_theme'] = ['schemes__mode' => 'light', 'schemes__ground_set' => 'neutral'];
    $this->settings['other_theme'] = ['schemes__mode' => 'dark', 'schemes__ground_set' => 'tinted'];
    $rule = $this->createRule('ocean-blue', TRUE, ['rule_tag'], NULL, NULL, 'other_theme');
    $this->setUpQuery(['rule_1'], ['rule_1' => $rule]);

    $result = $this->createNegotiator()->negotiate();

    self::assertSame(SchemeMode::Dark, $result->mode);
    self::assertSame(GroundSet::Tinted, $result->groundSet);
    self::assertContains(
      'config:other_theme.settings',
      $result->cacheability->getCacheTags(),
      'The borrowed settings must invalidate the page.',
    );
  }

  /**
   * Whatever negotiate() returns is in usedSelections(): the drift test.
   *
   * Both derive from one resolver; this fails if a second way of working out
   * a page's selection creeps into either.
   */
  public function testEveryNegotiatedSelectionIsUsed(): void {
    $this->themes = ['apex_theme', 'apex_child'];
    $this->settings['apex_theme'] = [
      'schemes__active' => 'harbor',
      'schemes__mode' => 'mixed',
      'schemes__ground_set' => 'tinted',
    ];
    $this->settings['apex_child'] = ['schemes__active' => 'forest', 'schemes__mode' => 'dark'];
    $this->settings['other_theme'] = ['schemes__mode' => 'light', 'schemes__ground_set' => 'gradient'];
    $this->schemeTypes['custom:mine'] = 'custom';

    $cases = [
      'rule with answers' => $this->createRule('ocean-blue', TRUE, [], SchemeMode::Dark, GroundSet::Saturated),
      'rule without answers' => $this->createRule('ocean-blue', TRUE, [], NULL, NULL, 'other_theme'),
      'custom rule' => $this->createRule('custom:mine', TRUE),
      'no matching rule' => $this->createRule('ocean-blue', FALSE, [], SchemeMode::Light, GroundSet::Neutral),
    ];

    foreach ($cases as $label => $rule) {
      $this->storage = $this->createMock(EntityStorageInterface::class);
      $this->entityTypeManager = $this->createMock(EntityTypeManagerInterface::class);
      $this->entityTypeManager->method('getStorage')->willReturn($this->storage);
      $this->setUpQuery(['rule_1'], ['rule_1' => $rule]);
      $negotiator = $this->createNegotiator();

      $used = array_map(
        static fn(SchemeSelection $selection): string => $selection->key(),
        $negotiator->usedSelections(),
      );
      foreach (['apex_theme', 'apex_child'] as $theme) {
        $result = $negotiator->negotiate($theme);
        self::assertContains(
          $this->key($result),
          $used,
          sprintf('%s, theme %s: negotiated a selection not in use.', $label, $theme),
        );
      }
    }
  }

  /**
   * The selection key of a negotiation result.
   *
   * @param \Drupal\apex_schemes\Service\ColorScheme\ColorSchemeNegotiationResult $result
   *   The result.
   *
   * @return string
   *   The same key SchemeSelection::key() gives.
   */
  private function key(ColorSchemeNegotiationResult $result): string {
    self::assertNotNull($result->schemeId);

    return (new SchemeSelection((string) $result->schemeId, $result->mode, $result->groundSet))->key();
  }

}
