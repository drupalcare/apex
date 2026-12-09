<?php

declare(strict_types=1);

namespace Drupal\Tests\apex\Unit;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Every declared `logger.channel.*` in the suite is injected by something.
 *
 * A `logger.channel.<module>` service costs nothing at runtime: core's
 * `LoggerChannelFactory::get()` constructs `new LoggerChannel($channel)`
 * directly, so `\Drupal::logger('x')` works whether or not the service is
 * declared. A declaration nobody injects is therefore invisible when wrong:
 * a promise in `services.yml` that the module logs through an injected
 * channel.
 *
 * Both ends are read out of the same YAML files (dependency-injection
 * arguments live in `services.yml`, not PHP): a declaration is
 * `logger.channel.x:` as a service key, an injection is `'@logger.channel.x'`
 * as an argument.
 *
 * It does not assert that the injected channel is ever called (a behavior
 * question) or that a module which logs has a channel: `\Drupal::logger()` in
 * a procedural `.module` file is correct Drupal, exempted by
 * `Apex.Objects.NoStaticServiceCall`.
 *
 * @group apex
 */
#[Group('apex')]
final class LoggerChannelInjectionDriftTest extends TestCase {

  /**
   * Every declared channel has at least one injecting argument.
   */
  public function testEveryDeclaredChannelIsInjectedSomewhere(): void {
    $declared = $this->declaredChannels();
    $injected = $this->injectedChannels();

    $this->assertNotEmpty(
      $declared,
      'No logger channel is declared anywhere in modules/apex. If this is '
      . 'empty the scan is broken, not the codebase — every assertion below '
      . 'would then pass by comparing nothing.',
    );
    $this->assertNotEmpty(
      $injected,
      'Nothing in modules/apex injects a logger channel. Same reasoning: an '
      . 'empty scan and a real absence produce identical output here.',
    );

    foreach ($declared as $channel => $where) {
      $this->assertContains(
        $channel,
        $injected,
        $where . ' declares ' . $channel . ', and no services.yml in the '
        . 'suite passes it as an argument. Core builds a channel on demand in '
        . 'LoggerChannelFactory::get(), so this declaration changes nothing '
        . 'at runtime and cannot fail — it is a promise the module logs '
        . 'through an injected channel, made by a module that does not. '
        . 'Either inject it or delete it.',
      );
    }
  }

  /**
   * Returns every declared channel, keyed by id.
   *
   * @return array<string, string>
   *   Channel service id => "file:line" where it is declared.
   */
  private function declaredChannels(): array {
    $found = [];
    foreach ($this->serviceFiles() as $path) {
      $lines = explode("\n", $this->read($path));
      foreach ($lines as $i => $line) {
        if (preg_match('/^\s{2}(logger\.channel\.[a-z0-9_]+):\s*$/', $line, $m) === 1) {
          $found[$m[1]] = $path . ':' . ($i + 1);
        }
      }
    }

    return $found;
  }

  /**
   * Returns every channel passed as a service argument.
   *
   * @return list<string>
   *   Channel service ids, deduplicated.
   */
  private function injectedChannels(): array {
    $found = [];
    foreach ($this->serviceFiles() as $path) {
      preg_match_all(
        "/'@(logger\.channel\.[a-z0-9_]+)'/",
        $this->read($path),
        $matches,
      );
      $found = array_merge($found, $matches[1] ?? []);
    }

    return array_values(array_unique($found));
  }

  /**
   * Returns every services.yml in the suite, excluding the separate project.
   *
   * `apex_builder` is its own drupal.org project with its own gates.
   *
   * @return list<string>
   *   Absolute paths.
   */
  private function serviceFiles(): array {
    $root = dirname(__DIR__, 3);
    $found = [];
    $iterator = new \RecursiveIteratorIterator(
      new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS),
    );
    foreach ($iterator as $file) {
      $path = (string) $file;
      if (str_ends_with($path, '.services.yml')
        && !str_contains($path, 'apex_builder')) {
        $found[] = $path;
      }
    }
    sort($found);

    $this->assertNotEmpty($found, 'No *.services.yml found under ' . $root);

    return $found;
  }

  /**
   * Reads a file, failing loudly when it is not where it is expected.
   *
   * @param string $path
   *   Absolute path.
   *
   * @return string
   *   File contents.
   */
  private function read(string $path): string {
    $contents = file_get_contents($path);
    $this->assertIsString($contents, 'Could not read ' . $path);

    return $contents;
  }

}
