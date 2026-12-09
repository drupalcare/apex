<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_width\Unit\Service\Width;

use Drupal\apex\Service\Width\ResolvedWidth;
use Drupal\apex\Service\Width\ResolvedWidthProvider;
use Drupal\apex\Service\Width\ResolvedWidthProviderInterface;
use Drupal\apex_width\ApexWidthDefaults;
use Drupal\apex_width\Service\Width\CascadingResolvedWidthProvider;
use Drupal\apex_width\Service\Width\CurrentNodeResolverInterface;
use Drupal\apex_width\Service\Width\WidthCalculatorInterface;
use Drupal\Core\Cache\Context\CacheContextsManager;
use Drupal\Core\DependencyInjection\ContainerBuilder;
use Drupal\Core\Extension\ThemeSettingsProvider;
use Drupal\node\NodeInterface;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests the apex_width decorator over the parent's resolved width provider.
 *
 * The drift guard from docs/planning/RESOLVED-SITE-WIDTH-CONTRACT.md lives
 * here: with no node and no override, the parent default implementation and
 * this decorator must answer with an equal ResolvedWidth. Option B moved a
 * layout fact underneath its consumers once already; this is the red test
 * that would have caught the equivalent here.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[CoversClass(CascadingResolvedWidthProvider::class)]
