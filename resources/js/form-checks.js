// Says what is wrong with a field beside the field, before anything is sent. The rules are the
// attributes of the field itself (required, type, min, max, step, maxlength, accept) and those of
// x-ui.input: data-not-before and data-max-mb. The server checks everything again and has the last word.
const FIELDS = 'input, select, textarea';
const EMAIL = /^[^\s@]+@[^\s@.]+(\.[^\s@.]+)+$/;
const DAY = new Intl.DateTimeFormat('en-US', { month: 'short', day: 'numeric', year: 'numeric', timeZone: 'UTC' });

const messageOf = (field) => field.id === '' ? null : document.getElementById(`${field.id}-error`);
const day = (value) => DAY.format(new Date(`${value}T00:00:00Z`));

const labelOf = (field) => {
    const label = field.getAttribute('aria-label') ?? field.labels?.[0]?.querySelector('[data-label]')?.textContent ?? '';
    const text = label.trim();

    // "Email" becomes "email"; "PDF" and "HIPAA" stay as they are.
    return /^[A-Z][a-z]/.test(text) ? text.charAt(0).toLowerCase() + text.slice(1) : text;
};

const describe = (field) => {
    const { validity, type } = field;
    const [min, max] = [field.getAttribute('min'), field.getAttribute('max')];

    if (validity.customError) { return field.validationMessage }
    if (validity.badInput) { return type === 'date' ? 'Please enter a complete date.' : 'Please enter a number.' }

    if (validity.valueMissing) {
        if (type === 'file') { return 'Please choose a file.' }
        if (field.tagName === 'SELECT' || type === 'radio') { return 'Please choose an option.' }
        if (type === 'checkbox') { return 'Please tick this box.' }

        const label = labelOf(field);

        return label === '' ? 'This field is required.' : `This field is required. Please enter: ${label}.`;
    }

    if (validity.typeMismatch) { return type === 'url' ? 'Please enter a full address that starts with https://.' : 'Please enter a valid email address, such as name@example.com.' }

    if (validity.rangeUnderflow || validity.rangeOverflow) {
        if (type === 'date') { return validity.rangeUnderflow ? `Please choose ${day(min)} or a later day.` : `Please choose ${day(max)} or an earlier day.` }

        return min !== null && max !== null ? `Please enter a number from ${min} to ${max}.` : (min !== null ? `Please enter ${min} or more.` : `Please enter ${max} or less.`);
    }

    if (validity.stepMismatch) { return 'Please enter a whole number.' }
    if (validity.tooShort) { return `Please write at least ${field.minLength} characters.` }
    if (validity.tooLong) { return `Please use at most ${field.maxLength} characters.` }

    return field.validationMessage;
};

// What the browser itself does not check.
const check = (field) => {
    let problem = '';
    const text = field.value?.trim() ?? '';
    const other = field.dataset.notBefore === undefined ? null : field.form?.elements.namedItem(field.dataset.notBefore) ?? document.getElementById(field.dataset.notBefore);

    if (field.required && text === '' && field.value !== '' && ! ['checkbox', 'radio', 'file'].includes(field.type)) {
        problem = `This field is required. Please enter: ${labelOf(field)}.`;
    } else if (field.type === 'email' && text !== '' && ! EMAIL.test(text)) {
        problem = 'Please enter a valid email address, such as name@example.com.';
    } else if (other && text !== '' && other.value !== '' && field.value < other.value) {
        problem = 'The last day must not be before the first day.';
    }

    field.setCustomValidity(problem);

    return field.validity.valid;
};

const show = (field, message) => {
    const place = messageOf(field);
    field.setAttribute('aria-invalid', 'true');

    if (place !== null) {
        place.textContent = message;
        field.setAttribute('aria-describedby', [...new Set([...(field.getAttribute('aria-describedby') ?? '').split(' ').filter(Boolean), place.id])].join(' '));
    }
};

const clear = (field) => {
    const place = messageOf(field);
    field.removeAttribute('aria-invalid');

    if (place !== null) {
        place.textContent = '';
        const rest = (field.getAttribute('aria-describedby') ?? '').split(' ').filter((id) => id !== '' && id !== place.id).join(' ');
        rest === '' ? field.removeAttribute('aria-describedby') : field.setAttribute('aria-describedby', rest);
    }
};

