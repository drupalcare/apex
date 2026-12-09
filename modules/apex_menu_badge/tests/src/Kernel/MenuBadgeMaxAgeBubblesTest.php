<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_menu_badge\Kernel;

use Drupal\apex_menu\Hook\ApexMenuHooks;
use Drupal\apex_menu\Service\Menu\MenuBadgeProviderInterface;
use Drupal\apex_menu\Service\Menu\MenuItemProcessor;
use Drupal\apex_menu_badge\Hook\ApexMenuBadgeHooks;
use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Cache\Cache;
use Drupal\Core\Cache\RefinableCacheableDependencyInterface;
use Drupal\Core\Menu\MenuTreeParameters;
use Drupal\Core\Url;
use Drupal\KernelTests\KernelTestBase;
use Drupal\menu_link_content\Entity\MenuLinkContent;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * A time-dependent badge reaches the menu's own cacheability, end to end.
 *
 * Real menu tree, real menu_link_content entities, the real hook classes and
 * the real MenuBadgeManager; only the clock is fixed. It stops at the
 * `#cache` the preprocess hooks write, which is what ThemeManager bubbles into
 * the block's render-cache entry (core ThemeManager.php:351-367), so no theme
 * or template is involved. The unit tests pin the arithmetic; this one pins
 * that the value survives the processor, the hook and the collector.
 */
#[Group('apex_menu_badge')]
#[RunTestsInSeparateProcesses]
final class MenuBadgeMaxAgeBubblesTest extends KernelTestBase {

  /**
   * The request time: 2026-07-26 12:00:00 UTC.
   */
  private const NOW = 1785067200;

  /**
   * {@inheritdoc}
   *
   * @var list<string>
   */
  protected static $modules = [
    'system',
    'user',
    'link',
    'block',
    'menu_link_content',
    'apex',
    'apex_theme_settings',
    'apex_menu',
    'apex_menu_badge',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('user');
    $this->installEntitySchema('menu_link_content');
    $this->installConfig(['system', 'apex_menu_badge']);
    $this->config('system.date')->set('timezone.default', 'UTC')->save();
    $this->config('apex_menu_badge.settings')
      ->set('enabled_menus', ['main', 'footer'])
      ->save();
    $this->container->set('datetime.time', new class (self::NOW) implements TimeInterface {

      public function __construct(private readonly int $now) {}

      /**
       * {@inheritdoc}
       */
      public function getRequestTime(): int {
        return $this->now;
      }

      /**
       * {@inheritdoc}
       */
      public function getRequestMicroTime(): float {
        return (float) $this->now;
      }

      /**
       * {@inheritdoc}
       */
      public function getCurrentTime(): int {
        return $this->now;
      }

      /**
       * {@inheritdoc}
       */
      public function getCurrentMicroTime(): float {
        return (float) $this->now;
      }

    });
    // Expires 30 minutes after NOW.
    $this->createLink('main', 'Expiring', [
      'type' => 'sale',
      'expires_date' => '2026-07-26',
      'expires_time' => '12:30:00',
    ]);
    // Never expires.
    $this->createLink('footer', 'Forever', ['type' => 'sale']);
  }

  /**
   * The APEX menu carries the expiry max-age, tags included.
   */
  public function testApexMenuCarriesTheExpiryMaxAge(): void {
    $variables = $this->variables('main');
    $this->container->get(ApexMenuHooks::class)->preprocessApexMenu($variables);

    self::assertSame(1800, $variables['#cache']['max-age']);
    self::assertContains('config:system.date', $variables['#cache']['tags']);
    self::assertContains('config:apex_menu_badge.settings', $variables['#cache']['tags']);
    self::assertTrue($variables['has_badges']);
  }

  /**
   * A menu with no expiring badge keeps its permanent cache entry.
   *
   * Two menus, one collector each: the short max-age of `main` must not leak
   * into `footer`, whichever is rendered first.
   */
  public function testMenusKeepSeparateMaxAges(): void {
    $hooks = $this->container->get(ApexMenuHooks::class);

    $main = $this->variables('main');
    $hooks->preprocessApexMenu($main);
    $footer = $this->variables('footer');
    $hooks->preprocessApexMenu($footer);

    self::assertSame(1800, $main['#cache']['max-age']);
    self::assertSame(Cache::PERMANENT, $footer['#cache']['max-age'] ?? Cache::PERMANENT);
    self::assertTrue($footer['has_badges']);
  }

  /**
   * The core `menu.html.twig` path gets the same value.
   */
  public function testCoreMenuPathCarriesTheExpiryMaxAge(): void {
    $variables = $this->variables('main');
    $this->container->get(ApexMenuBadgeHooks::class)->preprocessMenu($variables);

    self::assertSame(1800, $variables['#cache']['max-age']);
    self::assertContains('config:system.date', $variables['#cache']['tags']);
    self::assertContains('config:apex_menu_badge.settings', $variables['#cache']['tags']);
  }

