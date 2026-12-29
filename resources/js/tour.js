// Guided tours with driver.js, as in Empower Marketplace. The library is only downloaded when a
// tour starts. The steps come from the server (App\Modules\Tours\Services\TourGuide).
let running = null;

const element = (target) => [...document.querySelectorAll(`[data-tour="${target}"]`)].find((found) => found.getClientRects().length > 0);

async function start(button) {
    if (running !== null) {
        return;
    }

    const steps = JSON.parse(button.dataset.tourSteps)
        .filter((step) => step.target === null || element(step.target))
        .map((step) => ({
            ...(step.target === null ? {} : { element: () => element(step.target) }),
            popover: { title: step.title, description: step.text },
        }));

    if (steps.length === 0) {
        return;
    }

    running = { destroy() {} };

    try {
        const [{ driver }] = await Promise.all([import('driver.js'), import('driver.js/dist/driver.css')]);
        const calm = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

        // Another page was opened while the library was loading.
        if (! button.isConnected) {
            running = null;

            return;
        }

        running = driver({
            steps,
            animate: ! calm,
            smoothScroll: ! calm,
            showProgress: steps.length > 1,
            overlayColor: '#0b2e4b',
            overlayOpacity: 0.6,
            overlayClickBehavior: 'none',
            stagePadding: 6,
            stageRadius: 12,
            popoverClass: 'empower-tour',
            nextBtnText: 'Next',
            prevBtnText: 'Back',
            doneBtnText: 'Done',
            progressText: '{{current}} of {{total}}',
            onDestroyed: () => {
                running = null;
                button.dispatchEvent(new CustomEvent('tour-ended'));
            },
        });
        running.drive();
    } catch (error) {
        running = null;
        throw error;
    }
}

document.addEventListener('click', (event) => {
    const button = event.target instanceof Element ? event.target.closest('[data-tour-steps]') : null;

    if (button) {
        start(button);
    }
});

// Also fires for the first page.
document.addEventListener('livewire:navigated', () => {
    const button = document.querySelector('[data-tour-auto]');

    if (button) {
        start(button);
    }
});

document.addEventListener('livewire:navigating', () => running?.destroy());
