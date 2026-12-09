<?php

declare(strict_types=1);

namespace Drupal\apex_schemes\Drush\Commands;

use Drupal\apex_schemes\ApexSchemesDefaults;
use Drupal\apex_schemes\Entity\ColorSchemeRule;
use Drupal\apex_schemes\Service\ColorScheme\ColorSchemeRegistryInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drush\Attributes as CLI;
use Drush\Commands\DrushCommands;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Drush commands for testing color scheme rules.
 *
 * Provides commands to quickly generate, validate, and clean up test rules
 * with various option combinations for rapid testing.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
  */
final class ColorSchemeRuleTestCommands extends DrushCommands {

  /**
   * Test rule prefix for easy identification and cleanup.
   */
  private const TEST_PREFIX = 'test_rule_';

  /**
   * Constructs a new ColorSchemeRuleTestCommands instance.
   *
   * The registry is a closure, not the service: Drush builds every command
   * class at boot from the cached container, so a changed constructor anywhere
   * in the registry's chain would crash `drush cr` itself with an
   * ArgumentCountError. Resolving it only when a command runs avoids that.
   *
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entityTypeManager
   *   The entity type manager.
   * @param \Closure(): \Drupal\apex_schemes\Service\ColorScheme\ColorSchemeRegistryInterface $schemeRegistryFactory
   *   Returns the scheme registry, the one source of every available scheme.
   */
  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly \Closure $schemeRegistryFactory,
  ) {
    parent::__construct();
  }

  /**
   * Creates the command file; Drush calls this instead of the constructor.
   *
   * @param \Symfony\Component\DependencyInjection\ContainerInterface $container
   *   The service container.
   *
   * @return self
   *   The command file.
   */
  public static function create(ContainerInterface $container): self {
    return new self(
      $container->get('entity_type.manager'),
      static fn (): ColorSchemeRegistryInterface => $container->get('apex_schemes.registry'),
    );
  }

  /**
   * The scheme registry, resolved when a command runs.
   *
   * @return \Drupal\apex_schemes\Service\ColorScheme\ColorSchemeRegistryInterface
   *   The registry.
   */
  private function schemeRegistry(): ColorSchemeRegistryInterface {
    return ($this->schemeRegistryFactory)();
  }

  /**
   * What a test rule stores for a scheme: id, category, mode and backgrounds.
   *
   * All four come from ColorSchemeRule::schemeValues(), the owner of that
   * answer, asked with the shipped defaults: a predefined scheme gets them, a
   * custom or signature scheme gets NULL, and a custom one is stored as
   * `custom:<id>`.
   *
   * @param string $schemeId
   *   The scheme id.
   *
   * @return array{scheme_id: string, scheme_category: string, scheme_mode: string|null, ground_set: string|null}
   *   The four values, keyed by property.
   */
  private function ruleValues(string $schemeId): array {
    return ColorSchemeRule::schemeValues(
      $schemeId,
      $this->schemeRegistry()->getScheme($schemeId) ?? [],
      ApexSchemesDefaults::MODE,
      ApexSchemesDefaults::GROUND_SET,
    );
  }

  /**
   * Every available scheme, flattened out of the per-category registry.
   *
   * The registry is category-major; these commands validate `scheme_id`
   * against the whole catalog, so they flatten it here.
   *
   * @return array<string, array<string, mixed>>
   *   Scheme data keyed by scheme ID.
   */
  private function allSchemes(): array {
    $flat = [];
    foreach ($this->schemeRegistry()->getAllSchemesByCategory() as $schemes) {
      if (!is_array($schemes)) {
        continue;
      }
      foreach ($schemes as $schemeId => $schemeData) {
        if (is_string($schemeId) && is_array($schemeData)) {
          $flat[$schemeId] = $schemeData;
        }
      }
    }
    return $flat;
  }

  /**
   * Lists all available options for creating custom rules.
   *
   * Shows categories, schemes, condition types, and conjunction options.
   */
  #[CLI\Command(name: 'apex:schemes:options', aliases: ['aro'])]
  #[CLI\Usage(name: 'drush apex:schemes:options', description: 'List all available rule options')]
  public function listOptions(): void {
    $this->io()->title('Color Scheme Rule Options');

    // Categories.
    $categories = $this->schemeRegistry()->getCategories();
    $this->io()->section('Categories (' . count($categories) . ')');
    $this->io()->listing($categories);

    // Schemes per category.
    $this->io()->section('Schemes by Category');
    foreach ($categories as $category) {
      $schemes = $this->schemeRegistry()->getSchemesByCategory($category);
      $schemeIds = array_keys($schemes);
      $this->io()->text("  {$category}: " . count($schemeIds) . ' schemes');
      if (count($schemeIds) <= 5) {
        foreach ($schemeIds as $id) {
          $this->io()->text("    - {$id}");
        }
      }
      else {
        $this->io()->text("    - " . implode(', ', array_slice($schemeIds, 0, 3)) . '...');
      }
    }

    // Condition types.
    $this->io()->section('Condition Types');
    $conditions = [
      'current_theme' => 'Apply rule when a specific theme is active',
      'user_role' => 'Apply rule for users with specific roles',
      'request_path' => 'Apply rule on specific URL paths',
      'entity_bundle:node' => 'Apply rule for specific content types',
      'language' => 'Apply rule for specific languages',
    ];
    foreach ($conditions as $id => $description) {
      $this->io()->text("  {$id}: {$description}");
    }

    // Conjunction options.
    $this->io()->section('Conjunction Options');
    $this->io()->text('  and: All conditions must be TRUE (default)');
    $this->io()->text('  or: At least one condition must be TRUE');

    // Status options.
    $this->io()->section('Status Options');
    $this->io()->text('  enabled: Rule is active and will be evaluated');
    $this->io()->text('  disabled: Rule is stored but not evaluated');

    // Weight.
    $this->io()->section('Weight');
    $this->io()->text('  Integer value determining evaluation order (lower = higher priority)');
  }

  /**
   * Generates test rules with various option combinations.
   *
   * Creates rules covering different categories, schemes, conditions,
   * and conjunction settings for comprehensive testing.
   */
  #[CLI\Command(name: 'apex:schemes:generate-tests', aliases: ['argt'])]
  #[CLI\Option(name: 'count', description: 'Number of test rules per category')]
  #[CLI\Option(name: 'categories', description: 'Comma-separated list of categories to test (default: all)')]
  #[CLI\Option(name: 'conditions', description: 'Include condition variations')]
  #[CLI\Usage(name: 'drush apex:schemes:generate-tests', description: 'Generate test rules for all categories')]
  #[CLI\Usage(name: 'drush apex:schemes:generate-tests --count=2', description: 'Generate 2 test rules per category')]
  #[CLI\Usage(name: 'drush apex:schemes:generate-tests --categories=healthcare,enterprise', description: 'Test specific categories')]
  #[CLI\Usage(name: 'drush apex:schemes:generate-tests --conditions', description: 'Include condition variations')]
  public function generateTestRules(
    array $options = [
      'count' => 1,
      'categories' => NULL,
      'conditions' => FALSE,
    ],
  ): void {
    $this->io()->title('Generating Test Rules');

    $storage = $this->entityTypeManager->getStorage('color_scheme_rule');
    $categories = $this->schemeRegistry()->getCategories();

    // Filter categories if specified.
    if (!empty($options['categories'])) {
      $requestedCategories = array_map('trim', explode(',', $options['categories']));
      $categories = array_intersect($categories, $requestedCategories);
    }

    $count = (int) $options['count'];
    $includeConditions = (bool) $options['conditions'];
    $created = 0;
    $weight = 0;

    // Condition variations to test.
    $conditionVariations = [
      'none' => [],
      'path_admin' => [
        'request_path' => [
          'id' => 'request_path',
          'pages' => "/admin\n/admin/*",
          'negate' => FALSE,
        ],
      ],
      'path_front' => [
        'request_path' => [
          'id' => 'request_path',
          'pages' => '<front>',
          'negate' => FALSE,
        ],
      ],
      'role_authenticated' => [
        'user_role' => [
          'id' => 'user_role',
          'roles' => ['authenticated' => 'authenticated'],
          'negate' => FALSE,
        ],
      ],
      'role_anonymous' => [
        'user_role' => [
          'id' => 'user_role',
          'roles' => ['anonymous' => 'anonymous'],
          'negate' => FALSE,
        ],
      ],
    ];

    foreach ($categories as $category) {
      $schemes = $this->schemeRegistry()->getSchemesByCategory($category);
      $schemeIds = array_keys($schemes);

      if (empty($schemeIds)) {
        $this->io()->warning("No schemes found in category: {$category}");
        continue;
      }

      $this->io()->section("Category: {$category}");

      // Generate rules for this category.
      for ($i = 0; $i < $count && $i < count($schemeIds); $i++) {
        $schemeId = $schemeIds[$i];

        // Base rule without conditions.
        $variations = $includeConditions
          ? $conditionVariations
          : ['none' => []];

        // Also test conjunction variations when using conditions.
        $conjunctions = $includeConditions ? ['and', 'or'] : ['and'];

        foreach ($variations as $variantName => $conditions) {
          foreach ($conjunctions as $conjunction) {
            // Skip 'or' conjunction for 'none' conditions.
            if (empty($conditions) && $conjunction === 'or') {
              continue;
            }

            $id = self::TEST_PREFIX . str_replace('-', '_', $category) . '_' . $i . '_' . $variantName . '_' . $conjunction;

            // Check if rule already exists.
            $existing = $storage->load($id);
            if ($existing) {
              $existing->delete();
            }

            $label = "Test: {$category} - {$schemeId}";
            if ($variantName !== 'none') {
              $label .= " ({$variantName}, {$conjunction})";
            }

            $rule = $storage->create([
              'id' => $id,
              'label' => $label,
              'status' => TRUE,
              'weight' => $weight++,
            ] + $this->ruleValues($schemeId) + [
              'conditions' => $conditions,
              'conjunction' => $conjunction,
            ]);
            $rule->save();
            $created++;

            $this->io()->text("  Created: {$id}");
          }
        }
      }
    }

    $this->io()->success("Created {$created} test rules.");
    $this->io()->note('Run "drush apex:schemes:cleanup" to remove all test rules when done.');
  }

  /**
   * Generates rules for every scheme to test all color schemes.
   *
   * Creates one rule per scheme for comprehensive scheme testing.
   */
  #[CLI\Command(name: 'apex:schemes:generate-all-schemes', aliases: ['argas'])]
  #[CLI\Option(name: 'category', description: 'Limit to specific category')]
  #[CLI\Usage(name: 'drush apex:schemes:generate-all-schemes', description: 'Generate rules for ALL schemes')]
  #[CLI\Usage(name: 'drush apex:schemes:generate-all-schemes --category=healthcare', description: 'Generate for one category')]
  public function generateAllSchemeRules(
    array $options = ['category' => NULL],
  ): void {
    $this->io()->title('Generating Rules for All Schemes');

    $storage = $this->entityTypeManager->getStorage('color_scheme_rule');
    $allSchemes = $this->allSchemes();

    // Filter by category if specified.
    if (!empty($options['category'])) {
      $allSchemes = array_filter($allSchemes, function ($scheme) use ($options) {
        return ($scheme['category'] ?? '') === $options['category'];
      });
    }

    $created = 0;
    $weight = 0;

    foreach ($allSchemes as $schemeId => $scheme) {
      // Scalar gate: skip integer keys (indexed arrays from sequences).
      if (!is_string($schemeId)) {
        continue;
      }
      $category = $scheme['category'] ?? 'unknown';
      $id = self::TEST_PREFIX . 'scheme_' . str_replace('-', '_', $schemeId);

      // Remove existing.
      $existing = $storage->load($id);
      if ($existing) {
        $existing->delete();
      }

      $rule = $storage->create([
        'id' => $id,
        'label' => "Test Scheme: {$scheme['label']}",
        'status' => FALSE,
        'weight' => $weight++,
      ] + $this->ruleValues($schemeId) + [
        'conditions' => [],
        'conjunction' => 'and',
      ]);
      $rule->save();
      $created++;

      $this->io()->text("  Created: {$id} ({$category})");
    }

    $this->io()->success("Created {$created} test rules for all schemes.");
    $this->io()->note('All rules are DISABLED. Enable one at a time with: drush apex:schemes:enable <rule_id>');
  }

  /**
   * Enables a specific test rule and disables all others.
   *
   * Useful for testing one scheme/condition at a time.
   */
  #[CLI\Command(name: 'apex:schemes:enable', aliases: ['are'])]
  #[CLI\Argument(name: 'rule_id', description: 'The rule ID to enable')]
  #[CLI\Option(name: 'exclusive', description: 'Disable all other test rules')]
  #[CLI\Usage(name: 'drush apex:schemes:enable test_rule_scheme_apex_midnight_garden_trio --exclusive', description: 'Enable one rule exclusively')]
  public function enableRule(
    string $rule_id,
    array $options = ['exclusive' => FALSE],
  ): void {
    $storage = $this->entityTypeManager->getStorage('color_scheme_rule');

    if ($options['exclusive']) {
      // Disable all test rules first.
      $testRules = $storage->loadByProperties([]);
      foreach ($testRules as $rule) {
        if (str_starts_with($rule->id(), self::TEST_PREFIX) && $rule->getStatus()) {
          $rule->set('status', FALSE);
          $rule->save();
        }
      }
    }

    $rule = $storage->load($rule_id);
    if (!$rule) {
      $this->io()->error("Rule not found: {$rule_id}");
      return;
    }

    $rule->set('status', TRUE);
    $rule->save();

    $this->io()->success("Enabled rule: {$rule_id}");
  }

  /**
   * Validates all existing rules.
   *
   * Checks that scheme IDs and categories are valid.
   */
  #[CLI\Command(name: 'apex:schemes:validate', aliases: ['arv'])]
  #[CLI\Usage(name: 'drush apex:schemes:validate', description: 'Validate all rules')]
  public function validateRules(): void {
    $this->io()->title('Validating Color Scheme Rules');

    $storage = $this->entityTypeManager->getStorage('color_scheme_rule');
    $rules = $storage->loadMultiple();
    $categories = $this->schemeRegistry()->getCategories();
    $allSchemes = $this->allSchemes();

    $errors = [];
    $warnings = [];

    foreach ($rules as $rule) {
      $id = $rule->id();
      $category = $rule->getSchemeCategory();
      $schemeId = $rule->getSchemeId();

      // Check category.
      if (!in_array($category, $categories, TRUE)) {
        $errors[] = "{$id}: Invalid category '{$category}'";
      }

      // Check scheme.
      if (!isset($allSchemes[$schemeId])) {
        // Check if it's a custom scheme.
        if (!str_starts_with($schemeId, 'custom:')) {
          $errors[] = "{$id}: Invalid scheme '{$schemeId}'";
        }
        else {
          $warnings[] = "{$id}: Custom scheme '{$schemeId}' (cannot validate)";
        }
      }
      elseif (($allSchemes[$schemeId]['category'] ?? '') !== $category) {
        $warnings[] = "{$id}: Scheme '{$schemeId}' belongs to different category";
      }

      // Check conjunction.
      $conjunction = $rule->getConjunction();
      if (!in_array($conjunction, ['and', 'or'], TRUE)) {
        $errors[] = "{$id}: Invalid conjunction '{$conjunction}'";
      }
    }

    $this->io()->section('Results');
    $this->io()->text('Total rules: ' . count($rules));

    if (empty($errors) && empty($warnings)) {
      $this->io()->success('All rules are valid!');
    }
    else {
      if (!empty($errors)) {
        $this->io()->section('Errors');
        $this->io()->listing($errors);
      }
      if (!empty($warnings)) {
        $this->io()->section('Warnings');
        $this->io()->listing($warnings);
      }
    }
  }

  /**
   * Lists all current rules with their status.
   */
  #[CLI\Command(name: 'apex:schemes:list', aliases: ['arl'])]
  #[CLI\Option(name: 'test-only', description: 'Show only test rules')]
  #[CLI\Usage(name: 'drush apex:schemes:list', description: 'List all rules')]
  #[CLI\Usage(name: 'drush apex:schemes:list --test-only', description: 'List only test rules')]
  public function listRules(
    array $options = ['test-only' => FALSE],
  ): void {
    $storage = $this->entityTypeManager->getStorage('color_scheme_rule');
    $rules = $storage->loadMultiple();

    // Sort by weight.
    uasort($rules, fn($a, $b) => ($a->getWeight() ?? 0) <=> ($b->getWeight() ?? 0));

    $rows = [];
    foreach ($rules as $rule) {
      $id = $rule->id();

      if ($options['test-only'] && !str_starts_with($id, self::TEST_PREFIX)) {
        continue;
      }

      $rows[] = [
        $id,
        $rule->label(),
        $rule->getStatus() ? 'Yes' : 'No',
        $rule->getWeight(),
        $rule->getSchemeCategory(),
        $rule->getSchemeId(),
        $rule->getConjunction(),
      ];
    }

    $this->io()->title('Color Scheme Rules');
    $this->io()->table(
      ['ID', 'Label', 'Enabled', 'Weight', 'Category', 'Scheme', 'Conjunction'],
      $rows
    );
    $this->io()->text('Total: ' . count($rows) . ' rules');
  }

  /**
   * Removes all test rules.
   *
   * Cleans up rules created by the generate commands.
   */
  #[CLI\Command(name: 'apex:schemes:cleanup', aliases: ['arc'])]
  #[CLI\Option(name: 'all', description: 'Remove ALL rules (not just test rules)')]
  #[CLI\Usage(name: 'drush apex:schemes:cleanup', description: 'Remove all test rules')]
  #[CLI\Usage(name: 'drush apex:schemes:cleanup --all', description: 'Remove ALL rules (dangerous!)')]
  public function cleanupRules(
    array $options = ['all' => FALSE],
  ): void {
    $storage = $this->entityTypeManager->getStorage('color_scheme_rule');
    $rules = $storage->loadMultiple();

    $deleted = 0;

    foreach ($rules as $rule) {
      $shouldDelete = $options['all'] || str_starts_with($rule->id(), self::TEST_PREFIX);

      if ($shouldDelete) {
        $rule->delete();
        $deleted++;
        $this->io()->text("  Deleted: {$rule->id()}");
      }
    }

    $this->io()->success("Deleted {$deleted} rules.");
  }

  /**
   * Quick test: creates a rule, enables it, and shows the active scheme.
   *
   * A single command to quickly test a category/scheme combination.
   */
  #[CLI\Command(name: 'apex:schemes:quick-test', aliases: ['arqt'])]
  #[CLI\Argument(name: 'category', description: 'Category name')]
  #[CLI\Argument(name: 'scheme', description: 'Scheme ID (optional, uses first in category)')]
  #[CLI\Usage(name: 'drush apex:schemes:quick-test healthcare', description: 'Quick test with first scheme')]
  #[CLI\Usage(name: 'drush apex:schemes:quick-test healthcare clinical-care', description: 'Quick test specific scheme')]
  public function quickTest(
    string $category,
    ?string $scheme = NULL,
  ): void {
    $this->io()->title('Quick Test');

    // Validate category.
    $categories = $this->schemeRegistry()->getCategories();
    if (!in_array($category, $categories, TRUE)) {
      $this->io()->error("Invalid category: {$category}");
      $this->io()->text('Available categories: ' . implode(', ', $categories));
      return;
    }

    // Get scheme.
    $schemes = $this->schemeRegistry()->getSchemesByCategory($category);
    if (empty($schemes)) {
      $this->io()->error("No schemes in category: {$category}");
      return;
    }

    if ($scheme === NULL) {
      $scheme = array_key_first($schemes);
      $this->io()->note("Using first scheme: {$scheme}");
    }
    elseif (!isset($schemes[$scheme])) {
      $this->io()->error("Scheme '{$scheme}' not found in category '{$category}'");
      $this->io()->text('Available: ' . implode(', ', array_keys($schemes)));
      return;
    }

    // Clean up any previous quick test rule.
    $storage = $this->entityTypeManager->getStorage('color_scheme_rule');
    $existing = $storage->load(self::TEST_PREFIX . 'quick');
    if ($existing) {
      $existing->delete();
    }

    // Create and enable the test rule.
    $rule = $storage->create([
      'id' => self::TEST_PREFIX . 'quick',
      'label' => 'Quick Test Rule',
      'status' => TRUE,
      'weight' => -999,
    ] + $this->ruleValues((string) $scheme) + [
      'conditions' => [],
      'conjunction' => 'and',
    ]);
    $rule->save();

    $this->io()->success("Created and enabled quick test rule:");
    $this->io()->table(
      ['Property', 'Value'],
      [
        ['ID', self::TEST_PREFIX . 'quick'],
        ['Category', $category],
        ['Scheme', $scheme],
        ['Label', $schemes[$scheme]['label'] ?? $scheme],
      ]
    );

    $this->io()->note('Visit your site to see the color scheme. Run "drush apex:schemes:cleanup" when done.');
  }

  /**
   * Cycles through all schemes in a category.
   *
   * Enables one scheme at a time, prompting to continue.
   */
  #[CLI\Command(name: 'apex:schemes:cycle', aliases: ['arcy'])]
  #[CLI\Argument(name: 'category', description: 'Category to cycle through')]
  #[CLI\Option(name: 'auto', description: 'Auto-cycle with delay (seconds)')]
  #[CLI\Usage(name: 'drush apex:schemes:cycle healthcare', description: 'Manually cycle through schemes')]
  #[CLI\Usage(name: 'drush apex:schemes:cycle healthcare --auto=5', description: 'Auto-cycle every 5 seconds')]
  public function cycleSchemes(
    string $category,
    array $options = ['auto' => NULL],
  ): void {
    $this->io()->title("Cycling Schemes in: {$category}");

    $schemes = $this->schemeRegistry()->getSchemesByCategory($category);
    if (empty($schemes)) {
      $this->io()->error("No schemes in category: {$category}");
      return;
    }

    $storage = $this->entityTypeManager->getStorage('color_scheme_rule');
    $autoDelay = $options['auto'] !== NULL ? (int) $options['auto'] : NULL;

    $index = 0;
    $total = count($schemes);
    $schemeIds = array_keys($schemes);

    foreach ($schemeIds as $schemeId) {
      $index++;
      $scheme = $schemes[$schemeId];

      // Clean up previous.
      $existing = $storage->load(self::TEST_PREFIX . 'cycle');
      if ($existing) {
        $existing->delete();
      }

      // Create rule.
      $rule = $storage->create([
        'id' => self::TEST_PREFIX . 'cycle',
        'label' => 'Cycle Test Rule',
        'status' => TRUE,
        'weight' => -999,
      ] + $this->ruleValues($schemeId) + [
        'conditions' => [],
        'conjunction' => 'and',
      ]);
      $rule->save();

      $this->io()->section("[{$index}/{$total}] {$schemeId}");
      $this->io()->text("Label: {$scheme['label']}");

      if ($autoDelay !== NULL) {
        $this->io()->text("Waiting {$autoDelay} seconds...");
        sleep($autoDelay);
      }
      else {
        if ($index < $total) {
          $continue = $this->io()->confirm('Continue to next scheme?', TRUE);
          if (!$continue) {
            break;
          }
        }
      }
    }

    $this->io()->success('Cycle complete!');
    $this->io()->note('Run "drush apex:schemes:cleanup" to remove the cycle test rule.');
  }

  /**
   * Deletes a specific rule by ID.
   *
   * Useful for removing individual test rules created by argas.
   */
  #[CLI\Command(name: 'apex:schemes:delete', aliases: ['ard'])]
  #[CLI\Argument(name: 'rule_id', description: 'The rule ID to delete (supports partial match)')]
  #[CLI\Option(name: 'exact', description: 'Require exact ID match (no partial matching)')]
  #[CLI\Usage(name: 'drush apex:schemes:delete test_rule_scheme_apex_midnight', description: 'Delete rule by partial ID')]
  #[CLI\Usage(name: 'drush apex:schemes:delete federal-standard --exact', description: 'Delete rule by exact ID')]
  public function deleteRule(
    string $rule_id,
    array $options = ['exact' => FALSE],
  ): void {
    $storage = $this->entityTypeManager->getStorage('color_scheme_rule');

    if ($options['exact']) {
      // Exact match.
      $rule = $storage->load($rule_id);
      if (!$rule) {
        $this->io()->error("Rule not found: {$rule_id}");
        return;
      }
      $rule->delete();
      $this->io()->success("Deleted rule: {$rule_id}");
      return;
    }

    // Partial match - find all rules containing the search string.
    $rules = $storage->loadMultiple();
    $matches = [];

    foreach ($rules as $rule) {
      $id = $rule->id();
      if (str_contains($id, $rule_id) || str_contains($id, str_replace('-', '_', $rule_id))) {
        $matches[] = $rule;
      }
    }

    if (empty($matches)) {
      $this->io()->error("No rules found matching: {$rule_id}");
      return;
    }

    if (count($matches) === 1) {
      $rule = reset($matches);
      $rule->delete();
      $this->io()->success("Deleted rule: {$rule->id()}");
      return;
    }

    // Multiple matches - show list and ask which to delete.
    $this->io()->warning("Multiple rules match '{$rule_id}':");
    $choices = [];
    foreach ($matches as $rule) {
      $choices[$rule->id()] = $rule->id() . ' (' . $rule->label() . ')';
    }
    $choices['all'] = '** Delete ALL matching rules **';
    $choices['none'] = '** Cancel **';

    $selected = $this->io()->choice('Select rule to delete:', $choices);

    if ($selected === 'none') {
      $this->io()->note('Canceled.');
      return;
    }

    if ($selected === 'all') {
      foreach ($matches as $rule) {
        $rule->delete();
        $this->io()->text("  Deleted: {$rule->id()}");
      }
      $this->io()->success('Deleted ' . count($matches) . ' rules.');
      return;
    }

    $rule = $storage->load($selected);
    if ($rule) {
      $rule->delete();
      $this->io()->success("Deleted rule: {$selected}");
    }
  }

  /**
   * Disables a specific rule by ID.
   *
   * Useful for temporarily disabling rules without deleting them.
   */
  #[CLI\Command(name: 'apex:schemes:disable', aliases: ['ardi'])]
  #[CLI\Argument(name: 'rule_id', description: 'The rule ID to disable (supports partial match)')]
  #[CLI\Usage(name: 'drush apex:schemes:disable federal-standard', description: 'Disable rule by partial ID')]
  public function disableRule(string $rule_id): void {
    $storage = $this->entityTypeManager->getStorage('color_scheme_rule');

    // Try exact match first.
    $rule = $storage->load($rule_id);
    if ($rule) {
      $rule->set('status', FALSE);
      $rule->save();
      $this->io()->success("Disabled rule: {$rule_id}");
      return;
    }

    // Partial match.
    $rules = $storage->loadMultiple();
    foreach ($rules as $r) {
      $id = $r->id();
      if (str_contains($id, $rule_id) || str_contains($id, str_replace('-', '_', $rule_id))) {
        $r->set('status', FALSE);
        $r->save();
        $this->io()->success("Disabled rule: {$id}");
        return;
      }
    }

    $this->io()->error("No rule found matching: {$rule_id}");
  }

}
