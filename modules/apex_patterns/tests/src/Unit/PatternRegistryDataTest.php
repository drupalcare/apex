<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_patterns\Unit;

use JsonSchema\Constraints\Factory;
use JsonSchema\SchemaStorage;
use JsonSchema\Validator;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * The shipped registry is valid: against its schema and against its own rules.
 *
 * Two layers, because they catch different things. The JSON schema checks
 * shape (types, enums, id grammar, class grammar). The rules below check what a
 * schema cannot say: ids are unique, a pattern's id names its own family, its
 * global class is its family's, its variant classes extend that class, and a
 * slot's minimum does not exceed its maximum. Components and library groups
 * follow the same discipline: unique ids across patterns and components, the id
 * names its own family, parts extend the family class, `source` has its
 * matching key, and a group lists only ids that exist.
 *
 * Each rule is also run against a planted violation, so a rule that stopped
 * matching reads as red here instead of as a clean registry.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_patterns')]
final class PatternRegistryDataTest extends TestCase {

  /**
   * The module directory.
   */
  private function moduleDir(): string {
    return dirname(__DIR__, 3);
  }

  /**
   * The registry, decoded to arrays.
   *
   * @return array<string, mixed>
   *   The registry.
   */
  private function registry(): array {
    $decoded = json_decode((string) file_get_contents($this->moduleDir() . '/data/patterns.json'), TRUE, 512, JSON_THROW_ON_ERROR);
    self::assertIsArray($decoded);
    return $decoded;
  }

  /**
   * The registry conforms to data/patterns.schema.json.
   */
  public function testRegistryConformsToItsSchema(): void {
    self::assertTrue(
      class_exists(Validator::class),
      'justinrainbow/json-schema is missing, so the schema cannot be checked. A test that skips here would read as green.'
    );
    $data = json_decode((string) file_get_contents($this->moduleDir() . '/data/patterns.json'), FALSE, 512, JSON_THROW_ON_ERROR);
    $schema = json_decode((string) file_get_contents($this->moduleDir() . '/data/patterns.schema.json'), FALSE, 512, JSON_THROW_ON_ERROR);

    $errors = $this->schemaErrors($data, $schema);
    self::assertSame([], $errors, "The registry breaks its schema:\n" . implode("\n", $errors));
  }

  /**
   * The samples file conforms to data/samples.schema.json, and can fail.
   */
  public function testSamplesConformToTheirSchema(): void {
    $dir = $this->moduleDir() . '/data/';
    $data = json_decode((string) file_get_contents($dir . 'samples.json'), FALSE, 512, JSON_THROW_ON_ERROR);
    $schema = json_decode((string) file_get_contents($dir . 'samples.schema.json'), FALSE, 512, JSON_THROW_ON_ERROR);
    self::assertSame([], $this->schemaErrors($data, $schema, 'samples.schema.json'));

    // Planted: a missing kind, a bad image file name, an unknown aspect.
    unset($data->words->quote);
    $data->images[0]->file = 'Not A File.gif';
    $data->images[0]->aspect = '5:7';
    self::assertGreaterThanOrEqual(3, count($this->schemaErrors($data, $schema, 'samples.schema.json')));
  }

  /**
   * The schema refuses a bad component and a bad library group.
   */
  public function testTheSchemaRefusesBadComponentAndGroup(): void {
    $data = json_decode((string) file_get_contents($this->moduleDir() . '/data/patterns.json'), FALSE, 512, JSON_THROW_ON_ERROR);
    $schema = json_decode((string) file_get_contents($this->moduleDir() . '/data/patterns.schema.json'), FALSE, 512, JSON_THROW_ON_ERROR);
    self::assertSame([], $this->schemaErrors($data, $schema));
    $data->components[0]->id = 'Not An Id';
    $data->components[0]->source = 'template';
    $data->components[0]->parts = ['pb-sl-button-label'];
    $data->library->groups[0]->id = 'misc';
    self::assertGreaterThanOrEqual(4, count($this->schemaErrors($data, $schema)));
  }

