<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_schemes\Kernel;

use Drupal\apex_schemes\Entity\ColorScheme;
use Drupal\apex_schemes\Entity\ColorSchemeRule;
use Drupal\KernelTests\KernelTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Verifies apex_schemes config entities and theme-settings keys have schema.
 *
 * KernelTestBase enables strict config-schema checking. Saving a
 * ColorScheme and a ColorSchemeRule entity validates every exported
 * property against apex_schemes.scheme.* / apex_schemes.rule.*; saving
 * apex_theme.settings validates the schemes__* keys (defined in the
 * apex_theme base schema). A missing schema entry throws on save.
 */
#[Group('apex_schemes')]
#[RunTestsInSeparateProcesses]
final class ApexSchemesConfigSchemaTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   *
   * @var list<string>
   */
  protected static $modules = [
    'system',
    'block',
    'apex',
    'apex_color',
    'apex_theme_settings',
    'apex_schemes',
  ];

  /**
   * A ColorScheme config entity validates against schema on save.
   */
  public function testColorSchemeEntityHasSchema(): void {
    $scheme = ColorScheme::create([
      'id' => 'test_scheme',
      'label' => 'Test Scheme',
      'description' => 'A scheme for schema validation.',
      'status' => TRUE,
      'weight' => 0,
      'created' => 1000,
      'changed' => 2000,
      'regions' => [
        'apex_page' => [
          'background' => '#ffffff',
          'text' => '#1a1a1a',
          'heading' => '#000000',
          'link' => '#0066cc',
          'link_hover' => '#004499',
          'border' => '#e0e0e0',
          'form_background' => '#f5f5f5',
          'menu_link_text' => '#1a1a1a',
          'menu_link_text_hover' => '#000000',
          'menu_link_bg' => '#ffffff',
          'menu_link_bg_hover' => '#f0f0f0',
          'button_text' => '#1a1a1a',
          'button_text_hover' => '#000000',
          'button_bg' => '#ffffff',
          'button_bg_hover' => '#f0f0f0',
        ],
      ],
      'generation_method' => 'engine',
      'ai_provider' => NULL,
      'harmony_type' => NULL,
      'engine_palette' => [
        'primary' => '#0066cc',
        'secondary' => '#004499',
        'accent' => '#dba617',
        'ink_light' => '#f5f5f5',
        'ink_dark' => '#1a1a1a',
      ],
      'scheme_mode' => 'light',
      'ground_set' => 'tinted',
    ]);
    // Under strict schema checking this save() validates every exported
    // property; a missing schema entry would throw.
    $scheme->save();

    $loaded = ColorScheme::load('test_scheme');
    $this->assertNotNull($loaded);
    $this->assertSame('light', $loaded->get('scheme_mode'));
  }

  /**
   * A ColorSchemeRule config entity validates against schema on save.
   */
  public function testColorSchemeRuleEntityHasSchema(): void {
    $rule = ColorSchemeRule::create([
      'id' => 'test_rule',
      'label' => 'Test Rule',
      'status' => TRUE,
      'weight' => 0,
      'scheme_category' => 'enterprise',
      'scheme_id' => 'corporate_blue',
      'conjunction' => 'and',
      'conditions' => [],
    ]);
    $rule->save();

    $loaded = ColorSchemeRule::load('test_rule');
    $this->assertNotNull($loaded);
    $this->assertSame('enterprise', $loaded->get('scheme_category'));
  }

  /**
   * A rule's page mode and ground set are checked against their vocabularies.
   *
   * The Choice constraints read SchemeMode::values() and GroundSet::values(),
   * so the schema never restates either list. NULL is valid: it means the
   * scheme (custom or signature) owns the answer.
   */
  public function testARuleModeAndGroundSetAreValidated(): void {
    $violations = function (?string $mode, ?string $groundSet): array {
      $data = ColorSchemeRule::create([
        'id' => 'probe',
        'label' => 'Probe',
        'scheme_id' => 'corporate-blue',
        'scheme_mode' => $mode,
        'ground_set' => $groundSet,
      ])->toArray();
      $paths = [];
      foreach ($this->container->get('config.typed')
        ->createFromNameAndData('apex_schemes.rule.probe', $data)
        ->validate() as $violation) {
        $paths[] = $violation->getPropertyPath();
      }
      return $paths;
    };

    // Controls: real values and NULL pass, so the failures below are about
    // the value, not the shape.
    self::assertNotContains('scheme_mode', $violations('dark', 'tinted'));
    self::assertNotContains('ground_set', $violations('dark', 'tinted'));
    self::assertNotContains('scheme_mode', $violations(NULL, NULL));
    self::assertNotContains('ground_set', $violations(NULL, NULL));

    self::assertContains('scheme_mode', $violations('sepia', 'tinted'));
    self::assertContains('ground_set', $violations('dark', 'plaid'));
  }

  /**
   * The schemes__* theme-settings keys validate against schema on save.
   *
   * The schema ships in apex_schemes' own apex_theme.settings mapping, so the
   * keys validate with only the module enabled.
   */
  public function testSchemesThemeSettingsHaveSchema(): void {
    $config = $this->config('apex_theme.settings');
    $config->set('schemes__category', 'enterprise');
    $config->set('schemes__active', 'corporate_blue');
    $config->set('schemes__mode', 'light');
    $config->save();

    $this->assertSame('corporate_blue', $config->get('schemes__active'));
  }

}
