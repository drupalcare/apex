<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_menu_icon\Unit;

use Drupal\Core\Config\ImmutableConfig;
use Drupal\apex\Service\Css\ApexInlineCssInjectorInterface;
use Drupal\apex_menu_icon\Hook\ApexMenuIconHooks;
use Drupal\apex_menu_icon\MenuIconManagerInterface;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\StringTranslation\TranslationInterface;
use Drupal\Tests\UnitTestCase;
use Drupal\apex\Service\Form\Color\ColorFieldBuilderInterface;
use PHPUnit\Framework\Attributes\Group;

/**
 * The page attachments carry the settings cache tag in the default state.
 *
 * With default settings nothing is written, but the page still depends on
 * the config: without the tag a cached page never learns the owner changed
 * it. The tag must be added BEFORE the empty-declarations return.
 *
 * @group apex_menu_icon
 * @group apex
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_menu_icon')]
#[Group('apex')]
final class PageAttachmentsCacheTagTest extends UnitTestCase {

  /**
   * The default state emits no CSS yet still carries the config tag.
   */
  public function testDefaultStateStillCarriesConfigTag(): void {
    $config = $this->createMock(ImmutableConfig::class);
    $config->method('get')->willReturn(NULL);
    $factory = $this->createMock(ConfigFactoryInterface::class);
    $factory->method('get')->willReturn($config);
    $manager = $this->createMock(MenuIconManagerInterface::class);
    $manager->method('getCacheTags')->willReturn(['config:apex_menu_icon.settings']);
    $injector = $this->createMock(ApexInlineCssInjectorInterface::class);
    $injector->expects($this->never())->method('inject');

    $hooks = new ApexMenuIconHooks(
      $manager,
      $this->createMock(TranslationInterface::class),
      $this->createMock(EntityTypeManagerInterface::class),
      $factory,
      $injector,
      $this->createMock(ColorFieldBuilderInterface::class),
    );

    $attachments = [];
    $hooks->pageAttachments($attachments);

    self::assertContains('config:apex_menu_icon.settings', $attachments['#cache']['tags'] ?? []);
  }

}