  /**
   * The schema alone refuses each looser-contract case, one at a time.
   */
  public function testTheSchemaRefusesEachPlantedContractBreak(): void {
    $schema = json_decode((string) file_get_contents($this->moduleDir() . '/data/patterns.schema.json'), FALSE, 512, JSON_THROW_ON_ERROR);
    $load = fn (): object => json_decode((string) file_get_contents($this->moduleDir() . '/data/patterns.json'), FALSE, 512, JSON_THROW_ON_ERROR);
    self::assertSame([], $this->schemaErrors($load(), $schema), 'The control must start clean.');

    $find = static function (object $data, string $source): object {
      foreach ($data->components as $component) {
        if ($component->source === $source) {
          return $component;
        }
      }
      throw new \LogicException("No component has source $source.");
    };

    $cases = [];
    $data = $load();
    unset($find($data, 'tag')->tag);
    $cases['a tag component without a tag'] = $data;
    $data = $load();
    $find($data, 'region')->element = 'region';
    $cases['a region component that also sets an element'] = $data;
    $data = $load();
    $find($data, 'layout')->source = 'tag';
    $cases['a source whose key is another kind'] = $data;
    $data = $load();
    unset($find($data, 'region')->module);
    $cases['classes without a module'] = $data;
    $data = $load();
    $data->families[0]->global_class = 'apex-not-external';
    $cases['a non-external family with a real class'] = $data;
    $data = $load();
    unset($data->labels);
    $cases['a registry without labels'] = $data;
    $data = $load();
    $find($data, 'component')->component = 'no-colon';
    $cases['a component id without a module'] = $data;

    foreach ($cases as $name => $broken) {
      self::assertNotSame([], $this->schemaErrors($broken, $schema), "The schema let through $name.");
    }
  }

  /**
   * The schema can fail: a pattern with a bad id and a bad tier is refused.
   */
  public function testTheSchemaCheckCanGoRed(): void {
    $data = json_decode((string) file_get_contents($this->moduleDir() . '/data/patterns.json'), FALSE, 512, JSON_THROW_ON_ERROR);
    $schema = json_decode((string) file_get_contents($this->moduleDir() . '/data/patterns.schema.json'), FALSE, 512, JSON_THROW_ON_ERROR);
    $data->patterns[0]->id = 'Not An Id';
    $data->patterns[0]->tier = 'luxury';

    self::assertNotSame([], $this->schemaErrors($data, $schema));
  }

  /**
   * The rules a schema cannot state hold for the shipped registry.
   */
  public function testTheShippedRegistryHoldsEveryRule(): void {
    $registry = $this->registry();

    // Floors from the registry as copied on 2026-10-11: 56 patterns, 19
    // families, 15 shapes. They stop a truncated file reading as clean.
    self::assertGreaterThanOrEqual(56, count($registry['patterns']));
    self::assertGreaterThanOrEqual(19, count($registry['families']));
    self::assertGreaterThanOrEqual(15, count($registry['shapes']));
    // Library floors (2026-10-20): the 9 groups, and the 3 fixture components.
    self::assertCount(9, $registry['library']['groups']);
    // Foundations (B3b, 2026-10-20): 14 token families.
    self::assertCount(14, $registry['foundations']);
    // Component list (E1b + E1c, 2026-10-20): 72 components, 71 families.
    self::assertGreaterThanOrEqual(72, count($registry['components']));
    self::assertGreaterThanOrEqual(71, count($registry['families']));

    self::assertSame([], $this->problems($registry));
  }

