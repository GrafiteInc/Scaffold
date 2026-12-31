/**
 * Vue components, mounted one by one on the elements that ask for them:
 *
 *   <div data-vue="CopyButton" data-vue-props="{{ json_encode(['message' => 'Hi']) }}">Label</div>
 *
 * Never mount Vue on #app or any element holding server-rendered content. Vue
 * would compile it as a template and run any {{ }} in user text as code. The
 * bundle uses Vue's runtime-only build, which can't compile templates at all.
 */
import { createApp, h } from "vue";

// Internal Components
import CopyButton from "./vue-components/CopyButton.vue";

const components = {
    CopyButton,
};

document.querySelectorAll("[data-vue]").forEach((element) => {
    const component = components[element.dataset.vue];

    if (!component) {
        console.error(`Unknown Vue component "${element.dataset.vue}".`);
        return;
    }

    const props = JSON.parse(element.dataset.vueProps || "{}");
    const label = element.textContent.trim();

    // The element's content becomes the default slot, as plain text.
    createApp({ render: () => h(component, props, { default: () => label }) }).mount(element);
});
