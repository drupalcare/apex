<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_social\Traits;

use Behat\Mink\Element\NodeElement;

/**
 * Shared fixture helpers for the two apex_social Functional halves.
 *
 * Apex_social stores its settings in block plugin configuration
 * (`block.settings.apex_social_icons`), so the tests work through a placed
 * block rather than the theme settings form.
 *
 * - ::placeSocialBlock() configures the module; passing `social__links`
 *   merges over the 17 default rows, which ship disabled.
 * - ::socialAssets() reads back the feature libraries attached by
 *   `SocialIconsBlock::buildFeatureLibraries()`, scripts as well as styles.
 * - ::listStyleProperty() reads the custom properties the container SDC
 *   writes into the `<ul>` inline style (size, gap, color override), the
 *   only place they are observable.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
trait ApexSocialFixtureTrait {

  /**
   * The APEX region the block is placed in for every test here.
   *
   * `content_above` is chosen because apex_theme places no default block in it.
   */
  private const BLOCK_REGION = 'content_above';

  /**
   * The block entity ID used by every placement here.
   */
  private const BLOCK_ID = 'apex_social_icons_test';

  /**
   * The CSS scope every output assertion is made inside.
   *
   * Required: `apex_theme` ships a populated `apex_theme_socialicons` block
   * in `nav_footer`, which an unscoped `ul.apex-social` would match first.
   */
  private const SCOPE = '#block-apex-social-icons-test ';

  /**
   * The block entity ID of the theme's own default Social Icons block.
   */
  private const THEME_BLOCK_ID = 'apex_theme_socialicons';

  /**
   * The CSS scope of the theme's own default Social Icons block.
   */
  private const THEME_SCOPE = '#block-apex-theme-socialicons ';

  /**
   * The permissions needed to reach the block layout and block config forms.
   *
   * @var list<string>
   */
  private const BLOCK_ADMIN_PERMISSIONS = [
    'administer blocks',
    'access administration pages',
  ];

  /**
   * Places the Social Icons block with the given plugin settings.
   *
   * @param array<string, mixed> $settings
   *   Plugin setting overrides, e.g. `['social__shape' => 'pill']`.
   */
  protected function placeSocialBlock(array $settings = []): void {
    $this->drupalPlaceBlock('apex_social_icons', $settings + [
      'id' => self::BLOCK_ID,
      'theme' => 'apex_theme',
      'region' => self::BLOCK_REGION,
      'label' => 'Follow us',
      'label_display' => FALSE,
    ]);
  }

  /**
   * Builds one entry of the `social__links` sequence.
   *
   * @param string $platform
   *   The platform identifier, or 'custom'.
   * @param string $url
   *   The stored URL, path or email address.
   * @param int $weight
   *   The sort weight.
   * @param array<string, mixed> $extra
   *   Extra keys for custom platforms: label, icon, color. Also accepts
   *   `enabled` to store a disabled row.
   *
   * @return array<string, mixed>
   *   The link definition as block config stores it.
   */
  protected function socialLink(
    string $platform,
    string $url,
    int $weight = 0,
    array $extra = [],
  ): array {
    return $extra + [
      'platform' => $platform,
      'url' => $url,
      'weight' => $weight,
      'enabled' => TRUE,
    ];
  }

  /**
   * Whether this module rendered anything on the current page.
   *
   * @return bool
   *   TRUE when the container SDC emitted its list.
   */
  protected function socialListIsPresent(): bool {
    return $this->getSession()->getPage()
      ->find('css', self::SCOPE . 'ul.apex-social') !== NULL;
  }

  /**
   * Whether the theme's own default Social Icons block rendered.
   *
   * @return bool
   *   TRUE when `apex_theme_socialicons` put a list on the page.
   */
  protected function themeSocialListIsPresent(): bool {
    return $this->getSession()->getPage()
      ->find('css', self::THEME_SCOPE . 'ul.apex-social') !== NULL;
  }

  /**
   * The URLs the theme's own default Social Icons block publishes.
   *
   * @return list<string>
   *   The `href` of every link in that block, in document order.
   */
  protected function themeSocialHrefs(): array {
    $hrefs = [];
    foreach ($this->getSession()->getPage()
      ->findAll('css', self::THEME_SCOPE . 'a.apex-social__link') as $link) {
      $hrefs[] = (string) $link->getAttribute('href');
    }

    return $hrefs;
  }

  /**
   * Deletes the theme's own default Social Icons block.
   *
   * For tests that count assets or items page-wide.
   */
  protected function removeThemeSocialBlock(): void {
    $storage = $this->container->get('entity_type.manager')
      ->getStorage('block');
    $block = $storage->load(self::THEME_BLOCK_ID);
    if ($block !== NULL) {
      $block->delete();
    }
  }

  /**
   * The rendered social list on the current page.
   *
   * @return \Behat\Mink\Element\NodeElement
   *   The `<ul>` element.
   */
  protected function socialList(): NodeElement {
    $node = $this->getSession()->getPage()
      ->find('css', self::SCOPE . 'ul.apex-social');
    self::assertNotNull($node, 'The social icons list was rendered.');

    return $node;
  }

  /**
   * The list item for one platform.
   *
   * @param string $platform
   *   The platform identifier as it appears in the BEM modifier.
   *
   * @return \Behat\Mink\Element\NodeElement
   *   The `<li>` element.
   */
  protected function socialItem(string $platform): NodeElement {
    $node = $this->getSession()->getPage()
      ->find('css', self::SCOPE . 'li.apex-social__item--' . $platform);
    self::assertNotNull($node, "The {$platform} item was rendered.");

    return $node;
  }

  /**
   * The anchor inside one platform's list item.
   *
   * @param string $platform
   *   The platform identifier.
   *
   * @return \Behat\Mink\Element\NodeElement
   *   The `<a>` element.
   */
  protected function socialLinkElement(string $platform): NodeElement {
    $node = $this->socialItem($platform)->find('css', 'a.apex-social__link');
    self::assertNotNull($node, "The {$platform} link was rendered.");

    return $node;
  }

  /**
   * The platform modifiers on the rendered items, in document order.
   *
   * @return list<string>
   *   Platform identifiers, ordered as the page prints them.
   */
  protected function renderedPlatformOrder(): array {
    $order = [];
    foreach ($this->getSession()->getPage()
      ->findAll('css', self::SCOPE . 'li.apex-social__item') as $item) {
      $classes = (string) $item->getAttribute('class');
      if (preg_match('/apex-social__item--([a-z0-9-]+)/', $classes, $m) === 1) {
        $order[] = $m[1];
      }
    }

    return $order;
  }

  /**
   * Reads a custom property off an element's inline style attribute.
   *
   * @param \Behat\Mink\Element\NodeElement $element
   *   The element to read.
   * @param string $property
   *   The custom property name, e.g. '--apex-social-gap'.
   *
   * @return string
   *   The declared value, or an empty string when the property is absent.
   */
  protected function styleProperty(
    NodeElement $element,
    string $property,
  ): string {
    $style = (string) $element->getAttribute('style');
    $pattern = '/' . preg_quote($property, '/') . '\s*:\s*([^;]+)/';

    return preg_match($pattern, $style, $matches) === 1
      ? trim($matches[1])
      : '';
  }

  /**
   * Reads a custom property off the container list.
   *
   * @param string $property
   *   The custom property name.
   *
   * @return string
   *   The declared value, or an empty string when absent.
   */
  protected function listStyleProperty(string $property): string {
    return $this->styleProperty($this->socialList(), $property);
  }

  /**
   * Every asset URL on the current page that belongs to this module.
   *
   * Covers scripts as well as stylesheets. Scoped to `/apex_social/`, so it
   * cannot see the shared entrance behavior (`apex/entrance-animation`); use
   * `countApexAssets()` for it.
   *
   * @return list<string>
   *   Matching URLs, in document order.
   */
  protected function socialAssets(): array {
    $urls = [];
    $page = $this->getSession()->getPage();

    foreach ($page->findAll('css', 'link[rel="stylesheet"]') as $node) {
      $urls[] = (string) $node->getAttribute('href');
    }
    foreach ($page->findAll('css', 'script[src]') as $node) {
      $urls[] = (string) $node->getAttribute('src');
    }

    return array_values(array_filter(
      $urls,
      static fn (string $url): bool => str_contains($url, '/apex_social/'),
    ));
  }

  /**
   * The module's conditionally-attached feature assets on the current page.
   *
   * Excludes the two SDC stylesheets under `components/`, which core attaches
   * whenever either component renders.
   *
   * @return list<string>
   *   Matching URLs, in document order.
   */
  protected function socialFeatureAssets(): array {
    return array_values(array_filter(
      $this->socialAssets(),
      static fn (string $url): bool
        => !str_contains($url, '/apex_social/components/'),
    ));
  }

  /**
   * How many of the module's assets on the page match a path fragment.
   *
   * @param string $fragment
   *   A path fragment, e.g. 'apex-social-shape-pill.css'.
   *
   * @return int
   *   The number of matching asset URLs.
   */
  protected function countSocialAssets(string $fragment): int {
    $matches = array_filter(
      $this->socialAssets(),
      static fn (string $url): bool => str_contains($url, $fragment),
    );

    return count($matches);
  }

  /**
   * How many PARENT-module assets on the page match a path fragment.
   *
   * The entrance trigger is `apex/entrance-animation`, shared with apex_share
   * and served from `/apex/js/`, so the `/apex_social/` filter cannot see it.
   *
   * @param string $fragment
   *   A path fragment, e.g. 'apex-entrance-animation.js'.
   *
   * @return int
   *   The number of matching asset URLs.
   */
  protected function countApexAssets(string $fragment): int {
    $urls = [];
    $page = $this->getSession()->getPage();

    foreach ($page->findAll('css', 'script[src]') as $node) {
      $urls[] = (string) $node->getAttribute('src');
    }

    return count(array_filter(
      $urls,
      static fn (string $url): bool => str_contains($url, '/apex/js/')
        && str_contains($url, $fragment),
    ));
  }

  /**
   * Logs in a block administrator.
   */
  protected function loginAsBlockAdmin(): void {
    $this->drupalLogin($this->drupalCreateUser(self::BLOCK_ADMIN_PERMISSIONS));
  }

  /**
   * The configure form path for the placed block.
   *
   * @return string
   *   The route path.
   */
  protected function blockConfigureUrl(): string {
    return 'admin/structure/block/manage/' . self::BLOCK_ID;
  }

  /**
   * Reads the placed block's plugin settings back from storage.
   *
   * A submit happens in the child site's request, so an entity loaded earlier
   * in the test would return pre-submit values.
   *
   * @return array<string, mixed>
   *   The block plugin's stored settings.
   */
  protected function storedBlockSettings(): array {
    $storage = $this->container->get('entity_type.manager')
      ->getStorage('block');
    $storage->resetCache([self::BLOCK_ID]);
    $block = $storage->load(self::BLOCK_ID);
    self::assertNotNull($block, 'The test block still exists.');

    return $block->get('settings');
  }

  /**
   * The stored link row for one platform key.
   *
   * @param string $key
   *   The `social__links` key.
   *
   * @return array<string, mixed>
   *   The stored row.
   */
  protected function storedLink(string $key): array {
    $links = $this->storedBlockSettings()['social__links'] ?? [];
    self::assertArrayHasKey($key, $links);

    return $links[$key];
  }

  /**
   * The browser field name of a link row's URL field.
   *
   * @param string $key
   *   The `social__links` key.
   *
   * @return string
   *   The posted field name.
   */
  protected function linkUrlField(string $key): string {
    return 'settings[links_section][social__links][' . $key . '][url]';
  }

  /**
   * The browser field name of a link row's Enabled checkbox.
   *
   * @param string $key
   *   The `social__links` key.
   *
   * @return string
   *   The posted field name.
   */
  protected function linkEnabledField(string $key): string {
    return 'settings[links_section][social__links][' . $key . '][enabled]';
  }

}
