import { createApp } from "vue";
import App from "./App.vue";
import Icon from "./Icon.vue";
import Picture from "./Picture.vue";
import "./styles.css";

createApp(App)
  .component("Icon", Icon)
  .component("Picture", Picture)
  .mount("#app");
