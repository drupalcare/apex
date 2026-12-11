<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_blueprint\Unit;

use Drupal\apex\Service\Document\StandaloneDocumentInterface as ApexStandaloneDocumentInterface;
use Drupal\apex_blueprint\Service\Document\StandaloneDocument;
use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Cache\CacheableResponse;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\IgnoreDeprecations;

/**
 * The deprecated blueprint document service hands every call to the parent.
 *
 * The head, context and response logic, and the cacheability it contributes,
 * live in the parent's apex.standalone_document service and are tested there
 * (Drupal\Tests\apex\Unit\StandaloneDocumentCacheabilityTest). This forwarder
 * must pass each argument through and return the parent's result unchanged,
 * including the optional cacheability, or a caller on the old service would
 * lose the cache metadata.
 *
 * The forwarder's constructor logs its own deprecation on purpose.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[CoversClass(StandaloneDocument::class)]
#[Group('apex_blueprint')]
#[IgnoreDeprecations]
final class StandaloneDocumentCacheabilityTest extends UnitTestCase {

  /**
   * The head call reaches the parent with the same cacheability object.
   */
  public function testHeadForwardsTheCacheabilityToTheParent(): void {
    $cacheability = new CacheableMetadata();
    $inner = $this->createMock(ApexStandaloneDocumentInterface::class);
    $inner->expects(self::once())
      ->method('head')
      ->with('apex_blueprint.page', 'Name', 'Description', 'WebPage', ['k' => 'v'], $cacheability)
      ->willReturn(['canonical' => 'https://example.test/route']);

    $head = $this->document($inner)->head('apex_blueprint.page', 'Name', 'Description', 'WebPage', ['k' => 'v'], $cacheability);

    // Control: the parent's own return value came back untouched.
    self::assertSame(['canonical' => 'https://example.test/route'], $head);
  }

  /**
   * Omitting the metadata is still allowed and is forwarded as NULL.
   */
  public function testHeadWithoutCacheabilityForwardsNull(): void {
    $inner = $this->createMock(ApexStandaloneDocumentInterface::class);
    $inner->expects(self::once())
      ->method('head')
      ->with('apex_blueprint.page', 'Name', 'Description', 'WebPage', [], NULL)
      ->willReturn([]);

    self::assertSame([], $this->document($inner)->head('apex_blueprint.page', 'Name', 'Description'));
  }

  /**
   * Context and response are forwarded and return the parent's result.
   */
  public function testContextAndRespondForwardToTheParent(): void {
    $cacheability = new CacheableMetadata();
    $response = new CacheableResponse('x');
    $inner = $this->createMock(ApexStandaloneDocumentInterface::class);
    $inner->expects(self::once())->method('context')->with($cacheability)->willReturn(['a' => 1]);
    $inner->expects(self::once())->method('respond')->with('theme_hook', ['v' => 1], $cacheability)->willReturn($response);
    $inner->expects(self::once())->method('assertApexTheme');

    $document = $this->document($inner);
    $document->assertApexTheme();
    self::assertSame(['a' => 1], $document->context($cacheability));
    self::assertSame($response, $document->respond('theme_hook', ['v' => 1], $cacheability));
  }

  /**
   * Builds the forwarder.
   */
  private function document(ApexStandaloneDocumentInterface $inner): StandaloneDocument {
    return new StandaloneDocument($inner);
  }

}
