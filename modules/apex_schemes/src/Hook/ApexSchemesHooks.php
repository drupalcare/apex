<?php

declare(strict_types=1);

namespace Drupal\apex_schemes\Hook;

use Drupal\apex\Service\ThemeDetectionServiceInterface;
use Drupal\apex_schemes\ColorSchemeRuleInterface;
use Drupal\apex_schemes\GroundSet;
use Drupal\apex_schemes\SchemeMode;
use Drupal\apex_schemes\Service\ColorScheme\ColorSchemeNegotiatorInterface;
use Drupal\apex_schemes\Service\ColorScheme\ColorSchemeRegistryInterface;
use Drupal\apex_schemes\Service\ColorScheme\SchemeLibraryInvalidatorInterface;
use Drupal\apex_schemes\Service\ColorScheme\SchemeStylesheetsInterface;
use Drupal\apex_schemes\Service\SchemeEngine\SelectifyBridgeCssServiceInterface;
use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Cache\CacheTagsInvalidatorInterface;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Extension\ModuleHandlerInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Link;
use Drupal\Core\Logger\LoggerChannelInterface;
use Drupal\Core\Routing\RouteMatchInterface;
use Drupal\Core\StringTranslation\TranslationInterface;

/**
 * Hook implementations for apex_schemes module.
 *
 * This class uses Drupal 11.1+ OOP hooks with autowired dependency injection.
 * Classes in src/Hook/ are auto-discovered - no service registration needed.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
  */
final class ApexSchemesHooks {

  /**
   * Constructs ApexSchemesHooks.
   *
   * @param \Drupal\apex\Service\ThemeDetectionServiceInterface $themeDetection
   *   The theme detection service.
   * @param \Drupal\apex_schemes\Service\ColorScheme\ColorSchemeRegistryInterface $registry
   *   The color scheme registry service.
   * @param \Drupal\apex_schemes\Service\ColorScheme\ColorSchemeNegotiatorInterface $negotiator
   *   The color scheme negotiator service.
   * @param \Drupal\Core\Extension\ModuleHandlerInterface $moduleHandler
   *   The module handler service.
   * @param \Drupal\Core\Cache\CacheTagsInvalidatorInterface $cacheTagsInvalidator
   *   The cache tags invalidator service.
   * @param \Drupal\apex_schemes\Service\ColorScheme\SchemeLibraryInvalidatorInterface $libraryInvalidator
   *   Clears library discovery and this request's negotiation together.
   * @param \Drupal\Core\StringTranslation\TranslationInterface $stringTranslation
   *   The string translation service.
   * @param \Drupal\apex_schemes\Service\ColorScheme\SchemeStylesheetsInterface $stylesheets
   *   The style sheet behind each selection in use, generated when missing.
   * @param \Drupal\apex_schemes\Service\SchemeEngine\SelectifyBridgeCssServiceInterface $selectifyBridgeCss
   *   Decides whether the Selectify feature is active, so the attach and the
   *   scheme style sheet agree.
   * @param \Drupal\Core\Logger\LoggerChannelInterface $logger
   *   The logger channel, used only by ::selectifyStyleLibrary().
   */
  public function __construct(
    private readonly ThemeDetectionServiceInterface $themeDetection,
    private readonly ColorSchemeRegistryInterface $registry,
    private readonly ColorSchemeNegotiatorInterface $negotiator,
    private readonly ModuleHandlerInterface $moduleHandler,
    private readonly CacheTagsInvalidatorInterface $cacheTagsInvalidator,
    private readonly SchemeLibraryInvalidatorInterface $libraryInvalidator,
    private readonly TranslationInterface $stringTranslation,
    private readonly SchemeStylesheetsInterface $stylesheets,
    private readonly SelectifyBridgeCssServiceInterface $selectifyBridgeCss,
    private readonly LoggerChannelInterface $logger,
  ) {}

  /**
   * The library id carrying Selectify's own widget style sheet.
   */
  private const SELECTIFY_STYLE_LIBRARY = 'selectify-style';

  /**
   * Selectify's style sheet, relative to its module directory.
   */
  private const SELECTIFY_STYLE_CSS = '/css/selectify-style.css';

