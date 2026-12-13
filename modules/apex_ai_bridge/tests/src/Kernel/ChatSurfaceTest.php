<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_ai_bridge\Kernel;

use PHPUnit\Framework\Attributes\Group;
use Drupal\Tests\apex_ai_bridge\Traits\OptionalAiContribTrait;

use Drupal\apex\Service\ThemeDetectionServiceInterface;
use Drupal\apex_ai_bridge\Service\Chat\ChatSurfaceInterface;
use Drupal\Core\DependencyInjection\ContainerBuilder;
use Drupal\KernelTests\KernelTestBase;
use Drupal\Tests\apex_ai_bridge\Stub\ThemeDetectionStub;
use Drupal\Tests\user\Traits\UserCreationTrait;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * The chat surface appears on exactly the sites that should have it.
 *
 * The widget reaches an agent that can write, so each of its four gates is
 * load-bearing and is asserted separately; a combined test cannot say which
 * gate failed.
 *
 * @group apex_ai_bridge
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[RunTestsInSeparateProcesses]
#[Group('apex_ai_bridge')]
final class ChatSurfaceTest extends KernelTestBase {

  use OptionalAiContribTrait;

  use UserCreationTrait;

  /**
   * {@inheritdoc}
   *
   * `ai_chatbot` is enabled per test; the first test needs a site without it.
   *
   * @var list<string>
   */
  protected static $modules = [
    'system',
    'user',
    'key',
    'ai',
    'ai_agents',
    'ai_assistant_api',
    'apex',
    'apex_ai_gateway',
    'apex_ai_bridge',
  ];

  /**
   * {@inheritdoc}
   */
  public function register(ContainerBuilder $container): void {
    parent::register($container);
    $container->register('apex.theme_detection', ThemeDetectionStub::class);
    $container->setAlias(ThemeDetectionServiceInterface::class, 'apex.theme_detection');
  }

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    $this->skipWithoutOptionalContrib(['ai_agents', 'ai_assistant_api']);
    parent::setUp();
    $this->installEntitySchema('user');
    $this->setUpCurrentUser(permissions: ['administer themes']);
  }

  /**
   * Without ai_chatbot there is no surface, and no error either.
   *
   * The chatbot module is not a dependency: a site may want APEX's tools
   * without a chat widget.
   */
  public function testWithoutTheChatbotModuleThereIsNoSurface(): void {
    $surface = $this->surface();

    self::assertFalse($surface->isAvailable());
    self::assertSame([], $surface->build());
  }

  /**
   * With everything in place, the surface is available and renders.
   */
  public function testWithEverythingInPlaceItRenders(): void {
    $this->enableChatbot();
    $surface = $this->surface();

    self::assertTrue(
      $surface->isAvailable(),
      'All four gates pass: module, APEX theme, permission, assistant.',
    );
    self::assertNotSame(
      [],
      $surface->build(),
      'It renders something rather than an empty array.',
    );
  }

  /**
   * The widget carries the assistant's name, not the plugin's default.
   *
   * `#header` is the block's `label`; unset, the bar that opens the chat has
   * no name and `bot_name` falls back to "Generic Chatbot".
   */
  public function testTheWidgetCarriesTheAssistantsIdentity(): void {
    $this->enableChatbot();

    $build = $this->surface()->build();

    self::assertNotSame([], $build, 'Precondition: it renders at all.');
    self::assertSame(
      'APEX Designer',
      (string) ($build['#header'] ?? ''),
      'The bar that opens the chat is named after the assistant.',
    );
  }

  /**
   * On a theme that is not APEX-based, nothing is placed.
   *
   * On another theme its answers would be about settings that page does not
   * use.
   */
  public function testOnNonApexThemeThereIsNoSurface(): void {
    $this->enableChatbot();
    $this->themeStub()->isApex = FALSE;

    self::assertFalse($this->surface()->isAvailable());
    self::assertSame([], $this->surface()->build());
  }

  /**
   * Without `administer themes`, nothing is placed.
   *
   * The gate that matters most: every write tool checks this same permission.
   */
  public function testWithoutThePermissionThereIsNoSurface(): void {
    $this->enableChatbot();
    $this->setUpCurrentUser(permissions: []);

    self::assertFalse($this->surface()->isAvailable());
    self::assertSame([], $this->surface()->build());
  }

  /**
   * With the assistant deleted, nothing is placed.
   *
   * A missing assistant would render a widget that errors on first use.
   */
  public function testWithoutTheAssistantThereIsNoSurface(): void {
    $this->enableChatbot();
    self::assertTrue($this->surface()->isAvailable(), 'Precondition.');

    $storage = $this->container->get('entity_type.manager')->getStorage('ai_assistant');
    $assistant = $storage->load('apex_designer');
    self::assertNotNull($assistant, 'Precondition: the shipped assistant exists.');
    $assistant->delete();

    self::assertFalse($this->surface()->isAvailable());
  }

  /**
   * Enables ai_chatbot and installs this module's shipped agent config.
   *
   * The chatbot ships inside the `ai` package.
   */
  private function enableChatbot(): void {
    $this->enableModules(['ai_chatbot']);
    $this->installConfig(['apex_ai_bridge']);
  }

  /**
   * The theme-detection stub the CURRENT container holds.
   *
   * Fetched per call: enableModules() rebuilds the container, so a reference
   * from setUp() belongs to the discarded one.
   *
   * @return \Drupal\Tests\apex_ai_bridge\Stub\ThemeDetectionStub
   *   The live stub.
   */
  private function themeStub(): ThemeDetectionStub {
    $stub = $this->container->get('apex.theme_detection');
    self::assertInstanceOf(ThemeDetectionStub::class, $stub);

    return $stub;
  }

  /**
   * The service under test, freshly resolved.
   *
   * Fetched per call: a reference taken before enableModules() would answer
   * with the old module list.
   *
   * @return \Drupal\apex_ai_bridge\Service\Chat\ChatSurfaceInterface
   *   The chat surface.
   */
  private function surface(): ChatSurfaceInterface {
    return $this->container->get(ChatSurfaceInterface::class);
  }

}
