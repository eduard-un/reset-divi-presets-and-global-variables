# Reset Divi Presets v2 (Divi 5 overhaul) Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Rewrite the plugin so every Divi 5 preset/variable/mode/group reset fully removes its stored settings, runs from a styled step-by-step popup (admin bar or per-user keyboard shortcut) in the Visual Builder, wp-admin and the front end.

**Architecture:** PHP split into small classes under `includes/`: a storage layer, a resetter with one method per step, an action registry, REST endpoints (`rdp/v1`), shortcuts storage, settings page and admin bar/enqueue. One vanilla JS UI script renders the popup in a Shadow DOM and calls one REST request per step. Pure key-combo helpers live in a separate UMD file so Node can test them. No build step.

**Tech Stack:** PHP 8.x / WordPress (Divi 5.20.1 theme), vanilla ES2020 JS, CSS. Tests: a tiny PHP runner executed with `wp eval-file`, wrapping each test in a MySQL transaction that is rolled back (options table is InnoDB). Also `node --test` (Node 20) for JS helpers. Browser checks via Claude in Chrome on `https://d5.test`.

**Spec:** `docs/superpowers/specs/2026-12-09-divi5-reset-overhaul-design.md`

## Global Constraints

- Capability for everything (menu, REST, settings, shortcuts): `manage_options`.
- Text domain `reset-divi-presets`; plugin version `2.0.0`; class prefix `RDP_`; REST namespace `rdp/v1`; user meta key `rdp_shortcuts`.
- Option names are `'et_' . $shortname . '_' . $suffix` with `$shortname` falling back to `divi`; theme options array is `et_divi` (`'et_' . $shortname`). Never hardcode `et_divi_` outside `RDP_Store`.
- **Never touch post content**, `et_divi['divi_color_palette']`, or Customizer-backed colors/fonts (`GlobalData::$customizer_colors` / `$customizer_fonts` IDs).
- Variable types: `colors, fonts, gradients, images, links, numbers, strings` (`strings` is labelled "Text").
- No JS build step, no npm dependencies, no dependency on Divi builder JS internals.
- Default shortcuts: `palette` = `Alt+Shift+R`; every action = `''` (unassigned). A stored shortcut must contain Ctrl, Alt or Meta plus one non-modifier key.
- Canonical combo string: modifiers in the order `Ctrl+Alt+Shift+Meta+`, then the key: `A`–`Z`, `0`–`9`, `F1`–`F12`, or a `KeyboardEvent.code` name for anything else (e.g. `Slash`, `Period`).
- Copy (exact): confirm warning for presets: "Pages using these presets will lose that styling." For variable/mode/group actions: "Pages and presets using these will lose that styling." For the VB: "Unsaved changes in the builder will be lost. The builder will reload when the reset finishes."
- Tests must never leave data behind: every PHP test runs inside `START TRANSACTION … ROLLBACK`, and cache clearing is skipped in tests through the `rdp_skip_cache_clear` filter.

## Review Focus

- **Option stored in an unexpected shape** (missing, empty string, JSON string, double-serialized string, as v1 tolerated): the reset succeeds, writes a clean array, and raises no PHP warnings. Pinned in Task 1 (`test_store_decodes_all_shapes`).
- **A step run twice** (retry after an error, double click, two tabs): second run succeeds with zero counts and doesn't error. Pinned in Task 4 (`test_rest_step_is_idempotent`).
- **Mode bake meets a definition for a variable that no longer exists, or a Customizer color/font:** nothing is created and the Customizer value isn't touched. Pinned in Task 3 (`test_bake_skips_missing_and_customizer_ids`).
- **Shortcut pressed while typing in a field** (VB text module, settings input, front-end form): ignored unless the combo has Ctrl/Meta **and** Alt. On macOS, Alt+Shift+R in a field would otherwise both type "‰" and open the popup. Pinned in Task 5 (`shouldHandle ignores editable targets`).
- **Non-admin user** (editor) calls the REST routes or loads a page: 403 from REST, no menu, no script enqueued. Pinned in Task 4 (`test_rest_requires_manage_options`) and Task 6 (`test_no_menu_or_assets_for_editor`).

---

## File Structure

| File | Responsibility |
|---|---|
| `reset-divi-presets.php` | Header (v2.0.0), constants `RDP_VERSION`, `RDP_FILE`, `RDP_DIR`, `RDP_URL`, activation check (unchanged), `require` includes, boot on `plugins_loaded`. |
| `includes/class-rdp-store.php` | `RDP_Store`: option names, shape-tolerant read/write/delete, theme-option sub-keys, cache invalidation. |
| `includes/class-rdp-resetter.php` | `RDP_Resetter`: one public method per step + count methods + `clear_caches()`. |
| `includes/class-rdp-actions.php` | `RDP_Actions`: registry of actions (label, menu group, warning, steps, preview counts, availability). |
| `includes/class-rdp-rest.php` | `RDP_Rest`: `GET /actions/{id}/preview`, `POST /actions/{id}/steps/{step}`. |
| `includes/class-rdp-shortcuts.php` | `RDP_Shortcuts`: per-user storage, defaults, validation. |
| `includes/class-rdp-settings-page.php` | `RDP_Settings_Page`: Tools → Reset Divi Presets page + save handler. |
| `includes/class-rdp-admin-bar.php` | `RDP_Admin_Bar`: admin bar nodes + enqueue UI assets + localized data. |
| `assets/js/rdp-keys.js` | UMD `RDPKeys`: pure combo helpers (used by UI, settings page, Node tests). |
| `assets/js/rdp-ui.js` | Popup (confirm/progress/result), command palette, step runner, key listeners (top window + same-origin iframes), VB reload. |
| `assets/js/rdp-settings.js` | Shortcut recorder + conflict warnings on settings page. |
| `assets/css/rdp-popup.css` | Popup + palette styles, loaded **inside** the shadow root via `<link>`. |
| `assets/css/rdp-settings.css` | Settings page styles. |
| `tests/php/run.php` | Test runner (transactions, assertions, filter by name). |
| `tests/php/test-*.php` | PHP tests per class. |
| `tests/js/keys.test.js` | Node tests for `rdp-keys.js`. |
| `README.md` | Updated docs. |

