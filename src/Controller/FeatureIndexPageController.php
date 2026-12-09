<?php

declare(strict_types=1);

namespace Drupal\apex\Controller;

use Drupal\apex\Feature\ApexFeatureCategory;
use Drupal\apex\Feature\ApexModuleFeatures;
use Drupal\apex\Service\Document\StandaloneDocumentInterface;
use Drupal\apex\Service\Document\StandaloneStylesheetsInterface;
use Drupal\apex\Service\Feature\FeatureIndexInterface;
use Drupal\Core\Access\AccessResultInterface;
use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Cache\CacheableResponse;
use Drupal\Core\DependencyInjection\ContainerInjectionInterface;
use Drupal\Core\Extension\ExtensionPathResolver;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\Url;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\Routing\Exception\RouteNotFoundException;

/**
 * The APEX features page at /apex/features: a standalone HTML document.
 *
 * Built exactly like /apex/blueprint and through the same code: the APEX
 * theme guard, the document head and the isolated rendering are the parent's
 * StandaloneDocument, and the page links the shared standalone style sheet.
 * It lists every APEX module, installed or not, with its category, how many
 * features its manifest declares and whether it is enabled here, so a site
 * builder sees what the site is missing. It is open to whoever holds
 * `view apex features` (granted to nobody by default) and takes no input from
 * the request, so there is nothing to validate.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class FeatureIndexPageController implements ContainerInjectionInterface {

  use StringTranslationTrait;

  /**
   * The page's own style sheet (tables and totals), relative to the module.
   */
  public const STYLESHEET = 'css/standalone/features-page.css';

  /**
   * The group key for modules whose manifest is missing or has no category.
   */
  private const UNFILED = '_unfiled';

  /**
   * Constructs the controller.
   *
   * @param \Drupal\apex\Service\Feature\FeatureIndexInterface $featureIndex
   *   Every APEX module with its features and state.
   * @param \Drupal\apex\Service\Document\StandaloneDocumentInterface $document
   *   The shared standalone-page plumbing: guard, head and rendering.
   * @param \Drupal\apex\Service\Document\StandaloneStylesheetsInterface $stylesheets
   *   The style sheets the document links.
   * @param \Drupal\Core\Extension\ExtensionPathResolver $pathResolver
   *   Locates this module's style sheet.
   */
  public function __construct(
    private readonly FeatureIndexInterface $featureIndex,
    private readonly StandaloneDocumentInterface $document,
    private readonly StandaloneStylesheetsInterface $stylesheets,
    private readonly ExtensionPathResolver $pathResolver,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static(
      $container->get(FeatureIndexInterface::class),
      $container->get(StandaloneDocumentInterface::class),
      $container->get(StandaloneStylesheetsInterface::class),
      $container->get(ExtensionPathResolver::class),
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
    // Installing a module invalidates config:core.extension (uninstalling
    // empties every cache bin), so the Enabled column follows the site. The
    // route's permission and the settings links vary by permissions, the
    // words are translated, and the style sheets and the 404 guard depend on
    // the active theme.
    $cacheability->addCacheTags(['config:core.extension']);
    $cacheability->addCacheContexts(['user.permissions', 'languages:language_interface', 'theme']);
    $context = $this->document->context($cacheability);

    $modules = $this->featureIndex->modules();
    $totals = $this->totals($modules);
    $groups = $this->groups($modules, $cacheability);

    $description = (string) $this->t('@enabled of @modules APEX modules are enabled on @site, giving @available of @features features.', [
      '@enabled' => $totals['enabled'],
      '@modules' => $totals['modules'],
      '@site' => $context['site_name'],
      '@available' => $totals['available'],
      '@features' => $totals['features'],
    ]);
    return $this->document->respond('apex_features_page', $context + [
      'description' => $description,
      'head' => $this->document->head('apex.features', (string) $this->t('APEX features'), $description, 'WebPage', [], $cacheability),
      'stylesheets' => $this->stylesheets->urls($cacheability, [
        $this->pathResolver->getPath('module', 'apex') . '/' . self::STYLESHEET,
      ]),
      'totals' => $totals,
      'groups' => $groups,
    ], $cacheability);
  }

  /**
   * The totals line: modules enabled and features available.
   *
   * @param list<\Drupal\apex\Feature\ApexModuleFeatures> $modules
   *   The index.
   *
   * @return array{modules: int, enabled: int, features: int, available: int}
   *   Counts, each summed from the rows the page shows.
   */
  private function totals(array $modules): array {
    $totals = ['modules' => 0, 'enabled' => 0, 'features' => 0, 'available' => 0];
    foreach ($modules as $module) {
      $count = $module->featureCount();
      $totals['modules']++;
      $totals['features'] += $count;
      if ($module->installed) {
        $totals['enabled']++;
        $totals['available'] += $count;
      }
    }
    return $totals;
  }

  /**
   * The modules grouped by category, in category order, for the template.
   *
   * @param list<\Drupal\apex\Feature\ApexModuleFeatures> $modules
   *   The index, sorted by name.
   * @param \Drupal\Core\Cache\CacheableMetadata $cacheability
   *   Receives the settings links' access cacheability.
   *
   * @return list<array<string, mixed>>
   *   Each group: id, label, rows. Modules without a usable category come
   *   last, under their own heading.
   */
  private function groups(array $modules, CacheableMetadata $cacheability): array {
    $byCategory = [];
    foreach ($modules as $module) {
      $byCategory[$module->category?->value ?? self::UNFILED][] = $this->row($module, $cacheability);
    }

    $groups = [];
    foreach (ApexFeatureCategory::cases() as $category) {
      if (isset($byCategory[$category->value])) {
        $groups[] = [
          'id' => $category->value,
          'label' => $category->label(),
          'rows' => $byCategory[$category->value],
        ];
      }
    }
    if (isset($byCategory[self::UNFILED])) {
      $groups[] = [
        'id' => 'unfiled',
        'label' => $this->t('Not yet categorized'),
        'rows' => $byCategory[self::UNFILED],
      ];
    }
    return $groups;
  }

  /**
   * One table row.
   *
   * @param \Drupal\apex\Feature\ApexModuleFeatures $module
   *   The module.
   * @param \Drupal\Core\Cache\CacheableMetadata $cacheability
   *   Receives the settings link's access cacheability.
   *
   * @return array<string, mixed>
   *   The row's template values.
   */
  private function row(ApexModuleFeatures $module, CacheableMetadata $cacheability): array {
    $features = [];
    foreach ($module->features as $feature) {
      // Manifest strings are runtime strings: translatable once seen, but
      // not extracted for localize.drupal.org.
      // phpcs:disable Drupal.Semantics.FunctionT.NotLiteralString
      $features[] = [
        'id' => $feature->id,
        'label' => new TranslatableMarkup($feature->label, [], ['context' => 'APEX feature']),
        'description' => $feature->description === '' ? '' : new TranslatableMarkup($feature->description, [], ['context' => 'APEX feature']),
      ];
      // phpcs:enable Drupal.Semantics.FunctionT.NotLiteralString
    }
    return [
      'machine_name' => $module->machineName,
      'name' => $module->name,
      'category' => $module->category?->label() ?? $this->t('None'),
      'count' => $module->featureCount(),
      'features' => $features,
      'installed' => $module->installed,
      'has_manifest' => $module->hasManifest,
      'has_problems' => $module->problems !== [],
      'settings_url' => $this->settingsUrl($module, $cacheability),
      'docs_url' => $module->docsUrl,
    ];
  }

  /**
   * The module's settings page URL, when installed and the viewer may open it.
   *
   * @param \Drupal\apex\Feature\ApexModuleFeatures $module
   *   The module.
   * @param \Drupal\Core\Cache\CacheableMetadata $cacheability
   *   Receives the access result's cacheability.
   *
   * @return string
   *   The URL, or an empty string.
   */
  private function settingsUrl(ApexModuleFeatures $module, CacheableMetadata $cacheability): string {
    if (!$module->installed || $module->configureRoute === NULL) {
      return '';
    }
    try {
      $url = Url::fromRoute($module->configureRoute);
      $access = $url->access(NULL, TRUE);
    }
    catch (RouteNotFoundException) {
      return '';
    }
    if ($access instanceof AccessResultInterface) {
      $cacheability->addCacheableDependency($access);
      if (!$access->isAllowed()) {
        return '';
      }
    }
    // Collected, not bubbled: this controller returns a response, not a
    // render array, so leaked URL metadata would be an early-render error.
    $generated = $url->toString(TRUE);
    $cacheability->addCacheableDependency($generated);
    return $generated->getGeneratedUrl();
  }

}
