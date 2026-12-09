<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_form\Kernel;

use Drupal\apex_form\Editor\ApexContentStyles;
use Drupal\apex_form\Service\Editor\ApexStyleInstaller;
use Drupal\apex_form\Service\Editor\ApexStyleInstallerInterface;
use Drupal\apex_form_style_test\Hook\ApexFormStyleTestHooks;
use Drupal\ckeditor5\HTMLRestrictions;
use Drupal\Core\Extension\Dependency;
use Drupal\ckeditor5\Plugin\Editor\CKEditor5;
use Drupal\editor\EditorInterface;
use Drupal\editor\Entity\Editor;
use Drupal\filter\Entity\FilterFormat;
use Drupal\KernelTests\KernelTestBase;
use Drupal\Tests\apex\Traits\ApexThemeInstallTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\Yaml\Yaml;

/**
 * The APEX style installer against core's own Basic HTML and Full HTML.
 *
 * The formats and editors are core's standard-profile config, read from
 * core/profiles/standard, so this runs against what a real site starts with
 * on the installed core (D11 and D12 alike). It also pins the debt the
 * installer carries: it calls the @internal CKEditor5::validatePair() and
 * HTMLRestrictions, and sets the protected Editor::$filterFormat by
 * reflection (ApexStyleInstaller::pairedEditor()). A core change to the
 * first two turns this class red; renaming the property turns
 * testAddEnablesIconsAfterFilterHtml, testBasicHtmlWithIconsValidatesAndRenders
 * and testAddAllowsExactlyTheApexClassesMore red, and
 * testThePairingFailsLoudlyWithoutTheProperty pins that the failure is a
 * ReflectionException, which the installer turns into a message.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_form')]
#[RunTestsInSeparateProcesses]
final class ApexStyleInstallerTest extends KernelTestBase {

  use ApexThemeInstallTrait;

  /**
   * {@inheritdoc}
   *
   * @var list<string>
   */
  protected static $modules = [
    'system',
    'user',
    'file',
    'filter',
    'editor',
    'editor_test',
    'ckeditor5',
    'apex',
    'apex_theme_settings',
    'apex_form',
    'apex_form_style_test',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->skipUnlessApexThemeAvailable();
    $this->installConfig(['filter']);
    foreach (ApexStyleInstallerInterface::FORMATS as $format) {
      FilterFormat::create($this->standardConfig('filter.format.' . $format))->save();
      Editor::create($this->standardConfig('editor.editor.' . $format))->save();
    }
  }

  /**
   * The two formats the owner chose.
   *
   * @return array<string, array{string}>
   *   Format IDs.
   */
  public static function formats(): array {
    return ['basic_html' => ['basic_html'], 'full_html' => ['full_html']];
  }

  /**
   * Add appends every style, records it, and leaves a valid pair.
   */
  #[DataProvider('formats')]
  public function testAddAppendsAValidatedStyleList(string $format): void {
    $this->assertSame([], $this->violations($format), 'Control: core config starts valid.');
    $this->assertFalse($this->installer()->hasAny($format));
    $allowedBefore = $format === 'basic_html' ? $this->allowedHtml($format) : NULL;

    $this->assertSame([], $this->installer()->add($format));

    $raw = $this->snapshot($format)['editor'];
    $this->assertSame(ApexContentStyles::ckeditor5Styles(), $raw['settings']['plugins']['ckeditor5_style']['styles']);
    $this->assertSame(1, count(array_keys($raw['settings']['toolbar']['items'], 'style', TRUE)));
    $record = $raw['third_party_settings']['apex_form'];
    $this->assertSame(ApexContentStyles::ckeditor5Styles(), $record['added_styles']);
    $this->assertTrue($record['added_style_button']);
    // Full HTML has no filter_html, so there are no allowed tags to record.
    $this->assertSame($allowedBefore, $record['original_allowed_html'] ?? NULL);
    $this->assertSame([], $this->violations($format));
    $this->assertTrue($this->installer()->isInstalled($format));
    $this->assertTrue($this->installer()->hasAny($format));
  }

  /**
   * On Basic HTML, Add allows exactly the APEX classes and icon more.
   */
  public function testAddAllowsExactlyTheApexClassesMore(): void {
    $before = HTMLRestrictions::fromString($this->allowedHtml('basic_html'));
    $this->assertSame([], $this->installer()->add('basic_html'));
    $after = HTMLRestrictions::fromString($this->allowedHtml('basic_html'));

    $elements = array_column(ApexContentStyles::ckeditor5Styles(), 'element');
    $elements[] = '<apex-icon name>';
    $expected = HTMLRestrictions::fromString(implode(' ', $elements));
    $added = $after->diff($before);
    $this->assertTrue($added->diff($expected)->allowsNothing(), 'Nothing beyond the APEX classes and the icon element.');
    $this->assertTrue($expected->diff($added)->allowsNothing(), 'Every APEX class, and the icon element.');
    $this->assertTrue($before->diff($after)->allowsNothing(), 'Nothing the site allowed was lost.');
  }

  /**
   * Add refuses, and saves nothing, when it would allow more than its classes.
   *
   * A format whose allowed tags lag behind its editor (here `<cite>`, which
   * Source Editing allows, is missing) would gain that tag from the
   * regeneration; Add must not widen a format beyond its own classes.
   */
  public function testAddRefusesToWidenTheFormatBeyondItsClasses(): void {
    $format = FilterFormat::load('basic_html');
    $config = $format->filters('filter_html')->getConfiguration();
    $config['settings']['allowed_html'] = str_replace('<cite> ', '', $config['settings']['allowed_html']);
    $format->setFilterConfig('filter_html', $config)->save();
    $before = $this->snapshot('basic_html');

    $problems = $this->installer()->add('basic_html');
    $this->assertCount(1, $problems);
    $this->assertStringContainsString('would allow more HTML', (string) $problems[0]);
    $this->assertSame($before, $this->snapshot('basic_html'));
  }

  /**
   * Add enables the icon filter after filter_html and adds the Icon button.
   */
  #[DataProvider('formats')]
  public function testAddEnablesIconsAfterFilterHtml(string $format): void {
    $raw = $this->snapshot($format);
    $this->assertArrayNotHasKey('apex_form_icon', $raw['format']['filters'], 'Control: core config has no icon filter.');
    $this->assertNotContains('apexIcon', $raw['editor']['settings']['toolbar']['items']);

    $this->assertSame([], $this->installer()->add($format));

    $raw = $this->snapshot($format);
    $filter = $raw['format']['filters']['apex_form_icon'];
    $this->assertTrue($filter['status']);
    if (isset($raw['format']['filters']['filter_html'])) {
      $this->assertGreaterThan($raw['format']['filters']['filter_html']['weight'], $filter['weight'], 'The icon filter runs after filter_html.');
      $this->assertStringContainsString('<apex-icon name>', $this->allowedHtml($format));
    }
    $this->assertSame(1, count(array_keys($raw['editor']['settings']['toolbar']['items'], 'apexIcon', TRUE)));
    $record = $raw['editor']['third_party_settings']['apex_form'];
    $this->assertTrue($record['added_icon_filter']);
    $this->assertTrue($record['added_icon_button']);
    $this->assertArrayNotHasKey('icon_filter_weight_before', $record, 'The format stored no icon filter entry before.');
    $this->assertSame([], $this->violations($format));
    $this->assertTrue($this->installer()->isInstalled($format));
  }

  /**
   * Basic HTML with filter_html and the icon filter validates and renders.
   *
   * Reviewer item 2: filter_html at -10 allowing `<apex-icon name>`, the icon
   * filter at 100, CKEditor5::validatePair() with no violation, and an icon
   * in Basic HTML text renders its SVG under an APEX theme. The theme is the
   * fixture apex_form_icon_base_test (tests/themes), so this does not depend
   * on apex_theme shipping icons.
   */
  public function testBasicHtmlWithIconsValidatesAndRenders(): void {
    $this->assertSame([], $this->installer()->add('basic_html'));
    $filters = $this->snapshot('basic_html')['format']['filters'];
    $this->assertSame(-10, $filters['filter_html']['weight']);
    $this->assertSame(100, $filters['apex_form_icon']['weight']);
    $this->assertSame([], $this->violations('basic_html'));

    $this->activateApexTheme('apex_form_icon_base_test');
    $build = [
      '#type' => 'processed_text',
      '#text' => '<p>Call <apex-icon name="call"></apex-icon> us</p>',
      '#format' => 'basic_html',
    ];
    $output = (string) $this->container->get('renderer')->renderInIsolation($build);
    $svg = trim((string) file_get_contents(__DIR__ . '/../../themes/apex_form_icon_base_test/wysiwyg-icons/call.svg'));
    $this->assertStringStartsWith('<svg ', $svg, 'Control: the fixture icon exists.');
    $this->assertStringContainsString('Call ' . $svg . ' us', $output);
    $this->assertStringNotContainsString('<apex-icon', $output);
  }

  /**
   * A site that enabled the icon filter and button itself keeps both.
   */
  public function testSiteEnabledIconsAreNeitherRecordedNorRemoved(): void {
    $format = FilterFormat::load('basic_html');
    $format->setFilterConfig('apex_form_icon', ['status' => TRUE, 'weight' => 50])->save();
    $editor = Editor::load('basic_html');
    $settings = $editor->getSettings();
    $settings['toolbar']['items'][] = 'apexIcon';
    $editor->setSettings($settings)->save();
    $config = $format->filters('filter_html')->getConfiguration();
    $config['settings']['allowed_html'] .= ' <apex-icon name>';
    FilterFormat::load('basic_html')->setFilterConfig('filter_html', $config)->save();
    $this->assertSame([], $this->violations('basic_html'), 'Control: the seeded pair is valid.');
    $before = $this->snapshot('basic_html');

    $this->assertSame([], $this->installer()->add('basic_html'));
    $record = $this->snapshot('basic_html')['editor']['third_party_settings']['apex_form'];
    $this->assertFalse($record['added_icon_filter']);
    $this->assertFalse($record['added_icon_button']);
    $this->assertSame([], $this->installer()->remove('basic_html'));
    $this->assertSame($before, $this->snapshot('basic_html'));
  }

  /**
   * A stored, disabled icon filter is enabled by Add and put back by Remove.
   */
  public function testADisabledIconFilterComesBackDisabled(): void {
    FilterFormat::load('full_html')->setFilterConfig('apex_form_icon', ['status' => FALSE, 'weight' => 5])->save();
    $before = $this->snapshot('full_html');
    $this->assertSame(5, $before['format']['filters']['apex_form_icon']['weight'], 'Control: the disabled entry is stored.');

    $this->assertSame([], $this->installer()->add('full_html'));
    $after = $this->snapshot('full_html');
    $this->assertTrue($after['format']['filters']['apex_form_icon']['status']);
    $this->assertSame(5, $after['editor']['third_party_settings']['apex_form']['icon_filter_weight_before']);

    $this->assertSame([], $this->installer()->remove('full_html'));
    $this->assertSame($before, $this->snapshot('full_html'));
  }

  /**
   * Remove refuses, and saves nothing, when it would widen the format.
   *
   * After Add, `<cite>` is taken out of the stored allowed tags while Source
   * Editing still allows it: regenerating on Remove would put it back.
   */
  public function testRemoveRefusesToWidenTheFormat(): void {
    $this->assertSame([], $this->installer()->add('basic_html'));
    $format = FilterFormat::load('basic_html');
    $config = $format->filters('filter_html')->getConfiguration();
    $config['settings']['allowed_html'] = str_replace('<cite> ', '', $config['settings']['allowed_html']);
    $this->assertNotSame($format->filters('filter_html')->getConfiguration(), $config, 'Control: <cite> was in the stored value.');
    $format->setFilterConfig('filter_html', $config)->save();
    $before = $this->snapshot('basic_html');

    $problems = $this->installer()->remove('basic_html');
    $this->assertCount(1, $problems);
    $this->assertStringContainsString('would allow more HTML', (string) $problems[0]);
    $this->assertSame($before, $this->snapshot('basic_html'));
    $this->assertTrue($this->installer()->hasAny('basic_html'), 'The record survives a refused Remove.');
  }

  /**
   * The pairing fails with a ReflectionException when the property is absent.
   *
   * Stands in for a core rename of Editor::$filterFormat without editing
   * core: an EditorInterface that is not core's Editor has no such property.
   * validateAndSave() catches exactly this exception type.
   */
  public function testThePairingFailsLoudlyWithoutTheProperty(): void {
    $paired = new \ReflectionMethod(ApexStyleInstaller::class, 'pairedEditor');
    $editor = $this->createStub(EditorInterface::class);
    $this->expectException(\ReflectionException::class);
    $paired->invoke($this->installer(), $editor, FilterFormat::load('basic_html'));
  }

  /**
   * A style the site already has survives Add, first and unchanged.
   */
  public function testASiteStyleSurvivesAdd(): void {
    $own = ['label' => 'Site intro', 'element' => '<p class="site-intro">'];
    $this->seedSiteStyle('basic_html', $own);
    $this->assertSame([], $this->violations('basic_html'), 'Control: the seeded pair is valid.');

    $this->assertSame([], $this->installer()->add('basic_html'));

    $raw = $this->snapshot('basic_html')['editor'];
    $this->assertSame(array_merge([$own], ApexContentStyles::ckeditor5Styles()), $raw['settings']['plugins']['ckeditor5_style']['styles']);
    $this->assertSame(1, count(array_keys($raw['settings']['toolbar']['items'], 'style', TRUE)));
    $this->assertFalse($raw['third_party_settings']['apex_form']['added_style_button']);
    $this->assertStringContainsString('site-intro', $this->allowedHtml('basic_html'));
    $this->assertSame([], $this->violations('basic_html'));
  }

  /**
   * Remove after Add puts both config objects back byte for byte.
   */
  #[DataProvider('formats')]
  public function testRemoveRestoresConfigExactly(string $format): void {
    $before = $this->snapshot($format);
    $this->assertSame([], $this->installer()->add($format));
    $this->assertNotSame($before, $this->snapshot($format), 'Control: Add changed the config.');

    $this->assertSame([], $this->installer()->remove($format));
    $this->assertSame($before, $this->snapshot($format));
    $this->assertFalse($this->installer()->hasAny($format));
  }

  /**
   * With a site style present, Remove keeps it, the button and its HTML.
   */
  public function testRemoveKeepsTheSiteStyle(): void {
    $this->seedSiteStyle('basic_html', ['label' => 'Site intro', 'element' => '<p class="site-intro">']);
    $before = $this->snapshot('basic_html');

    $this->assertSame([], $this->installer()->add('basic_html'));
    $this->assertSame([], $this->installer()->remove('basic_html'));
    $this->assertSame($before, $this->snapshot('basic_html'));
  }

  /**
   * A site-written entry identical to an APEX style is never removed.
   */
  public function testASiteAuthoredIdenticalEntryIsNeverRemoved(): void {
    $identical = ApexContentStyles::ckeditor5Styles()[1];
    $this->seedSiteStyle('basic_html', $identical);
    $this->assertSame([], $this->violations('basic_html'), 'Control: the seeded pair is valid.');
    $before = $this->snapshot('basic_html');

    $this->assertSame([], $this->installer()->add('basic_html'));
    $recorded = $this->snapshot('basic_html')['editor']['third_party_settings']['apex_form']['added_styles'];
    $this->assertNotContains($identical, $recorded);
    $this->assertSame([], $this->installer()->remove('basic_html'));
    $this->assertSame($before, $this->snapshot('basic_html'));
  }

  /**
   * A label or an element the site already uses is skipped, and kept.
   *
   * @param array{label: string, element: string} $own
   *   The site's style, colliding with the APEX "Lead paragraph" on one key.
   */
  #[DataProvider('collisions')]
  public function testACollisionOnOneKeyIsSkippedAndKept(array $own): void {
    $this->seedSiteStyle('basic_html', $own);
    $this->assertSame([], $this->violations('basic_html'), 'Control: the seeded pair is valid.');
    $before = $this->snapshot('basic_html');

    $this->assertSame([], $this->installer()->add('basic_html'));
    $styles = $this->snapshot('basic_html')['editor']['settings']['plugins']['ckeditor5_style']['styles'];
    $this->assertSame($own, $styles[0]);
    $this->assertNotContains(ApexContentStyles::ckeditor5Styles()[0], $styles);
    $this->assertCount(count(ApexContentStyles::STYLES), $styles);
    $this->assertTrue($this->installer()->isInstalled('basic_html'));
    $this->assertSame([], $this->violations('basic_html'));

    $this->assertSame([], $this->installer()->remove('basic_html'));
    $this->assertSame($before, $this->snapshot('basic_html'));
  }

  /**
   * Label-only and element-only collisions with "Lead paragraph".
   *
   * @return array<string, array{array{label: string, element: string}}>
   *   One site style per case.
   */
  public static function collisions(): array {
    return [
      'label only' => [['label' => 'Lead paragraph', 'element' => '<p class="site-lead">']],
      'element only' => [['label' => 'Intro', 'element' => '<p class="apex-text-lead">']],
    ];
  }

  /**
   * A site whose allowed tags are in its own order gets its own bytes back.
   *
   * On Drupal 11 the stored string keeps the site's order. Drupal 12's
   * FilterHtml::setConfiguration() sorts the tags on every save, so there the
   * seeded string is already sorted; the byte-exact round trip holds on both
   * because Remove writes back the string Add recorded.
   */
  public function testReorderedAllowedHtmlRoundTripsExactly(): void {
    $format = FilterFormat::load('basic_html');
    $config = $format->filters('filter_html')->getConfiguration();
    $original = $config['settings']['allowed_html'];
    $reordered = str_replace(
      ['<br> <p>', '<a hreflang href>', '<ol start type>'],
      ['<p> <br>', '<a href hreflang>', '<ol type start>'],
      $original,
    );
    $this->assertNotSame($original, $reordered, 'Control: the order changed.');
    $config['settings']['allowed_html'] = $reordered;
    $format->setFilterConfig('filter_html', $config)->save();
    $this->assertSame([], $this->violations('basic_html'), 'Control: the reordered pair is valid.');
    $before = $this->snapshot('basic_html');

    $this->assertSame([], $this->installer()->add('basic_html'));
    $this->assertStringContainsString('<p class="apex-text-lead', $this->allowedHtml('basic_html'));
    $this->assertSame([], $this->installer()->remove('basic_html'));
    $this->assertSame($before, $this->snapshot('basic_html'));
  }

  /**
   * The merge keeps the site's order, and falls back to core's string.
   */
  public function testMergeAllowedHtmlKeepsOrderAndFallsBack(): void {
    $merge = new \ReflectionMethod(ApexStyleInstaller::class, 'mergeAllowedHtml');
    $installer = $this->installer();

    // Same meaning per tag, other order: the stored tokens and order stay;
    // the changed tag takes core's form; a new tag is appended.
    $this->assertSame(
      '<a hreflang href> <p class="x"> <em>',
      $merge->invoke($installer, '<a hreflang href> <p> <cite>', '<p class="x"> <a href hreflang> <em>'),
    );
    // Core's string repeats a tag name, which the per-tag merge cannot
    // express: the merge would mean less than core, so core's string wins.
    $this->assertSame(
      '<p> <p class="a">',
      $merge->invoke($installer, '<br> <p>', '<p> <p class="a">'),
    );
  }

  /**
   * A failing editor save puts the format back and reports it.
   */
  public function testAFailedEditorSaveRestoresTheFormat(): void {
    $before = $this->snapshot('basic_html');
    $this->container->get('state')->set(ApexFormStyleTestHooks::FAIL_KEY, TRUE);

    $problems = $this->installer()->add('basic_html');

    $this->container->get('state')->set(ApexFormStyleTestHooks::FAIL_KEY, FALSE);
    $this->assertCount(1, $problems);
    $this->assertStringContainsString('could not be saved', (string) $problems[0]);
    $this->assertSame($before, $this->snapshot('basic_html'));
  }

  /**
   * Remove with nothing recorded changes nothing.
   */
  public function testRemoveWithoutARecordChangesNothing(): void {
    $before = $this->snapshot('basic_html');
    $this->assertSame([], $this->installer()->remove('basic_html'));
    $this->assertSame($before, $this->snapshot('basic_html'));
  }

  /**
   * A second Add changes nothing.
   */
  public function testAddTwiceIsIdempotent(): void {
    $this->assertSame([], $this->installer()->add('basic_html'));
    $once = $this->snapshot('basic_html');
    $this->assertSame([], $this->installer()->add('basic_html'));
    $this->assertSame($once, $this->snapshot('basic_html'));
  }

  /**
   * When core reports a violation, nothing is saved.
   *
   * Source Editing allowing every class on `<p>` makes core's Style refuse
   * any `<p>` style (StyleSensibleElementConstraintValidator), so the
   * candidate pair is invalid.
   */
  public function testAViolationSavesNothing(): void {
    $editor = Editor::load('basic_html');
    $settings = $editor->getSettings();
    $settings['plugins']['ckeditor5_sourceEditing']['allowed_tags'][] = '<p class>';
    $editor->setSettings($settings)->save();
    $format = FilterFormat::load('basic_html');
    $config = $format->filters('filter_html')->getConfiguration();
    $config['settings']['allowed_html'] = str_replace('<p>', '<p class>', $config['settings']['allowed_html']);
    $format->setFilterConfig('filter_html', $config)->save();
    $this->assertSame([], $this->violations('basic_html'), 'Control: the seeded pair is valid.');
    $before = $this->snapshot('basic_html');

    $this->assertNotSame([], $this->installer()->add('basic_html'));
    $this->assertSame($before, $this->snapshot('basic_html'));
  }

  /**
   * A format whose editor is not CKEditor 5 is refused and left alone.
   */
  public function testANonCkeditor5FormatIsRefused(): void {
    Editor::load('basic_html')->delete();
    Editor::create(['format' => 'basic_html', 'editor' => 'unicorn'])->save();
    $before = $this->snapshot('basic_html');

    $this->assertFalse($this->installer()->isSupported('basic_html'));
    $this->assertNotSame([], $this->installer()->add('basic_html'));
    $this->assertNotSame([], $this->installer()->remove('basic_html'));
    $this->assertSame($before, $this->snapshot('basic_html'));
  }

  /**
   * A format outside the owner's two, or no CKEditor 5 at all, is refused.
   */
  public function testOtherFormatsAndAMissingPluginManagerAreRefused(): void {
    FilterFormat::create($this->standardConfig('filter.format.restricted_html'))->save();
    $this->assertFalse($this->installer()->isSupported('restricted_html'));
    $this->assertNotSame([], $this->installer()->add('restricted_html'));

    $before = $this->snapshot('basic_html');
    $installer = new ApexStyleInstaller(
      $this->container->get('entity_type.manager'),
      $this->container->get('string_translation'),
      NULL,
    );
    $this->assertFalse($installer->isSupported('basic_html'));
    $this->assertNotSame([], $installer->add('basic_html'));
    $this->assertSame($before, $this->snapshot('basic_html'));
  }

  /**
   * Installs an APEX theme, with apex_theme's module dependencies, as default.
   *
   * @param string $theme
   *   The theme: apex_theme or one of its descendants.
   */
  private function activateApexTheme(string $theme = 'apex_theme'): void {
    $all = $this->container->get('extension.list.theme')->getAllAvailableInfo();
    $modules = [];
    foreach ($all['apex_theme']['dependencies'] ?? [] as $dependency) {
      $modules[] = Dependency::createFromString($dependency)->getName();
    }
    $this->container->get('module_installer')->install($modules);
    $this->container->get('theme_installer')->install([$theme]);
    $this->config('system.theme')->set('default', $theme)->save();
    $this->container->get('theme.manager')->resetActiveTheme();
    $this->assertTrue($this->container->get('apex.theme_detection')->isApexTheme(), "Control: $theme is active and APEX.");
  }

  /**
   * The installer service.
   */
  private function installer(): ApexStyleInstallerInterface {
    return $this->container->get(ApexStyleInstallerInterface::class);
  }

  /**
   * Core's standard-profile config object, as shipped.
   *
   * @param string $name
   *   The config name.
   *
   * @return array<string, mixed>
   *   The parsed YAML.
   */
  private function standardConfig(string $name): array {
    return Yaml::parseFile($this->root . '/core/profiles/standard/config/install/' . $name . '.yml');
  }

  /**
   * Seeds one site-owned `<p>` style the way core's format form saves it.
   *
   * @param string $format
   *   The format ID.
   * @param array{label: string, element: string} $style
   *   The style; its element is a `<p class="...">`.
   */
  private function seedSiteStyle(string $format, array $style): void {
    $editor = Editor::load($format);
    $settings = $editor->getSettings();
    $settings['toolbar']['items'][] = 'style';
    $settings['plugins']['ckeditor5_style']['styles'] = [$style];
    $editor->setSettings($settings)->save();
    $filter = FilterFormat::load($format);
    $config = $filter->filters('filter_html')->getConfiguration();
    $config['settings']['allowed_html'] = str_replace('<p>', $style['element'], $config['settings']['allowed_html']);
    $filter->setFilterConfig('filter_html', $config)->save();
  }

  /**
   * Both stored config objects, raw.
   *
   * @param string $format
   *   The format ID.
   *
   * @return array{editor: array<string, mixed>, format: array<string, mixed>}
   *   The raw config data.
   */
  private function snapshot(string $format): array {
    $factory = $this->container->get('config.factory');
    $factory->reset();
    return [
      'editor' => $factory->get('editor.editor.' . $format)->getRawData(),
      'format' => $factory->get('filter.format.' . $format)->getRawData(),
    ];
  }

  /**
   * The stored filter_html allowed tags.
   *
   * @param string $format
   *   The format ID.
   */
  private function allowedHtml(string $format): string {
    return (string) $this->snapshot($format)['format']['filters']['filter_html']['settings']['allowed_html'];
  }

  /**
   * Core's own verdict on the stored pair.
   *
   * @param string $format
   *   The format ID.
   *
   * @return list<string>
   *   One "path: message" per violation.
   */
  private function violations(string $format): array {
    $storage = $this->container->get('entity_type.manager');
    $storage->getStorage('editor')->resetCache();
    $storage->getStorage('filter_format')->resetCache();
    $messages = [];
    foreach (CKEditor5::validatePair(Editor::load($format), FilterFormat::load($format)) as $violation) {
      $messages[] = $violation->getPropertyPath() . ': ' . $violation->getMessage();
    }
    return $messages;
  }

}
