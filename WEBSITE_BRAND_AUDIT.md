# Website Brand Audit

Site: <https://maahadulkhalil.com/> · Audited 2026-12-29 · The site was reachable; no value below is a guess.

## 1. Method

Ten pages were rendered in Chromium at 1440 px, three of them also at 390 px. For every visible element the script recorded computed colours, fonts, borders, radii and shadows, then read the hover and focus rules from the stylesheets. The site's custom stylesheet (`darul-ifta/assets/css/fatwa.css`) was also read directly.

Pages: home, introduction, branches and departments, admissions, Darul Ifta, ask a question, contact, one department page, one fatwa, articles. Phone layouts: home, branches, ask a question.

**Not covered:** the embedded Google map (blocked here), the site's remaining pages, and real form submission (no form was submitted; success and error colours were read from CSS). Some home page artwork is text inside images, so its colours were judged by eye only.

## 2. Platform

WordPress with Elementor Pro on the Hello Elementor theme, plus a custom plugin. Pages declare `lang="ur"` but the document direction is LTR, with RTL set block by block. The new system will set `dir="rtl"` on the document itself.

## 3. What the site looks like

- A gold strip runs across the top, above a white patterned header. The calligraphic name sits centred between two halves of the menu.
- Teal and brown-gold alternate: teal for branch cards, headings and forms; gold for banners, number badges and active items.
- Backgrounds are white or very light grey with a faint geometric pattern.
- Boxes are flat with rounded corners and soft shadows. Gradients appear only on small carousel controls.

## 4. Extracted colours

"Uses" counts literal occurrences in the custom stylesheet.

| Role | HEX | Where it was found |
|---|---|---|
| Primary | `#487890` | Site variable `--teal`; branch cards; number badges; 25 uses |
| Primary, near-duplicate | `#4c7d92` | Submit button, input focus; 27 uses |
| Primary dark | `#3c6579` | Site variable `--teal-dark`; button hover |
| Primary, hero button | `#2f6079` | "Send a question" button on the home page |
| Secondary | `#af7f38` | Site variables `--gold` and `--heading` |
| Secondary, buttons | `#b58234`, `#c49244` | "Ask a question"; search button (`--btn`) |
| Secondary dark | `#96632a`, `#916226`, `#6b461a` | "Admission information" button; fatwa header; Darul Ifta tab |
| Accent | `#d8a055` | Top strip, active menu item |
| Main background | `#ffffff` | Body |
| Secondary background | `#f4f4f6`, `#efefef` | Introduction, branches, contact rows |
| Warm background | `#f7f1e6`, `#f4ede5` | Home button bar, Darul Ifta |
| Card surface | `#ffffff` | Home question box, forms |
| Primary text | `#1a1a1a`, `#2a2a2a` | Body copy |
| Secondary text | `#555555`, `#666666`, `#596f77` | Notes; menu text |
| Borders | `#e2e2e2`, `#e6e6e6`, `#cfd6d9` | Dividers, cards, inputs |
| Links | `#2b6b84`; footer `#003366` | Contact emails; policy links |
| Success | `#2e7d4f` on `#e7f4ec` | "Received" popup |
| Error | `#a3271b` on `#fdecea`, border `#f5c2bd` | Form error box |
| Required mark | `#c0392b` | Form labels |
| **Warning** | **none** | The site has no warning state |

**Excluded as defaults, not brand:** `#6EC1E4`, `#54595F`, `#7A7A7A`, `#61CE70` (untouched Elementor globals), `#cc3366` (theme button default) and the WordPress preset palette.

## 5. Contrast

WCAG AA needs 4.5:1 for normal text.

| Pair | Ratio | Result |
|---|---|---|
| White on `#487890` | 4.81 | Pass |
| White on `#4c7d92` | 4.51 | Pass, barely |
| White on `#3c6579` | 6.31 | Pass |
| White on `#96632a` | 5.10 | Pass |
| White on `#af7f38` | 3.55 | **Fail** |
| White on `#b58234` | 3.38 | **Fail** |
| White on `#c49244` | 2.78 | **Fail** |
| White on `#d8a055` | 2.31 | **Fail** |

The lighter golds work on large website lettering but not on small dashboard labels. The dashboard therefore uses the site's own darker gold, `#96632a`, for buttons.

## 6. Typography

| Use | Font |
|---|---|
| Nearly all Urdu text, headings and menu | Jameel Noori Nastaleeq, one weight, 19–35 px, line height about 1.5–2.4 |
| Article listing | Zahra Arabic, with Noto Naskh Arabic |
| Arabic quotations in fatwas | Sakkal Majalla |
| Latin and digits | No chosen font; falls back to whatever is available |

The Jameel Noori Nastaleeq web font is **5.5 MB**, a slow first load on mobile data.

## 7. Shapes and states

- Most common radii: 8, 6, 14, then 30 and 10 px. Pills are used for submit buttons and choices.
- Input: white, 1 px `#cfd6d9`, radius 8 px. Focus: border `#4c7d92` with a 3 px teal halo.
- Teal buttons darken to `#3c6579` on hover; gold buttons to `#9c6d28`.

## 8. Institutional facts published on the site

Published information, **not confirmed requirements**. Nothing here will be seeded without approval.

- English name: *Maahad ul Khalil Al Islami*. Founded 1402 AH / 1982. Bahadurabad, Karachi.
- Stated totals: over 3,200 students, 364 teachers and staff, 1,000 graduates, 22 departments, 6 branches.
- The branches page lists six branches. The main Bahadurabad campus is not among them.
- The list of 22 departments mixes departments (Darul Ifta), courses (one-year specialisations), schools (Al-Khalil Academy) and services (welfare).
- Women's and girls' programmes exist. Magazine issues are dated by Hijri month.
