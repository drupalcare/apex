<?php

declare(strict_types=1);

namespace Drupal\Tests\apex\Kernel;

use Drupal\apex\Event\ApexThemeSettingsEvents;
use Drupal\apex\Event\ThemeSettingsFormEvent;
use Drupal\apex\Form\ApexFormLocation;
use Drupal\apex\Hook\ApexTokenHooks;
use Drupal\apex_form\ApexFormDefaults;
use Drupal\apex_off_canvas\Service\OffCanvas\OffCanvasConfigInterface;
use Drupal\apex_typography\ApexTypographyDefaults;
use Drupal\apex_typography\Service\Typography\TypographyInlineCssBuilderInterface;
use Drupal\Core\Extension\ThemeSettingsProvider;
use Drupal\Core\Form\FormState;
use Drupal\KernelTests\KernelTestBase;
use Drupal\Tests\apex\Traits\ApexThemeInstallTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Pins the reads that pass NO default, with no theme settings stored at all.
 *
 * 30 `get*Setting()` call sites on `ThemeSettingsAccessTrait` pass no default
 * and do not coalesce at the call site; each resolves its default further
 * down (a form builder, a sanitizer, an enum's `coerce()`, or the trait's own
 * `FALSE` for booleans).
 *
 * Core never applies a config-schema `default_value`
 * (`ThemeSettingsProvider::getSetting()` returns `ThemeSettings::get()`), and
 * `apex_theme`'s install preset seeds the keys, so those fallbacks are never
 * exercised on a real site; a stored value never reaches them. They can fail
 * only with the preset absent, which this test creates: no `<theme>.settings`
 * config object at all.
 *
 * Kernel, not Unit with a mocked provider: the premise ("an unseeded key reads
 * back as NULL") is a config-layer fact. `testThePremiseHolds()` measures it
 * against the real provider, with a stored value as positive control.
 *
 * It does not install `apex_theme`:
 * `ThemeDetectionService::isApexBasedTheme('apex_theme')` is TRUE without it
 * (`buildThemeHierarchy()` seeds the theme's own name), and not installing is
 * what keeps the preset genuinely absent.
 *
 * @see \Drupal\apex\Traits\ThemeSettingsAccessTrait
 * @see docs/planning/APEX-FINISH-PLAN.md
 */
#[Group('apex')]
#[RunTestsInSeparateProcesses]
final class DefaultlessSettingReadTest extends KernelTestBase {

  use ApexThemeInstallTrait;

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
    'apex_injector',
    'apex_color',
    'apex_schemes',
    'apex_off_canvas',
    'apex_form',
  ];

  /**
   * The theme whose settings the reads are pointed at.
   */
  private const THEME = 'apex_theme';

  /**
   * Every setting key read with no default, by owning module.
   *
   * `schemes__category` is deliberately absent: nothing in `modules/apex/**`
   * reads it, pinned by `SchemesCategoryRetirementDriftTest`.
   *
   * @var array<string, list<string>>
   */
  private const KEYS = [
    'apex_typography' => [
      'typography__base_size_value',
      'typography__base_size_unit',
      'typography__line_height',
      'typography__date_format',
      'typography__site_name_font_size_sm',
      'typography__site_name_font_size_lg',
      'typography__site_name_unit',
      'typography__title_font_size_sm',
      'typography__title_font_size_lg',
      'typography__title_unit',
    ],
    'apex_injector' => [
      'injector__css_inline_on',
      'injector__css_dynamic_on',
      'injector__js_dynamic_on',
    ],
    'apex_schemes' => [
      'schemes__active',
      'schemes__mode',
      'schemes__ground_set',
    ],
    'apex_off_canvas' => [
      'off_canvas__position',
      'off_canvas__animation_speed',
      'off_canvas__zindex',
      'off_canvas__width_sm_min',
      'off_canvas__width_sm_max',
      'off_canvas__width_lg_min',
      'off_canvas__width_lg_max',
    ],
    'apex_form' => [
      'form__border_style',
    ],
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->skipUnlessApexThemeAvailable();
    // apex_typography's date-format select renders an example date for each
    // option, which needs the date_format entities the module installs.
    $this->installConfig(['system', 'apex_typography']);

    // The theme must be registered for its settings to be readable, and its
    // config absent for the fallbacks to run: core's
    // ThemeSettingsProvider::buildThemeSettings() merges `<theme>.settings`
    // only `if (isset($themes[$theme]))`. Writing core.extension registers
    // the theme without the preset theme_installer would install.
    $this->config('core.extension')->set('theme.' . self::THEME, 0)->save();
    $this->container->get('theme_handler')->reset();
  }

  /**
   * The premise: with no preset, every one of these keys reads back NULL.
   *
   * The positive control shows a stored value is visible through the same
   * provider, so an absent reading is an absence.
   */
  public function testThePremiseHolds(): void {
    $provider = $this->container->get(ThemeSettingsProvider::class);

    $this->assertSame(
      [],
      $this->config(self::THEME . '.settings')->getRawData(),
      'The theme settings config object must not exist for this test to '
      . 'measure anything: a seeded key never reaches a fallback.'
    );

    foreach (self::KEYS as $module => $keys) {
      if (!is_string($module)) {
        continue;
      }
      foreach ($keys as $key) {
        $this->assertNull(
          $provider->getSetting($key, self::THEME),
          sprintf('%s: %s must be unset for the fallback to run.', $module, $key)
        );
      }
    }

    // The positive control.
    $this->store('off_canvas__position', 'left');
    $this->assertSame(
      'left',
      $provider->getSetting('off_canvas__position', self::THEME),
      'The provider must be able to see a stored value, or the NULLs above '
      . 'prove nothing.'
    );
    $this->config(self::THEME . '.settings')->delete();
    $this->container->get('cache.memory')->deleteAll();
  }

  /**
   * Every defaultless read shown in the settings form resolves to its owner.
   *
   * Asserts on the `#default_value` of the element a subscriber builds, since
   * each returns early when its form location is missing and "nothing threw"
   * would pass with zero reads exercised.
   */
  public function testFormReadsResolveToModuleOwnedDefaults(): void {
    $form = $this->dispatchSettingsForm();

    $expected = [
      // apex_typography — resolved by TypographyFormBuilder, which coalesces
      // to TypographyConfig or the defaults class.
      'apex_settings/global/typography_content/typography__base_size/inputs/typography__base_size_value' => ApexTypographyDefaults::GLOBAL_FONT_SIZE,
      'apex_settings/global/typography_content/typography__base_size/inputs/typography__base_size_unit' => ApexTypographyDefaults::SIZE_UNIT,
      'apex_settings/global/typography_content/typography__line_height' => ApexTypographyDefaults::LINE_HEIGHT,
      'apex_settings/global/typography_content/typography__date_format' => ApexTypographyDefaults::DATE_FORMAT,
      'apex_settings/header/typography_settings/site_name_font_sizes/inputs/typography__site_name_font_size_sm' => ApexTypographyDefaults::SITE_NAME_SM,
      'apex_settings/header/typography_settings/site_name_font_sizes/inputs/typography__site_name_font_size_lg' => ApexTypographyDefaults::SITE_NAME_LG,
      'apex_settings/title/typography_settings/title_font_sizes/inputs/typography__title_font_size_sm' => ApexTypographyDefaults::TITLE_SM,
      'apex_settings/title/typography_settings/title_font_sizes/inputs/typography__title_font_size_lg' => ApexTypographyDefaults::TITLE_LG,
      // apex_injector — no builder in between: the trait's own FALSE is the
      // fallback, and it agrees with the schema's `default_value: false`.
      'apex_settings/code_fusion/css_injector/injector__css_inline_on' => FALSE,
      'apex_settings/code_fusion/css_dynamic/injector__css_dynamic_on' => FALSE,
      'apex_settings/code_fusion/js_dynamic/injector__js_dynamic_on' => FALSE,
      // apex_schemes — resolved by the two enums' coerce().
      'apex_settings/predefined_color_schemes/scheme_selection/schemes__active/#controls/schemes__mode' => 'light',
      'apex_settings/predefined_color_schemes/scheme_selection/schemes__active/#controls/schemes__ground_set' => 'neutral',
      // apex_off_canvas — resolved by OffCanvasFormBuilder.
      'apex_settings/nav_offcanvas/region_configuration/position_speed_row/off_canvas__position' => OffCanvasConfigInterface::DEFAULT_POSITION,
      'apex_settings/nav_offcanvas/region_configuration/position_speed_row/off_canvas__animation_speed' => OffCanvasConfigInterface::DEFAULT_ANIMATION_SPEED,
      'apex_settings/nav_offcanvas/region_configuration/off_canvas__zindex' => OffCanvasConfigInterface::DEFAULT_ZINDEX,
      // apex_form — resolved by the shared CSS keyword sanitizer.
      'apex_settings/global/form_elements/form__elements_fieldset/border_row/border_style/inputs/form__border_style' => ApexFormDefaults::BORDER_STYLE,
    ];

    foreach ($expected as $path => $want) {
      if (!is_string($path)) {
        continue;
      }
      $this->assertSame(
        $want,
        $this->defaultValueAt($form, $path),
        sprintf('#default_value at %s', $path)
      );
    }
  }

  /**
   * The unit selects and width pairs, which sit one level deeper.
   *
   * Split out because their paths come from a shared group helper.
   */
  public function testGroupedFormReadsResolveToModuleOwnedDefaults(): void {
    $form = $this->dispatchSettingsForm();

    $siteName = 'apex_settings/header/typography_settings/site_name_font_sizes';
    $title = 'apex_settings/title/typography_settings/title_font_sizes';
    $widths = 'apex_settings/nav_offcanvas/panel_dimensions';

    $expected = [
      $siteName . '/inputs/typography__site_name_unit' => ApexTypographyDefaults::SIZE_UNIT,
      $title . '/inputs/typography__title_unit' => ApexTypographyDefaults::SIZE_UNIT,
      $widths . '/width_small_fieldset/off_canvas__width_sm_min' => OffCanvasConfigInterface::DEFAULT_WIDTH_SM_MIN,
      $widths . '/width_small_fieldset/off_canvas__width_sm_max' => OffCanvasConfigInterface::DEFAULT_WIDTH_SM_MAX,
      $widths . '/width_large_fieldset/off_canvas__width_lg_min' => OffCanvasConfigInterface::DEFAULT_WIDTH_LG_MIN,
      $widths . '/width_large_fieldset/off_canvas__width_lg_max' => OffCanvasConfigInterface::DEFAULT_WIDTH_LG_MAX,
    ];

    foreach ($expected as $path => $want) {
      if (!is_string($path)) {
        continue;
      }
      $this->assertSame(
        $want,
        $this->defaultValueAt($form, $path),
        sprintf('#default_value at %s', $path)
      );
    }
  }

  /**
   * The three render-path reads in TypographyInlineCssBuilder.
   *
   * `typography__line_height` is deliberately left NULL (the calculator then
   * computes the curve), so what is pinned is the base size resolving to 16px.
   */
  public function testRenderPathReadsResolveToModuleOwnedDefaults(): void {
    $css = $this->container
      ->get(TypographyInlineCssBuilderInterface::class)
      ->buildCss(self::THEME);

    $this->assertNotSame('', $css, 'The builder must emit something for this '
      . 'assertion to mean anything.');
    $this->assertStringNotContainsString(
      '0px',
      $css,
      'A base size that fell through to NULL casts to 0 and produces a type '
      . 'scale of zeroes. 16px is the owner constant.'
    );
  }

  /**
   * The parent engine's two reads, which own their own fallback.
   *
   * `ApexTokenHooks` is in the parent, which does not depend on a sub-module,
   * so its `DEFAULT_BASE` is the base the static tokens in `apex-tokens.css`
   * were authored with. With nothing stored the base must resolve to that
   * value and emit no CSS; a read falling through to 0.0 would regenerate the
   * scale from zero.
   *
   * Reached by reflection: the public entry point `hook_page_attachments()`
   * stands down unless an APEX theme is active, and installing one would
   * re-seed the preset.
   */
  public function testParentEngineReadResolvesToItsAuthoredBase(): void {
    $hooks = $this->container->get(ApexTokenHooks::class);
    $method = new \ReflectionMethod($hooks, 'buildOverrideCss');

    $unset = $method->invoke($hooks, self::THEME, 1400.0);

    $this->store('typography__base_size_unit', 'px');
    $this->store('typography__base_size_value', 16.0);
    $stored16 = $method->invoke($hooks, self::THEME, 1400.0);

    $this->store('typography__base_size_value', 20.0);
    $stored20 = $method->invoke($hooks, self::THEME, 1400.0);

    $this->assertSame(
      $stored16,
      $unset,
      'With nothing stored the base must resolve to the authored token base, '
      . 'so the output is byte-identical to storing that value explicitly.'
    );
    $this->assertNotSame(
      $stored16,
      $stored20,
      'The control: a different stored base must change the output, or the '
      . 'assertion above would hold for a read that resolved to anything.'
    );
  }

  /**
   * Builds the settings form and dispatches the APEX settings event.
   *
   * The fixture names only the containers the subscribers gate on; a gate it
   * fails to open shows up as a missing element, not a silent pass.
   *
   * @return array<string, mixed>
   *   The altered form.
   */
  private function dispatchSettingsForm(): array {
    $form = ['apex_settings' => []];
    $formState = new FormState();
    $formState->addBuildInfo('args', [self::THEME]);

    $event = new ThemeSettingsFormEvent($form, $formState, self::THEME);
    foreach ([
      ApexFormLocation::GLOBAL_TYPOGRAPHY_CONTENT,
      ApexFormLocation::HEADER_TYPOGRAPHY,
      ApexFormLocation::GLOBAL_FORM_ELEMENTS,
      ApexFormLocation::GLOBAL_INTERFACE_BEHAVIOR,
    ] as $location) {
      $event->ensureLocationExists($location);
    }

    // Two containers the subscribers test for by raw path.
    $form = $event->getForm();
    $form['apex_settings']['title']['typography_settings'] = [];
    $form['apex_settings']['nav_offcanvas']['region_configuration'] = [];
    $event->setForm($form);

    $this->container->get('event_dispatcher')
      ->dispatch($event, ApexThemeSettingsEvents::FORM_ALTER);

    return $event->getForm();
  }

  /**
   * Writes one theme setting and makes it visible to the provider.
   *
   * `ThemeSettingsProvider` memoizes in the `cache.memory` bin, a
   * `MemoryCache` whose `prepareItem()` checks expiry only, never the
   * cache-tag checksum, so a saved value stays invisible within one process.
   *
   * @param string $key
   *   The setting key.
   * @param mixed $value
   *   The value to store.
   */
  private function store(string $key, mixed $value): void {
    $this->config(self::THEME . '.settings')->set($key, $value)->save();
    $this->container->get('cache.memory')->deleteAll();
  }

  /**
   * Reads the `#default_value` at a slash-delimited form path.
   *
   * @param array<string, mixed> $form
   *   The form array.
   * @param string $path
   *   Slash-delimited keys from the form root to the element.
   *
   * @return mixed
   *   The element's `#default_value`, or a marker when the path is missing.
   */
  private function defaultValueAt(array $form, string $path): mixed {
    $element = $form;
    foreach (explode('/', $path) as $key) {
      if (!is_array($element) || !array_key_exists($key, $element)) {
        return '__MISSING__: ' . $path;
      }
      $element = $element[$key];
    }
    if (!is_array($element) || !array_key_exists('#default_value', $element)) {
      return '__NO_DEFAULT_VALUE__: ' . $path;
    }
    return $element['#default_value'];
  }

}
