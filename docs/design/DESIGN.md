---
name: "PT Kent Coldstorage Jakarta"
description: "Light logistics workspace for Home, operations, master data, reports, settings, and login."
colors:
  primary: "#064635"
  primary-ink: "#04392b"
  selected: "#e7f3ec"
  canvas: "#f6f7fa"
  panel: "#ffffff"
  ink: "#20212a"
  muted: "#667085"
  line: "#e7e8ef"
  sidebar: "#f0f1f5"
  navigation-text: "#505465"
  navigation-hover: "#e8e9f0"
  field: "#f8f9fb"
  attention: "#f5faf7"
typography:
  headline:
    fontFamily: "Plus Jakarta Sans, ui-sans-serif, system-ui, sans-serif"
    fontSize: "2rem"
    fontWeight: 700
    lineHeight: 1.2
    letterSpacing: "-0.035em"
  metric:
    fontFamily: "Plus Jakarta Sans, ui-sans-serif, system-ui, sans-serif"
    fontSize: "1.75rem"
    fontWeight: 600
    lineHeight: 1.3
    letterSpacing: "-0.035em"
  title:
    fontFamily: "Plus Jakarta Sans, ui-sans-serif, system-ui, sans-serif"
    fontSize: "0.875rem"
    fontWeight: 600
    lineHeight: 1.5
  body:
    fontFamily: "Plus Jakarta Sans, ui-sans-serif, system-ui, sans-serif"
    fontSize: "0.8125rem"
    fontWeight: 400
    lineHeight: 1.6
  label:
    fontFamily: "Plus Jakarta Sans, ui-sans-serif, system-ui, sans-serif"
    fontSize: "0.75rem"
    fontWeight: 500
    lineHeight: 1.5
  caption:
    fontFamily: "Plus Jakarta Sans, ui-sans-serif, system-ui, sans-serif"
    fontSize: "0.6875rem"
    lineHeight: 1.5
rounded:
  control: "0.5rem"
  navigation: "0.625rem"
  segmented: "0.75rem"
  panel: "1rem"
spacing:
  inset: "0.25rem"
  small: "0.5rem"
  control-gap: "0.625rem"
  compact: "0.75rem"
  base: "1rem"
  stat: "1.125rem"
  panel: "1.25rem"
  section: "1.5rem"
  wide: "2rem"
components:
  period-selected:
    backgroundColor: "{colors.primary}"
    textColor: "{colors.panel}"
    rounded: "{rounded.control}"
    padding: "0.5rem 0.75rem"
  period-idle:
    backgroundColor: "transparent"
    textColor: "{colors.navigation-text}"
    rounded: "{rounded.control}"
    padding: "0.5rem 0.75rem"
  search:
    backgroundColor: "{colors.field}"
    rounded: "{rounded.navigation}"
  navigation-active:
    backgroundColor: "{colors.selected}"
    textColor: "{colors.primary-ink}"
    rounded: "{rounded.navigation}"
    padding: "0.5rem"
  panel:
    backgroundColor: "{colors.panel}"
    textColor: "{colors.ink}"
    rounded: "{rounded.panel}"
    padding: "{spacing.panel}"
  statistic:
    backgroundColor: "transparent"
    padding: "{spacing.stat}"
  attention-panel:
    backgroundColor: "{colors.attention}"
    rounded: "{rounded.panel}"
    padding: "{spacing.panel}"
---

> **Acuan UI berikutnya (15 Oktober 2026):** pengguna memilih **Silverline + Outfit / Inter** dengan komponen rounded dan semi-pill. Pedoman target berada di [DESIGN_SYSTEM.md](DESIGN_SYSTEM.md); token dan pola CSS aplikasi berada di [tokens.css](../../resources/css/wms/tokens.css) dan [silverline.css](../../resources/css/wms/silverline.css). Dokumen di bawah mencatat tampilan yang sudah diimplementasikan sebelum penyelarasan tersebut.


