<?php

declare(strict_types=1);

namespace Drupal\Tests\apex\Kernel;

use Drupal\apex\Service\ThemeDetectionServiceInterface;
use Drupal\apex\Service\Document\StandaloneDocument;
use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Extension\ThemeSettingsProvider;
use Drupal\Core\File\FileUrlGeneratorInterface;
use Drupal\Core\Language\LanguageManagerInterface;
use Drupal\Core\Security\TrustedCallbackInterface;
use Drupal\KernelTests\KernelTestBase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * The standalone response renders as a root: placeholders resolved.
 *
 * Uses the real renderer. A mocked renderer cannot show that a lazy builder
 * is replaced or that the root's required cache contexts reach the response.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[CoversClass(StandaloneDocument::class)]
#[Group('apex')]
#[RunTestsInSeparateProcesses]
final class StandaloneDocumentRespondTest extends KernelTestBase implements TrustedCallbackInterface {

  /**
   * {@inheritdoc}
   *
   * @var list<string>
   */
  protected static $modules = ['system'];

  /**
   * {@inheritdoc}
   */
  public static function trustedCallbacks(): array {
    return ['lazy'];
  }

  /**
   * Lazy builder used by the test.
   */
  public static function lazy(): array {
    return [
      '#markup' => 'lazy-output',
      '#cache' => ['tags' => ['apex_lazy_tag']],
    ];
  }

  /**
   * A child's cache tag and the root's required contexts reach the response.
   */
  public function testChildMetadataReachesResponse(): void {
    $response = $this->document()->respond('container', [
      'children' => [
        '#markup' => '<p>child-output</p>',
        '#cache' => ['tags' => ['apex_child_tag'], 'max-age' => 60],
      ],
    ], new CacheableMetadata());

    // Control: the template really rendered the child.
    self::assertStringContainsString('child-output', (string) $response->getContent());
    $metadata = $response->getCacheableMetadata();
    self::assertContains('apex_child_tag', $metadata->getCacheTags());
    self::assertSame(60, $metadata->getCacheMaxAge());
    // Added by doRenderRoot() from renderer.config required_cache_contexts.
    self::assertContains('languages:language_interface', $metadata->getCacheContexts());
  }

  /**
   * A lazy builder is rendered into the HTML, not left as a placeholder.
   */
  public function testLazyBuilderIsReplaced(): void {
    $response = $this->document()->respond('container', [
      'children' => [
        '#lazy_builder' => [self::class . '::lazy', []],
        '#create_placeholder' => TRUE,
      ],
    ], new CacheableMetadata());

    $html = (string) $response->getContent();
    self::assertStringContainsString('lazy-output', $html);
    self::assertStringNotContainsString('drupal-render-placeholder', $html);
    self::assertContains('apex_lazy_tag', $response->getCacheableMetadata()->getCacheTags());
  }

  /**
   * Builds the service with the real renderer; respond() uses nothing else.
   */
  private function document(): StandaloneDocument {
    return new StandaloneDocument(
      $this->createMock(ThemeDetectionServiceInterface::class),
      $this->container->get('renderer'),
      $this->createMock(ConfigFactoryInterface::class),
      $this->createMock(LanguageManagerInterface::class),
      $this->createMock(ThemeSettingsProvider::class),
      $this->createMock(FileUrlGeneratorInterface::class),
    );
  }

}
