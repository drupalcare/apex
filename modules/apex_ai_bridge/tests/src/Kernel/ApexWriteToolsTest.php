<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_ai_bridge\Kernel;

use PHPUnit\Framework\Attributes\Group;
use Drupal\apex\Service\ThemeDetectionServiceInterface;
use Drupal\apex_ai_bridge\Service\Snapshot\ChangeSnapshotInterface;
use Drupal\apex_color\ColorSettingKey;
use Drupal\Core\DependencyInjection\ContainerBuilder;
use Drupal\KernelTests\KernelTestBase;
use Drupal\Tests\apex_ai_bridge\Stub\ThemeDetectionStub;
use Drupal\Tests\user\Traits\UserCreationTrait;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * The write tools apply what they can, and say what they could not.
 *
 * `RegionColorStateWriter::writeState()` silently skips invalid entries and
 * returns TRUE regardless (RegionColorStateWriter.php:50-88).
 * ::testAnInvalidColorIsReportedAsRejected and
 * ::testAnUnknownRegionIsReportedAsRejected fail if the tool's read-back is
 * removed. Every assertion checks the content of `<theme>.settings` after the
 * call.
 *
 * @group apex_ai_bridge
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[RunTestsInSeparateProcesses]
#[Group('apex_ai_bridge')]
final class ApexWriteToolsTest extends KernelTestBase {

  use UserCreationTrait;

  /**
   * {@inheritdoc}
   *
   * @var list<string>
   */
  protected static $modules = [
    'system',
    'user',
    'key',
    'ai',
    'apex',
    'apex_theme_settings',
    'apex_color',
    'apex_ai_gateway',
    'apex_ai_bridge',
  ];

  /**
   * The theme whose settings are written. Never installed; see the stub.
   */
  private const THEME = 'apex_theme';

  /**
   * The tool plugin manager.
   */
  private object $tools;

  /**
   * The gate, so a test can turn it off.
   */
  private ThemeDetectionStub $themeDetection;