# Design System: PT Kent Coldstorage Jakarta

## Overview

**Creative North Star: "Light logistics workspace"**

The implemented Home and shared shell follow the user's logistics dashboard video: cool light surfaces, a restrained logo-green accent, compact operational facts, and a slim collapsible navigation rail. Fine borders and clear typography carry the hierarchy.

The original Home and shared header/sidebar design now also supplies the visual vocabulary for transaction forms, master data, reports, settings, and login. Preserve the existing company logo and Indonesian interface; the design must retain the distinction between period-based activity and current stock snapshots.

**Key Characteristics:**

- Cool canvas, white panels, green selection.
- Compact sans-serif labels and tabular operational numbers.
- Flat panels with fine borders and rounded outer corners.
- Native collapsible rail on desktop and drawer on smaller screens.

## Colors

The palette combines a logo-green identity with cool neutrals; operational status colors keep their existing semantic meaning.

### Primary

- **PT Kent Green** (`primary`): selected period buttons, keyboard outlines, caret, and primary visual identity.
- **Deep Green Ink** (`primary-ink`): active navigation labels/icons and the current breadcrumb.
- **Selected Lavender** (`selected`): the active navigation surface.

### Neutral

- **Cool Canvas** (`canvas`): the panel workspace behind Home content.
- **Panel White** (`panel`): cards, header, period-control container, and logo backing.
- **Operational Ink** (`ink`): headings and primary information.
- **Muted Slate** (`muted`): subtitles and explanatory text.
- **Fine Divider** (`line`): panel outlines, summary cell dividers, and shell boundaries.
- **Rail Grey** (`sidebar`): sidebar and sidebar header.
- **Navigation Slate** (`navigation-text`) and **Navigation Hover** (`navigation-hover`): idle navigation text and hover feedback.
- **Field Mist** (`field`): global search surface and Home table headers.
- **Attention Wash** (`attention`): the softly tinted attention container.

Filament retains Emerald success, Amber warning, Red danger, Cyan info, and Slate neutral scales. Chart series and status indicators may use those semantic colors; they are not additional brand accents.

**The Meaning Before Accent Rule.** Keep status and chart-series distinctions meaningful; green identifies selection and the workspace rather than replacing every operational color.

## Typography

**Display and Body Font:** Plus Jakarta Sans, with the native sans-serif fallback stack.

The same family serves headings, controls, and data. Weight and size establish hierarchy without a separate display face. All shell descendants use tabular numerals; existing operational identifiers can retain their monospaced treatment.

### Hierarchy

- **Headline:** the Home title; the frontmatter desktop size becomes (1.75rem) below (768px).
- **Metric:** summary values; the frontmatter desktop size becomes (1.5rem) below (768px).
- **Title:** card/table headings. The analytics group heading is (1rem), weight (600), line-height (1.5).
- **Body:** explanatory copy. Navigation shares the compact size but uses line-height (1.45).
- **Label:** summary labels; period controls use this size with weight (600).
- **Caption:** metric descriptions and compact shell metadata.

**The Comparable Numbers Rule.** Use tabular numerals for operational values so scanning and comparison remain stable.

## Layout

The shared panel fills the available content width. Desktop navigation uses a compact rail (4.5rem) or expanded sidebar (15rem); Filament owns its persistence, groups, dropdowns, and role filtering. The header is (4rem) high.

Content gutters are (1rem) below (768px), (1.25rem) from (768px), and (2rem) from (1024px). Home separates content groups by the `section` spacing token. Card headers use vertical `stat` and horizontal `panel` spacing; card bodies use `panel` spacing, with horizontal `base` spacing below (768px).

Home summary cells form two columns below (1024px), four above it. Analysis panels stack at small widths, use two columns from (768px), and allow a three-column primary grid from (1280px), where goods flow spans two columns. Attention content uses one, two, then four columns at the small, (1024px), and (1280px) ranges. These are Home compositions, not mandatory layouts for every future page.

