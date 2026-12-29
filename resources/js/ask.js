// Asks in a dialog of the LMS instead of the browser's own confirm() and prompt().
// wire:confirm="Archive this course? Training records are kept." opens it by itself: the question becomes
// the title and the button repeats the word of the button that was pressed. wire:confirm.danger makes that
// button red. data-confirm and data-dismiss give the two buttons other words.

/**
 * @param {{title: string, text?: string, goOn?: string, dismiss?: string, isDanger?: boolean, field?: string}} question "field" is the label of a text to enter
 * @returns {Promise<boolean|string>} false when dismissed, otherwise true or the text
 */
export const ask = ({ title, text = '', goOn = 'Go on', dismiss = 'Cancel', isDanger = false, field = null }) => new Promise((resolve) => {
    const dialog = document.getElementById('ask-title')?.closest('dialog');

    // Never do something unasked. One question at a time.
    if (! dialog || dialog.open) { return resolve(false) }

    const find = (selector) => dialog.querySelector(selector);
    const form = find('[data-answer]');
    const input = form.querySelector('input');
    const buttons = [find('[data-go-on]'), find('[data-go-on-danger]')];
    const button = buttons[isDanger ? 1 : 0];
    let answer = false;

    find('#ask-title').textContent = title;
    find('[data-text]').textContent = text;
    // A question that says everything needs no empty strip below it.
    const isShort = text === '' && field === null;
    form.parentElement.hidden = isShort;
    button.parentElement.classList.toggle('border-t', ! isShort);
    find('[data-dismiss]').textContent = dismiss;
    buttons.forEach((each) => { each.hidden = each !== button });
    button.textContent = goOn;
    form.hidden = field === null;
    input.value = '';

    if (field !== null) { form.querySelector('[data-label]').textContent = field }

    const accept = (event) => {
        event.preventDefault();

        if (field !== null && input.value.trim() === '') {
            input.value = '';

            return input.reportValidity();
        }

        answer = field === null ? true : input.value.trim();
        dialog.close();
    };
    const refuse = () => dialog.close();

    button.addEventListener('click', accept);
    form.addEventListener('submit', accept);
    find('[data-dismiss]').addEventListener('click', refuse);
    // Also after Escape and a click beside the dialog.
    dialog.addEventListener('close', () => {
        button.removeEventListener('click', accept);
        form.removeEventListener('submit', accept);
        find('[data-dismiss]').removeEventListener('click', refuse);
        resolve(answer);
    }, { once: true });

    dialog.showModal();

    if (field !== null) { input.focus() }
});

window.lmsAsk = ask;

/** What stands on a button, without the words that are only read aloud. */
const words = (button) => {
    const copy = button.cloneNode(true);
    copy.querySelectorAll('.sr-only, svg').forEach((part) => part.remove());

    return copy.textContent.trim();
};

document.addEventListener('livewire:init', () => window.Livewire.hook('directive.init', ({ el, directive }) => {
    if (directive.value !== 'confirm') { return }

    // Livewire has put its own question here. Read at the click, because the page may have changed since.
    el.__livewire_confirm = async (action) => {
        const [, title, text] = el.getAttribute(directive.rawName).match(/^(.*?\?)\s*(.*)$/s) ?? [null, 'Are you sure?', el.getAttribute(directive.rawName)];
        const isAgreed = await ask({ title, text, goOn: el.dataset.confirm ?? (words(el) || 'Go on'), dismiss: el.dataset.dismiss, isDanger: directive.modifiers.includes('danger') });

        if (isAgreed && el.isConnected) { action() }
    };
}));