  /**
   * Each rule goes red on its own planted violation.
   */
  public function testEveryRuleGoesRedOnPlantedViolation(): void {
    $cases = [
      'a duplicate id' => function (array $r): array {
        $r['patterns'][1]['id'] = $r['patterns'][0]['id'];
        return $r;
      },
      'an id that names another family' => function (array $r): array {
        $r['patterns'][0]['id'] = 'pbp.somewhere-else.x';
        return $r;
      },
      'an unknown family' => function (array $r): array {
        $r['patterns'][0]['family'] = 'no-such-family';
        return $r;
      },
      'a global class that is not the family class' => function (array $r): array {
        $r['patterns'][0]['classes']['global'] = 'pb-sl-other';
        return $r;
      },
      'a variant class from another block' => function (array $r): array {
        $r['patterns'][0]['classes']['variant'] = ['pb-sl-other--x'];
        return $r;
      },
      'a slot whose minimum exceeds its maximum' => function (array $r): array {
        $r['patterns'][0]['tree']['slots'] = ['x' => ['min' => 3, 'max' => 1]];
        return $r;
      },
      'a shape id that disagrees with its class' => function (array $r): array {
        $r['shapes'][0]['class'] = 'pb-sl-shape--zzz';
        return $r;
      },
      'a duplicate shape id' => function (array $r): array {
        $r['shapes'][1]['id'] = $r['shapes'][0]['id'];
        return $r;
      },
      'a component id that repeats a pattern id' => function (array $r): array {
        $r['components'][0]['id'] = $r['patterns'][0]['id'];
        return $r;
      },
      'a duplicate component id' => function (array $r): array {
        $r['components'][1]['id'] = $r['components'][0]['id'];
        return $r;
      },
      'a component whose id names another family' => function (array $r): array {
        $r['components'][0]['id'] = 'pbp.somewhere-else.x';
        return $r;
      },
      'a component with an unknown family' => function (array $r): array {
        $r['components'][0]['family'] = 'no-such-family';
        return $r;
      },
      'a component part from another block' => function (array $r): array {
        $r['components'][0]['parts'][] = 'pb-sl-other__x';
        return $r;
      },
      'a family part from another block' => function (array $r): array {
        $r['families'][0]['parts'] = ['pb-sl-other__x'];
        return $r;
      },
      'a component without the key its source names' => function (array $r): array {
        unset($r['components'][0]['element']);
        return $r;
      },
      'a component with a key its source does not name' => function (array $r): array {
        $r['components'][0]['block'] = 'system_breadcrumb_block';
        return $r;
      },
      'a component with classes but no module' => function (array $r): array {
        $r['components'][0]['classes'] = ['apex-menu__menubar'];
        unset($r['components'][0]['module']);
        return $r;
      },
      'a tag component without its tag key' => function (array $r): array {
        unset($r['components'][$this->indexOfSource($r, 'tag')]['tag']);
        return $r;
      },
      'a region component that also sets an element' => function (array $r): array {
        $r['components'][$this->indexOfSource($r, 'region')]['element'] = 'region';
        return $r;
      },
      'a layout component without its layout key' => function (array $r): array {
        unset($r['components'][$this->indexOfSource($r, 'layout')]['layout']);
        return $r;
      },
      'a view component without its view key' => function (array $r): array {
        unset($r['components'][$this->indexOfSource($r, 'view')]['view']);
        return $r;
      },
      'a field component without its field key' => function (array $r): array {
        unset($r['components'][$this->indexOfSource($r, 'field')]['field']);
        return $r;
      },
      'a component component without its component key' => function (array $r): array {
        unset($r['components'][$this->indexOfSource($r, 'component')]['component']);
        return $r;
      },
      'a component class that is not its family global class' => function (array $r): array {
        $r['components'][$this->indexOfSource($r, 'region')]['classes'] = ['apex-other'];
        return $r;
      },
      'a family that wears a real class without being external' => function (array $r): array {
        unset($r['families'][$this->indexOfFamily($r, 'header')]['external']);
        return $r;
      },
      'a pattern in an external family' => function (array $r): array {
        $r['patterns'][0]['family'] = 'header';
        $r['patterns'][0]['id'] = 'pbp.header.x';
        $r['patterns'][0]['classes']['global'] = 'apex-header';
        $r['patterns'][0]['classes']['variant'] = [];
        return $r;
      },
      'a variant word without a label' => function (array $r): array {
        $r['components'][0]['variants'][] = 'unlabelled-word';
        return $r;
      },
      'a label that no component uses' => function (array $r): array {
        $r['labels']['unused-word'] = 'Unused word';
        return $r;
      },
      'a group that lists an unknown id' => function (array $r): array {
        $r['library']['groups'][0]['items'][] = 'pbp.no.such';
        return $r;
      },
      'an id listed in two groups' => function (array $r): array {
        $r['library']['groups'][1]['items'][] = $r['library']['groups'][6]['items'][0];
        return $r;
      },
      'a pattern that no group lists' => function (array $r): array {
        array_pop($r['library']['groups'][6]['items']);
        return $r;
      },
      'a component that no group lists' => function (array $r): array {
        array_pop($r['library']['groups'][7]['items']);
        return $r;
      },
      'a foundation that no group lists' => function (array $r): array {
        array_pop($r['library']['groups'][0]['items']);
        return $r;
      },
      'a css foundation without tokens' => function (array $r): array {
        $r['foundations'][5]['tokens'] = [];
        return $r;
      },
      'a derived foundation that also lists tokens' => function (array $r): array {
        $r['foundations'][0]['tokens'] = ['--r-text'];
        return $r;
      },
      'a duplicate group id' => function (array $r): array {
        $r['library']['groups'][1]['id'] = $r['library']['groups'][0]['id'];
        return $r;
      },
      'a duplicate group order' => function (array $r): array {
        $r['library']['groups'][1]['order'] = $r['library']['groups'][0]['order'];
        return $r;
      },
    ];
    $clean = $this->registry();
    self::assertSame([], $this->problems($clean), 'The control must start clean.');
    foreach ($cases as $name => $plant) {
      self::assertNotSame([], $this->problems($plant($clean)), "Planting $name was not caught.");
    }
  }

