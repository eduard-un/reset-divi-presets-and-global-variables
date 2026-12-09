# Reset Divi Presets — Divi 5 overhaul (v2.0.0)

Date: 2026-12-09 · Target: Divi 5.20.1 (local site `~/Herd/d5`) · Plugin: `reset-divi-presets.php` (currently v1.0.0, one 468-line file)

## Intent

The plugin is a developer/site-builder tool for wiping Divi presets and global variables during development and maintenance. Divi 5 has moved on (variable modes, variable groups, gradients, archived variables, D4→D5 preset re-migration) and the plugin hasn't kept up. The browser `confirm()`/`alert()` boxes and full-page redirects are also annoying to use. v2 should:

1. Reset everything Divi 5 now stores, so that a reset leaves **no trace in stored settings**: no archived or inactive leftovers, no history copies, nothing that re-imports on the next load. This keeps the DB clean.
2. Work from the **Visual Builder, the WP dashboard and the front end**, through the admin bar menu and **user-configurable keyboard shortcuts**.
3. Replace native dialogs with **one styled popup** that confirms (with real counts), shows step-by-step progress, and reports the result.

## Goals

- Reset actions for: D5 element presets, D5 option group presets, all D5 presets; each global variable type (colors, fonts, **gradients** (new), images, links, numbers, text/`strings`); all global variables; **variable modes** (new); **variable groups** (new); D4 presets (unchanged behaviour, new UI).
- Each reset removes its data completely from stored settings (see "Data map").
- Styled popup: confirm → progress → result. Cancel at confirm. No page reload except in the Visual Builder (see below).
- Keyboard shortcuts configurable on a settings page, captured by pressing keys, with conflict warnings.
- Works identically in VB top window, VB app iframe (focus inside the layout), wp-admin and front end.

## Non-goals