  /**
   * Implements hook_help().
   *
   * @param string $route_name
   *   The route name.
   * @param \Drupal\Core\Routing\RouteMatchInterface $route_match
   *   The current route match.
   *
   * @return string
   *   The help page content, or an empty string.
   */
  #[Hook('help')]
  public function help(string $route_name, RouteMatchInterface $route_match): string {
    if ($route_name === 'help.page.apex_schemes') {
      $t = $this->stringTranslation;
      // Core's own pattern (AnnouncementsFeedHelpHooks): the link generator
      // builds and escapes the anchor; no hand-built HTML, no Markup::create().
      $rulesLink = Link::createFromRoute(
        $t->translate('Configuration - User interface - Color Scheme Rules'),
        'entity.color_scheme_rule.collection',
      )->toString();
      $output = '<h3>' . $t->translate('About')->render() . '</h3>';
      $output .= '<p>' . $t->translate('APEX Schemes allows you to apply different color schemes to specific pages based on conditions like content type, taxonomy terms, user roles, or URL paths.')->render() . '</p>';
      $output .= '<h3>' . $t->translate('Usage')->render() . '</h3>';
      $output .= '<ol>';
      $output .= '<li>' . $t->translate('Go to @link', ['@link' => $rulesLink])->render() . '</li>';
      $output .= '<li>' . $t->translate('Click "Add Color Scheme Rule"')->render() . '</li>';
      $output .= '<li>' . $t->translate('Select a color scheme and configure visibility conditions')->render() . '</li>';
      $output .= '<li>' . $t->translate('Save the rule')->render() . '</li>';
      $output .= '</ol>';
      return $output;
    }
    return '';
  }

  /**
   * Implements hook_css_alter().
   *
   * Moves color scheme CSS to the theme aggregate group.
   *
   * @param array<string, array<string, mixed>> &$css
   *   The CSS asset array.
   */
  #[Hook('css_alter')]
  public function cssAlter(array &$css): void {
    if (!$this->themeDetection->isApexTheme()) {
      return;
    }

    // Move color scheme CSS files to theme aggregate group with weight 998.
    foreach ($css as $key => $item) {
      if (!isset($item['data'])) {
        continue;
      }

      // Generated predefined schemes: in public://apex/schemes/.
      $isPredefined = strpos($item['data'], 'apex/schemes/') !== FALSE;

      // Custom schemes: in public://apex/custom-*.
      $isCustom = strpos($item['data'], 'apex/custom-') !== FALSE;

      // Signature schemes ship in this module's directory
      // (`…/apex_schemes/signature_schemes/<category>/<id>.css`), matching
      // neither marker above; without this test they would load before the
      // theme. Match `signature_schemes/`, not `apex_schemes`, which would
      // also promote the admin style sheets.
      $isSignature = strpos($item['data'], 'signature_schemes/') !== FALSE;

      if ($isPredefined || $isCustom || $isSignature) {
        $css[$key]['group'] = CSS_AGGREGATE_THEME;
        $css[$key]['weight'] = 998;
      }
    }
  }

  /**
   * Implements hook_library_info_build().
   *
   * Defines a library for each scheme selection in use (rules and APEX
   * theme settings), generating its style sheet when missing.
   *
   * @return array<string, array<string, mixed>>
   *   An array of library definitions.
   */
  #[Hook('library_info_build')]
  public function libraryInfoBuild(): array {
    $libraries = [];

    if (!$this->moduleHandler->moduleExists('apex_schemes')) {
      return $libraries;
    }

    $selectifyStyle = $this->selectifyStyleLibrary();
    if ($selectifyStyle !== NULL) {
      $libraries[self::SELECTIFY_STYLE_LIBRARY] = $selectifyStyle;
    }

    // One library per selection in use, and no others: the scheme's own for
    // a custom or signature one, one per page mode and ground set for a
    // predefined one. Style sheets are generated here on demand, so only what
    // is used exists (SchemeStylesheetsInterface). Mode and ground set are in
    // the name, so no site-wide setting can make this cache serve the wrong
    // file. Library discovery is cleared whenever the used set can change
    // (SchemeLibraryInvalidatorInterface).
    foreach ($this->negotiator->usedSelections() as $selection) {
      $cssUri = $this->stylesheets->uriFor($selection);
      if ($cssUri === NULL) {
        continue;
      }
      $this->addSchemeLibrary(
        $libraries,
        $this->registry->getLibraryName(
          $selection->schemeId,
          $selection->mode,
          $selection->groundSet,
        ),
        $cssUri,
      );
    }

    return $libraries;
  }

