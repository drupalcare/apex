<?php

declare(strict_types=1);

namespace Drupal\Tests\apex\Unit;

use Drupal\Tests\apex\Traits\MonorepoRootTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

/**
 * The small numbered code conventions, each held by one assertion.
 *
 * Mechanical conventions (strict types, final services, promoted readonly
 * dependencies, match over switch, OOP hooks, theme-settings conventions,
 * no thead/tbody selectors) that no other gate checks. Scripts run through
 * `drush php:script` are outside the strict_types check: it changes their
 * argument coercion and none of them ships.
 *
 * Every scan reads code through the tokenizer or with comments removed, so a
 * rule mentioned in a docblock never counts.
 */
#[Group('apex')]
final class CodeConventionDriftTest extends TestCase {

  use MonorepoRootTrait;

  /**
   * Trees graded.
   *
   * @var list<string>
   */
  private const TREES = ['modules/apex', 'modules/apex_builder', 'themes'];

  /**
   * PHP-family extensions.
   *
   * @var list<string>
   */
  private const PHP = ['php', 'module', 'install', 'inc', 'theme'];

  /**
   * Procedural .module functions that are neither submit nor validate.
   *
   * @var array<string, string>
   */
  private const PROCEDURAL = [
    'apex_schemes_cache_flush' => 'hook_cache_flush wrapper needed during '
    . 'cache-rebuild bootstrap (its docblock says so)',
    'apex_color_cache_flush' => 'hook_cache_flush wrapper needed during '
    . 'cache-rebuild bootstrap, guarded against a stale container',
    'apex_menu_icon_pending_data' => 'static storage shared by a submit '
    . 'handler and a presave hook',
    'apex_menu_badge_pending_data' => 'static storage shared by a submit '
    . 'handler and a presave hook',
    'apex_form_drop_default_msg_colors' => 'a submit callback (rule 34: '
    . 'unset means omit) named for what it does',
    '_apex_block_form_entity_builder' => 'a block form #entity_builders '
    . 'callback, the entity-builder form of a submit handler',
    '_apex_schemes_clear_scheme_caches' => 'a helper called by a submit '
    . 'handler that must itself stay procedural',
  ];

  /**
   * Constructor parameters that may stay unpromoted: name => why.
   *
   * @var array<string, string>
   */
  private const UNPROMOTED = [
    'stringTranslation' => 'StringTranslationTrait declares the property',
    'providers' => 'a tagged iterator transformed before it is stored',
    'mappings' => 'transformed before it is stored',
  ];

  /**
   * Every PHP file declares strict types.
   */
  public function testEveryPhpFileDeclaresStrictTypes(): void {
    $missing = [];
    $files = array_filter(
      $this->files(self::PHP, TRUE),
      // Scripts run through `drush php:script`; strict_types could turn a
      // working one into a TypeError, and none ships.
      static fn(string $p): bool => !str_contains($p, '/scripts/')
        && !str_contains($p, '/tests/live/'),
    );
    foreach ($files as $path) {
      if (!$this->hasToken((string) file_get_contents($path), T_DECLARE)) {
        $missing[] = $this->relative($path);
      }
    }
    self::assertGreaterThan(1000, count($files), 'The PHP walk is broken.');
    self::assertSame([], $missing, 'Rule 1: add declare(strict_types=1).');
  }

  /**
   * Match, never switch.
   */
  public function testNoSwitchStatement(): void {
    $found = [];
    foreach ($this->files(self::PHP) as $path) {
      if ($this->hasToken((string) file_get_contents($path), T_SWITCH)) {
        $found[] = $this->relative($path);
      }
    }
    self::assertSame([], $found, 'Rule 10: use a match expression.');
  }

  /**
   * Module hooks are OOP; .module keeps only form callbacks.
   */
  public function testModuleFilesHoldOnlyFormCallbacks(): void {
    $found = [];
    $graded = 0;
    foreach ($this->files(['module']) as $path) {
      $source = (string) file_get_contents($path);
      foreach ($this->functionNames($source) as $name) {
        $graded++;
        if (!preg_match('/_(submit|validate)$/', $name)
          && !isset(self::PROCEDURAL[$name])) {
          $found[] = $this->relative($path) . '::' . $name . '()';
        }
      }
    }
    self::assertGreaterThanOrEqual(15, $graded, 'The .module walk is broken.');
    self::assertSame(
      [],
      $found,
      "Rule 12: implement the hook in src/Hook/ with #[Hook], or add the "
      . "function to PROCEDURAL with the reason it must stay procedural.\n\n  "
      . implode("\n  ", $found)
    );
  }

