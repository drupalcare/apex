<?php

declare(strict_types=1);

namespace Drupal\apex_schemes;

use Drupal\Core\Cache\CacheableMetadata;
use Drupal\apex_schemes\Service\ColorScheme\GroundSetOptionsInterface;
use Drupal\apex_schemes\Service\ColorScheme\SchemeModeOptionsInterface;
use Drupal\Core\Config\Entity\ConfigEntityListBuilder;
use Drupal\Core\Datetime\DateFormatterInterface;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Entity\EntityStorageInterface;
use Drupal\Core\Entity\EntityTypeInterface;
use Drupal\Core\Link;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\Url;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Provides a listing of color schemes.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class ColorSchemeListBuilder extends ConfigEntityListBuilder {

  /**
   * The date formatter service.
   *
   * @var \Drupal\Core\Datetime\DateFormatterInterface
   */
  protected DateFormatterInterface $dateFormatter;

  /**
   * Constructs a new ColorSchemeListBuilder object.
   *
   * @param \Drupal\Core\Entity\EntityTypeInterface $entity_type
   *   The entity type definition.
   * @param \Drupal\Core\Entity\EntityStorageInterface $storage
   *   The entity storage class.
   * @param \Drupal\Core\Datetime\DateFormatterInterface $dateFormatter
   *   The date formatter service.
   * @param \Drupal\apex_schemes\Service\ColorScheme\SchemeModeOptionsInterface $modeOptions
   *   Supplies the page-mode labels, shared with the forms that set it.
   * @param \Drupal\apex_schemes\Service\ColorScheme\GroundSetOptionsInterface $groundSetOptions
   *   Supplies the Region backgrounds labels, likewise.
   */
  public function __construct(
    EntityTypeInterface $entity_type,
    EntityStorageInterface $storage,
    DateFormatterInterface $dateFormatter,
    private readonly SchemeModeOptionsInterface $modeOptions,
    private readonly GroundSetOptionsInterface $groundSetOptions,
  ) {
    parent::__construct($entity_type, $storage);
    $this->dateFormatter = $dateFormatter;
  }

  /**
   * {@inheritdoc}
   */
  public static function createInstance(
    ContainerInterface $container,
    EntityTypeInterface $entity_type,
  ): static {
    return new static(
      $entity_type,
      $container->get('entity_type.manager')
        ->getStorage($entity_type->id()),
      $container->get('date.formatter'),
      $container->get(SchemeModeOptionsInterface::class),
      $container->get(GroundSetOptionsInterface::class),
    );
  }

  /**
   * {@inheritdoc}
   *
   * @return array<string, mixed>
   *   The table header, keyed by column name.
   */
  public function buildHeader(): array {
    $header['label'] = $this->t('Name');
    // "Notes" matches ColorSchemeEditForm's "Scheme notes"; the stored key
    // stays `description`.
    $header['description'] = $this->t('Notes');
    // A custom scheme's mode and ground set are fixed at creation, so this
    // table is where they can be seen without opening it.
    $header['scheme_mode'] = $this->t('Page mode');
    $header['ground_set'] = $this->t('Region backgrounds');
    $header['created_by'] = $this->t('Created By');
    $header['status'] = $this->t('Status');
    $header['changed'] = $this->t('Last Updated');
    return $header + parent::buildHeader();
  }

  /**
   * {@inheritdoc}
   *
   * @return array<string, mixed>
   *   The table row, keyed by column name.
   */
  public function buildRow(EntityInterface $entity): array {
    /** @var \Drupal\apex_schemes\ColorSchemeInterface $entity */

    $row['label'] = $entity->label() ?? '';
    $row['description'] = $this->truncateDescription(
      $entity->getDescription() ?? '',
    );
    $row['scheme_mode'] = $this->modeLabel($entity->getSchemeMode());
    $row['ground_set'] = $this->groundSetLabel(
      $entity->getGroundSet()->value,
    );
    $row['created_by'] = $this->getCreatedByLabel($entity);
    $row['status'] = $entity->status()
      ? $this->t('Enabled')
      : $this->t('Disabled');

    $changed = $entity->getChangedTime();
    $row['changed'] = $changed > 0
      ? $this->dateFormatter->format($changed, 'short')
      : $this->t('Never');

    return $row + parent::buildRow($entity);
  }

  /**
   * Gets the "Created By" label for display.
   *
   * @param \Drupal\apex_schemes\ColorSchemeInterface $entity
   *   The color scheme entity.
   *
   * @return \Drupal\Core\StringTranslation\TranslatableMarkup
   *   The formatted "Created By" label.
   */
  protected function getCreatedByLabel(
    ColorSchemeInterface $entity,
  ): TranslatableMarkup {
    $method = $entity->getGenerationMethod();

    if ($method === 'scheme_engine') {
      return $this->t('APEX Scheme Engine');
    }

    if ($method === 'ai') {
      return match ($entity->getAiProvider()) {
        'claude' => $this->t('Claude AI'),
        'openai' => $this->t('ChatGPT'),
        default => $this->t('AI'),
      };
    }

    $harmonyType = $entity->getHarmonyType();
    if ($harmonyType) {
      $labels = [
        'complementary' => $this->t('JavaScript (Complementary)'),
        'analogous' => $this->t('JavaScript (Analogous)'),
        'triadic' => $this->t('JavaScript (Triadic)'),
        'split_complementary' => $this->t('JavaScript (Split Complementary)'),
        'tetradic' => $this->t('JavaScript (Tetradic)'),
        'monochromatic' => $this->t('JavaScript (Monochromatic)'),
      ];
      return $labels[$harmonyType] ?? $this->t('JavaScript');
    }

    return $this->t('JavaScript');
  }

  /**
   * {@inheritdoc}
   *
   * @return array<string, array<string, mixed>>
   *   Operation link data, keyed by operation name.
   */
  public function getDefaultOperations(
    EntityInterface $entity,
    ?CacheableMetadata $cacheability = NULL,
  ): array {
    // Declared for real where core still has it commented out: PHP permits
    // an override to add an optional parameter, so this is compatible now
    // and stays correct when core enables it.
    $cacheability ??= new CacheableMetadata();
    $operations = parent::getDefaultOperations($entity, $cacheability);

    if (isset($operations['edit'])) {
      $operations['edit']['weight'] = 0;
    }

    if (isset($operations['delete'])) {
      $operations['delete']['weight'] = 100;
    }

    return $operations;
  }

  /**
   * {@inheritdoc}
   *
   * @return array<string, mixed>
   *   The render array for the entity list.
   */
  public function render(): array {
    $build = parent::render();

    if (empty($this->load())) {
      $build['empty'] = [
        '#type' => 'inline_template',
        '#template' => '<p>{{ message }}</p>',
        '#context' => [
          // Built from the route, not a hardcoded path.
          'message' => $this->t('No color schemes have been created yet. @link.', [
            '@link' => Link::fromTextAndUrl(
              $this->t('Create your first color scheme'),
              Url::fromRoute('entity.color_scheme.add_form'),
            )->toString(),
          ]),
        ],
      ];
    }

    return $build;
  }

  /**
   * Truncates a description for table display.
   *
   * @param string $description
   *   The full description.
   *
   * @return string
   *   The truncated description.
   */
  protected function truncateDescription(string $description): string {
    if (empty($description)) {
      return '';
    }

    $maxLength = 80;
    if (mb_strlen($description) <= $maxLength) {
      return $description;
    }

    return mb_substr($description, 0, $maxLength) . '...';
  }

  /**
   * The page mode's label, shortened to fit a table cell.
   *
   * @param string $mode
   *   The stored mode.
   *
   * @return string
   *   A human label, or the raw value if the option list has no entry.
   */
  private function modeLabel(string $mode): string {
    return $this->shortLabel($this->modeOptions->options(), $mode);
  }

  /**
   * The ground set's label, shortened to fit a table cell.
   *
   * @param string $groundSet
   *   The stored ground set.
   *
   * @return string
   *   A human label, or the raw value if the option list has no entry.
   */
  private function groundSetLabel(string $groundSet): string {
    return $this->shortLabel($this->groundSetOptions->options(), $groundSet);
  }

  /**
   * The head of a shared option label.
   *
   * The form labels carry an explanatory clause ("Neutral - paper and
   * near-black, ...") too long for a table cell. Cutting at it keeps one
   * source for the word itself.
   *
   * @param array<string, \Drupal\Core\StringTranslation\TranslatableMarkup> $options
   *   The shared option list.
   * @param string $value
   *   The stored value to look up.
   *
   * @return string
   *   The label up to its first explanatory clause.
   */
  private function shortLabel(array $options, string $value): string {
    if (!isset($options[$value])) {
      return $value;
    }

    $label = (string) $options[$value];
    foreach ([' - ', ' ('] as $cut) {
      $at = strpos($label, $cut);
      if ($at !== FALSE) {
        $label = substr($label, 0, $at);
      }
    }

    return $label;
  }

}