  /**
   * Defines one scheme library under the name the registry gives it.
   *
   * The registry owns the name (ColorSchemeRegistry::getLibraryName()); the
   * attach path asks the same method, so the two cannot disagree.
   *
   * @param array<string, array<string, mixed>> $libraries
   *   The libraries being built, by reference.
   * @param string|null $qualifiedName
   *   `apex_schemes/<name>`, or NULL when the registry names none.
   * @param string $cssUri
   *   The stylesheet's stream URI or module-relative path.
   */
  private function addSchemeLibrary(
    array &$libraries,
    ?string $qualifiedName,
    string $cssUri,
  ): void {
    if ($qualifiedName === NULL || !str_starts_with($qualifiedName, 'apex_schemes/')) {
      return;
    }

    // Register the `public://` stream URI verbatim: no `type: external`,
    // and no `?v=` query (AssetResolver refuses to aggregate a path
    // containing `?`). The content hash lives in the filename.
    $libraries[substr($qualifiedName, strlen('apex_schemes/'))] = [
      'css' => [
        'theme' => [
          $cssUri => ['apex_weight' => 998],
        ],
      ],
      'dependencies' => ['apex_theme/global'],
    ];
  }

  /**
   * Defines a library carrying Selectify's own widget style sheet.
   *
   * `selectify-style.css` carries 28 of the 31 rules applying the select
   * widget's color variables, but ships only in Selectify's accent libraries,
   * so a site with accent "None" (the state where APEX supplies the colors)
   * never loads it. Checkbox and radio rules live in a file that always
   * loads.
   *
   * It loads their file rather than copying it, to avoid a second source of
   * truth. Core allows it: `LibraryDiscoveryParser::buildByExtension()` treats
   * a `/`-prefixed source as docroot-relative
   * (`core/lib/Drupal/Core/Asset/LibraryDiscoveryParser.php:173-185`). The
   * path is resolved through the module handler, never hardcoded.
   *
   * It fails soft: if the file is missing no library is defined, and the
   * problem is logged here (about once per cache rebuild) rather than at
   * attach time, which runs on every request.
   *
   * @return array<string, mixed>|null
   *   The library definition, or NULL when the style sheet is unavailable.
   */
  private function selectifyStyleLibrary(): ?array {
    if (!$this->moduleHandler->moduleExists('selectify')) {
      return NULL;
    }

    $modulePath = $this->moduleHandler->getModule('selectify')->getPath();
    $relative = $modulePath . self::SELECTIFY_STYLE_CSS;

    if (!is_file(DRUPAL_ROOT . '/' . $relative)) {
      $this->logger->warning(
        'Selectify is installed and its front-end accent is set to none, so '
        . 'APEX supplies the widget colors — but Selectify\'s own stylesheet '
        . 'was not found at @path, so the rules that read those colors cannot '
        . 'be loaded and the select will render unstyled. Selectify may have '
        . 'moved or renamed the file.',
        ['@path' => $relative],
      );

      return NULL;
    }

    return [
      'css' => [
        'theme' => [
          // Leading slash: docroot-relative, so it resolves to Selectify's
          // directory rather than this module's.
          '/' . $relative => [],
        ],
      ],
    ];
  }

  /**
   * Implements hook_preprocess_html().
   *
   * Publishes the page's scheme mode to the html element as
   * `data-apex-scheme-mode`, so CSS can tell a light page from a dark one:
   * the negotiated mode for a predefined scheme (a rule's own, or the theme
   * setting), the theme setting for a custom or signature one.
   *
   * This is the only dark signal available on a route the front-end theme
   * renders (admin chrome on such routes needs one):
   *
   * - `html.gin--dark-mode` never appears: Layout Builder's editing routes
   *   set `_admin_route` FALSE (DefaultsSectionStorage.php:170,
   *   OverridesSectionStorage.php:217), so Gin's init.js never runs.
   * - `prefers-color-scheme` and `Canvas` describe the visitor's OS, not the
   *   owner-chosen scheme painting the page.
   * - The `--r-*` region variables inherit per region with transparent or
   *   `currentcolor` initial values, so chrome outside a region would paint
   *   invisibly.
   *
   * The raw mode is published, not a resolved boolean: SchemeMode owns that
   * vocabulary and consumers decide what `mixed` means (its reading path is
   * light).
   *
   * Follows apex_layout's `data-apex-breakpoint` (ApexLayoutHooks.php:164).
   *
   * @param array<string, mixed> $variables
   *   The template variables array, passed by reference.
   *
   * @param-out array<mixed> $variables
   */
  #[Hook('preprocess_html')]
  public function preprocessHtml(array &$variables): void {
    if (!$this->themeDetection->isApexTheme()) {
      return;
    }

    $themeName = $this->themeDetection->getActiveThemeName();
    if ($themeName === '') {
      return;
    }

    // The mode the page renders: a matching rule's own for a predefined
    // scheme, otherwise the theme's setting (owner ruling Q3). It comes from
    // the same negotiation as the attached style sheet, so the two agree.
    $result = $this->negotiator->negotiate($themeName);
    if ($result->pageMode === NULL) {
      return;
    }

    $variables['html_attributes']->setAttribute(
      'data-apex-scheme-mode',
      $result->pageMode->value,
    );

    // It varies exactly as the negotiation does: the rules, their condition
    // contexts and the theme settings. Core bubbles preprocess #cache to the
    // page (ThemeManager.php:351-364).
    CacheableMetadata::createFromRenderArray($variables)
      ->merge($result->cacheability)
      ->applyTo($variables);
  }