  /**
   * Every PROCEDURAL entry still exists, so the list cannot go stale.
   */
  public function testEveryProceduralAllowanceIsStillUsed(): void {
    $names = [];
    foreach ($this->files(['module']) as $path) {
      $names = [
        ...$names,
        ...$this->functionNames((string) file_get_contents($path)),
      ];
    }
    self::assertSame(
      [],
      array_values(array_diff(array_keys(self::PROCEDURAL), $names)),
      'These PROCEDURAL entries no longer exist; delete them.'
    );
  }

  /**
   * Theme-settings conventions about specific names in code.
   */
  public function testThemeSettingsConventions(): void {
    $found = [];
    foreach ($this->files(self::PHP) as $path) {
      $relative = $this->relative($path);
      $code = $this->code((string) file_get_contents($path));
      if (str_contains($code, 'form_system_theme_settings_alter')
        && !str_ends_with($relative, '/ApexThemeSettingsFormAlterHooks.php')) {
        $found[] = "{$relative}: rule 14, theme settings go through the "
          . 'apex_theme_settings events, not the form alter';
      }
      if (str_contains($relative, '/EventSubscriber/')
        && preg_match('/theme_get_setting\(\s*[^,()]+\)/', $code)) {
        $found[] = "{$relative}: rule 17, pass the theme name to "
          . 'theme_get_setting()';
      }
      if (str_contains($code, 'classes_page_wrapper')) {
        $found[] = "{$relative}: rule 18, use attributes_page_wrapper";
      }
    }
    self::assertSame([], $found, implode("\n", $found));
  }

  /**
   * Services are final, with promoted readonly dependencies.
   */
  public function testServicesAreFinalWithReadonlyDependencies(): void {
    $found = [];
    $graded = 0;
    foreach ($this->serviceFiles() as $class => $path) {
      $source = (string) file_get_contents($path);
      $modifiers = '/^\s*((?:(?:final|abstract|readonly)\s+)*)class\s+\w+/m';
      if (!preg_match($modifiers, $source, $declaration)) {
        continue;
      }
      $graded++;
      if (!preg_match('/\b(final|abstract)\b/', $declaration[1])) {
        $found[] = "{$class}: rule 2, make it final";
      }
      $readonlyClass = str_contains($declaration[1], 'readonly');
      $parameters = $this->constructorParameters($source);
      foreach ($parameters as [$name, $promoted, $readonly]) {
        if (!$promoted && !isset(self::UNPROMOTED[$name])) {
          $found[] = "{$class}: rule 3, promote \${$name}";
        }
        elseif ($promoted && !$readonly && !$readonlyClass) {
          $found[] = "{$class}: rule 3, make \${$name} readonly";
        }
      }
    }
    self::assertGreaterThanOrEqual(250, $graded, 'The service walk is broken.');
    self::assertSame([], $found, implode("\n", $found));
  }

  /**
   * Every theme-setting key starts with its module's suffix.
   */
  public function testThemeSettingKeysCarryTheirModuleSuffix(): void {
    $found = [];
    $graded = 0;
    $schemas = glob($this->root()
      . '/modules/apex/modules/*/config/schema/*.schema.yml') ?: [];
    foreach ($schemas as $path) {
      $module = basename(dirname($path, 3));
      $keys = $this->themeSettingKeys($path, $module);
      foreach ($keys as $key => $ok) {
        $graded++;
        if (!$ok) {
          $found[] = $this->relative($path) . ': ' . $key;
        }
      }
    }
    self::assertGreaterThanOrEqual(400, $graded, 'The schema walk is broken.');
    self::assertSame(
      [],
      $found,
      "Rule 8: a theme-setting key is {module_suffix}__{feature}.\n  "
      . implode("\n  ", $found)
    );
  }

