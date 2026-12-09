# Material Symbols used by the "Add pattern" picker

License: Apache License 2.0, copyright Google LLC (Material Symbols). The full text is in `LICENSE-material-symbols.txt` in this folder, copied unchanged from the same package version (https://cdn.jsdelivr.net/npm/@material-symbols/svg-500@0.47.6/LICENSE). drupal.org allows these icons as non-code assets distributed in aggregate, with provenance, license and source documented here (https://www.drupal.org/docs/develop/git/setting-up-git-for-drupal/drupal-git-usage-policies/policy-on-3rd-party-assets-on).

Package: `@material-symbols/svg-400` (outlined), version `0.47.6`, Google Material Symbols (fonts.google.com/icons).
Copied byte for byte on 2026-10-25 from `themes/apex_demo/images/icons/material/400/`, whose SOURCE.md records the
fetch and the only cleaning (the `width`/`height` attributes removed). Never edit these files by hand.
Used by `css/patterns-insert.css` as a `mask`, so each icon paints in its element's `background-color`.

| weight | name | upstream sha256 | saved sha256 |
|---|---|---|---|
| 400 | check_circle | 2e67802cdc562f318a7359783a235ea0b8e459dcbc12f514f26c45baef9b6bdc | fdfb2d2201f1174adee878b07222696f1fe74bf84c86c62017c10b891ef4b0c1 |
| 400 | search | 16f9192bb2593c0069b8e7df1d0e36be632035949a20fa4db5530de1d4f8fefb | d4c34a96ba60f1f41b14baba1cd55ab66024afb9c826fb987a8fec4c64ab1f8e |
| 400 | arrow_forward | 6e75435f57db9f47e770eaa10d64ae49c11106d86e24893cfd9b0a41f783d114 | 682024cb4f5e241aef501d23cd81a29dfd1f5dfdd93c0cfc3d02717a876f10fe |
| 400 | close | d88c325b4459ccde7e44ae1043595acdc44ad7710c4089531c58a1cbc1a1670f | badf3914e1751466051ed574de9dea34321eba3d6e5d557308814ea170c7e7f1 |
| 400 | info | 5e398f5f1271d1112fa68c7775a8408cbb974d1d83bc0bd120c1cc1cc319fcdb | 7c76d07b94f7383b91bd7578418178b18523c9ad0ae5d34bba6bfed9e44a96d4 |
| 400 | zoom_in | 02707959d9d361bc08400d6472889996e28c4bb5e8da15bd96d4f90711462847 | e7a3f0ecb57ed63dd94d906ee8090a807e8250a9fdc296e309b40cb2c39c9df6 |
| 400 | play_arrow | unknown (copied from a business-site theme copy, width/height attributes removed; re-fetch from the package to confirm) | 41eefa4b481c36494a68f932cf5d1cfc5c3faf9ceaae5933f8f423a5205cc629 |

## Motion controls (`motion/`)

The glyphs of the slideshow, carousel and 3D carousel buttons (`css/pb-sl-base.css`, section "motion controls").
Google Material Icons (fonts.google.com/icons, filled set), taken from the unchanged copy shipped in
`@uswds/uswds` (`dist/img/material-icons/`), because the Material Symbols package was not reachable from this
machine when they were added. Only cleaning: the `width="24" height="24"` attributes removed. One set, so the four
glyphs share one weight. Needs checking: re-fetch from fonts.google.com/icons or the `material-design-icons`
repository to confirm the upstream hashes.

| name | source sha256 (uswds copy) | saved sha256 |
|---|---|---|
| play_arrow | 54077d93aca5c4b0dbc80d177dfe003e689ef3e6dfffdf306ee8027b53282c38 | 22792eed5a6bcfaff41c56b393899392c84233c537dcc3ce02065153029f912d |
| pause | dbd40f5581dcbad635d694bd1885b95aab53d6989827984d7646f5da2d59d367 | 3ed0a88b7da74334ee70ed2e826e7ab5b92cf7d150ef44eca0f08db49b3fe247 |
| arrow_back | ad23ffb6d1c3708a262427c1e2241806d32d41246c248c79197ced6a5f091388 | c4bc107738150d2450b55ec3fceaebb62a6ba01c8fe3dd4f1c41e0fe490a7046 |
| arrow_forward | 29c7d9ecd2afdd62c12d5c301c90d8073402b62d4710e7c5d54b43ddf7f4b626 | adc36dcad627335d235cbb06c694776a7610d694ff44eb113954bac196018f9e |

## Signature styles (2026-10-25)

Used as masks by the signature styles in `css/pb-sl-*.css`. Same package `@material-symbols/svg-400` 0.47.6 (outlined).
Fifteen copied byte for byte from `themes/apex_demo/images/icons/material/400/` (its SOURCE.md has the upstream hashes);
five (bolt, east, north_east, photo_camera, south) taken from the package tarball on registry.npmjs.org, cleaned only by
removing the `width`/`height` attributes.

| weight | name | upstream sha256 | saved sha256 |
|---|---|---|---|
| 400 | campaign | see apex_demo SOURCE.md | 32ef8a01bacfcf05264de35734822929158fc217e72413a76da0f69873f6ef7e |
| 400 | chevron_right | see apex_demo SOURCE.md | d68528b9ec3d6d7834d376bb77a4973dc4955c343c88204735e0e64e818105a4 |
| 400 | description | see apex_demo SOURCE.md | 614198e7dda5589875ddeab46463b47d25232ea0ecfb6f38dd981c67a2caffdd |
| 400 | download | see apex_demo SOURCE.md | e7845e5c697142d66971b52948cf9d1bdf5ace7ec1c204c1dbe4961d66df8c76 |
| 400 | flag | see apex_demo SOURCE.md | 3f7ecf8bbd4799136f4fc682de9e19c49f4bf781735d22a2700b4ea679ddf148 |
| 400 | format_quote | see apex_demo SOURCE.md | d77d78dfe88d2a804d6dbb4a9d6bf3f91ec28b09f95cd67e0631ad87a678dbdf |
| 400 | layers | see apex_demo SOURCE.md | 581441617f0947fdfe67db6bd9ad4bd6506fc294346ce38214a09d8507bf3a5b |
| 400 | link | see apex_demo SOURCE.md | 9b4dc5357b3f42a892f0ef548158aa54854b3a1b2fb58082845bcd2fe4821113 |
| 400 | location_on | see apex_demo SOURCE.md | d6e1e3c5f10c674adb206aa8170d9533246cd53b4bf6a6fcd6494bf92b1a6aaf |
| 400 | menu_book | see apex_demo SOURCE.md | b95d8ac59bd291b910c4257469f3a0fe3e74dbfd9ca08c2fc5d348e04362265f |
| 400 | open_in_new | see apex_demo SOURCE.md | 5fa3cbaa5605e4415ac39c51f04a70d23e06a6a554e9e5a66328a628bfaa70a5 |
| 400 | rocket_launch | see apex_demo SOURCE.md | 6a9adfdc5c0f2f0b027fb3d76f6d8ab36fc0b3eacea2bfab9ca32972c9e95300 |
| 400 | schedule | see apex_demo SOURCE.md | 76868d98c23e2dfafe271380300fbc4fa2aa690c417420a08b4d524f2442d88a |
| 400 | support | see apex_demo SOURCE.md | 7b9757487944920029fe9bd91a8d9ff2ce125fff9e6f4ee7b169b54ba3491b6c |
| 400 | tune | see apex_demo SOURCE.md | 0349491bf442407107c7d58c4c4148fb4728816b19363cafc8a71515e52cdc02 |
| 400 | bolt | 1bbdf93533ff01036b87f3b6089752249e236b62fc45051e195d43687abc3aba | 069d196c6bc6775c2be411a1276877ff1bf848e3063a3868547565049bf680ba |
| 400 | east | 23993b1871774441664a4d924c638bd66d487ab357b2477acf7c24b247b77d82 | 0a1fda7691a5e6b1ed2de22cfcc950652e0fa62cfbb531f81146926ca214f54e |
| 400 | north_east | 82d2fe8f2982c16f14da085eaf8cb6cff3e0bd73bd7676d42a9d46bd9190cf7b | 832d6b4b4efafc11897682f32bf95174a126d9005eda321c6ce8126332a90d12 |
| 400 | photo_camera | 88a1d32ae3dff49b7b145cb39f9a3ba9ab9df14446c9e1a9db6bf25408f8d176 | bf87fda2a69783dd72ff57c55bf3e61dfa197e28049de3405fbe8798176e6a72 |
| 400 | south | 9e6f9b9238618f8a24e759943b18a7c8006d16d13b7c8d202e10fe8ff44d783e | dfb9965456391ab642a2be5b4f928bfb28e80971ad8890a4ec4bb8d4d9fa03cd |

Added the same day from the package tarball (outlined, width/height removed): explore, and in `motion/` the per-style
arrows of the signature carousels and slideshows (outlined, unlike the four filled motion glyphs above).

| weight | name | upstream sha256 | saved sha256 |
|---|---|---|---|
| 400 | explore | e900ec6824b3ad201a7ff0aec0f82cc3b0e10a1c6967d2312b99c54b9b9c6233 | be6277e4070cae752d899d8431d9238af1477e9186cced6a6753471f84114c6e |
| 400 | motion/west | 76e14a1ca89b96b471aa31c1fce7352b0c82a179bfcf0a71342c275f8a868c5e | fb1b16f4406537534defcf9aa68c2e44b56c9eb93796f60cec12d24d3421630f |
| 400 | motion/east | 23993b1871774441664a4d924c638bd66d487ab357b2477acf7c24b247b77d82 | 0a1fda7691a5e6b1ed2de22cfcc950652e0fa62cfbb531f81146926ca214f54e |
| 400 | motion/chevron_left | acfb557c3b13b437597f6c128da7ac39245708ca57d865d29e33cf8161369a47 | 2cf49b5547a224ab30029fb1156de7e20246591bc39e7d06b1edc9b4fe71ff65 |
| 400 | motion/chevron_right | 1fbc733491fd8d381e25f7adfb7ae0c40a4086708f171a73d11422d320217475 | d68528b9ec3d6d7834d376bb77a4973dc4955c343c88204735e0e64e818105a4 |
| 400 | motion/arrow_back_ios_new | 6ad7c7bbd2d1fa7384e4ac79d482e45e71cbdc620c23fa229e3aa8b9ab494cd2 | 14d2de9d0c452dca97cfd6e9485467bffe9e0851191edfeb67df04f07c406c3c |
| 400 | motion/arrow_forward_ios | c1fa5f06af46ce2cf1b76e50b66ec814b818a11c87e04f7204b5804c2f0d63e0 | 108457e5bcaaf0707c6794a0d7607eef6445eac199e96e7eb9e70c7a7d36e59e |
| 400 | motion/format_quote | 163e0712ff7803a024b8f7162f17a5c992bb65ccfbd847b6d9f17d52254ecdde | d77d78dfe88d2a804d6dbb4a9d6bf3f91ec28b09f95cd67e0631ad87a678dbdf |

Added 2026-10-26 (node/336 fix round, carousel.feed up/down chevrons; the mockup names them expand_less/expand_more,
which Material Symbols ships as `keyboard_arrow_up`/`keyboard_arrow_down`). Same package `@material-symbols/svg-400`
0.47.6, `outlined/`, from the tarball on registry.npmjs.org, cleaned only by removing the `width`/`height` attributes.

| weight | name | upstream sha256 | saved sha256 |
|---|---|---|---|
| 400 | motion/keyboard_arrow_up | ff3cc3fccc7b8e593763b3465b8960f5d3c60e0a5790f64b40e523255b60c51e | 872daf560398804cd208482a2f756adf21cd56a6633ffa1f927fa3edddd0bc20 |
| 400 | motion/keyboard_arrow_down | 94ec4098859bfb3090786be58194e0a74ed316dd26ba2b595b396d154da6ba37 | 38dffb20766df1ff6d737eb726dbef5d81d482ba82b418800b12f069a4ea6399 |
| 400 | check | 474d3792934bcd04134bb05e5c4ebec752c894e487adb7983d8859c3d9cf0552 | ff596613f1acd55a3fa1da6a7c6901d836dc140600d33f2f7af7e1396694d566 |
