<?php

declare(strict_types=1);

namespace Drupal\apex_theme_test_kit\Service\Fixture;

use Drupal\Core\Entity\EntityDisplayRepositoryInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Field\FieldTypePluginManagerInterface;

/**
 * Builds and tears down the theme test fixture.
 *
 * Programmatic rather than `config/install/` because the fixture must adapt to
 * the site: `telephone` and `daterange` may be disabled and `text_with_summary`
 * does not exist on Drupal 12, so a config file naming it would refuse to
 * install there. The builder asks the field type manager what exists and
 * reports what is missing rather than failing.
 *
 * Everything is idempotent: re-running changes nothing and reports what it
 * skipped.
 *
 * @see docs/SCENARIO-MAP.md
 */
final class FixtureBuilder implements FixtureBuilderInterface {

  /**
   * Field definitions: name, type, cardinality, label, label display.
   *
   * The first four rows cover Drupal's four label displays (above, inline,
   * hidden, visually_hidden); the fourth silently breaks screen-reader output
   * while looking correct, so it gets a field of its own.
   *
   * Cardinality -1 means unlimited.
   *
   * @var list<array{0:string,1:string,2:int,3:string,4:string}>
   */
  private const array FIELDS = [
    ['tk_lbl_above', 'string', 1, 'Label: above', 'above'],
    ['tk_lbl_inline', 'string', 1, 'Label: inline', 'inline'],
    ['tk_lbl_hidden', 'string', 1, 'Label: hidden', 'hidden'],
    ['tk_lbl_vishid', 'string', 1, 'Label: visually hidden', 'visually_hidden'],

    ['tk_string', 'string', 1, 'String', 'above'],
    ['tk_string_multi', 'string', 3, 'String, cardinality 3', 'above'],
    ['tk_string_unlim', 'string', -1, 'String, unlimited', 'above'],
    ['tk_string_long', 'string_long', 1, 'String long (plain)', 'above'],
    ['tk_text', 'text', 1, 'Text (formatted)', 'above'],
    ['tk_text_long', 'text_long', 1, 'Body', 'hidden'],

    ['tk_int', 'integer', 1, 'Integer', 'inline'],
    ['tk_decimal', 'decimal', 1, 'Decimal', 'inline'],
    ['tk_float', 'float', 1, 'Float', 'inline'],
    ['tk_bool', 'boolean', 1, 'Boolean', 'inline'],

    ['tk_email', 'email', 1, 'Email', 'above'],
    ['tk_link', 'link', 1, 'Link', 'above'],
    ['tk_link_multi', 'link', 3, 'Link, cardinality 3', 'above'],

    ['tk_date', 'datetime', 1, 'Date', 'inline'],
    ['tk_timestamp', 'timestamp', 1, 'Timestamp', 'inline'],

    ['tk_list_string', 'list_string', 1, 'List (text)', 'above'],
    ['tk_list_int', 'list_integer', 1, 'List (integer)', 'above'],
    ['tk_list_float', 'list_float', 1, 'List (float)', 'above'],

    ['tk_image', 'image', 1, 'Image', 'above'],
    ['tk_image_multi', 'image', -1, 'Image, unlimited', 'above'],
    ['tk_file', 'file', 1, 'File', 'above'],

    ['tk_ref_node', 'entity_reference', 1, 'Reference: node', 'above'],
    ['tk_ref_term', 'entity_reference', -1, 'Reference: terms', 'above'],
    ['tk_ref_user', 'entity_reference', 1, 'Reference: user', 'above'],
    ['tk_ref_broken', 'entity_reference', 1, 'Reference: broken', 'above'],

    ['tk_empty', 'string', 1, 'Always empty', 'above'],

    // Built only where the site provides the type; otherwise the builder
    // reports the skip.
    ['tk_phone', 'telephone', 1, 'Telephone', 'inline'],
    ['tk_daterange', 'daterange', 1, 'Date range', 'inline'],
  ];

  /**
   * Entity-reference targets, keyed by field name.
   *
   * @var array<string, string>
   */
  private const array REF_TARGETS = [
    'tk_ref_node' => 'node',
    'tk_ref_term' => 'taxonomy_term',
    'tk_ref_user' => 'user',
    'tk_ref_broken' => 'node',
  ];

  /**
   * Allowed values for the list fields.
   *
   * The old associative shape works, unlike the one the schema advertises:
   * `field.storage_settings.list_string` declares a sequence of {value, label}
   * mappings, but saving that throws "The configuration property
   * settings.allowed_values.0.label.0 doesn't exist." The same holds on D11
   * and D12, so no version branch is needed.
   *
   * @var array<string, array<int|string, string>>
   */
  private const array ALLOWED_VALUES = [
    'tk_list_string' => [
      'alpha' => 'Alpha',
      'beta' => 'Beta',
      'gamma' => 'Gamma',
    ],
    'tk_list_int' => [
      1 => 'One',
      2 => 'Two',
      3 => 'Three',
    ],
    'tk_list_float' => [
      '0.5' => 'A half',
      '1.5' => 'One and a half',
    ],
  ];

