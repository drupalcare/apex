<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_schemes\Kernel;

use Drupal\apex_schemes\GroundSet;
use Drupal\apex_schemes\SchemeMode;
use Drupal\KernelTests\KernelTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * The shipped grounds are the published grounds — all 20 figures.
 *
 * The reference catalogue has 20 grounds of 32 surfaces each. The engine must
 * reproduce all twenty:
 * - the three neutral figures byte for byte, since the provider serves them;
 * - the seventeen tinted figures within one 1/255 step per channel (two for
 *   borders, derived from a derived value), since they are computed and
 *   OKLCH-to-hex rounding can fall either side of a boundary.
 *
 * `data/ground-reference.json` is read only by the provider and this test, so
 * a green run proves the shipped grounds match the published ones.
 *
 * apex_ai_gateway is absent from the module list: nothing needs a provider.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_schemes')]
#[RunTestsInSeparateProcesses]
final class GroundSetReferenceTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   *
   * @var list<string>
   */
  protected static $modules = [
    'system',
    'file',
    'apex',
    'apex_color',
    'apex_schemes',
  ];

  /**
   * A palette with a loud hue, so a tinted ground could not pass by accident.
   *
   * @var array<string, string>
   */
  private const PALETTE = [
    'primary' => '#b8003a',
    'secondary' => '#0090ff',
    'accent' => '#ff6f30',
    'ink_light' => '#f2f2f1',
    'ink_dark' => '#262724',
  ];

  /**
   * A `primary` seed per published tinted hue.
   *
   * Each hex's OKLCH hue lands within 0.001 degrees of the figure's angle;
   * only the hue survives into a ground.
   *
   * @var array<string, string>
   */
  private const HUE_SEEDS = [
    'Red' => '#9e0102',
    'Orange' => '#723e04',
    'Yellow' => '#b09c08',
    'Green' => '#19972f',
    'Teal' => '#40d2d2',
    'Blue' => '#123780',
    'Purple' => '#b474f4',
    'Pink' => '#fd81c0',
  ];

  /**
   * Largest per-channel difference tolerated on a computed background.
   */
  private const TINT_TOLERANCE = 1;

  /**
   * Largest per-channel difference tolerated on a computed border.
   */
  private const BORDER_TOLERANCE = 2;

  /**
   * Largest hue angle, in degrees, the hex round trip may cost.
   *
   * Not a property of the ground model — see
   * ::testSaturatedIsTintedSteppedUp() for why this measures 8-bit
   * quantization rather than anything the engine decides.
   */
  private const HUE_READBACK_DEGREES = 4.0;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installConfig(['apex']);
  }

  /**
   * Every neutral mode reproduces its published figure, surface for surface.
   *
   * Mixed is composed from the other two bands, so a wrong band assignment
   * would still look plausible.
   */
  public function testEveryNeutralModeReproducesItsPublishedFigure(): void {
    $reference = $this->reference();
    $figures = [
      'light' => 'Neutral Light',
      'dark' => 'Neutral Dark',
      'mixed' => 'Neutral Mixed',
    ];

    foreach ($figures as $mode => $figure) {
      if (!is_string($mode)) {
        continue;
      }
      $scheme = $this->generate($mode, GroundSet::Neutral);
      $surfaces = $reference[$figure]['surfaces'];
      self::assertCount(32, $surfaces, $figure . ' is not 32 surfaces.');

      foreach ($surfaces as $region => $published) {
        self::assertSame(
          $published['background'],
          $scheme[$region]['background'] ?? NULL,
          sprintf('%s / %s background is not the published value.', $figure, $region),
        );
        self::assertSame(
          $published['border'],
          $scheme[$region]['border'] ?? NULL,
          sprintf('%s / %s border is not the published value.', $figure, $region),
        );
      }
    }
  }

  /**
   * Every published tinted figure is reproduced from its hue alone.
   *
   * Seventeen figures: eight hues in each band, plus one mixed. The tinted set
   * is computed because a scheme's hue is whatever its primary is; the
   * catalogue serves here as an oracle, not as data.
   */
  public function testEveryTintedFigureIsReproducedFromItsHue(): void {
    $checked = 0;

    foreach ($this->reference() as $name => $figure) {
      if (!str_starts_with((string) $name, 'Tinted')) {
        continue;
      }

      [$band, $hue] = array_pad(explode(' · ', (string) $name), 2, '');
      $mode = $this->modeFromFigureName($band);
      $seed = self::HUE_SEEDS[$hue] ?? NULL;
      self::assertNotNull($seed, sprintf('No seed for hue "%s".', $hue));

      $scheme = $this->generate(
        $mode,
        GroundSet::Tinted,
        ['primary' => $seed] + self::PALETTE,
      );

      foreach ($figure['surfaces'] as $region => $published) {
        if (!is_string($region)) {
          continue;
        }
        $this->assertHexWithin(
          $published['background'],
          $scheme[$region]['background'] ?? '',
          self::TINT_TOLERANCE,
          sprintf('%s / %s background', $name, $region),
        );
        $this->assertHexWithin(
          $published['border'],
          $scheme[$region]['border'] ?? '',
          self::BORDER_TOLERANCE,
          sprintf('%s / %s border', $name, $region),
        );
      }
      $checked++;
    }

    self::assertSame(
      17,
      $checked,
      'The catalogue no longer publishes 17 tinted figures; the test was '
      . 'written against 8 hues x 2 bands plus one mixed.',
    );
  }

  /**
   * The tinted canvas and reading column stay hue-free; the frame does not.
   *
   * Tinted-only: a neutral scheme has no tint to withhold, so its reading
   * column carries the same trace of hue as everything else.
   */
  public function testTheTintedReadingColumnCarriesNoHue(): void {
    $scheme = $this->generate('light', GroundSet::Tinted);

    foreach (['apex_page', 'main_container', 'content', 'sidebar_first'] as $region) {
      $hex = $scheme[$region]['background'];
      self::assertSame(
        [$hex[1] . $hex[2], $hex[3] . $hex[4]],
        [$hex[3] . $hex[4], $hex[5] . $hex[6]],
        sprintf('%s carries hue; the tinted reading column must not.', $region),
      );
    }

    $frame = $scheme['header']['background'];
    self::assertNotSame(
      $frame[1] . $frame[2],
      $frame[5] . $frame[6],
      'The tinted frame carries no hue at all; the tint never reached it.',
    );
  }

  /**
   * Saturated is Tinted stepped up, and the reading column is untouched.
   *
   * - the frame carries more chroma than tinted;
   * - the hue does not move (same computation, different chroma);
   * - the reading column and canvas are identical to tinted.
   */
  public function testSaturatedIsTintedSteppedUp(): void {
    $tinted = $this->generate('light', GroundSet::Tinted);
    $saturated = $this->generate('light', GroundSet::Saturated);
    $converter = $this->container->get('apex_schemes.oklch_converter');

    // apex_page is pinned and hue-free in every set.
    $paper = [
      'apex_page',
      'content',
      'content_above',
      'content_below',
      'main_container',
      'sidebar_first',
      'sidebar_second',
    ];

    $louder = 0;
    $drift = [];
    foreach ($tinted as $region => $fields) {
      $a = $fields['background'] ?? NULL;
      $b = $saturated[$region]['background'] ?? NULL;
      if (!is_string($a) || !is_string($b)) {
        continue;
      }

      if (in_array($region, $paper, TRUE)) {
        self::assertSame(
          $a,
          $b,
          sprintf('%s is paper in tinted and moved in saturated.', $region),
        );
        continue;
      }

      $ca = $converter->hexToOklch($a);
      $cb = $converter->hexToOklch($b);
      self::assertGreaterThan(
        $ca['c'],
        $cb['c'],
        sprintf('%s carries no more color in saturated than in tinted.', $region),
      );
      $drift[$region] = abs($ca['h'] - $cb['h']);
      $louder++;
    }

    // The hue is the same number on both steps by construction, so this
    // measures the 8-bit round trip: the recovered angle is least precise at
    // the tinted step's low chroma. The bound leaves room for quantization
    // and still catches a real hue change, which is tens of degrees.
    arsort($drift);
    self::assertLessThan(
      self::HUE_READBACK_DEGREES,
      reset($drift),
      sprintf(
        'Hue moved between the two tint steps: %s at %.2f degrees.',
        (string) key($drift),
        reset($drift),
      ),
    );

    self::assertSame(
      25,
      $louder,
      'The frame is not 25 surfaces; the reading-column split has moved.',
    );
  }

  /**
   * The two ground sets are not the same colors.
   *
   * Negative half: a provider returning the neutral set regardless would
   * pass every assertion above.
   */
  public function testTheTwoGroundSetsDiffer(): void {
    $neutral = $this->generate('light', GroundSet::Neutral);
    $tinted = $this->generate('light', GroundSet::Tinted);

    $same = 0;
    foreach ($neutral as $region => $fields) {
      if (($tinted[$region]['background'] ?? NULL) === $fields['background']) {
        $same++;
      }
    }

    self::assertLessThan(
      16,
      $same,
      'Tinted and neutral produced mostly the same grounds — the ground set '
      . 'is either ignored or one path has quietly become the other.',
    );
  }

  /**
   * The palette still drives the foregrounds when the grounds are neutral.
   *
   * Neutral backgrounds must not flatten the whole scheme.
   */
  public function testNeutralGroundsDoNotFlattenTheForegrounds(): void {
    $scheme = $this->generate('light', GroundSet::Neutral);

    $brandish = 0;
    foreach ($scheme as $fields) {
      if (!is_array($fields)) {
        continue;
      }
      foreach (['heading', 'link', 'button_bg'] as $field) {
        $value = $fields[$field] ?? NULL;
        if (is_string($value) && $this->isChromatic($value)) {
          $brandish++;
        }
      }
    }

    self::assertGreaterThan(
      0,
      $brandish,
      'Neutral grounds also drained the foregrounds; the palette should '
      . 'still reach headings, links and buttons.',
    );
  }

  /**
   * A template that names nothing still gets the shipping default.
   *
   * A predefined and a hand-typed scheme are the same act, so silence about
   * backgrounds gets Neutral.
   */
  public function testATemplateWithoutAGroundSetGetsTheDefault(): void {
    $result = $this->generator()->generate($this->template(), 'light');
    self::assertTrue($result->success, implode('; ', $result->errors));

    $published = $this->reference()['Neutral Light']['surfaces'];
    foreach ($published as $region => $values) {
      if (!is_string($region)) {
        continue;
      }
      self::assertSame(
        $values['background'],
        $result->scheme[$region]['background'] ?? NULL,
        sprintf('Region "%s" did not take the default ground.', $region),
      );
    }
  }

  /**
   * A template may no longer declare a ground set of its own.
   *
   * The dropdown owns the fact; `curator.ground_set` is rejected as a parse
   * failure rather than silently ignored.
   */
  public function testATemplateMayNotDeclareItsOwnGroundSet(): void {
    $template = $this->template();
    $template['curator']['ground_set'] = 'neutral';

    $result = $this->generator()->generate($template, 'light');
    self::assertFalse(
      $result->success,
      'A template declared its own ground set and the engine accepted it.',
    );
  }

  /**
   * Random is the one treatment that is not bound to a figure.
   *
   * Random is the only way to reach the engine's ramp-derived grounds, so it
   * is compared with the published Neutral figure; its grounds carry the
   * palette's hue where the neutral ones are near-gray.
   */
  public function testRandomIsNotBoundToThePublishedFigures(): void {
    $random = $this->generate('light', GroundSet::Random);
    $published = $this->reference()['Neutral Light']['surfaces'];

    $same = 0;
    foreach ($published as $region => $values) {
      if (($random[$region]['background'] ?? NULL) === $values['background']) {
        $same++;
      }
    }
    self::assertLessThan(
      16,
      $same,
      'Random reproduced the published neutral figure.',
    );

    // Unbound from Tinted too, or Random would alias it on a matching hue.
    $tinted = $this->generate('light', GroundSet::Tinted);
    $sameAsTinted = 0;
    foreach ($random as $region => $fields) {
      if (!is_array($fields)) {
        continue;
      }
      if (($fields['background'] ?? NULL) === ($tinted[$region]['background'] ?? '')) {
        $sameAsTinted++;
      }
    }
    self::assertLessThan(
      16,
      $sameAsTinted,
      'Random reproduced the tinted figure.',
    );
  }

  /**
   * Random loosens the color and never the polarity.
   *
   * Page mode still decides each region's band, so `light` and `dark` must
   * land on opposite sides. Measured on the reading column, which a mixed
   * page keeps light.
   */
  public function testRandomStillObeysPageMode(): void {
    $light = $this->generate('light', GroundSet::Random);
    $dark = $this->generate('dark', GroundSet::Random);

    self::assertGreaterThan(
      $this->luminance($dark['content']['background']),
      $this->luminance($light['content']['background']),
      'Random ignored the page mode.',
    );
  }

  /**
   * Every mode the vocabulary allows resolves in every bound ground set.
   *
   * A new mode fails here rather than silently serving no grounds. Random
   * must resolve to nothing: an empty pair tells the generator to keep its
   * own ramp-derived grounds.
   */
  public function testEveryModeResolvesInEveryBoundGroundSet(): void {
    $provider = $this->container->get('apex_schemes.ground_set_provider');

    foreach (SchemeMode::values() as $mode) {
      foreach (GroundSet::cases() as $set) {
        $grounds = $provider->groundsFor($set, $mode, '#b8003a');
        $expected = $set->isBound() ? 32 : 0;
        self::assertCount(
          $expected,
          $grounds->backgrounds,
          sprintf('Mode "%s" resolved the wrong %s grounds.', $mode, $set->value),
        );
        self::assertCount($expected, $grounds->borders);
      }
    }
  }

  /**
   * Asserts two hexes are within a per-channel tolerance of each other.
   *
   * @param string $expected
   *   The published hex.
   * @param string $actual
   *   The computed hex.
   * @param int $tolerance
   *   Largest tolerated difference on any one channel.
   * @param string $what
   *   Human label for the failure message.
   */
  private function assertHexWithin(
    string $expected,
    string $actual,
    int $tolerance,
    string $what,
  ): void {
    $a = $this->channels($expected);
    $b = $this->channels($actual);

    foreach ([0, 1, 2] as $i) {
      self::assertLessThanOrEqual(
        $tolerance,
        abs($a[$i] - $b[$i]),
        sprintf(
          '%s: expected %s, got %s (channel %d differs by more than %d).',
          $what,
          $expected,
          $actual,
          $i,
          $tolerance,
        ),
      );
    }
  }

  /**
   * Splits a hex into its three channel values.
   *
   * @param string $hex
   *   A 6-digit hex, with or without the leading hash.
   *
   * @return array{int, int, int}
   *   The RGB channels.
   */
  private function channels(string $hex): array {
    $hex = ltrim($hex, '#');
    self::assertSame(6, strlen($hex), 'Not a 6-digit hex: ' . $hex);

    return [
      (int) hexdec(substr($hex, 0, 2)),
      (int) hexdec(substr($hex, 2, 2)),
      (int) hexdec(substr($hex, 4, 2)),
    ];
  }

  /**
   * Reads the mode out of a published figure's title.
   *
   * @param string $band
   *   The part of the title before the hue, e.g. "Tinted Dark".
   *
   * @return string
   *   A page mode.
   */
  private function modeFromFigureName(string $band): string {
    return match (TRUE) {
      str_contains($band, 'Dark') => 'dark',
      str_contains($band, 'Mixed') => 'mixed',
      default => 'light',
    };
  }

  /**
   * Generates a scheme and returns its regions.
   *
   * @param string $mode
   *   The page mode.
   * @param \Drupal\apex_schemes\GroundSet $set
   *   The ground set to ask for.
   * @param array<string, string>|null $palette
   *   An override palette, or NULL for the loud default.
   *
   * @return array<string, array<string, string>>
   *   Region id => field => hex.
   */
  private function generate(
    string $mode,
    GroundSet $set,
    ?array $palette = NULL,
  ): array {
    $template = $this->template();
    if ($palette !== NULL) {
      $template['curator']['palette'] = $palette;
    }

    $result = $this->generator()->generate($template, $mode, $set);
    self::assertTrue($result->success, implode('; ', $result->errors));

    return $result->scheme;
  }

  /**
   * The generator service.
   *
   * @return \Drupal\apex_schemes\Service\SchemeEngine\SchemeColorGeneratorInterface
   *   The generator.
   */
  private function generator() {
    return $this->container->get('apex_schemes.scheme_generator');
  }

  /**
   * A minimal v3 template carrying the loud palette.
   *
   * @return array<string, mixed>
   *   The template.
   */
  private function template(): array {
    return [
      'schema_version' => 3,
      'id' => 'ground-set-test',
      'name' => 'Ground set test',
      'category' => 'enterprise',
      'curator' => ['palette' => self::PALETTE],
    ];
  }

  /**
   * The published catalogue, read from the file the engine reads.
   *
   * @return array<string, array{surfaces: array<string, array<string, string>>}>
   *   The catalogue.
   */
  private function reference(): array {
    $path = $this->container->get('extension.path.resolver')
      ->getPath('module', 'apex_schemes') . '/data/ground-reference.json';
    self::assertFileExists($path);

    $decoded = json_decode((string) file_get_contents($path), TRUE);
    self::assertIsArray($decoded);

    return $decoded;
  }

  /**
   * A hex's rough lightness, for comparing two grounds.
   *
   * The channel mean, not WCAG luminance: only an ordering is needed.
   *
   * @param string $hex
   *   A 6-digit hex.
   *
   * @return float
   *   0.0 (black) to 255.0 (white).
   */
  private function luminance(string $hex): float {
    [$r, $g, $b] = $this->channels($hex);

    return ($r + $g + $b) / 3;
  }

  /**
   * Whether a hex carries meaningful color rather than being near-gray.
   *
   * @param string $hex
   *   A 6-digit hex.
   *
   * @return bool
   *   TRUE when the channels are far enough apart to read as a hue.
   */
  private function isChromatic(string $hex): bool {
    if (!preg_match('/^#[0-9a-fA-F]{6}$/', $hex)) {
      return FALSE;
    }
    [$r, $g, $b] = $this->channels($hex);

    return (max($r, $g, $b) - min($r, $g, $b)) > 24;
  }

}