  /**
   * Theme-setting keys in one schema file, each with whether it is prefixed.
   *
   * @param string $path
   *   A `*.schema.yml` path.
   * @param string $module
   *   The owning module's machine name.
   *
   * @return array<string, bool>
   *   Key => TRUE when it starts with the module suffix and `__`.
   */
  private function themeSettingKeys(
    string $path,
    string $module,
  ): array {
    $suffix = preg_replace('/^apex_/', '', $module) . '__';
    $keys = [];
    foreach (Yaml::parseFile($path) ?? [] as $type => $definition) {
      if (!str_ends_with((string) $type, '.theme_settings')
        || !is_array($definition)) {
        continue;
      }
      foreach (array_keys($definition['mapping'] ?? []) as $key) {
        $keys[(string) $key] = str_starts_with((string) $key, $suffix);
      }
    }

    return $keys;
  }

  /**
   * No thead or tbody in a selector.
   */
  public function testNoTableSectionSelectors(): void {
    $found = [];
    foreach ($this->files(['css']) as $path) {
      $css = (string) preg_replace(
        '#/\*.*?\*/#s',
        '',
        (string) file_get_contents($path)
      );
      preg_match_all('/([^{};]+)\{/', $css, $selectors);
      foreach ($selectors[1] as $selector) {
        if (!str_contains($selector, '@')
          && preg_match('/(?<![\w-])(thead|tbody)\b/', $selector)) {
          $found[] = $this->relative($path) . ': ' . trim($selector);
        }
      }
    }
    self::assertSame(
      [],
      $found,
      "PATCH 002: tables may lack thead/tbody, so select rows directly.\n  "
      . implode("\n  ", $found)
    );
  }

  /**
   * Each detector sees its violation and ignores comments.
   */
  public function testTheDetectorsSeeViolationsNotComments(): void {
    $declare = "<?php\ndeclare(strict_types=1);\n";
    self::assertFalse(
      $this->hasToken('<?php // declare(strict_types=1);', T_DECLARE)
    );
    self::assertTrue($this->hasToken($declare, T_DECLARE));
    self::assertFalse($this->hasToken('<?php /* switch ($x) {} */', T_SWITCH));
    self::assertTrue($this->hasToken("<?php\nswitch (\$x) {}\n", T_SWITCH));
    self::assertSame(
      ['foo_submit', 'foo_hook'],
      $this->functionNames(
        "<?php\n/** function foo_doc() {} */\nfunction foo_submit() {}\n"
        . "function foo_hook() {}\nfn() => 1;\n"
      )
    );
    $parameters = $this->constructorParameters(
      "<?php\nfinal class X {\n  public function __construct(\n"
      . "    #[Autowire('a')]\n    private readonly A \$a,\n"
      . "    protected B \$b,\n    C \$stringTranslation,\n  ) {}\n}\n"
    );
    self::assertSame(
      [
        ['a', TRUE, TRUE],
        ['b', TRUE, FALSE],
        ['stringTranslation', FALSE, FALSE],
      ],
      $parameters
    );
  }

  /**
   * Whether a source holds a token of the given type.
   *
   * @param string $source
   *   PHP source.
   * @param int $type
   *   The token type.
   *
   * @return bool
   *   TRUE when present.
   */
  private function hasToken(string $source, int $type): bool {
    foreach (token_get_all($source) as $token) {
      if (is_array($token) && $token[0] === $type) {
        return TRUE;
      }
    }

    return FALSE;
  }

  /**
   * Names of the top-level functions a source declares.
   *
   * @param string $source
   *   PHP source.
   *
   * @return list<string>
   *   Function names in source order.
   */
  private function functionNames(string $source): array {
    $tokens = array_values(array_filter(
      token_get_all($source),
      static fn($t): bool => !is_array($t) || $t[0] !== T_WHITESPACE
    ));
    $names = [];
    foreach ($tokens as $i => $token) {
      if (is_array($token) && $token[0] === T_FUNCTION
        && is_array($tokens[$i + 1] ?? NULL)
        && $tokens[$i + 1][0] === T_STRING) {
        $names[] = $tokens[$i + 1][1];
      }
    }

    return $names;
  }

