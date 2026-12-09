<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_layout\Unit;

use Drupal\apex_layout\Service\Layout\LayoutFormBuilder;
use Drupal\apex_layout\Service\Layout\LayoutFormBuilderInterface;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\Group;

/**
 * The buildMegamenuLayoutSelect() method is deleted, not merely uncalled.
 *
 * `LayoutFormBuilder::buildMegamenuLayoutSelect()` had no caller and its
 * `#states` named a `nav_primary_megamenu` checkbox that exists nowhere, so it
 * was deleted along with its interface declaration and the
 * `LayoutOptionsProvider::getMegamenuLayoutOptions()` roster it read.
 *
 * This test stops a future patch re-adding the method. Both assertions are
 * negatives, so each carries a positive control: the reflection check is
 * proven to find a method that is still declared before it is trusted to miss
 * one that is not.
 *
 * @group apex_layout
 */
#[Group('apex_layout')]
final class MegamenuLayoutRosterDriftTest extends UnitTestCase {

  /**
   * The control: reflection must find a method that IS still declared.
   *
   * Without this, a broken lookup (wrong class, wrong autoloader path) and a
   * truly-deleted method would read identically as "not found".
   */
  public function testControlMethodStillExists(): void {
    self::assertTrue(
      method_exists(LayoutFormBuilder::class, 'buildMobileLayoutSelect'),
      'The control method is missing, so the reflection check below cannot '
      . 'be trusted to distinguish "deleted" from "lookup is broken".',
    );
    self::assertTrue(
      method_exists(LayoutFormBuilderInterface::class, 'buildMobileLayoutSelect'),
    );
  }

  /**
   * The buildMegamenuLayoutSelect() method no longer exists on either type.
   */
  public function testMegamenuLayoutSelectMethodDoesNotExist(): void {
    self::assertFalse(
      method_exists(LayoutFormBuilder::class, 'buildMegamenuLayoutSelect'),
      'LayoutFormBuilder::buildMegamenuLayoutSelect() was deleted under B9-A '
      . '(unused, with an unsatisfiable #states condition). If it has '
      . 'reappeared, either it has a real caller now and needs a real '
      . 'controlling element for #states, or it is a leftover that should be '
      . 'deleted again.',
    );
    self::assertFalse(
      method_exists(LayoutFormBuilderInterface::class, 'buildMegamenuLayoutSelect'),
      'LayoutFormBuilderInterface::buildMegamenuLayoutSelect() was deleted '
      . 'alongside the implementation under B9-A.',
    );
  }

}
