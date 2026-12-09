<?php

declare(strict_types=1);

namespace Drupal\apex_theme_test_kit\Drush\Commands;

use Drupal\apex_theme_test_kit\Service\Fixture\ContentBuilderInterface;
use Drupal\apex_theme_test_kit\Service\Fixture\FixtureBuilderInterface;
use Drupal\apex_theme_test_kit\Service\Fixture\SiteFurnitureBuilderInterface;
use Drupal\apex_theme_test_kit\Service\Fixture\ViewsBuilderInterface;
use Drupal\Core\Entity\EntityDisplayRepositoryInterface;
use Drupal\Core\Entity\EntityFieldManagerInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drush\Attributes as CLI;
use Drush\Commands\DrushCommands;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Builds, verifies and resets the theme test fixture.
 *
 * Attribute-based commands, discovered from `src/Drush/Commands/` with no
 * services file. Every dependency is injected.
 */
final class TkCommands extends DrushCommands {

  /**
   * The four label displays Drupal supports.
   *
   * `tk:verify` grades against it; the count matters because three would pass
   * while visually_hidden, which breaks screen readers while looking correct,
   * went missing.
   *
   * @var list<string>
   */
  private const array LABEL_DISPLAYS = [
    'above',
    'inline',
    'hidden',
    'visually_hidden',
  ];

  /**
   * Constructs the command set.
   *
   * @param \Drupal\apex_theme_test_kit\Service\Fixture\FixtureBuilderInterface $builder
   *   The fixture builder.
   * @param \Drupal\apex_theme_test_kit\Service\Fixture\ContentBuilderInterface $content
   *   The content builder.
   * @param \Drupal\apex_theme_test_kit\Service\Fixture\ViewsBuilderInterface $views
   *   The views builder.
   * @param \Drupal\apex_theme_test_kit\Service\Fixture\SiteFurnitureBuilderInterface $furniture
   *   The site furniture builder.
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entityTypeManager
   *   The entity type manager.
   * @param \Drupal\Core\Entity\EntityFieldManagerInterface $entityFieldManager
   *   The entity field manager.
   * @param \Drupal\Core\Entity\EntityDisplayRepositoryInterface $displayRepository
   *   The entity display repository.
   */
  public function __construct(
    private readonly FixtureBuilderInterface $builder,
    private readonly ContentBuilderInterface $content,
    private readonly ViewsBuilderInterface $views,
    private readonly SiteFurnitureBuilderInterface $furniture,
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly EntityFieldManagerInterface $entityFieldManager,
    private readonly EntityDisplayRepositoryInterface $displayRepository,
  ) {
    parent::__construct();
  }

  /**
   * Builds the command set from the container.
   *
   * Explicit, not `AutowireTrait`: with the trait Drush discovered the class
   * but failed to construct it, reporting "There are no commands defined in
   * the tk namespace", which looks like a disabled module or a discovery
   * problem. Naming the services removes the variable.
   *
   * @param \Symfony\Component\DependencyInjection\ContainerInterface $container
   *   The service container.
   *
   * @return self
   *   The command set.
   */
  public static function create(ContainerInterface $container): self {
    return new self(
      $container->get('apex_theme_test_kit.fixture_builder'),
      $container->get('apex_theme_test_kit.content_builder'),
      $container->get('apex_theme_test_kit.views_builder'),
      $container->get('apex_theme_test_kit.site_furniture_builder'),
      $container->get('entity_type.manager'),
      $container->get('entity_field.manager'),
      $container->get('entity_display.repository'),
    );
  }

