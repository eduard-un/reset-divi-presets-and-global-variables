# Reset Divi Presets v2.0.0: manual browser checks

Branch `feature/v2-divi5-overhaul`, at commit `fdf7f4f` or later. Site: `https://d5.test`, logged in as an admin.

These checks cover what the automated tests can't: Task 7 (popup, palette, keyboard), Task 8 (settings page and recorder) and Task 9 step 2 (a real-data reset run). For each step, write down **pass/fail and what you saw**, then send me the list. Screenshots help when something fails.

Parts A and B only change gradients and your own shortcuts, and both are restored at the end. Part C is optional and destructive: it wipes all presets and variables, then restores the whole DB from a dump.

---

## 0. Setup (once)

```bash
cd ~/Herd/d5
T=wp-content/plugins/reset-divi-presets-and-global-variables-main/docs/superpowers/testing
mkdir -p ~/rdp-test-backups
wp db export ~/rdp-test-backups/before-manual-tests.sql
wp option get et_divi_global_variables      --format=json > ~/rdp-test-backups/gv.json
wp option get et_divi_variable_configuration --format=json > ~/rdp-test-backups/vc.json
wp eval-file $T/rdp-check-state.php
```

Baseline when this was written (09 Dec 2026):
- 111 element presets and 81 option group presets
- 9 gradient ids
- 3 `et_divi_builder_presets_history_*` rows
- 65 global colors

Check that both JSON files are non-empty before continuing. Keep the `T` variable set in your shell; later steps use it.

---

## Part A: Popup, palette, keyboard (Task 7)

### A1. Admin-bar menu, then Cancel
1. Seed two test gradients: `wp eval-file $T/rdp-seed-gradients.php`. The output should list `gvid-rdptest1` and `gvid-rdptest2` alongside the real ones.
2. Go to wp-admin → Dashboard. In the admin bar, open **Reset Divi Presets → Divi 5 Global Variables → Reset Global Gradients**.
3. Expect:
   - A dark popup with a spinner, then a two-column count list. There should be an active row and an archived row: about 5 active and 6 archived, counting the 2 seeded gradients. Counts of 0 show as "None".
   - The text "Pages and presets using these will lose that styling."
   - Buttons [Cancel] and a red [Reset]. **Cancel has focus.**
4. Press Tab a few times. Focus should stay inside the popup.
5. Press **Esc**. The popup closes and focus returns to the admin bar.
6. Open it again and click the dark backdrop. It closes too.
7. `wp eval-file $T/rdp-check-state.php` should still list `gvid-rdptest1` and `gvid-rdptest2`, so nothing was removed.
8. Look at the admin bar while the popup is closed. **Reset Divi Presets** should show a dimmed `⌥⇧R` hint that doesn't break the layout. The "Reset All …" items have a separator line above them.

### A2. Front end: palette, then a real gradients reset
1. Open `https://d5.test/`. Click on an empty part of the page, not a form field.
2. Press **Alt+Shift+R**. The command palette opens with a search box and grouped rows: Presets / Global Variables / Modes & Groups.
3. Press ↑ and ↓. The highlight moves.
4. Type `grad`. Only "Reset Global Gradients" remains.
5. Press **Enter**. The palette closes and the gradients confirm popup opens.
6. Click **Reset**. Expect:
   - Steps flip from ○ to a spinner to ✓, and the progress bar fills.
   - Then "Done. N items removed.".
   - Esc and backdrop clicks do nothing while the steps run.
7. Click **Close**. Focus should return to where it was before you opened the palette.
8. `wp eval-file $T/rdp-check-state.php` should show `Gradient ids: (gradients key absent)` or an empty list.
9. Press Alt+Shift+R again and click **Customize shortcuts** in the palette footer. You land on Tools → Reset Divi Presets.

### A3. Visual Builder: reset with focus inside the canvas iframe
1. Re-seed: `wp eval-file $T/rdp-seed-gradients.php`
2. Create a throwaway page:
   `wp post create --post_type=page --post_status=draft --post_title='RDP manual test' --porcelain`
   Note the ID.
3. Open `https://d5.test/?page_id=<ID>&et_fb=1`. Add one Text module so there is something to save.
4. **Click inside the layout canvas** so focus is in the builder iframe. Press **Alt+Shift+R**. The palette should open.
5. Choose Reset Global Gradients. The confirm popup should also show "Unsaved changes in the builder will be lost. The builder will reload when the reset finishes."
6. Click **Reset**. Steps should get ✓, then "Reloading builder…", then the builder reloads after about 1 second.
7. In the reloaded builder, make a small change and **save** the page.
8. `wp eval-file $T/rdp-check-state.php` should still show no gradients. Saving the builder must not bring them back.