Below (1024px), navigation becomes a drawer of width `min(20rem, 85vw)` and the clock is hidden. Below (768px), the period filter moves to its own row and user-menu text/chevron hide while the trigger remains available. Navigation targets retain a minimum height (2.75rem). Home tables scroll inside their container with a minimum table width (36rem); they must not widen the viewport.

## Elevation & Depth

Home panels, summary cells, period controls, sidebar, and header are flat with no box shadow. White surfaces against the cool canvas, fine borders, and the pale green attention wash distinguish regions. Inherited Filament overlay behavior remains native; the shared existing sticky table-action edge shadow is a functional scroll cue, not the resting Home card style.

**The Flat Panel Rule.** Use tonal surfaces and fine borders for resting Home panels; keep their shadows off.

Keyboard focus uses a green outline (2px) with an offset (3px), including the visible label for the hidden period radio. Reduced-motion preferences remove sidebar and main-container transitions.

## Shapes

Panels use the large outer radius; summary cells meet with square internal corners inside the rounded summary container. Navigation, logo backing, search, and user-menu triggers share the navigation radius. Period choices use the control radius inside a segmented container with an inset gap and padding. Borders are (1px) throughout the Home panel and shell boundaries.

## Components

### Period buttons

Compact text controls inside a white bordered segmented group. Selected options are green with white text; idle options are transparent with navigation-slate text. Each option has a minimum height (2.25rem), uses the native required radio state, and shows the shared keyboard outline. Keep selected and idle variants distinct; this pattern records Home's period filter rather than restyling all transaction actions.

### Search

The shared global-search input sits on the field surface with a fine border and the navigation radius. Use compact text and the existing inline magnifying-glass SVG. Retain native search semantics and the shared caret/focus treatment.

### Navigation

Idle labels/icons are muted. Hover uses the neutral navigation wash; the active item uses selected pale green with deep green text/icons and weight (600). Expanded labels can wrap. Compact groups remain native icon dropdowns, with native tooltips and persisted open state. The existing logo stays legible on its white backing.

### Cards / Containers

White, fine-bordered panels use the panel radius and no shadow. Headers use a compact semibold title and muted description. Charts inherit the container height; keep chart content flexible rather than fixing the entire page width.

### Summary cells

Cells share one bordered outer container. A small unfilled icon accompanies the label; a larger tabular metric leads the content, with a short description below. Internal dividers replace separate floating cards. Existing sparklines remain faint (opacity 0.25).

### Attention container

