<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_overlay_login\Functional;

use Drupal\Tests\apex\Functional\ApexThemeBrowserTestBase;
use Drupal\apex_overlay_login\Plugin\Block\OverlayLoginBlock;
use Drupal\block\BlockInterface;
use Drupal\Component\Serialization\Yaml;
use Drupal\Core\Form\FormState;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * The form half: thirteen settings that live in block config, not theme config.
 *
 * Every value passes through `blockValidate()` and `blockSubmit()`; a real
 * POST differs from a direct call because the browser submits the fields
 * `#states` hides and core's `Number` element validates first. Each input is
 * asserted inside its own vertical tab, since a misgrouped field still renders
 * and saves.
 *
 * `apex_theme` ships a second copy of all thirteen defaults in
 * `config/optional/block.block.apex_theme_loginoverlay.yml`; they agree today
 * and a test pins that. The schema carries `Range` constraints and core's
 * `color_hex` type, compared against `blockForm()` below.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_overlay_login')]
#[RunTestsInSeparateProcesses]
final class OverlayLoginBlockFormTest extends ApexThemeBrowserTestBase {

  /**
   * {@inheritdoc}
   *
   * @var list<string>
   */
  protected static $modules = ['apex_overlay_login', 'block'];

  /**
   * The block apex_theme places in its overlay_login region.
   */
  private const BLOCK_ID = 'apex_theme_loginoverlay';

  /**
   * The theme file that re-declares this plugin's defaults.
   */
  private const THEME_BLOCK_FILE = 'config/optional/block.block.apex_theme_loginoverlay.yml';

  /**
   * Every configurable setting, paired with the vertical tab it belongs to.
   *
   * A list of pairs, not a keyed map: a `key => value` foreach trips the APEX
   * recursive-domain-guard sniff.
   *
   * @var list<array{string, string}>
   */
  private const FIELDS = [
    ['use_menu_login_link', 'trigger_settings'],
    ['trigger_text', 'trigger_settings'],
    ['custom_triggers', 'trigger_settings'],
    ['animation_duration', 'behavior_settings'],
    ['close_on_escape', 'behavior_settings'],
    ['close_on_outside_click', 'behavior_settings'],
    ['focus_trap', 'accessibility_settings'],
    ['announce_to_screen_readers', 'accessibility_settings'],
    ['return_focus_on_close', 'accessibility_settings'],
    ['overlay_color', 'advanced_settings'],
    ['overlay_opacity', 'advanced_settings'],
    ['panel_max_width', 'advanced_settings'],
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $this->drupalLogin($this->drupalCreateUser([
      'administer blocks',
      'access administration pages',
    ]));
  }

  /**
   * The shipped block is installed through the entity API.
   *
   * Without it no UUID is minted, so saving runs
   * `ConfigEntityBase::preSave()`'s uniqueness query with NULL.
   */
  public function testTheShippedBlockIsInstalledThroughTheEntityApi(): void {
    $block = $this->loadBlock();

    $this->assertNotNull(
      $block->uuid(),
      'The block installs with a UUID, so saving it runs a valid query.',
    );
    $this->assertContains(
      'apex_overlay_login',
      $block->getDependencies()['module'] ?? [],
      'Dependencies were calculated by the entity API, not just declared.',
    );
    $this->assertNotNull(
      $this->config('block.block.' . self::BLOCK_ID)
        ->get('_core.default_config_hash'),
      'The provenance marker core writes for default config is recorded.',
    );
  }

  /**
   * The theme places the block, and it is the plugin under test.
   *
   * Without it every other test here would fail with an uninformative 404.
   */
  public function testTheThemePlacesTheBlockInTheOverlayRegion(): void {
    $block = $this->loadBlock();

    $this->assertSame('apex_overlay_login', $block->getPluginId());
    $this->assertSame('overlay_login', $block->getRegion());
    $this->assertSame('apex_theme', $block->getTheme());
    $this->assertTrue($block->status());
  }

  /**
   * The theme re-declares every default the plugin owns, and they agree.
   *
   * Read from the shipped file, not the installed block, which would look the
   * same if core filled the keys in from `defaultConfiguration()`.
   */
  public function testTheThemeShipsASecondCopyOfEveryBlockDefault(): void {
    $shipped = Yaml::decode(
      (string) file_get_contents($this->root . '/' . $this->container->get('extension.list.theme')->getPath('apex_theme') . '/' . self::THEME_BLOCK_FILE),
    )['settings'] ?? [];

    $defaults = $this->pluginDefaults();

    foreach (array_keys($defaults) as $key) {
      $this->assertArrayHasKey(
        $key,
        $shipped,
        sprintf('The theme stopped shipping a value for "%s".', $key),
      );
      $this->assertSame(
        $defaults[$key],
        $shipped[$key],
        sprintf('The theme and the plugin disagree about "%s".', $key),
      );
    }
  }

