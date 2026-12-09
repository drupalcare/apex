<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_schemes\Unit\Form;

use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Pins that the scheme form's color inputs come from the shared builder.
 *
 * The APEX color field is two halves that have to travel together:
 * `apex-color-input` on the element, and a wrapper carrying
 * `apex-color-field__wrapper` plus `data-drupal-selector="apex-color-picker"`.
 * admin-color-picker.js enhances
 * `[data-drupal-selector="apex-color-picker"] input[type="text"]`, so a field
 * with only the input class renders as a plain textbox (no swatch, native
 * color input or clear button).
 *
 * Both files get every color input from `apex.form.color_field_builder`, which
 * emits both halves and is pinned by its own tests. What can still go wrong
 * here is a hand-built field creeping back in beside the builder, so that is
 * asserted, with the builder call as the positive control.
 *
 * Literals are read with the tokenizer, never by substring, since both
 * sources discuss these class names in comments.
 */
#[Group('apex_schemes')]
final class ColorSchemeEditFormColorFieldTest extends UnitTestCase {

  /**
   * The literals a hand-built color field carries.
   */
  private const HAND_BUILT = [
    'apex-color-input',
    'apex-color-field__wrapper',
    'apex-color-picker',
  ];

  /**
   * The two sources that build scheme color inputs.
   *
   * @return array<string, array{string}>
   *   Source paths relative to the module root.
   */
  public static function sources(): array {
    return [
      'edit form (palette seeds)' => ['src/Form/ColorSchemeEditForm.php'],
      'region builder' => ['src/Service/Form/RegionColorFormBuilder.php'],
    ];
  }

  /**
   * No color field is hand-built beside the shared builder.
   */
  #[DataProvider('sources')]
  public function testNoColorFieldIsHandBuilt(string $relative): void {
    $tokens = $this->tokens($relative);

    // The control: a file that stopped building color fields would pass the
    // negative assertion below by watching nothing.
    self::assertTrue(
      $this->callsTheBuilder($tokens),
      $relative . ' no longer calls $this->colorFieldBuilder->build(), so '
      . '"no hand-built field" below would be true of an empty form.',
    );

    $found = [];
    foreach ($tokens as $token) {
      if (!is_array($token) || $token[0] !== T_CONSTANT_ENCAPSED_STRING) {
        continue;
      }
      $literal = trim($token[1], "'\"");
      if (in_array($literal, self::HAND_BUILT, TRUE)) {
        $found[] = $literal . ' (line ' . $token[2] . ')';
      }
    }

    self::assertSame(
      [],
      $found,
      $relative . ' hand-builds a color field. Use '
      . 'apex.form.color_field_builder, which emits the picker wrapper and '
      . 'the server-side hex check together.',
    );
  }

  /**
   * Reports whether the tokens contain `$this->colorFieldBuilder->build(`.
   *
   * @param list<mixed> $tokens
   *   The file's tokens.
   *
   * @return bool
   *   TRUE when the call appears as code rather than in a comment.
   */
  private function callsTheBuilder(array $tokens): bool {
    $code = array_values(array_filter(
      $tokens,
      static fn (mixed $t): bool => !is_array($t) || $t[0] !== T_WHITESPACE,
    ));
    $wanted = ['$this', '->', 'colorFieldBuilder', '->', 'build', '('];
    $count = count($code);
    for ($i = 0; $i + count($wanted) <= $count; $i++) {
      $match = TRUE;
      foreach ($wanted as $offset => $text) {
        $token = $code[$i + $offset];
        $value = is_array($token) ? $token[1] : $token;
        if ($value !== $text) {
          $match = FALSE;
          break;
        }
      }
      if ($match) {
        return TRUE;
      }
    }
    return FALSE;
  }

  /**
   * Tokenizes one module source file.
   *
   * @param string $relative
   *   The path relative to the module root.
   *
   * @return list<mixed>
   *   The tokens.
   */
  private function tokens(string $relative): array {
    $path = dirname(__DIR__, 4) . '/' . $relative;
    self::assertFileExists($path);

    $source = file_get_contents($path);
    self::assertIsString($source);

    return token_get_all($source);
  }

}