Use the light attention surface and its implemented pale green border (#d8e8df). Preserve semantic warning/error/success indicators and actionable rows. Row links maintain a minimum height (2.75rem); hover uses the existing light green wash (#edf5f0).

### Tables

Home tables share the rounded fine-border container, compact labels, pale header surface, and internal horizontal scrolling. Preserve native pagination and existing action behavior.

## Do's and Don'ts

### Do:

- **Do** use the recorded cool canvas, white surfaces, and green selection across Home and the shared shell.
- **Do** retain native Filament navigation state, role filtering, focus behavior, and responsive drawer controls.
- **Do** preserve tabular numbers and explain whether a value is a period result or a current snapshot.
- **Do** keep the original company logo on its white backing.
- **Do** allow dense data tables to scroll within their panel.

### Don't:

- **Don't** change transaction behavior, validation, or role permissions when extending these presentation patterns.
- **Don't** replace meaningful operational status colors with the brand accent.
- **Don't** add resting shadows to Home cards or replace the slim rail with a permanently wide dark sidebar.
- **Don't** treat synthesized sidecar tonal ramps as additional approved shipping colors.

<!-- Evidence: public/css/wms/admin-shell.css; app/Providers/Filament/AdminPanelProvider.php; app/Filament/Pages/Dashboard.php; resources/views/filament/pages/dashboard.blade.php. Sidecar tonal ramps are generated previews only; component snippets expand the implemented CSS and native Filament primitives without a framework runtime. -->

## Transaction and supporting pages — 15 October 2026

The authenticated layout adds `wms-workspace-screen` outside Home. Its scoped
stylesheet (`resources/css/wms/pages/workspace.css`) applies the same white
panels, fine borders, control sizes, typography, and green focus treatment to
resource tables, forms, report tabs, settings, and cage details. Home retains
its own composition; the existing Inbound-specific rules remain available.
Tables scroll within their containers rather than widening the viewport.

Outbound forms separate order information, additional services, and SKU lines.
Invoice forms separate identity, dates, financial summary, and status. All
eight master-data resources group fields into named sections without adding
state paths, so relative field dependencies and relationship repeaters retain
their original bindings. Sections stack on small screens; fields use two
columns from the medium breakpoint and Outbound SKU rows use three.

Pick List, picking confirmation, and gate-out use the same panel and table
surfaces. Number-entry labels have explicit input associations. The shared
scanner implementation, feedback, state transitions, and camera handling are
unchanged. Status colors retain their operational meaning.

Report and invoicing tabs use the shared selected treatment. Occupancy uses a
compiled responsive summary grid. Monthly billing preview has matching filter
controls, customer cards, and internally scrolling line-item tables. Settings
uses a consistent form action bar.

Login uses `resources/css/wms/pages/login.css`: the existing warehouse photo
and company identity on the left, a white login card on the light canvas on
the right. Below 960px, the form stands alone with its own visible company
logo and name. Authentication, remember-me, password visibility, validation,
and rate limiting remain Filament components. The photo URL stays runtime
generated through `asset()` to preserve deployment under `/cold-storage`.

## Outbound-specific compositions

`pages/outbound.css` extends the shared vocabulary only on pages carrying
`wms-outbound-screen`. Outbound Order keeps Pick List and Edit visible, with
print/delete in the secondary action menu. Pick List separates order context,
whole-order allocation counts, warnings, and the allocation table/cards. Counts
refer to allocation rows rather than unique cages. Long selection reasons
remain available in optional desktop columns and mobile cards.

Picking uses an explicit scan / quantity / optional remainder-weighing sequence.
Desktop places the active task beside its queue; mobile stacks the task before
queue cards. Blocked stock and invalid inputs remain visible with their original
messages. Driver queues show operational cage/SKU/location/quantity information
without customer identities. Gate-out uses the same composition and distinguishes
its pending queue from session history. Warehouse status colors keep their
semantic meaning, and every current scanner action remains available.


### Invoice — 2026-10-15

Scope `wms-invoice-screen` memakai token Home: kartu status pada daftar,
konteks pelanggan/bulan dan alur Draft–Terbit–Lunas pada edit, serta rincian
pratinjau desktop/mobile. Total dan lock disinkronkan lewat event Livewire;
form belum disimpan tetap dipertahankan. Ekspor memakai modal konsisten.
Dokumen PDF dan perhitungan billing tetap mengikuti implementasi sebelumnya.

### Laporan — 2026-10-15

Tujuh halaman memakai scope `wms-reports-screen`: navigasi tab dengan tab aktif
terlihat otomatis di layar sempit, kartu jumlah hasil dan cakupan data,
judul tabel, filter responsif, kondisi kosong, serta modal ekspor konsisten.
Angka mengikuti seluruh hasil filter/pencarian, termasuk halaman berikutnya.
Ringkasan Okupansi tetap global dan diberi label eksplisit. Tabel lebar dapat
digeser horizontal di dalam panel; format PDF dan rumus data tidak berubah.

### Pengaturan — 2026-10-15

Scope `wms-settings-screen` mengelompokkan enam section ke empat tab native
Filament tanpa menambah state path: Perusahaan, Cetak Dokumen, Penomoran,
dan PPN. Panel memakai token Home; margin tersusun dua kolom di mobile dan
empat di desktop. Footer simpan sticky menampilkan dirty state dan proses
simpan. Tab aktif dipertahankan di URL serta digeser ke area terlihat.
Textarea alamat memakai binding Livewire langsung agar stabil saat hidden,
validasi, dan reload; fungsi upload logo serta penyimpanan tetap native.

### Master Data — 2026-10-16

Delapan resource memakai scope `wms-master-screen` pada daftar/tambah/edit.
View daftar bersama mempertahankan hook native dan menambah navigasi sesuai
hak akses serta panel jumlah hasil/cakupan data. Kode diperjelas, angka rata
kanan, nama panjang membungkus; detail tambahan tetap tersedia melalui Kolom.
Ubah terlihat langsung, sementara cetak/hapus berada pada menu bernama aksesibel.
Modal impor dan generate memakai header/footer sticky dengan deskripsi efek
proses. Binding form, generator, importer, hak akses, dan dokumen cetak tetap.

### Log Aktivitas & Cage — 2026-10-16

`pages/cage-activity.css` menambah scope `wms-cage-screen` dan
`wms-activity-screen`. Daftar Cage menampilkan enam kartu hasil filter;
detail dikelompokkan ke identitas/produk, saldo/penimbangan, dan lokasi/dokumen,
dengan konteks status siklus isi. Saldo mobile tersusun dua kolom. Riwayat
stok tetap berupa tabel baca saja. Log Aktivitas menyediakan jumlah hasil,
filter searchable, konteks audit dan modal rincian baca saja. Native render
hooks, navigasi, role, label dokumen dan aturan operasional dipertahankan.

### Brand green — 2026-10-16

User confirmed replacing the purple identity with the logo's dark forest
green. Primary `#064635`, ink `#04392b`, and pale selected surfaces now apply
through semantic brand tokens and Filament's primary palette, including Login
and chart series previously using the primary purple. Layout and operational
status colors are preserved. White action text and selected navigation text
retain at least 4.5:1 contrast.


## Silverline live — 16 Oktober 2026

Arah prototipe v14 kini diterapkan pada Filament: canvas silver, aksi hijau Kent, heading Outfit dan body Inter lokal, logo asli, header tanpa kotak, sidebar satu tautan per modul, Garis Minimal antarhalaman, serta tab status yang menyatu dengan tabel. Token dan rincian handoff: `docs/design/DESIGN_SYSTEM.md`. Sumber runtime: `resources/css/wms/tokens.css` dan `silverline.css`, melalui entry Vite panel yang sama. Query bisnis/scan/billing dan data server tetap memakai implementasi asli.

### Sidebar desktop: motion and alignment — 2026-10-16

Home and module links now share 48px rows, 20px icons, 14px gaps, and the same
expanded padding. Active color/background no longer changes the icon/text
alignment. Desktop width transitions between the 72px rail and 240px sidebar
over 220ms; content follows through flex layout. Logo/header, padding and
label opacity/width transition with the sidebar. Labels retain layout during
the desktop animation; mobile continues using the native drawer. Reduced
motion disables the added transitions. Runtime rules live in silverline.css.

### Main layout matched to prototype v14 — 2026-10-16

The main shell now follows the inspected v14 reference: a 240px sidebar with
112px logo, operational/management categories and bottom-pinned Settings;
a 120px compact allocation with a 94px floating panel and icon captions;
a 46px topbar with search, session indicator, notifications and initials;
and breadcrumb/title/subtitle/actions immediately below. This supersedes
the earlier 72px compact rail. Native authorization controls navigation and
actions. Mobile retains a 240px drawer and stacked page actions. Width
motion remains 220ms with reduced-motion support. Search shortcuts persist
across SPA navigation and respect modal focus; scanner blur no longer steals
focus from another interactive control. See docs/design/DESIGN_SYSTEM.md for dimensions.
