<?php

declare(strict_types=1);

namespace Drupal\apex_patterns\Service\Book;

use Drupal\apex_patterns\Service\Availability\PatternAvailabilityInterface;
use Drupal\apex_patterns\Service\Registry\PatternRegistryInterface;
use Drupal\apex_patterns\Service\Stage\PatternStageTrait;
use Drupal\apex_patterns\Service\Translation\PatternTranslatorInterface;
use Drupal\apex_patterns\Service\Wireframe\WireframeBuilderInterface;
use Drupal\Component\Utility\Html;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\StringTranslation\TranslatableMarkup;

/**
 * Assembles the book page's model from the registry and the site.
 *
 * The page is a thin view of three single-concern services: the registry says
 * what the sections are, availability says what this site can use, and the
 * wireframe builder draws them. This class only joins them and translates the
 * registry's words.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class PatternBookBuilder implements PatternBookBuilderInterface {

  use StringTranslationTrait;
  use PatternStageTrait;

  /**
   * Constructs the builder.
   *
   * @param \Drupal\apex_patterns\Service\Registry\PatternRegistryInterface $registry
   *   The registry of ready-made sections.
   * @param \Drupal\apex_patterns\Service\Availability\PatternAvailabilityInterface $availability
   *   Whether each section can be used on this site.
   * @param \Drupal\apex_patterns\Service\Wireframe\WireframeBuilderInterface $wireframes
   *   Draws each section.
   * @param \Drupal\apex_patterns\Service\Translation\PatternTranslatorInterface $translator
   *   Translates the registry's words.
   */
  public function __construct(
    private readonly PatternRegistryInterface $registry,
    private readonly PatternAvailabilityInterface $availability,
    private readonly WireframeBuilderInterface $wireframes,
    private readonly PatternTranslatorInterface $translator,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function build(): array {
    $families = [];
    $available = 0;
    $missing = 0;
    foreach ($this->registry->families() as $familyId => $family) {
      $entries = [];
      foreach ($this->registry->patternsOfFamily($familyId) as $pattern) {
        if ($this->availability->hidden($pattern)) {
          continue;
        }
        $entry = $this->patternEntry($pattern);
        if ($entry['availability']['available']) {
          $available++;
        }
        else {
          $missing++;
        }
        $entries[$pattern['id']] = $entry;
      }
      $families[$familyId] = [
        'id' => $familyId,
        'anchor' => 'family-' . Html::cleanCssIdentifier($familyId),
        'name' => $this->translate($family, 'name'),
        'summary' => $this->translate($family, 'summary'),
        'global_class' => $family['global_class'],
        'patterns' => $entries,
      ];
    }
    $shapes = [];
    foreach ($this->registry->shapes() as $shape) {
      $shapes[] = [
        'id' => $shape['id'],
        'name' => $this->translate($shape, 'name'),
        'why' => $this->translate($shape, 'why'),
        'class' => $shape['class'],
      ];
    }
    return [
      'meta' => $this->registry->meta(),
      'counts' => [
        'patterns' => $available + $missing,
        'families' => count($families),
        'available' => $available,
        'missing' => $missing,
      ],
      'families' => $families,
      'shapes' => $shapes,
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function cacheTags(): array {
    return array_merge([PatternRegistryInterface::CACHE_TAG], $this->availability->cacheTags());
  }

  /**
   * One pattern's entry.
   *
   * @param array<string, mixed> $pattern
   *   A registry pattern.
   *
   * @return array<string, mixed>
   *   The entry the template prints.
   */
  private function patternEntry(array $pattern): array {
    $readiness = (string) $pattern['readiness'];
    return [
      'id' => $pattern['id'],
      'anchor' => 'pattern-' . Html::cleanCssIdentifier(str_replace('.', '-', $pattern['id'])),
      'name' => $this->translate($pattern, 'name'),
      'tier' => $pattern['tier'],
      'tier_label' => $pattern['tier'] === 'basic' ? $this->t('Basic') : $this->t('Showcase'),
      'summary' => $this->translate($pattern, 'summary'),
      'use_when' => $this->translate($pattern, 'use_when'),
      'avoid_when' => $this->translate($pattern, 'avoid_when'),
      'a11y' => $this->translate($pattern, 'a11y'),
      'stage' => $this->stageItem($pattern),
      'serves' => $this->servesItem($pattern),
      'readiness' => $readiness,
      'readiness_label' => $this->readinessLabel($readiness),
      'classes' => [
        'global' => $pattern['classes']['global'],
        'variant' => $pattern['classes']['variant'] ?? [],
      ],
      'wireframe' => $this->wireframes->build($pattern),
      'availability' => $this->availability->check($pattern),
      'assumes' => $pattern['authoring']['assumes'] ?? [],
      'guarantees' => $pattern['authoring']['guarantees'] ?? [],
      'tree' => $pattern['tree'],
    ];
  }

  /**
   * Translates one registry field, or returns NULL when the pattern lacks it.
   *
   * @param array<string, mixed> $item
   *   A family, pattern or shape.
   * @param string $field
   *   The field name; one of TranslatableFields' lists.
   *
   * @return \Drupal\Core\StringTranslation\TranslatableMarkup|string|null
   *   The translated words, or NULL.
   */
  private function translate(array $item, string $field): TranslatableMarkup|string|null {
    if (!isset($item[$field]) || !is_string($item[$field])) {
      return NULL;
    }
    return $this->translator->translate($item[$field]);
  }

  /**
   * The words for a readiness level.
   *
   * @param string $readiness
   *   One of the registry's readiness levels.
   *
   * @return \Drupal\Core\StringTranslation\TranslatableMarkup
   *   The label.
   */
  private function readinessLabel(string $readiness): TranslatableMarkup {
    return match ($readiness) {
      'ready' => $this->t('Ready'),
      'css' => $this->t('Needs a style recipe'),
      'authoring' => $this->t('Needs authoring support'),
      'pb-change' => $this->t('Needs a Paragraphs Bundles change'),
      default => $this->t('Not verified'),
    };
  }

}
