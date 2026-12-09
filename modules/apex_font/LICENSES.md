# Third-party font licenses bundled by `apex_font`

**Every binary under `assets/font-files/` is third-party.** It is redistributed
under its own license, **not** under APEX's GPL-2.0-or-later, and each family's
license text sits in that family's own directory. This file is the index; the
license files are the licenses.

**Why these files are bundled at all.** Self-hosting is a feature, not an
accident: `font__global_local_on` and `font__heading_local_on` let a site serve
its fonts from its own server instead of Google's CDN, which is how a European
site avoids handing visitor IPs to a third party. De-bundling would delete that
feature, so the fix for the license gap was to ship the licenses.

**Why the license text has to travel.** All 135 licenses here — SIL OFL 1.1,
UFL 1.0, MIT, CC BY 4.0 and Apache 2.0 — are understood to be GPL-compatible,
which is why the whole
text of each is reproduced beside its files rather than summarized: a reviewer
verifies the license, not our reading of it. Being compatible is in any case
not the same as being compliant: **OFL 1.1 § 2 and the MIT license both
require the copyright notice and the license text to be distributed with the
files.** Until 2026-08-24 this module shipped neither.

**Why one file per family and not one shared copy.** Each OFL.txt opens with
its own copyright line and, usually, its own Reserved Font Name — `pt-serif`
reserves "PT Sans", "PT Serif" and "ParaType"; `source-sans-3` is Adobe's. A
single shared copy would satisfy a filename check and satisfy the license for
nobody.

**Pinned, not remembered.** `tests/src/Unit/BundledFontLicenceDriftTest.php`
fails when a bundled family ships no license, when a license file does not
contain its license, when this table and the directories disagree in either
direction, or when a license file **is not the one upstream publishes for that
family** — pinned by SHA-256 in
[`assets/font-files/LICENCE-CHECKSUMS.txt`](assets/font-files/LICENCE-CHECKSUMS.txt).

> **That last one is the assertion this file's own argument depends on, and it
> was missing for a day.** The test was *named* `testEachOflCarriesItsOwnCopyrightNotice`
> and asserted only that the first line begins with the word "Copyright" —
> so copying `lora/OFL.txt` over `roboto/OFL.txt` left everything green while
> shipping Roboto under Lora's notice and Lora's Reserved Font Name. Found by
> `apex-module-auditor`, 2026-08-24. **A name is not an assertion.**

**How each license was determined — measured 2026-08-24, not assumed.** The
`google/fonts` repository files families into `ofl/`, `apache/`, `ufl/` and
`cc-by-sa/` directories, so the bucket a family sits in IS its license. All
77 Google families were resolved that way via the GitHub trees API and each
family's own license file fetched from its own directory. **"Google Fonts are
OFL" was 76 of 77 — `ubuntu` is UFL 1.0**, which is exactly why the
generalization was not used.

