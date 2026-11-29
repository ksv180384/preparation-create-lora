import { zipSync, strToU8 } from "fflate";
import { fileBlob, download } from "./store";

const bundled = import.meta.glob("../assets/covers/*.webp", {
  eager: true,
  query: "?inline",
  import: "default",
});
async function imageBytes(item) {
  const src = item.qa?.state === "approved" ? item.qa.preview : item.url;
  if (src.startsWith("local:")) {
    const blob = await fileBlob(src.slice(6));
    if (!blob) throw Error("Исходный файл недоступен: " + item.name);
    return new Uint8Array(await blob.arrayBuffer());
  }
  const url = bundled["../" + src];
  if (!url) throw Error("Иллюстрация отсутствует: " + item.name);
  return Uint8Array.from(atob(url.split(",")[1]), (c) => c.charCodeAt(0));
}
export async function exportFiles(revision) {
  const entries = {},
    manifest = {
      revision: revision.id,
      name: revision.name,
      profile: revision.profile,
      trigger: revision.trigger,
      items: [],
    };
  for (const [i, item] of revision.items.entries()) {
    const path =
        String(i + 1).padStart(4, "0") +
        "_" +
        item.id.replace(/[^a-z0-9-]/gi, "").slice(0, 12),
      suffix = item.name.split(".").pop().toLowerCase();
    const image = path + "." + suffix,
      caption = path + ".txt";
    entries[image] = await imageBytes(item);
    entries[caption] = strToU8(item.caption + "\n");
    manifest.items.push({
      image,
      caption,
      source: item.name,
      id: item.id,
      geometry: item.geometry || "Исходные пропорции",
      background_qa: item.qa?.state === "approved" ? item.qa : undefined,
    });
  }
  entries["manifest.json"] = strToU8(JSON.stringify(manifest, null, 2));
  entries["README.txt"] = strToU8(
    "LoRA Studio · " +
      revision.name +
      "\nУниверсальный экспорт локального прототипа. Исходные изображения и подписи UTF-8.\nПрофиль: " +
      revision.profile +
      "\n",
  );
  return entries;
}
export async function zip(revision) {
  const blob = new Blob([zipSync(await exportFiles(revision), { level: 0 })], {
    type: "application/zip",
  });
  download("dataset-" + revision.id + ".zip", blob);
  return blob.size;
}
