<?php

declare(strict_types=1);

namespace Drupal\apex_preloader\Service\Preloader;

use Drupal\apex\Service\ThemeDetectionServiceInterface;
use Drupal\Component\Utility\Color;
use Drupal\apex_preloader\PreloaderDefaults;
use Drupal\Component\Utility\UrlHelper;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Config\ImmutableConfig;
use Drupal\Core\Extension\ThemeHandlerInterface;
use Drupal\Core\Extension\ThemeSettingsProvider;
use Drupal\Core\File\FileUrlGeneratorInterface;
use Drupal\Core\Logger\LoggerChannelInterface;
use Drupal\Core\Path\CurrentPathStack;
use Drupal\Core\Path\PathMatcherInterface;
use Drupal\Core\Routing\RouteMatchInterface;
use Drupal\Core\Session\AccountProxyInterface;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Decides preloader visibility and builds config for template/CSS.
 *
 * Config keys and CSS variable names follow project naming:
 * preloader__* settings map to --apex-preloader-* in injected CSS.
 *
 * @package Drupal\apex_preloader\Service\Preloader
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
  */
final class PreloaderDecisionService implements PreloaderDecisionServiceInterface {

  private const MIN_DISPLAY_TIME_MIN = 0;
  private const MIN_DISPLAY_TIME_MAX = 10000;
  private const MAX_DISPLAY_TIME_MIN = 500;
  private const MAX_DISPLAY_TIME_MAX = 60000;

  private const VISIBILITY_ENTIRE_SITE = 'entire_site';
  private const VISIBILITY_FRONT_ONLY = 'front_only';
  private const VISIBILITY_EXCEPT_FRONT = 'except_front';

