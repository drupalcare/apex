<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_overlay_search\FunctionalJavascript;

use Drupal\block\Entity\Block;
use Drupal\Tests\apex\FunctionalJavascript\ApexThemeWebDriverTestBase;
use Drupal\Tests\apex_overlay_search\Traits\ApexOverlaySearchFixtureTrait;
use Drupal\user\RoleInterface;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Two different blocks in `overlay_search` come out the SAME WIDTH.
 *
 * `OverlayRegionAcceptsAnyBlockTest` pins that any block renders; this pins
 * that they do not look different. Under `display: flex` on the region's
 * inner container (overriding the theme's `.apex-grid`) every block is
 * content-sized, so a Search API block (`size="30"`) gave a 388px input and
 * core Search (`size="15"`) gave 157px.
 *
 * It needs a real browser: `BrowserTestBase` has no layout engine. It compares
 * two blocks because a single block in a flex row looks normal, and it also
 * measures the form inside each block, since a rule such as
 * `form { display: inline-flex; inline-size: auto }` keeps both blocks full
 * width while shrinking the form.
 *
 * The module's `inline-size: 100%` on the search input is redundant with
 * `apex_theme/css/base/apex-base.css:573`, so no further layer is asserted.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_overlay_search')]
#[RunTestsInSeparateProcesses]
final class OverlayRegionBlockParityTest extends ApexThemeWebDriverTestBase {

  use ApexOverlaySearchFixtureTrait;

  /**
   * {@inheritdoc}
   *
   * @var list<string>
   */
  protected static $modules = [
    'apex_overlay_search',
    'block',
    'node',
    // Core Search supplies one of the two blocks; Search API is absent since
    // parity is a layout property.
    'search',
  ];

  /**
   * A core search block and an ordinary block render at identical widths.
   */
  public function testTwoDifferentBlocksRenderAtTheSameWidth(): void {
    // Both roles: `SearchBlock::blockAccess()` is
    // `allowedIfHasPermission($account, 'search content')`
    // (core/modules/search/src/Plugin/Block/SearchBlock.php:63-65) and this
    // test browses as the admin from ::loginAsOverlaySearchAdmin().
    foreach ([RoleInterface::ANONYMOUS_ID, RoleInterface::AUTHENTICATED_ID] as $role) {
      // As user_role_grant_permissions() did (deprecated in 11.5).
      $this->container->get('entity_type.manager')->getStorage('user_role')
        ->loadOverrideFree($role)
        ->grantPermission('search content')
        ->trustData()
        ->save();
    }
    $this->clearOverlayRegion();
    $this->placeInOverlay('parity_search', 'search_form_block', -10);
    $this->placeInOverlay('parity_plain', 'system_powered_by_block', 10);

    $this->loginAsOverlaySearchAdmin();
    $this->drupalGet('<front>');

    $this->assertSession()->waitForElement(
      'css',
      '.apex-overlay-search__trigger--open button',
    );
    $this->click('.apex-overlay-search__trigger--open button');

    // The overlay animates its height open; a zero-height container reports
    // zero widths.
    $this->assertJsCondition(
      "(function () { var p = document.getElementById('overlay-search');"
      . ' return p && p.getBoundingClientRect().height > 0; })()',
      10000,
      'The overlay never opened, so there is nothing to measure.',
    );

    // The content box, not the border box: the inner carries
    // `padding-inline: 1rem`, so its getBoundingClientRect() is 32px wider
    // than the column its children occupy.
    $script = <<<'JS'
(function () {
  var inner = document.querySelector('.apex-overlay-search__inner');
  var s = inner.querySelector('#block-parity-search');
  var p = inner.querySelector('#block-parity-plain');
  if (!s || !p) { return 'MISSING'; }
  var form = s.querySelector('form');
  if (!form) { return 'NOFORM'; }
  function contentWidth(el) {
    var cs = window.getComputedStyle(el);
    return el.clientWidth
      - parseFloat(cs.paddingLeft) - parseFloat(cs.paddingRight);
  }
  return [
    Math.round(s.getBoundingClientRect().width),
    Math.round(p.getBoundingClientRect().width),
    Math.round(contentWidth(inner)),
    Math.round(form.getBoundingClientRect().width),
    Math.round(contentWidth(s))
  ].join(':');
})()
JS;

    $widths = $this->getSession()->evaluateScript($script);

    $this->assertNotSame(
      'MISSING',
      $widths,
      'One of the two blocks is not inside the overlay inner container, so no '
      . 'width comparison happened at all.',
    );
    $this->assertNotSame(
      'NOFORM',
      $widths,
      'The core Search block rendered no <form>, so the form-width half of '
      . 'this test measured nothing. Either the block was denied or its '
      . 'markup changed.',
    );

    [$search, $plain, $inner, $form, $blockContent] = array_map(
      'intval',
      explode(':', (string) $widths),
    );

    $this->assertGreaterThan(
      0,
      $inner,
      'The region container measured zero width, so both blocks would compare '
      . 'equal for the wrong reason.',
    );

    $this->assertSame(
      $search,
      $plain,
      sprintf(
        "Two blocks in `overlay_search` rendered at different widths — core "
        . "search %dpx against an ordinary block %dpx, in a %dpx region.\n\n"
        . 'That is the flex-override defect returning: the region is sizing '
        . 'blocks by their content instead of letting apex_theme\'s .apex-grid '
        . 'give each one the full column. A search box whose width depends on '
        . "its form's `size` attribute is the visible symptom.",
        $search,
        $plain,
        $inner,
      ),
    );

    // Both must fill the region, not merely match: two equally shrunken
    // blocks would satisfy the assertion above.
    $this->assertSame(
      $inner,
      $search,
      sprintf(
        'Both blocks matched each other at %dpx but the region is %dpx, so '
        . 'neither is full width and the grid is not governing.',
        $search,
        $inner,
      ),
    );

    // The assertions above compare blocks; `.apex-overlay-search__inner form`
    // with `display: inline-flex; inline-size: auto` would keep both blocks
    // full width while shrinking the form to its `size` attribute, so the form
    // is measured too.
    $this->assertSame(
      $blockContent,
      $form,
      sprintf(
        "The search form is %dpx inside a %dpx block — it is sizing itself to "
        . "its content instead of filling the block.\n\n"
        . 'That is the `size`-attribute defect one level down: the region may '
        . 'be laying blocks out correctly while the form inside shrinks to '
        . 'fit, which looks identical to a visitor. `.apex-overlay-search__'
        . 'inner form` must keep `inline-size: 100%%` and a block-level '
        . '`display`.',
        $form,
        $blockContent,
      ),
    );

  }

  /**
   * Empties the overlay region without assuming the theme seeded it.
   *
   * The region starts empty (`apex_search` is not in $modules), so the shared
   * `emptyOverlaySearchRegion()`, which asserts a seed exists, cannot be used.
   */
  private function clearOverlayRegion(): void {
    $storage = $this->container->get('entity_type.manager')
      ->getStorage('block');
    $blocks = $storage->loadByProperties([
      'theme' => 'apex_theme',
      'region' => 'overlay_search',
    ]);
    if ($blocks !== []) {
      $storage->delete($blocks);
    }
    $this->rebuildAll();
  }

  /**
   * Places a block in the overlay region.
   *
   * @param string $id
   *   The block config id.
   * @param string $plugin
   *   The block plugin id.
   * @param int $weight
   *   The block weight.
   */
  private function placeInOverlay(
    string $id,
    string $plugin,
    int $weight = 0,
  ): void {
    Block::create([
      'id' => $id,
      'theme' => 'apex_theme',
      'region' => 'overlay_search',
      'weight' => $weight,
      'plugin' => $plugin,
      'settings' => [
        'id' => $plugin,
        'label' => 'Parity ' . $id,
        'label_display' => '0',
      ],
      'visibility' => [],
    ])->save();

    $this->rebuildAll();
  }

}
