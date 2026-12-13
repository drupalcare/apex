<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_ai_bridge\Kernel;

use PHPUnit\Framework\Attributes\Group;
use Drupal\apex_schemes\ColorSchemeInterface;
use Drupal\apex_schemes\GroundSet;
use Drupal\apex_schemes\Service\Ai\AiColorServiceInterface;
use Drupal\apex_schemes\Service\Ai\AiSchemeResult;
use Drupal\KernelTests\KernelTestBase;
use Drupal\Tests\apex_ai_bridge\Stub\AiColorServiceStub;
use Drupal\Tests\user\Traits\UserCreationTrait;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * What `apex_generate_scheme` does once the provider actually answers.
 *
 * `generate_scheme`, `assist_field` and `compose_page` return early when no AI
 * provider is configured, which is the harness default, so their refusal
 * path says nothing about success. This runs the branch past the provider
 * call: the entity, id, CSS, warnings and "not active yet" advice.
 *
 * @group apex_ai_bridge
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[RunTestsInSeparateProcesses]
#[Group('apex_ai_bridge')]
final class GenerateSchemeSuccessTest extends KernelTestBase {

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
   * The stubbed color service, so a test can set the next answer.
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

    // Replaces the provider call, not the tool (see the stub for the seam).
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

    // After parent::setUp(): enableModules() rebuilds the container, leaving
    // an earlier stub in a discarded one.
    $this->aiColor = $this->container->get('apex_schemes.ai_color_service');
    $this->tools = $this->container->get('plugin.manager.ai.function_calls');

    $this->setUpCurrentUser(permissions: [
      'view color schemes',
      'create color schemes',
      'use ai color generation',
    ]);
  }

  /**
   * Control: the stub really is the service the tool will call.
   *
   * Otherwise a container keeping the real service would exercise the refusal
   * path again.
   */
  public function testTheStubIsWiredIn(): void {
    self::assertInstanceOf(
      AiColorServiceStub::class,
      $this->container->get(AiColorServiceInterface::class),
      'The interface alias must resolve to the stub.',
    );
    self::assertTrue(
      $this->container->get(AiColorServiceInterface::class)->isAvailable(),
      'And it must report itself available, or the tool returns early.',
    );
  }

  /**
   * A successful generation creates the scheme entity and its CSS.
   */
  public function testSuccessfulGenerationCreatesTheScheme(): void {
    $output = $this->runTool('apex_design:generate_scheme', [
      'description' => 'A calm navy and warm sand palette',
      'label' => 'Harbor Calm',
      'mode' => 'light',
    ]);

    $schemes = $this->container->get('entity_type.manager')
      ->getStorage('color_scheme')
      ->loadMultiple();

    self::assertCount(1, $schemes, 'Exactly one scheme was created.');

    $scheme = reset($schemes);
    self::assertInstanceOf(ColorSchemeInterface::class, $scheme);

    // The regions the provider returned are the regions stored.
    self::assertSame(
      $this->aiColor->palette(),
      $scheme->getRegions(),
      'The stored regions are the ones the service returned.',
    );
    self::assertSame('Harbor Calm', $scheme->label());
    self::assertTrue($scheme->status(), 'The scheme is enabled.');

    // Reported accurately, including that it is not live yet.
    self::assertStringContainsString('Harbor Calm', $output);
    self::assertStringContainsString((string) $scheme->id(), $output);
    self::assertStringContainsString('NOT active yet', $output);
  }

  /**
   * The editor's mode and ground set reach the service unchanged.
   *
   * The engine resolves grounds, not the provider, so the model must not make
   * these two choices.
   */
  public function testTheModeAndGroundSetArePassedThrough(): void {
    $this->runTool('apex_design:generate_scheme', [
      'description' => 'Deep forest greens',
      'label' => 'Forest Floor',
      'mode' => 'dark',
      'ground_set' => 'tinted',
    ]);

    self::assertCount(1, $this->aiColor->calls, 'The service was called once.');

    [$prompt, $mode, $provider, $groundSet] = $this->aiColor->calls[0];

    self::assertSame('Deep forest greens', $prompt);
    self::assertSame('dark', $mode);
    self::assertNull($provider, 'The site default provider is used.');
    self::assertSame(GroundSet::Tinted, $groundSet);

    // Assigned first: reset() takes a reference, and the suite fails on
    // notices.
    $schemes = $this->container->get('entity_type.manager')
      ->getStorage('color_scheme')
      ->loadMultiple();
    $scheme = reset($schemes);

    self::assertInstanceOf(ColorSchemeInterface::class, $scheme);
    self::assertSame(
      'tinted',
      $scheme->get('ground_set'),
      'And the ground set is recorded on the entity, not just requested.',
    );
    self::assertSame('ai', $scheme->get('generation_method'));
  }

  /**
   * Contrast warnings are surfaced, and do not prevent the scheme.
   *
   * `AiSchemeResult` documents these as WCAG advice rather than a rejection.
   */
  public function testWarningsAreReportedAndTheSchemeStillSaves(): void {
    $this->aiColor->nextResult = AiSchemeResult::ok(
      $this->aiColor->palette(),
      ['Header text on header background is 2.1:1, below AA.'],
    );

    $output = $this->runTool('apex_design:generate_scheme', [
      'description' => 'Low contrast on purpose',
      'label' => 'Faint',
    ]);

    self::assertStringContainsString('below AA', $output);
    self::assertCount(
      1,
      $this->container->get('entity_type.manager')
        ->getStorage('color_scheme')
        ->loadMultiple(),
      'A warning is advice, so the scheme is still created.',
    );
  }

  /**
   * A failed generation creates nothing.
   */
  public function testFailedGenerationCreatesNoScheme(): void {
    $this->aiColor->nextResult = AiSchemeResult::fail('The model returned prose, not a palette.');

    $output = $this->runTool('apex_design:generate_scheme', [
      'description' => 'Something unparseable',
      'label' => 'Broken',
    ]);

    self::assertStringContainsString('could not be generated', $output);
    self::assertSame(
      [],
      $this->container->get('entity_type.manager')
        ->getStorage('color_scheme')
        ->loadMultiple(),
      'A failure must not leave a half-made scheme behind.',
    );
  }

  /**
   * Two schemes with the same name get distinct ids.
   *
   * The id derives from the label; a collision would overwrite the first.
   */
  public function testSecondSchemeWithTheSameNameDoesNotOverwriteTheFirst(): void {
    $context = [
      'description' => 'A calm navy palette',
      'label' => 'Harbor',
    ];

    $this->runTool('apex_design:generate_scheme', $context);
    $this->runTool('apex_design:generate_scheme', $context);

    self::assertCount(
      2,
      $this->container->get('entity_type.manager')
        ->getStorage('color_scheme')
        ->loadMultiple(),
      'The second generation must not replace the first.',
    );
  }

  /**
   * Runs a tool and returns what it would say.
   *
   * @param string $id
   *   The plugin id.
   * @param array<string, mixed> $context
   *   Context values.
   *
   * @return string
   *   The readable output.
   */
  private function runTool(string $id, array $context = []): string {
    $tool = $this->tools->createInstance($id);

    foreach ($context as $name => $value) {
      $tool->setContextValue($name, $value);
    }

    $tool->execute();

    return $tool->getReadableOutput();
  }

}
