import { defineConfig } from "vite";
import vue from "@vitejs/plugin-vue";

export default defineConfig({
  plugins: [
    vue({ template: { transformAssetUrls: false } }),
    {
      name: "studio-local-preview",
      apply: "serve",
      transformIndexHtml: {
        order: "pre",
        handler(html) {
          return html
            .replace(
              '<link rel="stylesheet" href="assets/build/studio.css">',
              "",
            )
            .replace(
              '<script defer src="assets/build/studio.js"></script>',
              '<script type="module" src="/src/main.js"></script>',
            );
        },
      },
    },
  ],
  define: { "process.env.NODE_ENV": JSON.stringify("production") },
  build: {
    outDir: "assets/build",
    lib: {
      entry: "src/main.js",
      name: "LoraStudio",
      formats: ["iife"],
      fileName: () => "studio.js",
      cssFileName: "studio",
    },
  },
});
