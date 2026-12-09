<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_schemes\Unit;

use Drupal\apex_schemes\Entity\ColorSchemeRule;
use Drupal\apex_schemes\GroundSet;
use Drupal\apex_schemes\SchemeMode;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Pins what a color scheme rule stores for the scheme it points at.
 *
 * `ColorSchemeRule::schemeValues()` is the one owner of that answer; the rule
 * form, apex_ai_bridge's rule tool and the drush test commands all ask it.
 * Two facts are pinned:
 *
 * - `scheme_category` is the registry row's category, never a value the
 *   form posted: it is derived, so it cannot drift from the scheme.
 * - Page mode and Region backgrounds are stored only for a predefined scheme.
 *   A custom scheme carries its own on its entity and a signature scheme is a
 *   finished stylesheet, so for those the rule stores NULL ("the scheme owns
 *   it") even when values were posted (owner rulings, SCHEME-RULES-BRIEF.md
 *   step (b), Q2).
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_schemes')]
final class ColorSchemeRuleSchemeValuesTest extends UnitTestCase {

  /**
   * One registry row per kind, with the id a picker or a rule may carry.
   *
   * @return array<string, array{string, array<string, string>, string, string|null, string|null}>
   *   Chosen id, registry row, stored id, stored mode, stored ground set.
   */
  public static function rows(): array {
    return [
      'predefined' => [
        'corporate-blue',
        ['type' => 'predefined', 'category' => 'enterprise'],
        'corporate-blue',
        'dark',
        'tinted',
      ],
      'custom, bare id from the picker' => [
        'harbor_blue',
        ['type' => 'custom', 'category' => 'custom'],
        'custom:harbor_blue',
        NULL,
        NULL,
      ],
      'custom, already prefixed' => [
        'custom:harbor_blue',
        ['type' => 'custom', 'category' => 'custom'],
        'custom:harbor_blue',
        NULL,
        NULL,
      ],
      'signature' => [
        'denim-twilight',
        ['type' => 'signature', 'category' => 'signature'],
        'denim-twilight',
        NULL,
        NULL,
      ],
    ];
  }

  /**
   * The stored values follow the scheme's kind, whatever was posted.
   *
   * @param string $chosen
   *   The id as chosen.
   * @param array<string, string> $row
   *   The registry row.
   * @param string $storedId
   *   The id the rule must store.
   * @param string|null $storedMode
   *   The page mode the rule must store.
   * @param string|null $storedGround
   *   The ground set the rule must store.
   */
  #[DataProvider('rows')]
  public function testWhatARuleStores(
    string $chosen,
    array $row,
    string $storedId,
    ?string $storedMode,
    ?string $storedGround,
  ): void {
    // Dark and tinted are posted for every kind: a custom or signature rule
    // must store NULL even so.
    $values = ColorSchemeRule::schemeValues($chosen, $row, 'dark', 'tinted');

    self::assertSame([
      'scheme_id' => $storedId,
      'scheme_category' => $row['category'],
      'scheme_mode' => $storedMode,
      'ground_set' => $storedGround,
    ], $values);
  }

  /**
   * A predefined rule always stores a real mode and ground set.
   */
  public function testAPredefinedRuleCoercesWhatItCannotStore(): void {
    $values = ColorSchemeRule::schemeValues(
      'corporate-blue',
      ['type' => 'predefined', 'category' => 'enterprise'],
      'sepia',
      NULL,
    );

    self::assertSame(SchemeMode::Light->value, $values['scheme_mode']);
    self::assertSame(GroundSet::DEFAULT->value, $values['ground_set']);
  }

}
