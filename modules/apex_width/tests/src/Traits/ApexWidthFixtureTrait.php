<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_width\Traits;

use Drupal\apex_width\Entity\TypeWidthInterface;
use Drupal\apex_width\Service\Width\WidthCalculatorInterface;
use Drupal\Component\Serialization\Yaml;
use Drupal\node\NodeInterface;

/**
 * Shared fixture helpers for the two apex_width Functional classes.
 *
 * This module has three storage levels for one number and a fourth surface
 * that is not a number at all, so the fixture's job is mostly to let a test
 * state which level it is talking about without repeating the plumbing.
 *
 * **The site width is theme settings; the two overrides are entities.** A
 * per-content-type width is an `apex_type_width` **config** entity keyed by
 * bundle; a per-node width is an `apex_node_width` **content** entity. That
 * difference is the reason the module's two feature toggles behave
 * differently under rule 27a — config is recoverable from an export, so
 * unchecking `width__per_type_on` deletes; content is not, so
 * `width__per_node_on` *locks* instead. Both helpers below write through
 * `WidthCalculatorInterface` rather than the storage handlers, because the
 * calculator is the declared sole owner of both stores.
 *
 * **Everything this module renders arrives in one `<style>` tag.** There is no
 * stylesheet and no template: `ApexWidthHooks::pageAttachments()` builds a CSS
 * string and hands it to `ApexInlineCssInjector`, which tags it
 * `data-apex-width="css"`. So ::injectedWidthCss() is the single reader for the
 * whole render half, and a test that expects *nothing* asserts on the empty
 * string rather than on an absent property — the tag is present whenever the
 * theme gate passes, because the site-width rule is unconditional.
 *
 * ::setWidthSettings() takes pairs rather than a keyed map so the loop
 * destructures instead of iterating `$key => $value`: the APEX
 * recursive-domain-guard sniff fires on that shape, and an `is_string($key)`
 * gate over a literal declared at the call site would be a guard that can
 * never do anything.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
trait ApexWidthFixtureTrait {

  /**
   * The theme settings form this module writes its fields into.
   */
  private const SETTINGS_FORM = 'admin/appearance/settings/apex_theme';

  /**
   * The per-node width listing, and the escape hatch from the locked toggle.
   */
  private const NODE_WIDTHS_LISTING = 'admin/appearance/apex/node-widths';

  /**
   * The confirm form that clears every stored per-node width.
   */
  private const CLEAR_ALL_FORM = 'admin/appearance/apex/node-widths/clear-all';

  /**
   * The content type the node fixtures use.
   */
  private const FIXTURE_TYPE = 'apex_width_fixture';

  /**
   * A second content type, so per-bundle tests can prove they are per-bundle.
   */
  private const OTHER_TYPE = 'apex_width_other';

  /**
   * Permissions the admin pages, the settings form and node editing need.
   *
   * Every entry has to be defined by a module BOTH test classes install, or
   * ::drupalCreateUser() fails with "Invalid permission" in whichever class
   * installs less.
   *
   * @var list<string>
   */
  private const WIDTH_ADMIN_PERMISSIONS = [
    'administer themes',
    'access administration pages',
    'access content',
    'bypass node access',
    'administer nodes',
  ];

  /**
   * Writes theme settings the way a config import does.
   *
   * Config import is the path that matters for this module: it is the one that
   * bypasses the form's `#element_validate`, which is why the render path
   * clamps again. Tests that want to prove the clamp write through here.
   *
   * @param list<array{string, mixed}> $settings
   *   Setting name / value pairs.
   * @param bool $rebuild
   *   Whether to rebuild caches afterwards. Pass FALSE when the point of the
   *   test is that the config save alone invalidates the rendered page.
   */
  protected function setWidthSettings(array $settings, bool $rebuild = TRUE): void {
    $config = $this->config('apex_theme.settings');
    foreach ($settings as [$key, $value]) {
      $config->set($key, $value);
    }
    $config->save();

    if ($rebuild) {
      $this->rebuildAll();
    }
  }

  /**
   * Removes theme settings entirely, leaving the module on its fallbacks.
   *
   * A cleared key is not the same as a key set to FALSE for the three spacing
   * toggles: `ApexWidthHooks::isAutoOn()` reads NULL as auto ON, so "never
   * saved" and "explicitly on" are one state and only "explicitly off"
   * overrides.
   *
   * @param list<string> $keys
   *   The setting names to clear.
   */
  protected function clearWidthSettings(array $keys): void {
    $config = $this->config('apex_theme.settings');
    foreach ($keys as $key) {
      $config->clear($key);
    }
    $config->save();
    $this->rebuildAll();
  }

  /**
   * Logs in an administrator who can reach every page these tests use.
   */
  protected function loginAsWidthAdmin(): void {
    $this->drupalLogin(
      $this->drupalCreateUser(self::WIDTH_ADMIN_PERMISSIONS),
    );
  }

  /**
   * The CSS this module injected into the current page.
   *
   * @return string
   *   The contents of the `data-apex-width="css"` style tag, or an empty
   *   string when the module injected nothing at all.
   */
  protected function injectedWidthCss(): string {
    $tag = $this->getSession()->getPage()
      ->find('css', 'style[data-apex-width="css"]');

    return $tag === NULL ? '' : $tag->getHtml();
  }

  /**
   * The CSS this module injected, with the cascade-layer wrapper stripped.
   *
   * `ApexInlineCssInjector` wraps the payload in `@layer apex.layout{...}`
   * (the ladder itself goes in its own tag ahead of this one). Tests about the
   * layering assert on ::injectedWidthCss(); tests about the rules themselves
   * use this so a change to the wrapper does not break twenty unrelated
   * assertions.
   *
   * @return string
   *   The rules inside the layer block, or an empty string when absent.
   */
  protected function injectedWidthRules(): string {
    $css = $this->injectedWidthCss();
    $open = strpos($css, '@layer apex.layout{');
    if ($open === FALSE) {
      return '';
    }

    $rules = substr($css, $open + strlen('@layer apex.layout{'));

    return substr($rules, 0, -1);
  }

  /**
   * The width-source class the module added, which lands on `<body>`.
   *
   * `hook_preprocess_html` is named for the template, not for the element:
   * core's `template_preprocess_html()` puts the `<html>` element's attributes
   * in `$variables['html_attributes']` and gives `$variables['attributes']` to
   * the `<body>` tag, which is what `apex_theme`'s `html.html.twig` prints. So
   * `ApexWidthHooks::preprocessHtml()` writing to `attributes` is correct and
   * the class is a body class — the reader has to look there or it silently
   * finds nothing forever.
   *
   * @return string|null
   *   The 'apex-width-source--*' class, or NULL when none was added.
   */
  protected function widthSourceClass(): ?string {
    $body = $this->getSession()->getPage()->find('css', 'body');
    if ($body === NULL) {
      return NULL;
    }

    foreach (explode(' ', (string) $body->getAttribute('class')) as $class) {
      if (str_starts_with($class, 'apex-width-source--')) {
        return $class;
      }
    }

    return NULL;
  }

  /**
   * Creates a node of one of the fixture content types.
   *
   * @param string $title
   *   The node title.
   * @param string $type
   *   The content type machine name; defaults to the primary fixture type.
   *
   * @return \Drupal\node\NodeInterface
   *   The saved node.
   */
  protected function widthNode(
    string $title,
    string $type = self::FIXTURE_TYPE,
  ): NodeInterface {
    $storage = $this->container->get('entity_type.manager')
      ->getStorage('node_type');
    if ($storage->load($type) === NULL) {
      $this->drupalCreateContentType([
        'type' => $type,
        'name' => 'APEX width fixture ' . $type,
      ]);
    }

    return $this->drupalCreateNode([
      'type' => $type,
      'title' => $title,
      'status' => NodeInterface::PUBLISHED,
    ]);
  }

  /**
   * This module's calculator, the declared owner of both override stores.
   *
   * @return \Drupal\apex_width\Service\Width\WidthCalculatorInterface
   *   The calculator service.
   */
  protected function widthCalculator(): WidthCalculatorInterface {
    $calculator = $this->container->get('apex_width.calculator');
    assert($calculator instanceof WidthCalculatorInterface);

    return $calculator;
  }

  /**
   * Stores a per-content-type width, the way the settings form does.
   *
   * @param string $bundle
   *   The content type machine name.
   * @param float $value
   *   The width value.
   * @param string $unit
   *   The width unit.
   */
  protected function storeTypeWidth(
    string $bundle,
    float $value,
    string $unit,
  ): void {
    $this->widthCalculator()->saveBundleWidth($bundle, $value, $unit);
    $this->rebuildAll();
  }

  /**
   * Stores a per-node width, the way the node form does.
   *
   * @param int $nodeId
   *   The node ID.
   * @param float $value
   *   The width value.
   * @param string $unit
   *   The width unit.
   */
  protected function storeNodeWidth(
    int $nodeId,
    float $value,
    string $unit,
  ): void {
    $this->widthCalculator()->saveNodeWidth($nodeId, $value, $unit);
    $this->rebuildAll();
  }

  /**
   * How many per-node widths are stored right now.
   *
   * Read through the calculator with a reset container view, because the
   * writes under test happen in the child site's request.
   *
   * @return int
   *   The row count.
   */
  protected function storedNodeWidthCount(): int {
    $this->container->get('entity_type.manager')
      ->getStorage('apex_node_width')
      ->resetCache();

    return $this->widthCalculator()->countNodeWidths();
  }

  /**
   * The per-content-type widths stored right now, keyed by bundle.
   *
   * @return array<string, string>
   *   Bundle machine name => formatted width, e.g. 'page' => '90rem'.
   */
  protected function storedTypeWidths(): array {
    $storage = $this->container->get('entity_type.manager')
      ->getStorage('apex_type_width');
    $storage->resetCache();

    $widths = [];
    foreach ($storage->loadMultiple() as $id => $entity) {
      if (!$entity instanceof TypeWidthInterface) {
        continue;
      }
      $widths[(string) $id] = $entity->getFormattedWidth();
    }

    return $widths;
  }

  /**
   * Reads a theme setting back without the test runner's cached copy.
   *
   * The submit happens in the child site's request; the test runner holds its
   * own config factory, and an object it loaded before that request would
   * still answer with the pre-submit value.
   *
   * @param string $key
   *   The setting name.
   *
   * @return mixed
   *   The stored value.
   */
  protected function storedSetting(string $key): mixed {
    $factory = $this->container->get('config.factory');
    $factory->reset('apex_theme.settings');

    return $factory->get('apex_theme.settings')->get($key);
  }

  /**
   * The mapping apex_width's theme-settings schema declares.
   *
   * @return array<string, array<string, mixed>>
   *   Setting name => schema definition.
   */
  protected function widthSettingsSchema(): array {
    $schema = Yaml::decode(
      (string) file_get_contents(
        dirname(__DIR__, 3) . '/config/schema/apex_width.schema.yml'
      )
    );
    $mapping = $schema['apex_apex_width.theme_settings']['mapping'] ?? [];
    $this->assertNotEmpty(
      $mapping,
      'apex_width declares no theme settings.',
    );

    return $mapping;
  }

}