  /**
   * Every setting has an input, and it is inside the tab that names it.
   *
   * A wrong `#group` renders the field in a collapsed `details` at the bottom,
   * which a bare "the field exists" assertion would pass.
   */
  public function testEverySettingRendersInsideItsOwnVerticalTab(): void {
    $this->drupalGet($this->blockPath());

    foreach (self::FIELDS as [$key, $tab]) {
      $selector = sprintf(
        '#edit-settings-%s [name="settings[%s][%s]"]',
        str_replace('_', '-', $tab),
        $tab,
        $key,
      );
      $this->assertSession()->elementExists('css', $selector);
    }
  }

  /**
   * The trigger text is required only while the toggle that reads it is on.
   *
   * With the toggle off nothing reads the value, so demanding one would block
   * the save.
   */
  public function testTheTriggerTextIsRequiredOnlyWhileTheToggleIsOn(): void {
    $this->submitBlockForm([
      'settings[trigger_settings][use_menu_login_link]' => TRUE,
      'settings[trigger_settings][trigger_text]' => '   ',
    ]);
    $this->assertSession()->pageTextContains(
      'Trigger text is required when using the menu login link.',
    );

    $this->submitBlockForm([
      'settings[trigger_settings][use_menu_login_link]' => FALSE,
      'settings[trigger_settings][trigger_text]' => '',
    ]);
    $this->assertSession()->pageTextNotContains(
      'Trigger text is required when using the menu login link.',
    );
    $this->assertFalse($this->blockSettings()['use_menu_login_link']);
  }

  /**
   * Unchecking the toggle resets the label it gated.
   *
   * `#states` hides the input but the browser still POSTs it, so a non-default
   * label is submitted with the box unchecked.
   */
  public function testUncheckingTheToggleRestoresTheDefaultTriggerTextThroughARealPost(): void {
    $this->submitBlockForm([
      'settings[trigger_settings][use_menu_login_link]' => TRUE,
      'settings[trigger_settings][trigger_text]' => 'Members area',
    ]);
    $this->assertSame('Members area', $this->blockSettings()['trigger_text']);

    // The hidden input still carries the old value, as a browser sends it.
    $this->submitBlockForm([
      'settings[trigger_settings][use_menu_login_link]' => FALSE,
      'settings[trigger_settings][trigger_text]' => 'Members area',
    ]);

    $this->assertSame(
      $this->pluginDefaults()['trigger_text'],
      $this->blockSettings()['trigger_text'],
    );
  }

  /**
   * Custom trigger selectors are not gated by that toggle.
   *
   * The JS binds them regardless, so a reset would delete a working feature.
   */
  public function testCustomTriggersSurviveTheToggleGoingOff(): void {
    $this->submitBlockForm([
      'settings[trigger_settings][use_menu_login_link]' => FALSE,
      'settings[trigger_settings][custom_triggers]' => '.my-login-link',
    ]);

    $this->assertSame('.my-login-link', $this->blockSettings()['custom_triggers']);
  }

  /**
   * The custom-trigger field rejects anything outside the selector alphabet.
   *
   * The value reaches the JS `querySelectorAll()`, so the allowlist keeps
   * markup out.
   */
  public function testCustomTriggerSelectorsRejectCharactersOutsideTheAllowlist(): void {
    $this->submitBlockForm([
      'settings[trigger_settings][custom_triggers]' => '.ok, <script>',
    ]);

    $this->assertSession()->pageTextContains(
      'Custom trigger selectors contain invalid characters.',
    );
    $this->assertSame('', $this->blockSettings()['custom_triggers']);
  }

  /**
   * The backdrop color must be a six-digit hex value.
   *
   * `hexToRgba()` falls back to black for anything else, so a rejected save
   * is what stops a typo silently ignoring the chosen color.
   */
  public function testTheBackdropColorMustBeSixDigitHex(): void {
    $this->submitBlockForm([
      'settings[advanced_settings][overlay_color]' => 'red',
    ]);

    // The required wording: this backdrop has no empty option.
    $this->assertSession()->pageTextContains('must be a six-digit hex color');
    $this->assertSession()->pageTextNotContains('left empty');
    // One error, not two.
    $this->assertSession()->pageTextNotContains(
      // cspell:disable-next-line -- the browser's own message, quoted.
      'Please enter a valid hex color code',
    );
    $this->assertSame(
      $this->pluginDefaults()['overlay_color'],
      $this->blockSettings()['overlay_color'],
    );
  }

