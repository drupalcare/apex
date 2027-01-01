<?php

declare(strict_types=1);

namespace Drupal\Tests\apex\Kernel;

use Drupal\apex\Drush\Commands\ApexLifecycleCommands;
use Drupal\Core\Field\FieldPurger;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\KernelTests\KernelTestBase;
use Drupal\Tests\apex\Traits\ApexThemeInstallTrait;
use Drush\Commands\DrushCommands;
use Drush\Drush;
use League\Container\Container;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Input\InputDefinition;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\BufferedOutput;

/**
 * The suite uninstall changes nothing when core would refuse a module.
 *
 * Core refuses a module while a field of one of its types exists. The command
 * removes the themes before the modules, so without asking first it would leave
 * a site with every module and no theme.
 *
 * The second half is the control: with the field gone, the same command removes
 * the theme and the modules, so the themes themselves are not taken for a
 * reason to refuse.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex')]
#[RunTestsInSeparateProcesses]
final class ApexUninstallRefusalTest extends KernelTestBase {

  use ApexThemeInstallTrait;

  /**
   * {@inheritdoc}
   *
   * @var list<string>
   */
  protected static $modules = [
    'system',
    'user',
    'field',
    'file',
    'image',
    'text',
    'link',
    'options',
    'datetime',
    'datetime_range',
    'block',
    'entity_reference_revisions',
    'paragraphs',
    'apex',
    'apex_widgets',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->skipUnlessApexThemeAvailable();
    if (!class_exists(DrushCommands::class)) {
      $this->markTestSkipped('Drush is not available in this installation.');
    }
    $this->installEntitySchema('user');
    $this->installSchema('user', ['users_data']);
    $this->installEntitySchema('paragraph');
    $this->installConfig(['system']);
    $this->installApexTheme();
  }

  /**
   * Runs apex:uninstall as `--yes` does.
   *
   * @param string $fallback
   *   The fallback theme.
   *
   * @return array{0: int, 1: string}
   *   The exit code and the output with its line breaks collapsed.
   */
  private function runUninstall(string $fallback = 'olivero'): array {
    $input = new ArrayInput(['--yes' => TRUE], new InputDefinition([
      new InputOption('yes'),
      new InputOption('no'),
    ]));
    $output = new BufferedOutput();
    $container = new Container();
    $container->add('input', $input);
    Drush::setContainer($container);

    $command = ApexLifecycleCommands::create(\Drupal::getContainer());
    $command->setInput($input);
    $command->setOutput($output);
    $code = $command->apexUninstall(['fallback-theme' => $fallback]);

    return [$code, (string) preg_replace('/\s+/', ' ', $output->fetch())];
  }

  /**
   * A fallback theme that would be removed as well is refused up front.
   */
  public function testFallbackThatIsRemovedIsRefused(): void {
    $before = $this->config('core.extension')->getRawData();

    [$code, $text] = $this->runUninstall('apex_theme');

    $this->assertSame(DrushCommands::EXIT_FAILURE, $code);
    $this->assertStringContainsString('Nothing was removed', $text);
    $this->assertStringContainsString('--fallback-theme', $text);
    $this->assertSame($before, \Drupal::configFactory()->reset()->get('core.extension')->getRawData());
    $this->assertSame('apex_theme', \Drupal::config('system.theme')->get('default'));
  }

  /**
   * A fallback theme that needs an APEX module is refused up front as well.
   */
  public function testFallbackThatNeedsModuleIsRefused(): void {
    $before = $this->config('core.extension')->getRawData();

    [$code, $text] = $this->runUninstall('apex_fallback_test_theme');

    $this->assertSame(DrushCommands::EXIT_FAILURE, $code);
    $this->assertStringContainsString('Nothing was removed', $text);
    $this->assertStringContainsString('needs apex_widgets', $text);
    $this->assertSame($before, \Drupal::configFactory()->reset()->get('core.extension')->getRawData());
    $this->assertSame('apex_theme', \Drupal::config('system.theme')->get('default'));
  }

  /**
   * A field in use stops the command early; without it the suite goes.
   */
  public function testRefusalChangesNothing(): void {
    $storage = FieldStorageConfig::create([
      'entity_type' => 'user',
      'field_name' => 'test_figure',
      'type' => 'wg_figure',
    ]);
    $storage->save();
    $before = $this->config('core.extension')->getRawData();

    [$code, $text] = $this->runUninstall();

    $this->assertSame(DrushCommands::EXIT_FAILURE, $code);
    $this->assertStringContainsString('Nothing was removed', $text);
    $this->assertStringContainsString('APEX Widgets (apex_widgets):', $text);
    $this->assertStringContainsString('test_figure', $text);
    $this->assertStringNotContainsString('Required by the theme', $text);
    $this->assertStringNotContainsString('<em', $text);
    $this->assertSame($before, \Drupal::configFactory()->reset()->get('core.extension')->getRawData());
    $this->assertSame('apex_theme', \Drupal::config('system.theme')->get('default'));

    $storage->delete();
    // FieldPurger is 11.4+; the module's floor is 11.3, where only the
    // procedural function exists.
    if (class_exists(FieldPurger::class)) {
      \Drupal::service(FieldPurger::class)->purgeBatch(100);
    }
    else {
      field_purge_batch(100);
    }

    [$code, $text] = $this->runUninstall();

    $this->assertSame(DrushCommands::EXIT_SUCCESS, $code, $text);
    $extensions = \Drupal::configFactory()->reset()->get('core.extension')->getRawData();
    $this->assertArrayNotHasKey('apex_theme', $extensions['theme']);
    $this->assertArrayNotHasKey('apex', $extensions['module']);
    $this->assertArrayNotHasKey('apex_widgets', $extensions['module']);
  }

}
