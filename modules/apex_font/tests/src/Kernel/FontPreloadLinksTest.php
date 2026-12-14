<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_font\Kernel;

use Drupal\KernelTests\KernelTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Drupal\Tests\apex\Traits\ApexThemeInstallTrait;

/**
 * The font preload links reach the page head only where the admin asked.
 *
 * Runs hook_page_attachments() for apex_font and checks: nothing is preloaded
 * by default, even for local fonts; each slot's "Preload" toggle adds that
 * slot's file only while its "Load locally" toggle is on; icon fonts preload
 * one file each; every link has rel/as/type/crossorigin, no HTTP Link header,
 * an href under apex_font's font-files, and the theme settings cache tag.
 */
#[Group('apex_font')]
#[RunTestsInSeparateProcesses]
final class FontPreloadLinksTest extends KernelTestBase {

  use ApexThemeInstallTrait;

  private const THEME = 'apex_theme';

  /**
   * {@inheritdoc}
   *
   * @var list<string>
   */
  protected static $modules = [
    'system',
    'file',
    'user',
    'apex',
    'apex_theme_settings',
    'apex_typography',
    'apex_font',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->skipUnlessApexThemeAvailable();
    $this->installConfig(['system']);
    // apex_theme declares module dependencies; install them first, as the
    // other APEX Kernel tests do (MessageDesignAttachTest).
    $this->container->get('module_installer')->install($this->apexThemeModuleDependencies());
    $this->container = \Drupal::getContainer();
    $this->container->get('theme_installer')->install([self::THEME]);
    $this->config('system.theme')->set('default', self::THEME)->save();
    $this->container->get('theme.manager')->setActiveTheme(
      $this->container->get('theme.initialization')->initTheme(self::THEME),
    );
  }

  /**
   * Sets theme settings and returns the page attachments.
   *
   * @param array<string, mixed> $settings
   *   Theme settings to store.
   *
   * @return array<string, mixed>
   *   The attachments array after apex_font's hook ran.
   */
  private function attachments(array $settings): array {
    $config = $this->config(self::THEME . '.settings');
    foreach ($settings as $key => $value) {
      $config->set($key, $value);
    }
    $config->save();
    $attachments = [];
    $this->container->get('module_handler')->invoke('apex_font', 'page_attachments', [&$attachments]);
    return $attachments;
  }

  /**
   * Returns the preload hrefs from an attachments array.
   *
   * @param array<string, mixed> $attachments
   *   The attachments array.
   *
   * @return list<string>
   *   The href of every preload link, in order.
   */
  private function preloadHrefs(array $attachments): array {
    $hrefs = [];
    foreach ($attachments['#attached']['html_head_link'] ?? [] as [$attributes, $header]) {
      $this->assertFalse($header, 'No HTTP Link header is sent.');
      $this->assertSame('preload', $attributes['rel']);
      $this->assertSame('font', $attributes['as']);
      $this->assertSame('font/woff2', $attributes['type']);
      $this->assertSame('anonymous', $attributes['crossorigin']);
      $this->assertMatchesRegularExpression('~/apex_font/assets/font-files/[a-z0-9_-]+/[^/]+\.woff2$~', $attributes['href']);
      $hrefs[] = $attributes['href'];
    }
    return $hrefs;
  }

  /**
   * Local fonts are not preloaded unless their own Preload box is ticked.
   */
  public function testNothingIsPreloadedByDefault(): void {
    $attachments = $this->attachments([
      'font__global' => 'apex-roboto',
      'font__global_local_on' => TRUE,
      'font__heading' => 'apex-playfair-display',
      'font__heading_local_on' => TRUE,
      'font__awesome' => 'fa7',
      'font__awesome_local_on' => TRUE,
    ]);
    $this->assertSame([], $this->preloadHrefs($attachments));
  }

