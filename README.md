# Reset Divi Presets & Global Variables

- **Author:** Eduard Ungureanu
- **Version:** 2.0.0
- **Requires:** Divi 5.0 or later; tested with Divi 5.20.1 (Divi 4 is supported for the legacy preset reset only)
- **Requires PHP:** 7.1
- **Capability:** `manage_options` (administrators)
- **License:** GPLv2 or later ([license text](https://www.gnu.org/licenses/gpl-2.0.html))

Reset Divi presets, global variables, variable modes and variable groups from the admin bar, a command palette or your own keyboard shortcuts, on the front end, in wp-admin and inside the Visual Builder. Every reset shows what will be removed first and reports progress step by step.

## Installation

1. Make sure the Divi theme is installed and active.
2. Upload the plugin folder to `/wp-content/plugins/` and activate it. Activation is refused if Divi is not the active theme.
3. The **Reset Divi Presets** menu appears in the admin bar.

## Menu

**Divi 5**

```
Reset Divi Presets
├── Divi 5 Presets
│   ├── Reset Element Presets
│   ├── Reset Option Group Presets
│   └── Reset All Presets
├── Divi 5 Global Variables
│   ├── Reset Global Colors
│   ├── Reset Global Fonts
│   ├── Reset Global Gradients
│   ├── Reset Global Images
│   ├── Reset Global Links
│   ├── Reset Global Numbers
│   ├── Reset Global Text
│   └── Reset All Global Variables
└── Variable Modes & Groups
    ├── Reset Variable Modes
    └── Reset Variable Groups
```

**Divi 4:** the menu only offers **Reset Divi 4 Presets**.

## What each reset removes

Names starting with `et_divi_` below are rows in `wp_options` (the prefix follows the Divi shortname). Names written as `et_divi['key']` are keys inside the `et_divi` theme options array, which is a single `wp_options` row.

| Action | Removes |
|---|---|
| Reset Element Presets | `module` presets in `et_divi_builder_global_presets_d5`, plus the legacy Divi 4 preset data (`…_global_presets_ng` and its history) so it cannot re-migrate as element presets. Also sets `et_divi_builder_is_legacy_presets_imported_to_d5` to `yes` |
| Reset Option Group Presets | `group` presets in `et_divi_builder_global_presets_d5` |
| Reset All Presets | the whole `et_divi_builder_global_presets_d5` option plus the same legacy Divi 4 data, and sets `et_divi_builder_is_legacy_presets_imported_to_d5` to `yes` |
| Reset Global Colors | colors in `et_divi['et_global_data']` (left present but empty) and `et_divi['et_global_colors']`, plus the color modes and groups in `et_divi_variable_configuration` |
| Reset Global Fonts / Gradients / Images / Links / Numbers / Text | that type's entries (active and archived) in `et_divi_global_variables`, plus that type's modes and groups in `et_divi_variable_configuration` |
| Reset All Global Variables | all of the above: colors, `et_divi_global_variables` and `et_divi_variable_configuration`. A final step (`colors.customizer`, "Restoring default theme colors") also sets the five Customizer-backed theme colors in `et_divi` back to Divi's defaults: `accent_color` `#2ea3f2`, `secondary_accent_color` `#2ea3f2`, `header_color` `#666666`, `font_color` `#666666`, `link_color` `#2ea3f2` |
| Reset Variable Modes | every mode and default-mode setting in `et_divi_variable_configuration`. Each variable first keeps its default-mode value as its base value, so the site looks the same. Groups are kept |
| Reset Variable Groups | every group in `et_divi_variable_configuration`. Variables become ungrouped. Modes are kept |
| Reset Divi 4 Presets | `et_divi_builder_global_presets_ng` and its history (Divi 4 only) |

After each reset Divi's caches and static resources are cleared. Resets are split into small idempotent steps, so a failed step can be retried.

Never touched: page and post content, the Divi Customizer fonts, and `et_divi['divi_color_palette']`. The five Customizer-backed theme colors are touched only by Reset All Global Variables, which restores them to Divi's defaults.

## The popup

Clicking a menu item or using a shortcut opens a popup:

1. **Confirm** - what will be removed (counts, including modes and groups) and the warnings below. Esc cancels.
2. **Progress** - each step is listed with a progress bar. On an error you can retry the step or close.
3. **Result** - a summary of how many items were reset. In the Visual Builder the builder then reloads.

## Keyboard shortcuts

- **Alt+Shift+R** (Option+Shift+R on Mac) opens a command palette listing every available action. Type to filter, use the arrow keys and Enter to run one.
- Every individual action is **unassigned by default**. Assign shortcuts at **Tools -> Reset Divi Presets** (press the keys in the Record field, Backspace clears). Shortcuts are stored per user.
- A shortcut needs Ctrl, Alt or Cmd/Win (Meta) plus a key. Duplicates inside the plugin are blocked; combos Divi, the browser or the OS commonly use give a warning.
- Shortcuts are ignored while you type in a field, unless they use Alt together with Ctrl or Cmd.

## Warnings

- Page content is never modified. Pages (and, after variable, mode or group resets, presets) keep their references to removed items and lose that styling.
- In the Visual Builder, unsaved changes are lost and the builder reloads after a reset.
- Resets cannot be undone. Take a database backup first.

## Changelog

### 2.0.0

- Rewritten for Divi 5: confirm popup with counts, step-by-step progress and result, replacing the old GET/nonce links.
- New: Global Gradients reset, Reset Variable Modes (keeps default-mode values), Reset Variable Groups.
- Fully clears variable configuration and legacy Divi 4 preset data so nothing is re-imported.
- Works in the Visual Builder, with reload after reset.
- Command palette (Alt+Shift+R) and per-user shortcuts per action, configured at Tools -> Reset Divi Presets.
- REST namespace `rdp/v1`, all endpoints require `manage_options`.

### 1.0.0

- Initial release: admin bar resets for Divi 4 presets, Divi 5 presets and Divi 5 global variables.

## License

GPLv2 or later.
