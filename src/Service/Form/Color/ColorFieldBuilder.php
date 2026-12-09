<?php

declare(strict_types=1);

namespace Drupal\apex\Service\Form\Color;

use Drupal\apex\Service\Form\FieldValueReporter;
use Drupal\apex\Service\Form\Schema\SchemaBoundResolverInterface;
use Drupal\Component\Render\MarkupInterface;

/**
 * Default implementation of the shared APEX color field builder.
 *
 * The browser `pattern` below is the only copy of that string in the suite.
 * It is a client-side hint only (skipped by any non-browser submit), which is
 * why '#element_validate' is part of this contract.
 *
 * @package Drupal\apex\Service\Form\Color
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class ColorFieldBuilder implements ColorFieldBuilderInterface {

  /**
   * The client-side validation hint rendered on every APEX color input.
   *
   * The browser's dialect, not PCRE (an HTML `pattern` is implicitly anchored
   * and takes no delimiters), so it differs from HexColor's PCRE constant:
   * one fact for two engines, each held once.
   */
  private const CLIENT_PATTERN = '^#[a-fA-F0-9]{6}$';

  /**
   * The rendered width of a color input, in characters.
   *
   * Seven characters of value plus room for the picker swatch.
   */
  private const SIZE = 10;

  /**
   * This builder deliberately attaches nothing.
   *
   * The `apex-color-picker` wrapper it emits pairs with the library
   * `apex/admin-color-picker`, which the caller attaches where the form is
   * built (where `$themeName` lives; `apex_table`'s subscriber is the worked
   * example). Attaching here fails `AttachmentCacheMetadataDriftTest`:
   * `docs/architecture/caching.md` § 73-91 requires theme-settings
   * attachments to carry `config:<theme>.settings` and the `theme` context,
   * and this service cannot know the theme name.
   *
   * `PickerLibraryAttachmentDriftTest` is satisfied because the parent names
   * the library in `apex.libraries.yml`; a caller that emits pickers must
   * still attach it.
   */
  // A documentation anchor for the note above; nothing reads it.
  // @phpstan-ignore classConstant.unused
  private const PICKER_LIBRARY_IS_THE_CALLERS = 'apex/admin-color-picker';

  /**
   * Constructs a ColorFieldBuilder.
   *
   * @param \Drupal\apex\Service\Form\Schema\SchemaBoundResolverInterface $schemaBounds
   *   Reads each key's declared length bound from config schema, so no caller
   *   types a '#maxlength' the schema does not also declare.
   */
  public function __construct(
    private readonly SchemaBoundResolverInterface $schemaBounds,
  ) {
  }

  /**
   * {@inheritdoc}
   */
  public function build(
    string|MarkupInterface $label,
    ?string $value,
    string $schemaType = '',
    string $schemaKey = '',
    array $properties = [],
    array $attributes = [],
    array $wrapperAttributes = [],
  ): array {
    $element = [
      '#type' => 'textfield',
      '#title' => $label,
      // An empty value stays empty: a substituted default would hide the
      // theme's own declaration and misreport what the site renders.
      '#default_value' => $value ?? '',
      '#size' => self::SIZE,
      '#attributes' => $this->mergeAttributes(
        [
          'pattern' => self::CLIENT_PATTERN,
          'class' => ['apex-color-input'],
        ],
        $attributes,
      ),
      '#wrapper_attributes' => $this->mergeAttributes(
        [
          'class' => ['apex-color-field__wrapper'],
          'data-drupal-selector' => 'apex-color-picker',
        ],
        $wrapperAttributes,
      ),
      // Server-side half: refuses values the paint path would drop and
      // normalizes core's shorthand forms to the stored form.
      '#element_validate' => [
        [FieldValueReporter::class, 'validateHexColor'],
      ],
    ];

    // Caller properties win (as in the dimension builder).
    $element = $properties + $element;

    // Bound derived from schema; skipped when the caller names no schema key.
    if ($schemaType !== '' && $schemaKey !== '') {
      $element = $this->schemaBounds->applyStringBound(
        $element,
        $schemaType,
        $schemaKey,
      );
    }

    return $element;
  }

  /**
   * Merges caller attributes onto the builder's, combining class lists.
   *
   * A plain `+` would let a caller's 'class' replace the builder's, dropping
   * `apex-color-input` and the picker. Classes are appended; every other
   * attribute is the caller's.
   *
   * @param array<string, mixed> $base
   *   The builder's own attributes.
   * @param array<string, mixed> $extra
   *   The caller's attributes.
   *
   * @return array<string, mixed>
   *   The merged attributes.
   */
  private function mergeAttributes(array $base, array $extra): array {
    if (isset($extra['class'])) {
      $baseClasses = is_array($base['class'] ?? NULL)
        ? $base['class']
        : [];
      $extraClasses = is_array($extra['class'])
        ? $extra['class']
        : [$extra['class']];
      $base['class'] = array_values(array_unique(
        array_merge($baseClasses, $extraClasses),
      ));
      unset($extra['class']);
    }

    return $base + $extra;
  }

}
