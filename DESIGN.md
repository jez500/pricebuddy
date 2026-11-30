---
name: PriceBuddy
description: A self-hosted price tracker that tells you plainly whether today's price is a real deal.
colors:
  page: "#F6F7F9"
  surface: "#FFFFFF"
  surface-sunken: "#F9FAFB"
  hover: "#F2F4F7"
  border: "#E4E7EC"
  border-strong: "#D0D5DD"
  ink: "#101828"
  ink-2: "#344054"
  sub: "#475467"
  muted: "#667085"
  brand-teal: "#0F766E"
  on-brand: "#FFFFFF"
  good-bg: "#CCFBF1"
  good-text: "#115E59"
  bad-rose: "#BE123C"
  bad-bg: "#FFE4E6"
  bad-text: "#9F1239"
  alert-violet: "#7C3AED"
  alert-bg: "#EDE9FE"
  alert-text: "#5B21B6"
  warn-amber: "#D97706"
  warn-bg: "#FEF3C7"
  warn-text: "#92400E"
  store-1: "#2563EB"
  store-2: "#EA580C"
  dark-page: "#09090B"
  dark-surface: "#18181B"
  dark-surface-sunken: "#141416"
  dark-hover: "#27272A"
  dark-border-strong: "#3F3F46"
  dark-ink: "#FAFAFA"
  dark-ink-2: "#D4D4D8"
  dark-sub: "#A1A1AA"
  dark-brand-teal: "#2DD4BF"
  dark-on-brand: "#042F2E"
  dark-good-solid: "#14B8A6"
  dark-good-bg: "#042F2E"
  dark-good-text: "#5EEAD4"
  dark-bad-rose: "#FB7185"
  dark-bad-bg: "#4C0519"
  dark-bad-text: "#FDA4AF"
  dark-alert-violet: "#A78BFA"
  dark-alert-bg: "#2E1065"
  dark-alert-text: "#C4B5FD"
  dark-warn-amber: "#FBBF24"
  dark-warn-bg: "#451A03"
  dark-warn-text: "#FCD34D"
  dark-store-1: "#60A5FA"
  dark-store-2: "#FB923C"
typography:
  display:
    fontFamily: "Inter, ui-sans-serif, system-ui, sans-serif"
    fontSize: "44px"
    fontWeight: 700
    lineHeight: 1
    letterSpacing: "-0.03em"
    fontFeature: "\"tnum\" 1, \"cv11\" 1"
  headline:
    fontFamily: "Inter, ui-sans-serif, system-ui, sans-serif"
    fontSize: "22px"
    fontWeight: 800
    letterSpacing: "-0.01em"
  title:
    fontFamily: "Inter, ui-sans-serif, system-ui, sans-serif"
    fontSize: "17px"
    fontWeight: 800
    lineHeight: 1.3
  price:
    fontFamily: "Inter, ui-sans-serif, system-ui, sans-serif"
    fontSize: "26px"
    fontWeight: 700
    lineHeight: 1
    letterSpacing: "-0.02em"
    fontFeature: "\"tnum\" 1, \"cv11\" 1"
  card-title:
    fontFamily: "Inter, ui-sans-serif, system-ui, sans-serif"
    fontSize: "15px"
    fontWeight: 600
    lineHeight: 1.35
  body:
    fontFamily: "Inter, ui-sans-serif, system-ui, sans-serif"
    fontSize: "14px"
    fontWeight: 400
    lineHeight: 1.43
    fontFeature: "\"tnum\" 1, \"cv11\" 1"
  meta:
    fontFamily: "Inter, ui-sans-serif, system-ui, sans-serif"
    fontSize: "13px"
    fontWeight: 400
  label:
    fontFamily: "Inter, ui-sans-serif, system-ui, sans-serif"
    fontSize: "12px"
    fontWeight: 600
    lineHeight: 1
  eyebrow:
    fontFamily: "Inter, ui-sans-serif, system-ui, sans-serif"
    fontSize: "11px"
    fontWeight: 600
    lineHeight: 1.45
    letterSpacing: "0.06em"
rounded:
  bar: "2px"
  control: "8px"
  tile: "10px"
  health: "12px"
  card: "14px"
  pill: "999px"
spacing:
  xs: "4px"
  sm: "8px"
  md: "12px"
  lg: "16px"
  xl: "20px"
  2xl: "24px"
