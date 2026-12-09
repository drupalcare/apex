<?php

declare(strict_types=1);

namespace Drupal\apex_patterns\Ai;

use Drupal\apex_patterns\Service\Tree\PatternContentSourceInterface;
use Drupal\Component\Utility\Html;
use Drupal\Core\Field\FieldDefinitionInterface;

/**
 * Fills a pattern's text fields with the model's words, in walk order.
 *
 * PatternSectionSource::plan() listed the text places in the order the tree
 * builder fills them, and the model answered one text per place; each text
 * field the builder asks for takes the next one. Pictures, links and any
 * place the model left empty come from the insert source (the samples).
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class AiTextContentSource implements PatternContentSourceInterface {

  /**
   * Constructs the source.
   *
   * @param \Drupal\apex_patterns\Service\Tree\PatternContentSourceInterface $fallback
   *   The insert source for the host: pictures, links, missing words.
   * @param list<string> $texts
   *   The model's words, one per text place, in walk order.
   */
  public function __construct(
    private readonly PatternContentSourceInterface $fallback,
    private array $texts,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function value(FieldDefinitionInterface $definition, string $hint): mixed {
    if (!PatternSectionSource::isText($definition)) {
      return $this->fallback->value($definition, $hint);
    }
    $text = (string) array_shift($this->texts);
    if ($text === '') {
      return $this->fallback->value($definition, $hint);
    }
    if (!PatternSectionSource::isFormatted($definition)) {
      return $text;
    }
    // A formatted field keeps the sample's format. The samples use
    // plain_text, which escapes markup, so the words go in as they are; an
    // HTML format gets them as one escaped paragraph.
    $sample = $this->fallback->value($definition, $hint);
    $format = is_array($sample) ? ($sample['format'] ?? $sample[0]['format'] ?? NULL) : NULL;
    if ($format === NULL || $format === 'plain_text') {
      return ['value' => $text, 'format' => $format ?? 'plain_text'];
    }
    return ['value' => '<p>' . Html::escape($text) . '</p>', 'format' => $format];
  }

  /**
   * {@inheritdoc}
   */
  public function langcode(): ?string {
    return $this->fallback->langcode();
  }

  /**
   * {@inheritdoc}
   */
  public function reset(): void {
    $this->fallback->reset();
  }

  /**
   * {@inheritdoc}
   */
  public function messages(): array {
    return $this->fallback->messages();
  }

}
