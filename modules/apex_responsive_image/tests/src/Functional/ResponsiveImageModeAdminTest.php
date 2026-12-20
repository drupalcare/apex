<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_responsive_image\Functional;

use Drupal\apex_responsive_image\Entity\ApexResponsiveImageModeInterface;
use Drupal\Tests\BrowserTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * The mode admin UI: four routes, one permission, one submit pipeline.
 *
 * The Unit and Kernel tests exercise the arithmetic; only HTTP proves:
 *
 *   1. The entity type's four handlers can be constructed. The list builder
 *      and form classes are named as strings in the entity annotation and
 *      instantiated by the entity type manager, so a renamed class resolves in
 *      no other gate.
 *   2. A saved mapping holds the image style and nothing else. The retired
 *      min_width key must not return: a key with no schema entry makes every
 *      core.entity_view_display using the formatter untyped config.
 *   3. The shipped modes carry no min_width either (config/optional installs
 *      once, then belongs to the site).
 *   4. The mappings table adds and removes rows without JavaScript: both
 *      buttons carry #ajax but are ordinary submit handlers, so a non-JS POST
 *      must rebuild through the form cache. MAX_MAPPINGS only means something
 *      at that boundary.
 *   5. validateForm()'s duplicate-image-style rule, which reads the #tree'd
 *      mappings from submitted form state.
 *
 * It runs on stark: the module stores in its own config entity type, and the
 * four routes gate on a permission only, which also proves the admin UI is
 * not theme-dependent.
 *
 * The formatter's rendered output is covered by
 * ResponsiveImageFormatterRenderTest.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_responsive_image')]
#[RunTestsInSeparateProcesses]
final class ResponsiveImageModeAdminTest extends BrowserTestBase {

  /**
   * {@inheritdoc}
   *
   * @var list<string>
   */
  protected static $modules = ['apex_responsive_image'];

  /**
   * {@inheritdoc}
   */
  protected $defaultTheme = 'stark';

  /**
   * The only permission any of the four routes asks for.
   */
  private const PERMISSION = 'administer apex responsive image modes';

  /**
   * The mode collection, and the base of every other route's path.
   */
  private const COLLECTION = 'admin/config/media/apex-responsive-image-mode';

  /**
   * The add form.
   */
  private const ADD = self::COLLECTION . '/add';

  /**
   * The edit form for one of the four shipped modes.
   */
  private const EDIT = self::COLLECTION . '/apex_hero/edit';

  /**
   * The delete form for the same shipped mode.
   */
  private const DELETE = self::COLLECTION . '/apex_hero/delete';

  /**
   * Every declared route renders, and only for the permission it declares.
   *
   * Proves the list builder and both form classes can be built. Asserted in
   * both directions so opening the UI to any authenticated user cannot hide
   * behind the positive half. Edit and delete use a shipped mode, so a failure
   * is about routing and handlers, not the save pipeline.
   */
  public function testEveryDeclaredRouteRendersOnlyForItsPermission(): void {
    $paths = [self::COLLECTION, self::ADD, self::EDIT, self::DELETE];

    foreach ($paths as $path) {
      $this->drupalGet($path);
      $this->assertSession()->statusCodeEquals(403);
    }

    $this->drupalLogin($this->drupalCreateUser());
    foreach ($paths as $path) {
      $this->drupalGet($path);
      $this->assertSession()->statusCodeEquals(403);
    }

    $this->drupalLogin($this->drupalCreateUser([self::PERMISSION]));
    foreach ($paths as $path) {
      $this->drupalGet($path);
      $this->assertSession()->statusCodeEquals(200);
    }
  }

