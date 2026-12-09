<?php

declare(strict_types=1);

namespace Drupal\apex_patterns\Controller;

use Drupal\apex\Service\Document\StandaloneDocumentInterface;
use Drupal\apex\Service\Document\StandaloneStylesheetsInterface;
use Drupal\apex_patterns\Service\Book\PatternBookBuilderInterface;
use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Cache\CacheableResponse;
use Drupal\Core\DependencyInjection\ContainerInjectionInterface;
use Drupal\Core\Extension\ExtensionPathResolver;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\Url;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * The Apex patterns page at /apex/patterns: a standalone HTML document.
 *
 * Built exactly like /apex/blueprint, and through the same code: the APEX
 * theme guard, the document head and the isolated rendering are
 * apex_blueprint's StandaloneDocument, and the page wears the same style sheet.
 * None of the site's theme, regions, blocks or scripts are in it. It is open
 * to whoever holds `view apex patterns` (granted to nobody by default) and
 * takes no input from the request, so there is nothing to validate.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class PatternBookController implements ContainerInjectionInterface {

  use StringTranslationTrait;

  /**
   * The page's own style sheet (wireframes and cards), relative to the module.
   */
  public const STYLESHEET = 'css/patterns-book.css';

  /**
   * Constructs the controller.
   *
   * @param \Drupal\apex_patterns\Service\Book\PatternBookBuilderInterface $bookBuilder
   *   Builds the page model.
   * @param \Drupal\apex\Service\Document\StandaloneDocumentInterface $document
   *   The shared standalone-page plumbing: guard, head and rendering.
   * @param \Drupal\apex\Service\Document\StandaloneStylesheetsInterface $stylesheets
   *   The style sheets the document links.
   * @param \Drupal\Core\Extension\ExtensionPathResolver $pathResolver
   *   Locates this module's style sheet.
   */
  public function __construct(
    private readonly PatternBookBuilderInterface $bookBuilder,
    private readonly StandaloneDocumentInterface $document,
    private readonly StandaloneStylesheetsInterface $stylesheets,
    private readonly ExtensionPathResolver $pathResolver,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static(
      $container->get(PatternBookBuilderInterface::class),
      $container->get(StandaloneDocumentInterface::class),
      $container->get(StandaloneStylesheetsInterface::class),
      $container->get('extension.path.resolver'),
    );
  }

  /**
   * Returns the page as a complete HTML document.
   *
   * @return \Drupal\Core\Cache\CacheableResponse
   *   The document, with the cacheability of everything it shows.
   */
  public function view(): CacheableResponse {
    $this->document->assertApexTheme();

    $cacheability = new CacheableMetadata();
    $cacheability->addCacheTags($this->bookBuilder->cacheTags());
    // The route's permission is what varies by user, the words are translated,
    // and the style sheets and the 404 guard depend on the active theme.
    $cacheability->addCacheContexts(['user.permissions', 'languages:language_interface', 'theme']);
    $model = $this->bookBuilder->build();
    $context = $this->document->context($cacheability);

    $description = (string) $this->t('@patterns ready-made layouts for your pages, in @families families. Pick one, add it, done.', [
      '@patterns' => $model['counts']['patterns'],
      '@families' => $model['counts']['families'],
    ]);
    return $this->document->respond('apex_patterns_book', $context + [
      'description' => $description,
      'head' => $this->document->head('apex_patterns.book', (string) $this->t('Apex patterns'), $description, 'CollectionPage', [
        'mainEntity' => $this->itemList($model['families']),
      ], $cacheability),
      'stylesheets' => $this->stylesheets->urls($cacheability, [
        $this->pathResolver->getPath('module', 'apex_patterns') . '/' . self::STYLESHEET,
      ]),
      'counts' => $model['counts'],
      'families' => $model['families'],
      'shapes' => $model['shapes'],
    ], $cacheability);
  }

  /**
   * The structured data listing the families, each linked to its anchor.
   *
   * @param array<string, array<string, mixed>> $families
   *   The model's families.
   *
   * @return array<string, mixed>
   *   A schema.org ItemList.
   */
  private function itemList(array $families): array {
    $page = (string) Url::fromRoute('apex_patterns.book')->setAbsolute()->toString();
    $items = [];
    foreach (array_values($families) as $index => $family) {
      $items[] = [
        '@type' => 'ListItem',
        'position' => $index + 1,
        'name' => (string) $family['name'],
        'url' => $page . '#' . $family['anchor'],
      ];
    }
    return [
      '@type' => 'ItemList',
      'numberOfItems' => count($items),
      'itemListElement' => $items,
    ];
  }

}