  /**
   * Implements hook_page_attachments_alter().
   *
   * Determines and attaches the current color scheme library.
   *
   * @param array<string, mixed> &$attachments
   *   The page attachments array.
   *
   * @param-out array<mixed> $attachments
   */
  #[Hook('page_attachments_alter')]
  public function pageAttachmentsAlter(array &$attachments): void {
    if (!$this->themeDetection->isApexTheme()) {
      return;
    }

    $themeName = $this->themeDetection->getActiveThemeName();

    // Negotiate scheme with full cache metadata collection.
    $result = $this->negotiator->negotiate($themeName);
    $schemeId = $result->schemeId;

    // Resolve the library from the selection. The registry returns a fully
    // qualified identifier, so it is attached as-is.
    $library = $this->resolveLibraryName($schemeId, $result->mode, $result->groundSet);

    if ($library !== NULL) {
      $attachments['#attached']['library'][] = $library;
    }

    // Selectify's widget rules, when APEX supplies their colors. The gate is
    // the bridge (empty unless Selectify is installed with no accent), so the
    // attach and the scheme style sheet agree. Silent when the library is
    // undefined: ::libraryInfoBuild() already logged why.
    if ($this->selectifyBridgeCss->render() !== '') {
      $attachments['#attached']['library'][] =
        'apex_schemes/' . self::SELECTIFY_STYLE_LIBRARY;
    }

    // The attach above depends on Selectify's settings.
    $attachments['#cache']['tags'][] = 'config:selectify.settings';

    // Apply collected cache metadata from conditions.
    CacheableMetadata::createFromRenderArray($attachments)
      ->merge($result->cacheability)
      ->applyTo($attachments);
  }

  /**
   * Implements hook_ENTITY_TYPE_insert() for color_scheme_rule.
   *
   * @param \Drupal\Core\Entity\EntityInterface $entity
   *   The color scheme rule entity being inserted.
   */
  #[Hook('color_scheme_rule_insert')]
  public function colorSchemeRuleInsert(EntityInterface $entity): void {
    if (!$entity instanceof ColorSchemeRuleInterface) {
      return;
    }

    // The rules changed: the libraries built for the used selections and
    // this request's negotiation are both stale.
    $this->libraryInvalidator->invalidate();
    $this->cacheTagsInvalidator->invalidateTags(['rendered']);
  }

  /**
   * Implements hook_ENTITY_TYPE_update() for color_scheme_rule.
   *
   * @param \Drupal\Core\Entity\EntityInterface $entity
   *   The color scheme rule entity being updated.
   */
  #[Hook('color_scheme_rule_update')]
  public function colorSchemeRuleUpdate(EntityInterface $entity): void {
    $this->colorSchemeRuleInsert($entity);
  }

  /**
   * Implements hook_ENTITY_TYPE_delete() for color_scheme_rule.
   *
   * @param \Drupal\Core\Entity\EntityInterface $entity
   *   The color scheme rule entity being deleted.
   */
  #[Hook('color_scheme_rule_delete')]
  public function colorSchemeRuleDelete(EntityInterface $entity): void {
    $this->colorSchemeRuleInsert($entity);
  }

  /**
   * Resolves a raw scheme ID to the full library to attach.
   *
   * Delegates to the registry, which owns the scheme-id to library mapping
   * (the picker stores a bare custom id, not a 'custom:' prefix).
   *
   * @param string|null $schemeId
   *   The raw scheme ID from negotiation or settings.
   * @param \Drupal\apex_schemes\SchemeMode|null $mode
   *   The negotiated page mode (predefined schemes only).
   * @param \Drupal\apex_schemes\GroundSet|null $groundSet
   *   The negotiated region backgrounds (predefined schemes only).
   *
   * @return string|null
   *   The full library identifier to attach, or NULL if none.
   */
  private function resolveLibraryName(
    ?string $schemeId,
    ?SchemeMode $mode,
    ?GroundSet $groundSet,
  ): ?string {
    if (
      $schemeId === NULL
      || $schemeId === 'none'
      || $schemeId === '_none'
    ) {
      return NULL;
    }

    return $this->registry->getLibraryName($schemeId, $mode, $groundSet);
  }

}
