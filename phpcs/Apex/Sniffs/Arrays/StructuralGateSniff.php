<?php

declare(strict_types=1);

namespace Apex\Sniffs\Arrays;

use PHP_CodeSniffer\Files\File;
use PHP_CodeSniffer\Sniffs\Sniff;

/**
 * Ensures foreach loops handling Form/Render arrays have structural gates.
 *
 * This sniff enforces the Recursive Domain Guard Pattern's structural gate,
 * which requires checking for Form API properties (keys starting with #)
 * when walking arrays that may contain render elements.
 *
 * @see docs/architecture/recursive-domain-guard.md
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
  */
final class StructuralGateSniff implements Sniff {

  /**
   * Form/Render API indicators that suggest structural gate is needed.
   *
   * @var array<string>
   */
  private const FORM_API_INDICATORS = [
    '$form',
    '$element',
    '$build',
    '$render',
    '$variables',
    '$attachments',
  ];

  /**
   * Methods that return Form/Render arrays.
   *
   * @var array<string>
   */
  private const FORM_API_METHODS = [
    'getValues',
    'getValue',
    'getUserInput',
    'getRenderArray',
  ];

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

    // Find the array being iterated.
    $openParenPtr = $phpcsFile->findNext(T_OPEN_PARENTHESIS, $stackPtr);
    if ($openParenPtr === FALSE) {
      return;
    }

    // Get the source array variable/expression.
    $sourceStart = $openParenPtr + 1;
    $asPtr = $phpcsFile->findNext(T_AS, $stackPtr);
    if ($asPtr === FALSE) {
      return;
    }

    // Check if this is iterating a Form/Render API array.
    if (!$this->isFormApiArray($phpcsFile, $sourceStart, $asPtr)) {
      return;
    }

    // Find the key variable.
    $keyPtr = $phpcsFile->findNext(T_VARIABLE, $asPtr + 1);
    if ($keyPtr === FALSE) {
      return;
    }

    // Check if there's a double arrow (=>).
    $arrowPtr = $phpcsFile->findNext(T_DOUBLE_ARROW, $keyPtr);
    $closeParenPtr = $phpcsFile->findNext(T_CLOSE_PARENTHESIS, $stackPtr);
    if ($arrowPtr === FALSE || $closeParenPtr === FALSE || $arrowPtr > $closeParenPtr) {
      // No key => value pattern.
      return;
    }

    $keyName = $tokens[$keyPtr]['content'];

    // Find the loop body.
    $openBrace = $phpcsFile->findNext(T_OPEN_CURLY_BRACKET, $stackPtr);
    if ($openBrace === FALSE || !isset($tokens[$openBrace]['bracket_closer'])) {
      return;
    }
    $closeBrace = $tokens[$openBrace]['bracket_closer'];

    // Look for structural gate: $key[0] === '#' or str_starts_with($key, '#').
    if (!$this->hasStructuralGate($phpcsFile, $openBrace, $closeBrace, $keyName)) {
      $phpcsFile->addWarning(
        'Foreach loop over Form/Render array using key %s should include structural gate ($key[0] === \'#\' or str_starts_with($key, \'#\')). See docs/architecture/recursive-domain-guard.md',
        $stackPtr,
        'MissingStructuralGate',
        [$keyName]
      );
    }
  }

  /**
   * Checks if the iterated array is likely a Form/Render API array.
   *
   * @param \PHP_CodeSniffer\Files\File $phpcsFile
   *   The file being scanned.
   * @param int $start
   *   Start position to search.
   * @param int $end
   *   End position to search.
   *
   * @return bool
   *   TRUE if the array appears to be Form/Render API.
   */
  private function isFormApiArray(File $phpcsFile, int $start, int $end): bool {
    $tokens = $phpcsFile->getTokens();

    for ($i = $start; $i < $end; $i++) {
      // Check for Form API variable names.
      if ($tokens[$i]['code'] === T_VARIABLE) {
        $varName = $tokens[$i]['content'];
        foreach (self::FORM_API_INDICATORS as $indicator) {
          if (str_contains($varName, ltrim($indicator, '$'))) {
            return TRUE;
          }
        }
      }

      // Check for Form API method calls.
      if ($tokens[$i]['code'] === T_STRING) {
        if (in_array($tokens[$i]['content'], self::FORM_API_METHODS, TRUE)) {
          return TRUE;
        }
      }
    }

    return FALSE;
  }

  /**
   * Checks if the loop body contains a structural gate for # keys.
   *
   * Looks for patterns like:
   * - $key[0] === '#'
   * - $key !== '' && $key[0] === '#'
   * - str_starts_with($key, '#')
   * - !str_starts_with($key, '#')
   *
   * @param \PHP_CodeSniffer\Files\File $phpcsFile
   *   The file being scanned.
   * @param int $openBrace
   *   Position of opening brace.
   * @param int $closeBrace
   *   Position of closing brace.
   * @param string $keyName
   *   The key variable name.
   *
   * @return bool
   *   TRUE if structural gate is present.
   */
  private function hasStructuralGate(File $phpcsFile, int $openBrace, int $closeBrace, string $keyName): bool {
    $tokens = $phpcsFile->getTokens();
    $searchLimit = min($openBrace + 100, $closeBrace);

    for ($i = $openBrace + 1; $i < $searchLimit; $i++) {
      // Check for str_starts_with($key, '#').
      if ($tokens[$i]['code'] === T_STRING && $tokens[$i]['content'] === 'str_starts_with') {
        $funcOpenParen = $phpcsFile->findNext(T_OPEN_PARENTHESIS, $i);
        if ($funcOpenParen !== FALSE && isset($tokens[$funcOpenParen]['parenthesis_closer'])) {
          $funcCloseParen = $tokens[$funcOpenParen]['parenthesis_closer'];

          // Check if contains key variable and '#'.
          $hasKey = FALSE;
          $hasHash = FALSE;

          for ($j = $funcOpenParen; $j < $funcCloseParen; $j++) {
            if ($tokens[$j]['code'] === T_VARIABLE && $tokens[$j]['content'] === $keyName) {
              $hasKey = TRUE;
            }
            if ($tokens[$j]['code'] === T_CONSTANT_ENCAPSED_STRING) {
              $stringContent = trim($tokens[$j]['content'], "\"'");
              if ($stringContent === '#') {
                $hasHash = TRUE;
              }
            }
          }

          if ($hasKey && $hasHash) {
            return TRUE;
          }
        }
      }

      // Check for $key[0] === '#' pattern.
      if ($tokens[$i]['code'] === T_VARIABLE && $tokens[$i]['content'] === $keyName) {
        // Look for [0] after the variable.
        $nextToken = $phpcsFile->findNext(T_WHITESPACE, $i + 1, NULL, TRUE);
        if ($nextToken !== FALSE && $tokens[$nextToken]['code'] === T_OPEN_SQUARE_BRACKET) {
          // Check if it's [0].
          $indexToken = $phpcsFile->findNext(T_WHITESPACE, $nextToken + 1, NULL, TRUE);
          if ($indexToken !== FALSE && $tokens[$indexToken]['code'] === T_LNUMBER && $tokens[$indexToken]['content'] === '0') {
            // Look ahead for '#' comparison.
            for ($k = $indexToken; $k < min($indexToken + 10, $closeBrace); $k++) {
              if ($tokens[$k]['code'] === T_CONSTANT_ENCAPSED_STRING) {
                $stringContent = trim($tokens[$k]['content'], "\"'");
                if ($stringContent === '#') {
                  return TRUE;
                }
              }
            }
          }
        }
      }
    }

    return FALSE;
  }

}