components:
  button-neutral:
    backgroundColor: "{colors.surface}"
    textColor: "{colors.ink-2}"
    typography: "{typography.label}"
    rounded: "{rounded.control}"
    padding: "0 12px"
    height: "32px"
  button-neutral-hover:
    backgroundColor: "{colors.hover}"
    textColor: "{colors.ink}"
  button-neutral-lg:
    backgroundColor: "{colors.surface}"
    textColor: "{colors.ink-2}"
    rounded: "{rounded.control}"
    padding: "0 16px"
    height: "40px"
  button-buy:
    backgroundColor: "{colors.brand-teal}"
    textColor: "{colors.on-brand}"
    typography: "{typography.label}"
    rounded: "{rounded.control}"
    padding: "0 12px"
    height: "32px"
  pill-great:
    backgroundColor: "{colors.brand-teal}"
    textColor: "{colors.on-brand}"
    typography: "{typography.label}"
    rounded: "{rounded.pill}"
    padding: "0 8px"
    height: "22px"
  pill-good:
    backgroundColor: "{colors.good-bg}"
    textColor: "{colors.good-text}"
    rounded: "{rounded.pill}"
    padding: "0 8px"
    height: "22px"
  pill-fair:
    backgroundColor: "{colors.hover}"
    textColor: "{colors.ink-2}"
    rounded: "{rounded.pill}"
    padding: "0 8px"
    height: "22px"
  pill-pricey:
    backgroundColor: "{colors.bad-bg}"
    textColor: "{colors.bad-text}"
    rounded: "{rounded.pill}"
    padding: "0 8px"
    height: "22px"
  pill-wait:
    backgroundColor: "{colors.bad-rose}"
    textColor: "{colors.on-brand}"
    rounded: "{rounded.pill}"
    padding: "0 8px"
    height: "22px"
  pill-alert:
    backgroundColor: "{colors.alert-bg}"
    textColor: "{colors.alert-text}"
    rounded: "{rounded.pill}"
    padding: "0 8px"
    height: "22px"
  pill-health:
    backgroundColor: "{colors.warn-bg}"
    textColor: "{colors.warn-text}"
    rounded: "{rounded.pill}"
    padding: "0 8px"
    height: "22px"
  product-card:
    backgroundColor: "{colors.surface}"
    textColor: "{colors.ink}"
    rounded: "{rounded.card}"
    padding: "16px"
  panel:
    backgroundColor: "{colors.surface}"
    textColor: "{colors.ink}"
    rounded: "{rounded.card}"
    padding: "16px 20px"
  stat-tile:
    backgroundColor: "{colors.surface}"
    textColor: "{colors.ink}"
    rounded: "{rounded.tile}"
    padding: "12px 14px"
  filter-chip:
    backgroundColor: "{colors.surface}"
    textColor: "{colors.ink-2}"
    rounded: "{rounded.pill}"
    padding: "0 12px"
    height: "36px"
  filter-chip-active:
    backgroundColor: "{colors.ink}"
    textColor: "{colors.surface}"
  search-field:
    backgroundColor: "{colors.hover}"
    textColor: "{colors.ink}"
    typography: "{typography.body}"
    rounded: "{rounded.control}"
    height: "40px"
  search-field-focus:
    backgroundColor: "{colors.surface}"
  nav-item:
    textColor: "{colors.ink-2}"
    rounded: "{rounded.control}"
    padding: "0 12px"
    height: "40px"
  nav-item-active:
    backgroundColor: "#EEF1F4"
    textColor: "{colors.brand-teal}"
---

# Design System: PriceBuddy

## Overview

**Creative North Star: "The Honest Price Tag"**

A price tag states one fact and does not decorate it. PriceBuddy works the same way. The interface is a calm, neutral field of zinc grays. Colour appears only when it means something: a good price, a bad price, a user alert, or a system problem. Each of those meanings has exactly one colour, and a word or an icon always repeats the colour's meaning. The largest type on any screen is a price. A price always sits next to its unit ("per tablet") and its context ("9% below average").

The density is calm and precise, not sparse. Controls are compact (32 to 40px). Numbers use tabular figures so that prices line up in columns. Surfaces are flat and drawn with 1px rings, not lifted with shadows. Teal is the brand, but it is rationed. It marks the active navigation item, the focus state, the Buy button and a good price. It never decorates.

The system lives inside the Filament v3 panel. It re-skins Filament through the `--pb-*` custom properties in `resources/scss/_tokens.scss` and through `fi-*` overrides. Custom Blade carries the shopper surfaces (dashboard, product card, product page, Insights). Light and dark mode are equal citizens. Every token has a dark value.

