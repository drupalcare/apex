<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_theme_settings\Unit\Service\Settings;

use Drupal\apex_theme_settings\Service\Settings\AccordionTitleBuilderInterface;
use Drupal\apex_theme_settings\Service\Settings\ModuleInfoMessageBuilderInterface;
use Drupal\apex_theme_settings\Service\Settings\RegionFormStructureBuilder;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * The apex_display "enable this module" notice appears only where it serves.
 *
 * DEFECTS.md B6-C, apex_display #1. apex_display only adds a visibility
 * select to 'highlight' and 'hero' at single-region granularity
 * (RegionFormStructureBuilder::DISPLAY_SINGLE_REGIONS, mirroring
 * \Drupal\apex_display\EventSubscriber\ThemeSettingsSubscriber::
 * SINGLE_REGIONS_SERVED), so the "enable apex_display" notice must not
 * appear on a region it does not serve, such as 'messages'.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[CoversClass(RegionFormStructureBuilder::class)]
#[Group('apex_theme_settings')]
final class RegionFormStructureBuilderTest extends UnitTestCase {

  /**
   * A served region ('highlight') gets the apex_display notice.
   */
  public function testServedRegionGetsTheApexDisplayNotice(): void {
    $calls = [];
    $builder = $this->builder($calls);

    $form = ['apex_settings' => []];
    $builder->buildSingleRegion($form, 'highlight', [
      'label' => 'Highlight',
      'has_blocks' => TRUE,
      'status' => 'active',
    ]);

    $this->assertContains(
      'apex_display:visibility_info',
      $calls,
      'apex_display serves the highlight region; the notice must appear '
      . 'when the module is disabled.',
    );
  }

  /**
   * An unserved region ('messages') does NOT get the apex_display notice.
   *
   * This is the red-proof case: reverting the DISPLAY_SINGLE_REGIONS gate
   * makes this assertion fail, because 'apex_display:visibility_info' would
   * be called unconditionally for every single region.
   */
  public function testUnservedRegionDoesNotGetTheApexDisplayNotice(): void {
    $calls = [];
    $builder = $this->builder($calls);

    $form = ['apex_settings' => []];
    $builder->buildSingleRegion($form, 'messages', [
      'label' => 'Messages',
      'has_blocks' => TRUE,
      'status' => 'active',
    ]);

    $this->assertNotContains(
      'apex_display:visibility_info',
      $calls,
      'apex_display does not serve the messages region; the "enable '
      . 'apex_display" notice must not appear there.',
    );
  }

  /**
   * Builds a RegionFormStructureBuilder recording every addTo() call.
   *
   * @param array<int, string> $calls
   *   Filled with "module:messageKey" strings as addTo() is invoked.
   *
   * @return \Drupal\apex_theme_settings\Service\Settings\RegionFormStructureBuilder
   *   The service under test.
   */
  private function builder(array &$calls): RegionFormStructureBuilder {
    $moduleInfoMessage = $this->createMock(ModuleInfoMessageBuilderInterface::class);
    $moduleInfoMessage->method('addTo')->willReturnCallback(
      function (array &$element, string $moduleName, string $messageKey) use (&$calls): void {
        $calls[] = $moduleName . ':' . $messageKey;
      },
    );

    $accordionTitle = $this->createMock(AccordionTitleBuilderInterface::class);
    $accordionTitle->method('build')->willReturn('Title');

    $builder = new RegionFormStructureBuilder($moduleInfoMessage, $accordionTitle);
    $builder->setStringTranslation($this->getStringTranslationStub());

    return $builder;
  }

}
