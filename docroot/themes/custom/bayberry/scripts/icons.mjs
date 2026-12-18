/**
 * Copies the theme's icons from Lucide (the lucide-static package) into
 * assets/icons, with Lucide's license. Run with `npm run icons` after changing
 * the list below or updating lucide-static.
 *
 * Each key is the icon's name in Bayberry: its file name, its ID in the
 * "bayberry" icon pack, and the value saved in pages when an editor picks it.
 * Each value is the Lucide icon it is drawn with. Keep the keys stable: a
 * renamed key leaves pages pointing at an icon that no longer exists. To
 * change how an icon looks, change its value.
 *
 * The copied files are committed. The deployed theme does not include
 * node_modules/.
 */
import { copyFileSync, readdirSync, rmSync } from "node:fs";
import { fileURLToPath } from "node:url";

export const ICONS = {
  access: "person-standing",
  basket: "shopping-bag",
  briefcase: "briefcase",
  calendar: "calendar",
  capitol: "landmark",
  car: "car",
  chat: "message-circle",
  compass: "compass",
  family: "users-round",
  heart: "heart",
  home: "house",
  idea: "lightbulb",
  phone: "phone",
  star: "star",
  store: "store",
  sun: "sun",
  team: "users",
};

export const lucideDir = new URL("../node_modules/lucide-static/", import.meta.url);
export const iconsDir = new URL("../assets/icons/", import.meta.url);

function copyIcons() {
  for (const file of readdirSync(iconsDir)) {
    if (file.endsWith(".svg") && !(file.replace(/\.svg$/, "") in ICONS)) {
      rmSync(new URL(file, iconsDir));
    }
  }
  for (const [name, lucide] of Object.entries(ICONS)) {
    copyFileSync(new URL(`icons/${lucide}.svg`, lucideDir), new URL(`${name}.svg`, iconsDir));
  }
  copyFileSync(new URL("LICENSE", lucideDir), new URL("LICENSE", iconsDir));
  console.log(`Copied ${Object.keys(ICONS).length} icons and the license from lucide-static.`);
}

if (process.argv[1] === fileURLToPath(import.meta.url)) {
  copyIcons();
}
