<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_schemes\Kernel;

use Drupal\apex\Service\ThemeDetectionServiceInterface;
use Drupal\apex_schemes\Entity\ColorSchemeRule;
use Drupal\apex_schemes\Service\ColorScheme\ColorSchemeNegotiator;
use Drupal\apex_schemes\Service\ColorScheme\ColorSchemeRegistryInterface;
use Drupal\Component\Plugin\Exception\ContextException;
use Drupal\Component\Plugin\Exception\MissingValueContextException;
use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Plugin\Context\Context;
use Drupal\Core\Plugin\Context\ContextRepositoryInterface;
use Drupal\Core\Plugin\Context\EntityContextDefinition;
use Drupal\KernelTests\KernelTestBase;
use Drupal\node\Entity\Node;
use Drupal\node\Entity\NodeType;
use Drupal\user\Entity\User;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Pins the cacheability a negotiated result reports for context-aware rules.
 *
 * Core's user_role and entity_bundle conditions report their contexts only
 * after applyContextMapping() ran, so collecting them before mapping loses
 * user.roles and route (BlockAccessControlHandler.php:92 maps, :145 merges).
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_schemes')]
#[RunTestsInSeparateProcesses]
final class ColorSchemeNegotiatorCacheabilityTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system',
    'file',
    'user',
    'field',
    'text',
    'filter',
    'node',
    'path_alias',
    'apex',
    'apex_color',
    'apex_schemes',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('user');
    $this->installEntitySchema('node');
    $this->installEntitySchema('path_alias');
    $this->installConfig(['apex', 'node']);
    NodeType::create(['type' => 'article', 'name' => 'Article'])->save();
    // A real current user, so the user context has a value and the rule
    // takes the mapped path instead of MissingValueContextException.
    $account = User::create(['name' => 'tester', 'status' => 1]);
    $account->save();
    $this->container->get('current_user')->setAccount($account);
  }

  /**
   * A user_role rule makes the result vary by user.roles.
   */
  public function testUserRoleRuleVariesByRoles(): void {
    $this->rule('role_rule', 'user_role', [
      'roles' => ['authenticated' => 'authenticated'],
      'context_mapping' => ['user' => '@user.current_user_context:current_user'],
    ]);

    $metadata = $this->negotiator()->negotiate('stark')->cacheability;

    self::assertContains('user.roles', $metadata->getCacheContexts());
    // Core's CurrentUserContext adds 'user' onto the plugin's own context
    // (CurrentUserContext.php:64-66 via ContextHandler.php:100-103); merging
    // the repository contexts here would leak it into the result.
    self::assertNotContains('user', $metadata->getCacheContexts());
  }

  /**
   * An entity_bundle:node rule varies by route and carries the node tag.
   */
  public function testEntityBundleRuleVariesByRouteAndNodeTag(): void {
    $this->rule('bundle_rule', 'entity_bundle:node', [
      'bundles' => ['article' => 'article'],
      'context_mapping' => ['node' => '@node.node_route_context:node'],
    ]);

    $node = Node::create(['type' => 'article', 'title' => 'T']);
    $node->save();
    $context = new Context(EntityContextDefinition::fromEntityTypeId('node'), $node);
    $context->addCacheableDependency(
      (new CacheableMetadata())
        ->addCacheContexts(['route'])
        ->addCacheTags($node->getCacheTags()),
    );

    $metadata = $this->negotiator(['@node.node_route_context:node' => $context])
      ->negotiate('stark')->cacheability;

    self::assertContains('route', $metadata->getCacheContexts());
    self::assertContains('node:' . $node->id(), $metadata->getCacheTags());
  }

  /**
   * A missing context disables caching; a missing value does not.
   *
   * Mirrors BlockAccessControlHandler.php:96-102 (ContextException sets
   * max-age 0 at :107-111; MissingValueContextException stays cacheable).
   */
  public function testMissingContextDisablesCachingButMissingValueDoesNot(): void {
    $this->rule('role_rule', 'user_role', [
      'roles' => ['authenticated' => 'authenticated'],
      'context_mapping' => ['user' => '@user.current_user_context:current_user'],
    ]);

    $missing_context = $this->negotiator([], new ContextException('gone'))
      ->negotiate('stark')->cacheability;
    self::assertSame(0, $missing_context->getCacheMaxAge());

    $missing_value = $this->negotiator([], new MissingValueContextException(['user']))
      ->negotiate('stark')->cacheability;
    self::assertNotSame(0, $missing_value->getCacheMaxAge());
  }

  /**
   * A request_path rule still varies by url.path.
   */
  public function testRequestPathRuleStillVariesByUrlPath(): void {
    $this->rule('path_rule', 'request_path', [
      'pages' => '/node/1',
    ]);

    $metadata = $this->negotiator()->negotiate('stark')->cacheability;

    self::assertContains('url.path', $metadata->getCacheContexts());
  }

  /**
   * Creates a rule with one condition.
   *
   * @param string $id
   *   The rule id.
   * @param string $plugin
   *   The condition plugin id.
   * @param array<string, mixed> $configuration
   *   Extra condition configuration.
   */
  private function rule(string $id, string $plugin, array $configuration): void {
    ColorSchemeRule::create([
      'id' => $id,
      'label' => $id,
      'scheme_id' => 'any',
      'conditions' => [
        $plugin => ['id' => $plugin, 'negate' => FALSE] + $configuration,
      ],
    ])->save();
  }

  /**
   * Builds the negotiator with an APEX theme and a controllable repository.
   *
   * @param array<string, \Drupal\Core\Plugin\Context\Context> $extra
   *   Runtime contexts to add, keyed by context id.
   * @param \Throwable|null $throw
   *   When set, the repository throws it instead of returning contexts.
   */
  private function negotiator(array $extra = [], ?\Throwable $throw = NULL): ColorSchemeNegotiator {
    $real = $this->container->get('context.repository');
    $repository = $this->createStub(ContextRepositoryInterface::class);
    $repository->method('getRuntimeContexts')->willReturnCallback(
      static function (array $ids) use ($extra, $real, $throw): array {
        if ($throw !== NULL) {
          throw $throw;
        }
        return $extra + $real->getRuntimeContexts($ids);
      },
    );

    $detection = $this->createStub(ThemeDetectionServiceInterface::class);
    $detection->method('isApexTheme')->willReturn(TRUE);
    $detection->method('getActiveThemeName')->willReturn('stark');

    $registry = $this->createStub(ColorSchemeRegistryInterface::class);
    $registry->method('schemeExists')->willReturn(TRUE);
    $registry->method('getScheme')->willReturn(['type' => 'custom']);

    return new ColorSchemeNegotiator(
      $this->container->get('entity_type.manager'),
      $this->container->get('context.handler'),
      $repository,
      $detection,
      $this->container->get('Drupal\Core\Extension\ThemeSettingsProvider'),
      $registry,
      $this->container->get('theme_handler'),
      $this->container->get('config.factory'),
    );
  }

}