| Family | License | License file | Upstream | Files | Font bytes |
|---|---|---|---|---:|---:|
| `abel` | OFL-1.1 | [`OFL.txt`](assets/font-files/abel/OFL.txt) | [source](https://github.com/google/fonts/tree/main/ofl/abel) | 1 | 9,588 |
| `abril-fatface` | OFL-1.1 | [`OFL.txt`](assets/font-files/abril-fatface/OFL.txt) | [source](https://github.com/google/fonts/tree/main/ofl/abrilfatface) | 1 | 17,972 |
| `aladin` | OFL-1.1 | [`OFL.txt`](assets/font-files/aladin/OFL.txt) | [source](https://github.com/google/fonts/tree/main/ofl/aladin) | 1 | 14,928 |
| `alegreya-sans` | OFL-1.1 | [`OFL.txt`](assets/font-files/alegreya-sans/OFL.txt) | [source](https://github.com/google/fonts/tree/main/ofl/alegreyasans) | 4 | 127,616 |
| `alegreya-sans-sc` | OFL-1.1 | [`OFL.txt`](assets/font-files/alegreya-sans-sc/OFL.txt) | [source](https://github.com/google/fonts/tree/main/ofl/alegreyasanssc) | 5 | 174,512 |
| `amita` | OFL-1.1 | [`OFL.txt`](assets/font-files/amita/OFL.txt) | [source](https://github.com/google/fonts/tree/main/ofl/amita) | 1 | 25,548 |
| `anton` | OFL-1.1 | [`OFL.txt`](assets/font-files/anton/OFL.txt) | [source](https://github.com/google/fonts/tree/main/ofl/anton) | 1 | 35,220 |
| `archivo-black` | OFL-1.1 | [`OFL.txt`](assets/font-files/archivo-black/OFL.txt) | [source](https://github.com/google/fonts/tree/main/ofl/archivoblack) | 1 | 27,424 |
| `archivo-narrow` | OFL-1.1 | [`OFL.txt`](assets/font-files/archivo-narrow/OFL.txt) | [source](https://github.com/google/fonts/tree/main/ofl/archivonarrow) | 3 | 53,732 |
| `arimo` | OFL-1.1 | [`OFL.txt`](assets/font-files/arimo/OFL.txt) | [source](https://github.com/google/fonts/tree/main/ofl/arimo) | 3 | 137,688 |
| `arvo` | OFL-1.1 | [`OFL.txt`](assets/font-files/arvo/OFL.txt) | [source](https://github.com/google/fonts/tree/main/ofl/arvo) | 3 | 51,532 |
| `barlow` | OFL-1.1 | [`OFL.txt`](assets/font-files/barlow/OFL.txt) | [source](https://github.com/google/fonts/tree/main/ofl/barlow) | 5 | 140,824 |
| `barlow-semi-condensed` | OFL-1.1 | [`OFL.txt`](assets/font-files/barlow-semi-condensed/OFL.txt) | [source](https://github.com/google/fonts/tree/main/ofl/barlowsemicondensed) | 5 | 149,004 |
| `be-vietnam-pro` | OFL-1.1 | [`OFL.txt`](assets/font-files/be-vietnam-pro/OFL.txt) | [source](https://github.com/google/fonts/tree/main/ofl/bevietnampro) | 9 | 259,164 |
| `bebas-neue` | OFL-1.1 | [`OFL.txt`](assets/font-files/bebas-neue/OFL.txt) | [source](https://github.com/google/fonts/tree/main/ofl/bebasneue) | 1 | 17,228 |
| `big-shoulders-stencil-display` | OFL-1.1 | [`OFL.txt`](assets/font-files/big-shoulders-stencil-display/OFL.txt) | [source](https://github.com/google/fonts/tree/main/ofl/bigshouldersstencildisplay) | 1 | 22,392 |
| `big-shoulders-stencil-text` | OFL-1.1 | [`OFL.txt`](assets/font-files/big-shoulders-stencil-text/OFL.txt) | [source](https://github.com/google/fonts/tree/main/ofl/bigshouldersstenciltext) | 1 | 18,972 |
| `bitter` | OFL-1.1 | [`OFL.txt`](assets/font-files/bitter/OFL.txt) | [source](https://github.com/google/fonts/tree/main/ofl/bitter) | 5 | 129,364 |
| `black-ops-one` | OFL-1.1 | [`OFL.txt`](assets/font-files/black-ops-one/OFL.txt) | [source](https://github.com/google/fonts/tree/main/ofl/blackopsone) | 1 | 45,144 |
| `bree-serif` | OFL-1.1 | [`OFL.txt`](assets/font-files/bree-serif/OFL.txt) | [source](https://github.com/google/fonts/tree/main/ofl/breeserif) | 1 | 13,740 |
| `cairo` | OFL-1.1 | [`OFL.txt`](assets/font-files/cairo/OFL.txt) | [source](https://github.com/google/fonts/tree/main/ofl/cairo) | 4 | 82,052 |
| `cinzel` | OFL-1.1 | [`OFL.txt`](assets/font-files/cinzel/OFL.txt) | [source](https://github.com/google/fonts/tree/main/ofl/cinzel) | 1 | 17,860 |
| `comfortaa` | OFL-1.1 | [`OFL.txt`](assets/font-files/comfortaa/OFL.txt) | [source](https://github.com/google/fonts/tree/main/ofl/comfortaa) | 2 | 33,484 |
| `courgette` | OFL-1.1 | [`OFL.txt`](assets/font-files/courgette/OFL.txt) | [source](https://github.com/google/fonts/tree/main/ofl/courgette) | 1 | 33,412 |
| `dancing-script` | OFL-1.1 | [`OFL.txt`](assets/font-files/dancing-script/OFL.txt) | [source](https://github.com/google/fonts/tree/main/ofl/dancingscript) | 1 | 24,932 |
| `dm-serif-display` | OFL-1.1 | [`OFL.txt`](assets/font-files/dm-serif-display/OFL.txt) | [source](https://github.com/google/fonts/tree/main/ofl/dmserifdisplay) | 1 | 28,420 |
| `domine` | OFL-1.1 | [`OFL.txt`](assets/font-files/domine/OFL.txt) | [source](https://github.com/google/fonts/tree/main/ofl/domine) | 2 | 47,816 |
| `doppio-one` | OFL-1.1 | [`OFL.txt`](assets/font-files/doppio-one/OFL.txt) | [source](https://github.com/google/fonts/tree/main/ofl/doppioone) | 1 | 21,876 |
| `dosis` | OFL-1.1 | [`OFL.txt`](assets/font-files/dosis/OFL.txt) | [source](https://github.com/google/fonts/tree/main/ofl/dosis) | 2 | 40,868 |
| `exo-2` | OFL-1.1 | [`OFL.txt`](assets/font-files/exo-2/OFL.txt) | [source](https://github.com/google/fonts/tree/main/ofl/exo2) | 5 | 114,552 |
| `fira-sans` | OFL-1.1 | [`OFL.txt`](assets/font-files/fira-sans/OFL.txt) | [source](https://github.com/google/fonts/tree/main/ofl/firasans) | 10 | 592,520 |
| `fjalla-one` | OFL-1.1 | [`OFL.txt`](assets/font-files/fjalla-one/OFL.txt) | [source](https://github.com/google/fonts/tree/main/ofl/fjallaone) | 1 | 68,860 |
| `fontawesome-7` | CC-BY-4.0 (icons) + OFL-1.1 (fonts) + MIT (code) | [`LICENSE.txt`](assets/font-files/fontawesome-7/LICENSE.txt) | [source](https://github.com/FortAwesome/Font-Awesome/tree/7.x) | 4 | 237,496 |
| `material-symbols` | Apache-2.0 | [`LICENSE-APACHE.txt`](assets/font-files/material-symbols/LICENSE-APACHE.txt) | [source](https://fonts.google.com/icons) | 3 | 1,000,400 |
| `francois-one` | OFL-1.1 | [`OFL.txt`](assets/font-files/francois-one/OFL.txt) | [source](https://github.com/google/fonts/tree/main/ofl/francoisone) | 1 | 27,132 |
| `fredericka-the-great` | OFL-1.1 | [`OFL.txt`](assets/font-files/fredericka-the-great/OFL.txt) | [source](https://github.com/google/fonts/tree/main/ofl/frederickathegreat) | 1 | 203,560 |
| `fredoka` | OFL-1.1 | [`OFL.txt`](assets/font-files/fredoka/OFL.txt) | [source](https://github.com/google/fonts/tree/main/ofl/fredoka) | 1 | 16,072 |
| `glegoo` | OFL-1.1 | [`OFL.txt`](assets/font-files/glegoo/OFL.txt) | [source](https://github.com/google/fonts/tree/main/ofl/glegoo) | 2 | 52,908 |
| `hammersmith-one` | OFL-1.1 | [`OFL.txt`](assets/font-files/hammersmith-one/OFL.txt) | [source](https://github.com/google/fonts/tree/main/ofl/hammersmithone) | 1 | 28,252 |
| `hind-siliguri` | OFL-1.1 | [`OFL.txt`](assets/font-files/hind-siliguri/OFL.txt) | [source](https://github.com/google/fonts/tree/main/ofl/hindsiliguri) | 2 | 36,936 |
| `ibm-plex-sans` | OFL-1.1 | [`OFL.txt`](assets/font-files/ibm-plex-sans/OFL.txt) | [source](https://github.com/google/fonts/tree/main/ofl/ibmplexsans) | 3 | 86,684 |
| `inconsolata` | OFL-1.1 | [`OFL.txt`](assets/font-files/inconsolata/OFL.txt) | [source](https://github.com/google/fonts/tree/main/ofl/inconsolata) | 2 | 46,272 |
| `indie-flower` | OFL-1.1 | [`OFL.txt`](assets/font-files/indie-flower/OFL.txt) | [source](https://github.com/google/fonts/tree/main/ofl/indieflower) | 1 | 19,508 |
| `josefin-sans` | OFL-1.1 | [`OFL.txt`](assets/font-files/josefin-sans/OFL.txt) | [source](https://github.com/google/fonts/tree/main/ofl/josefinsans) | 3 | 55,724 |
| `kalam` | OFL-1.1 | [`OFL.txt`](assets/font-files/kalam/OFL.txt) | [source](https://github.com/google/fonts/tree/main/ofl/kalam) | 1 | 28,968 |
| `kanit` | OFL-1.1 | [`OFL.txt`](assets/font-files/kanit/OFL.txt) | [source](https://github.com/google/fonts/tree/main/ofl/kanit) | 5 | 159,208 |
| `kavivanar` | OFL-1.1 | [`OFL.txt`](assets/font-files/kavivanar/OFL.txt) | [source](https://github.com/google/fonts/tree/main/ofl/kavivanar) | 1 | 13,824 |
| `lato` | OFL-1.1 | [`OFL.txt`](assets/font-files/lato/OFL.txt) | [source](https://github.com/google/fonts/tree/main/ofl/lato) | 4 | 100,696 |
| `libre-baskerville` | OFL-1.1 | [`OFL.txt`](assets/font-files/libre-baskerville/OFL.txt) | [source](https://github.com/google/fonts/tree/main/ofl/librebaskerville) | 3 | 126,248 |
| `lobster-two` | OFL-1.1 | [`OFL.txt`](assets/font-files/lobster-two/OFL.txt) | [source](https://github.com/google/fonts/tree/main/ofl/lobstertwo) | 1 | 47,592 |
| `lora` | OFL-1.1 | [`OFL.txt`](assets/font-files/lora/OFL.txt) | [source](https://github.com/google/fonts/tree/main/ofl/lora) | 3 | 76,120 |
| `merienda` | OFL-1.1 | [`OFL.txt`](assets/font-files/merienda/OFL.txt) | [source](https://github.com/google/fonts/tree/main/ofl/merienda) | 2 | 49,368 |
| `merriweather` | OFL-1.1 | [`OFL.txt`](assets/font-files/merriweather/OFL.txt) | [source](https://github.com/google/fonts/tree/main/ofl/merriweather) | 3 | 87,768 |
| `montserrat` | OFL-1.1 | [`OFL.txt`](assets/font-files/montserrat/OFL.txt) | [source](https://github.com/google/fonts/tree/main/ofl/montserrat) | 5 | 97,528 |
| `mukta` | OFL-1.1 | [`OFL.txt`](assets/font-files/mukta/OFL.txt) | [source](https://github.com/google/fonts/tree/main/ofl/mukta) | 2 | 60,948 |
| `nunito` | OFL-1.1 | [`OFL.txt`](assets/font-files/nunito/OFL.txt) | [source](https://github.com/google/fonts/tree/main/ofl/nunito) | 5 | 110,892 |
| `open-sans` | OFL-1.1 | [`OFL.txt`](assets/font-files/open-sans/OFL.txt) | [source](https://github.com/google/fonts/tree/main/ofl/opensans) | 4 | 101,584 |
| `oranienbaum` | OFL-1.1 | [`OFL.txt`](assets/font-files/oranienbaum/OFL.txt) | [source](https://github.com/google/fonts/tree/main/ofl/oranienbaum) | 1 | 27,120 |
| `oswald` | OFL-1.1 | [`OFL.txt`](assets/font-files/oswald/OFL.txt) | [source](https://github.com/google/fonts/tree/main/ofl/oswald) | 2 | 28,896 |
| `oxygen` | OFL-1.1 | [`OFL.txt`](assets/font-files/oxygen/OFL.txt) | [source](https://github.com/google/fonts/tree/main/ofl/oxygen) | 2 | 39,908 |
| `patrick-hand` | OFL-1.1 | [`OFL.txt`](assets/font-files/patrick-hand/OFL.txt) | [source](https://github.com/google/fonts/tree/main/ofl/patrickhand) | 1 | 36,828 |
| `playfair-display` | OFL-1.1 | [`OFL.txt`](assets/font-files/playfair-display/OFL.txt) | [source](https://github.com/google/fonts/tree/main/ofl/playfairdisplay) | 5 | 131,488 |
| `poppins` | OFL-1.1 | [`OFL.txt`](assets/font-files/poppins/OFL.txt) | [source](https://github.com/google/fonts/tree/main/ofl/poppins) | 5 | 54,604 |
| `prompt` | OFL-1.1 | [`OFL.txt`](assets/font-files/prompt/OFL.txt) | [source](https://github.com/google/fonts/tree/main/ofl/prompt) | 5 | 148,528 |
| `prosto-one` | OFL-1.1 | [`OFL.txt`](assets/font-files/prosto-one/OFL.txt) | [source](https://github.com/google/fonts/tree/main/ofl/prostoone) | 1 | 20,632 |
| `pt-serif` | OFL-1.1 | [`OFL.txt`](assets/font-files/pt-serif/OFL.txt) | [source](https://github.com/google/fonts/tree/main/ofl/ptserif) | 3 | 127,192 |
| `quicksand` | OFL-1.1 | [`OFL.txt`](assets/font-files/quicksand/OFL.txt) | [source](https://github.com/google/fonts/tree/main/ofl/quicksand) | 2 | 39,448 |
| `raleway` | OFL-1.1 | [`OFL.txt`](assets/font-files/raleway/OFL.txt) | [source](https://github.com/google/fonts/tree/main/ofl/raleway) | 5 | 156,124 |
| `righteous` | OFL-1.1 | [`OFL.txt`](assets/font-files/righteous/OFL.txt) | [source](https://github.com/google/fonts/tree/main/ofl/righteous) | 1 | 15,632 |
| `roboto` | OFL-1.1 | [`OFL.txt`](assets/font-files/roboto/OFL.txt) | [source](https://github.com/google/fonts/tree/main/ofl/roboto) | 3 | 69,636 |
| `roboto-condensed` | OFL-1.1 | [`OFL.txt`](assets/font-files/roboto-condensed/OFL.txt) | [source](https://github.com/google/fonts/tree/main/ofl/robotocondensed) | 3 | 69,320 |
| `roboto-mono` | OFL-1.1 | [`OFL.txt`](assets/font-files/roboto-mono/OFL.txt) | [source](https://github.com/google/fonts/tree/main/ofl/robotomono) | 3 | 49,960 |
| `source-sans-3` | OFL-1.1 | [`OFL.txt`](assets/font-files/source-sans-3/OFL.txt) | [source](https://github.com/google/fonts/tree/main/ofl/sourcesans3) | 5 | 169,180 |
| `spline-sans` | OFL-1.1 | [`OFL.txt`](assets/font-files/spline-sans/OFL.txt) | [source](https://github.com/google/fonts/tree/main/ofl/splinesans) | 2 | 44,072 |
| `staatliches` | OFL-1.1 | [`OFL.txt`](assets/font-files/staatliches/OFL.txt) | [source](https://github.com/google/fonts/tree/main/ofl/staatliches) | 1 | 19,184 |
| `titillium-web` | OFL-1.1 | [`OFL.txt`](assets/font-files/titillium-web/OFL.txt) | [source](https://github.com/google/fonts/tree/main/ofl/titilliumweb) | 3 | 56,260 |
| `ubuntu` | UFL-1.0 | [`UFL.txt`](assets/font-files/ubuntu/UFL.txt) | [source](https://github.com/google/fonts/tree/main/ufl/ubuntu) | 3 | 195,912 |
| `work-sans` | OFL-1.1 | [`OFL.txt`](assets/font-files/work-sans/OFL.txt) | [source](https://github.com/google/fonts/tree/main/ofl/worksans) | 5 | 132,996 |
| `yanone-kaffeesatz` | OFL-1.1 | [`OFL.txt`](assets/font-files/yanone-kaffeesatz/OFL.txt) | [source](https://github.com/google/fonts/tree/main/ofl/yanonekaffeesatz) | 1 | 15,548 |
| `acme` | OFL-1.1 | [`OFL.txt`](assets/font-files/acme/OFL.txt) | [source](https://github.com/google/fonts/tree/main/ofl/acme) | 1 | 8,236 |
| `akronim` | OFL-1.1 | [`OFL.txt`](assets/font-files/akronim/OFL.txt) | [source](https://github.com/google/fonts/tree/main/ofl/akronim) | 1 | 52,960 |
| `audiowide` | OFL-1.1 | [`OFL.txt`](assets/font-files/audiowide/OFL.txt) | [source](https://github.com/google/fonts/tree/main/ofl/audiowide) | 1 | 18,512 |
| `barriecito` | OFL-1.1 | [`OFL.txt`](assets/font-files/barriecito/OFL.txt) | [source](https://github.com/google/fonts/tree/main/ofl/barriecito) | 1 | 77,568 |
| `berkshire-swash` | OFL-1.1 | [`OFL.txt`](assets/font-files/berkshire-swash/OFL.txt) | [source](https://github.com/google/fonts/tree/main/ofl/berkshireswash) | 1 | 21,004 |
| `bungee-shade` | OFL-1.1 | [`OFL.txt`](assets/font-files/bungee-shade/OFL.txt) | [source](https://github.com/google/fonts/tree/main/ofl/bungeeshade) | 1 | 45,812 |
| `ceviche-one` | OFL-1.1 | [`OFL.txt`](assets/font-files/ceviche-one/OFL.txt) | [source](https://github.com/google/fonts/tree/main/ofl/cevicheone) | 1 | 14,728 |
| `contrail-one` | OFL-1.1 | [`OFL.txt`](assets/font-files/contrail-one/OFL.txt) | [source](https://github.com/google/fonts/tree/main/ofl/contrailone) | 1 | 10,568 |
| `cookie` | OFL-1.1 | [`OFL.txt`](assets/font-files/cookie/OFL.txt) | [source](https://github.com/google/fonts/tree/main/ofl/cookie) | 1 | 14,456 |
| `creepster` | OFL-1.1 | [`OFL.txt`](assets/font-files/creepster/OFL.txt) | [source](https://github.com/google/fonts/tree/main/ofl/creepster) | 1 | 28,120 |
| `croissant-one` | OFL-1.1 | [`OFL.txt`](assets/font-files/croissant-one/OFL.txt) | [source](https://github.com/google/fonts/tree/main/ofl/croissantone) | 1 | 12,800 |
| `crushed` | Apache-2.0 | [`LICENSE-APACHE.txt`](assets/font-files/crushed/LICENSE-APACHE.txt) | [source](https://github.com/google/fonts/tree/main/apache/crushed) | 1 | 15,268 |
| `eagle-lake` | OFL-1.1 | [`OFL.txt`](assets/font-files/eagle-lake/OFL.txt) | [source](https://github.com/google/fonts/tree/main/ofl/eaglelake) | 1 | 34,656 |
| `faster-one` | OFL-1.1 | [`OFL.txt`](assets/font-files/faster-one/OFL.txt) | [source](https://github.com/google/fonts/tree/main/ofl/fasterone) | 1 | 29,572 |
| `finger-paint` | OFL-1.1 | [`OFL.txt`](assets/font-files/finger-paint/OFL.txt) | [source](https://github.com/google/fonts/tree/main/ofl/fingerpaint) | 1 | 53,412 |
| `frijole` | OFL-1.1 | [`OFL.txt`](assets/font-files/frijole/OFL.txt) | [source](https://github.com/google/fonts/tree/main/ofl/frijole) | 1 | 92,364 |
| `fugaz-one` | OFL-1.1 | [`OFL.txt`](assets/font-files/fugaz-one/OFL.txt) | [source](https://github.com/google/fonts/tree/main/ofl/fugazone) | 1 | 11,032 |
| `gilda-display` | OFL-1.1 | [`OFL.txt`](assets/font-files/gilda-display/OFL.txt) | [source](https://github.com/google/fonts/tree/main/ofl/gildadisplay) | 1 | 24,316 |
| `girassol` | OFL-1.1 | [`OFL.txt`](assets/font-files/girassol/OFL.txt) | [source](https://github.com/google/fonts/tree/main/ofl/girassol) | 1 | 12,612 |
| `irish-grover` | Apache-2.0 | [`LICENSE-APACHE.txt`](assets/font-files/irish-grover/LICENSE-APACHE.txt) | [source](https://github.com/google/fonts/tree/main/apache/irishgrover) | 1 | 23,624 |
| `italiana` | OFL-1.1 | [`OFL.txt`](assets/font-files/italiana/OFL.txt) | [source](https://github.com/google/fonts/tree/main/ofl/italiana) | 1 | 10,100 |
| `joan` | OFL-1.1 | [`OFL.txt`](assets/font-files/joan/OFL.txt) | [source](https://github.com/google/fonts/tree/main/ofl/joan) | 1 | 46,660 |
| `julius-sans-one` | OFL-1.1 | [`OFL.txt`](assets/font-files/julius-sans-one/OFL.txt) | [source](https://github.com/google/fonts/tree/main/ofl/juliussansone) | 1 | 16,652 |
| `katibeh` | OFL-1.1 | [`OFL.txt`](assets/font-files/katibeh/OFL.txt) | [source](https://github.com/google/fonts/tree/main/ofl/katibeh) | 1 | 15,692 |
| `kaushan-script` | OFL-1.1 | [`OFL.txt`](assets/font-files/kaushan-script/OFL.txt) | [source](https://github.com/google/fonts/tree/main/ofl/kaushanscript) | 1 | 47,668 |
| `kumar-one` | OFL-1.1 | [`OFL.txt`](assets/font-files/kumar-one/OFL.txt) | [source](https://github.com/google/fonts/tree/main/ofl/kumarone) | 1 | 8,984 |
| `londrina-outline` | OFL-1.1 | [`OFL.txt`](assets/font-files/londrina-outline/OFL.txt) | [source](https://github.com/google/fonts/tree/main/ofl/londrinaoutline) | 1 | 63,224 |
| `megrim` | OFL-1.1 | [`OFL.txt`](assets/font-files/megrim/OFL.txt) | [source](https://github.com/google/fonts/tree/main/ofl/megrim) | 1 | 17,528 |
| `metal-mania` | OFL-1.1 | [`OFL.txt`](assets/font-files/metal-mania/OFL.txt) | [source](https://github.com/google/fonts/tree/main/ofl/metalmania) | 1 | 78,608 |
| `monoton` | OFL-1.1 | [`OFL.txt`](assets/font-files/monoton/OFL.txt) | [source](https://github.com/google/fonts/tree/main/ofl/monoton) | 1 | 19,084 |
| `moo-lah-lah` | OFL-1.1 | [`OFL.txt`](assets/font-files/moo-lah-lah/OFL.txt) | [source](https://github.com/google/fonts/tree/main/ofl/moolahlah) | 1 | 91,000 |
| `new-rocker` | OFL-1.1 | [`OFL.txt`](assets/font-files/new-rocker/OFL.txt) | [source](https://github.com/google/fonts/tree/main/ofl/newrocker) | 1 | 41,860 |
| `nosifer` | OFL-1.1 | [`OFL.txt`](assets/font-files/nosifer/OFL.txt) | [source](https://github.com/google/fonts/tree/main/ofl/nosifer) | 1 | 17,256 |
| `overlock-sc` | OFL-1.1 | [`OFL.txt`](assets/font-files/overlock-sc/OFL.txt) | [source](https://github.com/google/fonts/tree/main/ofl/overlocksc) | 1 | 12,052 |
| `pirata-one` | OFL-1.1 | [`OFL.txt`](assets/font-files/pirata-one/OFL.txt) | [source](https://github.com/google/fonts/tree/main/ofl/pirataone) | 1 | 12,328 |
| `poiret-one` | OFL-1.1 | [`OFL.txt`](assets/font-files/poiret-one/OFL.txt) | [source](https://github.com/google/fonts/tree/main/ofl/poiretone) | 1 | 11,152 |
| `prata` | OFL-1.1 | [`OFL.txt`](assets/font-files/prata/OFL.txt) | [source](https://github.com/google/fonts/tree/main/ofl/prata) | 1 | 19,224 |
| `redressed` | Apache-2.0 | [`LICENSE-APACHE.txt`](assets/font-files/redressed/LICENSE-APACHE.txt) | [source](https://github.com/google/fonts/tree/main/apache/redressed) | 1 | 26,596 |
| `ruslan-display` | OFL-1.1 | [`OFL.txt`](assets/font-files/ruslan-display/OFL.txt) | [source](https://github.com/google/fonts/tree/main/ofl/ruslandisplay) | 1 | 11,176 |
| `rye` | OFL-1.1 | [`OFL.txt`](assets/font-files/rye/OFL.txt) | [source](https://github.com/google/fonts/tree/main/ofl/rye) | 1 | 45,424 |
| `sancreek` | OFL-1.1 | [`OFL.txt`](assets/font-files/sancreek/OFL.txt) | [source](https://github.com/google/fonts/tree/main/ofl/sancreek) | 1 | 23,304 |
| `slackey` | Apache-2.0 | [`LICENSE-APACHE.txt`](assets/font-files/slackey/LICENSE-APACHE.txt) | [source](https://github.com/google/fonts/tree/main/apache/slackey) | 1 | 18,640 |
| `tapestry` | OFL-1.1 | [`OFL.txt`](assets/font-files/tapestry/OFL.txt) | [source](https://github.com/google/fonts/tree/main/ofl/tapestry) | 1 | 46,228 |
| `trade-winds` | OFL-1.1 | [`OFL.txt`](assets/font-files/trade-winds/OFL.txt) | [source](https://github.com/google/fonts/tree/main/ofl/tradewinds) | 1 | 36,424 |
| `train-one` | OFL-1.1 | [`OFL.txt`](assets/font-files/train-one/OFL.txt) | [source](https://github.com/google/fonts/tree/main/ofl/trainone) | 1 | 33,888 |
| `uncial-antiqua` | OFL-1.1 | [`OFL.txt`](assets/font-files/uncial-antiqua/OFL.txt) | [source](https://github.com/google/fonts/tree/main/ofl/uncialantiqua) | 1 | 24,960 |
| `unica-one` | OFL-1.1 | [`OFL.txt`](assets/font-files/unica-one/OFL.txt) | [source](https://github.com/google/fonts/tree/main/ofl/unicaone) | 1 | 19,692 |
| `unifrakturmaguntia` | OFL-1.1 | [`OFL.txt`](assets/font-files/unifrakturmaguntia/OFL.txt) | [source](https://github.com/google/fonts/tree/main/ofl/unifrakturmaguntia) | 1 | 26,512 |
| `yatra-one` | OFL-1.1 | [`OFL.txt`](assets/font-files/yatra-one/OFL.txt) | [source](https://github.com/google/fonts/tree/main/ofl/yatraone) | 1 | 20,308 |
| `yeseva-one` | OFL-1.1 | [`OFL.txt`](assets/font-files/yeseva-one/OFL.txt) | [source](https://github.com/google/fonts/tree/main/ofl/yesevaone) | 1 | 22,640 |
| `inter` | OFL-1.1 | [`OFL.txt`](assets/font-files/inter/OFL.txt) | [source](https://github.com/google/fonts/tree/main/ofl/inter) | 4 | 277,176 |
| `dm-sans` | OFL-1.1 | [`OFL.txt`](assets/font-files/dm-sans/OFL.txt) | [source](https://github.com/google/fonts/tree/main/ofl/dmsans) | 4 | 115,580 |
| `source-serif-4` | OFL-1.1 | [`OFL.txt`](assets/font-files/source-serif-4/OFL.txt) | [source](https://github.com/google/fonts/tree/main/ofl/sourceserif4) | 4 | 189,068 |
| `noto-serif` | OFL-1.1 | [`OFL.txt`](assets/font-files/noto-serif/OFL.txt) | [source](https://github.com/google/fonts/tree/main/ofl/notoserif) | 4 | 508,244 |
| `fraunces` | OFL-1.1 | [`OFL.txt`](assets/font-files/fraunces/OFL.txt) | [source](https://github.com/google/fonts/tree/main/ofl/fraunces) | 4 | 156,384 |
| `sora` | OFL-1.1 | [`OFL.txt`](assets/font-files/sora/OFL.txt) | [source](https://github.com/google/fonts/tree/main/ofl/sora) | 2 | 49,228 |

**Total: 135 families, 285 binaries, 11,024,444 bytes (10.51 MB) of font data** (re-measured from the directories 2026-10-19; the previous line said 259 / 8,584,884 and was already stale: 263 / 9,728,764 before this change). The license texts beside them add 637,702 bytes (0.61 MB) - 5.8% of what they license, and the price of shipping it legally. **50 families added 2026-09-27** (`font__special_local_on`, `font__site_name_local_on`, `font__title_local_on` — B9-F): 46 OFL-1.1, 4 Apache-2.0 (`crushed`, `irish-grover`, `redressed`, `slackey`). **6 OFL-1.1 families added 2026-10-19** (`inter`, `dm-sans`, `source-serif-4`, `noto-serif`, `fraunces`, `sora`): their definitions offered "Load locally" with nothing to load, so the toggle silently fell back to Google's CDN.
