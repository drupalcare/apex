<?php

declare(strict_types=1);

namespace Drupal\Tests\apex\Unit\Service\Integration;

use Drupal\apex\Service\Integration\IntegrationLibraryProvider;
use Drupal\apex\Service\ThemeDetectionServiceInterface;
use Drupal\Core\Extension\ModuleExtensionList;
use Drupal\Core\Extension\ModuleHandlerInterface;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests the integration libraries built from apex.integrations.yml.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[CoversClass(IntegrationLibraryProvider::class)]
#[Group('apex')]
final class IntegrationLibraryProviderTest extends UnitTestCase {

  /**
   * A temporary module directory holding the registry under test.
   */
  private string $dir;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->dir = sys_get_temp_dir() . '/apex-integration-' . bin2hex(random_bytes(4));
    mkdir($this->dir);
    file_put_contents($this->dir . '/apex.integrations.yml', <<<'YAML'
      cookies:
        module: cookies
        library: cookiesjsr.conf
        css: css/integrations/cookies.css
      missing_css:
        module: other
        library: lib
      not_a_map: text
      YAML);
  }

  /**
   * {@inheritdoc}
   */
  protected function tearDown(): void {
    unlink($this->dir . '/apex.integrations.yml');
    rmdir($this->dir);
    parent::tearDown();
  }

  /**
   * Builds the provider under a given theme and installed-module answer.
   */
  private function provider(bool $apexTheme, bool $installed): IntegrationLibraryProvider {
    $list = $this->createMock(ModuleExtensionList::class);
    $list->method('getPath')->willReturn($this->dir);
    $handler = $this->createMock(ModuleHandlerInterface::class);
    $handler->method('moduleExists')->willReturn($installed);
    $theme = $this->createMock(ThemeDetectionServiceInterface::class);
    $theme->method('isApexTheme')->willReturn($apexTheme);
    return new IntegrationLibraryProvider($list, $handler, $theme);
  }

  /**
   * Only well-formed entries become libraries.
   */
  public function testBuildsOneLibraryPerValidEntry(): void {
    $libraries = $this->provider(TRUE, TRUE)->buildLibraries();
    self::assertSame(['integration.cookies'], array_keys($libraries));
    self::assertSame(
      ['component' => ['css/integrations/cookies.css' => []]],
      $libraries['integration.cookies']['css'],
    );
  }

  /**
   * Under an APEX theme, with the module installed, the library rides along.
   */
  public function testAttachesToTheContributedLibrary(): void {
    $libraries = ['cookiesjsr.conf' => ['dependencies' => ['core/drupal']]];
    $this->provider(TRUE, TRUE)->attach($libraries, 'cookies');
    self::assertSame(
      ['core/drupal', 'apex/integration.cookies'],
      $libraries['cookiesjsr.conf']['dependencies'],
    );
  }

  /**
   * Nothing is attached outside an APEX theme, its module and its extension.
   */
  public function testAttachesNothingOutsideItsCase(): void {
    $original = ['cookiesjsr.conf' => ['dependencies' => ['core/drupal']]];

    $libraries = $original;
    $this->provider(FALSE, TRUE)->attach($libraries, 'cookies');
    self::assertSame($original, $libraries, 'Attached under a non-APEX theme.');

    $libraries = $original;
    $this->provider(TRUE, FALSE)->attach($libraries, 'cookies');
    self::assertSame($original, $libraries, 'Attached without the module.');

    $libraries = $original;
    $this->provider(TRUE, TRUE)->attach($libraries, 'node');
    self::assertSame($original, $libraries, 'Attached to another extension.');
  }

}
