<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_responsive_image\Unit;

use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\Group;

/**
 * The debug flag's documentation says to rebuild caches after toggling it.
 *
 * `ApexResponsiveImageHooks::pageAttachments()` reads the flag from `state`
 * and attaches no cache metadata, so a page cached before the toggle keeps
 * the old answer. That is the decided contract (Plan B, B6 item 7, option a),
 * following core's own per-environment dev flags, whose form invalidates the
 * container rather than tagging output (`DevelopmentSettingsForm`). The
 * contract only holds if every place that tells a developer how to toggle the
 * flag also tells them to run `drush cr`. The state key is read from the
 * code, so a renamed key fails here rather than leaving stale instructions.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_responsive_image')]
final class DebugFlagRebuildContractDriftTest extends UnitTestCase {

  /**
   * The module root.
   */
  private static function moduleRoot(): string {
    return dirname(__DIR__, 3);
  }

  /**
   * The hook class source.
   */
  private static function hookSource(): string {
    return (string) file_get_contents(
      self::moduleRoot() . '/src/Hook/ApexResponsiveImageHooks.php',
    );
  }

  /**
   * The state key the hook actually reads.
   */
  private static function stateKey(): string {
    $found = preg_match(
      "/->state->get\\('([a-z_.]+)'\\)/",
      self::hookSource(),
      $m,
    );
    self::assertSame(1, $found, 'The hook no longer reads a state key.');

    return $m[1];
  }

  /**
   * The docblock directly above the page_attachments hook.
   */
  private static function hookDocblock(): string {
    $found = preg_match(
      "#/\\*\\*((?:(?!\\*/).)*)\\*/\\s*\\#\\[Hook\\('page_attachments'\\)\\]#s",
      self::hookSource(),
      $m,
    );
    self::assertSame(1, $found, 'No docblock above the page_attachments hook.');

    return $m[1];
  }

  /**
   * The README's `## Debug` section.
   */
  private static function readmeDebugSection(): string {
    $readme = (string) file_get_contents(self::moduleRoot() . '/README.md');
    $found = preg_match('/^## +Debug\s*$(.*?)(?=^## |\z)/ms', $readme, $m);

    return $found === 1 ? $m[1] : '';
  }

  /**
   * Toggle instructions in a text that lack their own `drush cr`.
   *
   * Each `drush state:set KEY` and `drush state:del KEY` must be followed by
   * `drush cr` before the next toggle line; a missing toggle counts too. One
   * rebuild shared by two toggles does not satisfy the earlier one.
   *
   * @param string $text
   *   The docblock or README section.
   * @param string $key
   *   The state key.
   *
   * @return list<string>
   *   The toggle commands that are absent or lack their rebuild.
   */
  private static function togglesMissingRebuild(string $text, string $key): array {
    $missing = [];
    $positions = [];
    foreach (['drush state:set ' . $key, 'drush state:del ' . $key] as $toggle) {
      $at = strpos($text, $toggle);
      if ($at === FALSE) {
        $missing[] = $toggle;
        continue;
      }
      $positions[$toggle] = $at;
    }
    asort($positions);
    $toggles = array_keys($positions);
    foreach ($toggles as $i => $toggle) {
      $from = $positions[$toggle];
      $to = isset($toggles[$i + 1]) ? $positions[$toggles[$i + 1]] : strlen($text);
      if (!str_contains(substr($text, $from, $to - $from), 'drush cr')) {
        $missing[] = $toggle;
      }
    }

    return $missing;
  }

  /**
   * Both the docblock and the README pair every toggle with `drush cr`.
   */
  public function testEveryToggleInstructionIsFollowedByARebuild(): void {
    $key = self::stateKey();

    self::assertSame([], self::togglesMissingRebuild(self::hookDocblock(), $key),
      'The hook docblock toggles the flag without its own `drush cr`.');
    self::assertSame([], self::togglesMissingRebuild(self::readmeDebugSection(), $key),
      'README ## Debug toggles the flag without its own `drush cr`.');
  }

  /**
   * CONTROL: removing only the enable step's rebuild is caught.
   */
  public function testAMissingEnableRebuildIsCaught(): void {
    $ok = "drush state:set k 1\ndrush cr\ndrush state:del k\ndrush cr\n";
    $noEnable = "drush state:set k 1\ndrush state:del k\ndrush cr\n";
    $noDisable = "drush state:set k 1\ndrush cr\ndrush state:del k\n";

    self::assertSame([], self::togglesMissingRebuild($ok, 'k'));
    self::assertSame(['drush state:set k'], self::togglesMissingRebuild($noEnable, 'k'));
    self::assertSame(['drush state:del k'], self::togglesMissingRebuild($noDisable, 'k'));
  }

  /**
   * CONTROL: the section reader finds a section that exists.
   *
   * An empty string from a mis-aimed pattern would fail the test above for
   * the wrong reason; here the known `## Troubleshooting` must be found.
   */
  public function testTheReadmeReaderFindsAKnownSection(): void {
    $readme = (string) file_get_contents(self::moduleRoot() . '/README.md');

    self::assertSame(1, preg_match(
      '/^## +Troubleshooting\s*$(.*?)(?=^## |\z)/ms',
      $readme,
    ));
  }

}
