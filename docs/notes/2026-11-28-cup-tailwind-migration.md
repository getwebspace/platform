# Cup (admin panel): Bootstrap 4 + Atlantis → Tailwind + Alpine.js

Plan, 2026-11-28. Nothing here is done yet.

## Decisions (made with the owner)

| # | Decision |
|---|---|
| 1 | Plugin admin templates (`plugin/*/templates/*.twig`, outside this repo) are updated later. Until then a **temporary compat layer** (`cup-compat.css`) keeps their Bootstrap classes looking acceptable. |
| 2 | **jQuery is removed entirely** (jQuery UI, touch-punch, scrollbar, select2, tagsinput, notify, jquery.modal, sweetalert2 go with it). |
| 3 | Big templates are **split into partials**, not kept as monolith files (`parameters/index.twig` 1578 lines, `catalog/product/form.twig` 638, `main/index.twig` 550, ...). |
| 4 | The design is new, in the spirit of shadcn/ui: its tokens (CSS variables) and look, components rebuilt as Twig macros + Alpine. Not React. |
| 5 | CSS build: **standalone Tailwind CLI** (no Node) for dev; **production CSS is built in CI / the image build**, not committed. |
| 6 | Work happens **directly on `master`** (no feature branch). Master is knowingly unstable until the migration lands; do not tag a release from it meanwhile. Commit in small steps so it can be bisected. |
| 7 | After the migration, **clean the repo of leftovers** (phase 6). |

## Starting point (measured)

- 121 Twig files / 14.5k lines under `src/Template` (98 under `cup/`), plus `mixin/*` (used only by cup templates, checked with grep: `theme/default` does not use it).
- CSS: `bootstrap.min.css` (BS4, 160 KB) + `atlantis.css` (509 KB). Class usage: ~900 `col-*`, ~580 `btn*`, ~330 `card*`, ~260 `row`, ~160 `nav*`, ~85 `badge*`, ~60 `tab*`.
- 139 BS4 `data-toggle`: tooltip 79, pill 43, collapse 13, tab 3, dropdown 1; `data-target` 8.
- JS: `public/assets/js/cup/script.js` 32 KB (81 jQuery calls), `editor.js` 24 KB, `csrf.js`; 26 templates with inline `<script>`.
- Libraries loaded by `cup/layout.twig`: jQuery 3.7.1, popper, tooltip, bootstrap, bootstrap-tagsinput, moment (3 files), chart.js, jQuery UI + touch-punch, jquery-scrollbar, jquery.modal, sweetalert2, select2, bootstrap-notify; page-specific: Froala, CodeMirror, Dropzone, Clusterize.
- Icons: FontAwesome 6 from CDN, ~294 uses.
- Alpine 3.14.9 is already in `public/assets/js/core/` but not included in the cup layout.
- Safety net: `docs/notes/2026-11-18-cup-test-plan.md` (smoke tests per cup route). Build `UsesCup` + `assertRenders` first (see phase 0) so every phase can be checked automatically.

## Target structure

```
assets-src/cup/                 # sources, not served
  tailwind.css                  # @import "tailwindcss"; tokens; @layer components
  tokens.css                    # shadcn-style CSS variables, light + dark
  cup-compat.css                # TEMPORARY: .card/.btn/.row/.col-* etc. for old plugin templates
public/assets/cup/              # build output (gitignored)
  cup.css
  cup.js                        # (optional) bundled Alpine components, if more than a few files
public/assets/js/cup/
  app.js                        # Alpine.start, stores (toast, confirm, theme, sidebar)
  http.js                       # fetch wrapper with CSRF (replaces csrf.js)
  components/*.js               # one Alpine component per file: combobox, tags, dropzone, modal-picker, ...
src/Template/cup/
  layout.twig                   # shell only
  _partials/                    # sidebar, header, user menu, footer
src/Template/mixin/ui/          # Twig macros: button, card, field, input, select, badge, tabs,
                                #   dropdown, modal, alert, table, pagination, empty, tooltip
```

Rules for the split (decision 3):
- A page template only composes partials; no template over ~250 lines.
- A partial lives next to its page (`cup/catalog/product/_tabs/prices.twig`) when used once, in `mixin/ui` when shared.
- One Alpine component per file; no inline `<script>` longer than a few lines. Page data is passed through `data-*` / `x-data="..."` with `|json_encode`, never through string-built JS.

## Build (decision 5)

