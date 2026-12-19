# NagaSync — Premium macOS-Style UI/UX Refinement Guide

> **Goal:** Redesign the whole NagaSync application (citizen Super App + LGU Executive Command Center) so it feels like a **premium Apple macOS / iOS product**: calm, spatial, glassy, smooth, and obsessively consistent, using **one uniform gradient palette taken from the reference image (`Nepal.jpg`)**.

**Stack this guide targets:** Laravel 12 · Vue 3 + Inertia.js (Breeze) · Tailwind CSS · Vite · MySQL · optional FastAPI analytics.
**Scope:** presentation layer only. No database, route, or business-logic changes are required.

---

## Table of Contents

1. [Design Principles](#1-design-principles)
2. [Reference Palette (from `Nepal.jpg`)](#2-reference-palette-from-nepaljpg)
3. [Design Tokens](#3-design-tokens)
4. [Typography](#4-typography)
5. [Materials, Elevation & Shape](#5-materials-elevation--shape)
6. [Motion & Animation System](#6-motion--animation-system)
7. [Layout System](#7-layout-system)
8. [Component Library](#8-component-library)
9. [Screen-by-Screen Specs](#9-screen-by-screen-specs)
10. [Real-Time Feedback & Systems Thinking](#10-real-time-feedback--systems-thinking)
11. [Accessibility, Performance & Quality Gates](#11-accessibility-performance--quality-gates)
12. [Implementation Plan (Agile Slices)](#12-implementation-plan-agile-slices)
13. [Definition of Done](#13-definition-of-done)

---

## 1. Design Principles

| Principle | What it means in NagaSync |
|---|---|
| **Clarity** | One primary action per screen. Plain Filipino/English labels. Status is always visible (Received → Being reviewed → Ready → Claimed). |
| **Deference** | Chrome recedes; content (requests, QR codes, prices, alerts) is the hero. Glass and gradients frame content, never compete with it. |
| **Depth** | Layered surfaces (canvas → card → sheet → popover) communicate hierarchy through blur, shadow and scale, not borders. |
| **Continuity** | Every state change animates. Nothing appears or disappears abruptly; elements move *from* where the user touched. |
| **User-centered** | Citizens get big touch targets, one-thumb reach, and forgiving flows. Staff get density, keyboard shortcuts and zero-click defaults. |
| **Uniformity** | One gradient family, one radius scale, one shadow scale, one motion curve. If a value isn't a token, it doesn't ship. |

---

## 2. Reference Palette (from `Nepal.jpg`)

The reference is a horizontal gradient from **coral → violet → electric blue**. Values below were **sampled directly from the image** at evenly spaced positions.

| Position | Hex | Role |
|---|---|---|
| 0 % | `#DD6161` | **Coral** — warm accent, highlights, hero glow |
| 10 % | `#CB606E` | transition |
| 20 % | `#B95F7C` | transition |
| 30 % | `#A75E8A` | **Orchid** — gradient mid-low |
| 40 % | `#945D98` | transition |
| 50 % | `#825CA6` | **Violet** — gradient midpoint, secondary brand |
| 60 % | `#6F5BB4` | transition |
| 70 % | `#5D5AC1` | **Indigo** — links, selected states |
| 80 % | `#4A59CF` | transition |
| 90 % | `#3858DD` | transition |
| 100 % | `#2657EB` | **Electric Blue** — primary actions, focus ring |

### Signature gradients

```css
--grad-brand:   linear-gradient(90deg,  #DD6161 0%, #A75E8A 30%, #825CA6 50%, #5D5AC1 70%, #2657EB 100%);
--grad-brand-d: linear-gradient(135deg, #DD6161 0%, #A75E8A 30%, #825CA6 50%, #5D5AC1 70%, #2657EB 100%);
--grad-cool:    linear-gradient(135deg, #825CA6 0%, #2657EB 100%);   /* primary buttons */
--grad-warm:    linear-gradient(135deg, #DD6161 0%, #825CA6 100%);   /* hero accents    */
```

> **Rule:** the full coral→blue gradient is for **hero surfaces, the app mark, progress/active indicators and the Command Center header only**. Everyday controls use the **cool** half (violet → blue). Never place the full gradient behind body text.

### Neutrals (violet-tinted so they harmonise with the gradient)

| Token | Light | Dark |
|---|---|---|
| `canvas` | `#F5F5FA` | `#0E0E16` |
| `surface` | `#FFFFFF` | `#16161F` |
| `surface-2` | `#F0F0F7` | `#1D1D29` |
| `line` | `rgba(30,30,60,.08)` | `rgba(255,255,255,.08)` |
| `ink` (text) | `#16162A` | `#F4F4FB` |
| `ink-2` (secondary) | `#5B5B78` | `#A9A9C4` |
| `ink-3` (tertiary) | `#8C8CA8` | `#74748F` |

### Semantic colors (kept **distinct** from the coral brand accent)

| Meaning | Hex | Notes |
|---|---|---|
| Success / Approved / Claimed | `#2FB57A` | always paired with a check icon |
| Warning / Pending / Being reviewed | `#E8A33D` | always paired with a clock icon |
| Danger / Emergency / Rejected | `#D92D43` | deeper than the brand coral so alerts are never confused with decoration; always paired with an icon + label |
| Info | `#2657EB` | same as primary blue |

### Contrast notes (checked)

- White on `#2657EB` ≈ **5.8:1** ✅ (all text sizes)
- White on `#825CA6` ≈ **5.2:1** ✅
- White on `#DD6161` ≈ **3.5:1** ⚠️ large/bold text (≥ 18.5 px bold) only. For small coral text on white use **coral-700 `#B84545`** (≈ 5.3:1).

---

## 3. Design Tokens

Create **`resources/css/tokens.css`** and import it first in `app.css`. All components consume tokens, never raw hex.

```css
:root {
  /* Brand */
  --coral:   #DD6161;  --coral-700: #B84545;
  --orchid:  #A75E8A;
  --violet:  #825CA6;
  --indigo:  #5D5AC1;
  --blue:    #2657EB;  --blue-600:  #1F47C4;

  /* Neutrals (light) */
  --canvas:    #F5F5FA;
  --surface:   #FFFFFF;
  --surface-2: #F0F0F7;
  --line:      rgba(30, 30, 60, .08);
  --ink:       #16162A;
  --ink-2:     #5B5B78;
  --ink-3:     #8C8CA8;

  /* Semantic */
  --success: #2FB57A;
  --warning: #E8A33D;
  --danger:  #D92D43;

  /* Glass */
  --glass-bg:     rgba(255, 255, 255, .62);
  --glass-border: rgba(255, 255, 255, .55);
  --glass-blur:   saturate(180%) blur(24px);

  /* Radius */
  --r-xs: 8px;  --r-sm: 12px;  --r-md: 16px;  --r-lg: 22px;  --r-xl: 28px;  --r-pill: 999px;

  /* Elevation */
  --sh-1: 0 1px 2px rgba(22,22,42,.06), 0 1px 1px rgba(22,22,42,.04);
  --sh-2: 0 4px 12px rgba(22,22,42,.08), 0 1px 3px rgba(22,22,42,.05);
  --sh-3: 0 12px 32px rgba(22,22,42,.12), 0 2px 6px rgba(22,22,42,.06);
  --sh-4: 0 24px 64px rgba(38,87,235,.18), 0 4px 12px rgba(22,22,42,.08);  /* sheets, modals */

  /* Motion */
  --ease-out:    cubic-bezier(.22, 1, .36, 1);       /* default: smooth decelerate */
  --ease-spring: cubic-bezier(.34, 1.56, .64, 1);    /* playful overshoot */
  --ease-in-out: cubic-bezier(.65, 0, .35, 1);
  --t-fast: 140ms;  --t-base: 240ms;  --t-slow: 420ms;  --t-hero: 700ms;

  /* Spacing is an 4-px grid: use Tailwind's scale (1 = 4px). */
}

.dark {
  --canvas: #0E0E16;  --surface: #16161F;  --surface-2: #1D1D29;
  --line: rgba(255,255,255,.08);
  --ink: #F4F4FB;  --ink-2: #A9A9C4;  --ink-3: #74748F;
  --glass-bg: rgba(28, 28, 42, .58);
  --glass-border: rgba(255, 255, 255, .10);
}
```

### Tailwind mapping — `tailwind.config.js` (Tailwind 3.x)

> If the project is on Tailwind 4, move the same values into an `@theme { … }` block in CSS.

```js
import defaultTheme from 'tailwindcss/defaultTheme';

export default {
  darkMode: 'class',
  content: ['./resources/**/*.{vue,js,blade.php}'],
  theme: {
    extend: {
      colors: {
        canvas: 'var(--canvas)', surface: 'var(--surface)', 'surface-2': 'var(--surface-2)',
        ink: { DEFAULT: 'var(--ink)', 2: 'var(--ink-2)', 3: 'var(--ink-3)' },
        brand: { coral: '#DD6161', orchid: '#A75E8A', violet: '#825CA6', indigo: '#5D5AC1', blue: '#2657EB' },
        success: 'var(--success)', warning: 'var(--warning)', danger: 'var(--danger)',
      },
      fontFamily: {
        sans: ['Inter var', 'SF Pro Display', '-apple-system', 'BlinkMacSystemFont', ...defaultTheme.fontFamily.sans],
      },
      borderRadius: { xs: '8px', sm: '12px', md: '16px', lg: '22px', xl: '28px' },
      boxShadow: { 1: 'var(--sh-1)', 2: 'var(--sh-2)', 3: 'var(--sh-3)', 4: 'var(--sh-4)' },
      backgroundImage: {
        'grad-brand': 'var(--grad-brand-d)', 'grad-cool': 'var(--grad-cool)', 'grad-warm': 'var(--grad-warm)',
      },
      transitionTimingFunction: { out: 'var(--ease-out)', spring: 'var(--ease-spring)' },
      transitionDuration: { fast: '140ms', base: '240ms', slow: '420ms' },
      keyframes: {
        'fade-up':  { from: { opacity: 0, transform: 'translateY(8px)' }, to: { opacity: 1, transform: 'none' } },
        'scale-in': { from: { opacity: 0, transform: 'scale(.96)' },      to: { opacity: 1, transform: 'none' } },
        shimmer:    { '100%': { transform: 'translateX(100%)' } },
        'pulse-ring': { '0%': { transform: 'scale(.9)', opacity: .7 }, '100%': { transform: 'scale(1.8)', opacity: 0 } },
      },
      animation: {
        'fade-up': 'fade-up var(--t-slow) var(--ease-out) both',
        'scale-in': 'scale-in var(--t-base) var(--ease-out) both',
        shimmer: 'shimmer 1.6s infinite',
        'pulse-ring': 'pulse-ring 1.8s var(--ease-out) infinite',
      },
    },
  },
};
```

> **Known issue from the previous dashboard pass:** custom CSS blocks in `app.css` were not being applied (no canvas background, no notch, carousel overflow). **Rule going forward: build with Tailwind utilities + the tokens above. Keep `app.css` limited to tokens, `@layer base`, and the few reusable `@layer components` classes listed in §8.**

---

## 4. Typography

- **Family:** `Inter` (variable) with `SF Pro Display / -apple-system` first in the stack so Apple devices get native rendering. Install: `npm i @fontsource-variable/inter` and import in `app.js`.
- **Smoothing & features:** `-webkit-font-smoothing: antialiased; font-feature-settings: "cv11","ss01"; letter-spacing: -0.011em;`
- **Numbers:** `tabular-nums` on **every** peso amount, KPI, tracking number and price so columns never jitter during live updates.

| Role | Size / Line | Weight | Tracking |
|---|---|---|---|
| Display (hero) | 40 / 44 (desktop) · 32 / 36 (mobile) | 700 | −0.03em |
| Title 1 | 28 / 34 | 650 | −0.022em |
| Title 2 | 22 / 28 | 600 | −0.018em |
| Headline | 17 / 24 | 600 | −0.011em |
| Body | 15 / 22 | 400 | −0.006em |
| Callout / Label | 13 / 18 | 500 | 0 |
| Caption | 12 / 16 | 500 | +0.01em (uppercase overlines: +0.06em) |

---

## 5. Materials, Elevation & Shape

**Four surface levels** (macOS "vibrancy" model):

| Level | Use | Style |
|---|---|---|
| **0 Canvas** | Page background | `--canvas` + soft mesh gradient (below) |
| **1 Card** | Panels, list groups | `bg-surface rounded-lg shadow-1 ring-1 ring-[var(--line)]` |
| **2 Glass** | Sidebar, top bar, dock, tab bar | `backdrop-blur` glass tokens + 1 px inner highlight border |
| **3 Sheet / Popover** | Modals, document-request popup, menus | glass + `shadow-4`, `rounded-xl`, scrim `rgba(14,14,22,.35)` + blur 6 px |

**Canvas mesh background** (subtle, fixed, no scroll cost):

```css
body {
  background:
    radial-gradient(60rem 40rem at 8% -10%,  rgba(221, 97, 97, .14), transparent 60%),
    radial-gradient(55rem 40rem at 95% 0%,   rgba(38, 87, 235, .14), transparent 60%),
    radial-gradient(50rem 40rem at 50% 110%, rgba(130, 92, 166, .12), transparent 60%),
    var(--canvas);
  background-attachment: fixed;
}
```

**Shape rules:** continuous corners (`rounded-lg`/`xl`), cards nest with **radius − padding** logic (inner radius = outer radius − gap). Hairline borders only (`1px` at 8 % alpha). Icons: **Lucide**, 1.75 stroke, 20 px default — already installed (`lucide-vue-next`).

---

## 6. Motion & Animation System

**One curve, four durations.** Default `var(--ease-out)` at `--t-base` (240 ms). Use spring only for confirmations and sheets.

| Interaction | Behaviour |
|---|---|
| **Press** | `active:scale-[.98]`, 140 ms; buttons also darken 4 % |
| **Hover (pointer)** | Cards lift `translateY(-2px)` + shadow 1 → 3; icon buttons get a soft `surface-2` pill |
| **Page transition** | Outgoing fades/translates −6 px (140 ms), incoming `fade-up` 8 px (320 ms). Wrap `<slot />` in the layout with `<Transition mode="out-in">` keyed by `$page.component`. Progressive-enhance with the View Transitions API where available. |
| **Sheet / popup** | Scale from .96 + fade, origin = the trigger element; scrim fades in; backdrop content scales to .985 (macOS sheet feel). Close on `Esc` and outside click. |
| **List entrance** | Staggered `fade-up`, 40 ms per item, **max 8 items** (beyond that, no stagger). |
| **Numbers** | KPI values **tween** (count-up 600 ms, ease-out) when data refreshes — never snap. |
| **Tabs / segmented control** | A single gradient "thumb" slides between options (transform only). |
| **Skeletons** | Shimmer sweep (`animate-shimmer`) instead of spinners for content areas; spinners only inside buttons. |
| **Status stepper** | Completed steps fill with `--grad-cool`; the active step has a soft `pulse-ring`. |
| **Success** | Check-mark path draws (stroke-dashoffset, 420 ms) + gentle spring scale; optional `navigator.vibrate(10)`. |
| **Panic button** | Press-and-hold **1.5 s** with a radial progress ring; release early cancels with a shake. Prevents accidental alerts. |

### Rules

1. **Animate only `transform` and `opacity`** (GPU-friendly). Never animate `width/height/top/left`.
2. Total concurrent animations per view ≤ 6.
3. **`prefers-reduced-motion`**: replace movement with a 120 ms opacity fade; disable parallax, pulse and stagger.

```css
@media (prefers-reduced-motion: reduce) {
  *, *::before, *::after { animation-duration: .01ms !important; animation-iteration-count: 1 !important;
                            transition-duration: .01ms !important; scroll-behavior: auto !important; }
}
```

4. Optional library: `@vueuse/motion` or `motion-v` for springs/gestures. Keep it to **one** animation library.

---

## 7. Layout System

### Grid & spacing
- **4 px base grid.** Component padding: 12 / 16 / 20 / 24. Section gap: 24 (mobile) / 32 (desktop).
- Content max-width: **1200 px** (citizen), **fluid with 1440 px cap** (staff).
- Breakpoints: `sm 640 · md 768 · lg 1024 · xl 1280`.

### Citizen shell (light, simple)

```
Mobile (< 768)                         Desktop (≥ 1024)
┌───────────────────────┐              ┌────────┬──────────────────────────────┐
│ Large title   [avatar]│              │ ◉ Logo │  Search ⌘K          🔔  [me] │
│                       │              │ Home   ├──────────────────────────────┤
│   Hero gradient card  │              │ Services│  Hero gradient card          │
│   Quick actions (4)   │              │ Activity│  Quick actions │ Live status │
│   Cards …             │              │ Market  │  Cards grid (12-col)         │
│                       │              │ Polls   │                              │
├───────────────────────┤              │ Explore │                              │
│ ⌂  ▦  ◔  ◈  ☰  (glass)│              └────────┴──────────────────────────────┘
└───────────────────────┘
```
- **Mobile:** floating **glass tab bar** (5 items max, safe-area aware), large collapsing title, bottom sheets instead of full pages.
- **Desktop:** **glass sidebar** (240 px, collapsible to 72 px icon rail with the existing notch indicator), top bar with search/⌘K and notifications.
- **Panic button** is always reachable: persistent FAB (bottom-right) on citizen screens.

### Staff "Command Frame" (Admin · City Hall Clerk · Barangay Staff · Treasurer · MDRRMO)

```
┌──────────────────────────────────────────────────────────────────┐
│ ● ● ●  NagaSync · Command Center        ⌘K Search   ◉ Live  [me] │ ← glass title bar w/ brand gradient hairline
├────────────┬─────────────────────────────────────────────────────┤
│ Sidebar    │  Page header + segmented filters + primary action   │
│ grouped:   │  ┌─────┐ ┌─────┐ ┌─────┐ ┌─────┐  KPI row           │
│ Services   │  └─────┘ └─────┘ └─────┘ └─────┘                    │
│ Operations │  ┌───────────────┐ ┌─────────────────────────────┐  │
│ Admin      │  │ Table / queue │ │ Inspector panel (slide-in)  │  │
│            │  └───────────────┘ └─────────────────────────────┘  │
└────────────┴─────────────────────────────────────────────────────┘
```
- Role-aware landing: **Clerk → Counter**, **Barangay staff → Barangay Desk**, **Admin → Command Center**, **Treasury → Collections**, **MDRRMO → Dispatch**.
- **Master–detail** pattern: selecting a row opens an **inspector** (right side panel) rather than navigating away.
- **Keyboard-first:** `⌘K / Ctrl+K` command palette, `J/K` row navigation, `Enter` open, `A` approve, `R` reject (with confirm), `/` focus search.
- Do **not** show untracked KPIs (e.g. citizen satisfaction, uptime) — only metrics the system actually records.

---

## 8. Component Library

Build once in `resources/js/Components/UI/`, reuse everywhere. Every component supports light/dark, focus-visible, disabled, loading and reduced-motion.

| Component | Key spec |
|---|---|
| `AppShell.vue` / `CommandFrame.vue` | Layouts described above; hold the page `<Transition>`. |
| `GlassPanel.vue` | Glass level-2 surface (props: `blur`, `elevated`). |
| `Card.vue` | Level-1 surface; `interactive` prop adds hover-lift + press. |
| `Button.vue` | Variants: `primary` (grad-cool, white text, `shadow-2`, inner top highlight), `secondary` (surface-2), `ghost`, `danger`. Sizes 36 / 44 / 52 px (**44 min on touch**). Loading = inline spinner, width locked. |
| `IconButton.vue` | 40 px circle, hover pill, tooltip. |
| `Input.vue` / `Select.vue` / `FileDrop.vue` | 44 px height, `rounded-sm`, 1 px line → 2 px blue focus ring with 4 px soft glow (`ring-4 ring-brand-blue/15`). Floating labels. `FileDrop` shows previews, progress, and a verified/missing badge per requirement. |
| `Sheet.vue` | Bottom sheet (mobile) / centered modal (desktop), drag-to-dismiss, focus trap. Used for the **Document Request popup**. |
| `Segmented.vue` | Sliding gradient thumb. |
| `StatusBadge.vue` | Pill, tinted bg + icon + label (never color alone). |
| `Stepper.vue` | Request-progress tracker (Received → Being reviewed → Ready → Claimed) with animated fill. |
| `KpiCard.vue` | Label, tweened number (`tabular-nums`), delta chip, sparkline, optional gauge ring. |
| `Sparkline.vue` / `Gauge.vue` | SVG, stroke uses `--grad-cool`; draw-in animation on mount. |
| `DataTable.vue` | Sticky glass header, 52 px rows, row hover `surface-2`, selected row gets a left gradient bar; skeleton rows while loading. |
| `CommandPalette.vue` | ⌘K; fuzzy search over routes, requests (by tracking no.), residents. |
| `Toast.vue` | Top-center glass pill, slides down, auto-dismiss 4 s, pause on hover. |
| `Skeleton.vue` | Shimmer blocks matching final layout (zero layout shift). |
| `EmptyState.vue` | Gradient line-icon, one-line explanation, one primary action. |
| `PanicButton.vue` | Hold-to-activate ring, GPS acquisition state, confirmation sheet with live "Help is on the way" status. |
| `QRCard.vue` | Large white card on gradient backdrop, brightness hint, tap-to-enlarge, copy tracking no. |

`@layer components` allowance in `app.css` (the only custom CSS besides tokens): `.glass`, `.focus-ring`, `.tabular`, `.scrollbar-hidden`.

---

## 9. Screen-by-Screen Specs

### 9.1 Welcome / Landing (`/`)
- Full-bleed **brand gradient hero** (coral→violet→blue) with slow-moving blurred orbs (transform-only, 30 s loop), NagaSync mark, one-line value proposition, **two CTAs**: *Get started* (white button) and *Explore Naga* (glass button → public directory).
- Below: glass feature cards (Documents, Payments, Market Watch, Emergency, Polls) with staggered reveal on scroll (`IntersectionObserver`).

### 9.2 Auth (Login / Register / Verify)
- Centered **glass card** (max 420 px) on canvas mesh; floating labels; password strength meter; privacy-consent checkbox with a "Read notice" sheet instead of a separate page; success check animation before redirect.

### 9.3 Citizen Dashboard
- Hero gradient greeting card with live status chip (e.g. "1 request ready to claim").
- Quick-action grid (Request document · Pay · Market · Report/Panic) — 2×2 on mobile with icon tiles on gradient.
- Metric cards + gauges; **Cabinet-folder carousel** contained to its parent (`overflow-x-auto snap-x`, fixed card widths — fixes the 320 px overflow found earlier).
- Pull-to-refresh feel on mobile (rubber-band + shimmer).

### 9.4 Services
- Searchable, grouped list (Barangay · City Hall) as large tappable rows with icon tile, description, requirement count and chevron.
- **Selecting a service opens the Document Request as a Sheet (popup)** — no page redirect. Origin animation from the tapped row.

### 9.5 Document Request (Sheet, multi-step)
1. **Choose / confirm document** → 2. **Requirements** (each with `FileDrop`, status badge, helper text; linked barangay prerequisites shown as chips with a "Request this first" shortcut) → 3. **Review** (summary + fee preview where applicable) → 4. **Submitted** (check animation, tracking number, QR preview).
- Persistent progress dots; "Save draft" so partial uploads aren't lost; inline validation, never blocking alerts.

### 9.6 Activity — "Cabinet Folder Files" tracker
- Each request is a **folder card** (tab, document type, tracking no., status badge, mini stepper). Filter chips: All · In progress · Ready · Claimed · Rejected. Tapping expands the folder into the detail sheet: full stepper timeline, requirements checklist (verified / needs resubmission with staff remarks), **QR code**, amount due at the counter, download PDF when released.
- Folder open/close uses a hinge-like `rotateX` + fade (transform/opacity only).

### 9.7 QR Verification Page (public)
- Immediate, high-contrast result card: ✅ Valid / ⚠️ Revoked / ❌ Tampered with large status icon, document details, issued date, and issuing office. Subtle success pulse; no animation on failure except a single shake.

### 9.8 Payments
- Clean fee breakdown list (barangay fees collected at the barangay; City Hall fees at the counter), total in Title-1 `tabular-nums`, method selector as large selectable cards, secure-checkout hand-off with a calm full-screen progress state, receipt sheet afterwards.

### 9.9 Emergency
- Large central **PanicButton** (coral→danger ring, `pulse-ring` idle halo), hold 1.5 s. After activation: live map/coordinates card, status chain **Active → Dispatched → Resolved**, call-responder fallback button. Strong reduced-motion fallback (static ring + text countdown).

### 9.10 E-Market Watch
- Category segmented control, price cards with **sparkline**, SRP comparison chip, "Unusually high" anomaly badge (warning), last-updated timestamp with live dot. Smooth tween when analytics refresh; graceful "Analytics offline — showing last data" banner (no red error wall).

### 9.11 E-Voting / Polls
- One poll per card; options as large radio cards; confirmation sheet ("One vote per resident — this can't be changed"); results as animated gradient bars after voting; participation count live.

### 9.12 Public Directory / Explore
- Search + category chips, masonry-ish glass listing cards, map toggle, submission form as a Sheet, moderation status visible to owners.

### 9.13 Staff — Command Center (Admin)
- Glass title bar with **Live** indicator, KPI row (transaction speed, treasury collections, open complaints, active emergencies), operations overview (emergencies · payments · market alerts), analytics panel, activity feed. 10 s refresh with tweened numbers and a subtle row-flash on new data.

### 9.14 Staff — Counter / Barangay Desk / Treasury / Dispatch
- **Counter:** scan-or-type tracking number field is auto-focused; verified QR result expands a master–detail inspector with requirements, linked barangay documents, computed fee, **Confirm & Release** primary action; keyboard shortcuts displayed in a footer hint bar.
- **Barangay Desk:** queue table with SLA chips, one-click verify of each requirement, PDF certificate download for released documents.
- **Treasury:** collections ledger with daily totals, export, reconciliation badges.
- **Dispatch:** alert list sorted by recency with pulsing active rows and one-tap status change.

---

## 10. Real-Time Feedback & Systems Thinking

Treat the UI as one connected system, not isolated pages.

```
Citizen action ──► Request/Payment/Alert event ──► Staff queue ──► Status change
      ▲                                                                  │
      └────────── live status, toast, stepper animation ◄────────────────┘
                                   │
                       Command Center KPIs (feedback loop for policy decisions)
```

- **Single source of truth for status:** one `StatusBadge` + `Stepper` mapping shared by citizen, staff and admin so the same state looks identical everywhere.
- **Feedback loops:** every user action gets (1) instant optimistic UI, (2) confirmation motion, (3) a persistent record in Activity.
- **Live data:** keep the existing polling (10 s) and upgrade to Reverb/WebSockets later without touching components — expose data through composables (`useLiveMetric(url, interval)`), which return tweened refs.
- **UX telemetry (privacy-safe, aggregate only):** time-to-submit per document type, drop-off per step, panic hold-cancel rate, counter handling time. Review at each sprint demo to drive the next iteration.
- **Cross-functional review:** each slice is reviewed by design (visual QA vs. tokens), engineering (tests, perf), and an operations voice (a clerk/barangay staff member or MDRRMO contact) before merge.

---

## 11. Accessibility, Performance & Quality Gates

**Accessibility (WCAG 2.2 AA)**
- Contrast per §2; never rely on color alone (icon + label on every status).
- Visible `:focus-visible` ring (2 px blue + glow) on all interactive elements.
- Touch targets ≥ 44 × 44 px; forms with associated labels and `aria-live` error regions.
- Sheets: focus trap, `aria-modal`, return focus to trigger, `Esc` closes.
- Respect `prefers-reduced-motion`, `prefers-color-scheme`, `prefers-contrast`.
- Filipino and English strings via a single i18n map; avoid text baked into images.

**Performance budgets**
- LCP < 2.5 s on a mid-range Android over 4G; CLS < 0.05; INP < 200 ms.
- `backdrop-filter` only on **≤ 3 simultaneous layers**; fall back to solid `surface` when `@supports not (backdrop-filter: blur(1px))` or on low-power devices.
- Lazy-load heavy pages/components (`defineAsyncComponent`, Inertia lazy props); self-host fonts with `font-display: swap`; WebP/AVIF images with explicit dimensions.
- Bundle: route-level code splitting; monitor with `npx vite-bundle-visualizer`.

**Testing**
- Keep the existing PHPUnit suite green (`withoutVite()` in the base TestCase).
- Add **Playwright** visual + a11y checks (`@axe-core/playwright`) for: Welcome, Login, Dashboard, Services sheet, Activity, Counter, Command Center — at 320 / 390 / 768 / 1280 px, light + dark.
- Install browsers once: `npx playwright install chromium`.

---

## 12. Implementation Plan (Agile Slices)

Ship in small, demoable slices; each ends with a review and a feedback note.

| Slice | Deliverable | Demo / acceptance |
|---|---|---|
| **UX-0 Foundations** | `tokens.css`, Tailwind mapping, Inter font, canvas mesh, dark-mode class, reduced-motion rules | Style-guide page `/dev/ui` rendering every token and component state |
| **UX-1 Core components** | Button, Card, GlassPanel, Input, FileDrop, Sheet, Badge, Stepper, Skeleton, Toast | Storybook-style gallery passes a11y + visual checks |
| **UX-2 Shells & navigation** | `AppShell` (citizen), `CommandFrame` (staff), page transitions, command palette | All routes inherit new shells; no layout shift |
| **UX-3 Public & auth** | Welcome, Login, Register, QR verify, Explore | Lighthouse ≥ 90 perf/a11y on mobile |
| **UX-4 Citizen core** | Dashboard, Services + Document Request sheet, Activity "Cabinet Folder" tracker | Task-based usability test: "request a Barangay Clearance in < 90 s" |
| **UX-5 Money & safety** | Payments, Emergency (hold-to-activate), receipts | Panic hold/cancel tested on real phones |
| **UX-6 Insight modules** | Market Watch, Polls | Tweens + sparklines smooth at 60 fps |
| **UX-7 Staff screens** | Command Center, Counter, Barangay Desk, Treasury, Dispatch, Admin | Clerk completes a counter release with keyboard only |
| **UX-8 Polish** | Micro-interactions, empty/error states, copy pass, dark-mode audit, perf pass | Full Playwright matrix green |

**Suggested commands**

```bash
cd nagasync-app
npm i @fontsource-variable/inter @vueuse/core @vueuse/motion
npm i -D @axe-core/playwright @playwright/test
npx playwright install chromium

npm run dev                 # Vite
php artisan test            # keep green after every slice
```

**Git hygiene:** work on a feature branch per slice (`ux/foundations`, `ux/shells`, …); commit tokens before components so the diff is reviewable. Commit the current uncommitted work first so the redesign is cleanly revertible.

---

## 13. Definition of Done (per slice)

- [ ] Uses **only tokens** (no raw hex, no ad-hoc shadows/radii/durations).
- [ ] Gradient palette matches the reference (`#DD6161 → #825CA6 → #2657EB`) and the "full gradient only on heroes" rule.
- [ ] Light **and** dark verified; 320 px → 1440 px verified, no horizontal overflow.
- [ ] Motion uses `transform`/`opacity` only; `prefers-reduced-motion` tested.
- [ ] Keyboard path complete; focus visible; screen-reader labels present.
- [ ] Loading (skeleton), empty, error and success states all designed.
- [ ] PHPUnit green; Playwright visual + axe checks green; Lighthouse budgets met.
- [ ] Reviewed by design, engineering and one operations stakeholder; feedback logged for the next slice.

---

*Palette source: `Nepal.jpg` (horizontal gradient, sampled at 10 % intervals). To re-skin later, change only the brand values in `tokens.css` — nothing else should need editing.*