  /**
   * Lines collected during a run, for the caller to print.
   *
   * @var list<string>
   */
  private array $log = [];

  /**
   * Constructs the builder.
   *
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entityTypeManager
   *   The entity type manager.
   * @param \Drupal\Core\Entity\EntityDisplayRepositoryInterface $displayRepository
   *   The entity display repository.
   * @param \Drupal\Core\Field\FieldTypePluginManagerInterface $fieldTypeManager
   *   The field type plugin manager.
   */
  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly EntityDisplayRepositoryInterface $displayRepository,
    private readonly FieldTypePluginManagerInterface $fieldTypeManager,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function takeLog(): array {
    $log = $this->log;
    $this->log = [];
    return $log;
  }

  /**
   * Records a line for the caller to print.
   *
   * @param string $line
   *   The line.
   */
  private function say(string $line): void {
    $this->log[] = $line;
  }

  /**
   * {@inheritdoc}
   */
  public function buildTaxonomy(): array {
    $vocabularies = $this->entityTypeManager
      ->getStorage('taxonomy_vocabulary');
    if ($vocabularies->load(self::VOCABULARY) === NULL) {
      $vocabularies->create([
        'vid' => self::VOCABULARY,
        'name' => 'TK Topics',
        'description' => 'Hierarchical vocabulary for the theme test kit.',
      ])->save();
      $this->say('created vocabulary ' . self::VOCABULARY);
    }
    else {
      $this->say('vocabulary ' . self::VOCABULARY . ' already present');
    }

    $tree = [
      'Root one' => [
        'Child one A' => ['Grandchild one A1'],
        'Child one B' => [],
      ],
      'Root two' => ['Child two A' => []],
    ];

    $ids = [];
    // $tree is a literal with string keys this method wrote, so the scalar
    // gate would be dead code (as in
    // apex_table/src/Service/Table/TableStyleBuilder.php:139).
    // phpcs:ignore Apex.Arrays.RecursiveDomainGuard.MissingScalarGate
    foreach ($tree as $root => $children) {
      $rootId = $this->ensureTerm($root, 0, $ids);
      // Same literal $tree, one level down.
      // phpcs:ignore Apex.Arrays.RecursiveDomainGuard.MissingScalarGate
      foreach ($children as $child => $grandchildren) {
        $childId = $this->ensureTerm($child, $rootId, $ids);
        foreach ($grandchildren as $grandchild) {
          $this->ensureTerm($grandchild, $childId, $ids);
        }
      }
    }
    $this->say(sprintf('taxonomy: %d terms, 3 levels', count($ids)));

    return $ids;
  }

  /**
   * Creates a term once, and records its id.
   *
   * @param string $name
   *   The term name.
   * @param int $parent
   *   The parent term id, or 0 for a root term.
   * @param array<string, int> $ids
   *   Collected term ids, by name. Passed by reference.
   *
   * @return int
   *   The term id.
   */
  private function ensureTerm(string $name, int $parent, array &$ids): int {
    $storage = $this->entityTypeManager->getStorage('taxonomy_term');
    $existing = $storage->loadByProperties([
      'vid' => self::VOCABULARY,
      'name' => $name,
    ]);
    if ($existing !== []) {
      $term = reset($existing);
    }
    else {
      $term = $storage->create([
        'vid' => self::VOCABULARY,
        'name' => $name,
        'parent' => [$parent],
        'description' => [
          'value' => '<p>Description for <strong>' . $name . '</strong>.</p>',
          'format' => $this->defaultFormat(),
        ],
      ]);
      $term->save();
    }
    $ids[$name] = (int) $term->id();

    return (int) $term->id();
  }

  /**
   * {@inheritdoc}
   */
  public function buildContentType(): void {
    $storage = $this->entityTypeManager->getStorage('node_type');
    if ($storage->load(self::BUNDLE) !== NULL) {
      $this->say('content type ' . self::BUNDLE . ' already present');
      return;
    }
    $storage->create([
      'type' => self::BUNDLE,
      'name' => 'TK Kitchen Sink',
      'description' => 'Every field type, cardinality and label display the site supports.',
      'new_revision' => TRUE,
      'display_submitted' => TRUE,
    ])->save();
    $this->say('created content type ' . self::BUNDLE);
  }