- Tailwind v4 standalone binary (`tailwindcss-<os>-<arch>`), pinned version, downloaded by `make css-install` into `bin/` (gitignored). Sources are scanned from `src/Template/**/*.twig`, `public/assets/js/cup/**/*.js`, and plugin templates (`plugin/**/*.twig`) via `@source`.
- Dev: `make css` (one-off build) and `make css-watch`. `make up` runs `make css` so a fresh checkout works.
- Prod: a `css` stage in `docker/Dockerfile` downloads the pinned binary per `TARGETARCH`, runs `--minify`, and `COPY --from=css` puts `cup.css` into the image. This covers CI (`docker.yml`, both amd64 and arm64 runners) and a local `docker build` the same way, with no committed artifact and no extra CI step. (Alternative if the Dockerfile stage turns out slow: a CI step that builds the CSS and passes it as a build context; keep the Dockerfile stage as the default.)
- `?v={{ SHA }}` cache busting stays.
- Plugin templates use Tailwind classes only if the CSS was built with them in `@source`; for third-party plugin classes not in the repo, the compat layer is static CSS and does not depend on scanning.

## Phases

### Phase 0: net and decisions - DONE (2026-11-28)
- The smoke net already existed (`tests/Cup/*`, batches 0-7 of `2026-11-18-cup-test-plan.md`): `UsesCup`, `CupTestCase`, `CupRoutesTest` opens every `cup:*` route as admin / guest / user without access. Baseline on master before any UI change: **426 tests, 3693 assertions, green** (`phpunit tests/Cup`, ~3 min).
- Only two tests depend on Bootstrap markup: `CupToolsTest.php:266-267` (`badge-danger ml-1">2<`, `badge-warning ml-1">1<` on the logs page). Switch them to a `data-severity` attribute when the logs page is migrated, before the class names change.
- `public/assets/js/cup/csrf.js` (adds the `_csrf` field and `X-CSRF-Token` to forms, `fetch` and jQuery ajax) must be kept working all through: forms and `fetch` keep using it, the jQuery branch goes away with jQuery. `CupSecurityTest` covers it.
- Still to decide at the start of phase 1: icon set (recommended: Lucide via `icon()` Twig function) and a look at shadcn-style HTML-only component sets.
- Optional, not blocking: "before" screenshots of main pages for visual comparison.

### Phase 1: foundation - DONE (2026-11-28)
What exists now:
- **Build:** `bin/css.sh install|build|watch` (Tailwind v4.3.5 standalone, checksum-verified, binary in `.tools/`), `make css`, `make css-watch`, `make css-install`; `make up` builds the CSS. The image builds it in the `css` stage of `docker/Dockerfile` (alpine, `TARGETARCH` picks the musl binary, needs `libstdc++ libgcc`); the stage was built and checked on arm64, **amd64 is only checked by CI**. Output `public/assets/cup/cup.css` and `.tools/` are gitignored.
- **Sources:** `assets-src/cup/{tailwind,tokens,components,legacy}.css`. Tokens are the shadcn variables (oklch, blue primary), light and dark (`.dark` on `<html>`, chosen before first paint from `localStorage['cup-theme']` or the system).
- **Legacy layer instead of a hand-written compat layer.** `tailwind.css` imports `bootstrap.min.css` and `atlantis.css` into `@layer legacy` (order: theme, base, **legacy**, components, utilities). Pages that are not migrated look as before and any Tailwind utility still wins. Deleted in phase 5. The small hand-written compat for *plugin* templates (decision 1) is therefore written in phase 4 from the classes the plugins really use, before this layer goes away. `legacy.css` (unlayered) holds the fixes: `.collapse.show`, and the coloured title band `.cup-legacy-band` around the old `breadcrumb` block.
- **Layout:** new `cup/layout.twig` (sidebar from `lg`, drawer below, sticky header, theme toggle, user dropdown, footer), all old blocks kept (`title head body bodyinner panelinner breadcrumb content script`) and the plugin hooks (`toolbar`, `navigation`, `sidebar`, `script`). `navigation.twig` is now a data list (sections, links, groups; active item = longest matching href) rendered by `mixin/ui/nav.twig`; `toolbar.twig` and `donate.twig` rewritten (donate is an Alpine modal). The quick (task) sidebar `cup/sidebar.twig` is still the old jQuery one, restyled in phase 3.
- **Icons:** `icon('name', 'size-4')` Twig function (`TwigExtension::icon`), Lucide SVGs (ISC, v1.83.0) in `src/Template/icon/` (about 110, the set needed for the FontAwesome map; add more by copying from `lucide-static`).
- **Components** in `src/Template/mixin/ui/`: macros `button`, `badge`, `control` (input, textarea, select, checkbox, switch), `menu`, `nav`; embeddable templates with blocks `card`, `alert`, `field`, `dropdown`, `tabs`, `modal`. Header comment of each file shows usage.
- **Alpine:** `public/assets/js/cup/app.js` (store `theme`, component `tabs` with per-page memory and error marking), Alpine 3.14.9 loaded `defer` by the layout.
- `script.js`: removed the old sidebar/topbar/scrollbar/nav-highlight code (the new layout does that); the rest stays until phase 2/3.