**Key Characteristics:**
- One colour, one meaning: teal for brand, action and a good price; rose for a bad price; violet for user alerts; amber for system health; gray for fair, unknown and stock.
- The verdict is always in words beside the colour ("Great time to buy", "Wait, it's expensive right now").
- Price is the hero: 26px on cards, 44px on the product page verdict, always tabular.
- Flat, ring-drawn surfaces. Real shadows only on overlays.
- Neutral outline buttons everywhere. Buy is the only filled brand button.

## Colors

A cool neutral field with four semantic accents, each held to one meaning.

### Primary
- **Price-Tag Teal** (`brand-teal`): the brand. It marks the active nav item, the focus ring, links on hover, the Buy button, the "Great" verdict pill, the good-price meter dot and good-price text. In dark mode it lightens to `dark-brand-teal`, and text on it turns to `dark-on-brand` for contrast. The Filament `primary` and `success` slots both map to Tailwind Teal, so the panel has no second green.
- **Mint Wash** (`good-bg`) and **Deep Teal Ink** (`good-text`): the soft form of a good price. "Good" pills, the deals panel eyebrow, and the tint behind a good verdict panel and behind the cheapest listing row when the product is good to buy. Otherwise that row gets a gray "Cheapest here" pill and no tint.

### Secondary
- **Overpriced Rose** (`bad-rose`), **Blush** (`bad-bg`), **Wine** (`bad-text`): a bad price only. The "Wait" pill is solid rose. The "Pricey" pill is blush with wine text. Delete actions are rose text buttons. The Filament `danger` slot maps to Tailwind Rose.

### Tertiary
- **Alert Violet** (`alert-violet`), **Lilac** (`alert-bg`), **Plum** (`alert-text`): user alerts. Notify-match pills, the target-price tick on the meter, the target tile, the alerts panel, and the unread count on the bell. The Filament `info` slot maps to Tailwind Violet.
- **Health Amber** (`warn-amber`), **Pale Amber** (`warn-bg`), **Burnt Amber** (`warn-text`): system health only. Scrape errors, stale data, suspect prices in the history and the warning state of the sidebar health card. The Filament `warning` slot maps to Tailwind Amber.
- **Store Blue** (`store-1`) and **Store Orange** (`store-2`): series colours for the first two stores in multi-store charts. They carry no good or bad meaning.

### Neutral
- **Shelf Gray** (`page`): the page background behind every card, and the desktop sidebar.
- **Tag White** (`surface`): cards, panels, the topbar and buttons.
- **Sunken Gray** (`surface-sunken`): stats bands, the flat verdict panel, hover on panel toggles.
- **Hover Gray** (`hover`): row and button hover, the meter track, the filled search field, "Fair" and "Unknown" pills.
- **Hairline** (`border`) and **Strong Hairline** (`border-strong`): rings around surfaces, and rings around buttons and chips.
- **Ink** (`ink`), **Ink 2** (`ink-2`), **Sub** (`sub`), **Muted** (`muted`): four text steps, from titles and prices to captions and meter labels. The Filament `gray` slot maps to Tailwind Zinc.

### Named Rules
**The One Meaning Rule.** A semantic colour means one thing on every screen. Teal is good, rose is bad, violet is the user's alert, amber is system health. Stock status never uses a price colour. It stays gray.

**The Word Beside the Colour Rule.** No colour carries meaning alone. Every verdict pill, trend, chip dot and meter dot has a text label or an icon next to it.

**The Rationed Teal Rule.** Teal is not decoration. Hover states stay neutral. Only the active, focused, good, or "buy" state turns teal. The active tab bar and the active nav item count as "active".

## Typography

**Display Font:** Inter (with ui-sans-serif, system-ui)
**Body Font:** Inter (with ui-sans-serif, system-ui)

**Character:** One family, used with strong weight contrast. Headings are a heavy 800, prices a firm 700, and everything else a plain 400 to 600. The `tnum` and `cv11` features are on for the whole panel (`.fi-body`), so digits are tabular and the single-storey "a" reads cleanly.

### Hierarchy
- **Display** (700, 44px, line-height 1, -0.03em): the current best price in the product page verdict panel. One per screen.
- **Headline** (800, 22px, -0.01em): the verdict headline. Page headings use 800 at Filament's size.
- **Dashboard panel title** (800, 20px, -0.01em, or 16px for the small form).
- **Title** (800, 17px, line-height 1.3): panel and modal titles.
- **Price** (700, 26px, line-height 1, -0.02em): the unit price on a product card. Deal-row amounts use 15 to 16px at 700.
- **Card title** (600, 15px, line-height 1.35): product names, clamped to two lines.
- **Body** (400, 14px): table cells, field text, the search input.
- **Meta** (400, 13px): store names, "per tablet", sublines, card footers.
- **Label** (600, 12px): pills, tile labels, button text (13px on buttons).
- **Eyebrow** (600, 11px, 0.06em, uppercase): sidebar group labels only.

