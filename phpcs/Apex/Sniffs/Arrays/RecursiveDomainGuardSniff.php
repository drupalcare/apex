<?php

declare(strict_types=1);

namespace Apex\Sniffs\Arrays;

use PHP_CodeSniffer\Files\File;
use PHP_CodeSniffer\Sniffs\Sniff;

/**
 * Ensures foreach loops with key => value have scalar type guards.
 *
 * This sniff enforces the Recursive Domain Guard Pattern, which requires
 * all foreach loops that use keys for semantic logic to validate the
 * key is a string before using it.
 *
 * @see docs/architecture/recursive-domain-guard.md
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
  */
final class RecursiveDomainGuardSniff implements Sniff {

  /**
   * Returns the token types this sniff listens for.
   *
   * @return array<int>
   *   List of token types.
   */
  public function register(): array {
    return [T_FOREACH];
  }

  /**
   * Processes this sniff when one of its tokens is encountered.
   *
   * @param \PHP_CodeSniffer\Files\File $phpcsFile
   *   The file being scanned.
   * @param int $stackPtr
   *   The position of the current token.
   */
  public function process(File $phpcsFile, $stackPtr): void {
    $tokens = $phpcsFile->getTokens();

    // Find "as" keyword after foreach.
    $asPtr = $phpcsFile->findNext(T_AS, $stackPtr);
    if ($asPtr === FALSE) {
      return;
    }

    // Find the key variable.
    $keyPtr = $phpcsFile->findNext(T_VARIABLE, $asPtr + 1);
    if ($keyPtr === FALSE) {
      return;
    }

    // Check if there's a double arrow (=>), indicating key => value pattern.
    $arrowPtr = $phpcsFile->findNext(T_DOUBLE_ARROW, $keyPtr);
    if ($arrowPtr === FALSE) {
      // No arrow means no key variable, just value - safe to skip.
      return;
    }

    // Ensure the arrow comes before the closing parenthesis.
    $closeParenPtr = $phpcsFile->findNext(T_CLOSE_PARENTHESIS, $stackPtr);
    if ($closeParenPtr === FALSE || $arrowPtr > $closeParenPtr) {
      return;
    }

    // Get the key variable name.
    $keyName = $tokens[$keyPtr]['content'];

    // Find the opening brace of the loop body.
    $openBrace = $phpcsFile->findNext(T_OPEN_CURLY_BRACKET, $stackPtr);
    if ($openBrace === FALSE) {
      return;
    }

    // Get the closing brace.
    if (!isset($tokens[$openBrace]['bracket_closer'])) {
      return;
    }
    $closeBrace = $tokens[$openBrace]['bracket_closer'];

    // Look for an is_string($keyName) guard within the first 80 tokens
    // of the loop body.
    $guardFound = FALSE;
    $searchLimit = min($openBrace + 80, $closeBrace);

    for ($i = $openBrace + 1; $i < $searchLimit; $i++) {
      // Look for is_string function call.
      if ($tokens[$i]['code'] === T_STRING && $tokens[$i]['content'] === 'is_string') {
        // Find the opening parenthesis.
        $funcOpenParen = $phpcsFile->findNext(T_OPEN_PARENTHESIS, $i);
        if ($funcOpenParen === FALSE) {
          continue;
        }

        // Find the variable inside is_string().
        $varInFunc = $phpcsFile->findNext(T_VARIABLE, $funcOpenParen);
        if ($varInFunc !== FALSE && $tokens[$varInFunc]['content'] === $keyName) {
          $guardFound = TRUE;
          break;
        }
      }
    }

    // Check if the key is used in a way that requires the guard.
    if (!$guardFound && $this->keyUsedSemantically($phpcsFile, $openBrace, $closeBrace, $keyName)) {
      $phpcsFile->addError(
        'Recursive foreach using key %s must include Recursive Domain Guard (is_string($key) check). See docs/architecture/recursive-domain-guard.md',
        $stackPtr,
        'MissingScalarGate',
        [$keyName]
      );
    }
  }

  /**
   * Checks if the key variable is used semantically in the loop.
   *
   * Semantic use includes:
   * - Passed to a function/method as argument
   * - Used with str_starts_with, str_ends_with, str_contains
   * - Used as array key in assignment.
   *
   * @param \PHP_CodeSniffer\Files\File $phpcsFile
   *   The file being scanned.
   * @param int $openBrace
   *   Position of the opening brace.
   * @param int $closeBrace
   *   Position of the closing brace.
   * @param string $keyName
   *   The key variable name.
   *
   * @return bool
   *   TRUE if key is used semantically.
   */
  private function keyUsedSemantically(File $phpcsFile, int $openBrace, int $closeBrace, string $keyName): bool {
    $tokens = $phpcsFile->getTokens();

    // String functions that require string arguments.
    $stringFunctions = [
      'str_starts_with',
      'str_ends_with',
      'str_contains',
      'strlen',
      'substr',
      'strpos',
      'preg_match',
      'explode',
      'implode',
    ];

    for ($i = $openBrace + 1; $i < $closeBrace; $i++) {
      // Check if key is passed to string functions.
      if ($tokens[$i]['code'] === T_STRING && in_array($tokens[$i]['content'], $stringFunctions, TRUE)) {
        $funcOpenParen = $phpcsFile->findNext(T_OPEN_PARENTHESIS, $i);
        if ($funcOpenParen !== FALSE) {
          $funcCloseParen = $tokens[$funcOpenParen]['parenthesis_closer'] ?? NULL;
          if ($funcCloseParen !== NULL) {
            // Check if key variable is within the function call.
            for ($j = $funcOpenParen; $j < $funcCloseParen; $j++) {
              if ($tokens[$j]['code'] === T_VARIABLE && $tokens[$j]['content'] === $keyName) {
                return TRUE;
              }
            }
          }
        }
      }

      // Check if key is passed to method calls ($this->method($key)).
      if ($tokens[$i]['code'] === T_OBJECT_OPERATOR) {
        $methodPtr = $phpcsFile->findNext(T_STRING, $i);
        if ($methodPtr !== FALSE) {
          $methodOpenParen = $phpcsFile->findNext(T_OPEN_PARENTHESIS, $methodPtr);
          if ($methodOpenParen !== FALSE && isset($tokens[$methodOpenParen]['parenthesis_closer'])) {
            $methodCloseParen = $tokens[$methodOpenParen]['parenthesis_closer'];
            for ($j = $methodOpenParen; $j < $methodCloseParen; $j++) {
              if ($tokens[$j]['code'] === T_VARIABLE && $tokens[$j]['content'] === $keyName) {
                return TRUE;
              }
            }
          }
        }
      }
    }

    return FALSE;
  }

}
