<?php

declare(strict_types=1);

namespace Apex\Sniffs\Libraries;

use PHP_CodeSniffer\Files\File;
use PHP_CodeSniffer\Sniffs\Sniff;

/**
 * Validates library names defined in hook_library_info_build() implementations.
 *
 * Ensures dynamically-defined library names follow APEX naming conventions:
 * - Must be kebab-case (lowercase letters, numbers, hyphens only).
 * - No underscores allowed.
 * - No camelCase allowed.
 * - Must not start with the module name prefix.
 *
 * This sniff only covers dynamic libraries in PHP. Static .libraries.yml
 * files are validated separately by the npm script.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class LibraryNameSniff implements Sniff {

  /**
   * The kebab-case pattern for valid library names.
   */
  private const KEBAB_CASE_PATTERN = '/^[a-z][a-z0-9]*(-[a-z0-9]+)*$/';

  /**
   * Returns the token types this sniff listens for.
   *
   * @return array<int>
   *   List of token types.
   */
  public function register(): array {
    return [T_FUNCTION];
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

    // Find the function name.
    $namePtr = $phpcsFile->findNext(T_STRING, $stackPtr);
    if ($namePtr === FALSE) {
      return;
    }

    $functionName = $tokens[$namePtr]['content'];

    // Check if this is a library_info_build hook implementation.
    if (!$this->isLibraryInfoBuild($functionName)) {
      return;
    }

    // Find the function body opening brace.
    $openBrace = $phpcsFile->findNext(T_OPEN_CURLY_BRACKET, $stackPtr);
    if ($openBrace === FALSE || !isset($tokens[$openBrace]['bracket_closer'])) {
      return;
    }
    $closeBrace = $tokens[$openBrace]['bracket_closer'];

    // Extract the module name from the file path.
    $moduleName = $this->extractModuleName($phpcsFile->getFilename());

    // Scan the function body for array key definitions.
    $this->scanForLibraryNames($phpcsFile, $openBrace, $closeBrace, $moduleName);
  }

  /**
   * Checks if the function name matches a library_info_build hook.
   *
   * Matches both OOP hook methods (libraryInfoBuild) and procedural hook
   * functions (*_library_info_build).
   *
   * @param string $functionName
   *   The function or method name.
   *
   * @return bool
   *   TRUE if the function is a library_info_build hook implementation.
   */
  private function isLibraryInfoBuild(string $functionName): bool {
    // OOP hook method name.
    if (str_contains($functionName, 'libraryInfoBuild')) {
      return TRUE;
    }

    // Procedural hook function name.
    if (str_ends_with($functionName, '_library_info_build')) {
      return TRUE;
    }

    return FALSE;
  }

  /**
   * Extracts the module name from a file path.
   *
   * Looks for the module directory name in the path. For example,
   * "modules/apex_font/src/Hook/ApexFontHooks.php" yields "apex_font",
   * which is normalized to "apex-font" for comparison.
   *
   * @param string $filePath
   *   The full file path.
   *
   * @return string
   *   The module name in kebab-case, or empty string if not determinable.
   */
  private function extractModuleName(string $filePath): string {
    // Match module directory name from path.
    if (preg_match('#/modules/(apex[_a-z0-9]+)/#', $filePath, $matches)) {
      // Convert underscores to hyphens for comparison.
      return str_replace('_', '-', $matches[1]);
    }

    return '';
  }

  /**
   * Scans the function body for string array keys and validates them.
   *
   * Looks for patterns like $libraries['library-name'] where string
   * literals are used as array keys.
   *
   * @param \PHP_CodeSniffer\Files\File $phpcsFile
   *   The file being scanned.
   * @param int $openBrace
   *   Position of the function body opening brace.
   * @param int $closeBrace
   *   Position of the function body closing brace.
   * @param string $moduleName
   *   The module name in kebab-case for prefix checking.
   */
  private function scanForLibraryNames(File $phpcsFile, int $openBrace, int $closeBrace, string $moduleName): void {
    $tokens = $phpcsFile->getTokens();

    for ($i = $openBrace + 1; $i < $closeBrace; $i++) {
      // Look for string literals inside square brackets (array keys).
      if ($tokens[$i]['code'] !== T_OPEN_SQUARE_BRACKET) {
        continue;
      }

      // Find the string content inside the brackets.
      $stringPtr = $phpcsFile->findNext(
        T_CONSTANT_ENCAPSED_STRING,
        $i + 1,
        $closeBrace,
      );
      if ($stringPtr === FALSE) {
        continue;
      }

      // Ensure the string is directly inside this bracket pair.
      $closeBracketPtr = $phpcsFile->findNext(T_CLOSE_SQUARE_BRACKET, $i + 1);
      if ($closeBracketPtr === FALSE || $stringPtr > $closeBracketPtr) {
        continue;
      }

      // Skip sub-keys ('css', 'js', ...): only $libraries[...] is validated.
      $varPtr = $phpcsFile->findPrevious(T_VARIABLE, $i, $openBrace);
      if ($varPtr === FALSE) {
        continue;
      }

      $varName = $tokens[$varPtr]['content'];
      if ($varName !== '$libraries') {
        continue;
      }

      // Ensure this is the first bracket after the variable (top-level key).
      $betweenContent = '';
      for ($j = $varPtr + 1; $j < $i; $j++) {
        if ($tokens[$j]['code'] !== T_WHITESPACE) {
          $betweenContent .= $tokens[$j]['content'];
          break;
        }
      }
      if ($betweenContent !== '' && $betweenContent !== '[') {
        continue;
      }

      // Check there are no other brackets between variable and this one.
      $priorBracket = $phpcsFile->findNext(T_OPEN_SQUARE_BRACKET, $varPtr + 1, $i);
      if ($priorBracket !== FALSE && $priorBracket !== $i) {
        // This is a nested key like $libraries['name']['css'], skip it.
        continue;
      }

      // Extract the library name (strip quotes).
      $rawValue = $tokens[$stringPtr]['content'];
      $libraryName = trim($rawValue, "'\"");

      // Skip empty strings or variable interpolations.
      if ($libraryName === '' || str_contains($libraryName, '$')) {
        continue;
      }

      // A concatenation fragment ('header-layout-' . $name) is built at
      // runtime and cannot be validated statically.
      $nextNonWhitespace = $phpcsFile->findNext(
        [T_WHITESPACE],
        $stringPtr + 1,
        $closeBrace,
        TRUE,
      );
      if ($nextNonWhitespace !== FALSE && $tokens[$nextNonWhitespace]['code'] === T_STRING_CONCAT) {
        continue;
      }

      $this->validateLibraryName($phpcsFile, $stringPtr, $libraryName, $moduleName);
    }
  }

  /**
   * Validates a library name against APEX naming conventions.
   *
   * @param \PHP_CodeSniffer\Files\File $phpcsFile
   *   The file being scanned.
   * @param int $stackPtr
   *   The position of the library name token.
   * @param string $libraryName
   *   The library name to validate.
   * @param string $moduleName
   *   The module name in kebab-case.
   */
  private function validateLibraryName(File $phpcsFile, int $stackPtr, string $libraryName, string $moduleName): void {
    // Check for underscores.
    if (str_contains($libraryName, '_')) {
      $phpcsFile->addError(
        'Library name "%s" must not contain underscores; use kebab-case (e.g., "%s")',
        $stackPtr,
        'InvalidFormat',
        [$libraryName, str_replace('_', '-', $libraryName)],
      );
      return;
    }

    // Check for camelCase (uppercase letters).
    if (preg_match('/[A-Z]/', $libraryName)) {
      $phpcsFile->addError(
        'Library name "%s" must not use camelCase; use kebab-case (lowercase with hyphens)',
        $stackPtr,
        'InvalidFormat',
        [$libraryName],
      );
      return;
    }

    // Check kebab-case pattern.
    if (!preg_match(self::KEBAB_CASE_PATTERN, $libraryName)) {
      $phpcsFile->addError(
        'Library name "%s" must be kebab-case (pattern: %s)',
        $stackPtr,
        'InvalidFormat',
        [$libraryName, self::KEBAB_CASE_PATTERN],
      );
      return;
    }

    // Check for module name prefix.
    if ($moduleName !== '' && str_starts_with($libraryName, $moduleName . '-')) {
      $suggested = substr($libraryName, strlen($moduleName) + 1);
      $phpcsFile->addError(
        'Library name "%s" must not start with the module name prefix "%s"; use "%s" instead',
        $stackPtr,
        'InvalidFormat',
        [$libraryName, $moduleName, $suggested],
      );
    }
  }

}