  /**
   * Each ticked slot adds its own file, and only that slot's file.
   */
  public function testEachTickedSlotIsPreloaded(): void {
    $attachments = $this->attachments([
      'font__global' => 'apex-roboto',
      'font__global_local_on' => TRUE,
      'font__global_preload_on' => TRUE,
      'font__heading' => 'apex-playfair-display',
      'font__heading_local_on' => TRUE,
      'font__heading_preload_on' => FALSE,
      'font__awesome' => 'fa7',
      'font__awesome_local_on' => TRUE,
      'font__awesome_preload_on' => TRUE,
      'font__material_symbols' => 'rounded',
      'font__material_symbols_local_on' => TRUE,
      'font__material_symbols_preload_on' => TRUE,
    ]);

    $hrefs = $this->preloadHrefs($attachments);
    $this->assertCount(3, $hrefs);
    $this->assertStringContainsString('/roboto/', $hrefs[0]);
    $this->assertStringEndsWith('/fontawesome-7/fa-solid-900.woff2', $hrefs[1]);
    $this->assertStringEndsWith('/material-symbols/material-symbols-rounded.woff2', $hrefs[2]);
    foreach ($hrefs as $href) {
      $this->assertStringNotContainsString('playfair-display', $href, 'The heading slot was not ticked.');
    }
    $this->assertContains('config:' . self::THEME . '.settings', $attachments['#cache']['tags'] ?? []);
  }

  /**
   * A ticked Preload box does nothing while its font loads from the CDN.
   */
  public function testPreloadNeedsLocalLoading(): void {
    $attachments = $this->attachments([
      'font__global' => 'apex-roboto',
      'font__global_local_on' => FALSE,
      'font__global_preload_on' => TRUE,
      'font__awesome' => 'fa7',
      'font__awesome_local_on' => FALSE,
      'font__awesome_preload_on' => TRUE,
    ]);
    $this->assertSame([], $this->preloadHrefs($attachments));
    // The Google and CDN loading is untouched: the font's Google library and
    // the Font Awesome CDN library are still attached, with their preconnect.
    $libraries = $attachments['#attached']['library'] ?? [];
    $this->assertContains('apex_font/gfex-global-roboto', $libraries);
    $this->assertNotContains('apex_font/gfin-global-roboto', $libraries);
    $preconnects = [];
    foreach ($attachments['#attached']['html_head'] ?? [] as [$element]) {
      if (($element['#attributes']['rel'] ?? NULL) === 'preconnect') {
        $preconnects[] = $element['#attributes']['href'];
      }
    }
    $this->assertContains('https://fonts.googleapis.com', $preconnects);
  }

  /**
   * Heading, site name, title and special slots preload their own files.
   *
   * Headings, the site name and the title ask for the 700 face; the 26 site
   * name and title fonts ship one face each, which the resolver falls back
   * to, so each slot gets the one file the page loads.
   */
  public function testTextSlotsArePreloaded(): void {
    $attachments = $this->attachments([
      'font__heading' => 'apex-playfair-display',
      'font__heading_local_on' => TRUE,
      'font__heading_preload_on' => TRUE,
      'font__site_name' => 'apex-acme',
      'font__site_name_local_on' => TRUE,
      'font__site_name_preload_on' => TRUE,
      'font__title' => 'apex-audiowide',
      'font__title_local_on' => TRUE,
      'font__title_preload_on' => TRUE,
      'font__special' => 'apex-akronim',
      'font__special_local_on' => TRUE,
      'font__special_preload_on' => TRUE,
    ]);
    $hrefs = $this->preloadHrefs($attachments);
    $joined = implode("\n", $hrefs);
    $this->assertCount(4, $hrefs, $joined);
    // Playfair Display ships one variable face (400-900) that covers 700.
    $this->assertStringContainsString('/playfair-display/playfair-display-variable-latin-normal.woff2', $joined);
    $this->assertStringContainsString('/acme/', $joined);
    $this->assertStringContainsString('/audiowide/', $joined);
    $this->assertStringContainsString('/akronim/', $joined);
  }

}
