<?php

declare(strict_types=1);

namespace Drupal\apex_menu_badge;

use Drupal\apex\Service\Security\CssColorSanitizerInterface;
use Drupal\apex_menu\Service\Menu\MenuBadgeProviderInterface;
use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Cache\Cache;
use Drupal\Core\Cache\RefinableCacheableDependencyInterface;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\Url;
use Drupal\menu_link_content\MenuLinkContentInterface;

/**
 * Service for managing menu item badges.
 *
 * Also the parent module's MenuBadgeProviderInterface implementation: every
 * badge `apex_menu` renders is built by ::buildBadge(), so the per-menu
 * opt-in, the expiry and the manual-versus-automatic decision sit on the only
 * path. Nothing else may derive a badge payload from `link.options`.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
  */
final class MenuBadgeManager implements MenuBadgeManagerInterface, MenuBadgeProviderInterface {

  use StringTranslationTrait;

  /**
   * The config object holding the per-menu opt-in and the auto-badge rules.
   */
  private const SETTINGS = 'apex_menu_badge.settings';

  /**
   * Constructs a MenuBadgeManager object.
   *
   * @param \Drupal\Component\Datetime\TimeInterface $time
   *   The time service.
   * @param \Drupal\Core\Config\ConfigFactoryInterface $configFactory
   *   The config factory service.
   * @param \Drupal\apex_menu_badge\AutoBadgeServiceInterface $autoBadgeService
   *   The automatic-badge service, one possible answer to ::buildBadge().
   * @param \Drupal\apex\Service\Security\CssColorSanitizerInterface $cssColorSanitizer
   *   The suite's canonical CSS color guard; the normalizer is the save
   *   boundary and this is the render path (see ::sanitizeColor()).
   */
  public function __construct(
    protected readonly TimeInterface $time,
    protected readonly ConfigFactoryInterface $configFactory,
    private readonly AutoBadgeServiceInterface $autoBadgeService,
    private readonly CssColorSanitizerInterface $cssColorSanitizer,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function getBadgeData(MenuLinkContentInterface $menuLink, RefinableCacheableDependencyInterface $cacheability): ?array {
    $linkItem = $menuLink->get('link')->first();
    $linkOptions = $linkItem ? ($linkItem->getValue()['options'] ?? []) : [];

    // Delegates so this API and the parent's render path answer the same
    // way. The URL is not resolved: this answers "what badge is stored on
    // this link", and its caller (preprocess_menu) never showed automatic
    // badges.
    return $this->buildBadge(
      is_array($linkOptions) ? $linkOptions : [],
      $menuLink->getMenuName(),
      NULL,
      $cacheability,
    );
  }

  /**
   * {@inheritdoc}
   *
   * - `auto_badge_priority` arbitrates: both candidates are built and the
   *   setting picks. An expired manual badge could not apply, so an automatic
   *   badge fills that link under either setting.
   * - The label is the owner's translated text from ::getDefaultBadgeText(),
   *   the single source, matching the core-menu path.
   */
  public function buildBadge(
    array $linkOptions,
    string $menuName,
    ?Url $url,
    RefinableCacheableDependencyInterface $cacheability,
  ): ?array {
    // The per-menu opt-in, applied where it cannot be skipped. Un-ticking a
    // menu hides its badges without deleting the stored payload.
    if (!in_array($menuName, $this->enabledMenus(), TRUE)) {
      return NULL;
    }

    $badgeData = $linkOptions['apex_badge'] ?? [];
    if (!is_array($badgeData)) {
      $badgeData = [];
    }

    // Both candidates are built and both report to the collector: the one
    // that loses the priority contest can still change which one shows.
    $manual = $this->buildManualBadge($badgeData, $cacheability);
    $auto = $this->buildAutoBadge($url, $cacheability);

    // Priority only arbitrates when both exist; an automatic badge fills a
    // link with no live manual one whatever the setting says.
    if ($manual !== NULL && $auto !== NULL) {
      return $this->autoBadgePriority() === 'auto' ? $auto : $manual;
    }

    return $manual ?? $auto;
  }

  /**
   * Builds the stored (manual) badge for a link, if it has a live one.
   *
   * @param array<string, mixed> $badgeData
   *   The `apex_badge` option payload.
   * @param \Drupal\Core\Cache\RefinableCacheableDependencyInterface $cacheability
   *   The collector: an unexpired expiry bounds the max-age, and evaluating
   *   one reads the site timezone.
   *
   * @return array{type: string, text: string, style: string, text_size: int, bg_color: string, text_color: string, css_class: string}|null
   *   The badge prop set, or NULL when none is stored or it has expired.
   */
  private function buildManualBadge(array $badgeData, RefinableCacheableDependencyInterface $cacheability): ?array {
    $badgeType = (string) ($badgeData['type'] ?? '');
    if ($badgeType === '') {
      return NULL;
    }

    // Check expiration.
    $expiry = $this->expiryTimestamp($badgeData);
    if ($expiry !== NULL) {
      // The expiry is read in the site timezone.
      $cacheability->addCacheTags(['config:system.date']);
      $now = $this->time->getRequestTime();
      if ($now > $expiry) {
        return NULL;
      }
      // Correct through $expiry itself; core serves an entry through its
      // expire second, so this is the last second the badge still shows.
      $cacheability->mergeCacheMaxAge($expiry - $now);
    }

    // A payload with no style is "not specified per-item", so the site-wide
    // setting decides.
    $badgeStyle = (string) ($badgeData['style'] ?? $this->defaultStyle());

    return [
      'type' => $badgeType,
      'text' => $this->getBadgeText($badgeData, $badgeType),
      'style' => $badgeStyle,
      // Badge text size (integer, in pixels).
      'text_size' => (int) ($badgeData['text_size'] ?? MenuBadgeDefaults::TEXT_SIZE),
      // Sanitized here, not only at the save boundary: writers of
      // link.options (import, migration, JSON:API, presave) skip the form, and
      // both values go into an inline custom property
      // (`badge.twig:20-24` emits `style="--apex-menu-badge-bg: {value}"`).
      // Attribute escaping stops quote break-out but not declaration
      // injection, since `;` and `:` are not escaped (see
      // MenuIconManager.php:113-117).
      'bg_color' => $this->sanitizeColor((string) ($badgeData['bg_color'] ?? '')),
      'text_color' => $this->sanitizeColor((string) ($badgeData['text_color'] ?? '')),
      'css_class' => $this->generateCssClasses($badgeType, $badgeStyle),
    ];
  }

  /**
   * Builds the automatic badge for a link target, if the feature is on.
   *
   * The auto-badge service returns a shorter array than the SDC prop set
   * (type, text, style, and a `css_class` carrying `--auto`), so the payload
   * is normalized here. The three per-item overrides are not carried across
   * from a stored badge that lost the priority contest; an automatic badge
   * takes the style sheet defaults.
   *
   * @param \Drupal\Core\Url|null $url
   *   The link target, or NULL when it could not be resolved.
   * @param \Drupal\Core\Cache\RefinableCacheableDependencyInterface $cacheability
   *   The collector, filled by the auto-badge service.
   *
   * @return array{type: string, text: string, style: string, text_size: int, bg_color: string, text_color: string, css_class: string}|null
   *   The badge prop set, or NULL when no automatic badge applies.
   */
  private function buildAutoBadge(?Url $url, RefinableCacheableDependencyInterface $cacheability): ?array {
    if ($url === NULL) {
      return NULL;
    }
    if (!$this->configFactory->get(self::SETTINGS)->get('enable_auto_badges')) {
      return NULL;
    }

    $auto = $this->autoBadgeService->getAutoBadgeForUrl($url, $cacheability);
    if ($auto === NULL) {
      return NULL;
    }

    return [
      'type' => $auto['type'],
      'text' => $auto['text'],
      'style' => $auto['style'],
      'text_size' => MenuBadgeDefaults::TEXT_SIZE,
      'bg_color' => '',
      'text_color' => '',
      'css_class' => $auto['css_class'],
    ];
  }

  /**
   * The site-wide badge style, for badges that specify none of their own.
   *
   * @return string
   *   One of MenuBadgeDefaults::STYLES.
   */
  private function defaultStyle(): string {
    return MenuBadgeDefaults::resolveStyle(
      $this->configFactory->get(self::SETTINGS)->get('default_style'),
    );
  }

  /**
   * Which badge wins when a link has both a manual and an automatic one.
   *
   * @return string
   *   Either 'manual' or 'auto'.
   */
  private function autoBadgePriority(): string {
    $priority = $this->configFactory
      ->get(self::SETTINGS)
      ->get('auto_badge_priority');

    return is_string($priority) && $priority !== ''
      ? $priority
      : MenuBadgeDefaults::AUTO_BADGE_PRIORITY;
  }

  /**
   * Returns the machine names of menus opted in to badges.
   *
   * Reads through `array_values()`: the stored sequence's keys are
   * meaningless.
   *
   * @return list<string>
   *   Menu machine names from apex_menu_badge.settings:enabled_menus.
   */
  private function enabledMenus(): array {
    $enabled = $this->configFactory
      ->get(self::SETTINGS)
      ->get('enabled_menus');

    return is_array($enabled) ? array_values($enabled) : [];
  }

  /**
   * {@inheritdoc}
   */
  public function getCacheTags(): array {
    return ['config:' . self::SETTINGS];
  }

  /**
   * {@inheritdoc}
   */
  public function getCacheContexts(): array {
    return [];
  }

  /**
   * {@inheritdoc}
   */
  public function getCacheMaxAge(): int {
    return Cache::PERMANENT;
  }

  /**
   * Gets the display text for a badge.
   *
   * @param array<string, mixed> $badgeData
   *   The badge data from link options.
   * @param string $badgeType
   *   The badge type.
   *
   * @return string
   *   The badge display text.
   */
  protected function getBadgeText(array $badgeData, string $badgeType): string {
    // For custom type, use the custom text.
    if ($badgeType === 'custom') {
      $customText = $badgeData['custom_text'] ?? '';
      if (!empty($customText)) {
        return $customText;
      }
    }

    return $this->getDefaultBadgeText($badgeType);
  }

  /**
   * {@inheritdoc}
   */
  public function isBadgeExpired(MenuLinkContentInterface $menuLink): bool {
    return $this->isExpiredPayload($this->extractBadgeData($menuLink));
  }

  /**
   * Extracts the stored `apex_badge` payload from a menu link.
   *
   * Reads through the canonical link-field API (as the form builder does),
   * resolving the same way whether or not the item list is empty.
   *
   * @param \Drupal\menu_link_content\MenuLinkContentInterface $menuLink
   *   The menu link content entity.
   *
   * @return array<string, mixed>
   *   The `apex_badge` option payload, or an empty array when none is stored.
   */
  protected function extractBadgeData(MenuLinkContentInterface $menuLink): array {
    $linkItem = $menuLink->get('link')->first();
    $linkOptions = $linkItem ? ($linkItem->getValue()['options'] ?? []) : [];

    return $linkOptions['apex_badge'] ?? [];
  }

  /**
   * Checks whether a stored badge payload's expiry has passed.
   *
   * @param array<string, mixed> $badgeData
   *   The `apex_badge` option payload.
   *
   * @return bool
   *   TRUE if expired, FALSE otherwise.
   */
  protected function isExpiredPayload(array $badgeData): bool {
    $expiry = $this->expiryTimestamp($badgeData);
    return $expiry !== NULL && $this->time->getRequestTime() > $expiry;
  }

  /**
   * The timestamp through which a stored badge payload is still live.
   *
   * The one place the expiry is parsed: ::isExpiredPayload() and the manual
   * badge's max-age both read it. A payload with no expiry, or an
   * unparseable one, has none.
   *
   * The expiry is a date plus optional time; with no time the badge lives
   * until 23:59:59 of that day, as the form's default says.
   *
   * Evaluated in the site's timezone, not PHP's ambient one, which Drupal sets
   * per viewing user and would make `strtotime()` expire the badge at
   * different moments for different readers.
   *
   * @param array<string, mixed> $badgeData
   *   The `apex_badge` option payload.
   *
   * @return int|null
   *   The last second the badge shows (it is expired when the request time is
   *   greater), or NULL when there is no usable expiry.
   */
  protected function expiryTimestamp(array $badgeData): ?int {
    // `expires` is the pre-split key; older links still carry it, so both
    // readers accept it.
    $expiresDate = (string) (
      $badgeData['expires_date'] ?? $badgeData['expires'] ?? ''
    );
    if ($expiresDate === '') {
      return NULL;
    }

    $expiresTime = (string) ($badgeData['expires_time'] ?? '');
    if ($expiresTime === '' || !str_contains($expiresTime, ':')) {
      // Default to the end of the day when no usable time is provided.
      $expiresTime = '23:59:59';
    }
    elseif (substr_count($expiresTime, ':') === 1) {
      $expiresTime .= ':59';
    }

    $siteTimezone = $this->configFactory
      ->get('system.date')
      ->get('timezone.default') ?: date_default_timezone_get();

    try {
      $expiration = new \DateTime(
        $expiresDate . ' ' . $expiresTime,
        new \DateTimeZone((string) $siteTimezone),
      );
    }
    catch (\Exception) {
      // An unparseable date is not an expiry; the badge keeps rendering.
      return NULL;
    }

    return $expiration->getTimestamp();
  }

  /**
   * {@inheritdoc}
   */
  public function getDefaultBadgeText(string $type): string {
    $defaults = [
      'new' => $this->t('New'),
      'updated' => $this->t('Updated'),
      'sale' => $this->t('Sale'),
      'hot' => $this->t('Hot'),
      'popular' => $this->t('Popular'),
      'beta' => $this->t('Beta'),
      'coming_soon' => $this->t('Soon'),
      'limited' => $this->t('Limited'),
      'featured' => $this->t('Featured'),
      'custom' => $this->t('Custom'),
    ];

    return (string) ($defaults[$type] ?? ucfirst($type));
  }

  /**
   * {@inheritdoc}
   */
  public function getAvailableBadgeTypes(): array {
    return [
      'new' => $this->t('New'),
      'updated' => $this->t('Updated'),
      'sale' => $this->t('Sale'),
      'hot' => $this->t('Hot'),
      'popular' => $this->t('Popular'),
      'beta' => $this->t('Beta'),
      'coming_soon' => $this->t('Coming Soon'),
      'limited' => $this->t('Limited'),
      'featured' => $this->t('Featured'),
      'custom' => $this->t('Custom'),
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function getAvailableBadgeStyles(): array {
    return [
      'default' => $this->t('Default'),
      'pill' => $this->t('Pill'),
      'square' => $this->t('Square'),
      'outline' => $this->t('Outline'),
      'dot' => $this->t('Dot Only'),
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function getAvailableTextSizes(): array {
    return [
      'xs' => $this->t('Extra Small'),
      'sm' => $this->t('Small'),
      'md' => $this->t('Medium (Default)'),
      'lg' => $this->t('Large'),
      'xl' => $this->t('Extra Large'),
    ];
  }

  /**
   * Generates CSS class names for the badge.
   *
   * @param string $type
   *   The badge type.
   * @param string $style
   *   The badge style.
   *
   * @return string
   *   Space-separated CSS class names.
   */
  protected function generateCssClasses(string $type, string $style): string {
    $classes = [
      'apex-menu__badge',
      'apex-menu__badge--' . $type,
      'apex-menu__badge--style-' . $style,
    ];

    return implode(' ', $classes);
  }

  /**
   * Sanitizes a stored color for the render path.
   *
   * The same rule as the save boundary, via the suite's CssColorSanitizer, so
   * a migrated bare `123abc` renders like one typed into the form.
   *
   * @param string $color
   *   The stored value, which may have come from any writer.
   *
   * @return string
   *   A safe color, or '' when empty or unsanitizable; empty makes the Twig
   *   `{% if %}` omit the custom property so the style sheet default applies.
   */
  private function sanitizeColor(string $color): string {
    if ($color === '') {
      return '';
    }

    if (!str_starts_with($color, '#')) {
      $color = '#' . $color;
    }

    return $this->cssColorSanitizer->sanitize($color) ?? '';
  }

}