  /**
   * Builds the theme test fixture. Idempotent: safe to run repeatedly.
   *
   * @return int
   *   The command exit code.
   */
  #[CLI\Command(name: 'tk:build', aliases: ['tkb'])]
  #[CLI\Usage(
    name: 'drush tk:build',
    description: 'Create the vocabulary, content type, fields and displays.'
  )]
  public function build(): int {
    $this->io()->title('apex_theme_test_kit - build');

    $this->builder->buildTaxonomy();
    $this->builder->buildContentType();
    $result = $this->builder->buildFields();
    $this->builder->buildDisplays($result['built']);

    foreach ($this->builder->takeLog() as $line) {
      $this->io()->writeln('  ' . $line);
    }

    if ($result['skipped'] !== []) {
      $this->io()->warning(sprintf(
        '%d field(s) skipped because this site does not provide the type. '
        . 'That is a result, not a failure, and it is reported so nobody '
        . 'assumes coverage that is not there.',
        count($result['skipped'])
      ));
    }

    $content = $this->content->buildNodes();
    foreach ($this->content->takeLog() as $line) {
      $this->io()->writeln('  ' . $line);
    }

    $this->views->buildViews();
    foreach ($this->views->takeLog() as $line) {
      $this->io()->writeln('  ' . $line);
    }

    $this->furniture->buildMenu();
    $this->furniture->buildComments();
    foreach ($this->furniture->takeLog() as $line) {
      $this->io()->writeln('  ' . $line);
    }

    $this->io()->success(sprintf(
      'Built: %d fields on %s, %d nodes created, %d already present.',
      count($result['built']),
      FixtureBuilderInterface::BUNDLE,
      count($content['created']),
      count($content['existing'])
    ));

    return self::EXIT_SUCCESS;
  }

  /**
   * Reports what the fixture contains, without needing a browser.
   *
   * @return int
   *   The command exit code.
   */
  #[CLI\Command(name: 'tk:verify', aliases: ['tkv'])]
  public function verify(): int {
    $this->io()->title('apex_theme_test_kit - verify');

    $rows = [];
    $problems = 0;

    $type = $this->entityTypeManager
      ->getStorage('node_type')
      ->load(FixtureBuilderInterface::BUNDLE);
    $rows[] = [
      'content type',
      FixtureBuilderInterface::BUNDLE,
      $type !== NULL ? 'present' : 'MISSING',
    ];
    $problems += $type !== NULL ? 0 : 1;

    $vocabulary = $this->entityTypeManager
      ->getStorage('taxonomy_vocabulary')
      ->load(FixtureBuilderInterface::VOCABULARY);
    $rows[] = [
      'vocabulary',
      FixtureBuilderInterface::VOCABULARY,
      $vocabulary !== NULL ? 'present' : 'MISSING',
    ];
    $problems += $vocabulary !== NULL ? 0 : 1;

    $names = $this->kitFieldNames($type !== NULL);
    $rows[] = ['fields', 'tk_*', (string) count($names)];

    foreach ($this->labelCounts($names, $type !== NULL) as $label => $count) {
      $rows[] = [
        'label display',
        $label,
        $count > 0 ? $count . ' field(s)' : 'NONE - scenario missing',
      ];
      $problems += $count > 0 ? 0 : 1;
    }

    $nodes = (int) $this->entityTypeManager->getStorage('node')
      ->getQuery()
      ->accessCheck(FALSE)
      ->condition('type', FixtureBuilderInterface::BUNDLE)
      ->count()
      ->execute();
    $rows[] = ['content', 'nodes', (string) $nodes];

    $this->io()->table(['thing', 'name', 'state'], $rows);

    if ($problems > 0) {
      $this->io()->error(sprintf(
        '%d problem(s). Run `drush tk:build`.',
        $problems
      ));

      return self::EXIT_FAILURE;
    }

    $this->io()->success(
      'Structure present, and all four label displays are in use.'
    );

    return self::EXIT_SUCCESS;
  }

  /**
   * Returns the kit's field names on the bundle.
   *
   * @param bool $bundleExists
   *   Whether the bundle exists.
   *
   * @return list<string>
   *   The field names.
   */
  private function kitFieldNames(bool $bundleExists): array {
    if (!$bundleExists) {
      return [];
    }
    $definitions = $this->entityFieldManager->getFieldDefinitions(
      'node',
      FixtureBuilderInterface::BUNDLE
    );

    return array_values(array_filter(
      array_keys($definitions),
      static fn(string $name): bool => str_starts_with($name, 'tk_')
    ));
  }

  /**
   * Counts how many fields use each label display.
   *
   * The contract most likely to drift: a view display re-saved from the UI
   * can lose a label style unnoticed.
   *
   * @param list<string> $names
   *   The field names to inspect.
   * @param bool $bundleExists
   *   Whether the bundle exists.
   *
   * @return array<string, int>
   *   Label display keyed to the number of fields using it.
   */
  private function labelCounts(array $names, bool $bundleExists): array {
    $counts = array_fill_keys(self::LABEL_DISPLAYS, 0);
    if (!$bundleExists) {
      return $counts;
    }
    $display = $this->displayRepository->getViewDisplay(
      'node',
      FixtureBuilderInterface::BUNDLE,
      'default'
    );
    foreach ($names as $name) {
      $component = $display->getComponent($name);
      $label = $component['label'] ?? NULL;
      if (is_string($label) && array_key_exists($label, $counts)) {
        $counts[$label]++;
      }
    }

    return $counts;
  }

  /**
   * Deletes generated content, leaving the structure in place.
   *
   * @param array<string, mixed> $options
   *   The command options.
   *
   * @return int
   *   The command exit code.
   */
  #[CLI\Command(name: 'tk:reset', aliases: ['tkr'])]
  #[CLI\Option(
    name: 'yes-really',
    description: 'Required. Deleting fixture content cannot be undone.'
  )]
  public function reset(array $options = ['yes-really' => FALSE]): int {
    if ($options['yes-really'] !== TRUE) {
      $this->io()->error(sprintf(
        'Refusing. tk:reset deletes every %s node. Re-run with --yes-really.',
        FixtureBuilderInterface::BUNDLE
      ));

      return self::EXIT_FAILURE;
    }

    $this->io()->title('apex_theme_test_kit - reset');
    $this->builder->deleteContent();
    foreach ($this->builder->takeLog() as $line) {
      $this->io()->writeln('  ' . $line);
    }
    $this->io()->success(
      'Content cleared, structure untouched. Run `drush tk:build`.'
    );

    return self::EXIT_SUCCESS;
  }

}