  /**
   * The four shipped modes install complete, and the list builder shows them.
   *
   * Config/optional ships four modes and the twenty-four image styles they
   * reference. A mapping pointing at a style that did not ship is not an
   * error anywhere (loadImageStyles() skips it, so the srcset silently loses
   * a source); resolving every reference here is the only place it shows.
   * The collection assertions exercise the list builder's columns.
   */
  public function testTheShippedModesInstallCompleteAndAreListed(): void {
    $manager = $this->container->get('entity_type.manager');
    $styles = $manager->getStorage('image_style');

    /** @var array<string, \Drupal\apex_responsive_image\Entity\ApexResponsiveImageModeInterface> $modes */
    $modes = $manager->getStorage('apex_responsive_image_mode')
      ->loadMultiple();
    $ids = array_keys($modes);
    sort($ids);

    $this->assertSame(
      ['apex_card', 'apex_content', 'apex_hero', 'apex_shot'],
      $ids,
      'The shipped optional modes did not all install.',
    );

    // Iterated through the sorted id list, not key => value: fixed order and
    // no array key for the recursive domain guard.
    foreach ($ids as $id) {
      $mode = $modes[$id];
      $mappings = $mode->getMappings();
      $this->assertNotEmpty($mappings, sprintf('%s has no mappings.', $id));
      $this->assertLessThanOrEqual(
        ApexResponsiveImageModeInterface::MAX_MAPPINGS,
        count($mappings),
        sprintf('%s ships more mappings than the form allows.', $id),
      );

      $styleIds = [];
      foreach ($mappings as $mapping) {
        $this->assertNotNull(
          $styles->load($mapping['image_style']),
          sprintf(
            '%s maps to image style %s, which did not install.',
            $id,
            $mapping['image_style'],
          ),
        );
        $this->assertArrayNotHasKey(
          'min_width',
          $mapping,
          sprintf('%s still ships the retired min_width key.', $id),
        );
        $styleIds[] = $mapping['image_style'];
      }

      // A repeated image style emits a duplicate srcset candidate; the
      // browser keeps the first, so the second row is inert.
      $this->assertSame(
        array_values(array_unique($styleIds)),
        $styleIds,
        sprintf('%s maps the same image style more than once.', $id),
      );

      $this->assertNotNull(
        $styles->load($mode->getFallbackImageStyle()),
        sprintf('%s has no usable fallback image style.', $id),
      );
    }

    $this->drupalLogin($this->drupalCreateUser([self::PERMISSION]));
    $this->drupalGet(self::COLLECTION);
    $this->assertSession()->statusCodeEquals(200);

    foreach ($ids as $id) {
      $mode = $modes[$id];
      $this->assertSession()->pageTextContains((string) $mode->label());
      $this->assertSession()->pageTextContains($id);
      $this->assertSession()->pageTextContains(
        $mode->getFallbackImageStyle(),
      );
    }
  }

  /**
   * A saved mode stores the image style and nothing else.
   *
   * One submit, three claims: label and machine name round-trip,
   * fallback_image_style lands, and the mappings match the schema exactly
   * (assertSame, so an extra key or wrong type fails). Exact-matching the
   * whole mapping also catches anything else the form might start writing; a
   * schema-less key makes core.entity_view_display untyped config.
   */
  public function testASavedModeStoresOnlyTheImageStyle(): void {
    $this->drupalLogin($this->drupalCreateUser([self::PERMISSION]));
    $this->drupalGet(self::ADD);
    $this->assertSession()->statusCodeEquals(200);

    $this->submitForm([
      'label' => 'Test mode',
      'id' => 'test_mode',
      'mappings_wrapper[mappings][0][image_style]' => 'apex_ri_card_xs',
      'fallback_image_style' => 'apex_ri_card_fallback',
    ], 'Save');

    $this->assertSession()->addressEquals(self::COLLECTION);
    $this->assertSession()->pageTextContains(
      'Created APEX responsive image mode Test mode.',
    );

    $stored = $this->config(
      'apex_responsive_image.responsive_image_mode.test_mode',
    );
    $this->assertSame('Test mode', $stored->get('label'));
    $this->assertSame(
      'apex_ri_card_fallback',
      $stored->get('fallback_image_style'),
    );
    $this->assertSame(
      [['image_style' => 'apex_ri_card_xs']],
      $stored->get('mappings'),
      'The saved mapping is not the shape the schema declares.',
    );
  }

  /**
   * The mappings table grows without JavaScript, and stops at MAX_MAPPINGS.
   *
   * Both buttons carry #ajax but are plain submit handlers underneath; a
   * non-JS POST must survive a full rebuild through the form cache for the row
   * count to persist (the accessibility claim). The cap is asserted at the
   * boundary: at five rows the button is gone and the counter agrees.
   */
  public function testMappingRowsAreAddedWithoutJavaScriptUpToTheCap(): void {
    $this->drupalLogin($this->drupalCreateUser([self::PERMISSION]));
    $this->drupalGet(self::ADD);

    $this->assertSession()->pageTextContains('1/5 mappings');
    $this->assertSession()->fieldNotExists(
      'mappings_wrapper[mappings][1][image_style]',
    );

    $this->submitForm([], 'Add another mapping');
    $this->assertSession()->pageTextContains('2/5 mappings');
    $this->assertSession()->fieldExists(
      'mappings_wrapper[mappings][1][image_style]',
    );

    for ($i = 0; $i < 3; $i++) {
      $this->submitForm([], 'Add another mapping');
    }

    $this->assertSession()->pageTextContains(
      sprintf('5/%d mappings', ApexResponsiveImageModeInterface::MAX_MAPPINGS),
    );
    $this->assertSession()->fieldExists(
      'mappings_wrapper[mappings][4][image_style]',
    );
    $this->assertSession()->buttonNotExists('Add another mapping');
  }

