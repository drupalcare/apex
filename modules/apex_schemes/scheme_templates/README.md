# v3 scheme templates

This directory holds **50** `schema_version: 3` YAML files. Each file declares **identity + a five-color palette** only. Per-region colors come from `../data/role_tone_mappings.yml` at generation time.

**Documentation.** These three files are in the APEX git repository, not in the release package:
- `docs/architecture/scheme-palette-design-handbook.md`: how to curate palettes and verify changes.
- `docs/architecture/scheme-rules-reference.md`: engine rules and region polarity.
- `docs/architecture/scheme-library-refresh-tracker.md`: progress tracker for palette review.

**Verification**

```bash
# From your Drupal project root. Adjust the path if APEX is not under
# web/modules/contrib/apex.
vendor/bin/phpunit -c web/core/phpunit.xml.dist web/modules/contrib/apex/modules/apex_schemes/tests/src/Unit/Service/SchemeEngine/SchemeFullGridIntegrationTest.php
```
