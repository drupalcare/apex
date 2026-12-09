<?php

declare(strict_types=1);

namespace Drupal\Tests\apex\Traits;

/**
 * Reads a stylesheet as style rules with the at-rules around them.
 *
 * Shared by the drift tests that pin which rule declares or reads a custom
 * property: apex_theme's FormControlBorderTokenDriftTest (the token's owner)
 * and apex_form's FormControlBorderConsumerDriftTest (its readers). A regex
 * over the whole file cannot tell a declaration inside
 * `@media (prefers-contrast: more)` from the plain one, which is the fact
 * those tests turn on.
 *
 * Handles block at-rules (`@layer`, `@media`) at any depth and statement
 * at-rules (`@layer a, b;`). It does not handle CSS nesting inside a style
 * rule; no stylesheet the consumers read uses it.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
trait CssRuleReaderTrait {

  /**
   * Parses a stylesheet into style rules with their enclosing at-rules.
   *
   * @param string $css
   *   A stylesheet.
   *
   * @return list<array{context: list<string>, selector: string, body: string}>
   *   Each rule's at-rule preludes (outermost first), its whitespace-
   *   normalized selector list, and its declaration block.
   */
  protected function cssRules(string $css): array {
    $css = $this->cssStripComments($css);
    $rules = [];
    $stack = [];
    $buffer = '';
    $length = strlen($css);
    for ($i = 0; $i < $length; $i++) {
      $char = $css[$i];
      if ($char === '{') {
        $prelude = $this->cssNormalize($buffer);
        $buffer = '';
        if (str_starts_with($prelude, '@')) {
          $stack[] = $prelude;
          continue;
        }
        $close = strpos($css, '}', $i);
        if ($close === FALSE) {
          break;
        }
        $rules[] = [
          'context' => $stack,
          'selector' => $prelude,
          'body' => substr($css, $i + 1, $close - $i - 1),
        ];
        $i = $close;
        continue;
      }
      if ($char === '}') {
        array_pop($stack);
        $buffer = '';
        continue;
      }
      if ($char === ';' && str_starts_with(trim($buffer), '@')) {
        // A statement at-rule (`@layer a, b;`, `@import`) has no block.
        $buffer = '';
        continue;
      }
      $buffer .= $char;
    }
    return $rules;
  }

  /**
   * Splits a declaration block into name and value pairs.
   *
   * @param string $body
   *   A declaration block without its braces.
   *
   * @return list<array{0: string, 1: string}>
   *   Name and whitespace-normalized value pairs, in source order.
   */
  protected function cssDeclarations(string $body): array {
    preg_match_all('/(?:^|;)\s*([a-z-]+)\s*:\s*([^;]+)/', $body, $matches, PREG_SET_ORDER);
    return array_map(
      fn (array $m): array => [$m[1], $this->cssNormalize($m[2])],
      $matches,
    );
  }

  /**
   * Says whether a rule sits inside any `@media` block.
   *
   * @param list<string> $context
   *   The rule's enclosing at-rule preludes.
   *
   * @return bool
   *   TRUE inside a media query.
   */
  protected function cssInMedia(array $context): bool {
    foreach ($context as $prelude) {
      if (str_starts_with($prelude, '@media')) {
        return TRUE;
      }
    }
    return FALSE;
  }

  /**
   * Returns the values one property takes in the rules with one selector.
   *
   * @param string $css
   *   A stylesheet.
   * @param string $selector
   *   The rule's selector list, whitespace-normalized.
   * @param string $property
   *   The property.
   *
   * @return list<string>
   *   Its values outside any `@media`, in source order.
   */
  protected function cssValuesOf(string $css, string $selector, string $property): array {
    $values = [];
    foreach ($this->cssRules($css) as $rule) {
      if ($rule['selector'] !== $selector || $this->cssInMedia($rule['context'])) {
        continue;
      }
      foreach ($this->cssDeclarations($rule['body']) as [$name, $value]) {
        if ($name === $property) {
          $values[] = $value;
        }
      }
    }
    return $values;
  }

  /**
   * Collapses whitespace runs and trims, and spaces commas evenly.
   *
   * @param string $text
   *   A prelude or value.
   *
   * @return string
   *   The normalized text.
   */
  protected function cssNormalize(string $text): string {
    $text = (string) preg_replace('/\s+/', ' ', trim($text));
    return (string) preg_replace('/\s*,\s*/', ', ', $text);
  }

  /**
   * Removes CSS comments.
   *
   * @param string $css
   *   A stylesheet.
   *
   * @return string
   *   The stylesheet without comments.
   */
  protected function cssStripComments(string $css): string {
    return (string) preg_replace('#/\*.*?\*/#s', '', $css);
  }

}
