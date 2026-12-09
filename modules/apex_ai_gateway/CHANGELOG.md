# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

_Pre-release alpha. The entries below cover the work since the alpha tag._

### Changed — 2026-09-29, renamed from `apex_ai` to `apex_ai_gateway`

`apex_ai` is the machine name of an unrelated project on drupal.org
(drupal/apex_ai), and Drupal machine names are global, so a site could not
enable both. Everything the module owns moved with it: the namespace
`Drupal\apex_ai_gateway`, the service ids (`apex_ai_gateway.gateway` and
siblings), the config object `apex_ai_gateway.settings`, the route and menu
link `apex_ai_gateway.settings` (same path), the logger channel, and the
dependency `apex:apex_ai_gateway`. The permission `administer apex ai` and the
admin path are unchanged. No update path (pre-release): a site enables
`apex_ai_gateway` and re-saves its provider settings.

### Changed — 2026-08-11, the Stage 1 walk

- **The default model is now the cheapest band each vendor serves**:
  `claude-haiku-4-5` and `gpt-5.6-luna`, replacing
  `claude-sonnet-4-5-20250929` and `gpt-4o-mini`. This is a
  bring-your-own-key module, so a default is a spending decision made on the
  site owner's behalf before they have chosen anything.
  A pre-release update hook moved a stored value **only** when it was still
  exactly the old shipped default; a model you picked was left alone. That
  hook, and the other five in the suite, were **removed before 1.0**. They
  could only ever run for a site upgrading from a development version, and
  none exists outside this repository.
- **The offline model list moved to `AiDefaults`** and `ModelCatalog` derives
  from it. The two used to disagree completely, which made a keyless install
  flag its own default as "no longer offered".
- **The model list follows the key.** Cache entries carry
  `config:apex_ai.settings`, so saving a key refreshes the list immediately
  instead of up to 24 hours later, and an offline fallback is held for
  minutes rather than a day.
- **The API-key settings page can no longer be taken down by a vendor
  response.** A response body that cannot be read used to escape as an
  uncaught exception from the model-list callback.
- **Every user-facing string is translatable**, including the "no API key
  configured" text that `apex_schemes` returns in a 503 body. The OpenAI
  provider is labeled *OpenAI* rather than *ChatGPT*.

### Removed — 2026-08-11

- **The 500-character prompt truncation, with no replacement.** It silently
  shortened a user's prompt. The key is the site owner's and so is the bill,
  so billing them for a call whose input was altered without telling them is
  worse than the large call they chose.
- **The `MAX_REQUESTS_PER_PROCESS = 20` static counter**, replaced by a core
  flood cap of **60 provider calls per hour per user account** enforced in
  `ClaudeProvider` / `OpenAiProvider`. Two reasons for both halves: the old
  counter reset every request, so it was never per-user and never limited
  what one person could spend; and it lived in the gateway, which is not what
  every consumer reaches: `apex_builder_ai` injects the provider services
  directly, so the documented "applied to every consumer" was untrue until
  the cap moved down.
- **`ApexAiFeatureProvider`'s `apex_ai/admin` library declaration**: the
  library went with the CSS and JS when the scheme UI moved to
  `apex_schemes`; the declaration stayed and pointed at nothing.

### Removed

- `ColorSchemeEntityTypeInfo`: the `hook_entity_type_alter()` that
  re-attached the scheme add/edit handlers. `apex_schemes` declares them
  unconditionally now, which removes the `config_translation` route-rebuild
  hazard the split existed to avoid rather than routing around it.
- `CustomColorSchemeAccessCheck`, dead twice over: `applies()` matched a
  path no route has had since the rename to `color_scheme`, and the five
  permissions it asked for are declared by no module.
- `apex_ai.module`: two helpers with no callers and one submit handler
  whose only reference moved with its subscriber.
- Six pass-through methods on the AI service interface, none with a caller,
  and the `raw_response` result key, documented as "for debugging" and read
  by nobody (parse failures are logged instead).
- `AiProviderInterface::getProviderName()` and both implementations. The
  gateway keys providers by their service-tag id and renders their labels
  from configuration, so nothing ever asked a provider its own name.
- `ImageColorExtractor`: a 451-line GD palette extractor no code path had
  ever called.
- `Drupal.apexAi.updateColors()`, and three `.apex-ai-*__wrapper` CSS rules
  no template ever emitted.

### Changed

- **This module is now a domain-free gateway.** It provides no user-facing
  feature of its own beyond its settings page, and its only dependency is
  the APEX parent. It previously owned the color-scheme prompt, the
  color-scheme parser, the orchestrator and the add/edit form, and
  therefore depended on `apex_schemes`, so a color scheme could not be
  created at all without it, on a page whose help text says no API keys are
  required.
  - New contract: `apex_ai.gateway` /
    `\Drupal\apex_ai\Service\Gateway\AiGatewayInterface::generate()`,
    returning an `AiGatewayResult`. Consumers inject it with `@?` and hide
    their AI features when it does not resolve.
  - Moved to `apex_schemes`: `PromptBuilder` (now `SchemePromptBuilder`),
    `ResponseParser` (now `SchemeResponseParser`), `AiColorService`,
    `AiColorController` (now `SchemeAiController`), `ColorHarmonyGenerator`,
    `CustomSchemeCssGenerator`, `CustomColorSchemeProvider`,
    `RegionColorFormBuilder`, `ColorSchemeEditForm`, the color-scheme CRUD
    and library hooks, the theme-settings submit handler, the admin CSS/JS,
    and the `/ajax/random`, `/ajax/generate` and `/ajax/from-image` routes.
  - Cost control moved into the gateway, so the 500-character prompt ceiling
    and the 20-calls-per-process cap now apply to every consumer.
- **Permissions.** The settings page is gated by this module's own
  `administer apex ai` rather than by `administer color schemes`, a key
  `apex_schemes` declares. `create color schemes`, `edit color schemes` and
  `use ai color generation` moved to `apex_schemes`, which owns the routes
  and the access handler that read them. Uninstalling this module used to
  delete the keys gating another module's entity.
- Provider errors are never returned to the caller. On a 401 OpenAI's body
  contains a partially masked echo of the submitted key, and the local
  missing-file arm carried a `realpath()`; both now log and answer with a
  fixed string.
- Model lists for both providers are now read live from each vendor's
  `/v1/models` rather than hand-written, so a retired id cannot be offered
  and a new release needs no code change. Two of the three Claude options
  had been retired since 2026-06-15 and were returning 404.
- Claude responses are read by walking the content blocks for the first
  `text` block instead of indexing `content[0]`. From Claude Opus 5 onward
  thinking is on by default, so block 0 is a thinking block and the old
  index returned the empty string: a silent failure with no exception and
  no log line.
- OpenAI requests send `max_completion_tokens` for the GPT-5 family and
  `max_tokens` for GPT-4; the families reject each other's key.
- The page-mode vocabulary is derived from `apex_schemes`' `SchemeMode` in
  `ResponseParser`, `ColorSchemeEditForm` and `PromptBuilder`, including
  the prompt text itself, which had the modes written out as prose. A stale
  copy there could never fail loudly: the model would simply never propose a
  mode the engine had gained.

## [1.0.0-alpha1] — 2026-04-27

Initial public alpha. Tagged for v1.0 production-readiness gate (Phase 0 of the APEX v1.0 launch plan).

### Added

- Module shipped as part of the APEX v1.0 alpha. Feature set, services, and integration points captured in the module's `README.md`.

### Notes

- Phase 0 work toward production-readiness (tests, full PHPDoc, security audit, performance audit, docs polish) tracked in the project's v1-readiness workstream.