  /**
   * The index of the first component with a source.
   *
   * @param array<string, mixed> $registry
   *   The registry.
   * @param string $source
   *   The source.
   *
   * @return int
   *   The index in `components`.
   */
  private function indexOfSource(array $registry, string $source): int {
    foreach ($registry['components'] as $index => $component) {
      if ($component['source'] === $source) {
        return $index;
      }
    }
    self::fail("No component has source $source.");
  }

  /**
   * The index of a family.
   *
   * @param array<string, mixed> $registry
   *   The registry.
   * @param string $id
   *   The family id.
   *
   * @return int
   *   The index in `families`.
   */
  private function indexOfFamily(array $registry, string $id): int {
    foreach ($registry['families'] as $index => $family) {
      if ($family['id'] === $id) {
        return $index;
      }
    }
    self::fail("No family $id.");
  }

  /**
   * Schema errors, as readable lines.
   *
   * @param object $data
   *   The decoded registry (objects).
   * @param object $schema
   *   The decoded schema (objects).
   * @param string $file
   *   The schema file name, for its id.
   *
   * @return list<string>
   *   The errors.
   */
  private function schemaErrors(object $data, object $schema, string $file = 'patterns.schema.json'): array {
    $storage = new SchemaStorage();
    $storage->addSchema('https://www.drupal.org/project/apex/' . $file, $schema);
    $validator = new Validator(new Factory($storage));
    $validator->validate($data, $schema);
    $lines = [];
    foreach ($validator->getErrors() as $error) {
      $lines[] = sprintf('%s: %s', $error['property'], $error['message']);
    }
    return $lines;
  }

