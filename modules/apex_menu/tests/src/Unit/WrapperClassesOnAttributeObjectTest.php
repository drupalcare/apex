<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_menu\Unit;

use Drupal\apex_menu\Hook\ApexMenuHooks;
use Drupal\apex_menu\Service\Menu\MenuItemProcessorInterface;
use Drupal\apex_menu\Service\Menu\MenuItemPropsBuilderInterface;
use Drupal\apex_menu\Service\Menu\MenuTypeManagerInterface;
use Drupal\Core\Path\CurrentPathStack;
use Drupal\Core\StringTranslation\TranslationInterface;
use Drupal\Core\Template\Attribute;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * The block wrapper's classes go on `attributes`, not a string.
 *
 * `ApexMenuHooks::preprocessBlockApexMenuBlock()` adds its classes directly to
 * the `attributes` Attribute object (provided by `template_preprocess_block()`)
 * rather than keeping a parallel string channel for Twig to merge later.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_menu')]
final class WrapperClassesOnAttributeObjectTest extends TestCase {

  /**
   * Builds the hook with every dependency as a bare mock.
   *
   * @return \Drupal\apex_menu\Hook\ApexMenuHooks
   *   The hook, ready to call preprocessBlockApexMenuBlock() on.
   */
  private function hooks(): ApexMenuHooks {
    return new ApexMenuHooks(
      $this->createMock(MenuTypeManagerInterface::class),
      $this->createMock(MenuItemProcessorInterface::class),
      $this->createMock(MenuItemPropsBuilderInterface::class),
      $this->createMock(CurrentPathStack::class),
      $this->createMock(TranslationInterface::class),
    );
  }

  /**
   * Builds a plausible #content array for the block wrapper hook.
   *
   * @return array<string, mixed>
   *   The block render-array keys the hook reads.
   */
  private function content(): array {
    return [
      '#menu_type' => 'standard',
      '#menu_name' => 'main',
      '#interaction_mode' => 'click',
      '#breakpoint' => '992',
      '#alignment' => 'center',
      '#expand_direction' => 'right',
      '#hide_arrows' => FALSE,
    ];
  }

  /**
   * The configuration-driven classes land on attributes, and nowhere else.
   */
  public function testWrapperClassesLandOnTheAttributesObject(): void {
    $variables = ['content' => $this->content()];
    $this->hooks()->preprocessBlockApexMenuBlock($variables);

    $this->assertInstanceOf(Attribute::class, $variables['attributes']);
    $classes = (string) $variables['attributes'];
    $this->assertStringContainsString('apex-menu--type-standard', $classes);
    $this->assertStringContainsString('apex-menu--mode-click', $classes);
    $this->assertStringContainsString('apex-menu--align-center', $classes);
    $this->assertStringContainsString('apex-menu--expand-right', $classes);

    $this->assertArrayNotHasKey('apex_wrapper_classes', $variables);
  }

  /**
   * A plain array already in `attributes` (id, from BlockHooks) is kept.
   */
  public function testMergesOntoTheArrayBlockHooksAlreadySet(): void {
    $variables = [
      'content' => $this->content(),
      'attributes' => ['id' => 'block-main-menu'],
    ];
    $this->hooks()->preprocessBlockApexMenuBlock($variables);

    $this->assertInstanceOf(Attribute::class, $variables['attributes']);
    $this->assertSame('block-main-menu', $variables['attributes']['id']->value());
    $this->assertStringContainsString('apex-menu--type-standard', (string) $variables['attributes']);
  }

  /**
   * The template partial itself no longer references the retired variable.
   */
  public function testTemplateNoLongerReferencesTheRetiredVariable(): void {
    $path = dirname(__DIR__, 3)
      . '/templates/block--apex-menu-block.html.twig';
    $this->assertFileExists($path);
    $twig = (string) file_get_contents($path);

    $this->assertStringNotContainsString('apex_wrapper_classes', $twig);
    $this->assertStringContainsString(
      "attributes.addClass('block', 'block-apex-menu')",
      $twig,
    );
  }

}
