<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_schemes\Kernel;

use Drupal\apex_schemes\GroundSet;
use Drupal\apex_schemes\PaletteRole;
use Drupal\apex_schemes\SchemeMode;
use Drupal\KernelTests\KernelTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Pins the AI engine-intent path end to end, through the real engine.
 *
 * `expandEngineIntent()` must put the palette under `curator.palette`; a top
 * level `palette` is rejected ("Unknown top-level key"), and the caller reports
 * a good model response as a parse failure. The unit tests mock
 * SchemeColorGeneratorInterface, and a mock cannot reject a shape it expects,
 * so this uses the real engine (the README side is guarded by
 * `SchemeReadmeContractTest::testReadmeNeverPutsPaletteAtTopLevel`).
 *
 * apex_ai_gateway is deliberately absent: parsing a reply into regions needs no
 * provider, key or network.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_schemes')]
#[RunTestsInSeparateProcesses]
final class AiEngineIntentTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system',
    'file',
    'apex',
    'apex_color',
    'apex_schemes',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installConfig(['apex']);
  }

  /**
   * A well-formed engine intent expands into a full scheme.
   *
   * The palette is a real captured OpenAI response, not an invented shape.
   */
  public function testAModelsPaletteExpandsIntoEveryRegion(): void {
    $response = json_encode([
      'palette' => [
        'primary' => '#FF6F30',
        'secondary' => '#FF9A45',
        'accent' => '#FF3D00',
        'ink_light' => '#FFF4E1',
        'ink_dark' => '#2A2A2A',
      ],
      'mode' => 'mixed',
    ]);

    $scheme = $this->container->get('apex_schemes.ai_response_parser')
      ->parse((string) $response, GroundSet::Neutral, SchemeMode::Mixed);

    self::assertNotNull(
      $scheme,
      'A valid five-color palette plus a mode must reach the engine.',
    );
    self::assertNotEmpty($scheme);
    self::assertArrayHasKey('apex_page', $scheme);
    self::assertMatchesRegularExpression(
      '/^#[0-9a-f]{6}$/',
      $scheme['apex_page']['background'],
    );
  }

  /**
   * Every mode the vocabulary allows survives the round trip.
   */
  public function testEveryModeExpands(): void {
    $parser = $this->container->get('apex_schemes.ai_response_parser');

    foreach (SchemeMode::cases() as $mode) {
      $response = json_encode([
        'palette' => PaletteRole::NEUTRAL_FALLBACK,
        'mode' => $mode->value,
      ]);

      self::assertNotNull(
        $parser->parse((string) $response, GroundSet::Neutral, $mode),
        sprintf('Mode "%s" must expand.', $mode->value),
      );
    }
  }

  /**
   * A palette missing a role is refused rather than half-built.
   */
  public function testAShortPaletteIsRefused(): void {
    $palette = PaletteRole::NEUTRAL_FALLBACK;
    unset($palette['accent']);

    $response = json_encode(['palette' => $palette, 'mode' => 'light']);

    self::assertNull(
      $this->container->get('apex_schemes.ai_response_parser')
        ->parse((string) $response, GroundSet::Neutral, SchemeMode::Light),
      'Four colors cannot seed a scheme; the engine expands five ramps.',
    );
  }

  /**
   * The reply's own mode is required, read for shape, and never obeyed.
   *
   * The `mode` key must be there: with `palette` it tells a five-color intent
   * from a model that sent 32 finished regions, which ::isEngineIntent()
   * refuses. Its value is the editor's to give; the model only echoes it. A
   * `dark` answer under a `light` dropdown would build dark grounds into a
   * scheme whose entity and filename say light.
   */
  public function testTheModelsOwnModeIsIgnored(): void {
    $parser = $this->container->get('apex_schemes.ai_response_parser');
    $palette = PaletteRole::NEUTRAL_FALLBACK;

    $disagrees = $parser->parse(
      (string) json_encode(['palette' => $palette, 'mode' => '  Dark ']),
      GroundSet::Neutral,
      SchemeMode::Light,
    );
    $agrees = $parser->parse(
      (string) json_encode(['palette' => $palette, 'mode' => 'light']),
      GroundSet::Neutral,
      SchemeMode::Light,
    );

    self::assertNotNull($disagrees);
    self::assertSame(
      $agrees,
      $disagrees,
      'The model changed the scheme by disagreeing about the mode.',
    );
  }

  /**
   * A reply with no mode at all is still refused.
   *
   * The value is ignored; the key is the shape guard, without which a bare
   * palette or a truncated full-scheme reply would pass.
   */
  public function testAReplyWithoutAModeKeyIsRefused(): void {
    $response = json_encode(['palette' => PaletteRole::NEUTRAL_FALLBACK]);

    self::assertNull(
      $this->container->get('apex_schemes.ai_response_parser')
        ->parse((string) $response, GroundSet::Neutral, SchemeMode::Light),
    );
  }

}
