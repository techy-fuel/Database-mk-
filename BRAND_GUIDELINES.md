# Brand Guidelines

Status: **approved 2026-12-29**. Evidence: [WEBSITE_BRAND_AUDIT.md](WEBSITE_BRAND_AUDIT.md). Values: [design-tokens.css](design-tokens.css).

- [Colour palette](docs/brand/COLOR_PALETTE.md)
- [Typography](docs/brand/TYPOGRAPHY.md)
- [UI component style guide](docs/brand/UI_STYLE_GUIDE.html): open in a browser

## Principles

1. **Teal does the work, gold marks the place.** Teal is for primary actions, links and focus. Gold is for the top strip, the current menu item and secondary actions.
2. **One primary button per view.**
3. **Quiet surfaces.** White cards on light grey, no gradients, one soft shadow.
4. **Colour never carries meaning alone.** Every status has a word or icon too.
5. **Urdu first.** Layouts are designed in RTL, then checked in LTR.

## Identity

- Name: معہد الخلیل الاسلامی. In English: *Maahad ul Khalil Al Islami* (confirmed).
- Use the institution's official logo and calligraphic wordmark, unaltered. The current wordmark (`public/brand/wordmark.png`) was taken from an official poster; replace it with the original SVG when available. It may be shown in white or dark teal.
- No developer or agency branding appears in the system.

## Departures from the website

| Website | Dashboard | Why |
|---|---|---|
| Two near-identical teals | `#487890` only | It is the site's named variable and has better contrast |
| Light gold buttons, white text | `#96632a` | Lighter golds fail contrast |
| Input border `#cfd6d9` | `#7a8a99` | A control's edge must be visible (3:1) |
| Nastaliq everywhere | Nastaliq for headings, Naskh for tables and forms | Nastaliq needs nearly double line height; dense tables become unreadable |
| Decorative background pattern | Sign-in page only | Distracts behind data |

## Direction

- Set `lang` and `dir` on `<html>`. Use logical CSS (`margin-inline-start`, `text-align: start`), never left/right.
- Wrap phone numbers, emails, IDs and dates in `<bdi dir="ltr">`.
- Mirror directional icons (arrows, back). Do not mirror the logo, checkmarks or charts' time axis without testing.
