<?php

declare(strict_types=1);

namespace Apex\Sniffs\Objects;

use PHP_CodeSniffer\Files\File;
use PHP_CodeSniffer\Sniffs\Sniff;

/**
 * Flags \Drupal:: static service access inside classes under src/.
 *
 * A static fetch hides the dependency from the constructor, so the class
 * cannot be unit-tested without a container.
 *
 * Upstream DrupalPractice.Objects.GlobalDrupal does not cover this: it only
 * inspects classes that extend one of 12 named bases, are registered in
 * services.yml, or implement ContainerInjectionInterface
 * (GlobalDrupalSniff.php:99-104); it skips every static method (:83-87); and
 * it reports a warning (:105), which the `phpcs -n` commit hook discards.
 * Hence an error here.
 *
 * Exempt, because no container is available to inject from:
 * - create() / createInstance() factory bodies.
 * - Procedural files (*.module, *.theme, *.install, *.profile, *.inc).
 * - Files outside a src/ directory, and files under tests/.
 *
 * Non-factory static methods and config entity methods are not exempt; a
 * genuine constraint there needs an explicit, justified phpcs:ignore.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class NoStaticServiceCallSniff implements Sniff {

  /**
   * Method names that are handed the container and may pull from it.
   *
   * @var array<string, true>
   */
  private const FACTORY_METHODS = [
    'create' => TRUE,
    'createinstance' => TRUE,
  ];

  /**
   * File extensions whose contents are procedural, not classes.
   *
   * @var array<string, true>
   */
  private const PROCEDURAL_EXTENSIONS = [
    'module' => TRUE,
    'theme' => TRUE,
    'install' => TRUE,
    'profile' => TRUE,
    'inc' => TRUE,
  ];

  /**
   * Scope tokens that mean "we are inside a class-like body".
   *
   * @var array<int, true>
   */
  private const CLASS_SCOPES = [
    T_CLASS => TRUE,
    T_TRAIT => TRUE,
    T_ANON_CLASS => TRUE,
    T_ENUM => TRUE,
  ];

  /**
   * Returns the token types this sniff listens for.
   *
   * @return array<int>
   *   List of token types.
   */
  public function register(): array {
    return [T_DOUBLE_COLON];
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
    if (!$this->isGovernedFile($phpcsFile->getFilename())) {
      return;
    }

    if (!$this->isDrupalClassReference($phpcsFile, $stackPtr)) {
      return;
    }

    $tokens = $phpcsFile->getTokens();
    $conditions = $tokens[$stackPtr]['conditions'] ?? [];

    if (!$this->isInsideClassBody($conditions)) {
      return;
    }

    if ($this->isInsideFactoryMethod($phpcsFile, $conditions)) {
      return;
    }

    $method = $phpcsFile->findNext(T_STRING, $stackPtr + 1);
    $called = $method === FALSE ? 'service' : $tokens[$method]['content'];

    $phpcsFile->addError(
      'Do not reach the container statically. Inject the dependency through '
      . 'the constructor instead of calling \\Drupal::%s(). Only create() and '
      . 'createInstance() may pull from the container.',
      $stackPtr,
      'StaticServiceCall',
      [$called]
    );
  }

  /**
   * Decides whether this rule governs the given file at all.
   *
   * @param string $filename
   *   Absolute path of the file being scanned.
   *
   * @return bool
   *   TRUE when the file is a class file under a src/ directory.
   */
  private function isGovernedFile(string $filename): bool {
    $path = str_replace('\\', '/', $filename);

    $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));
    if (isset(self::PROCEDURAL_EXTENSIONS[$extension])) {
      return FALSE;
    }

    if (str_contains($path, '/tests/')) {
      return FALSE;
    }

    return str_contains($path, '/src/');
  }

  /**
   * Decides whether the :: is preceded by a reference to the Drupal class.
   *
   * Matches both \Drupal:: and a bare Drupal::, and rejects any longer
   * namespaced name ending in Drupal so that, for example,
   * \Some\Vendor\Drupal:: is not treated as core's static container.
   *
   * @param \PHP_CodeSniffer\Files\File $phpcsFile
   *   The file being scanned.
   * @param int $stackPtr
   *   Position of the T_DOUBLE_COLON token.
   *
   * @return bool
   *   TRUE when the class reference is core's \Drupal.
   */
  private function isDrupalClassReference(File $phpcsFile, int $stackPtr): bool {
    $tokens = $phpcsFile->getTokens();

    $namePtr = $phpcsFile->findPrevious(T_WHITESPACE, $stackPtr - 1, NULL, TRUE);
    if ($namePtr === FALSE) {
      return FALSE;
    }

    // PHP 8 tokenizes \Drupal as one T_NAME_FULLY_QUALIFIED token; older
    // tokenizers split it into T_NS_SEPARATOR + T_STRING.
    $name = ltrim($tokens[$namePtr]['content'], '\\');
    if (strcasecmp($name, 'Drupal') !== 0) {
      return FALSE;
    }

    if ($tokens[$namePtr]['code'] !== T_STRING) {
      return TRUE;
    }

    // A bare T_STRING: make sure it is not the tail of a longer name such as
    // \Vendor\Drupal::, which is a different class entirely.
    $before = $phpcsFile->findPrevious(T_WHITESPACE, $namePtr - 1, NULL, TRUE);
    if ($before === FALSE || $tokens[$before]['code'] !== T_NS_SEPARATOR) {
      return TRUE;
    }

    $beforeSeparator = $phpcsFile->findPrevious(
      T_WHITESPACE,
      $before - 1,
      NULL,
      TRUE
    );

    return $beforeSeparator === FALSE
      || $tokens[$beforeSeparator]['code'] !== T_STRING;
  }

  /**
   * Decides whether the token sits inside a class-like body.
   *
   * @param array<int, int|string> $conditions
   *   The token's scope conditions, innermost last.
   *
   * @return bool
   *   TRUE when one of the enclosing scopes is a class, trait or enum.
   */
  private function isInsideClassBody(array $conditions): bool {
    foreach ($conditions as $code) {
      if (isset(self::CLASS_SCOPES[$code])) {
        return TRUE;
      }
    }

    return FALSE;
  }

  /**
   * Decides whether the token sits inside a container factory method.
   *
   * @param \PHP_CodeSniffer\Files\File $phpcsFile
   *   The file being scanned.
   * @param array<int, int|string> $conditions
   *   The token's scope conditions, keyed by the scope opener position.
   *
   * @return bool
   *   TRUE when an enclosing function is create() or createInstance().
   */
  private function isInsideFactoryMethod(File $phpcsFile, array $conditions): bool {
    // Keys are PHPCS token positions (always int), so no domain guard applies.
    foreach (array_keys($conditions) as $pointer) {
      if ($conditions[$pointer] !== T_FUNCTION) {
        continue;
      }

      $name = $phpcsFile->getDeclarationName($pointer);
      if ($name !== NULL && isset(self::FACTORY_METHODS[strtolower($name)])) {
        return TRUE;
      }
    }

    return FALSE;
  }

}
