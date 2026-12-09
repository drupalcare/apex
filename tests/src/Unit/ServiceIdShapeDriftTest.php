<?php

declare(strict_types=1);

namespace Drupal\Tests\apex\Unit;

use Drupal\Component\Serialization\Yaml;
use Drupal\Tests\apex\Traits\MonorepoRootTrait;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\Group;

/**
 * Every service id follows Drupal core's `{module}.{name}` shape.
 *
 * Service ids follow core (`apex.feature_registry`, `apex_color.utility`), not
 * an `apex.[module].[domain].[capability]` pattern. The shape is gated here so
 * a new id cannot drift without a red test.
 *
 * What passes: an id that starts with the owning file's module name and a
 * dot; core's `logger.channel.{name}` convention; an interface or class
 * alias (a key containing a backslash, used for autowiring); `_defaults`.
 * A `drush.services.yml` is graded against its directory's module name.
 */
#[Group('apex')]
final class ServiceIdShapeDriftTest extends UnitTestCase {

  use MonorepoRootTrait;

  /**
   * Trees graded.
   *
   * @var list<string>
   */
  private const TREES = ['modules/apex', 'modules/apex_builder', 'themes'];

  /**
   * No service id outside the core shape.
   */
  public function testEveryServiceIdFollowsCoreShape(): void {
    $root = self::requireMonorepoRoot();
    $files = 0;
    $ids = 0;
    $bad = [];
    foreach (self::TREES as $tree) {
      $iterator = new \RecursiveIteratorIterator(
        new \RecursiveCallbackFilterIterator(
          new \RecursiveDirectoryIterator($root . '/' . $tree, \FilesystemIterator::SKIP_DOTS),
          static fn (\SplFileInfo $file): bool => !in_array($file->getFilename(), ['node_modules', 'tests'], TRUE),
        ),
      );
      foreach ($iterator as $file) {
        $name = $file->getFilename();
        if (!str_ends_with($name, '.services.yml')) {
          continue;
        }
        $files++;
        // drush.services.yml belongs to the module whose directory holds it.
        $module = $name === 'drush.services.yml'
          ? basename($file->getPath())
          : substr($name, 0, -strlen('.services.yml'));
        $data = Yaml::decode((string) file_get_contents($file->getPathname()));
        $services = is_array($data) ? ($data['services'] ?? []) : [];
        foreach (array_keys(is_array($services) ? $services : []) as $id) {
          $id = (string) $id;
          $ids++;
          if ($id === '_defaults' || str_contains($id, '\\')
            || str_starts_with($id, $module . '.')
            || str_starts_with($id, 'logger.channel.')) {
            continue;
          }
          $bad[] = substr($file->getPathname(), strlen($root) + 1) . ': ' . $id;
        }
      }
    }

    // Control: a scan that read nothing would pass the assertion below.
    $this->assertGreaterThan(30, $files, 'Too few services.yml files found.');
    $this->assertGreaterThan(200, $ids, 'Too few service ids found.');
    $this->assertSame([], $bad, "Service ids outside core's {module}.{name} shape:\n  " . implode("\n  ", $bad));
  }

}
