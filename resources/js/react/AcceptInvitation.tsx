import { Link, useForm, usePage } from "@inertiajs/react";
import type { FormEvent } from "react";
import Alert from "./components/Alert";
import AuthLayout from "./components/AuthLayout";
import Button from "./components/Button";
import Field from "./components/Field";
import { useTranslator } from "./components/useTranslator";

interface Props {
    state: "valid" | "expired" | "used" | "invalid";
    email: string | null;
    loginUrl: string | null;
    status: string | null;
    endpoints: { submit: string; resend: string };
}

export default function AcceptInvitation({
    state,
    email,
    loginUrl,
    status,
    endpoints,
}: Props) {
    const t = useTranslator();

    const { data, setData, post, processing, errors, reset } = useForm({
        password: "",
        password_confirmation: "",
    });
    const resendForm = useForm({});
    // Asking for a new link can fail on the account too, under `email`.
    const pageErrors = usePage().props.errors;
    const error = pageErrors?.password ?? pageErrors?.email;
    // Logging in after choosing the password can fail on the second step, which has no field here.
    const loginError = pageErrors?.login;

    function submit(event: FormEvent) {
        event.preventDefault();
        post(endpoints.submit, {
            onFinish: () => reset("password", "password_confirmation"),
        });
    }

    function resend(event: FormEvent) {
        event.preventDefault();
        resendForm.post(endpoints.resend, { preserveScroll: true });
    }

    if (state === "expired") {
        return (
            <AuthLayout
                title={t("This invitation has expired")}
                description={t("We can send a new link to :email.", {
                    email: email ?? "",
                })}
                status={status}
            >
                {loginError && <Alert variant="danger">{loginError}</Alert>}
                {error && <Alert variant="danger">{error}</Alert>}

                <form onSubmit={resend}>
                    <Button
                        type="submit"
                        full
                        processing={resendForm.processing}
                    >
                        {t("Send me a new link")}
                    </Button>
                </form>
            </AuthLayout>
        );
    }

    if (state === "used" || state === "invalid") {
        return (
            <AuthLayout
                title={
                    state === "used"
                        ? t("This invitation was already accepted")
                        : t("This invitation link is not valid")
                }
                description={
                    state === "used"
                        ? t("Log in with the password you chose.")
                        : t("Ask for another invitation.")
                }
                status={status}
            >
                {loginError && <Alert variant="danger">{loginError}</Alert>}

                {state === "used" && loginUrl && (
                    <Link
                        href={loginUrl}
                        className="block text-center font-medium text-zinc-900 underline underline-offset-4 hover:no-underline dark:text-zinc-100"
                    >
                        {t("Log in")}
                    </Link>
                )}
            </AuthLayout>
        );
    }

    return (
        <AuthLayout
            title={t("Welcome")}
            description={
                email
                    ? t(
                          "Choose a password for :email to start using your account.",
                          { email },
                      )
                    : t("Choose a password to start using your account.")
            }
            status={status}
        >
            {loginError && <Alert variant="danger">{loginError}</Alert>}

            <form className="space-y-4" onSubmit={submit}>
                <Field
                    name="password"
                    label={t("New password")}
                    type="password"
                    autoComplete="new-password"
                    value={data.password}
                    onChange={(value) => setData("password", value)}
                    error={errors.password}
                    autoFocus
                />

                <Field
                    name="password_confirmation"
                    label={t("Confirm new password")}
                    type="password"
                    autoComplete="new-password"
                    value={data.password_confirmation}
                    onChange={(value) =>
                        setData("password_confirmation", value)
                    }
                    error={errors.password_confirmation}
                />

                <Button type="submit" full processing={processing}>
                    {t("Choose my password")}
                </Button>
            </form>
        </AuthLayout>
    );
}