  /**
   * The block hook's feature scan hands its collector to the badge owner.
   *
   * The preprocessBlockApexMenuBlock() hook prints `apex-menu--has-badges`, a function
   * of the same time-dependent answer, so the block's own `#cache` must carry
   * the bound (MINOR-1, plan criterion 4 path).
   */
  public function testBlockHookCarriesTheExpiryMaxAge(): void {
    $variables = $this->blockVariables('main');
    $this->container->get(ApexMenuHooks::class)->preprocessBlockApexMenuBlock($variables);

    self::assertSame(1800, $variables['#cache']['max-age']);
    self::assertContains('config:system.date', $variables['#cache']['tags']);
    self::assertContains('apex-menu--has-badges', $variables['attributes']->getClass()->value());
  }

  /**
   * A collector max-age added by the badge owner reaches the block hook.
   *
   * Uses a provider double so the value is independent of the real manager.
   */
  public function testBlockHookKeepsCollectorMaxAgeFromProvider(): void {
    $hooks = $this->hooksWith($this->providerDouble(Cache::PERMANENT, 45));
    $variables = $this->blockVariables('footer');
    $hooks->preprocessBlockApexMenuBlock($variables);

    self::assertSame(45, $variables['#cache']['max-age']);
  }

  /**
   * Criterion 7: a provider's own getCacheMaxAge() is no longer dropped.
   */
  public function testProviderMaxAgeIsNotDropped(): void {
    $hooks = $this->hooksWith($this->providerDouble(60, Cache::PERMANENT));
    $variables = $this->variables('footer');
    $hooks->preprocessApexMenu($variables);

    self::assertSame(60, $variables['#cache']['max-age']);
  }

  /**
   * Builds the hook class around a badge provider double.
   */
  private function hooksWith(MenuBadgeProviderInterface $provider): ApexMenuHooks {
    return new ApexMenuHooks(
      $this->container->get('apex_menu.type_manager'),
      new MenuItemProcessor($this->container->get('entity_type.manager'), $provider),
      $this->container->get('apex_menu.item_props_builder'),
      $this->container->get('path.current'),
      $this->container->get('string_translation'),
      $provider,
    );
  }

  /**
   * A provider whose own max-age and collector max-age are chosen by the test.
   */
  private function providerDouble(int $ownMaxAge, int $collectorMaxAge): MenuBadgeProviderInterface {
    return new class ($ownMaxAge, $collectorMaxAge) implements MenuBadgeProviderInterface {

      public function __construct(private readonly int $own, private readonly int $collector) {}

      /**
       * {@inheritdoc}
       */
      public function buildBadge(array $linkOptions, string $menuName, ?Url $url, RefinableCacheableDependencyInterface $cacheability): ?array {
        $cacheability->mergeCacheMaxAge($this->collector);
        return NULL;
      }

      /**
       * {@inheritdoc}
       */
      public function getCacheTags(): array {
        return [];
      }

      /**
       * {@inheritdoc}
       */
      public function getCacheContexts(): array {
        return [];
      }

      /**
       * {@inheritdoc}
       */
      public function getCacheMaxAge(): int {
        return $this->own;
      }

    };
  }

  /**
   * Builds block template variables wrapping a menu's item tree.
   *
   * @return array<string, mixed>
   *   The preprocess_block variables.
   */
  private function blockVariables(string $menu): array {
    $inner = $this->variables($menu);
    return [
      'content' => [
        '#items' => $inner['items'],
        '#menu_name' => $menu,
        '#menu_type' => 'standard',
      ],
      'attributes' => [],
    ];
  }

  /**
   * Creates a menu link carrying a stored badge payload.
   *
   * @param string $menu
   *   The menu machine name.
   * @param string $title
   *   The link title.
   * @param array<string, string> $badge
   *   The `apex_badge` payload.
   */
  private function createLink(string $menu, string $title, array $badge): void {
    MenuLinkContent::create([
      'title' => $title,
      'menu_name' => $menu,
      'link' => [
        'uri' => 'route:<nolink>',
        'options' => ['apex_badge' => $badge],
      ],
    ])->save();
  }

  /**
   * Builds the template variables for a menu, as the menu tree builder does.
   *
   * @param string $menu
   *   The menu machine name.
   *
   * @return array<string, mixed>
   *   The preprocess variables.
   */
  private function variables(string $menu): array {
    $linkTree = $this->container->get('menu.link_tree');
    $tree = $linkTree->transform(
      $linkTree->load($menu, new MenuTreeParameters()),
      [['callable' => 'menu.default_tree_manipulators:generateIndexAndSort']],
    );
    $build = $linkTree->build($tree);
    self::assertNotEmpty($build['#items'], 'The tree has the link; otherwise nothing is measured.');

    return [
      'items' => $build['#items'],
      'menu_name' => $menu,
      'menu_type' => 'standard',
    ];
  }

}