Findings that shape the next phases:
- **Twig has no `{% call %}`/`caller()`** (that is Jinja). Container components are therefore `{% embed %}` templates with blocks, leaf components are macros.
- **Macros imported outside an embedded block are not visible inside it** and fail silently (empty output): `{% import %}` inside the block that uses them.
- Dev serves `?v=specific` for every asset, so the browser keeps old JS/CSS across edits: hard-reload.
- Until a page is migrated its cards stay light in dark mode (the legacy styles know nothing about it); the shell is fully themed.
- Verified: `phpunit tests/Cup` 426/426 green; browser check of dashboard and page list in light, dark, 375 px width (drawer) and the user menu.

### Phases 2-5: done in one go (2026-11-28/29)

The pages and the JS were migrated together (the jQuery libraries went when the last page that used them did), so these phases
were not separate. The result:

- **jQuery is gone** (also jQuery UI, popper, bootstrap js, moment, select2, tagsinput, notify, sweetalert, jquery.modal, scrollbar,
  Dropzone, Clusterize, `script.js`). `cup.css` is 61 KB (was 494 KB with the legacy layer).
- **Replacements:** Alpine stores `toast`, `confirm`, `theme`, `panel`; `data-confirm` on forms/links/buttons for confirmations;
  Tom Select for searchable/multiple/tag selects and remote data (`cupSelect`, auto for `multiple`, 8+ options, `data-enhance`, `data-ajax`,
  `data-tags`); components in `public/assets/js/cup/components/`: `datatable`, `uploader`, `form-save`, `task-panel`, `entity-search`,
  `order-form`, `order-board`, `settings`, `editor`, `revenue-chart`; icons for scripts in `icons.js`.
- **The WYSIWYG editor changed: Froala 2 -> Jodit 4 (MIT).** Froala 2 is a jQuery plugin and cannot run without it; Jodit is vanilla,
  loaded on demand (`components/editor.js`), uploads through `/file/upload?path_only=1`. The "choose an image from the library" dialog of
  Froala is a "Images" button in the Jodit toolbar (grid of `/cup/file/image`, a click inserts). CodeMirror stays for code fields.
- **Pages redesigned, not cloned:** new shell and login; a page heading with actions (`heading`/`subheading`/`actions` blocks); dashboard
  (KPI tiles, chart with the theme colours, attention list, activity cards); every list is one `mixin/datatable.twig` (a real table, client search,
  sort, filters, paging, bulk delete, confirm dialog) with `mixin/ui/row.twig` actions and `cup/filterbar.twig`; forms on a 12-column grid;
  product form (tabs, attributes and related products as Alpine components); order form (customer search/profile dialog, product lines with live
  totals); orders board; **settings page rebuilt as a left nav of sections** (`cup/parameters/section/*.twig` partials, search that jumps to a field,
  changed-fields counter per section, Ctrl+S); user view; logs; schedule; installer; file uploader.
- `cup/field.twig` (unused) and the old modal/`form-product-item`/`form-item` partials are deleted.
- Tests: `phpunit tests/Cup` 426/426 on each step; the tests that pinned Bootstrap markup were changed to the new markup (logs badges `data-severity`,
  variants tab `data-tab`, the review row count).

Findings worth keeping:
- The Twig **function** `json_encode()` (TwigExtension, marked safe) is not escaped: inside an HTML attribute use the **filter**
  `{{ value|json_encode }}`.
- A variable named like one the action passes (`groups`, `item`, `title`, `actions`) set in a template shadows it for everything included
  or embedded below. The layout keeps its own as `_heading`, `_subheading`, `_actions`; the settings nav is `nav_groups`.
- Macros of a child template are not visible inside an embedded block (`_self` is the embed): put shared macros in `mixin/ui/*.twig`.
- `{% for x in y if cond %}` does not exist in Twig 3: use `|filter`.

