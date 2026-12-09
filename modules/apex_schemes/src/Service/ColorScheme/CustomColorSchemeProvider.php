<?php

declare(strict_types=1);

namespace Drupal\apex_schemes\Service\ColorScheme;

use Drupal\apex\Service\Color\HexColorInterface;
use Drupal\apex_schemes\PaletteRole;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Logger\LoggerChannelInterface;

/**
 * Provides custom color schemes from color_scheme config entities.
 *
 * Loads enabled entities and generates their CSS files on demand, exposing
 * them to the ColorSchemeRegistry via the tagged provider mechanism.
 *
 * @package Drupal\apex_schemes\Service\ColorScheme
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class CustomColorSchemeProvider implements ColorSchemeProviderInterface {

  /**
   * Constructs a CustomColorSchemeProvider.
   *
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entityTypeManager
   *   The entity type manager.
   * @param \Drupal\apex_schemes\Service\ColorScheme\SchemePaletteDeriverInterface $paletteDeriver
   *   Derives picker swatches from a scheme's stored region colors.
   * @param \Drupal\Core\Logger\LoggerChannelInterface $logger
   *   The logger channel.
   * @param \Drupal\apex\Service\Color\HexColorInterface $hexColor
   *   Decides what counts as a swatch color, as for signature schemes.
   */
  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly SchemePaletteDeriverInterface $paletteDeriver,
    private readonly LoggerChannelInterface $logger,
    private readonly HexColorInterface $hexColor,
  ) {}

  /**
   * {@inheritdoc}
   *
   * @return array<string, array<string, mixed>>
   *   Scheme data keyed by scheme ID.
   */
  public function getSchemes(): array {
    $schemes = [];

    try {
      if (!$this->entityTypeManager
        ->hasDefinition('color_scheme')
      ) {
        return $schemes;
      }

      $storage = $this->entityTypeManager
        ->getStorage('color_scheme');
      $entities = $storage
        ->loadByProperties(['status' => TRUE]);

      if (empty($entities)) {
        return $schemes;
      }

      // Metadata only: a custom scheme's style sheet is generated when a
      // selection in use asks for it (SchemeStylesheets::uriFor()), not for
      // every enabled scheme on every registry build.
      foreach ($entities as $entity) {
        $schemes[$entity->id()] = [
          'id' => $entity->id(),
          'label' => $entity->label(),
          'category' => 'custom',
          'type' => 'custom',
          'palette' => $this->resolvePalette($entity),
        ];
      }
    }
    catch (\Exception $e) {
      $this->logger->warning(
        'Error loading custom schemes: @message',
        ['@message' => $e->getMessage()],
      );
    }

    return $schemes;
  }

  /**
   * {@inheritdoc}
   */
  public function clearCache(): void {
    // Custom schemes rely on entity storage; no-op.
  }

  /**
   * Resolves the five swatch colors the scheme picker shows for a scheme.
   *
   * A custom scheme has no template YAML, so the picker would otherwise show
   * five grays.
   *
   * Two sources, in order: `engine_palette` when it is a complete five-role
   * mapping (the author's real seeds, from the APEX Scheme Engine);
   * otherwise the palette is read back out of the stored per-region output,
   * covering every other generation method with one rule.
   *
   * Every color must be '#' plus six hex digits (the check
   * SignatureSchemeProvider::palette() uses). The picker prints swatches into
   * a `style` attribute, where Twig's HTML escaping does not stop a stored
   * `red;background:url(//x)` from adding a declaration. A seed palette with
   * any other value is not used; a derived color that fails is dropped.
   *
   * @param object $entity
   *   The custom color scheme entity.
   *
   * @return array<string, string>
   *   Role => hex. All five roles, unless a derived color failed the hex
   *   check; the picker then shows its neutral fallback
   *   (ColorSchemeFormBuilder::isPalette()).
   */
  private function resolvePalette(object $entity): array {
    $roles = PaletteRole::keys();

    $stored = $entity->getEnginePalette();
    if (is_array($stored)) {
      $complete = TRUE;
      foreach ($roles as $role) {
        $value = $stored[$role] ?? NULL;
        if (!$this->hexColor->isStoredHex($value)) {
          $complete = FALSE;
          break;
        }
      }
      if ($complete) {
        return array_intersect_key($stored, array_flip($roles));
      }
    }

    $regions = $entity->get('regions');

    return array_filter(
      $this->paletteDeriver->deriveFromRegions(
        is_array($regions) ? $regions : [],
      ),
      fn (mixed $hex): bool => $this->hexColor->isStoredHex($hex),
    );
  }

}