### A4. Visual Builder: the shortcut is ignored while typing
1. In the same builder, click into a Text module's text so the cursor is in the editor.
2. Press **Alt+Shift+R**. The palette must **not** open. On macOS a `‰` character may be typed; delete it.

### A5. Look and feel
- With Divi's builder CSS loaded, check that the popup and palette keep their styling: dark card, rounded corners, readable text, and Divi's fonts and borders don't bleed in.
- Check the admin bar in wp-admin, on the front end and in the builder with the popup closed. It should look normal.
- If your OS has "reduce motion" switched on, the progress bar shouldn't animate.

### A6. Restore (you said you'll do this)
```bash
wp option update et_divi_global_variables      --format=json < ~/rdp-test-backups/gv.json
wp option update et_divi_variable_configuration --format=json < ~/rdp-test-backups/vc.json
wp post delete <ID> --force
wp eval-file $T/rdp-check-state.php
```
Expect the 9 original gradient ids back, with no `gvid-rdptest*` entries.

---

## Part B: Settings page and recorder (Task 8)

Open **Tools → Reset Divi Presets**.

### B1. Layout
- The intro line reads: "Shortcuts are personal; each admin sets their own."
- The Palette row comes first and shows `⌥⇧R`. It's followed by the action rows grouped as Presets, Global Variables, then Modes & Groups. Each row has a warning cell.
- There are two buttons: [Save shortcuts] and [Reset to defaults].

### B2. Record a shortcut, save it, use it
1. On **Reset Global Gradients**, click [Record] and press **Alt+Shift+G**. The field shows `⌥⇧G`.
2. Click [Save shortcuts]. You should get a "saved" notice.
3. Open the admin bar menu. Reset Global Gradients should show the `⌥⇧G` hint.
4. Go to the front end and press **Alt+Shift+G**. The gradients confirm popup should open directly. **Click Cancel.**

### B3. Reserved combo warning, which doesn't block
- On another row, click [Record] and press **⌘S**. The field shows `⌘S` with the message "Also used by your browser or Divi". The browser's Save dialog must **not** open. Saving the form is still allowed.

### B4. Duplicate blocks save
- On a second action, record **Alt+Shift+G**. You should see "Already used by Reset Global Gradients", and Save should be blocked.

### B5. Invalid combo, Esc and Backspace
1. Click [Record] and press **Shift+V**. You should see "Use Ctrl, Alt or ⌘ plus a key.".
2. Press **Esc**. Recording is cancelled and the message disappears.
3. Click [Record] and press **Backspace**. The field clears.

### B6. The recorder isn't hijacked by the popup (fixed in `fdf7f4f`)
1. Record **Ctrl+Alt+X** on one action and save.
2. On a different action, click [Record] and press **Ctrl+Alt+X** again. You should get the duplicate warning, and **no reset popup should open.**

### B7. Reset to defaults
1. Click [Reset to defaults]. All action shortcuts clear and the Palette row is back to `⌥⇧R`.
2. To double-check, run `wp user meta get <your-user-id> rdp_shortcuts`. It should print nothing or a "not found" message.

---

## Part C (optional, destructive): real-data before and after (Task 9 step 2)

This is the run that tests the "inactive/D4 leftovers re-import" suspicion. **It wipes all presets and variables, then restores the whole DB from a dump. Anything you change on the site between C0 and C5 is lost.**

1. **C0. Fresh dump:** `wp db export ~/rdp-test-backups/before-reset-all.sql`
2. **C1.** Using the popup, run **Divi 5 Presets → Reset All Presets**.
3. **C2.** Using the popup, run **Divi 5 Global Variables → Reset All Global Variables**.
4. **C3.** Run `wp eval-file $T/rdp-check-state.php`. Expect:
   - All five option lines show `false`.
   - History rows: 0.
   - `et_global_data` reads `['global_colors' => []]`.
5. **C4.** Load the front end. Open the builder on any page, or create a throwaway draft as in A3, save it, then reload. Run `rdp-check-state.php` again; everything must **still** be empty. If anything has come back, note which line.
6. **C5. Restore:** `wp db import ~/rdp-test-backups/before-reset-all.sql`, then `rdp-check-state.php`. You should see 111 element presets and 81 option group presets again. Delete the throwaway page if you created one after C0. The import already removes any page created after C0.

---

## Report back

Send the step IDs (A1–A6, B1–B7, C1–C5) with pass/fail and anything odd. I'll route any failures to fixes, then run the final whole-branch review.
