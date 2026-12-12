<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_overlay_search\Functional;

use Drupal\block\Entity\Block;
use Drupal\user\RoleInterface;
use Drupal\Tests\apex\Functional\ApexThemeBrowserTestBase;
use Drupal\Tests\apex_overlay_search\Traits\ApexOverlaySearchFixtureTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * The overlay_search region takes ANY block, and the trigger follows it.
 *
 * The contract has two halves, both pinned here:
 *   1. whatever is placed in the region renders there, and
 *   2. the header trigger appears when the region has content and not
 *      otherwise (the theme's `{% if page.overlay_search %}`).
 *
 * The module must not declare `display: flex` on the region's inner container:
 * that overrides the `.apex-grid` layout `apex_theme` owns
 * (`css/layout/apex-layout.css`), making each block content-sized so the
 * search input width followed the form's `size` attribute.
 *
 * With no Search API, the seeded `apex_search_form` block denies access and
 * the region goes empty; the trigger correctly disappears, and the empty case
 * is pinned so nobody renders the trigger unconditionally.
 *
 * No search engine is installed here on purpose: the region is general
 * purpose.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_overlay_search')]
#[RunTestsInSeparateProcesses]
final class OverlayRegionAcceptsAnyBlockTest extends ApexThemeBrowserTestBase {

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
    // Core Search, so `search_form_block` exists; deliberately not Search API,
    // since the region must not care which engine a site runs.
    'search',
  ];

  /**
   * The header trigger the theme renders when the region has content.
   */
  private const TRIGGER = '.apex-overlay-search__trigger--open button';

  /**
   * The region container itself.
   */
  private const OVERLAY = '#overlay-search';

  /**
   * The core search form inside the probe block, matched by its id.
   *
   * Not by its `search-block-form` class: on Drupal 11.3, BlockViewBuilder
   * moves the form's #attributes (that class included) onto the block
   * wrapper; 11.5 leaves them on a typed element such as a form.
   */
  private const CORE_SEARCH_FORM = ' #block-probe-core-search form#search-block-form';

  /**
   * Core's search block renders in the region, and the trigger appears.
   */
  public function testCoreSearchBlockRendersInTheRegion(): void {
    $this->grantSearchContent();
    $this->clearOverlayRegion();
    $this->placeInOverlay('probe_core_search', 'search_form_block');

    $this->drupalGet('<front>');

    $this->assertSession()->elementExists(
      'css',
      self::OVERLAY . self::CORE_SEARCH_FORM,
    );
    $this->assertSession()->elementExists('css', self::TRIGGER);
  }

  /**
   * A block with no form at all renders just as happily.
   *
   * Nothing about the region's markup or CSS may assume a form is present.
   */
  public function testAnOrdinaryNonSearchBlockRendersInTheRegion(): void {
    $this->clearOverlayRegion();
    $this->placeInOverlay('probe_plain', 'system_powered_by_block');

    $this->drupalGet('<front>');

    $this->assertSession()->elementExists(
      'css',
      self::OVERLAY . ' #block-probe-plain',
    );
    $this->assertSession()->elementExists('css', self::TRIGGER);
  }

  /**
   * Two unrelated blocks coexist in the region.
   *
   * Under `display: flex` two blocks share one nowrap row and shrink to their
   * content; under the theme's grid they stack full width. A single-block test
   * cannot tell those apart.
   */
  public function testTwoUnrelatedBlocksCoexistInTheRegion(): void {
    $this->grantSearchContent();
    $this->clearOverlayRegion();
    $this->placeInOverlay('probe_core_search', 'search_form_block', -10);
    $this->placeInOverlay('probe_plain', 'system_powered_by_block', 10);

    $this->drupalGet('<front>');

    $this->assertSession()->elementExists(
      'css',
      self::OVERLAY . self::CORE_SEARCH_FORM,
    );
    $this->assertSession()->elementExists(
      'css',
      self::OVERLAY . ' #block-probe-plain',
    );
    $this->assertSession()->elementExists('css', self::TRIGGER);
  }

  /**
   * An empty region renders no trigger — the control that can differ.
   *
   * Without this the tests above pass on a theme that prints the trigger
   * unconditionally. A seeded block that cannot render leaves the region
   * empty and the button correctly vanishes.
   */
  public function testAnEmptyRegionRendersNoTrigger(): void {
    $this->clearOverlayRegion();

    $this->drupalGet('<front>');

    $this->assertSession()->elementNotExists('css', self::TRIGGER);
    $this->assertSession()->elementNotExists('css', self::OVERLAY);
  }

  /**
   * Lets anonymous users see core's search block.
   *
   * `SearchBlock::blockAccess()` is `allowedIfHasPermission($account,
   * 'search content')` (`core/modules/search/src/Plugin/Block/
   * SearchBlock.php:63-65`) and a fresh install does not grant it to
   * anonymous; a denying block empties the region and takes the trigger with
   * it, looking like the overlay refusing core's block.
   */
  private function grantSearchContent(): void {
    // As user_role_grant_permissions() did (deprecated in 11.5): the role
    // without config overrides. Not trustData(): it is deprecated from 11.4.
    $this->container->get('entity_type.manager')->getStorage('user_role')
      ->loadOverrideFree(RoleInterface::ANONYMOUS_ID)
      ->grantPermission('search content')
      ->save();
    $this->rebuildAll();
  }

  /**
   * Empties the overlay region, without assuming anything was in it.
   *
   * Not `emptyOverlaySearchRegion()`, which asserts the region is non-empty
   * first. Here the region starts empty: `apex_search` is not in $modules, so
   * core skips the optional config that seeds `apex_search_form`.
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
   *   The block config id. Underscores become hyphens in the rendered
   *   `#block-…` id, which is what the assertions above select on.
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
        'label' => 'Probe ' . $id,
        'label_display' => '0',
      ],
      'visibility' => [],
    ])->save();

    $this->rebuildAll();
  }

}