  /**
   * An image style may only be mapped once, and a distinct set saves.
   *
   * Both directions use the same three-row shape, so the rejecting case
   * differs from the accepting one only by the repeated style (a negative
   * assertion alone would pass on a form that rejects everything). Every row
   * carries an image style because validateForm() skips empty rows.
   */
  public function testAnImageStyleMayOnlyBeMappedOnce(): void {
    $this->drupalLogin($this->drupalCreateUser([self::PERMISSION]));
    $this->drupalGet(self::ADD);
    $this->submitForm([], 'Add another mapping');
    $this->submitForm([], 'Add another mapping');

    $this->submitForm(
      $this->threeRowValues('repeated', 'apex_ri_card_sm', 'apex_ri_card_sm'),
      'Save',
    );
    $this->assertSession()->pageTextContains(
      'Each image style may only be mapped once.',
    );

    // Control: the same submit with one style changed must save.
    $this->drupalGet(self::ADD);
    $this->submitForm([], 'Add another mapping');
    $this->submitForm([], 'Add another mapping');

    $this->submitForm(
      $this->threeRowValues('distinct', 'apex_ri_card_sm', 'apex_ri_card_md'),
      'Save',
    );
    $this->assertSession()->pageTextNotContains(
      'Each image style may only be mapped once.',
    );
    $this->assertNotNull(
      $this->container->get('entity_type.manager')
        ->getStorage('apex_responsive_image_mode')
        ->load('distinct'),
      'A mode with distinct image styles was rejected.',
    );

    // The rejected attempt may not have created anything.
    $this->assertNull(
      $this->container->get('entity_type.manager')
        ->getStorage('apex_responsive_image_mode')
        ->load('repeated'),
      'A mode that failed validation was created anyway.',
    );
  }

  /**
   * Deleting a mode removes it, and its own routes stop resolving.
   *
   * After deletion the edit path's parameter no longer upcasts, so the route
   * is gone (404) rather than merely empty. The "gone from the list"
   * assertion is scoped to the table because core's deletion message still
   * names the deleted label on the page.
   */
  public function testDeletingAModeRemovesItAndItsRoutes(): void {
    $this->drupalLogin($this->drupalCreateUser([self::PERMISSION]));

    $this->drupalGet(self::DELETE);
    $this->assertSession()->statusCodeEquals(200);
    $this->submitForm([], 'Delete');

    $this->assertSession()->addressEquals(self::COLLECTION);
    $this->assertSession()->pageTextContains('APEX Hero (16:9)');
    $this->assertSession()->elementTextNotContains(
      'css',
      'table',
      'APEX Hero (16:9)',
    );
    $this->assertSession()->elementTextContains(
      'css',
      'table',
      'APEX Card (3:2)',
    );

    $this->assertNull(
      $this->container->get('entity_type.manager')
        ->getStorage('apex_responsive_image_mode')
        ->load('apex_hero'),
      'The deleted mode is still in storage.',
    );

    $this->drupalGet(self::EDIT);
    $this->assertSession()->statusCodeEquals(404);
  }

  /**
   * Builds a three-row submission with the given second and third styles.
   *
   * @param string $id
   *   The machine name to save under.
   * @param string $second
   *   The image style for row 1.
   * @param string $third
   *   The image style for row 2.
   *
   * @return array<string, string|int>
   *   Edit values keyed by form element name.
   */
  private function threeRowValues(string $id, string $second, string $third): array {
    return [
      'label' => 'Row rules ' . $id,
      'id' => $id,
      'mappings_wrapper[mappings][0][image_style]' => 'apex_ri_card_xs',
      'mappings_wrapper[mappings][1][image_style]' => $second,
      'mappings_wrapper[mappings][2][image_style]' => $third,
      'fallback_image_style' => 'apex_ri_card_fallback',
    ];
  }

}