  /**
   * {@inheritdoc}
   */
  public function buildFields(): array {
    $available = $this->fieldTypeManager->getDefinitions();
    $storageStorage = $this->entityTypeManager
      ->getStorage('field_storage_config');
    $fieldStorage = $this->entityTypeManager->getStorage('field_config');

    $built = [];
    $skipped = [];

    foreach (self::FIELDS as $definition) {
      [$name, $type, $cardinality, $label] = $definition;

      if (!isset($available[$type])) {
        $skipped[$name] = sprintf(
          'field type "%s" is not available on this site',
          $type
        );
        continue;
      }

      $storage = $storageStorage->load('node.' . $name);
      if ($storage === NULL) {
        $storage = $storageStorage->create([
          'field_name' => $name,
          'entity_type' => 'node',
          'type' => $type,
          'cardinality' => $cardinality,
          'settings' => $this->storageSettings($name),
        ]);
        $storage->save();
      }

      $instanceId = 'node.' . self::BUNDLE . '.' . $name;
      if ($fieldStorage->load($instanceId) === NULL) {
        $fieldStorage->create([
          'field_storage' => $storage,
          'bundle' => self::BUNDLE,
          'label' => $label,
          'required' => FALSE,
          'settings' => $this->instanceSettings($name),
          'description' => 'Scenario field. See docs/SCENARIO-MAP.md.',
        ])->save();
      }

      $built[] = $name;
    }

    $this->say(sprintf(
      'fields: %d built, %d skipped',
      count($built),
      count($skipped)
    ));
    // $skipped's keys are field names taken from self::FIELDS, a class
    // constant of literals (see the loop above that fills it).
    // phpcs:ignore Apex.Arrays.RecursiveDomainGuard.MissingScalarGate
    foreach ($skipped as $name => $reason) {
      $this->say('  skipped ' . $name . ' -- ' . $reason);
    }

    return ['built' => $built, 'skipped' => $skipped];
  }

  /**
   * Returns the storage settings for a field.
   *
   * @param string $name
   *   The field name.
   *
   * @return array<string, mixed>
   *   The settings.
   */
  private function storageSettings(string $name): array {
    $settings = [];
    if (isset(self::REF_TARGETS[$name])) {
      $settings['target_type'] = self::REF_TARGETS[$name];
    }
    if (isset(self::ALLOWED_VALUES[$name])) {
      $settings['allowed_values'] = self::ALLOWED_VALUES[$name];
    }

    return $settings;
  }

  /**
   * Returns the instance settings for a field.
   *
   * @param string $name
   *   The field name.
   *
   * @return array<string, mixed>
   *   The settings.
   */
  private function instanceSettings(string $name): array {
    if ($name === 'tk_ref_term') {
      return [
        'handler' => 'default:taxonomy_term',
        'handler_settings' => [
          'target_bundles' => [self::VOCABULARY => self::VOCABULARY],
          'auto_create' => FALSE,
        ],
      ];
    }
    if ((self::REF_TARGETS[$name] ?? NULL) === 'node') {
      return [
        'handler' => 'default:node',
        'handler_settings' => [
          'target_bundles' => [self::BUNDLE => self::BUNDLE],
        ],
      ];
    }

    return [];
  }

  /**
   * {@inheritdoc}
   */
  public function buildDisplays(array $fields): void {
    $labels = [];
    foreach (self::FIELDS as $definition) {
      $labels[$definition[0]] = $definition[4];
    }

    $form = $this->displayRepository
      ->getFormDisplay('node', self::BUNDLE, 'default');
    $weight = 0;
    foreach ($fields as $name) {
      $form->setComponent($name, ['weight' => $weight++]);
    }
    $form->save();

    $view = $this->displayRepository
      ->getViewDisplay('node', self::BUNDLE, 'default');
    $weight = 0;
    foreach ($fields as $name) {
      $view->setComponent($name, [
        'label' => $labels[$name] ?? 'above',
        'weight' => $weight++,
      ]);
    }
    $view->save();

    // A small teaser, so one inheriting the default display's styling reads as
    // a bug.
    $teaser = $this->displayRepository
      ->getViewDisplay('node', self::BUNDLE, 'teaser');
    foreach ($fields as $name) {
      $teaser->removeComponent($name);
    }
    $wanted = ['tk_image', 'tk_text_long', 'tk_list_string'];
    $teaserFields = array_values(array_intersect($wanted, $fields));
    $weight = 0;
    foreach ($teaserFields as $name) {
      $teaser->setComponent($name, [
        'label' => 'hidden',
        'weight' => $weight++,
      ]);
    }
    $teaser->save();

    $this->say(sprintf(
      'displays: form + default (%d fields) + teaser (%d fields)',
      count($fields),
      count($teaserFields)
    ));
  }

  /**
   * {@inheritdoc}
   */
  public function defaultFormat(): string {
    $storage = $this->entityTypeManager->getStorage('filter_format');
    $candidates = ['full_html', 'basic_html', 'restricted_html', 'plain_text'];
    foreach ($candidates as $candidate) {
      if ($storage->load($candidate) !== NULL) {
        return $candidate;
      }
    }

    return 'plain_text';
  }

  /**
   * {@inheritdoc}
   */
  public function deleteContent(): int {
    $storage = $this->entityTypeManager->getStorage('node');
    $ids = $storage->getQuery()
      ->accessCheck(FALSE)
      ->condition('type', self::BUNDLE)
      ->execute();
    if ($ids === []) {
      $this->say('no ' . self::BUNDLE . ' nodes to delete');
      return 0;
    }
    $storage->delete($storage->loadMultiple($ids));
    $this->say(sprintf(
      'deleted %d %s nodes',
      count($ids),
      self::BUNDLE
    ));

    return count($ids);
  }

}
