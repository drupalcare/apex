<?php

declare(strict_types=1);

namespace Drupal\apex_patterns\Service\Element;

use Drupal\apex_patterns\Service\Registry\PatternRegistryInterface;
use Drupal\apex_patterns\Service\Sample\SampleContentInterface;
use Drupal\apex_patterns\Service\Translation\PatternTranslatorInterface;
use Drupal\Component\Datetime\TimeInterface;
use Drupal\Component\Utility\Html;
use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Datetime\DateFormatterInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Render\Markup;
use Drupal\Core\Template\Attribute;
use Drupal\Core\Url;
use Drupal\filter\FilterFormatInterface;
use Drupal\filter\Plugin\FilterBase;

/**
 * Builds the library samples of tag and element components.
 *
 * Every word comes from the sample content service. Form elements are built
 * outside any form, with ids from a counter so two samples never share one.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class ElementSampleBuilder implements ElementSampleBuilderInterface {

  /**
   * Counter for the unique ids of sample form elements.
   */
  private int $idCounter = 0;

  /**
   * Constructs the builder.
   *
   * @param \Drupal\apex_patterns\Service\Registry\PatternRegistryInterface $registry
   *   The shipped registry (the button family class).
   * @param \Drupal\apex_patterns\Service\Sample\SampleContentInterface $sampleContent
   *   The sample words.
   * @param \Drupal\apex_patterns\Service\Translation\PatternTranslatorInterface $translator
   *   Turns a registry string into the visitor's language.
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entityTypeManager
   *   Gives the text formats.
   * @param \Drupal\Core\Datetime\DateFormatterInterface $dateFormatter
   *   Formats today's date.
   * @param \Drupal\Component\Datetime\TimeInterface $time
   *   The request time.
   */
  public function __construct(
    private readonly PatternRegistryInterface $registry,
    private readonly SampleContentInterface $sampleContent,
    private readonly PatternTranslatorInterface $translator,
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly DateFormatterInterface $dateFormatter,
    private readonly TimeInterface $time,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function tagSample(array $component, array $classes, ?string $variant, CacheableMetadata $cache): ?array {
    $family = (string) ($component['family'] ?? '');
    $tag = (string) ($component['tag'] ?? '');
    $attributes = ['class' => $classes];
    $word = fn (string $kind): string => $this->sampleContent->word($kind);

    if ($family === 'button-group') {
      return $this->composite('div', $attributes, [
        $this->sampleButton($word('link-label'), $this->buttonClasses('primary')),
        $this->sampleButton($word('link-label'), $this->buttonClasses('secondary')),
      ]);
    }
    if ($family === 'footer') {
      $links = [];
      for ($i = 0; $i < 3; $i++) {
        $links[] = $this->composite('li', [], [$this->link($word('link-label'), [])]);
      }
      return $this->composite('div', $attributes, [
        $this->leaf('p', [], $word('body-short')),
        $this->composite('ul', [], $links),
      ]);
    }
    if ($family === 'toast') {
      // The container holds the toast: the outer class is the container's.
      $given = array_values(array_map('strval', (array) ($component['classes'] ?? [])));
      $outer = [(string) end($given)];
      $inner = array_values(array_diff($classes, $outer));
      return $this->composite('div', ['class' => $outer], [
        $this->composite('div', ['class' => $inner], [$this->leaf('p', [], $word('body-short'))]),
      ]);
    }
    if ($family === 'kicker') {
      return $this->leaf('p', $attributes, $word('kicker'));
    }
    if ($family === 'lead') {
      return $this->leaf('p', $attributes, $word('body-short'));
    }

    return match ($tag) {
      'h1', 'h2', 'h3', 'h4', 'h5', 'h6' => $this->leaf(
        ($variant !== NULL && preg_match('/^h[1-6]$/', $variant) === 1) ? $variant : $tag,
        $attributes,
        $word('title'),
      ),
      'p' => $this->leaf('p', $attributes, $word('body-short')),
      'blockquote' => $this->composite('blockquote', $attributes, [
        $this->leaf('p', [], $word('quote')),
        $this->leaf('cite', [], $word('attribution')),
      ]),
      'ul' => $this->listSample($variant, $attributes, $word),
      'code' => $this->codeSample($variant, $attributes),
      'time' => $this->timeSample($attributes, $cache),
      'span' => $this->leaf('span', $attributes, $word('item-name')),
      'a' => $this->leaf('a', $attributes + ['href' => '#main-content'], $word('link-label')),
      'hr' => ['#type' => 'html_tag', '#tag' => 'hr', '#attributes' => $attributes],
      'progress' => $this->leaf('progress', $attributes + ['value' => 60, 'max' => 100], '60%'),
      default => NULL,
    };
  }

  /**
   * {@inheritdoc}
   */
  public function elementSample(array $component, array $classes, ?string $variant, CacheableMetadata $cache): ?array {
    $element = (string) ($component['element'] ?? '');
    $isField = ($component['family'] ?? '') === 'field';
    $word = fn (string $kind): string => $this->sampleContent->word($kind);
    $classKey = $isField ? '#wrapper_attributes' : '#attributes';

    return match ($element) {
      'button' => $this->sampleButton($word('link-label'), $classes),
      'link' => $this->link($word('link-label'), $classes),
      'textfield', 'email', 'tel', 'textarea', 'file', 'date' => $this->field($element, $word('item-name'), $classes, $classKey),
      'select' => $this->selectSample($classes, $classKey, $word),
      'checkbox' => $this->field('checkbox', $word('item-name'), $classes, $classKey) + ['#return_value' => 1],
      'radio' => $this->radioSample($classes, $classKey, $word),
      'fieldset' => $this->fieldset($classes, $word),
      'actions' => ['#type' => 'actions', '#attributes' => ['class' => $classes]] + $this->sampleActions($word),
      // Never a real form: a container that holds a fieldset and actions.
      'form' => $this->composite('div', ['class' => $classes, 'data-apex-patterns-sample' => 'form'], [
        $this->fieldset([], $word),
        ['#type' => 'actions'] + $this->sampleActions($word),
      ]),
      'table' => $this->tableSample($classes, $word),
      'status_messages' => $this->statusMessagesSample($classes, $variant, $word),
      'processed_text' => $this->processedTextSample($classes, $cache, $word),
      default => NULL,
    };
  }

  /**
   * {@inheritdoc}
   */
  public function leaf(string $tag, array $attributes, string $text): array {
    return [
      '#type' => 'html_tag',
      '#tag' => $tag,
      '#value' => Markup::create(Html::escape($text)),
      '#attributes' => $attributes,
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function composite(string $tag, array $attributes, array $children): array {
    assert(preg_match('/^[a-z][a-z0-9]*$/', $tag) === 1);
    $build = [
      '#prefix' => Markup::create('<' . $tag . new Attribute($attributes) . '>'),
      '#suffix' => Markup::create('</' . $tag . '>'),
    ];
    foreach ($children as $child) {
      $build[] = $child;
    }
    return $build;
  }

  /**
   * A list of three items; the numbered variant is an ordered list.
   *
   * @param string|null $variant
   *   The variant slug, or NULL.
   * @param array<string, mixed> $attributes
   *   The attributes.
   * @param callable $word
   *   Gives a sample word of a kind.
   *
   * @return array<string, mixed>
   *   A render array.
   */
  private function listSample(?string $variant, array $attributes, callable $word): array {
    $items = [];
    for ($i = 0; $i < 3; $i++) {
      $items[] = $this->leaf('li', [], $word('item-name'));
    }
    return $this->composite($variant === 'numbered' ? 'ol' : 'ul', $attributes, $items);
  }

  /**
   * A fixed code sample: code is not prose, so it is not translated.
   *
   * @param string|null $variant
   *   The variant slug: "block", "kbd" or NULL.
   * @param array<string, mixed> $attributes
   *   The attributes.
   *
   * @return array<string, mixed>
   *   A render array.
   */
  private function codeSample(?string $variant, array $attributes): array {
    return match ($variant) {
      'block' => $this->composite('pre', $attributes, [$this->leaf('code', [], "\$total = 2 + 2;\necho \$total;")]),
      'kbd' => $this->leaf('kbd', $attributes, 'Ctrl'),
      default => $this->leaf('code', $attributes, "\$total = 2 + 2;"),
    };
  }

  /**
   * Today's date in a time element, cached per timezone for an hour.
   *
   * @param array<string, mixed> $attributes
   *   The attributes.
   * @param \Drupal\Core\Cache\CacheableMetadata $cache
   *   Collects cache metadata.
   *
   * @return array<string, mixed>
   *   A render array.
   */
  private function timeSample(array $attributes, CacheableMetadata $cache): array {
    $now = $this->time->getRequestTime();
    $cache->addCacheContexts(['timezone']);
    $cache->setCacheMaxAge(3600);
    return $this->leaf('time', $attributes + ['datetime' => $this->dateFormatter->format($now, 'custom', 'Y-m-d')], $this->dateFormatter->format($now, 'medium'));
  }

  /**
   * A select element with three options.
   *
   * @param list<string> $classes
   *   The classes to apply.
   * @param string $classKey
   *   Where the classes go: #attributes or #wrapper_attributes.
   * @param callable $word
   *   Gives a sample word of a kind.
   *
   * @return array<string, mixed>
   *   A render array.
   */
  private function selectSample(array $classes, string $classKey, callable $word): array {
    $options = [];
    for ($i = 0; $i < 3; $i++) {
      $name = $word('item-name');
      $options[$name] = $name;
    }
    return $this->field('select', $word('item-name'), $classes, $classKey) + ['#options' => $options];
  }

  /**
   * A group of three radios that share one name.
   *
   * @param list<string> $classes
   *   The classes to apply.
   * @param string $classKey
   *   Where the classes go: #attributes or #wrapper_attributes.
   * @param callable $word
   *   Gives a sample word of a kind.
   *
   * @return array<string, mixed>
   *   A render array.
   */
  private function radioSample(array $classes, string $classKey, callable $word): array {
    $group = $this->composite('div', [], []);
    $name = 'apex-patterns-sample-radio-' . ++$this->idCounter;
    for ($i = 0; $i < 3; $i++) {
      $radio = $this->field('radio', $word('item-name'), $classes, $classKey);
      $radio['#return_value'] = $i;
      $radio['#name'] = $name;
      $radio['#value'] = FALSE;
      $group[] = $radio;
    }
    return $group;
  }

  /**
   * A table of three rows under a three-cell header.
   *
   * @param list<string> $classes
   *   The classes to apply.
   * @param callable $word
   *   Gives a sample word of a kind.
   *
   * @return array<string, mixed>
   *   A render array.
   */
  private function tableSample(array $classes, callable $word): array {
    $header = [$word('item-name'), $word('item-name'), $word('item-name')];
    $rows = [];
    for ($r = 0; $r < 3; $r++) {
      $rows[] = [$word('item-name'), $word('item-name'), $word('item-name')];
    }
    return ['#type' => 'table', '#header' => $header, '#rows' => $rows, '#attributes' => ['class' => $classes]];
  }

  /**
   * Status messages of one type, or of all three.
   *
   * @param list<string> $classes
   *   The classes to apply.
   * @param string|null $variant
   *   The variant slug: a message type, or NULL for all three.
   * @param callable $word
   *   Gives a sample word of a kind.
   *
   * @return array<string, mixed>
   *   A render array.
   */
  private function statusMessagesSample(array $classes, ?string $variant, callable $word): array {
    $types = in_array($variant, ['status', 'warning', 'error'], TRUE) ? [$variant] : ['status', 'warning', 'error'];
    $messages = [];
    foreach ($types as $type) {
      $messages[$type][] = Markup::create(Html::escape($word('body-short')));
    }
    return $this->composite('div', ['class' => $classes], [
      [
        // The element's own theme call: #type status_messages ignores a
        // given list and prints the session's messages.
        '#theme' => 'status_messages',
        '#message_list' => $messages,
        '#status_headings' => [
          'status' => $this->translator->translate('Status'),
          'warning' => $this->translator->translate('Warning'),
          'error' => $this->translator->translate('Error'),
        ],
      ],
    ]);
  }

  /**
   * Processed text in basic_html when it filters HTML, else plain text.
   *
   * @param list<string> $classes
   *   The classes to apply.
   * @param \Drupal\Core\Cache\CacheableMetadata $cache
   *   Collects cache metadata.
   * @param callable $word
   *   Gives a sample word of a kind.
   *
   * @return array<string, mixed>
   *   A render array.
   */
  private function processedTextSample(array $classes, CacheableMetadata $cache, callable $word): array {
    $format = $this->entityTypeManager->getStorage('filter_format')->load('basic_html');
    $build = ['#type' => 'processed_text', '#text' => $word('body-medium'), '#format' => 'plain_text'];
    $htmlFilter = $format instanceof FilterFormatInterface ? $format->filters('filter_html') : NULL;
    if ($format instanceof FilterFormatInterface && $htmlFilter instanceof FilterBase && $htmlFilter->status) {
      $build['#format'] = $format->id();
      $cache->addCacheableDependency($format);
    }
    return $this->composite('div', ['class' => $classes], [$build]);
  }

  /**
   * Classes of a sample button of one kind.
   *
   * @param string $kind
   *   The button modifier, for example "primary".
   *
   * @return list<string>
   *   The family class and its modifier.
   */
  private function buttonClasses(string $kind): array {
    $global = (string) ($this->registry->families()['button']['global_class'] ?? '');
    return $global === '' ? [] : [$global, $global . '--' . $kind];
  }

  /**
   * A button element that does not submit anything.
   *
   * @param string $label
   *   The button text.
   * @param list<string> $classes
   *   The classes to apply.
   *
   * @return array<string, mixed>
   *   A render array.
   */
  private function sampleButton(string $label, array $classes): array {
    // A plain button element, because #type button always renders
    // type="submit".
    return $this->leaf('button', ['type' => 'button', 'class' => $classes], $label);
  }

  /**
   * A link element that goes nowhere.
   *
   * @param string $title
   *   The link text.
   * @param list<string> $classes
   *   The classes to apply.
   *
   * @return array<string, mixed>
   *   A render array.
   */
  private function link(string $title, array $classes): array {
    return [
      '#type' => 'link',
      '#title' => $title,
      '#url' => Url::fromRoute('<none>'),
      '#attributes' => ['class' => $classes],
    ];
  }

  /**
   * One form element outside any form.
   *
   * @param string $type
   *   The element #type.
   * @param string $title
   *   The label.
   * @param list<string> $classes
   *   The classes to apply.
   * @param string $classKey
   *   Where the classes go: #attributes or #wrapper_attributes.
   *
   * @return array<string, mixed>
   *   A render array.
   */
  private function field(string $type, string $title, array $classes, string $classKey): array {
    $id = 'apex-patterns-sample-' . ++$this->idCounter;
    $build = [
      '#type' => $type,
      '#title' => $title,
      '#id' => $id,
      '#disabled' => FALSE,
      '#attributes' => ['id' => $id],
      $classKey => ['class' => $classes],
    ];
    if ($type === 'textarea') {
      // The textarea template reads #value, which a form would have set.
      $build['#value'] = '';
    }
    return $build;
  }

  /**
   * A fieldset with two text fields.
   *
   * @param list<string> $classes
   *   The classes to apply.
   * @param callable $word
   *   Gives a sample word of a kind.
   *
   * @return array<string, mixed>
   *   A render array.
   */
  private function fieldset(array $classes, callable $word): array {
    return [
      '#type' => 'fieldset',
      '#title' => $word('title'),
      '#attributes' => ['class' => $classes],
      'first' => $this->field('textfield', $word('item-name'), [], '#wrapper_attributes'),
      'second' => $this->field('textfield', $word('item-name'), [], '#wrapper_attributes'),
    ];
  }

  /**
   * Two buttons for an actions element.
   *
   * @param callable $word
   *   Gives a sample word of a kind.
   *
   * @return array<string, mixed>
   *   Two child render arrays.
   */
  private function sampleActions(callable $word): array {
    return [
      'primary' => $this->sampleButton($word('link-label'), $this->buttonClasses('primary')),
      'secondary' => $this->sampleButton($word('link-label'), $this->buttonClasses('secondary')),
    ];
  }

}