#[Group('apex_width')]
final class CascadingResolvedWidthProviderTest extends UnitTestCase {

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    // Adding a cache context validates it against the context manager, which
    // is a container service; both providers add one.
    $cacheContexts = $this->createMock(CacheContextsManager::class);
    $cacheContexts->method('assertValidTokens')->willReturn(TRUE);
    $container = new ContainerBuilder();
    $container->set('cache_contexts_manager', $cacheContexts);
    \Drupal::setContainer($container);
  }

  /**
   * Off a node route the decorator answers exactly what the parent does.
   */
  public function testDoesNotDriftFromTheParentOffNodeRoutes(): void {
    $settings = ['width__global_value' => 1600, 'width__global_unit' => 'px'];
    $parent = $this->parentProvider($settings);

    $decorated = $this->decorator($parent, $this->calculator())
      ->getResolvedWidth('apex_theme');

    $this->assertTrue($decorated->equals($parent->getResolvedWidth('apex_theme')));
    $this->assertSame(ResolvedWidth::SOURCE_GLOBAL, $decorated->source);
    $this->assertSame(1600.0, $decorated->value);
  }

  /**
   * On a node route with neither override stored, still no drift.
   *
   * The interesting half of the guard: the cascade runs, both levels decline,
   * and the global answer must survive untouched rather than being rebuilt
   * from a second reading of the same theme setting.
   */
  public function testDoesNotDriftWhenNoOverrideApplies(): void {
    $settings = ['width__global_value' => 80, 'width__global_unit' => 'rem'];
    $parent = $this->parentProvider($settings);

    $decorated = $this
      ->decorator($parent, $this->calculator(), $this->node(7, 'page'))
      ->getResolvedWidth('apex_theme');

    $this->assertTrue($decorated->equals($parent->getResolvedWidth('apex_theme')));
    $this->assertSame('80rem', $decorated->toCssLength());
  }

  /**
   * A per-content-type width beats the global one.
   */
  public function testTypeOverrideWins(): void {
    $calculator = $this->calculator(bundle: ['value' => 90.0, 'unit' => 'rem']);

    $width = $this
      ->decorator($this->parentProvider(), $calculator, $this->node(7, 'page'))
      ->getResolvedWidth('apex_theme');

    $this->assertSame(ResolvedWidth::SOURCE_TYPE, $width->source);
    $this->assertSame('90rem', $width->toCssLength());
  }

  /**
   * A per-node width beats a per-content-type one.
   */
  public function testNodeOverrideBeatsType(): void {
    $calculator = $this->calculator(
      node: ['value' => 720.0, 'unit' => 'px'],
      bundle: ['value' => 90.0, 'unit' => 'rem'],
    );

    $width = $this
      ->decorator($this->parentProvider(), $calculator, $this->node(7, 'page'))
      ->getResolvedWidth('apex_theme');

    $this->assertSame(ResolvedWidth::SOURCE_NODE, $width->source);
    $this->assertSame('720px', $width->toCssLength());
  }

  /**
   * A per-node width of 0 is an uncapped override, not "inherit".
   *
   * WidthCalculator draws that distinction deliberately — a stored 0 means
   * "inherit" per type but "full fluid" per node — and the decorator must not
   * quietly flatten it.
   */
  public function testNodeZeroIsAnUncappedOverride(): void {
    $calculator = $this->calculator(node: ['value' => 0.0, 'unit' => 'px']);

    $width = $this
      ->decorator($this->parentProvider(), $calculator, $this->node(7, 'page'))
      ->getResolvedWidth('apex_theme');

    $this->assertSame(ResolvedWidth::SOURCE_NODE, $width->source);
    $this->assertTrue($width->isUncapped());
    $this->assertSame('none', $width->toCssLength());
  }

  /**
   * The page's node comes from the shared resolver, the cap's own source.
   *
   * Replaces the old "raw route parameters are ignored" pin (2026-10-07):
   * the cap loaded a plain numeric ID while this provider ignored it, so the
   * two disagreed on such routes. Raw-ID handling now lives once, in
   * CurrentNodeResolver (CurrentNodeResolverTest).
   */
  public function testAsksTheSharedResolverForTheNode(): void {
    $resolver = $this->createMock(CurrentNodeResolverInterface::class);
    $resolver->expects($this->once())->method('getCurrentNode')
      ->willReturn($this->node(7, 'page'));

    $width = (new CascadingResolvedWidthProvider(
      $this->parentProvider(),
      $this->calculator(node: ['value' => 720.0, 'unit' => 'px']),
      $resolver,
    ))->getResolvedWidth('apex_theme');

    $this->assertSame('720px', $width->toCssLength());
  }

  /**
   * Every answer carries the inner tags plus what the overrides vary with.
   */
  public function testCarriesCascadeCacheability(): void {
    $width = $this
      ->decorator($this->parentProvider(), $this->calculator())
      ->getResolvedWidth('apex_theme');

    $this->assertContains('config:apex_theme.settings', $width->getCacheTags());
    $this->assertContains('apex_node_width_list', $width->getCacheTags());
    $this->assertContains(
      'config:apex_type_width_list',
      $width->getCacheTags(),
    );
    $this->assertContains('route', $width->getCacheContexts());
  }

  /**
   * Both override gates are asked about the theme the caller named.
   *
   * The per-type and per-node switches are theme settings; reading them from
   * any other theme than the one the global width came from would let the
   * cap and the cascade disagree.
   */
  public function testPassesTheThemeToTheOverrideGates(): void {
    $calculator = $this->createMock(WidthCalculatorInterface::class);
    $calculator->expects($this->once())->method('getNodeWidth')
      ->with(7, 'apex_corporate')->willReturn(NULL);
    $calculator->expects($this->once())->method('getBundleWidth')
      ->with('page', 'apex_corporate')->willReturn(NULL);

    $this->decorator($this->parentProvider(), $calculator, $this->node(7, 'page'))
      ->getResolvedWidth('apex_corporate');
  }

  /**
   * The sub-module's global default derives from the parent's, not its own.
   */
  public function testGlobalDefaultDerivesFromTheParent(): void {
    $this->assertSame(
      ResolvedWidth::DEFAULT_VALUE,
      ApexWidthDefaults::GLOBAL_VALUE,
    );
    $this->assertSame(
      ResolvedWidth::DEFAULT_UNIT,
      ApexWidthDefaults::GLOBAL_UNIT,
    );
    $this->assertSame(
      ApexWidthDefaults::GLOBAL_VALUE,
      WidthCalculatorInterface::DEFAULT_WIDTH_VALUE,
    );
  }

  /**
   * Builds the real parent provider over stubbed theme settings.
   *
   * The real one, not a mock: the point of the drift test is that the two
   * implementations agree, which a stubbed inner would assume rather than
   * prove.
   *
   * @param array<string, mixed> $settings
   *   The apex_theme.settings values to stub.
   *
   * @return \Drupal\apex\Service\Width\ResolvedWidthProvider
   *   The parent's global-only provider.
   */
  private function parentProvider(array $settings = []): ResolvedWidthProvider {
    $provider = $this->createMock(ThemeSettingsProvider::class);
    $provider->method('getSetting')->willReturnCallback(
      static fn (string $key, ?string $theme = NULL): mixed => $theme === 'apex_theme' ? ($settings[$key] ?? NULL) : NULL,
    );

    return new ResolvedWidthProvider($provider);
  }

  /**
   * Builds the decorator under test.
   *
   * @param \Drupal\apex\Service\Width\ResolvedWidthProviderInterface $inner
   *   The decorated provider.
   * @param \Drupal\apex_width\Service\Width\WidthCalculatorInterface $calculator
   *   The cascade owner.
   * @param \Drupal\node\NodeInterface|null $node
   *   The node on the current route, or NULL for a non-node route.
   *
   * @return \Drupal\apex_width\Service\Width\CascadingResolvedWidthProvider
   *   The provider under test.
   */
  private function decorator(
    ResolvedWidthProviderInterface $inner,
    WidthCalculatorInterface $calculator,
    ?NodeInterface $node = NULL,
  ): CascadingResolvedWidthProvider {
    $resolver = $this->createMock(CurrentNodeResolverInterface::class);
    $resolver->method('getCurrentNode')->willReturn($node);

    return new CascadingResolvedWidthProvider($inner, $calculator, $resolver);
  }

  /**
   * Builds a calculator answering with the given overrides.
   *
   * @param array{value: float, unit: string}|null $node
   *   What getNodeWidth() returns, or NULL for no per-node override.
   * @param array{value: float, unit: string}|null $bundle
   *   What getBundleWidth() returns, or NULL for no per-type override.
   *
   * @return \Drupal\apex_width\Service\Width\WidthCalculatorInterface
   *   The stubbed cascade owner.
   */
  private function calculator(
    ?array $node = NULL,
    ?array $bundle = NULL,
  ): WidthCalculatorInterface {
    $calculator = $this->createMock(WidthCalculatorInterface::class);
    $calculator->method('getNodeWidth')->willReturn($node);
    $calculator->method('getBundleWidth')->willReturn($bundle);

    return $calculator;
  }

  /**
   * Builds a node on the current route.
   *
   * @param int $id
   *   The node ID.
   * @param string $bundle
   *   The content-type machine name.
   *
   * @return \Drupal\node\NodeInterface
   *   The stubbed node.
   */
  private function node(int $id, string $bundle): NodeInterface {
    $node = $this->createMock(NodeInterface::class);
    $node->method('id')->willReturn((string) $id);
    $node->method('bundle')->willReturn($bundle);

    return $node;
  }

}