  /**
   * The backdrop color is the shared APEX color field, and it is required.
   *
   * Class and pattern prove it comes from `apex.form.color_field_builder`;
   * the shorthand save proves normalization; the empty save proves blank is
   * refused.
   */
  public function testTheBackdropColorIsTheSharedColorField(): void {
    $assert = $this->assertSession();
    $this->drupalGet($this->blockPath());
    $field = $assert->fieldExists('settings[advanced_settings][overlay_color]');
    $this->assertStringContainsString(
      'apex-color-input',
      (string) $field->getAttribute('class'),
    );
    $this->assertSame('^#[a-fA-F0-9]{6}$', $field->getAttribute('pattern'));
    $this->assertTrue($field->hasAttribute('required'));

    $this->submitBlockForm([
      'settings[advanced_settings][overlay_color]' => '#36f',
    ]);
    $this->assertSame('#3366ff', $this->blockSettings()['overlay_color']);

    $this->submitBlockForm([
      'settings[advanced_settings][overlay_color]' => '',
    ]);
    $assert->pageTextContains('Overlay Background Color field is required.');
    $this->assertSame('#3366ff', $this->blockSettings()['overlay_color']);
  }

  /**
   * Each bounded number is rejected outside its range, with our own message.
   *
   * The assertion names the module's message, since core's `Number` element
   * already refuses these.
   */
  public function testEveryBoundedNumberIsRejectedOutsideItsRange(): void {
    $cases = [
      ['settings[behavior_settings][animation_duration]', '5000', 'Animation duration must be between 0 and 2000'],
      ['settings[advanced_settings][overlay_opacity]', '500', 'Overlay opacity must be between 0 and 100'],
      ['settings[advanced_settings][panel_max_width]', '9999', 'Panel max width must be between 200 and 1200'],
    ];

    foreach ($cases as [$field, $value, $message]) {
      $this->submitBlockForm([$field => $value]);
      $this->assertSession()->pageTextContains($message);
    }
  }

  /**
   * The schema states the same bounds as the form.
   *
   * Drift test: the schema's numbers against `blockForm()`'s `#min`/`#max`,
   * since nothing else notices when one layer moves.
   */
  public function testTheSchemaDeclaresTheSameBoundsAsTheForm(): void {
    $schema = Yaml::decode((string) file_get_contents(
      $this->root . '/'
      . $this->container->get('extension.list.module')->getPath('apex_overlay_login')
      . '/config/schema/apex_overlay_login.schema.yml',
    ));
    $mapping = $schema['block.settings.apex_overlay_login']['mapping'];

    $form = $this->buildBlockFormArray();

    // Pairs rather than a keyed map, for the reason FIELDS gives.
    $bounded = [
      ['animation_duration', 'behavior_settings'],
      ['overlay_opacity', 'advanced_settings'],
      ['panel_max_width', 'advanced_settings'],
    ];

    foreach ($bounded as [$key, $group]) {
      $range = $mapping[$key]['constraints']['Range'] ?? NULL;
      $this->assertIsArray(
        $range,
        sprintf('"%s" lost its Range constraint; finding (b) reopened.', $key),
      );
      $this->assertSame(
        $form[$group][$key]['#min'],
        $range['min'],
        sprintf('"%s": schema min disagrees with the form.', $key),
      );
      $this->assertSame(
        $form[$group][$key]['#max'],
        $range['max'],
        sprintf('"%s": schema max disagrees with the form.', $key),
      );
    }

    // The color reuses core's type rather than a hand-rolled Regex.
    $this->assertSame('color_hex', $mapping['overlay_color']['type']);

    // The loop above covers `Range` only; `custom_triggers` is bounded by a
    // `Length` against `#maxlength`.
    $length = $mapping['custom_triggers']['constraints']['Length'] ?? NULL;
    $this->assertIsArray(
      $length,
      '"custom_triggers" must declare a Length: the form enforces #maxlength '
      . 'on submit, but a config import never reaches the form, so storage is '
      . 'the only layer that can bound an imported value.',
    );
    $this->assertSame(
      $form['trigger_settings']['custom_triggers']['#maxlength'],
      $length['max'],
      '"custom_triggers": schema Length disagrees with the form #maxlength.',
    );

    // `overlay_color` is not compared: its bound comes from the `color_hex`
    // type, not a Length.
    $this->assertArrayNotHasKey(
      'Length',
      $mapping['overlay_color']['constraints'] ?? [],
      'If overlay_color ever grows its own Length, the color_hex type has '
      . 'stopped being the single owner of that bound and this comparison '
      . 'needs to cover it too.',
    );
  }

