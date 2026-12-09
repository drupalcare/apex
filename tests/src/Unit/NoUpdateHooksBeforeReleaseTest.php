<?php

declare(strict_types=1);

namespace Drupal\Tests\apex\Unit;

use Drupal\Tests\apex\Traits\NoUpdateHooksBeforeReleaseTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * The apex suite ships no update path before its first release.
 *
 * See NoUpdateHooksBeforeReleaseTrait for the ruling and the retirement
 * condition: delete this test at the first tagged release.
 */
#[Group('apex')]
final class NoUpdateHooksBeforeReleaseTest extends TestCase {

  use NoUpdateHooksBeforeReleaseTrait;

  /**
   * Nothing under modules/apex declares an update hook.
   */
  public function testTheSuiteShipsNoUpdateHooks(): void {
    $this->assertShipsNoUpdateHooks(dirname(__DIR__, 3), 500);
  }

  /**
   * The scan finds a planted post-update, so a clean result is meaningful.
   */
  public function testTheScanFindsAPlantedUpdateHook(): void {
    $dir = sys_get_temp_dir() . '/apex-update-hook-probe-' . bin2hex(random_bytes(4));
    mkdir($dir);
    file_put_contents(
      $dir . '/probe.post_update.php',
      "<?php\n\nfunction probe_post_update_something(): void {}\n",
    );
    file_put_contents(
      $dir . '/probe.install',
      "<?php\n\nfunction probe_update_10001(): void {}\n",
    );

    try {
      $this->assertSame([
        'probe.install:3 probe_update_10001()',
        'probe.post_update.php (update-path file)',
        'probe.post_update.php:3 probe_post_update_something()',
      ], $this->findUpdateHooks($dir));
    }
    finally {
      unlink($dir . '/probe.post_update.php');
      unlink($dir . '/probe.install');
      rmdir($dir);
    }
  }

}