  /**
   * Constructs the service.
   *
   * @param \Drupal\apex\Service\ThemeDetectionServiceInterface $themeDetection
   *   Theme detection service.
   * @param \Drupal\Core\Config\ConfigFactoryInterface $configFactory
   *   Config factory.
   * @param \Drupal\Core\Session\AccountProxyInterface $currentUser
   *   Current user.
   * @param \Drupal\Core\Path\PathMatcherInterface $pathMatcher
   *   Path matcher (front page check).
   * @param \Drupal\Core\Path\CurrentPathStack $currentPath
   *   Current path stack for path rules.
   * @param \Drupal\Core\File\FileUrlGeneratorInterface $fileUrlGenerator
   *   File URL generator (for public://, private://).
   * @param \Symfony\Component\HttpFoundation\RequestStack $requestStack
   *   Request stack (for base URL when resolving relative paths).
   * @param \Drupal\Core\Extension\ThemeHandlerInterface $themeHandler
   *   Theme handler (for theme path when using default logo).
   * @param \Drupal\Core\Routing\RouteMatchInterface $routeMatch
   *   The current route match.
   * @param \Drupal\Core\Logger\LoggerChannelInterface $logger
   *   The logger channel.
   * @param \Drupal\Core\Extension\ThemeSettingsProvider $themeSettingsProvider
   *   The theme settings provider.
   */
  public function __construct(
    private readonly ThemeDetectionServiceInterface $themeDetection,
    private readonly ConfigFactoryInterface $configFactory,
    private readonly AccountProxyInterface $currentUser,
    private readonly PathMatcherInterface $pathMatcher,
    private readonly CurrentPathStack $currentPath,
    private readonly FileUrlGeneratorInterface $fileUrlGenerator,
    private readonly RequestStack $requestStack,
    private readonly ThemeHandlerInterface $themeHandler,
    private readonly RouteMatchInterface $routeMatch,
    private readonly LoggerChannelInterface $logger,
    private readonly ThemeSettingsProvider $themeSettingsProvider,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function getDecision(): array {
    if (!$this->themeDetection->isApexTheme()) {
      return ['show' => FALSE, 'config' => []];
    }

    // Disable preloader on Layout Builder routes — the overlay and
    // scroll-lock interfere with the in-place editing experience.
    $routeName = $this->routeMatch->getRouteName() ?? '';
    if (str_starts_with($routeName, 'layout_builder.')) {
      return ['show' => FALSE, 'config' => []];
    }

    $themeName = $this->themeDetection->getActiveThemeName();
    $settings = $this->configFactory->get($themeName . '.settings');

    // The master switch is the first settings check; everything below only
    // narrows "where".
    $on = $settings->get('preloader__on');
    if (!(bool) ($on ?? PreloaderDefaults::ON)) {
      return ['show' => FALSE, 'config' => []];
    }

    $disableAuthenticated = (bool) $settings->get('preloader__disable_authenticated_on');
    if ($disableAuthenticated && $this->currentUser->isAuthenticated()) {
      return ['show' => FALSE, 'config' => []];
    }

    // Phase 2: Visibility (entire_site | front_only | except_front).
    $visibility = $this->sanitizeVisibility($settings->get('preloader__visibility'));
    $isFront = $this->pathMatcher->isFrontPage();
    if ($visibility === self::VISIBILITY_FRONT_ONLY && !$isFront) {
      return ['show' => FALSE, 'config' => []];
    }
    if ($visibility === self::VISIBILITY_EXCEPT_FRONT && $isFront) {
      return ['show' => FALSE, 'config' => []];
    }

    // Phase 2: Path rules (include/exclude by path).
    $pathRules = $settings->get('preloader__path_rules');
    $pathRulesNonEmpty = is_string($pathRules) && trim($pathRules) !== '';
    if ($pathRulesNonEmpty && !$this->pathMatchesRules($pathRules)) {
      return ['show' => FALSE, 'config' => []];
    }

    $minTime = $this->clamp(
      $this->getIntOrDefault($settings->get('preloader__min_display_time_value'), PreloaderDefaults::MIN_DISPLAY_TIME),
      self::MIN_DISPLAY_TIME_MIN,
      self::MIN_DISPLAY_TIME_MAX
    );
    $maxTime = $this->clamp(
      $this->getIntOrDefault($settings->get('preloader__max_display_time_value'), PreloaderDefaults::MAX_DISPLAY_TIME),
      self::MAX_DISPLAY_TIME_MIN,
      self::MAX_DISPLAY_TIME_MAX
    );
    if ($maxTime < $minTime) {
      $maxTime = $minTime;
    }

    $config = [
      'style' => $this->sanitizeStyle($settings->get('preloader__style')),
      'hide_below_width_value' => max(0, $this->getIntOrDefault($settings->get('preloader__hide_below_width_value'), PreloaderDefaults::HIDE_BELOW_WIDTH)),
      'min_display_time_value' => $minTime,
      'max_display_time_value' => $maxTime,
      'background_color' => $this->sanitizeHex($settings->get('preloader__background_color'), PreloaderDecisionServiceInterface::DEFAULT_BACKGROUND_COLOR),
      'spinner_color' => $this->sanitizeHex($settings->get('preloader__spinner_color'), PreloaderDecisionServiceInterface::DEFAULT_SPINNER_COLOR),
      // Phase 2.
      'visibility' => $visibility,
      'animation' => $this->sanitizeAnimation($settings->get('preloader__animation')),
      'transition' => $this->sanitizeTransition($settings->get('preloader__transition')),
      'text_text' => $this->getStringOrNull($settings->get('preloader__text_text')),
      'text_font_size_value' => $this->clamp(
        $this->getIntOrDefault($settings->get('preloader__text_font_size_value'), PreloaderDefaults::TEXT_FONT_SIZE),
        1,
        124
      ),
      'logo_url' => $this->resolvePreloaderLogoUrl($settings, $themeName),
      'logo_width_value' => $this->clamp(
        $this->getIntOrDefault($settings->get('preloader__logo_width_value'), PreloaderDefaults::LOGO_WIDTH),
        1,
        512
      ),
      'logo_height_value' => $this->clamp(
        $this->getIntOrDefault($settings->get('preloader__logo_height_value'), PreloaderDefaults::LOGO_HEIGHT),
        1,
        512
      ),
      'logo_opacity_value' => $this->clamp(
        $this->getIntOrDefault($settings->get('preloader__logo_opacity_value'), PreloaderDefaults::LOGO_OPACITY),
        0,
        100
      ),
      'progress' => $this->sanitizeProgress($settings->get('preloader__progress')),
      'progress_position' => $this->sanitizeProgressPosition($settings->get('preloader__progress_position')),
      'message' => $this->getStringOrNull($settings->get('preloader__message')),
      'message_format' => $this->sanitizeMessageFormat($settings->get('preloader__message_format')),
      'background_type' => $this->sanitizeBackgroundType($settings->get('preloader__background_type')),
      'background_opacity_value' => $this->clamp(
        $this->getIntOrDefault($settings->get('preloader__background_opacity_value'), PreloaderDefaults::BACKGROUND_OPACITY),
        0,
        100
      ),
      'background_image_url' => $this->resolvePathOrUriToUrl($settings->get('preloader__background_image_url')),
      'background_gradient_from' => $this->sanitizeHex($settings->get('preloader__background_gradient_from'), PreloaderDecisionServiceInterface::DEFAULT_GRADIENT_FROM),
      'background_gradient_to' => $this->sanitizeHex($settings->get('preloader__background_gradient_to'), PreloaderDecisionServiceInterface::DEFAULT_GRADIENT_TO),
      // Testing mode: gated on the permission the theme settings form
      // requires, so a forgotten setting cannot hold every visitor behind a
      // 30s overlay.
      'force_show_30s_on' => (bool) $settings->get('preloader__force_show_30s_on')
        && $this->currentUser->hasPermission('administer themes'),
      'hide_on' => $this->sanitizeHideOn($settings->get('preloader__hide_on')),
    ];

    $cacheContexts = [];
    if ($visibility !== self::VISIBILITY_ENTIRE_SITE || $pathRulesNonEmpty) {
      $cacheContexts[] = 'url.path';
    }
    // forceShow30s depends on the viewer's permissions, so vary by them.
    if ((bool) $settings->get('preloader__force_show_30s_on')) {
      $cacheContexts[] = 'user.permissions';
    }

    return [
      'show' => TRUE,
      'config' => $config,
      'cache_contexts' => $cacheContexts,
    ];
  }

  /**
   * Checks if current path matches optional include/exclude path rules.
   *
   * Rules: one path per line; lines starting with "-/" = exclude.
   * Include list non-empty: show only if path matches an include.
   * Exclude list: hide if path matches any exclude.
   * Supports wildcards: use * to match any segment
   * (e.g. card/* or -/user/123/edit).
   *
   * @param string $pathRules
   *   Raw textarea value (one path per line).
   *
   * @return bool
   *   TRUE if preloader should show based on path rules.
   */
  private function pathMatchesRules(string $pathRules): bool {
    $paths = $this->currentRequestPaths();
    $includes = [];
    $excludes = [];
    foreach (explode("\n", $pathRules) as $line) {
      $line = trim($line);
      if ($line === '') {
        continue;
      }
      if (str_starts_with($line, '-/')) {
        $excludes[] = trim(substr($line, 2), '/');
      }
      else {
        $includes[] = trim($line, '/');
      }
    }
    foreach ($excludes as $exclude) {
      if ($exclude !== '' && $this->anyPathMatchesRule($paths, $exclude)) {
        return FALSE;
      }
    }
    if ($includes !== []) {
      $match = FALSE;
      foreach ($includes as $include) {
        if ($include !== '' && $this->anyPathMatchesRule($paths, $include)) {
          $match = TRUE;
          break;
        }
      }
      if (!$match) {
        return FALSE;
      }
    }
    return TRUE;
  }

  /**
   * The current path, in both forms a site builder might type a rule for.
   *
   * Rules may be written against aliases ("card/*"), but
   * `CurrentPathStack::getPath()` returns the internal path (e.g. "/node/5")
   * once routing has run (RouteProvider.php:212-213). So the raw request
   * path (CurrentPathStack.php:56) is matched too, mirroring core's
   * two-path contract in system.RequestPath::evaluate() without adding
   * `path_alias.manager` as a constructor dependency
   * (ServiceDependencyLimitDriftTest::KNOWN).
   *
   * @return list<string>
   *   One or two path strings (internal and, when different, the raw
   *   request path), each trimmed of leading/trailing slashes.
   */
  private function currentRequestPaths(): array {
    $paths = [trim($this->currentPath->getPath(), '/')];
    $request = $this->requestStack->getCurrentRequest();
    if ($request !== NULL) {
      $rawPath = trim($request->getPathInfo(), '/');
      if (!in_array($rawPath, $paths, TRUE)) {
        $paths[] = $rawPath;
      }
    }
    return $paths;
  }

  /**
   * Whether any candidate path (internal or alias) matches a single rule.
   *
   * @param list<string> $paths
   *   Candidate paths from ::currentRequestPaths().
   * @param string $rule
   *   One rule (no leading -/).
   *
   * @return bool
   *   TRUE when any candidate path matches the rule.
   */
  private function anyPathMatchesRule(array $paths, string $rule): bool {
    foreach ($paths as $path) {
      if ($this->pathMatchesRule($path, $rule)) {
        return TRUE;
      }
    }
    return FALSE;
  }

  /**
   * Returns whether the current path matches a single rule (with optional *).
   *
   * If the rule contains *, it is treated as a glob
   * (e.g. card/* matches card/123).
   * Otherwise: exact match or prefix match
   * (e.g. card matches card, card/123).
   *
   * @param string $path
   *   Current path (no leading/trailing slash).
   * @param string $rule
   *   One rule (no leading -/).
   *
   * @return bool
   *   TRUE when the path matches the rule (exact, prefix, or glob).
   */
  private function pathMatchesRule(string $path, string $rule): bool {
    if (str_contains($rule, '*')) {
      // * matches any characters within a path segment
      // (same as fnmatch FNM_PATHNAME).
      return $this->pathMatchesGlobPathname($path, $rule);
    }
    return $path === $rule || str_starts_with($path . '/', $rule . '/');
  }

  /**
   * Glob match where * does not cross / (fnmatch FNM_PATHNAME behavior).
   */
  private function pathMatchesGlobPathname(string $path, string $pattern): bool {
    $delimiter = '#';
    $regex = '^';
    $parts = explode('*', $pattern);
    foreach ($parts as $index => $part) {
      if ($index > 0) {
        $regex .= '[^/]*';
      }
      $regex .= preg_quote($part, $delimiter);
    }
    $regex .= '$';

    return (bool) preg_match($delimiter . $regex . $delimiter, $path);
  }

  /**
   * Normalizes visibility scope to a supported constant.
   */
  private function sanitizeVisibility(mixed $v): string {
    $allowed = [
      self::VISIBILITY_ENTIRE_SITE,
      self::VISIBILITY_FRONT_ONLY,
      self::VISIBILITY_EXCEPT_FRONT,
    ];
    $s = is_string($v) ? $v : '';
    return in_array($s, $allowed, TRUE) ? $s : PreloaderDefaults::VISIBILITY;
  }

  /**
   * Normalizes the animation style to a supported keyword.
   */
  private function sanitizeAnimation(mixed $v): string {
    $allowed = ['spinner', 'pulse', 'bar', 'fade_scale'];
    $s = is_string($v) ? $v : '';
    return in_array($s, $allowed, TRUE) ? $s : PreloaderDefaults::ANIMATION;
  }

  /**
   * Normalizes the transition effect to a supported keyword.
   */
  private function sanitizeTransition(mixed $v): string {
    $allowed = [
      'fade',
      'slide_up',
      'slide_down',
      'slide_left',
      'slide_right',
      'zoom_out',
      'blur',
    ];
    $s = is_string($v) ? $v : '';
    return in_array($s, $allowed, TRUE) ? $s : PreloaderDefaults::TRANSITION;
  }

  /**
   * Normalizes when the preloader hides (load vs DOM ready).
   */
  private function sanitizeHideOn(mixed $v): string {
    $allowed = ['load', 'dom_ready'];
    $s = is_string($v) ? $v : '';
    return in_array($s, $allowed, TRUE) ? $s : PreloaderDefaults::HIDE_ON;
  }

  /**
   * Normalizes progress indicator mode to a supported keyword.
   */
  private function sanitizeProgress(mixed $v): string {
    $allowed = ['none', 'bar', 'percentage', 'both'];
    $s = is_string($v) ? $v : '';
    return in_array($s, $allowed, TRUE) ? $s : PreloaderDefaults::PROGRESS;
  }

  /**
   * Normalizes progress label position (above or below).
   */
  private function sanitizeProgressPosition(mixed $v): string {
    $allowed = ['above', 'below'];
    $s = is_string($v) ? $v : '';
    return in_array($s, $allowed, TRUE) ? $s : PreloaderDefaults::PROGRESS_POSITION;
  }

  /**
   * Normalizes background type to a supported keyword.
   */
  private function sanitizeBackgroundType(mixed $v): string {
    $allowed = ['solid', 'gradient', 'transparent', 'image'];
    $s = is_string($v) ? $v : '';
    return in_array($s, $allowed, TRUE) ? $s : PreloaderDefaults::BACKGROUND_TYPE;
  }

  /**
   * Passes the stored text format id through, as core's text fields do.
   *
   * There is no allowlist here on purpose: format-use access is checked when
   * the message is saved (the text_format element offers only the formats
   * the account may use, filter/src/Element/TextFormat.php), and render
   * trusts the stored id (TextDefaultFormatter::viewElements()). A missing
   * or disabled format fails closed in ProcessedText::preRenderText(): empty
   * markup plus a watchdog alert.
   *
   * @param mixed $v
   *   The stored `preloader__message_format` value.
   *
   * @return string
   *   The stored format id, or PreloaderDefaults::MESSAGE_FORMAT when none is
   *   stored: a value equal to the default is not stored (rule 34), so unset
   *   means the default.
   */
  private function sanitizeMessageFormat(mixed $v): string {
    return is_string($v) && $v !== '' ? $v : PreloaderDefaults::MESSAGE_FORMAT;
  }

  /**
   * Extracts a non-empty string from mixed config values.
   */
  private function getStringOrNull(mixed $v): ?string {
    if ($v === NULL || $v === '') {
      return NULL;
    }
    if (is_array($v)) {
      return isset($v['value']) && is_string($v['value']) ? $v['value'] : NULL;
    }
    return (string) $v;
  }

  /**
   * Resolves preloader logo URL from default-theme or custom-path settings.
   *
   * When "Use the logo supplied by the theme" is checked, uses the same logo
   * as the site (theme settings: default_logo and logo_path). When unchecked,
   * uses the preloader custom path (preloader__logo_url).
   *
   * @param \Drupal\Core\Config\ImmutableConfig $settings
   *   The theme's .settings config (e.g. apex_theme.settings).
   * @param string $themeName
   *   Active theme machine name.
   *
   * @return string|null
   *   Absolute URL for the logo, or NULL if none.
   */
  private function resolvePreloaderLogoUrl(ImmutableConfig $settings, string $themeName): ?string {
    // The fallback names PreloaderDefaults, the single owner of this default.
    $useDefault = $settings->get('preloader__logo_use_default_on');
    $useDefault = ($useDefault === NULL || $useDefault === '')
      ? PreloaderDefaults::LOGO_USE_DEFAULT
      : (bool) $useDefault;

    if ($useDefault) {
      return $this->resolveThemeLogoUrl($settings, $themeName);
    }

    return $this->resolvePathOrUriToUrl($settings->get('preloader__logo_url'));
  }

  /**
   * Resolves the theme's logo URL (same as Appearance > Theme settings > Logo).
   *
   * Prefers the resolved 'logo.url' theme setting that Drupal stores on save;
   * otherwise falls back to default_logo + theme path, or logo_path.
   *
   * @param \Drupal\Core\Config\ImmutableConfig $settings
   *   The theme's .settings config.
   * @param string $themeName
   *   Active theme machine name.
   *
   * @return string|null
   *   Absolute URL for the theme logo, or NULL.
   */
  private function resolveThemeLogoUrl(ImmutableConfig $settings, string $themeName): ?string {
    // The resolved URL works for default and custom logos alike.
    $logoUrl = $this->themeSettingsProvider->getSetting('logo.url', $themeName);
    if (is_string($logoUrl) && trim($logoUrl) !== '') {
      return trim($logoUrl);
    }

    // Fallback: build from default_logo + theme path or logo_path.
    $defaultLogo = $settings->get('default_logo');
    $themeUsesDefault = ($defaultLogo === NULL || $defaultLogo === '' || (bool) $defaultLogo);

    if ($themeUsesDefault) {
      try {
        $theme = $this->themeHandler->getTheme($themeName);
        $themePath = $theme->getPath();
        if ($themePath !== '') {
          $request = $this->requestStack->getCurrentRequest();
          if ($request !== NULL) {
            $base = $request->getSchemeAndHttpHost() . $request->getBasePath();
            return rtrim($base, '/') . '/' . $themePath . '/logo.png';
          }
        }
      }
      catch (\Throwable $e) {
        $this->logger->warning(
          'Could not generate URL for preloader asset: @error',
          ['@error' => $e->getMessage()],
        );
        return NULL;
      }
      return NULL;
    }

    $logoPath = $settings->get('logo_path');
    $path = $this->getStringOrNull($logoPath);
    if ($path === NULL || trim($path) === '') {
      return NULL;
    }
    return $this->resolvePathOrUriToUrl(trim($path));
  }

  /**
   * Resolves a path or URI to an absolute URL (logo and background image).
   *
   * Accepts: full http(s) URL, public:// or private:// stream wrapper,
   * path relative to Drupal root (e.g. themes/custom/apex_theme/logo.svg),
   * or a filename/path relative to the public filesystem (e.g. logo.svg).
   *
   * @param mixed $v
   *   Raw value from theme setting (string, or array from mis-saved config).
   *
   * @return string|null
   *   Absolute URL for use in img src or CSS url(), or NULL if empty/invalid.
   */
  private function resolvePathOrUriToUrl(mixed $v): ?string {
    $s = $this->getStringOrNull($v);
    if ($s === NULL) {
      return NULL;
    }
    $s = trim($s);
    if ($s === '') {
      return NULL;
    }

    // Full http(s) URL: allowlist the scheme, require a well-formed absolute
    // URL, and reject any character that could break out of an img src
    // attribute or a CSS url() context. This value is attacker-controllable
    // config, unlike the same-origin branches below.
    if (preg_match('#^https?://#i', $s) === 1) {
      if (!UrlHelper::isValid($s, TRUE)
        || preg_match('/[\s"\'()<>\\\\]/', $s) === 1) {
        return NULL;
      }
      return $s;
    }

    // Stream wrapper: resolve via file URL generator.
    if (str_starts_with($s, 'public://') || str_starts_with($s, 'private://')) {
      try {
        return $this->fileUrlGenerator->generateAbsoluteString($s);
      }
      catch (\Throwable $e) {
        $this->logger->warning(
          'Could not generate URL for preloader asset: @error',
          ['@error' => $e->getMessage()],
        );
        return NULL;
      }
    }

    // Path relative to Drupal root (e.g. themes/custom/apex_theme/logo.svg).
    // The only same-origin branch that builds the URL by hand, so it is
    // percent-encoded via core; a raw newline could otherwise break out of a
    // CSS `url()`. encodePath() preserves `/`.
    if (str_starts_with($s, 'themes/')) {
      $request = $this->requestStack->getCurrentRequest();
      if ($request === NULL) {
        return NULL;
      }
      $base = $request->getSchemeAndHttpHost() . $request->getBasePath();
      return rtrim($base, '/') . '/' . UrlHelper::encodePath(ltrim($s, '/'));
    }

    // Filename or path in the public filesystem
    // (e.g. logo.svg, folder/logo.svg).
    try {
      return $this->fileUrlGenerator->generateAbsoluteString('public://' . $s);
    }
    catch (\Throwable $e) {
      $this->logger->warning(
        'Could not generate URL for preloader asset: @error',
        ['@error' => $e->getMessage()],
      );
      return NULL;
    }
  }

  /**
   * Returns an integer from a config value, or the default when invalid.
   */
  private function getIntOrDefault(mixed $value, int $default): int {
    if (is_array($value)) {
      return $default;
    }
    return ($value !== NULL && $value !== '') ? (int) $value : $default;
  }

  /**
   * Clamps an integer to an inclusive min/max range.
   */
  private function clamp(int $value, int $min, int $max): int {
    return max($min, min($max, $value));
  }

  /**
   * Normalizes preloader display style to a supported keyword.
   */
  private function sanitizeStyle(mixed $v): string {
    $allowed = ['spinner', 'text', 'logo', 'logo_text'];
    $s = is_string($v) ? $v : '';
    return in_array($s, $allowed, TRUE) ? $s : PreloaderDefaults::STYLE;
  }

  /**
   * Validates and normalizes a hex color or returns the default.
   */
  private function sanitizeHex(mixed $v, string $default): string {
    if ($v === NULL || $v === '' || is_array($v)) {
      return $default;
    }
    $v = preg_replace('/^#/', '', (string) $v);
    // Core owns hex validity; the stored form is exactly six digits, and the
    // length check also rejects the shorthand and a trailing newline.
    if (strlen($v) === 6 && Color::validateHex($v)) {
      return '#' . $v;
    }
    return $default;
  }

}