- **Page content is never touched.** Posts, layouts, Theme Builder templates and Divi Library items that reference a deleted variable (`var(--gcid-…)`, `$variable(…)$`) or preset ID keep those references; they just stop resolving. The confirm step says so. (User decision.)
- **Presets are left alone by variable/mode resets** (user decision). Element/option-group presets can reference variables (`$variable(…)$`, `var(--gcid-…)`) and pick modes (`attrs.variableModes`, read via `GlobalPreset::get_module_variable_modes()`). After a variable or mode reset those references dangle, exactly like page content. The confirm text for variable/mode actions says "pages and presets using these will lose that styling". Running the preset reset is how a user gets a fully clean slate.
- No backup/export or undo. Divi's own Portability export exists for that.
- Customizer-backed values (the Customizer's primary/secondary colors and heading/body fonts, which Divi 5 also shows as global colors and fonts) are theme options. They are not reset.
- `et_divi['divi_color_palette']` (Customizer color-picker palette) is not touched.
- No multisite network-wide reset; per-site only.

## Anti-goals (a failure even if it "works")

- A reset that comes back: data re-appearing after a builder save, a page reload, or D4→D5 re-migration.
- Breaking the Visual Builder: popup styles leaking into Divi, Divi styles breaking the popup, or shortcuts hijacking keys Divi uses.
- A progress bar that's fake (animated with no real steps behind it).
- Adding a JS build step or depending on undocumented Divi builder JS internals.

## Constraints and facts found

- Capability: `manage_options` (unchanged).
- **Admin bar in the VB:** Divi 5 forces `show_admin_bar` true in the VB *top window* and false in the *app window* iframe (`includes/builder-5/server/VisualBuilder/VisualBuilder.php:602-645`). So the admin bar menu is the entry point everywhere, but keyboard events fired while focus is inside the iframe never reach the top window. The script must also listen inside the same-origin app iframe.
- **The VB holds presets/variables in memory.** After a reset in the VB, its next save writes the old data back. Rule (user decision): **warn in the confirm step that unsaved builder changes will be lost, then reload the builder automatically after the reset finishes.**
- Divi option names are `et_{$shortname}_…`, where shortname is `divi` (`et_get_option(..., $is_product_setting = true)`). Under the Divi Builder plugin it is `divi_builder_plugin`. v1 hardcodes `et_divi_…` and only supports the Divi theme (activation check). Keep that scope, but resolve names in one place.
- Shapes observed on the local site (read-only inspection):
  - `et_divi_global_variables`: array keyed by type (`numbers`, `strings`, `images`, `links`, `fonts`, `gradients`). Each item has `status: active|archived`. Local: 35 archived numbers, 5 archived images, 5 archived gradients, 1 archived font.
  - `et_divi['et_global_data']`: `['global_colors' => [...]]`, items with `status: active|inactive`. Local: 38 active, 27 inactive.
  - `et_divi_variable_configuration`: per type: `modes[]` (`id` `vm-…`, `enabled`, `definitions`), `defaultModeId`, `groups[]` (`id` `vg-…`, `variableIds[]`). Empty locally. Sanitizer: `VariableConfiguration.php:526+`.
  - `et_divi_builder_global_presets_d5`: `['module' => [moduleName => ['items' => [...] , 'default' => …]], 'group' => [...]]`. Items have **no status field**: deleting is removal.
  - Preset history: `et_divi_builder_presets_history_item_{n}` + `et_divi_builder_presets_history_meta` are **Divi 4's** history (`includes/builder/feature/global-presets/History.php`), split out of `…global_presets_history_ng`. `_split_history_storage()` runs on ordinary requests and rebuilds items + meta from `_history_ng` whenever meta is missing. So these three are **one unit: always delete all three together**. No server-side D5 preset history was found.
  - D4 legacy: `et_divi_builder_global_presets_ng`, `et_divi_builder_global_presets_history_ng`, flag `et_divi_builder_is_legacy_presets_imported_to_d5`, and `et_divi['et_global_colors']`.
- **Re-migration traps:**
  - `GlobalPreset::maybe_convert_legacy_presets()` (`GlobalPreset.php:2301`) re-imports D4 presets that look "new" vs D5 data. After a D5 preset reset they all look new. Divi itself strips a preset from the D4 option when it's deleted in D5 (`remove_preset_from_legacy_option`, `GlobalPreset.php:1497`) for this reason.
  - `GlobalData::maybe_convert_global_colors_data()` (`GlobalData.php:597`) rebuilds `et_global_data` from `et_global_colors` when `et_global_data` is **missing** (`false`).
- **Cache clearing Divi does after its own saves:** `ET\Builder\FrontEnd\Assets\DynamicAssets\DynamicAssetsCache::advance_publication_epoch()` (presets) and `ET_Core_PageResource::remove_static_resources( 'all', 'all', true )` (presets and variables). Without this the front end keeps serving stale CSS custom properties.
- About the user's suspicion that v1 resets leave "inactive" items behind: v1 unsets whole type keys, so archived/inactive items in that key *should* go. Likely real causes of leftovers: VB save-back, D4 re-migration, history items kept by the single-type preset resets, and the missing `gradients` type. **The builder must verify this with a before/after dump on the local site.** The v2 design closes all of these anyway.

## Approaches considered

- **A. Vanilla JS + CSS, plugin REST endpoints, no build step (chosen).** One small script enqueued wherever the admin bar renders; popup rendered in a Shadow DOM so Divi/theme CSS and the popup can't affect each other; PHP split into a few classes. Trade-off: we hand-write the popup and the shortcut recorder (a few hundred lines). In return it behaves the same in all three contexts with no Divi-internal dependency.
- **B. React + `@wordpress/components` via `@wordpress/scripts`.** Native wp-admin look, but adds a build step and a heavier bundle, and risks React version clashes inside the VB, which ships its own React.
- **C. Integrate with Divi 5's VB JS (native toolbar button and modals).** Most native inside the builder, but relies on internals that change across 5.x, and still needs A for dashboard/front end, so two UIs to maintain.

The user picked **A**.

## Design

### Actions and data map

Every action = list of **steps**. Each step is one REST call, so progress is real.

| Action ID | Steps (what each removes) |
|---|---|
| `d5_element_presets` | 1. Remove `module` from `…global_presets_d5`. 2. Delete D4 legacy `…global_presets_ng` (all D4 presets are module presets, so they'd re-migrate as element presets) and the D4 history unit (`_history_ng` + items + meta); set `…is_legacy_presets_imported_to_d5` to `yes`. 3. Clear caches. |
| `d5_group_presets` | 1. Remove `group` from `…global_presets_d5`. 2. Clear caches. (D4 has no option-group presets; no history to touch.) |
| `d5_all_presets` | 1. Delete `…global_presets_d5`. 2. Same as `d5_element_presets` step 2. 3. Clear caches. |
| `gv_colors` | 1. Set `et_divi['et_global_data'] = ['global_colors' => []]` (present but empty, so no D4 re-conversion) and remove `et_divi['et_global_colors']`. 2. Remove `colors` entry from `…variable_configuration` (its modes/groups). 3. Clear caches. |
| `gv_{fonts,gradients,images,links,numbers,strings}` | 1. Remove the type key from `…global_variables` (all statuses). 2. Remove that type from `…variable_configuration`. 3. Clear caches. |
| `gv_all` | 1. Colors as above. 2. Delete `…global_variables`. 3. Delete `…variable_configuration`. 4. Clear caches. |
| `gv_modes` | 1. **Bake default-mode values into base values** (user decision, option b): for every type with modes, for each variable whose default mode (`defaultModeId`) has a definition, write that definition into the variable's base `value` in `…global_variables` (or `et_global_data` for colors), so the site looks unchanged. Skip Customizer-backed colors/fonts (non-goal: not touched). Resolve with the same logic Divi uses (`VariableConfiguration::definition()`, `GlobalData::resolve_global_variable_value()`) where callable. 2. For every type in `…variable_configuration`, remove `modes` and `defaultModeId`; keep `groups`. 3. Clear caches. Preview counts: modes removed per type + variables whose value is updated. |
| `gv_groups` | 1. For every type, remove `groups`; keep modes. Variables become ungrouped. 2. Clear caches. |
| `d4_presets` | 1. Delete `…global_presets_ng` and the D4 history unit (`_history_ng` + items + meta). 2. Clear caches (D4 static resources). Shown only when D4 is active. |

Notes:
- Option-shape tolerance: v1 handles both array and JSON-string storage. Keep that, plus the double-`maybe_unserialize` Divi itself uses for `global_variables` (`GlobalData.php:1395`).
- Where Divi exposes a stable public static (`GlobalPreset::delete_data()`, `GlobalPreset::save_data()`), the builder may call it inside a `class_exists` guard with a raw-option fallback. The table above defines the end state either way.
- After writes, call `wp_cache_delete` for each touched option (and `alloptions`) so persistent object caches don't serve stale values.
- Cache step: `DynamicAssetsCache::advance_publication_epoch()` and `ET_Core_PageResource::remove_static_resources( 'all', 'all', true )`, each guarded with `class_exists`/`method_exists`.

### Server

- Split into `includes/`: `class-data.php` (option names, read/count/delete primitives), `class-actions.php` (action registry: id, label, group, confirm text, steps, availability for D4/D5), `class-rest.php`, `class-settings.php`, `class-admin-bar.php`. Main file bootstraps; activation check unchanged.
- REST namespace `rdp/v1`, all `permission_callback` → `manage_options`, nonce via `wp_rest`:
  - `GET /actions/{id}/preview` → `{ label, warning, counts: { presets: 111, archived: 35, … }, steps: [{ id, label }] }`
  - `POST /actions/{id}/steps/{step}` → `{ ok, removed: {…}, message }`. Steps are idempotent, so retrying is safe.
- Admin bar: same tree as v1 plus **Global Gradients**, and a new **Variable Modes & Groups** submenu (Reset Variable Modes, Reset Variable Groups). Each node carries `data-rdp-action="{id}"` and the shortcut hint in its title. `href="#"`. There are no more GET handlers or nonce URLs. The `?rdp_notice` notice code is removed.

### Front end (one script, one stylesheet string)

- Enqueued on `wp_enqueue_scripts` and `admin_enqueue_scripts` when the admin bar shows and the user can `manage_options`; in the VB top window too. Data via `wp_localize_script`: REST root, nonce, actions, the user's shortcuts, `isVisualBuilder`.
- Click on an admin bar node with `data-rdp-action` → popup. Shortcut → same.
- **Popup** (Shadow DOM host appended to `body`, very high z-index, focus-trapped, `Esc` = cancel at confirm only, `role="dialog"` + `aria-modal`):
  1. *Confirm*: title, the counts from `/preview`, the "pages (and, for variable/mode actions, presets) that use these lose that styling" warning, and in the VB "unsaved builder changes will be lost; the builder will reload". [Cancel] [Reset]. Reset is styled as destructive.
  2. *Progress*: step list (✓ done, ● running, ○ pending) + a bar = completed/total. Steps run sequentially. On failure: show the error on that step with [Retry] [Close].
  3. *Result*: summary of what was removed. [Close]. In the VB: "Reloading builder…" then `top.location.reload()` after a short pause.
- Visual style: dark neutral card matching the WP admin bar, one accent colour, red for destructive, system font. The builder may refine it.

### Keyboard shortcuts

- Stored **per user** in user meta `rdp_shortcuts` as `{ actionId: "Alt+Shift+P" }` (my call: shortcuts are personal preference).
- **Defaults (my call):** one shortcut, `Alt+Shift+R`, opens a **command popup** listing every available action (arrow keys + Enter, type to filter). Per-action shortcuts are **empty by default**, so v2 doesn't steal keys out of the box. Users assign them on the settings page.
- Settings page: **Tools → Reset Divi Presets**. Table of actions with a "Record" field (press keys to capture; `Backspace` clears), [Reset to defaults], save via a normal form post with nonce. Warnings: duplicate within the plugin (blocking), known Divi/browser/OS combos (non-blocking warning; keep a small static list in the plugin, e.g. `Ctrl/Cmd+S/Z/Y/C/V/X/A/P/F/R/W/T`). A shortcut must include at least one of Ctrl/Alt/Meta.
- Listener: `keydown` in capture phase on the top window's `document`. In the VB also on the app iframe's `contentDocument`, attached once it loads, and re-attached if the iframe reloads. Ignore events while the target is an `input`, `textarea`, `select` or `contenteditable`, except when the combo includes Ctrl/Meta+Alt. Match on `event.code`-derived keys so layouts with dead keys (macOS Alt) still work. Display uses ⌥⇧⌘ on Mac.

### Divi 4

In Divi 5.20.1, `et_builder_d5_enabled()` is effectively always true, so "D4 active" means a Divi 4.x theme install (a `Divi_Four` theme exists locally for testing). **My call:** D4 gets the admin bar menu, popup, endpoints and shortcuts on the dashboard and front end, and in the D4 builder's top window (the admin bar is visible there). The reload-after-reset rule applies there too. No listener inside the D4 builder's iframe; that's best-effort and not tested. v1 already supported D4, so dropping it would be a regression.

### Verification the builder must do

- Before/after dumps of every option in the data map for each action on the local site, plus a builder reload, a VB save and a front-end load afterwards. Nothing should come back.
- Shortcuts work with focus in: admin page, front end, VB top-window UI, inside the VB layout iframe.
- Popup unaffected by Divi/theme CSS and doesn't affect it.

## Left to the builder

- Exact file/class names and internal API shape beyond what's above.
- Popup markup, animation and final styling details.
- Whether to call Divi's public statics or raw options (end state is fixed by the data map).
- Exact copy text (keep it short and plain).
- Version bump to 2.0.0, README update (new menu tree, data map, shortcuts).

## Not a git repo

The plugin folder isn't under version control, so this doc isn't committed. Recommend `git init` before implementation so the rewrite can be reviewed and rolled back.
