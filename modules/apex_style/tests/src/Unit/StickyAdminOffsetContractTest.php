<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_style\Unit;

use Drupal\Component\Serialization\Yaml;
use Drupal\Tests\UnitTestCase;
use Drupal\apex_style\Feature\ApexStyleFeatureProvider;
use Drupal\apex_style\Service\Style\AdminBarOffsetInterface;
use PHPUnit\Framework\Attributes\Group;

/**
 * The sticky navigation and header stick below a top admin bar.
 *
 * WHY THIS EXISTS. Both stuck at inset-block-start: 0, under core Toolbar,
 * core Navigation's top bar or Gin's bar. admin-offset.js now writes the
 * bar's height as --apex-offset-top (declared as 0 in apex_theme's tokens
 * layer), the CSS reads it with no fallback (rule 34), and the sticky scripts
 * move the shadow observer's edge and write --apex-scroll-offset.
 *
 * @group apex_style
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_style')]
final class StickyAdminOffsetContractTest extends UnitTestCase {

  /**
   * Reads a module file.
   */
  private function read(string $path): string {
    $contents = file_get_contents(dirname(__DIR__, 3) . '/' . $path);
    $this->assertIsString($contents, $path . ' exists.');
    return $contents;
  }

  /**
   * Both sticky rules read the offset, with no inline fallback.
   */
  public function testStickyRulesReadTheOffsetWithoutFallback(): void {
    foreach (['css/features/nav-sticky.css', 'css/features/header-sticky.css'] as $file) {
      $css = $this->read($file);
      $this->assertStringContainsString('inset-block-start: var(--apex-offset-top);', $css, $file);
      $this->assertStringNotContainsString('var(--apex-offset-top,', $css, $file);
      $this->assertStringNotContainsString('--drupal-displace-offset-top', $css, $file);
    }
  }

  /**
   * The measuring script stops without a bar and never trusts core's value.
   */
  public function testOffsetScriptContract(): void {
    $js = $this->read('js/features/admin-offset.js');
    $this->assertStringContainsString('if (!document.querySelector(BAR_SELECTOR)) {', $js);
    $this->assertStringContainsString("const PROPERTY = '--apex-offset-top';", $js);
    $this->assertStringContainsString("'apex:offset-top'", $js);
    $this->assertStringNotContainsString("getPropertyValue('--drupal-displace-offset-top')", $js);
  }

  /**
   * The sticky scripts follow the offset and write the scroll offset.
   */
  public function testStickyScriptsFollowTheOffset(): void {
    foreach (['js/features/nav-sticky.js', 'js/features/header-sticky.js'] as $file) {
      $js = $this->read($file);
      $this->assertStringContainsString("document.addEventListener('apex:offset-top', onOffset);", $js, $file);
      $this->assertStringContainsString('rootMargin: `${-adminOffset()}px 0px 0px 0px`', $js, $file);
      $this->assertStringContainsString("root.style.setProperty('--apex-scroll-offset'", $js, $file);
    }
  }

  /**
   * The library is declared, advertised, and needs no jQuery.
   */
  public function testLibraryIsDeclaredAndAdvertised(): void {
    $libraries = Yaml::decode($this->read('apex_style.libraries.yml'));
    $library = $libraries['admin-offset'] ?? NULL;
    $this->assertIsArray($library);
    $this->assertArrayHasKey('js/features/admin-offset.js', $library['js']);
    $this->assertNotContains('core/jquery', $library['dependencies']);
    $this->assertContains(AdminBarOffsetInterface::LIBRARY, (new ApexStyleFeatureProvider())->getLibraries());
  }

}