  /**
   * The rules a schema cannot state.
   *
   * @param array<string, mixed> $registry
   *   The registry.
   *
   * @return list<string>
   *   One line per violation; empty when the registry is sound.
   */
  private function problems(array $registry): array {
    $problems = [];
    $families = [];
    foreach ($registry['families'] as $family) {
      $families[$family['id']] = $family;
    }
    $seen = [];
    foreach ($registry['patterns'] as $pattern) {
      $id = $pattern['id'];
      if (isset($seen[$id])) {
        $problems[] = "Duplicate pattern id $id.";
      }
      $seen[$id] = TRUE;
      $family = $pattern['family'];
      if (!isset($families[$family])) {
        $problems[] = "$id names unknown family $family.";
        continue;
      }
      if (!str_starts_with($id, 'pbp.' . $family . '.')) {
        $problems[] = "$id does not start with pbp.$family.";
      }
      $global = $pattern['classes']['global'] ?? '';
      if ($global !== $families[$family]['global_class']) {
        $problems[] = "$id wears $global, not its family's " . $families[$family]['global_class'] . '.';
      }
      foreach ($pattern['classes']['variant'] ?? [] as $variant) {
        if (!str_starts_with($variant, $global . '--')) {
          $problems[] = "$id has variant $variant that does not extend $global.";
        }
      }
      $this->checkSlots($pattern['tree'], $id, $problems);
    }
    $this->componentProblems($registry, $families, $seen, $problems);
    $shapeIds = [];
    foreach ($registry['shapes'] as $shape) {
      if (isset($shapeIds[$shape['id']])) {
        $problems[] = 'Duplicate shape id ' . $shape['id'] . '.';
      }
      $shapeIds[$shape['id']] = TRUE;
      $name = substr($shape['id'], strlen('pbs.'));
      if ($shape['class'] !== 'pb-sl-shape--' . $name) {
        $problems[] = $shape['id'] . ' has class ' . $shape['class'] . '.';
      }
    }
    return $problems;
  }

