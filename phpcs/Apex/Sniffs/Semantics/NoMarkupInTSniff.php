<?php

declare(strict_types=1);

namespace Apex\Sniffs\Semantics;

use PHP_CodeSniffer\Files\File;
use PHP_CodeSniffer\Sniffs\Sniff;

/**
 * Keeps translator-controlled text out of trusted-markup rendering paths.
 *
 * - MarkupInT: an HTML tag inside a translatable string. Drupal's own
 *   Drupal.Semantics.FunctionT never inspects the literal for tags.
 * - TranslationInMarkupCreate: a t() call passed to Markup::create().
 *
 * The deciding factor is whether the value reaches the renderer as a
 * MarkupInterface. Renderer::xssFilterAdminIfUnsafe() filters plain strings
 * and skips MarkupInterface, so a plain concatenated string given to #markup
 * or returned from hook_help() is covered and not flagged (core does the same
 * in HelpController::helpPage()). Markup::create() and a bare
 * TranslatableMarkup in #description are not covered.
 *
 * The fix: keep the markup in a template or render array, and one t() call
 * carrying only text, with @placeholders.
 *
 * Out of scope: untranslated markup in Markup::create() (an i18n gap, not a
 * trust-boundary crossing).
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class NoMarkupInTSniff implements Sniff {

  /**
   * Matches an HTML start tag, end tag or self-closing tag.
   *
   * Deliberately narrow: an ASCII tag name, so text such as '<= 5' does not
   * trip it.
   */
  private const HTML_TAG_PATTERN = '#</?[a-z][a-z0-9]*(\s[^<>]*)?/?>#i';

  /**
   * Returns the token types this sniff listens for.
   *
   * @return array<int>
   *   List of token types.
   */
  public function register(): array {
    return [T_CONSTANT_ENCAPSED_STRING, T_STRING];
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

    if ($tokens[$stackPtr]['code'] === T_CONSTANT_ENCAPSED_STRING) {
      $this->checkMarkupInsideTranslation($phpcsFile, $stackPtr);
      return;
    }

    $this->checkTranslationInsideMarkupCreate($phpcsFile, $stackPtr);
  }

  /**
   * Flags a string literal containing a tag that sits inside a t() call.
   *
   * @param \PHP_CodeSniffer\Files\File $phpcsFile
   *   The file being scanned.
   * @param int $stackPtr
   *   Position of the string literal.
   */
  private function checkMarkupInsideTranslation(File $phpcsFile, int $stackPtr): void {
    $tokens = $phpcsFile->getTokens();
    $literal = trim($tokens[$stackPtr]['content'], "'\"");

    if (preg_match(self::HTML_TAG_PATTERN, $literal) !== 1) {
      return;
    }

    if (empty($tokens[$stackPtr]['nested_parenthesis'])) {
      return;
    }

    // The innermost enclosing parenthesis is the last one recorded.
    $opener = (int) array_key_last($tokens[$stackPtr]['nested_parenthesis']);
    $namePtr = $phpcsFile->findPrevious(T_WHITESPACE, $opener - 1, NULL, TRUE);

    if ($namePtr === FALSE || !$this->isTranslationCall($phpcsFile, $namePtr)) {
      return;
    }

    // Only the first argument is the translatable message. A literal in the
    // placeholder array is a substitution *value*, which placeholderFormat()
    // escapes, so a tag-shaped value there renders as visible text.
    if (!$this->isFirstArgument($phpcsFile, $opener, $stackPtr)) {
      return;
    }

    $phpcsFile->addError(
      'HTML markup must not appear inside a translatable string; keep the markup in a template or render array and use one %s() call with @placeholders',
      $stackPtr,
      'MarkupInT',
      [$tokens[$namePtr]['content']],
    );
  }

  /**
   * Checks whether a token sits in the first argument of a call.
   *
   * @param \PHP_CodeSniffer\Files\File $phpcsFile
   *   The file being scanned.
   * @param int $opener
   *   Position of the call's opening parenthesis.
   * @param int $stackPtr
   *   Position of the token being tested.
   *
   * @return bool
   *   TRUE when no argument separator precedes the token.
   */
  private function isFirstArgument(File $phpcsFile, int $opener, int $stackPtr): bool {
    $tokens = $phpcsFile->getTokens();
    $depth = 0;

    for ($i = $opener + 1; $i < $stackPtr; $i++) {
      $code = $tokens[$i]['code'];

      if ($code === T_OPEN_PARENTHESIS
        || $code === T_OPEN_SQUARE_BRACKET
        || $code === T_OPEN_SHORT_ARRAY
      ) {
        $depth++;
        continue;
      }

      if ($code === T_CLOSE_PARENTHESIS
        || $code === T_CLOSE_SQUARE_BRACKET
        || $code === T_CLOSE_SHORT_ARRAY
      ) {
        $depth--;
        continue;
      }

      if ($code === T_COMMA && $depth === 0) {
        return FALSE;
      }
    }

    return TRUE;
  }

  /**
   * Flags a t() call used as an argument to Markup::create().
   *
   * @param \PHP_CodeSniffer\Files\File $phpcsFile
   *   The file being scanned.
   * @param int $stackPtr
   *   Position of a T_STRING token, tested for being Markup::create.
   */
  private function checkTranslationInsideMarkupCreate(File $phpcsFile, int $stackPtr): void {
    $tokens = $phpcsFile->getTokens();

    if ($tokens[$stackPtr]['content'] !== 'create') {
      return;
    }

    $operator = $phpcsFile->findPrevious(T_WHITESPACE, $stackPtr - 1, NULL, TRUE);
    if ($operator === FALSE || $tokens[$operator]['code'] !== T_DOUBLE_COLON) {
      return;
    }

    $class = $phpcsFile->findPrevious(T_WHITESPACE, $operator - 1, NULL, TRUE);
    if ($class === FALSE || $tokens[$class]['content'] !== 'Markup') {
      return;
    }

    $opener = $phpcsFile->findNext(T_WHITESPACE, $stackPtr + 1, NULL, TRUE);
    if ($opener === FALSE
      || $tokens[$opener]['code'] !== T_OPEN_PARENTHESIS
      || !isset($tokens[$opener]['parenthesis_closer'])
    ) {
      return;
    }
    $closer = $tokens[$opener]['parenthesis_closer'];

    for ($i = $opener + 1; $i < $closer; $i++) {
      if ($tokens[$i]['code'] !== T_STRING || !$this->isTranslationCall($phpcsFile, $i)) {
        continue;
      }
      $phpcsFile->addError(
        'Markup::create() returns a MarkupInterface, which the renderer never filters, so the translated text renders trusted; build the markup in a render array and keep the translatable text in @placeholders',
        $i,
        'TranslationInMarkupCreate',
      );
    }
  }

  /**
   * Checks whether a T_STRING token is a call to t()/TranslatableMarkup.
   *
   * Recognizes t(), $this->t(), static::t() and new TranslatableMarkup(). A
   * "function t(" declaration is not a call.
   *
   * @param \PHP_CodeSniffer\Files\File $phpcsFile
   *   The file being scanned.
   * @param int $namePtr
   *   Position of the T_STRING token.
   *
   * @return bool
   *   TRUE when the token names a translation call.
   */
  private function isTranslationCall(File $phpcsFile, int $namePtr): bool {
    $tokens = $phpcsFile->getTokens();
    $name = $tokens[$namePtr]['content'];

    if ($name !== 't' && $name !== 'TranslatableMarkup') {
      return FALSE;
    }

    $next = $phpcsFile->findNext(T_WHITESPACE, $namePtr + 1, NULL, TRUE);
    if ($next === FALSE || $tokens[$next]['code'] !== T_OPEN_PARENTHESIS) {
      return FALSE;
    }

    $prev = $phpcsFile->findPrevious(T_WHITESPACE, $namePtr - 1, NULL, TRUE);

    return $prev === FALSE || $tokens[$prev]['code'] !== T_FUNCTION;
  }

}
