import { ask } from './ask';

// Tells people when the LMS could not be reached or could not answer. What they typed stays in the page.
const TEXTS = {
    403: 'You can no longer do this. Your access may have changed. Reload the page to see what is open to you.',
    404: 'This is no longer available. Someone may have changed it in the meantime. Reload the page.',
    413: 'This is too large to send. Please choose a smaller file.',
    429: 'That was too often in a short time. Please wait a minute and try again.',
};
const OFFLINE = 'The LMS cannot be reached. Please check your connection and try again. What you typed is still here.';
const FAILED = 'Something went wrong on our side. Please try again in a moment. What you typed is still here.';

const EXPIRED = 'This page has expired. Reload it to go on.';
let isExpired = false;

const notice = () => document.getElementById('request-problem');

const tell = (text) => {
    const place = notice();

    if (place === null) { return }

    place.querySelector('[data-text]').textContent = text;

    // As a popover it stands above an open dialog too. Shown again, it comes above one that was opened since.
    if (place.matches(':popover-open')) { place.hidePopover() }
    place.showPopover();
};

// Asked once. Whoever wants to copy their text first is only reminded afterwards.
const expired = async () => {
    if (isExpired) { return tell(EXPIRED) }

    isExpired = true;

    if (await ask({ title: 'Reload the page?', text: 'This page has expired. What you typed and did not save is lost when you reload it.', goOn: 'Reload', dismiss: 'Not yet' })) { window.location.reload() }
};

document.addEventListener('livewire:init', () => window.Livewire.interceptRequest(({ onFailure, onError, onSuccess }) => {
    onFailure(() => tell(OFFLINE));
    onSuccess(() => { if (notice()?.matches(':popover-open')) { notice().hidePopover() } });
    onError(({ response, preventDefault }) => {
        // Developers see the whole error.
        if (response.status >= 500 && document.documentElement.hasAttribute('data-debug')) { return }

        preventDefault();

        if (response.status === 419) { return expired() }

        tell(TEXTS[response.status] ?? FAILED);
    });
}));