  /**
   * A full round trip: thirteen values in, thirteen values back out.
   *
   * Every key gets a non-default value, so a `blockSubmit()` line reading the
   * wrong form key cannot pass by coincidence.
   */
  public function testEverySettingSurvivesARoundTripThroughTheForm(): void {
    $this->submitBlockForm([
      'settings[trigger_settings][use_menu_login_link]' => TRUE,
      'settings[trigger_settings][trigger_text]' => 'Sign in',
      'settings[trigger_settings][custom_triggers]' => '.header-login, #cta',
      'settings[behavior_settings][animation_duration]' => '150',
      'settings[behavior_settings][close_on_escape]' => FALSE,
      'settings[behavior_settings][close_on_outside_click]' => FALSE,
      'settings[accessibility_settings][focus_trap]' => FALSE,
      'settings[accessibility_settings][announce_to_screen_readers]' => FALSE,
      'settings[accessibility_settings][return_focus_on_close]' => FALSE,
      'settings[advanced_settings][overlay_color]' => '#3366ff',
      'settings[advanced_settings][overlay_opacity]' => '25',
      'settings[advanced_settings][panel_max_width]' => '640',
    ]);

    $settings = $this->blockSettings();

    $this->assertTrue($settings['use_menu_login_link']);
    $this->assertSame('Sign in', $settings['trigger_text']);
    $this->assertSame('.header-login, #cta', $settings['custom_triggers']);
    $this->assertSame(150, $settings['animation_duration']);
    $this->assertFalse($settings['close_on_escape']);
    $this->assertFalse($settings['close_on_outside_click']);
    $this->assertFalse($settings['focus_trap']);
    $this->assertFalse($settings['announce_to_screen_readers']);
    $this->assertFalse($settings['return_focus_on_close']);
    // The popover's top layer ignores z-index, so there is no such setting.
    $this->assertArrayNotHasKey('z_index', $settings);
    $this->assertSame('#3366ff', $settings['overlay_color']);
    $this->assertSame(25, $settings['overlay_opacity']);
    $this->assertSame(640, $settings['panel_max_width']);
  }

  /**
   * Posts the block form, filling only the given fields.
   *
   * Everything else keeps what the form already shows.
   *
   * @param array<string, mixed> $edit
   *   Form values keyed by input name.
   */
  private function submitBlockForm(array $edit): void {
    $this->drupalGet($this->blockPath());
    $this->submitForm($edit, 'Save block');
  }

  /**
   * Returns the configure path of the block under test.
   *
   * @return string
   *   An internal path.
   */
  private function blockPath(): string {
    return 'admin/structure/block/manage/' . self::BLOCK_ID;
  }

  /**
   * Loads the block entity, freshly, from storage.
   *
   * @return \Drupal\block\BlockInterface
   *   The placed Login Overlay block.
   */
  private function loadBlock(): BlockInterface {
    $storage = $this->container->get('entity_type.manager')
      ->getStorage('block');
    $storage->resetCache([self::BLOCK_ID]);
    $block = $storage->load(self::BLOCK_ID);

    $this->assertInstanceOf(BlockInterface::class, $block);

    return $block;
  }

  /**
   * Returns the stored plugin settings of the block under test.
   *
   * @return array<string, mixed>
   *   The block's settings, as saved.
   */
  private function blockSettings(): array {
    return $this->loadBlock()->get('settings');
  }

  /**
   * Returns the plugin's own defaults — the one canonical copy.
   *
   * @return array<string, mixed>
   *   The default configuration.
   */
  private function pluginDefaults(): array {
    $plugin = $this->container->get('plugin.manager.block')
      ->createInstance('apex_overlay_login', []);

    $this->assertInstanceOf(OverlayLoginBlock::class, $plugin);

    return $plugin->defaultConfiguration();
  }

  /**
   * Builds the block's settings form array straight from the plugin.
   *
   * Read from `blockForm()`, not scraped from HTML, so the bounds stay
   * integers.
   *
   * @return array<string, mixed>
   *   The form array `blockForm()` produces.
   */
  private function buildBlockFormArray(): array {
    $plugin = $this->container->get('plugin.manager.block')
      ->createInstance('apex_overlay_login', []);

    $this->assertInstanceOf(OverlayLoginBlock::class, $plugin);

    return $plugin->blockForm([], new FormState());
  }

}