const isOurs = (field) => field instanceof Element && field.matches(FIELDS) && messageOf(field) !== null;

/** Extensions such as ".pdf", or types such as "image/png". A hint for people: the server looks into the file. */
const refusal = (field) => {
    const accepted = (field.accept ?? '').toLowerCase().split(',').map((part) => part.trim()).filter(Boolean);
    const most = Number(field.dataset.maxMb ?? 0);

    for (const file of field.files) {
        const name = file.name.toLowerCase();

        if (accepted.length > 0 && ! accepted.some((part) => part.startsWith('.') ? name.endsWith(part) : file.type === part)) {
            const names = accepted.map((part) => part.replace(/^\.|^image\//, '').toUpperCase().replace('JPEG', 'JPG'));

            return `This kind of file cannot be used. Please choose ${names.length > 1 ? `${names.slice(0, -1).join(', ')} or ${names.at(-1)}` : names[0]}.`;
        }

        if (file.size === 0) { return 'This file is empty. Please choose another one.' }
        if (most > 0 && file.size > most * 1024 * 1024) { return `This file is too large (${Math.ceil(file.size / 1024 / 1024)} MB). The limit is ${most} MB.` }
    }

    return null;
};

// Instead of the browser's own bubble, which shows one field only and disappears again.
document.addEventListener('invalid', (event) => {
    const field = event.target;

    if (! isOurs(field)) { return }

    event.preventDefault();
    show(field, describe(field));

    // The browser tells every field in their order. The first one gets the attention.
    if (field.form !== null && ! field.form.hasAttribute('data-checked')) {
        field.form.setAttribute('data-checked', '');
        queueMicrotask(() => field.form.removeAttribute('data-checked'));
        reveal(field);
    }
}, true);

const reveal = (field) => {
    field.closest('details:not([open])')?.setAttribute('open', '');
    field.focus({ preventScroll: true });
    field.scrollIntoView({ block: 'center' });
};

// A click on the button, or Enter in a field, which the browser turns into a click.
document.addEventListener('click', (event) => {
    const button = event.target instanceof Element ? event.target.closest('button[type=submit], input[type=submit]') : null;

    if (button?.form) { [...button.form.elements].filter(isOurs).forEach(check) }
}, true);

document.addEventListener('input', (event) => {
    if (isOurs(event.target)) {
        event.target.setCustomValidity('');
        clear(event.target);
    }
}, true);

// When someone leaves a field that they changed.
document.addEventListener('change', (event) => {
    const field = event.target;

    if (! isOurs(field)) { return }

    if (field.type === 'file') {
        const problem = refusal(field);

        if (problem === null) { return clear(field) }

        // Nothing is uploaded: Livewire listens on the field itself, and does not get to know.
        event.stopImmediatePropagation();
        field.value = '';
        show(field, problem);
    } else if (check(field)) {
        clear(field);
    } else if (! field.validity.valueMissing) {
        show(field, describe(field));
    }
}, true);

// A dialog that was cancelled opens without the messages of the last time.
window.addEventListener('open-modal', (event) => {
    document.getElementById(`${event.detail?.name}-title`)?.closest('dialog')?.querySelectorAll(FIELDS).forEach((field) => { if (isOurs(field)) { clear(field) } });
});

// When the server refuses a form, go to the first message, which can be out of sight in a long one.
let sent = null;
document.addEventListener('submit', (event) => { sent = event.target }, true);

document.addEventListener('livewire:init', () => window.Livewire.interceptMessage(({ onSuccess }) => onSuccess(({ onRender }) => {
    const form = sent;

    if (form === null) { return }

    onRender(() => requestAnimationFrame(() => {
        sent = null;

        if (! form.isConnected) { return }

        const message = [...form.querySelectorAll('[data-error]')].find((place) => place.textContent.trim() !== '');

        if (message === undefined) { return }

        const field = form.querySelector(`[aria-describedby~="${CSS.escape(message.id)}"]`) ?? message.closest('fieldset')?.querySelector(FIELDS);
        field ? reveal(field) : message.scrollIntoView({ block: 'center' });
    }));
})));
