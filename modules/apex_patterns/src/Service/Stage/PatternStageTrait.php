<?php

declare(strict_types=1);

namespace Drupal\apex_patterns\Service\Stage;

use Drupal\apex_patterns\Service\Tree\PatternTreeBuilderInterface;

/**
 * A section's stage and the site types it serves, read from the registry.
 *
 * Shared by the library and the pattern book so both show the same words from
 * one place. The using class provides `$this->registry`
 * (PatternRegistryInterface) and `$this->translator`
 * (PatternTranslatorInterface).
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
trait PatternStageTrait {

  /**
   * The stage of a pattern: its own, or the default (boxed on a light ground).
   *
   * @param array<string, mixed> $pattern
   *   A registry pattern.
   *
   * @return array{width: string, ground: string}
   *   A width and a ground that both exist in STAGE_CLASSES.
   */
  private function stageOf(array $pattern): array {
    $stage = is_array($pattern['stage'] ?? NULL) ? $pattern['stage'] : [];
    $width = (string) ($stage['width'] ?? '');
    $ground = (string) ($stage['ground'] ?? '');
    if (!isset(PatternTreeBuilderInterface::STAGE_CLASSES[$width][$ground])) {
      return PatternTreeBuilderInterface::DEFAULT_STAGE;
    }
    return ['width' => $width, 'ground' => $ground];
  }

  /**
   * A section's stage for display: words and their labels.
   *
   * @param array<string, mixed> $pattern
   *   A registry pattern.
   *
   * @return array<string, mixed>
   *   `width`, `ground` and their translated `width_label`, `ground_label`.
   */
  private function stageItem(array $pattern): array {
    $stage = $this->stageOf($pattern);
    return $stage + [
      'width_label' => $this->stageLabel($stage['width']),
      'ground_label' => $this->stageLabel($stage['ground']),
    ];
  }

  /**
   * The site types a section serves best (owner rule 12), as labels.
   *
   * @param array<string, mixed> $pattern
   *   A registry pattern.
   *
   * @return array<int, mixed>
   *   The translated site type names, best first; empty when untagged.
   */
  private function servesItem(array $pattern): array {
    $serves = is_array($pattern['serves'] ?? NULL) ? $pattern['serves'] : [];
    return array_values(array_map(
      fn($word) => $this->stageLabel((string) $word),
      array_filter($serves, 'is_string'),
    ));
  }

  /**
   * The readable name of a stage word, from the registry's labels.
   *
   * @param string $word
   *   A width or ground word (open, boxed, light, dark, accent, tint).
   *
   * @return \Drupal\Core\StringTranslation\TranslatableMarkup|string
   *   The label in the visitor's language; the word itself when unlabelled.
   */
  private function stageLabel(string $word): mixed {
    return $this->translator->translate($this->registry->labels()[$word] ?? $word);
  }

}
