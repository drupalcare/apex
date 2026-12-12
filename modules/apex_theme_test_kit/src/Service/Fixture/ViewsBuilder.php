<?php

declare(strict_types=1);

namespace Drupal\apex_theme_test_kit\Service\Fixture;

use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Extension\ModuleHandlerInterface;

/**
 * Creates the views a theme sweep needs.
 *
 * Five views, each isolating one thing a theme has to style:
 *
 *   tk_table    a table, with the sticky header switched ON
 *   tk_grid     a grid with an uneven final row
 *   tk_list     an unformatted list, the plainest row wrapper there is
 *   tk_filters  every core exposed filter type on one form
 *   tk_bef      the same filters through Better Exposed Filters
 *
 * All five declare a no-results area, the least-themed part of Views output.
 *
 * @see docs/SCENARIO-MAP.md
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class ViewsBuilder implements ViewsBuilderInterface {

  /**
   * The page path each view is served at, keyed by view id.
   *
   * @var array<string, string>
   */
  private const array PATHS = [
    'tk_table' => 'tk/table',
    'tk_grid' => 'tk/grid',
    'tk_list' => 'tk/list',
    'tk_filters' => 'tk/filters',
    'tk_bef' => 'tk/bef',
  ];

  /**
   * Lines collected during a run.
   *
   * @var list<string>
   */
  private array $log = [];

  /**
   * Constructs the views builder.
   *
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entityTypeManager
   *   The entity type manager.
   * @param \Drupal\Core\Extension\ModuleHandlerInterface $moduleHandler
   *   The module handler, used to detect Better Exposed Filters.
   */
  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly ModuleHandlerInterface $moduleHandler,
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
   * {@inheritdoc}
   */
  public function paths(): array {
    return self::PATHS;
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
  public function buildViews(): array {
    $storage = $this->entityTypeManager->getStorage('view');
    $created = [];
    $existing = [];
    $skipped = [];

    foreach ($this->definitions() as $id => $definition) {
      if ($id === 'tk_bef' && !$this->moduleHandler->moduleExists('better_exposed_filters')) {
        $skipped[$id] = 'better_exposed_filters is not enabled on this site';
        continue;
      }
      if ($storage->load($id) !== NULL) {
        $existing[] = $id;
        continue;
      }
      $storage->create($definition)->save();
      $created[] = $id;
    }

    $this->say(sprintf(
      'views: %d created, %d already present, %d skipped',
      count($created),
      count($existing),
      count($skipped)
    ));
    // $skipped's keys are view ids from $this->definitions(), which returns
    // a literal map -- not an untrusted array.
    // phpcs:ignore Apex.Arrays.RecursiveDomainGuard.MissingScalarGate
    foreach ($skipped as $id => $reason) {
      $this->say('  skipped ' . $id . ' -- ' . $reason);
    }

    return [
      'created' => $created,
      'existing' => $existing,
      'skipped' => $skipped,
    ];
  }

  /**
   * Returns the view definitions, keyed by view id.
   *
   * @return array<string, array<string, mixed>>
   *   The definitions.
   */
  private function definitions(): array {
    return [
      'tk_table' => $this->view(
        'tk_table',
        'TK Table (sticky header)',
        'tk/table',
        ['type' => 'table', 'options' => $this->tableOptions()],
        $this->coreFilters(FALSE)
      ),
      'tk_grid' => $this->view(
        'tk_grid',
        'TK Grid',
        'tk/grid',
        ['type' => 'grid', 'options' => ['columns' => 3, 'alignment' => 'horizontal']],
        $this->coreFilters(FALSE)
      ),
      'tk_list' => $this->view(
        'tk_list',
        'TK Unformatted list',
        'tk/list',
        ['type' => 'default', 'options' => []],
        $this->coreFilters(FALSE)
      ),
      'tk_filters' => $this->view(
        'tk_filters',
        'TK Exposed filters (core)',
        'tk/filters',
        ['type' => 'default', 'options' => []],
        $this->coreFilters(TRUE)
      ),
      'tk_bef' => $this->view(
        'tk_bef',
        'TK Exposed filters (BEF)',
        'tk/bef',
        ['type' => 'default', 'options' => []],
        $this->coreFilters(TRUE),
        TRUE
      ),
    ];
  }

  /**
   * Returns the table style options, with the sticky header switched on.
   *
   * @return array<string, mixed>
   *   The options.
   */
  private function tableOptions(): array {
    $columns = ['title' => 'title', 'created' => 'created'];

    return [
      // Declared explicitly: when this key is absent Views' config updater
      // adds it and trigger_error()s a deprecation removed in Drupal 12
      // ("The update to add a default table CSS class for view ..."). Core
      // decides at ViewsConfigUpdater.php:328 on `!isset(...['options']
      // ['class'])`, so declaring the key, even empty, is the fix.
      'class' => '',
      'sticky' => TRUE,
      'columns' => $columns,
      'default' => 'created',
      'order' => 'desc',
      'info' => [
        'title' => [
          'sortable' => TRUE,
          'default_sort_order' => 'asc',
          'align' => '',
          'separator' => '',
          'empty_column' => FALSE,
          'responsive' => '',
        ],
        'created' => [
          'sortable' => TRUE,
          'default_sort_order' => 'desc',
          'align' => '',
          'separator' => '',
          // An empty column on purpose: Views hides it when every row is
          // empty, and a theme that assumes a fixed column count breaks.
          'empty_column' => TRUE,
          'responsive' => 'priority-low',
        ],
      ],
    ];
  }

  /**
   * Returns the filter definitions.
   *
   * @param bool $exposed
   *   Whether the filters are exposed to the visitor.
   *
   * @return array<string, array<string, mixed>>
   *   The filters.
   */
  private function coreFilters(bool $exposed): array {
    $filters = [
      'status' => [
        'id' => 'status',
        'table' => 'node_field_data',
        'field' => 'status',
        'plugin_id' => 'boolean',
        'entity_type' => 'node',
        'entity_field' => 'status',
        'value' => '1',
      ],
      'type' => [
        'id' => 'type',
        'table' => 'node_field_data',
        'field' => 'type',
        'plugin_id' => 'bundle',
        'entity_type' => 'node',
        'entity_field' => 'type',
        'value' => [
          FixtureBuilderInterface::BUNDLE => FixtureBuilderInterface::BUNDLE,
        ],
      ],
    ];

    if (!$exposed) {
      return $filters;
    }

    // A text filter, a select filter and a date filter between them cover the
    // three exposed widgets a theme styles differently.
    $filters['title'] = [
      'id' => 'title',
      'table' => 'node_field_data',
      'field' => 'title',
      'plugin_id' => 'string',
      'entity_type' => 'node',
      'entity_field' => 'title',
      'operator' => 'contains',
      'exposed' => TRUE,
      'expose' => [
        'operator_id' => 'title_op',
        'label' => 'Title contains',
        'identifier' => 'title',
        'operator' => 'title_op',
        'required' => FALSE,
        'remember' => FALSE,
        'multiple' => FALSE,
      ],
    ];
    // A select, exposed. Not `langcode`: the language filter renders nothing
    // on a monolingual site. The bundle filter always renders a select.
    $filters['type']['exposed'] = TRUE;
    $filters['type']['operator'] = 'in';
    $filters['type']['expose'] = [
      'operator_id' => 'type_op',
      'label' => 'Content type',
      'identifier' => 'type',
      'operator' => 'type_op',
      'required' => FALSE,
      'multiple' => TRUE,
      'reduce' => FALSE,
    ];

    // A BOOLEAN, exposed: a third widget shape again, and the one themes most
    // often leave looking like an unstyled native select.
    $filters['status']['exposed'] = TRUE;
    $filters['status']['expose'] = [
      'operator_id' => 'status_op',
      'label' => 'Published',
      'identifier' => 'status',
      'operator' => 'status_op',
      'required' => FALSE,
    ];
    $filters['created'] = [
      'id' => 'created',
      'table' => 'node_field_data',
      'field' => 'created',
      'plugin_id' => 'date',
      'entity_type' => 'node',
      'entity_field' => 'created',
      'operator' => '>=',
      'exposed' => TRUE,
      'expose' => [
        'operator_id' => 'created_op',
        'label' => 'Created after',
        'identifier' => 'created',
        'operator' => 'created_op',
        'required' => FALSE,
      ],
    ];

    return $filters;
  }

  /**
   * Assembles one view definition.
   *
   * @param string $id
   *   The view id.
   * @param string $label
   *   The human label.
   * @param string $path
   *   The page path.
   * @param array<string, mixed> $style
   *   The style plugin definition.
   * @param array<string, array<string, mixed>> $filters
   *   The filters.
   * @param bool $bef
   *   Whether to configure Better Exposed Filters on the exposed form.
   *
   * @return array<string, mixed>
   *   The view definition.
   */
  private function view(
    string $id,
    string $label,
    string $path,
    array $style,
    array $filters,
    bool $bef = FALSE,
  ): array {
    $exposedForm = ['type' => 'basic', 'options' => ['submit_button' => 'Apply']];
    if ($bef) {
      $exposedForm = [
        'type' => 'bef',
        'options' => [
          'submit_button' => 'Apply',
          'bef' => ['filter' => $this->befWidgets($filters)],
        ],
      ];
    }

    return [
      'id' => $id,
      'label' => $label,
      'module' => 'views',
      'description' => 'Theme test kit fixture view. See docs/SCENARIO-MAP.md.',
      'base_table' => 'node_field_data',
      'base_field' => 'nid',
      'display' => [
        'default' => [
          'id' => 'default',
          'display_title' => 'Default',
          'display_plugin' => 'default',
          'position' => 0,
          'display_options' => [
            'access' => [
              'type' => 'perm',
              'options' => ['perm' => 'access content'],
            ],
            'cache' => ['type' => 'tag', 'options' => []],
            'query' => ['type' => 'views_query', 'options' => []],
            'exposed_form' => $exposedForm,
            'pager' => [
              'type' => 'full',
              'options' => ['items_per_page' => 5, 'offset' => 0],
            ],
            'style' => $style,
            'row' => ['type' => 'fields', 'options' => []],
            'fields' => [
              // The formatter type must be named alongside its settings, or
              // `settings.link_to_entity` has no schema and strict checking
              // (test-only) throws SchemaIncompleteException on save.
              'title' => [
                'id' => 'title',
                'table' => 'node_field_data',
                'field' => 'title',
                'plugin_id' => 'field',
                'entity_type' => 'node',
                'entity_field' => 'title',
                'label' => 'Title',
                'type' => 'string',
                'settings' => ['link_to_entity' => TRUE],
              ],
              'created' => [
                'id' => 'created',
                'table' => 'node_field_data',
                'field' => 'created',
                'plugin_id' => 'field',
                'entity_type' => 'node',
                'entity_field' => 'created',
                'label' => 'Created',
                'type' => 'timestamp',
                'settings' => [
                  'date_format' => 'medium',
                  'custom_date_format' => '',
                  'timezone' => '',
                  'tooltip' => ['date_format' => '', 'custom_date_format' => ''],
                  'time_diff' => [
                    'enabled' => FALSE,
                    'future_format' => '@interval',
                    'past_format' => '@interval',
                    'granularity' => 2,
                    'refresh' => 60,
                  ],
                ],
              ],
            ],
            'filters' => $filters,
            'sorts' => [
              'created' => [
                'id' => 'created',
                'table' => 'node_field_data',
                'field' => 'created',
                'plugin_id' => 'date',
                'entity_type' => 'node',
                'entity_field' => 'created',
                'order' => 'DESC',
              ],
            ],
            // The least-themed part of Views output, declared on every view.
            'empty' => [
              'area_text_custom' => [
                'id' => 'area_text_custom',
                'table' => 'views',
                'field' => 'area_text_custom',
                'plugin_id' => 'text_custom',
                'empty' => TRUE,
                'content' => 'No results. This message is a theme scenario: '
                  . 'filter to something impossible to see it styled.',
              ],
            ],
          ],
        ],
        'page_1' => [
          'id' => 'page_1',
          'display_title' => 'Page',
          'display_plugin' => 'page',
          'position' => 1,
          'display_options' => [
            'path' => $path,
            'menu' => ['type' => 'none'],
          ],
        ],
      ],
    ];
  }

  /**
   * Derives the BEF widget configuration from the filters that are exposed.
   *
   * Derived, never hard-coded: nothing in Drupal or BEF warns about a config
   * key naming a filter that is not exposed, in which case BEF converts
   * nothing and /tk/bef renders the same widgets as /tk/filters. Building the
   * list from the exposed filters makes that impossible.
   *
   * Each filter type gets a different widget (a multi-value select becomes
   * checkboxes, a boolean radios, a date the datepicker, which loads its own
   * library), since one widget would prove only that BEF is installed.
   *
   * @param array<string, array<string, mixed>> $filters
   *   The view's filter definitions.
   *
   * @return array<string, array{plugin_id: string}>
   *   BEF widget configuration, keyed by filter name.
   */
  private function befWidgets(array $filters): array {
    $widgets = [];
    foreach ($filters as $name => $filter) {
      if (($filter['exposed'] ?? FALSE) !== TRUE) {
        continue;
      }
      $plugin = match ($filter['plugin_id'] ?? '') {
        'bundle' => 'bef',
        'boolean' => 'bef',
        'date' => 'bef_datepicker',
        default => NULL,
      };
      if ($plugin !== NULL) {
        $widgets[$name] = ['plugin_id' => $plugin];
      }
    }

    return $widgets;
  }

}