  /**
   * A constructor's parameters: [name, promoted, readonly].
   *
   * @param string $source
   *   PHP source of one class.
   *
   * @return list<array{0: string, 1: bool, 2: bool}>
   *   One entry per parameter.
   */
  private function constructorParameters(string $source): array {
    $tokens = token_get_all($source);
    $count = count($tokens);
    for ($i = 0; $i < $count; $i++) {
      if (!is_array($tokens[$i])
        || strtolower($tokens[$i][1]) !== '__construct') {
        continue;
      }
      $parameters = [];
      $depth = 0;
      $promoted = FALSE;
      $readonly = FALSE;
      for ($j = $i + 1; $j < $count; $j++) {
        $token = $tokens[$j];
        $text = is_array($token) ? $token[1] : $token;
        $type = is_array($token) ? $token[0] : NULL;
        if ($text === '(' || $text === '[' || $type === T_ATTRIBUTE) {
          $depth++;
        }
        elseif ($text === ')' || $text === ']') {
          $depth--;
          if ($depth === 0) {
            return $parameters;
          }
        }
        elseif ($depth === 1
          && in_array($type, [T_PRIVATE, T_PROTECTED, T_PUBLIC], TRUE)) {
          $promoted = TRUE;
        }
        elseif ($depth === 1 && $type === T_READONLY) {
          $readonly = TRUE;
        }
        elseif ($depth === 1 && $type === T_VARIABLE) {
          $parameters[] = [substr($text, 1), $promoted, $readonly];
          $promoted = FALSE;
          $readonly = FALSE;
        }
      }
    }

    return [];
  }

  /**
   * PHP source with comments removed.
   *
   * @param string $source
   *   PHP source.
   *
   * @return string
   *   The source without comments.
   */
  private function code(string $source): string {
    $out = '';
    foreach (token_get_all($source) as $token) {
      $comment = [T_COMMENT, T_DOC_COMMENT];
      if (is_array($token) && in_array($token[0], $comment, TRUE)) {
        continue;
      }
      $out .= is_array($token) ? $token[1] : $token;
    }

    return $out;
  }

  /**
   * Registered service classes mapped to their files.
   *
   * @return array<string, string>
   *   Class name => absolute path.
   */
  private function serviceFiles(): array {
    $dirs = [];
    $definitions = [];
    foreach ($this->files(['yml']) as $path) {
      if (str_ends_with($path, '.info.yml')) {
        $dirs[basename($path, '.info.yml')] = dirname($path);
      }
      elseif (str_ends_with($path, '.services.yml')) {
        $definitions[] = $path;
      }
    }
    $found = [];
    foreach ($definitions as $yml) {
      $services = Yaml::parseFile($yml, Yaml::PARSE_CUSTOM_TAGS)['services']
        ?? [];
      foreach ($services as $id => $definition) {
        if (!is_array($definition) || isset($definition['alias'])) {
          continue;
        }
        $class = ltrim((string) ($definition['class']
          ?? (str_contains((string) $id, '\\') ? $id : '')), '\\');
        if (preg_match('/^Drupal\\\\(\w+)\\\\(.+)$/', $class, $m)
          && isset($dirs[$m[1]])) {
          $path = $dirs[$m[1]] . '/src/'
            . str_replace('\\', '/', $m[2]) . '.php';
          if (is_file($path)) {
            $found[$class] = $path;
          }
        }
      }
    }

    return $found;
  }

  /**
   * Files in the graded trees with the given extensions.
   *
   * @param list<string> $extensions
   *   Extensions to include.
   * @param bool $withTests
   *   Whether files under tests/ are included.
   *
   * @return list<string>
   *   Absolute paths, sorted.
   */
  private function files(array $extensions, bool $withTests = FALSE): array {
    $found = [];
    foreach (self::TREES as $tree) {
      $iterator = new \RecursiveIteratorIterator(
        new \RecursiveDirectoryIterator(
          $this->root() . '/' . $tree,
          \FilesystemIterator::SKIP_DOTS
        )
      );
      foreach ($iterator as $file) {
        if (!$file instanceof \SplFileInfo || !$file->isFile()) {
          continue;
        }
        $path = $file->getPathname();
        if (!in_array($file->getExtension(), $extensions, TRUE)
          || str_contains($path, '/node_modules/')
          || str_contains($path, '/vendor/')
          || (!$withTests && str_contains($path, '/tests/'))) {
          continue;
        }
        $found[] = $path;
      }
    }
    sort($found);

    return $found;
  }

  /**
   * A repository-relative path.
   *
   * @param string $file
   *   Absolute path.
   *
   * @return string
   *   The path with the repository root removed.
   */
  private function relative(string $file): string {
    return str_replace($this->root() . '/', '', $file);
  }

  /**
   * The repository root.
   *
   * @return string
   *   Absolute path.
   */
  private function root(): string {
    return self::requireMonorepoRoot();
  }

}
