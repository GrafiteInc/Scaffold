/**
 * Passkeys (WebAuthn). Listens on the document because mounting Vue replaces
 * the page's elements.
 *
 *   [data-passkey-login]     the "Passkey" button on the login page
 *   [data-passkey-register]  wraps the form that names a new passkey
 */
import { browserSupportsWebAuthn, startAuthentication, startRegistration } from "@simplewebauthn/browser";

const errorMessage = (error) => {
    if (error.response && error.response.data) {
        return error.response.data.message;
    }

    if (error.name === "InvalidStateError") {
        return "This device already has a passkey for your account.";
    }

    return "The passkey request was cancelled or timed out.";
};

const login = async (button) => {
    const { data: options } = await window.axios.post(route("passkeys.options"));
    const response = await startAuthentication({ optionsJSON: options });
    const form = button.closest("form");
    const remember = document.querySelector("input[type=checkbox][name=remember]");

    form.elements.passkey.value = JSON.stringify(response);
    form.elements.remember.value = remember && remember.checked ? "1" : "0";
    form.submit();
};

const register = async (form) => {
    const { data: options } = await window.axios.post(route("user.security.passkeys.options"));
    const response = await startRegistration({ optionsJSON: options });

    await window.axios.post(form.action, {
        name: form.elements.name.value,
        passkey: JSON.stringify(response),
    });

    window.location.reload();
};

const run = async (button, action) => {
    if (!browserSupportsWebAuthn()) {
        window.app.notify.warning("This browser doesn't support passkeys.");

        return;
    }

    button.disabled = true;

    try {
        await action();
    } catch (error) {
        // The step-up confirmation ran out: the page itself asks for a new code.
        if (error.response && error.response.data && error.response.data.otp_required) {
            window.location.reload();

            return;
        }

        window.app.notify.warning(errorMessage(error));
        button.disabled = false;
    }
};

document.addEventListener("click", (event) => {
    const button = event.target.closest("[data-passkey-login]");

    if (button) {
        run(button, () => login(button));
    }
});

document.addEventListener("submit", (event) => {
    const form = event.target;

    if (form.closest("[data-passkey-register]")) {
        event.preventDefault();
        run(form.querySelector("[type=submit]"), () => register(form));
    }
});