### Named Rules
**The Price Is the Headline Rule.** On any card or panel that shows a price, the price is the largest and heaviest text. A title never outweighs the number.

**The Tabular Figures Rule.** Every number uses tabular figures. Do not turn off `tnum` for a component.

## Layout

The shell is Filament's: a left sidebar (`clamp(14rem, 16vw, 17rem)` wide) and a topbar. Content runs at full width. From 1024px, the main area and the topbar use 24px side padding, so the search field lines up with the content. The topbar holds a filled search field up to 520px wide at the start, and "Add product" and the user menu at the end. There are no breadcrumbs.

The spacing rhythm is 4, 8, 12, 16, 20 and 24px. Cards use 16px inner padding. Panels and dashboard rows use a 20px gutter. The dashboard stacks sections with 24px gaps. From 1280px its top row splits into deals (1.6fr) and a side column of attention and alerts (1fr), with a 20px gap.

Breakpoints are Tailwind's: 640px (`sm`), 768px (`md`), 1024px (`lg`), 1280px (`xl`). Below 640px:
- Page header actions move into a fixed bottom action bar with equal-width buttons.
- Dashboard deal rows become a grid: the thumbnail on the left, the title on two lines, the price under the title, and Buy on the right.
- "Where to buy" rows become blocks of three lines: store and unit price, then pack price, change and last check, then buttons.
- The Insights chart scrolls sideways (below 768px).

## Elevation & Depth

The system is flat. Surfaces are drawn with a 1px ring (`box-shadow: 0 0 0 1px` in the border colour), not lifted. Cards and panels add a faint 1px ground shadow at 4% so they do not float on the gray page, but this shadow is a hairline, not a lift. Tonal layers carry the rest of the depth: the gray page, the white surface, the sunken gray band. Real drop shadows appear only on overlays.

### Shadow Vocabulary
- **Ring** (`box-shadow: 0 0 0 1px var(--pb-border)`): every card, panel, health card and thumbnail.
- **Inset ring** (`box-shadow: inset 0 0 0 1px var(--pb-border-strong)`): buttons, chips, tiles, key badges.
- **Card ground** (`box-shadow: 0 0 0 1px var(--pb-border), 0 1px 2px rgba(16, 24, 40, .04)`): product cards and product page panels.
- **Overlay** (`box-shadow: 0 0 0 1px var(--pb-border), 0 24px 48px rgb(16 24 40 / 24%)`): the compare stores modal. Use it for modals only.
- **Hairline rules** (`box-shadow: 0 1px 0 0 var(--pb-border)` and `1px 0 0 0`): the topbar bottom edge and the sidebar right edge.

### Named Rules
**The Ring, Not Lift Rule.** A surface at rest gets a 1px ring. Only an overlay that sits above the page (a modal, a dropdown) gets a real shadow.

## Shapes

Corners grow with the size of the object: 2px for meter ticks and bars, 8px for controls (buttons, inputs, nav items), 10px for tiles and thumbnail wells, 12px for the health card, and 14px for cards, panels and modals. Pills, chips, meter tracks and status dots are fully round (999px). Product images sit in a padded, rounded white well with a ring and use `object-fit: contain`, so product photos never crop. The well is white in both themes, so transparent images show white. The `<x-product-thumb>` component draws every product thumbnail, at 44px, 48px or 64px, and links it to the product. Underlined tabs have no radius. A 2px teal bar under the active tab marks it.

## Components

### Buttons
Calm and precise. Almost every button is a neutral outline.
- **Shape:** gently rounded (8px).
- **Neutral:** white surface, inset strong-hairline ring, Ink 2 text at 13px / 600, 32px high, 12px side padding. The large size is 40px high with 16px padding and 14px text.
- **Hover / Focus:** the background turns Hover Gray and the text turns Ink. Transition is 75ms on the background.
- **Buy:** the only filled brand button. Teal background, on-brand text, no ring. Hover darkens it with `brightness(.92)`.
- **Delete:** a rose text button with no ring. Hover adds a blush background.
- **Filament gray and danger buttons** are restyled to the same white, ringed look in `_button.scss`.

