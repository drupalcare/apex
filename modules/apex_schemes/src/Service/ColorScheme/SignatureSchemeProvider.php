<?php

declare(strict_types=1);

namespace Drupal\apex_schemes\Service\ColorScheme;

use Drupal\apex\Service\Color\HexColorInterface;
use Drupal\apex_schemes\PaletteRole;
use Drupal\Core\Extension\ExtensionPathResolver;
use Psr\Log\LoggerInterface;
use Symfony\Component\Yaml\Yaml;

/**
 * Offers the hand-authored signature schemes shipped with this module.
 *
 * A signature scheme is a Solo design translated to APEX's regions by hand
 * and shipped as a finished style sheet. Every other scheme is generated from
 * five seed colors; here the file is the design, because art direction
 * (gradient placement, accent carrier) cannot be derived from five colors.
 *
 * It is only a provider: `ColorSchemeRegistry` is built from
 * `!tagged_iterator apex_schemes.scheme_provider` and buckets by `category`,
 * so the picker, rules, negotiator and
 * `ApexSchemesHooks::libraryInfoBuild()` need no edit.
 *
 * On disk, one directory per Solo category, the two files side by side:
 *
 * @code
 * signature_schemes/bold-and-dramatic-colors/nocturnal-velvet.yml
 * signature_schemes/bold-and-dramatic-colors/nocturnal-velvet.css
 * @endcode
 *
 * The YAML carries the name, Solo category, picker description and
 * five-role palette; the CSS carries the design. The directory is
 * organization only: every scheme is offered in one `signature` picker group
 * (see ::read()).
 *
 * @package Drupal\apex_schemes\Service\ColorScheme
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class SignatureSchemeProvider implements ColorSchemeProviderInterface {

  /**
   * The directory holding the shipped schemes, relative to the module.
   */
  private const DIRECTORY = 'signature_schemes';

  /**
   * The one picker group every signature scheme belongs to.
   *
   * Not the Solo category (see ::read()): the registry groups by this value.
   */
  private const CATEGORY = 'signature';

  /**
   * Cached scheme data, or NULL before the first scan.
   *
   * @var array<string, array<string, mixed>>|null
   */
  private ?array $schemes = NULL;

  /**
   * Constructs a SignatureSchemeProvider.
   *
   * @param \Drupal\Core\Extension\ExtensionPathResolver $pathResolver
   *   Resolves this module's path so the shipped directory can be found.
   * @param \Psr\Log\LoggerInterface $logger
   *   Reports a scheme this provider had to refuse, and why.
   * @param \Drupal\apex\Service\Color\HexColorInterface $hexColor
   *   The one owner of the APEX stored hex form; palette roles read from
   *   YAML cannot prove their own type.
   */
  public function __construct(
    private readonly ExtensionPathResolver $pathResolver,
    private readonly LoggerInterface $logger,
    private readonly HexColorInterface $hexColor,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function getSchemes(): array {
    if ($this->schemes !== NULL) {
      return $this->schemes;
    }

    $this->schemes = $this->scan();

    return $this->schemes;
  }

  /**
   * {@inheritdoc}
   */
  public function clearCache(): void {
    $this->schemes = NULL;
  }

  /**
   * Walks the shipped directory and reads every complete scheme.
   *
   * @return array<string, array<string, mixed>>
   *   Scheme data keyed by scheme id.
   */
  private function scan(): array {
    $modulePath = $this->pathResolver->getPath('module', 'apex_schemes');
    $base = $modulePath . '/' . self::DIRECTORY;

    if (!is_dir($base)) {
      return [];
    }

    $schemes = [];
    foreach ((array) glob($base . '/*/*.yml') as $file) {
      if (!is_string($file)) {
        continue;
      }

      $scheme = $this->read($file, $modulePath);
      if ($scheme !== NULL) {
        $schemes[$scheme['id']] = $scheme;
      }
    }

    return $schemes;
  }

  /**
   * Reads one scheme, or NULL when it is not offerable.
   *
   * Refuses rather than half-offers: a scheme with a missing style sheet
   * would be selectable, `libraryInfoBuild()` would register a library
   * pointing at nothing, and Drupal drops that silently. See
   * `ColorSchemeRegistry::getLibraryName()`.
   *
   * @param string $file
   *   The YAML file's path.
   * @param string $modulePath
   *   This module's path, so the style sheet can be named relative to it.
   *
   * @return array<string, mixed>|null
   *   The scheme data, or NULL.
   */
  private function read(string $file, string $modulePath): ?array {
    try {
      $parsed = Yaml::parseFile($file);
    }
    catch (\Throwable $e) {
      $this->logger->warning(
        'Signature scheme @file could not be parsed: @error',
        ['@file' => $file, '@error' => $e->getMessage()],
      );
      return NULL;
    }

    if (!is_array($parsed)) {
      return NULL;
    }

    $id = $parsed['id'] ?? NULL;
    if (!is_string($id) || $id === '') {
      $this->logger->warning(
        'Signature scheme @file declares no id.',
        ['@file' => $file],
      );
      return NULL;
    }

    $css = substr($file, 0, -4) . '.css';
    if (!is_file($css)) {
      $this->logger->warning(
        'Signature scheme @id ships no stylesheet at @css, so it is not offered.',
        ['@id' => $id, '@css' => $css],
      );
      return NULL;
    }

    $palette = $this->palette($parsed['palette'] ?? NULL);
    if ($palette === NULL) {
      $this->logger->warning(
        'Signature scheme @id has no complete palette, so it is not offered.',
        ['@id' => $id],
      );
      return NULL;
    }

    $label = $parsed['name'] ?? NULL;
    $soloCategory = $parsed['category'] ?? NULL;
    $description = $parsed['description'] ?? NULL;

    // Relative to the module, never the docroot: Drupal prefixes a library's
    // CSS path with the declaring extension's path, so a docroot-relative
    // path comes back doubled, and a missing asset is dropped silently (see
    // ColorSchemeRegistry::getLibraryName()). Generated schemes hand over a
    // `public://` URI instead, which core resolves absolutely.
    $relative = str_starts_with($css, $modulePath . '/')
      ? substr($css, strlen($modulePath) + 1)
      : $css;

    // One group always, not the Solo category: ColorSchemeRegistry buckets by
    // `category`, and scattering these among the generated schemes implies
    // Page mode and Region backgrounds apply to them, which they do not. The
    // Solo category travels as `solo_category` for the row and search text.
    return [
      'id' => $id,
      'label' => is_string($label) && $label !== ''
        ? $label
        : ucwords(str_replace('-', ' ', $id)),
      'category' => self::CATEGORY,
      'solo_category' => is_string($soloCategory) && $soloCategory !== ''
        ? $soloCategory
        : 'miscellaneous',
      'description' => is_string($description) ? $description : '',
      'css_uri' => $relative,
      'type' => 'signature',
      'palette' => $palette,
    ];
  }

  /**
   * The five-role palette, or NULL when any role is missing.
   *
   * All five or none: a partial palette would draw a short swatch row that
   * reads as a rendering bug.
   *
   * @param mixed $raw
   *   The parsed `palette` value.
   *
   * @return array<string, string>|null
   *   The palette in role order, or NULL.
   */
  private function palette(mixed $raw): ?array {
    if (!is_array($raw)) {
      return NULL;
    }

    // PaletteRole owns the five roles (PaletteRoleOwnershipTest); keys()
    // arrive in declaration order, so swatch rows draw in the same sequence.
    $palette = [];
    foreach (PaletteRole::keys() as $role) {
      $value = $raw[$role] ?? NULL;
      // ::isStoredHex() takes `mixed`: YAML values cannot prove their type.
      if (!$this->hexColor->isStoredHex($value)) {
        return NULL;
      }
      $palette[$role] = strtolower($value);
    }

    return $palette;
  }

}
