<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_ai_bridge\Kernel;

use PHPUnit\Framework\Attributes\Group;
use Drupal\apex_schemes\Service\Ai\AiColorServiceInterface;
use Drupal\KernelTests\KernelTestBase;
use Drupal\Tests\apex_ai_bridge\Stub\AiColorServiceStub;
use Drupal\Tests\user\Traits\UserCreationTrait;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * Generating a scheme needs both of its permissions, not either one.
 *
 * `GenerateScheme::execute()` composes two `refusedFor()` calls with `||`:
 * creating config and spending the AI budget are separate grants. Each test
 * holds exactly one of the two, so `&&` in place of `||`, or either call
 * removed, lets the generation through. The AI service is stubbed and
 * available, so an open gate reaches a real save rather than stopping at
 * "no provider".
 *
 * @group apex_ai_bridge
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[RunTestsInSeparateProcesses]
#[Group('apex_ai_bridge')]
final class GenerateSchemePermissionGateTest extends KernelTestBase {

  use UserCreationTrait;

  /**
   * {@inheritdoc}
   *
   * @var list<string>
   */
  protected static $modules = [
    'system',
    'user',
    'key',
    'ai',
    'apex',
    'apex_theme_settings',
    'apex_color',
    'apex_schemes',
    'apex_ai_gateway',
    'apex_ai_bridge',
  ];

  /**
   * The stubbed color service, to see whether the provider was called.
   */
  private AiColorServiceStub $aiColor;

  /**
   * The tool plugin manager.
   */
  private object $tools;

  /**
   * {@inheritdoc}
   */
  public function register(ContainerBuilder $container): void {
    parent::register($container);
    $container->register('apex_schemes.ai_color_service', AiColorServiceStub::class);
    $container->setAlias(AiColorServiceInterface::class, 'apex_schemes.ai_color_service');
  }

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('user');
    $this->installConfig(['apex_color', 'apex_schemes']);

    // After parent::setUp(): enableModules() rebuilds the container.
    $this->aiColor = $this->container->get('apex_schemes.ai_color_service');
    $this->tools = $this->container->get('plugin.manager.ai.function_calls');
  }

  /**
   * Control: with both permissions the scheme is generated.
   *
   * Without this, a stub that never generated would make the refusals below
   * pass for the wrong reason.
   */
  public function testBothPermissionsGenerateTheScheme(): void {
    $this->setUpCurrentUser(permissions: [
      'create color schemes',
      'use ai color generation',
    ]);

    $output = $this->generate();

    self::assertStringContainsString('Created the color scheme', $output);
    self::assertCount(1, $this->aiColor->calls, 'The provider was called once.');
    self::assertCount(1, $this->savedSchemes(), 'One scheme was saved.');
  }

  /**
   * A scheme administrator needs no separate `create color schemes` grant.
   *
   * The create half asks the entity's own handler, which lets
   * `administer color schemes` create (ColorSchemeAccessControlHandler::
   * checkCreateAccess()); the AI permission is still required on top.
   */
  public function testASchemeAdministratorWithAiGenerationGeneratesTheScheme(): void {
    $user = $this->setUpCurrentUser(permissions: [
      'administer color schemes',
      'use ai color generation',
    ]);
    self::assertNotSame(1, (int) $user->id(), 'uid 1 bypasses every check.');

    $output = $this->generate();

    self::assertStringContainsString('Created the color scheme', $output);
    self::assertCount(1, $this->aiColor->calls, 'The provider was called once.');
    self::assertCount(1, $this->savedSchemes(), 'One scheme was saved.');
  }

  /**
   * An administrator without the AI permission is still refused, unbilled.
   */
  public function testASchemeAdministratorWithoutAiGenerationIsRefused(): void {
    $user = $this->setUpCurrentUser(permissions: ['administer color schemes']);
    self::assertNotSame(1, (int) $user->id(), 'uid 1 bypasses every check.');

    $output = $this->generate();

    self::assertStringContainsString('use ai color generation', $output);
    self::assertSame([], $this->aiColor->calls, 'The AI budget must not be spent.');
    self::assertSame([], $this->savedSchemes(), 'No scheme may be saved.');
  }

  /**
   * Holding only `create color schemes` is refused for the AI permission.
   */
  public function testCreateWithoutAiGenerationIsRefused(): void {
    $this->setUpCurrentUser(permissions: ['create color schemes']);

    $output = $this->generate();

    self::assertStringContainsString('cannot be done', $output);
    self::assertStringContainsString('use ai color generation', $output);
    self::assertSame([], $this->aiColor->calls, 'The AI budget must not be spent.');
    self::assertSame([], $this->savedSchemes(), 'No scheme may be saved.');
  }

  /**
   * Holding only `use ai color generation` is refused for the create one.
   */
  public function testAiGenerationWithoutCreateIsRefused(): void {
    $this->setUpCurrentUser(permissions: ['use ai color generation']);

    $output = $this->generate();

    self::assertStringContainsString('cannot be done', $output);
    self::assertStringContainsString('create color schemes', $output);
    self::assertSame([], $this->aiColor->calls, 'The AI budget must not be spent.');
    self::assertSame([], $this->savedSchemes(), 'No scheme may be saved.');
  }

  /**
   * Runs the tool with a complete, valid request.
   *
   * @return string
   *   What the tool would tell a model.
   */
  private function generate(): string {
    $tool = $this->tools->createInstance('apex_design:generate_scheme');
    $tool->setContextValue('description', 'A calm navy and warm sand palette');
    $tool->setContextValue('label', 'Harbor Calm');
    $tool->execute();

    return $tool->getReadableOutput();
  }

  /**
   * Every saved color scheme entity.
   *
   * @return array<string, \Drupal\Core\Entity\EntityInterface>
   *   The schemes, keyed by id.
   */
  private function savedSchemes(): array {
    return $this->container->get('entity_type.manager')
      ->getStorage('color_scheme')
      ->loadMultiple();
  }

}