### Verdict and Status Pills
- **Style:** 22px high, fully round, 8px side padding, 12px / 600 text.
- **States:** Great (solid teal), Good (mint wash), Fair and Unknown (hover gray), Pricey (blush), Wait (solid rose), Alert (lilac), Health (pale amber). In dark mode the solid pills use dark text.

### Filter Chips
- **Style:** 36px high, fully round, white with an inset strong ring. A count badge sits inside in Sub.
- **State:** the active chip inverts to an Ink background and white text. Semantic chips carry an 8px colour dot before the label.

### Cards / Containers
- **Corner Style:** 14px.
- **Background:** Tag White on Shelf Gray.
- **Shadow Strategy:** card ground (see Elevation & Depth).
- **Border:** none. The ring draws the edge.
- **Internal Padding:** 16px on product cards, 16 to 24px on panels.
- **Footer:** a faint tinted band under a hairline, with the price summary in words.

### Inputs / Fields
- **Style:** Filament fields, restyled where needed. The topbar search is a filled 40px field in Hover Gray with an 8px radius and no ring.
- **Focus:** the search field turns white and gets an inset 1px teal ring.
- **Key hint:** a small key badge (6px radius, inset ring, 11px / 600) shows the Cmd+K binding.

### Navigation
- **Sidebar items:** 40px high, 8px radius, 20px icons, Ink 2 labels. Hover gives Hover Gray and Ink text, never teal.
- **Active item:** a pale gray background with a teal label at 600 and a teal icon.
- **Group labels:** the eyebrow style (11px, 600, uppercase, 0.06em, Muted).
- **Tabs:** underlined. Labels are Sub at 500. The active tab gets Ink text at 600, a teal icon and a 2px teal bar.
- **Mobile:** the sidebar becomes Filament's drawer. Header actions move to the bottom action bar.

### List Tables

Every list table (products, stores, tags, product sources, users, log messages) uses plain columns with a header row, never a stacked layout that hides the header. The header row has a light tint (`surface-2`) and 12px Sub labels. The table has a 14px radius, and a row takes the same tint on hover. Each row ends in one "Actions" menu (a gray ellipsis button) that holds every row action. On a phone the secondary columns hide, so the row menu stays on the screen without a sideways scroll.

### Price Meter (signature)
The verdict as a position. A 6px gray track (8px on the product page) with a gray average tick. Only the 16px dot has colour, and it matches the verdict pill: teal, gray or rose. A violet tick marks the user's target price. The verdict in words sits above the track, and the low and high labels sit below it.

### Product Card (signature)
A 48px thumbnail well and a two-line title, then the unit price at 26px with "per unit @Store". The price meter or the verdict pills follow. A footer band states the reason for the verdict in words. With one price, the card shows "Always $X so far" in place of the meter. Unusual prices that the meter leaves out get an amber note. The verdict alone sets the card's colour: the pill and the meter dot take it, and the text that compares the price with the average stays neutral. Buy is the filled brand button only when the card is good to buy.

### Stat Tile
A 10px-radius box with an inset ring, 12px label, 18px / 700 value and a 12px note. The alert variant uses a lilac wash and plum text.

### Health Card
A sidebar-footer card: a 12px radius, a ring, an 8px status dot (teal when healthy, amber when not) and a neutral outline button.

## Do's and Don'ts

### Do:
- **Do** take every colour from a `--pb-*` token in `resources/scss/_tokens.scss`, and give each new token a `.dark` value.
- **Do** put the verdict in words next to every verdict colour.
- **Do** make the price the largest text on any card or panel, with tabular figures.
- **Do** use the neutral outline button for every action except Buy.
- **Do** draw surfaces with a 1px ring, and keep real shadows for overlays.
- **Do** start override selectors with `.fi-body`, because Filament's CSS loads after the app CSS.
- **Do** keep text contrast at WCAG 2.2 AA in both modes. In light mode, use teal-700 (`brand-teal`) behind white text, not teal-600. The app points Filament's `--primary-600` at teal-700 in light mode, so Filament's filled primary buttons and primary links follow this rule.

### Don't:
- **Don't** use amber for anything except system health. Good news is never amber.
- **Don't** use a price colour (teal or rose) for stock status. Stock is gray.
- **Don't** add a second green. The `success` slot is the brand teal.
- **Don't** turn hover states teal. Hover is neutral gray.
- **Don't** add another filled brand-colour button beside Buy.
- **Don't** publish Filament vendor views or copy Filament internals to restyle a component. Restyle with `fi-*` overrides and custom Blade.
- **Don't** hide button labels behind hover on new components.
