<?php

declare(strict_types=1);

namespace Drupal\apex_schemes\Service\ColorScheme;

use Drupal\apex_schemes\ColorSchemeInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Psr\Log\LoggerInterface;

/**
 * Resolves selections to style sheets, generating predefined and custom ones.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class SchemeStylesheets implements SchemeStylesheetsInterface {

  /**
   * Constructs a SchemeStylesheets service.
   *
   * @param \Drupal\apex_schemes\Service\ColorScheme\ColorSchemeRegistryInterface $registry
   *   Tells the kinds of scheme apart and holds signature style sheet paths.
   * @param \Drupal\apex_schemes\Service\ColorScheme\ColorSchemeNegotiatorInterface $negotiator
   *   Owns the selections in use.
   * @param \Drupal\apex_schemes\Service\ColorScheme\PredefinedSchemeCssInterface $predefinedCss
   *   Names and generates one predefined style sheet.
   * @param \Drupal\apex_schemes\Service\ColorScheme\CustomSchemeCssGeneratorInterface $customCss
   *   Names and generates a custom scheme's style sheet.
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entityTypeManager
   *   Loads a custom scheme entity.
   * @param \Psr\Log\LoggerInterface $logger
   *   Records a custom scheme that could not be generated.
   */
  public function __construct(
    private readonly ColorSchemeRegistryInterface $registry,
    private readonly ColorSchemeNegotiatorInterface $negotiator,
    private readonly PredefinedSchemeCssInterface $predefinedCss,
    private readonly CustomSchemeCssGeneratorInterface $customCss,
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly LoggerInterface $logger,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function uriFor(SchemeSelection $selection, bool $regenerate = FALSE): ?string {
    $scheme = $this->registry->getScheme($selection->schemeId);

    return match ($scheme['type'] ?? NULL) {
      'predefined' => $selection->mode === NULL || $selection->groundSet === NULL
        ? NULL
        : $this->predefinedCss->uriFor(
          $selection->schemeId,
          $selection->mode,
          $selection->groundSet,
          $regenerate,
        ),
      'custom' => $this->customUri($selection->schemeId, $regenerate),
      // Signature schemes ship as module files; nothing is generated.
      default => is_string($scheme['css_uri'] ?? NULL) && $scheme['css_uri'] !== ''
        ? $scheme['css_uri']
        : NULL,
    };
  }

  /**
   * {@inheritdoc}
   */
  public function usedUris(bool $regenerate = FALSE): array {
    $uris = [];
    foreach ($this->negotiator->usedSelections() as $selection) {
      $uri = $this->uriFor($selection, $regenerate);
      if ($uri !== NULL) {
        $uris[$selection->key()] = $uri;
      }
    }

    return $uris;
  }

  /**
   * A custom scheme's style sheet, generated when missing.
   *
   * @param string $schemeId
   *   The id, bare or `custom:`-prefixed.
   * @param bool $regenerate
   *   Rewrite it even when it exists.
   *
   * @return string|null
   *   Its `public://` URI, or NULL without a scheme or colors.
   */
  private function customUri(string $schemeId, bool $regenerate): ?string {
    $bareId = str_starts_with($schemeId, 'custom:')
      ? substr($schemeId, 7)
      : $schemeId;

    // Library discovery asks for every used selection at once: one scheme
    // that cannot be generated must cost its own style sheet, not every
    // page's libraries. The predefined path logs and answers NULL likewise.
    try {
      $scheme = $this->entityTypeManager->getStorage('color_scheme')->load($bareId);
      if (!$scheme instanceof ColorSchemeInterface) {
        return NULL;
      }

      // Always regenerated, never reused because it exists: the name carries
      // no fingerprint, so an existing file may come from an older generator
      // (QA 2026-10-08: files without the region `color` kept being served).
      // generate() compares bytes and writes nothing when they match, and
      // this runs only when library discovery is rebuilt, on cron and on
      // cache rebuild. $regenerate therefore changes nothing here.
      if ($scheme->hasColors()) {
        $this->customCss->generate($scheme);
      }

      return $this->customCss->getCssAssetUri($scheme);
    }
    catch (\Throwable $e) {
      $this->logger->error(
        'Custom scheme @id could not be generated: @message',
        ['@id' => $bareId, '@message' => $e->getMessage()],
      );

      return NULL;
    }
  }

}
