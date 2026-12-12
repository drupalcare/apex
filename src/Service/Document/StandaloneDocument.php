<?php

declare(strict_types=1);

namespace Drupal\apex\Service\Document;

use Drupal\apex\Service\ThemeDetectionServiceInterface;
use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Cache\CacheableResponse;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Extension\ThemeSettingsProvider;
use Drupal\Core\File\FileUrlGeneratorInterface;
use Drupal\Core\Http\Exception\CacheableNotFoundHttpException;
use Drupal\Core\Language\LanguageManagerInterface;
use Drupal\Core\Render\Markup;
use Drupal\Core\Render\RendererInterface;
use Drupal\Core\Url;

/**
 * The shared plumbing of an APEX standalone page.
 *
 * Moved into the APEX parent, unchanged in behavior, from apex_blueprint so
 * that every standalone page (/apex/blueprint, /apex/patterns, /apex/features)
 * uses the same document rather than a copy of it.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class StandaloneDocument implements StandaloneDocumentInterface {

  /**
   * The APEX project page, credited at the foot of the document.
   */
  private const APEX_URL = 'https://www.drupal.org/project/apex';

  /**
   * Constructs a StandaloneDocument service.
   *
   * @param \Drupal\apex\Service\ThemeDetectionServiceInterface $themeDetection
   *   Whether an APEX theme is active.
   * @param \Drupal\Core\Render\RendererInterface $renderer
   *   Renders the document template in isolation.
   * @param \Drupal\Core\Config\ConfigFactoryInterface $configFactory
   *   Reads the site name.
   * @param \Drupal\Core\Language\LanguageManagerInterface $languageManager
   *   The document's language and direction.
   * @param \Drupal\Core\Extension\ThemeSettingsProvider $themeSettings
   *   The active theme's logo and favicon.
   * @param \Drupal\Core\File\FileUrlGeneratorInterface $fileUrlGenerator
   *   Makes the logo URL absolute for social cards.
   */
  public function __construct(
    private readonly ThemeDetectionServiceInterface $themeDetection,
    private readonly RendererInterface $renderer,
    private readonly ConfigFactoryInterface $configFactory,
    private readonly LanguageManagerInterface $languageManager,
    private readonly ThemeSettingsProvider $themeSettings,
    private readonly FileUrlGeneratorInterface $fileUrlGenerator,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function assertApexTheme(): void {
    if (!$this->themeDetection->isApexTheme()) {
      // The answer varies by theme and changes when the default theme does.
      $notFound = (new CacheableMetadata())
        ->addCacheContexts(['theme'])
        ->addCacheTags(['config:system.theme']);
      throw new CacheableNotFoundHttpException($notFound);
    }
  }

  /**
   * {@inheritdoc}
   */
  public function context(CacheableMetadata $cacheability): array {
    $site = $this->configFactory->get('system.site');
    $cacheability->addCacheableDependency($site);
    $language = $this->languageManager->getCurrentLanguage();
    $cacheability->addCacheContexts(['languages:language_interface']);
    return [
      'site_name' => (string) $site->get('name'),
      'langcode' => $language->getId(),
      'direction' => $language->getDirection(),
      'apex_url' => self::APEX_URL,
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function head(string $routeName, string $name, string $description, string $type = 'WebPage', array $extra = [], ?CacheableMetadata $cacheability = NULL): array {
    // The absolute URLs vary by host, and the logo and favicon come from the
    // active theme's settings (and the global defaults they fall back to).
    $cacheability?->addCacheContexts(['url.site'])
      ->addCacheTags([
        'config:system.site',
        'config:system.theme.global',
        'config:' . $this->themeDetection->getActiveThemeName() . '.settings',
      ]);
    $canonical = Url::fromRoute($routeName)->setAbsolute()->toString();
    $home = Url::fromRoute('<front>')->setAbsolute()->toString();
    $theme = $this->themeDetection->getActiveThemeName();
    $logo = (string) ($this->themeSettings->getSetting('logo.url', $theme) ?? '');
    $favicon = (string) ($this->themeSettings->getSetting('favicon.url', $theme) ?? '');
    $logo = $logo !== '' ? $this->fileUrlGenerator->transformRelative($logo, FALSE) : '';
    $logoAbsolute = $logo !== '' && !preg_match('#^https?://#', $logo)
      ? rtrim($home, '/') . '/' . ltrim($logo, '/')
      : $logo;
    // Social cards accept raster images only; an SVG logo is left out rather
    // than sent as a card image the networks reject.
    if (!preg_match('/\.(png|jpe?g|webp|gif)(\?.*)?$/i', $logoAbsolute)) {
      $logoAbsolute = '';
    }

    $siteName = (string) $this->configFactory->get('system.site')->get('name');
    $data = [
      '@context' => 'https://schema.org',
      '@type' => $type,
      'name' => $name,
      'description' => $description,
      'url' => $canonical,
      'isPartOf' => [
        '@type' => 'WebSite',
        'name' => $siteName,
        'url' => $home,
      ],
      // A caller-supplied 'breadcrumb' in $extra wins, so callers keep control
      // of the trail. The union below keeps the left side, so the caller's
      // value must be chosen here, not left to the union.
      'breadcrumb' => $extra['breadcrumb'] ?? [
        '@type' => 'BreadcrumbList',
        'itemListElement' => [
          [
            '@type' => 'ListItem',
            'position' => 1,
            'name' => $siteName,
            'item' => $home,
          ],
          [
            '@type' => 'ListItem',
            'position' => 2,
            'name' => $name,
            'item' => $canonical,
          ],
        ],
      ],
    ] + $extra;
    $flags = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE;

    return [
      'description' => $description,
      'canonical' => $canonical,
      'logo' => $logoAbsolute,
      'favicon' => $favicon,
      'json_ld' => Markup::create((string) json_encode($data, $flags)),
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function respond(string $themeHook, array $variables, CacheableMetadata $cacheability): CacheableResponse {
    $build = ['#theme' => $themeHook];
    foreach ($variables as $name => $value) {
      $build['#' . $name] = $value;
    }
    // renderInIsolation() renders as a root: it adds the required cache
    // contexts and replaces placeholders (lazy builders), which a plain
    // render() leaves in the HTML. Its RenderContext is local, but core
    // applies the bubbled metadata back onto $build by reference
    // (RenderContext::update()), so it is read from there.
    $html = (string) $this->renderer->renderInIsolation($build);

    $response = new CacheableResponse($html, 200, [
      'Content-Type' => 'text/html; charset=utf-8',
    ]);
    $response->addCacheableDependency($cacheability);
    $response->addCacheableDependency(CacheableMetadata::createFromRenderArray($build));
    return $response;
  }

}