  /**
   * The rules for family parts, components and library groups.
   *
   * @param array<string, mixed> $registry
   *   The registry.
   * @param array<string, array<string, mixed>> $families
   *   Families by id.
   * @param array<string, bool> $seen
   *   Pattern ids; component ids are added so a clash is caught.
   * @param list<string> $problems
   *   The problems found so far.
   */
  private function componentProblems(array $registry, array $families, array $seen, array &$problems): void {
    foreach ($families as $family) {
      foreach ($family['parts'] ?? [] as $part) {
        if (!str_starts_with($part, $family['global_class'] . '__')) {
          $problems[] = 'Family ' . $family['id'] . " has part $part that does not extend " . $family['global_class'] . '.';
        }
      }
    }
    // Each source names its key: the key has the source's own name.
    $sources = ['bundle', 'element', 'block', 'tag', 'region', 'layout', 'view', 'field', 'component'];
    $keyOfSource = array_combine($sources, $sources);
    $labels = $registry['labels'] ?? [];
    $labelsUsed = [];
    foreach ($families as $family) {
      $external = !empty($family['external']);
      if (!$external && !str_starts_with($family['global_class'], 'pb-sl-')) {
        $problems[] = 'Family ' . $family['id'] . ' wears ' . $family['global_class'] . ' but is not external.';
      }
      if ($external) {
        foreach ($registry['patterns'] as $pattern) {
          if ($pattern['family'] === $family['id']) {
            $problems[] = $pattern['id'] . ' is a pattern in the external family ' . $family['id'] . '.';
          }
        }
      }
    }
    foreach ($registry['components'] as $component) {
      foreach (array_merge($component['variants'] ?? [], $component['states'] ?? []) as $slug) {
        $labelsUsed[(string) $slug] = TRUE;
        if (!isset($labels[(string) $slug])) {
          $problems[] = $component['id'] . " uses the word $slug, which has no label.";
        }
      }
      if (!empty($component['classes']) && isset($families[$component['family']])) {
        $owner = $families[$component['family']];
        if (empty($owner['external']) || $owner['global_class'] !== $component['classes'][0]) {
          $problems[] = $component['id'] . ' wears ' . $component['classes'][0] . ' but its family ' . $owner['id'] . " is not external with that global class.";
        }
      }
      $id = $component['id'];
      if (isset($seen[$id])) {
        $problems[] = "Duplicate id $id (component repeats a pattern or component).";
      }
      $seen[$id] = TRUE;
      $family = $component['family'];
      if (!isset($families[$family])) {
        $problems[] = "$id names unknown family $family.";
        continue;
      }
      if ($id !== 'pbp.' . $family && !str_starts_with($id, 'pbp.' . $family . '.')) {
        $problems[] = "$id is not pbp.$family or pbp.$family.<variant>.";
      }
      foreach ($component['parts'] as $part) {
        if (!str_starts_with($part, $families[$family]['global_class'] . '__')) {
          $problems[] = "$id has part $part that does not extend " . $families[$family]['global_class'] . '.';
        }
      }
      if (isset($component['classes']) && empty($component['module'])) {
        $problems[] = "$id sets classes but names no module.";
      }
      foreach ($keyOfSource as $source => $key) {
        if ($source === $component['source'] && !isset($component[$key])) {
          $problems[] = "$id has source $source but no $key.";
        }
        if ($source !== $component['source'] && isset($component[$key])) {
          $problems[] = "$id has source " . $component['source'] . " but also sets $key.";
        }
      }
    }
    // A label is also used by a pattern: its site types (serves) and its stage
    // width and ground words are shown through the same label map.
    foreach ($registry['patterns'] as $pattern) {
      foreach ($pattern['serves'] ?? [] as $slug) {
        $labelsUsed[(string) $slug] = TRUE;
      }
      foreach (['width', 'ground'] as $key) {
        if (isset($pattern['stage'][$key])) {
          $labelsUsed[(string) $pattern['stage'][$key]] = TRUE;
        }
      }
    }
    foreach (array_keys($labels) as $slug) {
      if (!isset($labelsUsed[(string) $slug])) {
        $problems[] = "The label for $slug is used by no component.";
      }
    }
    foreach ($registry['foundations'] as $foundation) {
      $id = $foundation['id'];
      if (isset($seen[$id])) {
        $problems[] = "Duplicate id $id (foundation repeats another id).";
      }
      $seen[$id] = TRUE;
      if ($foundation['source'] === 'css' && empty($foundation['tokens'])) {
        $problems[] = "$id has source css but lists no tokens.";
      }
      if ($foundation['source'] !== 'css' && isset($foundation['tokens'])) {
        $problems[] = "$id derives its tokens, so it must not list any.";
      }
      if ($foundation['source'] === 'scale' && empty($foundation['scale'])) {
        $problems[] = "$id has source scale but no scale.";
      }
    }
    $groupIds = [];
    $orders = [];
    $placed = [];
    foreach ($registry['library']['groups'] as $group) {
      if (isset($groupIds[$group['id']])) {
        $problems[] = 'Duplicate group id ' . $group['id'] . '.';
      }
      $groupIds[$group['id']] = TRUE;
      if (isset($orders[$group['order']])) {
        $problems[] = 'Group ' . $group['id'] . ' repeats order ' . $group['order'] . '.';
      }
      $orders[$group['order']] = TRUE;
      foreach ($group['items'] as $item) {
        if (!isset($seen[$item])) {
          $problems[] = 'Group ' . $group['id'] . " lists unknown id $item.";
        }
        if (isset($placed[$item])) {
          $problems[] = "$item is listed in group " . $placed[$item] . ' and in group ' . $group['id'] . '.';
        }
        $placed[$item] = $group['id'];
      }
    }
    foreach (array_keys($seen) as $id) {
      if (!isset($placed[$id])) {
        $problems[] = "$id is in no library group.";
      }
    }
  }

  /**
   * Checks every slot's range in a tree.
   *
   * @param array<string, mixed> $node
   *   A tree node.
   * @param string $id
   *   The pattern id, for messages.
   * @param list<string> $problems
   *   The problems found so far.
   */
  private function checkSlots(array $node, string $id, array &$problems): void {
    foreach ($node['slots'] ?? [] as $name => $slot) {
      if ($slot['min'] > $slot['max']) {
        $problems[] = "$id slot $name has min above max.";
      }
      $children = isset($slot['item']) ? [$slot['item']] : ($slot['sequence'] ?? []);
      foreach ($children as $child) {
        $this->checkSlots($child, $id, $problems);
      }
    }
  }

}
