<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_responsive_image\Kernel;

use Drupal\KernelTests\KernelTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * A site that installed 1.0.0 gets the Screenshot mode from the update.
 */
#[Group('apex_responsive_image')]
#[RunTestsInSeparateProcesses]
final class ScreenshotModeUpdateTest extends KernelTestBase {

  /**
   * The configuration that 1.0.0 did not ship.
   */
  private const NAMES = [
    'image.style.apex_ri_shot_xs',
    'image.style.apex_ri_shot_sm',
    'image.style.apex_ri_shot_md',
    'image.style.apex_ri_shot_lg',
    'image.style.apex_ri_shot_xl',
    'image.style.apex_ri_shot_fallback',
    'apex_responsive_image.responsive_image_mode.apex_shot',
  ];

  /**
   * {@inheritdoc}
   *
   * @var list<string>
   */
  protected static $modules = [
    'system',
    'image',
    'apex',
    'apex_layout',
    'apex_width',
    'apex_theme_settings',
    'apex_responsive_image',
  ];

  /**
   * The update adds what is missing and leaves what a site changed.
   */
  public function testUpdateAddsTheScreenshotMode(): void {
    foreach (self::NAMES as $name) {
      $this->assertTrue($this->config($name)->isNew(), "$name is absent, as on 1.0.0.");
    }

    \Drupal::moduleHandler()->loadInclude('apex_responsive_image', 'php', 'apex_responsive_image.post_update');
    $message = apex_responsive_image_post_update_screenshot_mode();

    foreach (self::NAMES as $name) {
      $this->assertFalse($this->config($name)->isNew(), "$name exists after the update.");
      $this->assertStringContainsString($name, $message);
    }

    // A second run, or a site that already imported the mode, keeps its values.
    $this->config('image.style.apex_ri_shot_xs')->set('label', 'Changed by the site')->save();
    apex_responsive_image_post_update_screenshot_mode();
    $this->assertSame('Changed by the site', $this->config('image.style.apex_ri_shot_xs')->get('label'));
  }

}
