<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_style\Unit\Service\Style;

use Drupal\apex_style\ApexStyleDefaults;
use Drupal\apex_style\Service\Style\BodyClassBuilder;
use Drupal\Core\Extension\ThemeSettingsProvider;
use Drupal\Core\Routing\RouteMatchInterface;
use Drupal\node\NodeInterface;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests that an unstored body-class setting resolves to its owner constant.
 *
 * Pins the read path. ApexStyleDefaultsDriftTest proves the schema literal and
 * the constant agree, but core never applies a config-schema default_value and
 * apex_theme seeds none of these keys, so the builder must fall back itself.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[CoversClass(BodyClassBuilder::class)]
#[Group('apex_style')]
final class BodyClassBuilderTest extends UnitTestCase {

  /**
   * The theme name every case reads against.
   */
  private const THEME = 'apex_theme';

  /**
   * Nothing stored means the owner constants decide, not FALSE.
   */
  public function testUnstoredSettingsFallBackToTheOwnerConstants(): void {
    $builder = $this->builder(['node' => $this->node(42, 'article')], []);

    self::assertSame(
      ['page-node-42', 'page-node-type-article'],
      $builder->buildClasses(self::THEME),
    );
  }

  /**
   * The two node constants this relies on are TRUE, so the test can fail.
   *
   * The premise is asserted: if these constants flip to FALSE the assertion
   * above would pass for the wrong reason.
   */
  public function testThePremiseHolds(): void {
    self::assertTrue(ApexStyleDefaults::BODY_CLASS_NODE_ID);
    self::assertTrue(ApexStyleDefaults::BODY_CLASS_NODE_TYPE);
    self::assertFalse(ApexStyleDefaults::BODY_CLASS_USER_ID);
  }

  /**
   * A stored FALSE outranks a TRUE constant.
   */
  public function testStoredFalseBeatsTheConstant(): void {
    $builder = $this->builder(
      ['node' => $this->node(42, 'article')],
      [
        'style__body_class_node_id_on' => FALSE,
        'style__body_class_node_type_on' => FALSE,
      ],
    );

    self::assertSame([], $builder->buildClasses(self::THEME));
  }

  /**
   * A key whose constant is FALSE stays off until it is stored TRUE.
   */
  public function testAFalseConstantStaysOffUntilStored(): void {
    $off = $this->builder(['node' => $this->node(7, 'page')], []);
    self::assertNotContains('page-view-frontpage', $off->buildClasses(self::THEME));

    $on = $this->builder(
      ['node' => $this->node(7, 'page'), 'view_id' => 'frontpage'],
      [],
    );
    self::assertContains('page-view-frontpage', $on->buildClasses(self::THEME));
  }

  /**
   * Builds the service with a stubbed route match and settings provider.
   *
   * @param array<string, mixed> $parameters
   *   Route parameters keyed by name; anything absent resolves to NULL.
   * @param array<string, mixed> $stored
   *   Stored theme settings keyed by setting name; anything absent
   *   resolves to NULL, which is what an unseeded key returns.
   *
   * @return \Drupal\apex_style\Service\Style\BodyClassBuilder
   *   The service under test.
   */
  private function builder(array $parameters, array $stored): BodyClassBuilder {
    $routeMatch = $this->createMock(RouteMatchInterface::class);
    $routeMatch->method('getParameter')
      ->willReturnCallback(static fn (string $name): mixed => $parameters[$name] ?? NULL);
    $routeMatch->method('getRouteObject')->willReturn(NULL);

    $provider = $this->createMock(ThemeSettingsProvider::class);
    $provider->method('getSetting')
      ->willReturnCallback(static fn (string $key): mixed => $stored[$key] ?? NULL);

    return new BodyClassBuilder($routeMatch, $provider);
  }

  /**
   * Builds a node stub.
   *
   * @param int $id
   *   The node id.
   * @param string $bundle
   *   The node bundle.
   *
   * @return \Drupal\node\NodeInterface
   *   The stub.
   */
  private function node(int $id, string $bundle): NodeInterface {
    $node = $this->createMock(NodeInterface::class);
    $node->method('id')->willReturn((string) $id);
    $node->method('bundle')->willReturn($bundle);
    return $node;
  }

}
