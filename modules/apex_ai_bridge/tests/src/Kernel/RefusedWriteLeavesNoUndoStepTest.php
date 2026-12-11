<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_ai_bridge\Kernel;

use Drupal\apex\Service\ThemeDetectionServiceInterface;
use Drupal\apex_ai_bridge\Service\Snapshot\ChangeSnapshotInterface;
use Drupal\Core\DependencyInjection\ContainerBuilder;
use Drupal\KernelTests\KernelTestBase;
use Drupal\Tests\apex_ai_bridge\Stub\ThemeDetectionStub;
use Drupal\Tests\user\Traits\UserCreationTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * A write that changed nothing must not bank an undo step.
 *
 * Capturing before the write and pushing whether or not it was accepted would
 * leave a step holding the current values, so undo would write them over
 * themselves and report success. The history is five deep and a model's
 * refusals are common, so a run of them would evict the real change.
 *
 * This pins ::commitSettings(): it re-reads each key after the write and
 * records only those whose value differs, so a caller that commits
 * unconditionally is still correct.
 *
 * @see \Drupal\apex_ai_bridge\Service\Snapshot\ChangeSnapshotInterface::commitSettings()
 */
#[Group('apex_ai_bridge')]
#[RunTestsInSeparateProcesses]
final class RefusedWriteLeavesNoUndoStepTest extends KernelTestBase {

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
    'apex_schemes',
    'apex_back_to_top',
    'apex_ai_gateway',
    'apex_ai_bridge',
  ];

  /**
   * The theme whose settings are written.
   */
  private const THEME = 'apex_theme';

  /**
   * A key whose schema carries a Choice constraint.
   *
   * The constraint is the precondition: without one the writer accepts
   * anything. `schemes__mode` is not constrained and would exercise nothing.
   */
  private const KEY = 'back_to_top__icon';

  /**
   * A value the Choice constraint allows, differing from ::START.
   */
  private const GOOD = 'chevron-up';

  /**
   * The value seeded before each test, so `before` is never NULL.
   *
   * An unset setting comes back as its schema default, a different behavior
   * from the one under test.
   */
  private const START = 'arrow-up';

  /**
   * The tool plugin manager.
   */
  private object $tools;

  /**
   * The undo history.
   */
  private ChangeSnapshotInterface $snapshot;

  /**
   * {@inheritdoc}
   */
  public function register(ContainerBuilder $container): void {
    parent::register($container);
    $container->register('apex.theme_detection', ThemeDetectionStub::class);
    $container->setAlias(ThemeDetectionServiceInterface::class, 'apex.theme_detection');
  }

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('user');
    $this->tools = $this->container->get('plugin.manager.ai.function_calls');
    $this->snapshot = $this->container->get(ChangeSnapshotInterface::class);
    $this->setUpCurrentUser(permissions: ['administer themes']);

    $this->container->get('config.factory')
      ->getEditable(self::THEME . '.settings')
      ->set(self::KEY, self::START)
      ->save();
  }

  /**
   * The control: an accepted write does record a step, and undo reverses it.
   *
   * Otherwise "the stack stayed empty" would also pass on a snapshot service
   * that records nothing.
   */
  public function testAnAcceptedWriteRecordsAStepAndUndoReversesIt(): void {
    $this->runTool('apex_design:set_settings', [
      'settings' => sprintf('{"%s":"%s"}', self::KEY, self::GOOD),
    ]);

    self::assertSame(self::GOOD, $this->settingValue(), 'The accepted write did not land, so nothing after this measures the undo stack.');
    self::assertSame(1, $this->snapshot->count(self::THEME), 'An accepted write recorded no undo step.');

    $this->runTool('apex_design:undo_last_change');

    self::assertSame(self::START, $this->settingValue(), 'One undo did not restore the previous value.');
    self::assertSame(0, $this->snapshot->count(self::THEME), 'The undo did not consume its step.');
  }

  /**
   * A wholly refused write leaves the history untouched.
   */
  public function testARefusedWriteRecordsNothing(): void {
    $output = $this->runTool('apex_design:set_settings', [
      'settings' => sprintf('{"%s":"not-a-real-icon"}', self::KEY),
    ]);

    // The refusal is the precondition; otherwise this measures an accepted
    // write.
    self::assertStringContainsString('Not applied', $output, 'The value was NOT refused, so this test is no longer exercising a refused write.');
    self::assertSame(self::START, $this->settingValue(), 'A refused write changed the value.');

    self::assertSame(0, $this->snapshot->count(self::THEME), 'A refused write banked an undo step. That step holds the CURRENT values, so the next undo writes them over themselves and reports success having reverted nothing.');
  }

  /**
   * Refusals do not push a real change out of the five-deep history.
   *
   * The real change must stay reachable after more refusals than the history
   * has room for.
   */
  public function testRefusalsDoNotEvictTheRealChange(): void {
    $this->runTool('apex_design:set_settings', [
      'settings' => sprintf('{"%s":"%s"}', self::KEY, self::GOOD),
    ]);
    self::assertSame(self::GOOD, $this->settingValue());

    // One more than HISTORY_LIMIT.
    for ($i = 0; $i <= ChangeSnapshotInterface::HISTORY_LIMIT; $i++) {
      $this->runTool('apex_design:set_settings', [
        'settings' => sprintf('{"%s":"not-an-icon-%d"}', self::KEY, $i),
      ]);
    }

    self::assertSame(1, $this->snapshot->count(self::THEME), sprintf(
      '%d refused writes changed the history depth.',
      ChangeSnapshotInterface::HISTORY_LIMIT + 1,
    ));

    $this->runTool('apex_design:undo_last_change');

    self::assertSame(self::START, $this->settingValue(), 'The real change was no longer reachable after a run of refusals.');
  }

  /**
   * The value of the key under test, straight from config.
   *
   * @return mixed
   *   The stored value.
   */
  private function settingValue(): mixed {
    return $this->container->get('config.factory')
      ->getEditable(self::THEME . '.settings')
      ->get(self::KEY);
  }

  /**
   * Runs one tool and returns what it would tell a model.
   *
   * @param string $id
   *   The plugin id.
   * @param array<string, mixed> $context
   *   Context values to set.
   *
   * @return string
   *   The readable output.
   */
  private function runTool(string $id, array $context = []): string {
    $tool = $this->tools->createInstance($id);

    foreach ($context as $name => $value) {
      $tool->setContextValue($name, $value);
    }

    $tool->execute();

    return $tool->getReadableOutput();
  }

}