**Commands used throughout:**
- PHP tests: `cd ~/Herd/d5 && wp eval-file wp-content/plugins/reset-divi-presets-and-global-variables-main/tests/php/run.php [name-substring]`. Exit code 0 and last line `OK (N tests)` means pass.
- JS tests: `node --test tests/js/` from the plugin dir.

---

### Task 1: Test runner, bootstrap split, `RDP_Store`

**Files:**
- Create: `tests/php/run.php`, `tests/php/test-store.php`, `includes/class-rdp-store.php`
- Modify: `reset-divi-presets.php` (keep the v1 `Reset_Divi_Presets` class working for now; add constants + `require_once` of `includes/class-rdp-store.php` only)

**Interfaces:**
- Produces:
  - `RDP_Store::name( string $suffix ): string` → e.g. `et_divi_global_variables`
  - `RDP_Store::get( string $suffix ): array`: decodes array / `stdClass` (Divi's D4 code stores presets/history as objects) / serialized / double-serialized / JSON string, converting nested objects to arrays; `[]` when missing or undecodable
  - `RDP_Store::set( string $suffix, array $value ): void`: `update_option( name, $value, false )` (array, autoload off) + cache invalidation
  - `RDP_Store::delete( string $suffix ): bool`
  - `RDP_Store::delete_prefixed( string $suffix_prefix ): int`: deletes all `name($suffix_prefix) . '%'` rows (LIKE-escaped), returns rows deleted, invalidates caches
  - `RDP_Store::theme_get( string $key ): mixed|null`, `RDP_Store::theme_set( string $key, $value ): void`, `RDP_Store::theme_unset( string $key ): bool` on the `et_{shortname}` array
  - Test helpers in `run.php`: `rdp_assert_same( $expected, $actual, string $msg = '' )`, `rdp_assert_true( $cond, string $msg = '' )`, `rdp_as_admin(): int`, `rdp_as_editor(): int`

- [ ] **Step 1: Write the runner `tests/php/run.php`**

Behaviour (the body is up to you): refuse to run unless the options table engine is InnoDB. Add the filter `rdp_skip_cache_clear` → `true`. `require` every `tests/php/test-*.php`. Collect user functions whose name starts with `test_` and contains `$args[0]` if given. For each one: `$wpdb->query('START TRANSACTION')`, run it (catch `Throwable` as failure), `$wpdb->query('ROLLBACK')`, `wp_cache_flush()`. Print `PASS name` / `FAIL name: message`, then `OK (N tests)` or `FAILED (F of N)` with `WP_CLI::halt(1)`. Assertions throw `RuntimeException` carrying the message plus `var_export` of both sides. Also turn PHP warnings/notices into failures (`set_error_handler` throwing `ErrorException`) so shape bugs surface.

- [ ] **Step 2: Write failing tests `tests/php/test-store.php`**

```php
function test_store_name_uses_divi_shortname() {
	rdp_assert_same( 'et_divi_global_variables', RDP_Store::name( 'global_variables' ) );
}
function test_store_decodes_all_shapes() {
	$data = [ 'numbers' => [ 'gvid-a' => [ 'id' => 'gvid-a', 'value' => '1' ] ] ];
	$object = json_decode( wp_json_encode( $data ) );
	foreach ( [ $data, $object, serialize( $data ), serialize( serialize( $data ) ), wp_json_encode( $data ) ] as $raw ) {
		update_option( 'et_divi_global_variables', $raw, false );
		rdp_assert_same( $data, RDP_Store::get( 'global_variables' ) );
	}
	delete_option( 'et_divi_global_variables' );
	rdp_assert_same( [], RDP_Store::get( 'global_variables' ) );
	update_option( 'et_divi_global_variables', '', false );
	rdp_assert_same( [], RDP_Store::get( 'global_variables' ) );
}
function test_store_set_writes_array() {
	RDP_Store::set( 'variable_configuration', [ 'colors' => [] ] );
	rdp_assert_same( [ 'colors' => [] ], get_option( 'et_divi_variable_configuration' ) );
}
function test_store_delete_prefixed_only_matches_prefix() {
	update_option( 'et_divi_builder_presets_history_item_0', 'x', false );
	update_option( 'et_divi_builder_presets_history_item_12', 'x', false );
	update_option( 'et_divi_builder_presets_history_meta', 'keep', false );
	rdp_assert_same( 2, RDP_Store::delete_prefixed( 'builder_presets_history_item_' ) );
	rdp_assert_same( false, get_option( 'et_divi_builder_presets_history_item_0' ) );
	rdp_assert_same( 'keep', get_option( 'et_divi_builder_presets_history_meta' ) );
}
function test_store_theme_keys() {
	RDP_Store::theme_set( 'rdp_probe', [ 'a' => 1 ] );
	rdp_assert_same( [ 'a' => 1 ], RDP_Store::theme_get( 'rdp_probe' ) );
	rdp_assert_true( RDP_Store::theme_unset( 'rdp_probe' ) );
	rdp_assert_same( null, RDP_Store::theme_get( 'rdp_probe' ) );
	rdp_assert_true( is_array( get_option( 'et_divi' ) ) );
}
```

- [ ] **Step 3: Run, expect FAIL** (`Class "RDP_Store" not found`). Run: `wp eval-file …/tests/php/run.php store`
- [ ] **Step 4: Implement `includes/class-rdp-store.php`** and add the constants + `require_once` to the main file. Decode order in `get()`: if string, try `maybe_unserialize` up to twice, then `json_decode( …, true )`. Cache invalidation after writes: `wp_cache_delete( $name, 'options' )`, `wp_cache_delete( 'alloptions', 'options' )`, `wp_cache_delete( 'notoptions', 'options' )`.
- [ ] **Step 5: Run, expect `OK (5 tests)`**
- [ ] **Step 6: Commit** `git add -A && git commit -m "feat: add RDP_Store and transactional PHP test runner"`

---

### Task 2: `RDP_Resetter`, preset steps

**Files:**
- Create: `includes/class-rdp-resetter.php`, `tests/php/test-resetter-presets.php`
- Modify: `reset-divi-presets.php` (require the new file)

**Interfaces:**
- Consumes: `RDP_Store` (Task 1)
- Produces (all `public static`, return number of preset items removed):
  - `RDP_Resetter::remove_d5_presets( ?string $type ): int`. `$type` is `'module'`, `'group'` or `null` (all). Removes that key from `builder_global_presets_d5`, or deletes the option for `null`. Count = sum of `count( $entry['items'] )` across modules/groups.
  - `RDP_Resetter::remove_d4_presets(): int`. Deletes `builder_global_presets_ng`, `builder_global_presets_history_ng`, `delete_prefixed( 'builder_presets_history_item_' )`, `builder_presets_history_meta`. Count = number of D4 preset items before deletion (sum over modules of `count( $module['presets'] )`).
  - `RDP_Resetter::clear_d4_preset_leftovers(): int`. `remove_d4_presets()` + `update_option( name('builder_is_legacy_presets_imported_to_d5'), 'yes', false )`.
  - `RDP_Resetter::count_d5_presets( ?string $type ): int`, `RDP_Resetter::count_d4_presets(): int`
  - `RDP_Resetter::clear_caches(): void`. Unless `apply_filters( 'rdp_skip_cache_clear', false )`: `ET\Builder\FrontEnd\Assets\DynamicAssets\DynamicAssetsCache::advance_publication_epoch()` and `ET_Core_PageResource::remove_static_resources( 'all', 'all', true )`, each behind `class_exists`/`method_exists`. Always ends with `do_action( 'rdp_caches_cleared' )`.

- [ ] **Step 1: Write failing tests.** Fixture helper `rdp_fixture_presets()` writes:

```php
update_option( 'et_divi_builder_global_presets_d5', [
	'module' => [
		'divi/button' => [ 'default' => 'p1', 'items' => [ 'p1' => [ 'id' => 'p1' ], 'p2' => [ 'id' => 'p2' ] ] ],
		'divi/text'   => [ 'default' => 'p3', 'items' => [ 'p3' => [ 'id' => 'p3' ] ] ],
	],
	'group' => [
		'divi/font' => [ 'default' => 'g1', 'items' => [ 'g1' => [ 'id' => 'g1' ] ] ],
	],
], false );
update_option( 'et_divi_builder_global_presets_ng', [ 'et_pb_button' => [ 'default' => 'd1', 'presets' => [ 'd1' => [], 'd2' => [] ] ] ], false );
update_option( 'et_divi_builder_global_presets_history_ng', (object) [ 'history' => [ [ 1 ] ], 'index' => 0 ], false );
update_option( 'et_divi_builder_presets_history_item_0', [ 1 ], false );
update_option( 'et_divi_builder_presets_history_meta', [ 'index' => 0, 'size' => 1 ], false );
update_option( 'et_divi_builder_is_legacy_presets_imported_to_d5', '', false );
```

Tests:
- `test_remove_element_presets_keeps_groups`: `remove_d5_presets('module')` returns `3`. The option still has `group` with `g1` and no `module` key.
- `test_remove_group_presets_keeps_modules`: returns `1`, `module` intact, no `group` key.
- `test_remove_all_d5_presets_deletes_option`: `remove_d5_presets(null)` returns `4`; `get_option(...) === false`.
- `test_clear_d4_leftovers_removes_whole_history_unit_and_flags_import`: returns `2`. All of `_ng`, `_history_ng`, `history_item_0`, `history_meta` are `false`, and the flag is `'yes'`.
- `test_remove_d4_presets_does_not_set_flag`: flag stays `''`.
- `test_remove_presets_when_missing_returns_zero`: delete all fixtures, every method returns `0`, no warnings.
- `test_clear_caches_fires_action_and_respects_skip`: hook `rdp_caches_cleared` with a counter, call `clear_caches()`, counter `=== 1`.
- `test_d4_history_does_not_respawn`: after `clear_d4_preset_leftovers()`, when `ET_Builder_Global_Presets_History` exists, build an instance with `ReflectionClass::newInstanceWithoutConstructor()` and invoke its protected `_split_history_storage()` through reflection (the singleton is already constructed in the request). Then no `et_divi_builder_presets_history_item_%` rows exist (`$wpdb->get_var` COUNT `=== '0'`), and the meta is either `false` or has `size === 0`. Divi legitimately re-creates an empty meta `{index:-1,size:0}`; that's fine. This proves the anti-goal from spec §Constraints. Also store `_history_ng` in the fixture as an object (`(object) [ 'history' => [ [1] ], 'index' => 0 ]`), as Divi does.

- [ ] **Step 2: Run, expect FAIL** (`run.php presets`)
- [ ] **Step 3: Implement the methods above**
- [ ] **Step 4: Run, expect `OK`** for the preset tests and the Task 1 tests
- [ ] **Step 5: Commit** `feat: add preset reset steps`

---

### Task 3: `RDP_Resetter`, variables, modes, groups

**Files:**
- Modify: `includes/class-rdp-resetter.php`
- Create: `tests/php/test-resetter-variables.php`

**Interfaces:**
- Consumes: `RDP_Store`
- Produces (`public static`):
  - `const TYPES = [ 'colors', 'fonts', 'gradients', 'images', 'links', 'numbers', 'strings' ];`
  - `remove_colors(): int`. Count = items in `et_divi['et_global_data']['global_colors']`. Sets `theme_set( 'et_global_data', [ 'global_colors' => [] ] )` and `theme_unset( 'et_global_colors' )`.
  - `remove_variable_type( string $type ): int`. For non-color types: unset `$type` from `global_variables`; count = all items whatever their status. Throws `InvalidArgumentException` for an unknown type or `colors`.
  - `remove_all_variables(): int`. `remove_colors()` + delete `global_variables`; returns combined count.
  - `remove_type_configuration( string $type ): int`. Unset `$type` from `variable_configuration`; returns modes + groups removed for it.
  - `remove_all_configuration(): int`. Delete `variable_configuration`; returns modes + groups removed.
  - `bake_default_modes(): int`. See algorithm below; returns variables updated.
  - `remove_modes(): int`. For each type: unset `modes` and `defaultModeId`, keep `groups`; drop a type entry that ends up empty. Returns modes removed.
  - `remove_groups(): int`. For each type: unset `groups`, keep modes; drop empty type entries. Returns groups removed.
  - Counters: `count_variables( string $type ): array{active:int, archived:int}` (colors: `inactive` counts as archived; anything other than `archived`/`inactive` counts as active), `count_modes(): int`, `count_groups(): int`, `count_bakeable(): int` (what `bake_default_modes()` would update).

**Bake algorithm** (not determined by the signature):

```
$config = RDP_Store::get( 'variable_configuration' )
for each $type => $c in $config with non-empty $c['modes'] and $c['defaultModeId']:
    $default = the mode whose id === $c['defaultModeId']; skip type if none
    for each $id => $definition in (array) $default['definitions'] (cast stdClass to array):
        skip if $type === 'colors' && isset( GlobalData::$customizer_colors[$id] )
        skip if $type === 'fonts'  && isset( GlobalData::$customizer_fonts[$id] )   (guard with class_exists)
        colors: target = et_global_data['global_colors'][$id]['color']
        other:  target = global_variables[$type][$id]['value']
        skip if the target item does not exist (never create items)
        if target !== $definition: write it, count++
save changed stores once each
```

- [ ] **Step 1: Write failing tests.** Fixture `rdp_fixture_variables()`:

```php
update_option( 'et_divi_global_variables', [
	'numbers'   => [ 'gvid-n1' => [ 'id' => 'gvid-n1', 'value' => '10px', 'status' => 'active' ], 'gvid-n2' => [ 'id' => 'gvid-n2', 'value' => '2', 'status' => 'archived' ] ],
	'gradients' => [ 'gvid-g1' => [ 'id' => 'gvid-g1', 'value' => 'x', 'status' => 'archived' ] ],
	'fonts'     => [ 'gvid-f1' => [ 'id' => 'gvid-f1', 'value' => 'Inter', 'status' => 'active' ] ],
], false );
RDP_Store::theme_set( 'et_global_data', [ 'global_colors' => [
	'gcid-a' => [ 'id' => 'gcid-a', 'color' => '#000', 'status' => 'active' ],
	'gcid-b' => [ 'id' => 'gcid-b', 'color' => '#111', 'status' => 'inactive' ],
] ] );
RDP_Store::theme_set( 'et_global_colors', [ 'gcid-old' => [ 'color' => '#fff' ] ] );
update_option( 'et_divi_variable_configuration', [
	'numbers' => [ 'defaultModeId' => 'vm-desk', 'modes' => [
		[ 'id' => 'vm-desk', 'enabled' => true, 'definitions' => [ 'gvid-n1' => '12px', 'gvid-gone' => '1px' ] ],
		[ 'id' => 'vm-mob',  'enabled' => true, 'definitions' => [ 'gvid-n1' => '8px' ] ],
	], 'groups' => [ [ 'id' => 'vg-sp', 'label' => 'Spacing', 'variableIds' => [ 'gvid-n1' ] ] ] ],
	'colors'  => [ 'defaultModeId' => 'vm-light', 'modes' => [
		[ 'id' => 'vm-light', 'enabled' => true, 'definitions' => [ 'gcid-a' => '#222', 'gcid-primary-color' => '#f00' ] ],
	], 'groups' => [] ],
], false );
```

Tests:
- `test_remove_variable_type_removes_archived_too`: `remove_variable_type('gradients')` returns `1`; `gradients` key gone, `numbers` intact.
- `test_remove_colors_empties_but_keeps_key_and_drops_legacy`: returns `2`. `theme_get('et_global_data') === ['global_colors'=>[]]`, `theme_get('et_global_colors') === null`, and `et_divi['divi_color_palette']` is unchanged (set it in the fixture first).
- `test_colors_do_not_reconvert_after_reset`: after `remove_colors()`, call `ET\Builder\Packages\GlobalData\GlobalData::maybe_convert_global_colors_data()` (when the class exists); `global_colors` is still `[]`.
- `test_remove_all_variables`: returns `6` (2 colors + 2 numbers + 1 gradient + 1 font); `global_variables` option is `false`.
- `test_remove_type_configuration`: `remove_type_configuration('numbers')` returns `3` (2 modes + 1 group); `colors` config intact.
- `test_remove_modes_keeps_groups`: `remove_modes()` returns `3`. `numbers` keeps `groups` with no `modes`/`defaultModeId`; `colors` (no groups) is removed entirely.
- `test_remove_groups_keeps_modes`: returns `1`; `numbers.modes` still has 2 entries.
- `test_bake_writes_default_mode_values`: `bake_default_modes()` returns `2`; `gvid-n1.value === '12px'`, `gcid-a.color === '#222'`.
- `test_bake_skips_missing_and_customizer_ids`: after bake there's no `gvid-gone` in numbers and no `gcid-primary-color` in `global_colors`; `count_bakeable()` before bake `=== 2`.
- `test_counts`: `count_variables('numbers') === ['active'=>1,'archived'=>1]`, `count_variables('colors') === ['active'=>1,'archived'=>1]`, `count_modes() === 3`, `count_groups() === 1`.
- `test_variable_steps_when_options_missing_return_zero`: delete all three stores; every method returns `0`/zeros, no warnings.

- [ ] **Step 2: Run, expect FAIL** (`run.php variable`)
- [ ] **Step 3: Implement**
- [ ] **Step 4: Run full PHP suite, expect `OK`**
- [ ] **Step 5: Commit** `feat: add variable, mode and group reset steps`

---

### Task 4: `RDP_Actions` registry and `RDP_Rest`

**Files:**
- Create: `includes/class-rdp-actions.php`, `includes/class-rdp-rest.php`, `tests/php/test-rest.php`
- Modify: `reset-divi-presets.php` (require + `add_action( 'rest_api_init', [ 'RDP_Rest', 'register' ] )`)

**Interfaces:**
- Consumes: `RDP_Resetter` (Tasks 2–3)
- Produces:
  - `RDP_Actions::context(): string`. Returns `'d5'`, `'d4'` or `''`, using the v1 logic (`get_template() === 'Divi'` and `et_builder_d5_enabled()`).
  - `RDP_Actions::all(): array<string, array>`. Only actions available in the current context. Shape per action: `[ 'id', 'label', 'group' => 'presets'|'variables'|'modes'|'d4', 'warning', 'steps' => [ [ 'id', 'label', 'run' => callable(): int ] ], 'counts' => callable(): array<array{label:string,value:int}> ]`
  - `RDP_Actions::get( string $id ): ?array`
  - `RDP_Actions::public_list(): array`. Same as `all()` but without callables, and steps as `[id,label]`. Fed to JS.
  - REST: `GET rdp/v1/actions/(?P<id>[a-z0-9_]+)/preview` → `{ id, label, warning, counts: [{label,value}], steps: [{id,label}] }`. `POST rdp/v1/actions/(?P<id>[a-z0-9_]+)/steps/(?P<step>[a-z0-9_.]+)` → `{ ok: true, step, removed: int }`. Unknown action/step → `404` `rdp_not_found`. Every route: `permission_callback` → `current_user_can( 'manage_options' )`.

Registry contents (ids, labels, steps in order; step ids → resetter call). Every action ends with step `cache` "Clearing cached CSS" → `clear_caches()` returning `0`:

| id | label | group | steps before `cache` |
|---|---|---|---|
| `d5_element_presets` | Reset Element Presets | presets | `presets.module` "Removing element presets" → `remove_d5_presets('module')`; `legacy.d4` "Removing Divi 4 preset leftovers" → `clear_d4_preset_leftovers()` |
| `d5_group_presets` | Reset Option Group Presets | presets | `presets.group` "Removing option group presets" → `remove_d5_presets('group')` |
| `d5_all_presets` | Reset All Presets | presets | `presets.all` "Removing all presets" → `remove_d5_presets(null)`; `legacy.d4` as above |
| `gv_colors` | Reset Global Colors | variables | `vars.colors` "Removing global colors" → `remove_colors()`; `config.colors` "Removing color modes & groups" → `remove_type_configuration('colors')` |
| `gv_{type}` for fonts, gradients, images, links, numbers, strings | Reset Global Fonts / Gradients / Images / Links / Numbers / Text | variables | `vars.{type}` "Removing global {label}" → `remove_variable_type`; `config.{type}` "Removing {label} modes & groups" → `remove_type_configuration` |
| `gv_all` | Reset All Global Variables | variables | `vars.all` "Removing all global variables" → `remove_all_variables()`; `config.all` "Removing all modes & groups" → `remove_all_configuration()` |
| `gv_modes` | Reset Variable Modes | modes | `modes.bake` "Keeping default mode values" → `bake_default_modes()`; `modes.remove` "Removing variable modes" → `remove_modes()` |
| `gv_groups` | Reset Variable Groups | modes | `groups.remove` "Removing variable groups" → `remove_groups()` |
| `d4_presets` (D4 context only) | Reset Divi 4 Presets | d4 | `d4.presets` "Removing Divi 4 presets & history" → `remove_d4_presets()` |

Preview counts (labels exact): presets → `Element presets`, `Option group presets` (only those relevant to the action). Variables → `Active`, `Archived / inactive`. `gv_all` gets one pair per type, labelled `{Type}: active` / `{Type}: archived`, skipping zeros. Modes → `Modes`, `Variables keeping their default value`. Groups → `Groups`. Warning: presets/d4 use the preset copy; the rest use the variable copy (Global Constraints).

- [ ] **Step 1: Write failing tests** using `rest_do_request( new WP_REST_Request( … ) )` with `rdp_as_admin()`, after re-using the fixtures from Tasks 2–3 (move the fixture helpers into `tests/php/fixtures.php`, required by `run.php`):
  - `test_actions_list_in_d5_context`: `array_keys( RDP_Actions::all() )` equals the 13 D5 ids in table order. `d4_presets` isn't among them.
  - `test_rest_preview_shape`: preview `d5_element_presets` → status 200, `counts[0] === ['label'=>'Element presets','value'=>3]`, step ids `['presets.module','legacy.d4','cache']`, warning equals the preset copy.
  - `test_rest_step_runs_and_reports`: POST `gv_gradients/steps/vars.gradients` → 200, `removed === 1`, gradients gone.
  - `test_rest_step_is_idempotent`: run the same POST twice → both 200, second `removed === 0`.
  - `test_rest_unknown_action_or_step_404`: `nope/preview` → 404; `gv_all/steps/presets.module` → 404.
  - `test_rest_requires_manage_options`: `rdp_as_editor()`, preview → 403; POST → 403; options unchanged.
- [ ] **Step 2: Run, expect FAIL** (`run.php rest`)
- [ ] **Step 3: Implement both classes**
- [ ] **Step 4: Run full PHP suite, expect `OK`**
- [ ] **Step 5: Commit** `feat: add action registry and REST endpoints`

---

### Task 5: Shortcuts: `RDPKeys` (JS) and `RDP_Shortcuts` (PHP)

**Files:**
- Create: `assets/js/rdp-keys.js`, `tests/js/keys.test.js`, `includes/class-rdp-shortcuts.php`, `tests/php/test-shortcuts.php`
- Modify: `reset-divi-presets.php` (require)

**Interfaces:**
- Produces (JS, UMD: `module.exports` in Node, `window.RDPKeys` in browser):
  - `fromEvent(e: {code, key, ctrlKey, altKey, shiftKey, metaKey}): string` → canonical combo. Returns `''` for modifier-only presses (`code` starting `Shift`/`Control`/`Alt`/`Meta`/`OS`). Key from `code`: `KeyA`→`A`, `Digit1`→`1`, `F1`–`F12` as is, otherwise the raw `code`.
  - `normalize(combo: string): string`. Canonicalizes order/case (`shift+alt+r` → `Alt+Shift+R`). Returns `''` if invalid (no key, more than one key, or no Ctrl/Alt/Meta).
  - `format(combo: string, isMac: boolean): string`. Mac: `⌃⌥⇧⌘` glyphs then the key, no separators (`Alt+Shift+R` → `⌥⇧R`). Otherwise the `+` form with `Meta` shown as `Win`.
  - `isEditable(target): boolean`. True for `input` (except types button/checkbox/radio/submit/reset), `textarea`, `select`, `[contenteditable]` / `isContentEditable`.
  - `shouldHandle(e, combo: string): boolean`. True when `fromEvent(e) === combo && combo !== ''`, and the target isn't editable unless the combo contains (`Ctrl` or `Meta`) and `Alt`.
  - `RESERVED: string[]`: `Ctrl+`/`Meta+` with each of `S Z Y C V X A P F R W T N L Q B I U`, plus `Ctrl+Shift+Z`, `Meta+Shift+Z`, `Ctrl+Shift+R`, `Meta+Shift+R`.
  - `isReserved(combo): boolean`
- Produces (PHP):
  - `RDP_Shortcuts::defaults(): array<string,string>`. `palette` ⇒ `Alt+Shift+R`, every `RDP_Actions::all()` id ⇒ `''`.
  - `RDP_Shortcuts::for_user( int $user_id ): array<string,string>`. Defaults merged with user meta `rdp_shortcuts`; unknown ids dropped.
  - `RDP_Shortcuts::is_valid( string $combo ): bool`. `''` or matches `/^(Ctrl\+)?(Alt\+)?(Shift\+)?(Meta\+)?([A-Z0-9]|F([1-9]|1[0-2])|[A-Z][A-Za-z]+)$/` with at least one of Ctrl/Alt/Meta.
  - `RDP_Shortcuts::save( int $user_id, array $input ): true|WP_Error`. Drop unknown ids. Error `rdp_invalid_shortcut` (with action id) for an invalid combo, `rdp_duplicate_shortcut` for the same non-empty combo on two ids. Stores only values that differ from defaults.
  - `RDP_Shortcuts::reset( int $user_id ): void`. Deletes the meta.

- [ ] **Step 1: Write failing Node tests `tests/js/keys.test.js`** (`node:test` + `node:assert/strict`):
  - `fromEvent` → `{code:'KeyR',altKey:true,shiftKey:true}` → `'Alt+Shift+R'`; `{code:'Digit1',ctrlKey:true}` → `'Ctrl+1'`; `{code:'ShiftLeft',shiftKey:true}` → `''`; `{code:'Slash',metaKey:true}` → `'Meta+Slash'`.
  - `normalize`: `'shift+alt+r'` → `'Alt+Shift+R'`; `'Shift+R'` → `''`; `'Alt'` → `''`; `'Alt+R+T'` → `''`.
  - `format`: `('Alt+Shift+R', true)` → `'⌥⇧R'`; `('Ctrl+Meta+K', false)` → `'Ctrl+Win+K'`.
  - `shouldHandle ignores editable targets`: target `{tagName:'TEXTAREA'}` with Alt+Shift+R → `false`; same with Ctrl+Alt+R and combo `'Ctrl+Alt+R'` → `true`; target `{tagName:'DIV', isContentEditable:true}` with Alt+Shift+R → `false`; target `{tagName:'DIV'}` → `true`.
  - `isReserved('Meta+S') === true`, `isReserved('Alt+Shift+R') === false`.
- [ ] **Step 2: Write failing PHP tests `tests/php/test-shortcuts.php`**: defaults (`palette` is `Alt+Shift+R`, `gv_modes` is `''`); `save` with `['gv_all'=>'Alt+Shift+V']` then `for_user` returns it; `save` with `['gv_all'=>'Shift+V']` → `WP_Error` code `rdp_invalid_shortcut`; two ids with `Alt+Shift+V` → `rdp_duplicate_shortcut`; unknown id dropped; `reset` restores defaults.
- [ ] **Step 3: Run both, expect FAIL** (`node --test tests/js/`, `run.php shortcut`)
- [ ] **Step 4: Implement `rdp-keys.js` and `class-rdp-shortcuts.php`**
- [ ] **Step 5: Run both, expect PASS**
- [ ] **Step 6: Commit** `feat: add shortcut helpers and per-user shortcut storage`

---

### Task 6: Admin bar, asset loading, remove v1 code

**Files:**
- Create: `includes/class-rdp-admin-bar.php`, `tests/php/test-admin-bar.php`
- Modify: `reset-divi-presets.php`: delete the whole v1 `Reset_Divi_Presets` class (GET handlers, nonce URLs, `rdp_notice` notices, inline `alert` script, separator CSS). Bump header + `RDP_VERSION` to `2.0.0`; update the header description to mention variables, modes and groups. Boot: `RDP_Rest`, `RDP_Admin_Bar::init()`, `RDP_Settings_Page::init()` (Task 8 creates it; guard with `class_exists` until then).

**Interfaces:**
- Consumes: `RDP_Actions::all()`, `RDP_Actions::public_list()`, `RDP_Shortcuts::for_user()`, `RDPKeys.format` (JS)
- Produces:
  - `RDP_Admin_Bar::init(): void`. Hooks `admin_bar_menu` (priority 100), `wp_enqueue_scripts`, `admin_enqueue_scripts`.
  - `RDP_Admin_Bar::add_nodes( WP_Admin_Bar $bar ): void`. Root id `rdp-root`, title "Reset Divi Presets". Group parents: `rdp-group-presets` "Divi 5 Presets", `rdp-group-variables` "Divi 5 Global Variables", `rdp-group-modes` "Variable Modes & Groups"; D4: action nodes directly under root. Action node id `rdp-action-{id}` (so the `<li>` is `#wp-admin-bar-rdp-action-{id}`; JS reads the action id from it), `href` `#`, `meta['class']` `rdp-action` ("Reset All …" nodes: `rdp-action rdp-separated`). Title: `<span class="rdp-label">{esc label}</span><span class="rdp-hint" data-rdp-shortcut="{esc combo}"></span>`.
  - Enqueue (only if `is_admin_bar_showing() && current_user_can('manage_options') && RDP_Actions::context() !== ''`): scripts `rdp-keys` and `rdp-ui` (deps `rdp-keys`, in footer, ver `RDP_VERSION`). `wp_localize_script( 'rdp-ui', 'RDP_DATA', [ 'restRoot' => esc_url_raw( rest_url( 'rdp/v1/' ) ), 'nonce' => wp_create_nonce( 'wp_rest' ), 'actions' => RDP_Actions::public_list(), 'shortcuts' => RDP_Shortcuts::for_user( get_current_user_id() ), 'isVisualBuilder' => bool, 'cssUrl' => RDP_URL . 'assets/css/rdp-popup.css?ver=' . RDP_VERSION, 'settingsUrl' => admin_url( 'tools.php?page=reset-divi-presets' ), 'i18n' => [ …all popup strings… ] ] )`. `isVisualBuilder` = `isset( $_GET['et_fb'] )` (top window; the app iframe has no admin bar, so nothing gets enqueued there). Admin bar CSS for `.rdp-separated` and `.rdp-hint` (dimmed, right-aligned) via `wp_add_inline_style( 'admin-bar', … )`.

- [ ] **Step 1: Write failing tests** (build a `WP_Admin_Bar`, call `add_nodes`, inspect `get_node`):
  - `test_d5_menu_tree`: nodes `rdp-root`, the three group parents, `rdp-action-gv_gradients` (parent `rdp-group-variables`), `rdp-action-gv_modes` (parent `rdp-group-modes`); no `rdp-action-d4_presets`.
  - `test_action_node_carries_hint`: node `rdp-action-gv_all` exists, its `meta['class']` contains `rdp-separated`, and its title contains `data-rdp-shortcut=""`; the root title contains `data-rdp-shortcut="Alt+Shift+R"` (palette hint).
  - `test_no_menu_or_assets_for_editor`: as editor, `add_nodes` adds no `rdp-root`; after `do_action('wp_enqueue_scripts')`, `wp_script_is('rdp-ui','enqueued') === false`.
  - `test_v1_get_action_is_inert`: set `$_GET['action']='reset_all_global_variables'` with a valid v1 nonce, `do_action('init')`; the fixture variables are still present.
- [ ] **Step 2: Run, expect FAIL**
- [ ] **Step 3: Implement; remove v1 class**
- [ ] **Step 4: Run full PHP suite, expect `OK`.** Then `php -l` on every PHP file.
- [ ] **Step 5: Commit** `feat: admin bar menu for v2 and remove v1 GET handlers`

---

### Task 7: Popup UI, command palette, runner, listeners

**Files:**
- Create: `assets/js/rdp-ui.js`, `assets/css/rdp-popup.css`

**Interfaces:**
- Consumes: `window.RDP_DATA` (Task 6), `window.RDPKeys` (Task 5), REST (Task 4)
- Produces (on `window.RDP`, so you can drive it from the console during verification): `RDP.open( actionId: string ): Promise<void>`, `RDP.palette(): void`, `RDP.close(): void`

Behaviour:
- **Host:** one `<div id="rdp-host">` on `document.body`, `attachShadow({mode:'open'})`, containing `<link rel="stylesheet" href={cssUrl}>` and the UI. Host style: `position:fixed; inset:0; z-index:2147483000` only while open. `role="dialog"`, `aria-modal="true"`, `aria-labelledby` set to the title. Focus is trapped while open, and focus goes back to the previous element on close.
- **Triggers:** click inside `#wpadminbar` whose `closest('li[id^="wp-admin-bar-rdp-action-"]')` matches (delegate on `document`, `preventDefault`) → `open(id)` with `id` taken from the li id suffix. Keydown listener (capture phase) on `document` and on every same-origin `iframe`'s `contentDocument`: attach on `load`, watch for new/reloaded iframes with a `MutationObserver`, and skip cross-origin iframes silently (try/catch). For each key: `palette` combo → `palette()`; an action combo → `open(id)`. Uses `RDPKeys.shouldHandle`. On match: `preventDefault()` + `stopPropagation()`. Ignore keys while the popup is open, except `Esc`/`Tab`/`Enter`/arrows inside it.
- **Hints:** on load, fill each `.rdp-hint[data-rdp-shortcut]` in the admin bar with `RDPKeys.format(combo, isMac)`; the root node title gets the palette hint.
- **Confirm stage:** `GET preview` (show a spinner until it returns). Title = label, counts as a two-column list (counts of 0 shown as "None"). Warning text; in the VB, also the VB copy. Buttons [Cancel] [Reset] (red, focused last; Cancel focused first). `Esc` or a click on the backdrop = cancel. When all counts are 0: show "Nothing to reset." and only [Close].
- **Progress stage:** list of steps (○ pending, ● running with a spinner, ✓ done, ✕ failed) + a bar of `done/total` (CSS width transition). Run steps one after another with `fetch( restRoot + 'actions/'+id+'/steps/'+step, { method:'POST', headers:{ 'X-WP-Nonce': nonce } })`. Total removed = sum of `removed`. On a non-2xx response or network error: mark the step ✕, show the server `message` and [Retry] (re-runs from the failed step) [Close]. `Esc`/backdrop are disabled while steps run.
- **Result stage:** "Done. {n} items removed." (or "Done. Nothing needed removing.") + [Close]. In the VB: "Reloading builder…" and `window.top.location.reload()` after 1200 ms instead of [Close].
- **Palette:** a search input plus a list of `public_list()` grouped by `group` with headers ("Presets", "Global Variables", "Modes & Groups", "Divi 4"), each row showing its formatted shortcut. Type to filter (case-insensitive substring on label), ↑/↓ to move, Enter → `open(id)` (closes the palette first), Esc closes. Footer link "Customize shortcuts" → `settingsUrl`.
- **Look:** card `#1d2327` background, `#f0f0f1` text, accent `#2271b1`, destructive `#d63638`, radius 8px, width `min(440px, 92vw)`, system font stack, and `prefers-reduced-motion` disables transitions. All strings come from `RDP_DATA.i18n`.

- [ ] **Step 1: Implement `rdp-ui.js` and `rdp-popup.css`**
- [ ] **Step 2: Syntax check:** `node --check assets/js/rdp-ui.js` → no output
- [ ] **Step 3: Browser verification (Claude in Chrome, new tab), against a seeded fixture.** Seed first: `wp eval` writing one archived and one active `gradients` variable (ids `gvid-rdptest1`, `gvid-rdptest2`) into `et_divi_global_variables`. **Back up first:** `wp option get et_divi_global_variables --format=json > /private/tmp/claude-501/s/119351091999/scratchpad/gv-backup.json` before any real reset.
  1. wp-admin dashboard: click Reset Divi Presets → Divi 5 Global Variables → Reset Global Gradients. The popup shows counts with Archived ≥ 1. Cancel → nothing changed (`wp option get` shows the seeded ids).
  2. Front end `https://d5.test/`: press `Alt+Shift+R`, the palette opens, type "grad", Enter, Reset. All steps get ✓, result shown, and the gradients key is gone (`wp eval`).
  3. VB (`?et_fb=1` on a page): seed again, press `Alt+Shift+R` **after clicking inside the layout canvas** (focus in the iframe), run the reset, and the builder reloads. Then save the page in the builder and check that gradients didn't come back.
  4. In the VB, click into a Text module and type Alt+Shift+R → no palette.
  5. Check the popup still looks right with Divi's builder CSS loaded, and the admin bar still looks right with the popup closed.
  6. Restore the backup: `wp option update et_divi_global_variables --format=json < …/gv-backup.json`.
  Record any defect, fix, repeat.
- [ ] **Step 4: Commit** `feat: styled reset popup, progress runner and command palette`

---

### Task 8: Settings page and shortcut recorder

**Files:**
- Create: `includes/class-rdp-settings-page.php`, `assets/js/rdp-settings.js`, `assets/css/rdp-settings.css`, `tests/php/test-settings-page.php`
- Modify: `reset-divi-presets.php` (require + init)

**Interfaces:**
- Consumes: `RDP_Shortcuts::*`, `RDP_Actions::public_list()`, `RDPKeys` (`fromEvent`, `normalize`, `format`, `isReserved`)
- Produces:
  - `RDP_Settings_Page::init()`: `admin_menu` → `add_management_page( 'Reset Divi Presets', 'Reset Divi Presets', 'manage_options', 'reset-divi-presets', [ self::class, 'render' ] )`. `admin_post_rdp_save_shortcuts` → `handle_save()`, `admin_post_rdp_reset_shortcuts` → `handle_reset()`.
  - `RDP_Settings_Page::handle_save(): void`: capability + `check_admin_referer( 'rdp_save_shortcuts' )`, `RDP_Shortcuts::save( get_current_user_id(), (array) $_POST['rdp_shortcuts'] )`, then redirect to the page with `&rdp_saved=1` or `&rdp_error={code}&rdp_field={id}`. For testing, the redirect URL is returned by `RDP_Settings_Page::process_save( array $post ): string` and `handle_save` only redirects.
  - Page: intro line ("Shortcuts are personal; each admin sets their own."), then a table with a Palette row first and then one row per action grouped as in the palette. Columns: Action | Shortcut (read-only text input + [Record] + [Clear]) | warning cell. [Save shortcuts] and [Reset to defaults] (separate form). Notices from `rdp_saved` / `rdp_error`.
  - Recorder (`rdp-settings.js`): [Record] focuses the field and captures the next keydown through `RDPKeys.fromEvent` (Esc cancels, Backspace clears). It rejects combos `normalize` returns `''` for, with the inline message "Use Ctrl, Alt or ⌘ plus a key." It shows "Already used by {label}" (blocks submit) on a duplicate, and "Also used by your browser or Divi" (non-blocking) when `isReserved`. The display uses `format`; the hidden input holds the canonical value.

- [ ] **Step 1: Write failing tests:** `process_save` as admin with `['rdp_shortcuts'=>['gv_all'=>'Alt+Shift+V']]` returns a URL containing `rdp_saved=1` and meta stored. With `Shift+V` → URL containing `rdp_error=rdp_invalid_shortcut&rdp_field=gv_all`. As editor → `wp_die` caught as failure path (assert it throws `WPDieException` or returns `''`, whichever you implement, using a `wp_die_handler` filter that throws).
- [ ] **Step 2: Run, expect FAIL; implement; run full suite, expect `OK`**
- [ ] **Step 3: Browser check:** Tools → Reset Divi Presets. Record `Alt+Shift+G` for Reset Global Gradients and save. The admin bar hint shows `⌥⇧G`, and pressing it on the front end opens the gradients popup (Cancel). Recording `Meta+S` shows the reserved warning. Assigning `Alt+Shift+G` to a second action blocks save. Reset to defaults clears it.
- [ ] **Step 4: Commit** `feat: shortcut settings page with key recorder`

---

### Task 9: End-to-end verification, README, version

**Files:**
- Modify: `README.md`

- [ ] **Step 1: Full test run:** `node --test tests/js/` and `wp eval-file …/tests/php/run.php` → both pass. `php -l` on every PHP file passes.
- [ ] **Step 2: Real-data before/after on the local site** (this answers the spec's "verify the inactive suspicion"). Back up everything first: `wp db export /private/tmp/claude-501/s/119351091999/scratchpad/d5-before-rdp.sql`. Then for each of `d5_all_presets`, `gv_all`: run it through the popup, then in one `wp eval`: confirm `et_divi_builder_global_presets_d5`, `et_divi_global_variables`, `et_divi_variable_configuration`, `et_divi_builder_global_presets_ng`, `et_divi_builder_global_presets_history_ng` and `et_divi_builder_presets_history_*` are `false`, and `et_divi['et_global_data'] === ['global_colors'=>[]]`. Load the front end, open and save the VB, reload, and re-check: still empty. Then **restore** with `wp db import` of that file and confirm the preset count matches the pre-test value (111 module / 81 group).
- [ ] **Step 3: Update `README.md`:** version 2.0.0, new menu tree (with Gradients and Variable Modes & Groups), the data map from spec §Actions table (by option name), the popup, shortcuts (default `Alt+Shift+R` palette, Tools → Reset Divi Presets), the "pages and presets keep references" warning, and the "VB reloads, unsaved changes lost" note.
- [ ] **Step 4: Commit** `docs: README for v2.0.0`
