<?php

declare(strict_types=1);

namespace Drupal\Tests\apex\Functional;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * The parent module's page-level hooks, against a real APEX-rendered page.
 *
 * ApexHooks contributes two things to every front-end response: the baseline
 * libraries from ::pageAttachments() and the asset rewriting in ::cssAlter().
 * Both are gated on ThemeDetectionService, and both are invisible to Kernel
 * tests because they only exist once a page has actually been assembled by a
 * theme.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex')]
#[RunTestsInSeparateProcesses]
final class ApexPageAttachmentsTest extends ApexThemeBrowserTestBase {

  /**
   * The baseline libraries are attached on a page rendered by an APEX theme.
   */
  public function testBaselineLibrariesAttachUnderApexTheme(): void {
    $this->drupalGet('user/login');

    $assert = $this->assertSession();
    $assert->statusCodeEquals(200);
    // apex/layers — the cascade-layer ladder every APEX rule needs parsed
    // before it.
    $assert->responseContains('apex-layers.css');
    // apex/capabilities — the body-class primitive.
    $assert->responseContains('apex-capabilities.js');
  }

  /**
   * The baseline libraries are absent when the active theme is not APEX.
   *
   * This is what the ThemeDetectionService guard in ApexHooks exists for: the
   * APEX modules stay enabled — a site may keep them installed for an admin
   * workflow, and uninstalling them is blocked while the theme is installed —
   * but they must not push CSS or JS onto pages rendered by another theme.
   */
  public function testBaselineLibrariesSkippedUnderNonApexTheme(): void {
    $this->config('system.theme')->set('default', 'stark')->save();
    $this->rebuildAll();

    $this->drupalGet('user/login');

    $assert = $this->assertSession();
    $assert->statusCodeEquals(200);
    $assert->responseNotContains('apex-layers.css');
    $assert->responseNotContains('apex-capabilities.js');
  }

  /**
   * The cascade ladder is parsed before any other APEX stylesheet.
   *
   * The `@layer apex.…` ladder must be established before the first file that
   * opens one of those layers, so every library whose CSS opens a layer lists
   * apex/layers in its dependencies (CSS weights are deprecated in Drupal
   * 11.5). A rule inside an undeclared layer is ordered by where the layer
   * first appears instead, which silently reshuffles the whole cascade.
   * See docs/architecture/css-cascade-layers.md.
   */
  public function testCascadeLadderIsTheFirstApexStylesheet(): void {
    $this->drupalGet('user/login');
    $this->assertSession()->statusCodeEquals(200);

    $sheets = $this->apexStylesheetHrefs();
    $this->assertNotEmpty($sheets, 'APEX stylesheets are rendered.');
    $this->assertStringContainsString('apex-layers.css', $sheets[0]);
  }

  /**
   * APEX stylesheet URLs never carry the SDC `core/../` prefix.
   *
   * Drupal's SDC plugin manager prepends `core/../` to every generated
   * component library path
   * (ComponentPluginManager::makePathRelativeToLibraryRoot). The browser
   * normalizes it away, but it shows up raw in DevTools and view-source, so
   * ApexHooks::cssAlter() strips it. Asserted over every APEX stylesheet rather
   * than one known component, so a new component directory cannot reintroduce
   * it unnoticed.
   */
  public function testApexStylesheetPathsHaveNoRelativePrefix(): void {
    $this->drupalGet('user/login');
    $this->assertSession()->statusCodeEquals(200);

    foreach ($this->apexStylesheetHrefs() as $href) {
      $this->assertStringNotContainsString('core/../', $href);
    }
  }

  /**
   * Returns every APEX stylesheet URL on the current page, in document order.
   *
   * @return list<string>
   *   The href attribute of each <link rel="stylesheet"> pointing at an APEX
   *   module or the APEX theme, in the order the page emits them.
   */
  private function apexStylesheetHrefs(): array {
    $links = $this->getSession()->getPage()->findAll(
      'css',
      'link[rel="stylesheet"]',
    );

    $hrefs = [];
    foreach ($links as $link) {
      $href = (string) $link->getAttribute('href');
      if (str_contains($href, '/apex')) {
        $hrefs[] = $href;
      }
    }

    return $hrefs;
  }

}
