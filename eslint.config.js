import js from "@eslint/js";
import eslintReact from "@eslint-react/eslint-plugin";
import { defineConfig, globalIgnores } from "eslint/config";
import prettier from "eslint-config-prettier";
import reactHooks from "eslint-plugin-react-hooks";
import pluginVue from "eslint-plugin-vue";
import globals from "globals";
import tseslint from "typescript-eslint";

// The Inertia pages the plugin publishes, for Vue and for React.
const pages = "resources/js";

export default defineConfig([
    // Without it, eslint with no path lints the JavaScript of the Composer packages too.
    globalIgnores(["vendor/"]),
    {
        files: [`${pages}/**/*.{ts,tsx,vue}`],
        extends: [js.configs.recommended, tseslint.configs.recommended],
        languageOptions: {
            globals: globals.browser,
        },
    },
    {
        files: [`${pages}/vue/**/*.{ts,vue}`],
        extends: [pluginVue.configs["flat/recommended"]],
        languageOptions: {
            parserOptions: {
                parser: tseslint.parser,
                extraFileExtensions: [".vue"],
            },
        },
        rules: {
            // The pages are named after the Inertia pages (Guardian/Login), and the
            // components are only used by them.
            "vue/multi-word-component-names": "off",
            // An optional prop typed with TypeScript is undefined on purpose.
            "vue/require-default-prop": "off",
        },
    },
    {
        files: [`${pages}/react/**/*.{ts,tsx}`],
        extends: [
            eslintReact.configs["recommended-typescript"],
            reactHooks.configs.flat.recommended,
        ],
        rules: {
            // The rules of hooks are left to the plugin of the React team, which also
            // brings those of the React Compiler.
            "@eslint-react/rules-of-hooks": "off",
            "@eslint-react/exhaustive-deps": "off",
        },
    },
    // Last: the layout is Prettier's, so the style rules of the plugins above are off.
    prettier,
]);
