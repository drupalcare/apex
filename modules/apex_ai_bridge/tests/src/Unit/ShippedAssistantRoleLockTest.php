<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_ai_bridge\Unit;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

/**
 * Every shipped assistant restricts itself to a role, rather than to everyone.
 *
 * Contrib reads `roles: {  }` as "all roles are allowed", which would make the
 * assistants reachable by every authenticated user.
 * `AiAssistantApiRunner::userHasAccess()` runs at
 * `AiAssistantApiRunner.php:407`, just before the provider call, so this lock
 * is what stands between an account and a paid API call; APEX's own surfaces
 * gate on permissions separately.
 *
 * A Unit test, not Kernel: `AssistantConfigKeyDriftTest` skips without
 * `ai_assistant_api`, and an access gate must not inherit a skip that reports
 * green. Reading the YAML needs no container.
 *
 * It re-implements contrib's truthiness scan: `userHasAccess()` builds the
 * chosen roles from entries whose value is truthy, so `{ administrator: 0 }`
 * is non-empty yet allows everyone.
 *
 * @see \Drupal\Tests\apex_ai_bridge\Kernel\AssistantConfigKeyDriftTest
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_ai_bridge')]
final class ShippedAssistantRoleLockTest extends TestCase {

  /**
   * The role every shipped assistant is locked to.
   */
  private const REQUIRED_ROLE = 'administrator';

  /**
   * How many assistant files this module ships, as a floor under the scan.
   */
  private const MINIMUM_FILES = 2;

  /**
   * Every shipped assistant names at least one role, so it refuses the rest.
   */
  public function testEveryAssistantIsLockedToRole(): void {
    $files = $this->shippedAssistantFiles();

    // Control: a mis-pointed glob yields no files and every assertion below
    // would pass having read nothing.
    self::assertGreaterThanOrEqual(
      self::MINIMUM_FILES,
      count($files),
      sprintf(
        'Only %d assistant file(s) found. The scan is wrong, so the assertions '
        . 'below are passing on an empty list.',
        count($files),
      ),
    );

    foreach ($files as $path) {
      $parsed = Yaml::parseFile($path);
      self::assertIsArray($parsed, basename($path) . ' parses as a mapping.');

      self::assertArrayHasKey(
        'roles',
        $parsed,
        basename($path) . ' must ship a roles key. Omitting it is the same as '
        . 'shipping it empty: contrib allows every role when none is chosen.',
      );

      $chosen = $this->rolesContribWouldHonor($parsed['roles']);

      self::assertNotSame(
        [],
        $chosen,
        basename($path) . ' restricts nothing. Contrib reads an empty choice as '
        . '"all roles are allowed" (AiAssistantApiRunner.php:445), so every '
        . 'authenticated user could spend the site\'s AI budget.',
      );

      self::assertContains(
        self::REQUIRED_ROLE,
        $chosen,
        basename($path) . ' must name the administrator role.',
      );
    }
  }

  /**
   * The roles map uses the shape contrib's checkboxes element stores.
   *
   * `AiAssistantForm.php:419` stores a checked box as `role_id => role_id`,
   * and `userHasAccess()` calls `hasRole()` on the key. A YAML sequence would
   * ask for role `0` and lock everyone out, administrators included.
   */
  public function testTheRolesMapIsKeyedByRoleId(): void {
    foreach ($this->shippedAssistantFiles() as $path) {
      $roles = Yaml::parseFile($path)['roles'] ?? NULL;
      self::assertIsArray($roles, basename($path));

      foreach (array_keys($roles) as $key) {
        self::assertIsString(
          $key,
          basename($path) . ' has an integer key in roles, so it was written as '
          . 'a YAML sequence. hasRole() would be asked for a numeric role id.',
        );
      }
    }
  }

  /**
   * The detector agrees with contrib on what counts as a restriction.
   *
   * Positive and negative controls. The falsy-values case matters most: an
   * unchecked checkbox stores a non-empty map contrib treats as no
   * restriction.
   */
  public function testTheDetectorMatchesWhatContribReads(): void {
    self::assertSame(
      ['administrator'],
      $this->rolesContribWouldHonor(['administrator' => 'administrator']),
      'A checked box must register as a restriction.',
    );

    self::assertSame(
      [],
      $this->rolesContribWouldHonor([]),
      'An empty map restricts nothing.',
    );

    self::assertSame(
      [],
      $this->rolesContribWouldHonor(['administrator' => 0]),
      'An unchecked box restricts nothing, however non-empty the map looks.',
    );

    self::assertSame(
      [],
      $this->rolesContribWouldHonor('administrator'),
      'A scalar is not a roles map.',
    );
  }

  /**
   * The roles contrib would actually honor, by its own truthiness rule.
   *
   * Mirrors `AiAssistantApiRunner::userHasAccess()` lines 421-427.
   *
   * @param mixed $roles
   *   The raw value of the shipped `roles` key.
   *
   * @return list<string>
   *   The role ids contrib would treat as chosen.
   */
  private function rolesContribWouldHonor(mixed $roles): array {
    if (!is_array($roles)) {
      return [];
    }

    $chosen = [];

    foreach ($roles as $role => $value) {
      if ($value) {
        $chosen[] = (string) $role;
      }
    }

    return $chosen;
  }

  /**
   * The shipped assistant files in this module.
   *
   * @return list<string>
   *   Absolute paths.
   */
  private function shippedAssistantFiles(): array {
    $dir = dirname(__DIR__, 3) . '/config/optional';
    $found = glob($dir . '/ai_assistant_api.ai_assistant.*.yml');

    return is_array($found) ? array_values($found) : [];
  }

}
