<?php

declare(strict_types=1);

namespace Drupal\apex_copyright;

use Drupal\apex\Service\Breakpoint\SiteBreakpointServiceInterface;

/**
 * Canonical default values for the Copyright block.
 *
 * Single source of truth for the collapse-breakpoint default and its clamp
 * bounds. The block's default configuration, the block-form min/max, the
 * block-submit fallback/clamp, and the page-attachments CSS fallback/clamp
 * all resolve to the constants declared here.
 *
 * @package Drupal\apex_copyright
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class CopyrightDefaults {

  /**
   * Default collapse breakpoint, in pixels.
   */
  public const DEFAULT_BREAKPOINT = 768;

  /**
   * Minimum allowed collapse breakpoint, in pixels.
   *
   * Derived from the parent, which owns the site's viewport domain. The
   * bounds are shared; the default inside them is this module's own, since a
   * copyright bar may collapse earlier than the main layout.
   */
  public const MIN_BREAKPOINT = SiteBreakpointServiceInterface::MIN_BREAKPOINT;

  /**
   * Maximum allowed collapse breakpoint, in pixels.
   *
   * Derived from the parent, as MIN_BREAKPOINT.
   */
  public const MAX_BREAKPOINT = SiteBreakpointServiceInterface::MAX_BREAKPOINT;


  /**
   * Allowed layouts, in form order.
   *
   * @var list<string>
   */
  public const LAYOUTS = ['inline', 'stacked', 'two-column'];

  /**
   * Allowed legal-link separators, in form order.
   *
   * @var list<string>
   */
  public const SEPARATORS = ['|', '•', '-', '/', ' ', 'none'];

  /**
   * Allowed text alignments, in form order.
   *
   * @var list<string>
   */
  public const ALIGNMENTS = ['left', 'center', 'right'];

  /**
   * Allowed Schema.org organization types, in form order.
   *
   * @var list<string>
   */
  public const SCHEMA_ORG_TYPES = [
    'Organization',
    'Corporation',
    'LocalBusiness',
    'NGO',
    'EducationalOrganization',
    'GovernmentOrganization',
  ];

  /**
   * Every keyword setting mapped to the vocabulary that owns it.
   *
   * The block form's option keys and the schema's Choice constraints are
   * both pinned to these lists by CopyrightBlockTest, so the three cannot
   * drift apart.
   *
   * @var array<string, list<string>>
   */
  public const VOCABULARIES = [
    'copyright__layout' => self::LAYOUTS,
    'copyright__separator' => self::SEPARATORS,
    'copyright__alignment' => self::ALIGNMENTS,
    'copyright__schema_org_type' => self::SCHEMA_ORG_TYPES,
  ];

}
