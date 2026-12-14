<?php

declare(strict_types=1);

namespace Drupal\apex_font\Service\Font;

/**
 * Picks the one woff2 file a page should preload for a local font.
 *
 * The bundled @font-face sheet (assets/font-face/google-font-<id>.css) is the
 * single source of which file serves which weight, style and subset; this
 * class only reads it, so a preload can never name a file the browser would
 * not fetch for the same text. FontPreloadFileDriftTest runs it over every
 * bundled font.
 *
 * Selection: the first face, in sheet order, that is font-style normal,
 * covers the wanted weight (a single value or a variable range such as
 * "400 900") and covers Basic Latin (no unicode-range, or a range holding
 * U+0041). When no face covers the wanted weight, 400 is tried, then the
 * first normal Latin face.
 *
 * @package Drupal\apex_font\Service\Font
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class FontFacePreloadResolver {

  /**
   * Weight preloaded for the global (body) font: regular.
   */
  public const GLOBAL_WEIGHT = 400;

  /**
   * Weight preloaded for the heading font.
   *
   * Mirrors `--apex-font-heading-weight: 700` in assets/css/base/variables.css;
   * FontPreloadFileDriftTest fails when the two disagree.
   */
  public const HEADING_WEIGHT = 700;

  /**
   * Module-relative path of a font's bundled @font-face sheet.
   *
   * @param string $fontId
   *   The font id, e.g. 'roboto'.
   *
   * @return string
   *   The path relative to the apex_font module root.
   */
  public static function faceCssPath(string $fontId): string {
    return 'assets/font-face/google-font-' . $fontId . '.css';
  }

  /**
   * Resolves the woff2 file to preload from a @font-face sheet.
   *
   * @param string $css
   *   The @font-face sheet contents.
   * @param int $weight
   *   The wanted font weight.
   *
   * @return string|null
   *   The file path relative to the apex_font module root
   *   (assets/font-files/<id>/<file>.woff2), or NULL when no face qualifies.
   */
  public static function resolve(string $css, int $weight): ?string {
    $faces = self::parseFaces($css);
    foreach (array_unique([$weight, self::GLOBAL_WEIGHT]) as $wanted) {
      foreach ($faces as $face) {
        if ($face['min'] <= $wanted && $wanted <= $face['max']) {
          return $face['file'];
        }
      }
    }
    return $faces[0]['file'] ?? NULL;
  }

  /**
   * Picks the woff2 file an icon-font stylesheet loads.
   *
   * The bundled icon sheets sit in assets/ and name their files as
   * url(font-files/...woff2), quoted or not. The first file whose name
   * contains $prefer wins, else the first file; never a remote url.
   *
   * @param string $css
   *   The stylesheet contents.
   * @param string $prefer
   *   A word the wanted file name contains (e.g. 'solid').
   *
   * @return string|null
   *   The path relative to the apex_font root ('assets/font-files/...'), or
   *   NULL when the sheet names no local woff2 file.
   */
  public static function resolveIcon(string $css, string $prefer): ?string {
    preg_match_all("~url\\(\\s*['\"]?(font-files/[A-Za-z0-9._/-]+\\.woff2)['\"]?\\s*\\)~", $css, $matches);
    $files = array_values(array_unique($matches[1]));
    if ($files === []) {
      return NULL;
    }
    foreach ($files as $file) {
      if ($prefer !== '' && str_contains(basename($file), $prefer)) {
        return 'assets/' . $file;
      }
    }
    return 'assets/' . $files[0];
  }

  /**
   * Parses the normal-style, Latin-covering woff2 faces of a sheet.
   *
   * @param string $css
   *   The @font-face sheet contents.
   *
   * @return list<array{min: int, max: int, file: string}>
   *   Qualifying faces in sheet order.
   */
  private static function parseFaces(string $css): array {
    $css = (string) preg_replace('~/\*.*?\*/~s', '', $css);
    preg_match_all('/@font-face\s*\{([^}]*)\}/i', $css, $blocks);
    $faces = [];
    foreach ($blocks[1] as $block) {
      $style = self::declaration($block, 'font-style') ?? 'normal';
      if (strtolower($style) !== 'normal') {
        continue;
      }
      $range = self::declaration($block, 'unicode-range');
      if ($range !== NULL && !self::rangeCoversLatin($range)) {
        continue;
      }
      if (preg_match("~url\(\s*'\.\./font-files/([A-Za-z0-9._-]+/[A-Za-z0-9._-]+\.woff2)'\s*\)~", $block, $url) !== 1) {
        continue;
      }
      [$min, $max] = self::weightRange(self::declaration($block, 'font-weight') ?? '400');
      $faces[] = [
        'min' => $min,
        'max' => $max,
        'file' => 'assets/font-files/' . $url[1],
      ];
    }
    return $faces;
  }

  /**
   * Reads one declaration's value from a @font-face block.
   *
   * @param string $block
   *   The block body.
   * @param string $property
   *   The property name.
   *
   * @return string|null
   *   The trimmed value, or NULL when absent.
   */
  private static function declaration(string $block, string $property): ?string {
    if (preg_match('/(?:^|[;{\s])' . preg_quote($property, '/') . '\s*:\s*([^;]+)/i', $block, $match) !== 1) {
      return NULL;
    }
    return trim($match[1]);
  }

  /**
   * Converts a font-weight value to an inclusive range.
   *
   * @param string $value
   *   A font-weight value: "400", "400 900", "normal" or "bold".
   *
   * @return array{0: int, 1: int}
   *   The minimum and maximum weight.
   */
  private static function weightRange(string $value): array {
    $value = strtolower(str_replace(['normal', 'bold'], ['400', '700'], $value));
    preg_match_all('/\d+/', $value, $numbers);
    $numbers = array_map('intval', $numbers[0]);
    if ($numbers === []) {
      return [400, 400];
    }
    return [min($numbers), max($numbers)];
  }

  /**
   * Whether a unicode-range value includes U+0041 (Latin capital A).
   *
   * @param string $range
   *   The unicode-range value.
   *
   * @return bool
   *   TRUE when Basic Latin text uses this face.
   */
  private static function rangeCoversLatin(string $range): bool {
    foreach (explode(',', $range) as $part) {
      if (preg_match('/U\+([0-9A-F?]+)(?:-([0-9A-F]+))?/i', trim($part), $m) !== 1) {
        continue;
      }
      $start = hexdec(str_replace('?', '0', $m[1]));
      $end = isset($m[2]) && $m[2] !== '' ? hexdec($m[2]) : hexdec(str_replace('?', 'F', $m[1]));
      if ($start <= 0x41 && 0x41 <= $end) {
        return TRUE;
      }
    }
    return FALSE;
  }

}
