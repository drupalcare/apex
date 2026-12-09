<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_search\Unit;

use Drupal\apex_search\Service\Search\SearchEngineDetector;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Config\ImmutableConfig;
use Drupal\Core\Extension\ModuleHandlerInterface;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\Group;

/**
 * The search box's engine order: Search API, else core Search, else nothing.
 *
 * A site with core Search alone must still get a working APEX search box.
 */
#[Group('apex_search')]
final class SearchEngineOrderTest extends UnitTestCase {

  /**
   * A usable Search API index wins over core Search.
   */
  public function testSearchApiWins(): void {
    $detector = $this->detector(searchApi: TRUE, coreSearch: TRUE);

    self::assertSame('search', $detector->resultsPath());
    self::assertFalse($detector->usesCoreSearch());
  }

  /**
   * Without a usable Search API index, core Search's default page is used.
   */
  public function testCoreSearchIsTheFallback(): void {
    $detector = $this->detector(searchApi: FALSE, coreSearch: TRUE);

    self::assertSame('search/node', $detector->resultsPath());
    self::assertTrue($detector->usesCoreSearch());
  }

  /**
   * With neither engine there is no target, so no box and no button.
   */
  public function testNeitherEngineMeansNothing(): void {
    $detector = $this->detector(searchApi: FALSE, coreSearch: FALSE);

    self::assertNull($detector->resultsPath());
    self::assertFalse($detector->usesCoreSearch());
  }

  /**
   * Builds a detector over the given engines.
   */
  private function detector(bool $searchApi, bool $coreSearch): SearchEngineDetector {
    $moduleHandler = $this->createMock(ModuleHandlerInterface::class);
    $moduleHandler->method('moduleExists')->willReturnCallback(
      static fn(string $m): bool => match ($m) {
        'search_api' => $searchApi,
        'search' => $coreSearch,
        default => FALSE,
      },
    );

    $values = [
      'search_api.index.content' => ['status' => TRUE],
      'views.view.apex_search' => [
        'display' => ['page_1' => ['display_options' => ['path' => 'search']]],
      ],
    ];
    $configFactory = $this->createMock(ConfigFactoryInterface::class);
    $configFactory->method('listAll')->willReturn(['search_api.index.content']);
    $configFactory->method('get')->willReturnCallback(
      function (string $name) use ($values): ImmutableConfig {
        $config = $this->createMock(ImmutableConfig::class);
        $config->method('isNew')->willReturn(!isset($values[$name]));
        $config->method('get')->willReturnCallback(
          static fn(string $key): mixed => $values[$name][$key] ?? NULL,
        );
        return $config;
      },
    );

    $page = new class() {

      /**
       * Core SearchPage::getPath().
       */
      public function getPath(): string {
        return 'node';
      }

    };
    $repository = !$coreSearch ? NULL : new class($page) {

      /**
       * Constructs the stand-in.
       */
      public function __construct(private readonly object $page) {}

      /**
       * Core SearchPageRepository::getDefaultSearchPage().
       */
      public function getDefaultSearchPage(): string {
        return 'node_search';
      }

      /**
       * Core SearchPageRepository::getActiveSearchPages().
       *
       * @return array<string, object>
       *   Active pages keyed by id.
       */
      public function getActiveSearchPages(): array {
        return ['node_search' => $this->page];
      }

    };

    return new SearchEngineDetector($moduleHandler, $configFactory, $repository);
  }

}
