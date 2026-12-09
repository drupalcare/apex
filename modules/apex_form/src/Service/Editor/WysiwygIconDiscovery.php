<?php

declare(strict_types=1);

namespace Drupal\apex_form\Service\Editor;

use Drupal\apex\Service\Security\SvgSanitizerInterface;
use Drupal\apex\Service\ThemeDetectionServiceInterface;
use Drupal\Core\Cache\CacheBackendInterface;
use Drupal\Core\Extension\ThemeHandlerInterface;
use Psr\Log\LoggerInterface;

/**
 * Reads `wysiwyg-icons/*.svg` along a theme chain, child winning by name.
 *
 * The chain is the theme's `base_themes`, which core orders root first and
 * immediate parent last (ThemeExtensionList::doGetBaseThemes(),
 * core/lib/Drupal/Core/Extension/ThemeExtensionList.php:238-261, returning
 * `parent's base_themes + parent`), then the theme itself; reading in that
 * order and overwriting by name makes the child win, as templates do.
 *
 * Every file passes, in order: the name pattern; the ::MAX_FILE_BYTES cap,
 * checked before reading; SvgSanitizer (modules/apex), which refuses a file
 * with a script, an event handler or an external reference outright; and
 * rule 39 normalization of the root (class ::ICON_CLASS, `aria-hidden`,
 * `focusable="false"`, no width/height, no `<title>`/`<desc>`, no
 * `tabindex`). An icon's own fill and stroke colors are kept (owner,
 * 2026-10-08); only a file that declares no paint at all gets
 * `fill="currentColor"`, so plain monochrome icons take the text color. A
 * refused file is skipped and logged once per rebuild of the set.
 *
 * Cached per theme in the default bin with the `config:core.extension` tag:
 * ThemeInstaller::install() and ::uninstall() save that config
 * (core/lib/Drupal/Core/Extension/ThemeInstaller.php:159 and :226) and
 * Config::save() invalidates its tags
 * (core/lib/Drupal/Core/Config/Config.php:229-231). A cache clear
 * (`drush cr`) empties every bin (drupal_flush_all_caches(),
 * core/includes/common.inc:422-424). A file added or changed in a folder is
 * seen after a cache clear.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class WysiwygIconDiscovery implements WysiwygIconDiscoveryInterface {

  /**
   * The tags every cached set carries.
   *
   * @var list<string>
   */
  private const CACHE_TAGS = ['config:core.extension'];

  /**
   * Constructs the discovery.
   *
   * @param \Drupal\Core\Extension\ThemeHandlerInterface $themeHandler
   *   Installed themes, with their paths and base themes.
   * @param \Drupal\apex\Service\ThemeDetectionServiceInterface $themeDetection
   *   Answers which theme is active and whether a theme is APEX.
   * @param \Drupal\apex\Service\Security\SvgSanitizerInterface $svgSanitizer
   *   The suite's SVG allowlist sanitizer.
   * @param \Drupal\Core\Cache\CacheBackendInterface $cache
   *   The default cache bin.
   * @param \Psr\Log\LoggerInterface $logger
   *   The apex log channel.
   * @param string $appRoot
   *   The Drupal root; theme paths are relative to it.
   */
  public function __construct(
    private readonly ThemeHandlerInterface $themeHandler,
    private readonly ThemeDetectionServiceInterface $themeDetection,
    private readonly SvgSanitizerInterface $svgSanitizer,
    private readonly CacheBackendInterface $cache,
    private readonly LoggerInterface $logger,
    private readonly string $appRoot,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function getIcons(string $theme): array {
    $cid = self::CACHE_ID_PREFIX . $theme;
    $cached = $this->cache->get($cid);
    if ($cached !== FALSE && is_array($cached->data)) {
      return $cached->data;
    }

    $icons = $this->discover($theme);
    $this->cache->set($cid, $icons, CacheBackendInterface::CACHE_PERMANENT, self::CACHE_TAGS);
    return $icons;
  }

  /**
   * {@inheritdoc}
   */
  public function render(string $theme, string $name): ?string {
    if (preg_match(self::NAME_PATTERN, $name) !== 1) {
      return NULL;
    }
    $svg = $this->getIcons($theme)[$name]['svg'] ?? NULL;
    if ($svg === NULL || !in_array($name, self::FLIP_IN_RTL, TRUE)) {
      return $svg;
    }
    // Normalization leaves exactly `class="<ICON_CLASS>"` on the svg
    // element, so this touches that attribute only.
    $class = 'class="' . self::ICON_CLASS . '"';
    return preg_replace('/^(<svg\b[^>]*\b)' . preg_quote($class, '/') . '/', '$1class="' . self::ICON_CLASS . ' ' . self::FLIP_CLASS . '"', $svg, 1) ?? $svg;
  }

  /**
   * {@inheritdoc}
   */
  public function getEditorTheme(): string {
    $active = $this->themeDetection->getActiveThemeName();
    // By name, not isApexTheme(): that answer is memoized for the first
    // active theme of the request.
    if ($this->themeDetection->isApexBasedTheme($active)) {
      return $active;
    }
    return (string) $this->themeHandler->getDefault();
  }

  /**
   * {@inheritdoc}
   */
  public function getCacheTags(): array {
    return self::CACHE_TAGS;
  }

  /**
   * Reads every folder in the chain.
   *
   * @param string $theme
   *   The theme machine name.
   *
   * @return array<string, array{label: string, svg: string}>
   *   The icons, keyed by name, in name order.
   */
  private function discover(string $theme): array {
    $themes = $this->themeHandler->listInfo();
    if (!isset($themes[$theme])) {
      return [];
    }

    $chain = array_keys($themes[$theme]->base_themes ?? []);
    $chain[] = $theme;
    $icons = [];
    foreach ($chain as $name) {
      // A missing base theme is listed with a NULL label; skip it.
      if (!isset($themes[$name])) {
        continue;
      }
      $directory = $this->appRoot . '/' . $themes[$name]->getPath() . '/' . self::DIRECTORY;
      foreach ($this->read($directory, $name) as $icon => $svg) {
        $icons[$icon] = ['label' => $this->label($icon), 'svg' => $svg];
      }
    }
    ksort($icons, SORT_STRING);
    return $icons;
  }

  /**
   * Reads one folder.
   *
   * @param string $directory
   *   The absolute folder path.
   * @param string $theme
   *   The theme that owns it, for the log.
   *
   * @return array<string, string>
   *   Normalized SVG markup keyed by icon name.
   */
  private function read(string $directory, string $theme): array {
    if (!is_dir($directory)) {
      return [];
    }
    $found = [];
    foreach (scandir($directory) ?: [] as $file) {
      if (!str_ends_with($file, '.svg') || !is_file($directory . '/' . $file)) {
        continue;
      }
      $name = substr($file, 0, -4);
      $path = $directory . '/' . $file;
      $svg = NULL;
      if (preg_match(self::NAME_PATTERN, $name) !== 1) {
        $reason = 'the name must match ' . trim(self::NAME_PATTERN, '/');
      }
      elseif ((int) filesize($path) > self::MAX_FILE_BYTES) {
        $reason = 'it is larger than ' . intdiv(self::MAX_FILE_BYTES, 1024) . ' KB';
      }
      else {
        $svg = $this->clean((string) file_get_contents($path));
        $reason = 'it is not a safe SVG';
      }
      if ($svg === NULL) {
        $this->logger->warning('APEX editor icon %file in the %theme theme was skipped: @reason.', [
          '%file' => self::DIRECTORY . '/' . $file,
          '%theme' => $theme,
          '@reason' => $reason,
        ]);
        continue;
      }
      $found[$name] = $svg;
    }
    return $found;
  }

  /**
   * Sanitizes, then normalizes the root per rule 39.
   *
   * @param string $markup
   *   The file contents.
   *
   * @return string|null
   *   The icon markup, or NULL when the file is refused.
   */
  private function clean(string $markup): ?string {
    $sanitized = $this->svgSanitizer->sanitize($markup);
    if ($sanitized === '') {
      return NULL;
    }

    $previous = libxml_use_internal_errors(TRUE);
    try {
      $doc = new \DOMDocument();
      $loaded = $doc->loadXML($sanitized, LIBXML_NONET);
    }
    finally {
      libxml_clear_errors();
      libxml_use_internal_errors($previous);
    }
    $root = $doc->documentElement;
    if (!$loaded || !$root instanceof \DOMElement || $root->localName !== 'svg') {
      return NULL;
    }

    // Decorative: nothing to announce, nothing to focus.
    foreach (['title', 'desc'] as $tag) {
      foreach (iterator_to_array($doc->getElementsByTagName($tag)) as $node) {
        $node->parentNode?->removeChild($node);
      }
    }
    $xpath = new \DOMXPath($doc);
    foreach (iterator_to_array($xpath->query('//@tabindex') ?: []) as $attribute) {
      if ($attribute instanceof \DOMAttr && $attribute->ownerElement !== NULL) {
        $attribute->ownerElement->removeAttributeNode($attribute);
      }
    }
    foreach (['width', 'height', 'role', 'aria-label', 'aria-labelledby', 'aria-describedby'] as $attribute) {
      $root->removeAttribute($attribute);
    }

    // A file with paint of its own keeps it; one without takes the text
    // color. <style> elements never get here: the sanitizer drops them.
    $paint = $xpath->query('//@fill | //@stroke');
    $declaresPaint = ($paint !== FALSE && $paint->length > 0);
    if (!$declaresPaint) {
      foreach ($xpath->query('//@style') ?: [] as $style) {
        if (preg_match('/(^|;)\s*(fill|stroke)\s*:/i', (string) $style->nodeValue) === 1) {
          $declaresPaint = TRUE;
          break;
        }
      }
    }

    $root->setAttribute('class', self::ICON_CLASS);
    $root->setAttribute('aria-hidden', 'true');
    $root->setAttribute('focusable', 'false');
    if (!$declaresPaint) {
      $root->setAttribute('fill', 'currentColor');
    }

    $svg = $doc->saveXML($root);
    return $svg === FALSE ? NULL : $svg;
  }

  /**
   * The picker label for a name: "shopping_cart" becomes "Shopping cart".
   *
   * @param string $name
   *   The icon name.
   *
   * @return string
   *   The label, plain text.
   */
  private function label(string $name): string {
    return ucfirst(str_replace(['_', '-'], ' ', $name));
  }

}
