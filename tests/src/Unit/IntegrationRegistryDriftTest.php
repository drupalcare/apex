<?php

declare(strict_types=1);

namespace Drupal\Tests\apex\Unit;

use Drupal\Component\Serialization\Yaml;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Every apex.integrations.yml entry is complete and its stylesheet exists.
 *
 * IntegrationLibraryProvider silently skips a malformed entry and core
 * silently ignores a missing stylesheet, so a typo would quietly style
 * nothing. This makes it red instead.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex')]
final class IntegrationRegistryDriftTest extends TestCase {

  /**
   * Each entry names a module, a library and an existing stylesheet.
   */
  public function testEveryEntryIsCompleteAndItsStylesheetExists(): void {
    $module = dirname(__DIR__, 3);
    $registry = Yaml::decode((string) file_get_contents($module . '/apex.integrations.yml'));
    self::assertIsArray($registry);
    self::assertArrayHasKey('cookies', $registry, 'The registry was not read.');

    $problems = [];
    foreach ($registry as $id => $entry) {
      foreach (['module', 'library', 'css'] as $key) {
        if (!is_array($entry) || !is_string($entry[$key] ?? NULL) || $entry[$key] === '') {
          $problems[] = "{$id}: missing {$key}";
        }
      }
      $css = is_array($entry) ? ($entry['css'] ?? '') : '';
      if (is_string($css) && $css !== '') {
        if (!str_starts_with($css, 'css/integrations/')) {
          $problems[] = "{$id}: stylesheet outside css/integrations/";
        }
        if (!is_file($module . '/' . $css)) {
          $problems[] = "{$id}: {$css} does not exist";
        }
      }
    }

    self::assertSame([], $problems, implode("\n", $problems));
  }

}