### Phase 4: plugins - DONE (2026-11-29)
The local plugin templates (`ProductReviews` moderation page and side panel, the toolbar dropdowns of `ClearCache`, `SearchOptimization`, `TradeMaster`
and the TradeMaster settings script) were rewritten on the new components, without jQuery, Bootstrap or Font Awesome. The plugins are not part of this
repository (backups of the old templates were kept outside it). `compat.css`, `compat.js` and the Font Awesome link are removed. A plugin written
for the old panel needs: `heading`/`actions` blocks instead of `breadcrumb`, the `tr/td` datatable contract (`mixin/datatable.twig`), Alpine or plain JS
instead of `$`, `mixin/ui/dropdown.twig` for toolbar menus.

### Phase 6: repo cleanup (decision 7)

Done: the Bootstrap/Atlantis/jQuery assets and `script.js` (git history has them), `cup/field.twig`, the modal/line partials of the order, product-related
and delivery forms, the CodeMirror `*test.js`, demo `*.html`, `loadmode.js` and `meta.js`, the unreferenced `lviv.jpg` and `no_image.png`.

Kept on purpose: `TwigExtension::dfm()` (tested, a public helper themes may call), the root wrappers `./phpunit ...` (documented in CLAUDE.md),
`public/resource/.gitkeep` (`make up` chmods the folder), CodeMirror `simple.js`/`multiplex.js` (the twig mode needs them), the older notes in `docs/notes/`
(history, owner's call).

### After the migration (2026-11-29)
Added on top of the new panel: command palette (Ctrl+K), collapsible sidebar, the tokenized filter field with saved filters (per page, in the browser),
permissions matrix, two-column forms (publication, page, product, user), dashboard period switch with the change against the previous period,
order status switch in the list row, quick view drawer (`a[data-quick]`, used by contacts and form submissions), and the **order history**
(`catalog_order_history`, migration `20261129120000`, `App\Application\OrderHistory`: a row per save in the panel with the user and the changed fields,
shown as "History" on the order form). Orders changed outside the panel (API, MCP, import) are not recorded.
The Russian and Ukrainian packs got `Locale/cup.ui.php` (183 keys) in the local language plugins, which are outside the repository.

## Risks and mitigations

| Risk | Mitigation |
|---|---|
| Master is unstable for ~3 weeks (decision 6) | Small commits, smoke test green at each; no release tags from master until phase 5 is done; tell anyone deploying from master |
| Complex JS forms (order, product, deliveries) regress silently | Manual checklist per form in the commit message; Playwright optional for order create/edit; keep old `script.js` blocks until each is replaced |
| Third-party plugin templates | Compat layer (decision 1); no plugin code changes in this work |
| Tailwind purging drops classes built from strings in Twig | Never concatenate class names (`'bg-' ~ color`); use a map of full class names; `@source inline(...)` for the few dynamic ones |
| arm64/amd64 image build | Binary chosen by `TARGETARCH`; verify both in CI on the first PR-less push (no PR on master, so run the Docker workflow manually once) |
| Froala/CodeMirror look foreign in the new theme | Restyle with tokens; dark-mode overrides in `cup-editor.css` |

## Definition of done
- No `jquery`, `bootstrap`, `atlantis`, `moment`, `select2`, `sweetalert` string left in `src/`, `public/assets/js/cup` or the layout (compat layer excepted until plugins are updated).
- Every cup route renders (smoke test) in light and dark; sidebar/header work at phone width.
- `docker build` produces `cup.css` on both architectures; `make up` gives a working panel on a fresh checkout.
- Phase 6 list reviewed and applied.

## Rough schedule
Phase 0: 1 d, 1: 3 d, 2: 4 d, 3: 6-8 d, 4: 2-3 d, 5: 1 d, 6: 1 d → about 3 weeks of focused work.

## Big lists (2026-11-29)

A list of thousands of rows (3641 products) rendered whole and paged in the browser took ages to open. The lists that can be big
are now paged, searched and sorted on the server: `PaginatesLists` (`listWindow()` / `listPager()`), `mixin/listing.twig`,
`mixin/ui/list.twig`, `components/live-list.js`. `?page=&q=&sort=&dir=` plus the filters of `cup/filterbar.twig`; the table is
replaced in place while typing (350 ms), the address follows, with no script the pager and the headers are plain links.
Converted: products, orders, users, publications, pages, files, guestbook, subscribers, form submissions, reviews.
The rest (references, categories, attributes, API keys, groups, forms) stay on `mixin/datatable.twig` (all rows in the page, client-side).
`AbstractService::buildQuery()` fills `$data['total']` (a `\stdClass`) with the number of rows before limit/offset.
