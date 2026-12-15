<script setup lang="ts">
import { Link, useForm, usePage } from "@inertiajs/vue3";
import { computed } from "vue";
import Alert from "./components/Alert.vue";
import AuthLayout from "./components/AuthLayout.vue";
import Button from "./components/Button.vue";
import Field from "./components/Field.vue";
import { useTranslator } from "./components/useTranslator";

const t = useTranslator();

const props = defineProps<{
    state: "valid" | "expired" | "used" | "invalid";
    email: string | null;
    loginUrl: string | null;
    status: string | null;
    endpoints: { submit: string; resend: string };
}>();

const form = useForm({ password: "", password_confirmation: "" });
const resendForm = useForm({});

const page = usePage();
// Asking for a new link can fail on the account too, under `email`.
const error = computed(
    () => page.props.errors?.password ?? page.props.errors?.email,
);
// Logging in after choosing the password can fail on the second step, which has no field here.
const loginError = computed(() => page.props.errors?.identifier);

function submit() {
    form.post(props.endpoints.submit, {
        onFinish: () => form.reset("password", "password_confirmation"),
    });
}

function resend() {
    resendForm.post(props.endpoints.resend, { preserveScroll: true });
}
</script>

<template>
    <AuthLayout
        v-if="state === 'expired'"
        :title="t('This invitation has expired')"
        :description="
            t('We can send a new link to :email.', { email: email ?? '' })
        "
        :status="status"
    >
        <Alert v-if="loginError" variant="danger">{{ loginError }}</Alert>
        <Alert v-if="error" variant="danger">{{ error }}</Alert>

        <form @submit.prevent="resend">
            <Button type="submit" full :processing="resendForm.processing">{{
                t("Send me a new link")
            }}</Button>
        </form>
    </AuthLayout>

    <AuthLayout
        v-else-if="state === 'used' || state === 'invalid'"
        :title="
            state === 'used'
                ? t('This invitation was already accepted')
                : t('This invitation link is not valid')
        "
        :description="
            state === 'used'
                ? t('Log in with the password you chose.')
                : t('Ask for another invitation.')
        "
        :status="status"
    >
        <Alert v-if="loginError" variant="danger">{{ loginError }}</Alert>

        <Link
            v-if="state === 'used' && loginUrl"
            :href="loginUrl"
            class="block text-center font-medium text-zinc-900 underline underline-offset-4 hover:no-underline dark:text-zinc-100"
        >
            {{ t("Log in") }}
        </Link>
    </AuthLayout>

    <AuthLayout
        v-else
        :title="t('Welcome')"
        :description="
            email
                ? t(
                      'Choose a password for :email to start using your account.',
                      { email },
                  )
                : t('Choose a password to start using your account.')
        "
        :status="status"
    >
        <Alert v-if="loginError" variant="danger">{{ loginError }}</Alert>

        <form class="space-y-4" @submit.prevent="submit">
            <Field
                v-model="form.password"
                name="password"
                :label="t('New password')"
                type="password"
                autocomplete="new-password"
                :error="form.errors.password"
                autofocus
            />

            <Field
                v-model="form.password_confirmation"
                name="password_confirmation"
                :label="t('Confirm new password')"
                type="password"
                autocomplete="new-password"
                :error="form.errors.password_confirmation"
            />

            <Button type="submit" full :processing="form.processing">{{
                t("Choose my password")
            }}</Button>
        </form>
    </AuthLayout>
</template>