  /**
   * {@inheritdoc}
   */
  public function register(ContainerBuilder $container): void {
    parent::register($container);

    // Replaces the gate, not the mechanism (see the stub).
    $container->register('apex.theme_detection', ThemeDetectionStub::class);
    $container->setAlias(ThemeDetectionServiceInterface::class, 'apex.theme_detection');
  }

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('user');
    $this->installConfig(['apex_color']);
    $this->tools = $this->container->get('plugin.manager.ai.function_calls');
    $this->themeDetection = $this->container->get('apex.theme_detection');
    $this->setUpCurrentUser(permissions: ['administer themes']);
  }

  /**
   * Control: the write tools are discovered at all.
   */
  public function testTheWriteToolsAreDiscovered(): void {
    $definitions = $this->tools->getDefinitions();

    self::assertArrayHasKey('apex_design:set_region_colors', $definitions);
    self::assertArrayHasKey('apex_design:undo_last_change', $definitions);
  }

  /**
   * A valid change reaches config, and the tool reports it.
   */
  public function testValidColorsAreAppliedAndReported(): void {
    $output = $this->setColors(['header' => ['background' => '#1a4b8c', 'text' => '#ffffff']]);

    self::assertSame('#1a4b8c', $this->stored('header', 'background'));
    self::assertSame('#ffffff', $this->stored('header', 'text'));

    self::assertStringContainsString('header.background = #1a4b8c', $output);
    self::assertStringContainsString('header.text = #ffffff', $output);
    self::assertStringContainsString('Undo with apex_undo_last_change', $output);
    self::assertStringNotContainsString('Not applied', $output);
  }

  /**
   * An invalid color is reported as rejected, not silently as success.
   *
   * The writer returns TRUE here and writes nothing.
   */
  public function testAnInvalidColorIsReportedAsRejected(): void {
    $output = $this->setColors(['header' => ['background' => 'chartreuse-ish']]);

    self::assertNull(
      $this->stored('header', 'background'),
      'Precondition for the finding: the writer skipped it.',
    );
    self::assertStringContainsString('Not applied', $output);
    self::assertStringContainsString('header.background (chartreuse-ish)', $output);
    self::assertStringNotContainsString('This is live on the site now', $output);
  }

  /**
   * An unknown region is reported as rejected too.
   */
  public function testAnUnknownRegionIsReportedAsRejected(): void {
    $output = $this->setColors(['not_a_region' => ['background' => '#112233']]);

    self::assertStringContainsString('Not applied', $output);
    self::assertStringContainsString('apex_list_regions', $output);
  }

  /**
   * A partly-valid change reports both halves rather than one verdict.
   */
  public function testAMixedChangeReportsBothHalves(): void {
    $output = $this->setColors([
      'header' => ['background' => '#1a4b8c', 'text' => 'not a color'],
    ]);

    self::assertSame('#1a4b8c', $this->stored('header', 'background'));
    self::assertStringContainsString('header.background = #1a4b8c', $output);
    self::assertStringContainsString('header.text (not a color)', $output);
  }

  /**
   * Undo reports what it actually restored, not what was asked for.
   *
   * The writer skips what it cannot write on the way back as on the way in,
   * so the count has to be taken by reading config afterwards.
   */
  public function testUndoCountsOnlyWhatItActuallyRestored(): void {
    $this->setColors([
      'header' => ['background' => '#123456'],
      'not_a_region' => ['background' => '#654321'],
    ]);

    $output = $this->runTool('apex_design:undo_last_change');

    self::assertStringContainsString(
      'Reverted 1 color setting(s)',
      $output,
      'One key was applied, so one key was reverted.',
    );
  }

  /**
   * Undo puts the previous value back.
   */
  public function testUndoRestoresThePreviousValue(): void {
    $this->setColors(['header' => ['background' => '#111111']]);
    $this->setColors(['header' => ['background' => '#222222']]);
    self::assertSame('#222222', $this->stored('header', 'background'));

    $output = $this->runTool('apex_design:undo_last_change');

    self::assertSame('#111111', $this->stored('header', 'background'));
    self::assertStringContainsString('Reverted 1 color setting(s)', $output);
  }

  /**
   * Undoing the FIRST change clears the key rather than writing a value.
   *
   * A cleared key falls through to the theme's own default; a key written
   * with today's default value does not. Recording an unset key as '' makes
   * the difference.
   */
  public function testUndoOfAFirstChangeClearsTheKey(): void {
    self::assertNull($this->stored('header', 'background'), 'Precondition: unset.');

    $this->setColors(['header' => ['background' => '#333333']]);
    self::assertSame('#333333', $this->stored('header', 'background'));

    $this->runTool('apex_design:undo_last_change');

    self::assertNull(
      $this->stored('header', 'background'),
      'Back to unset, not back to a written default.',
    );
  }

  /**
   * With nothing to undo, the tool says so plainly instead of failing.
   */
  public function testUndoWithAnEmptyStackSaysNothingToUndo(): void {
    $output = $this->runTool('apex_design:undo_last_change');

    self::assertStringContainsString('nothing to undo', $output);
  }

  /**
   * The history is capped, so the stack cannot grow without bound.
   */
  public function testHistoryIsCappedAtTheDeclaredLimit(): void {
    $snapshot = $this->container->get(ChangeSnapshotInterface::class);

    for ($i = 0; $i < 8; $i++) {
      $this->setColors(['header' => ['background' => sprintf('#%06d', $i)]]);
    }

    self::assertSame(
      ChangeSnapshotInterface::HISTORY_LIMIT,
      $snapshot->count(self::THEME),
      'Eight changes, five kept.',
    );
  }

  /**
   * On a non-APEX theme the tool refuses and writes nothing.
   */
  public function testANonApexThemeIsRefused(): void {
    $this->themeDetection->isApex = FALSE;

    $output = $this->setColors(['header' => ['background' => '#1a4b8c']]);

    self::assertStringContainsString('not APEX-based', $output);
    self::assertNull($this->stored('header', 'background'));
  }

  /**
   * Without the permission the tool refuses and writes nothing.
   */
  public function testAUserWithoutThePermissionIsRefused(): void {
    $this->setUpCurrentUser(permissions: []);

    $output = $this->setColors(['header' => ['background' => '#1a4b8c']]);

    self::assertStringContainsString('permission', $output);
    self::assertNull($this->stored('header', 'background'));
  }

  /**
   * Undo needs `administer themes`, like the writes it reverts.
   *
   * The change is made by an account that may make it, so the history holds
   * a real step; the refused undo must leave both the value and the step.
   */
  public function testUndoRefusesAnAccountWithoutAdministerThemes(): void {
    $this->setColors(['header' => ['background' => '#444444']]);
    self::assertSame('#444444', $this->stored('header', 'background'), 'Precondition: one undo step exists.');

    // A read permission of this module: real, but not the one undo needs.
    $user = $this->setUpCurrentUser(permissions: ['view apex theme information']);
    self::assertNotSame(1, (int) $user->id(), 'uid 1 bypasses every check.');

    $output = $this->runTool('apex_design:undo_last_change');

    self::assertStringContainsString('administer themes', $output);
    self::assertStringNotContainsString('Reverted', $output);
    self::assertSame(
      '#444444',
      $this->stored('header', 'background'),
      'The refused undo left the value alone.',
    );
    self::assertSame(
      1,
      $this->container->get(ChangeSnapshotInterface::class)->count(self::THEME),
      'The refused undo did not consume the step.',
    );
  }

  /**
   * A malformed argument is answered, not thrown.
   */
  public function testMalformedJsonIsAnswered(): void {
    $output = $this->setColorsRaw('not json at all');

    self::assertStringContainsString('JSON object', $output);
  }

  /**
   * Runs the write tool with a diff.
   *
   * @param array<string, array<string, string>> $changes
   *   The requested changes.
   *
   * @return string
   *   What the tool would tell a model.
   */
  private function setColors(array $changes): string {
    return $this->setColorsRaw((string) json_encode($changes));
  }

  /**
   * Runs the write tool with a raw argument string.
   *
   * @param string $raw
   *   The `changes` context value, exactly as a model might send it.
   *
   * @return string
   *   What the tool would tell a model.
   */
  private function setColorsRaw(string $raw): string {
    $tool = $this->tools->createInstance('apex_design:set_region_colors');
    $tool->setContextValue('changes', $raw);
    $tool->execute();

    return $tool->getReadableOutput();
  }

  /**
   * Runs a tool that takes no arguments.
   *
   * Named runTool() and not run(): PHPUnit\Framework\TestCase::run() is final.
   *
   * @param string $id
   *   The tool plugin id.
   *
   * @return string
   *   What the tool would tell a model.
   */
  private function runTool(string $id): string {
    $tool = $this->tools->createInstance($id);
    $tool->execute();

    return $tool->getReadableOutput();
  }

  /**
   * The value actually stored for a region attribute.
   *
   * Read through ColorSettingKey, which owns the key shape.
   *
   * @param string $region
   *   The region machine name.
   * @param string $attribute
   *   The color attribute id.
   *
   * @return string|null
   *   The stored value, or NULL when the key is unset.
   */
  private function stored(string $region, string $attribute): ?string {
    $value = $this->config(self::THEME . '.settings')
      ->get(ColorSettingKey::build($region, $attribute));

    return is_string($value) ? $value : NULL;
  }

}
