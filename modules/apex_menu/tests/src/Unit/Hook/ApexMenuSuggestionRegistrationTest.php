<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_menu\Unit\Hook;

use Drupal\apex_menu\Hook\ApexMenuHooks;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Pins the `base hook` key on the four menu-type suggestions.
 *
 * A rendered APEX menu block is always a suggestion:
 * ApexMenuHooks::themeSuggestionsApexMenu() appends `apex_menu__{type}` and the
 * bare `apex_menu` hook is never rendered. Core inherits a base hook's
 * preprocess list into a suggestion only when it names one
 * (Registry::completeSuggestion() checks `$cache[$hook]['base hook']`), so
 * without the key no other module's `hook_preprocess_apex_menu()` runs, which
 * would silently disable `apex_menu_icon` and `apex_menu_badge`.
 *
 * This is a Unit test against hook_theme()'s return value because the failure
 * is silent: deleting the key would not throw or change any markup.
 *
 * Once the base hook is declared, a `preprocess_apex_menu__{type}`
 * implementation would sit in the merged list beside `preprocess_apex_menu`
 * and ::preprocessApexMenu() would run twice per render, so none may return.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[CoversClass(ApexMenuHooks::class)]
#[Group('apex_menu')]
final class ApexMenuSuggestionRegistrationTest extends UnitTestCase {

  /**
   * Every menu-type suggestion declares `apex_menu` as its base hook.
   *
   * @param string $hook
   *   The theme hook name registered for a menu type.
   */
  #[DataProvider('menuTypeHooks')]
  public function testSuggestionDeclaresTheBaseHook(string $hook): void {
    $definitions = $this->themeDefinitions();

    self::assertArrayHasKey($hook, $definitions);
    self::assertSame(
      'apex_menu',
      $definitions[$hook]['base hook'] ?? NULL,
      sprintf(
        '%s must declare `base hook`, or no other module\'s '
        . 'hook_preprocess_apex_menu() runs when it is rendered.',
        $hook,
      ),
    );
  }

  /**
   * The base hook itself declares none — it is the base.
   */
  public function testTheBaseHookDeclaresNoBaseHook(): void {
    $definitions = $this->themeDefinitions();

    self::assertArrayHasKey('apex_menu', $definitions);
    self::assertArrayNotHasKey('base hook', $definitions['apex_menu']);
  }

  /**
   * Each suggestion keeps its own template.
   *
   * Registry::mergePreprocessFunctions() merges the base definition *under*
   * the suggestion's own, so the four templates survive the base hook. This
   * asserts the four entries still name them, since a suggestion that lost
   * its `template` would silently fall back to `apex-menu.html.twig`.
   *
   * @param string $hook
   *   The theme hook name registered for a menu type.
   * @param string $template
   *   The template that hook must keep.
   */
  #[DataProvider('menuTypeHooks')]
  public function testSuggestionKeepsItsOwnTemplate(
    string $hook,
    string $template,
  ): void {
    $definitions = $this->themeDefinitions();

    self::assertSame($template, $definitions[$hook]['template'] ?? NULL);
  }

  /**
   * This class implements no per-suggestion preprocess hook.
   *
   * With the base hook declared, one would be a second entry in the same
   * merged preprocess list and ::preprocessApexMenu() would run twice.
   */
  public function testNoPerSuggestionPreprocessHookIsImplemented(): void {
    $implemented = [];

    foreach ((new \ReflectionClass(ApexMenuHooks::class))->getMethods() as $method) {
      foreach ($method->getAttributes(Hook::class) as $attribute) {
        $name = (string) ($attribute->getArguments()[0] ?? '');
        if (str_starts_with($name, 'preprocess_apex_menu__')) {
          $implemented[] = $name;
        }
      }
    }

    self::assertSame(
      [],
      $implemented,
      'The base hook already inherits preprocess_apex_menu into every '
      . 'suggestion; implementing one per type runs it twice.',
    );
  }

  /**
   * The four menu-type theme hooks and their templates.
   *
   * @return array<string, array{string, string}>
   *   Test cases keyed by menu type.
   */
  public static function menuTypeHooks(): array {
    return [
      'basic' => ['apex_menu__basic', 'apex-menu--basic'],
      'standard' => ['apex_menu__standard', 'apex-menu--standard'],
      'sidebar' => ['apex_menu__sidebar', 'apex-menu--sidebar'],
      'mega' => ['apex_menu__mega', 'apex-menu--mega'],
    ];
  }

  /**
   * The theme hook definitions this module registers.
   *
   * Hook_theme() reads nothing from its injected services, so the hook class
   * is built with mocks rather than a container.
   *
   * @return array<string, array<string, mixed>>
   *   The definitions keyed by theme hook.
   */
  private function themeDefinitions(): array {
    $hooks = new ApexMenuHooks(
      $this->createMock('Drupal\apex_menu\Service\Menu\MenuTypeManagerInterface'),
      $this->createMock('Drupal\apex_menu\Service\Menu\MenuItemProcessorInterface'),
      $this->createMock('Drupal\apex_menu\Service\Menu\MenuItemPropsBuilderInterface'),
      $this->createMock('Drupal\Core\Path\CurrentPathStack'),
      $this->createMock('Drupal\Core\StringTranslation\TranslationInterface'),
    );

    return $hooks->theme();
  }

}
