# Colour Palette Reference

Status: **approved 2026-12-29**. Contrast is against white unless noted.

| Token | HEX | Use | Contrast |
|---|---|---|---|
| `--color-primary` | `#487890` | Primary buttons, selected state | 4.81 |
| `--color-primary-hover` | `#3c6579` | Hover | 6.31 |
| `--color-primary-strong` | `#1f4a5a` | Sidebar, headings | 9.61 |
| `--color-primary-soft` | `#eaf2f5` | Selected rows, information | 8.47 with `#1f4a5a` text |
| `--color-secondary` | `#96632a` | Secondary buttons | 5.10 |
| `--color-secondary-hover` | `#6b461a` | Hover | 8.35 |
| `--color-secondary-soft` | `#f7f1e6` | Warm panels | 7.42 with `#6b461a` text |
| `--color-accent` | `#d8a055` | Top strip, active marker | 2.31: never text on white |
| `--color-bg` | `#f4f4f6` | Page background | |
| `--color-bg-muted` | `#efefef` | Table header, disabled | |
| `--color-surface` | `#ffffff` | Cards, inputs | |
| `--color-text` | `#1a1a1a` | Body text | 17.40 |
| `--color-text-muted` | `#555555` | Secondary text | 7.46 |
| `--color-link` | `#2b6b84` | Links | 5.93 |
| `--color-border` | `#e2e2e2` | Dividers | |
| `--color-border-input` | `#7a8a99` | Input edges | 3.55 (needs 3) |
| `--color-success` | `#2e7d4f` | Success | 5.05 |
| `--color-error` | `#a3271b` | Errors, destructive actions | 7.33 |
| `--color-warning` | `#6b461a` on `#f7f1e6` | Warnings | 7.42 |

All HEX values were observed on the website. The **warning role** was added because the site has no warning state.

Success text on `#e7f4ec` measures 4.46:1, just under 4.5, so success badges use `#1a1a1a` text with a `#2e7d4f` icon or edge.
