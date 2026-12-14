// "Translated · Show original" under a translated comment. The choice is site-wide: it sets
// data-show-original on <html>, and CSS shows the matching text of every translated comment.

const KEY = 'rodnik.showOriginalText';

function stored() {
    try {
        const value = localStorage.getItem(KEY);

        return value === null ? null : value === '1';
    } catch {
        return null;
    }
}

function account() {
    return document.querySelector('meta[name="original-text-url"]');
}

function save(show) {
    try {
        localStorage.setItem(KEY, show ? '1' : '0');
    } catch {
        // Private mode: the choice lasts until the page is left.
    }

    const meta = account();

    if (!meta) {
        return;
    }

    fetch(meta.content, {
        method: 'POST',
        credentials: 'same-origin',
        headers: {
            'Accept': 'application/json',
            'Content-Type': 'application/json',
            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content ?? '',
        },
        body: JSON.stringify({ show_original: show }),
    }).then((response) => {
        if (response.ok) {
            meta.dataset.saved = 'true';
        }
    }).catch(() => {});
}

function scrollParent(element) {
    for (let parent = element.parentElement; parent; parent = parent.parentElement) {
        const overflow = getComputedStyle(parent).overflowY;

        if ((overflow === 'auto' || overflow === 'scroll') && parent.scrollHeight > parent.clientHeight) {
            return parent;
        }
    }

    return window;
}

export function installOriginalTextToggle() {
    document.addEventListener('click', (event) => {
        const button = event.target.closest?.('[data-original-text-toggle]');

        if (!button) {
            return;
        }

        const show = !document.documentElement.hasAttribute('data-show-original');
        const top = button.getBoundingClientRect().top;

        document.documentElement.toggleAttribute('data-show-original', show);

        // The two texts differ in height: keep the pressed button under the pointer.
        const shift = button.getBoundingClientRect().top - top;

        if (shift !== 0) {
            scrollParent(button).scrollBy(0, shift);
        }

        save(show);
    });

    // A choice made on this device before signing in becomes the account's, if it has none.
    if (account()?.dataset.saved === 'false' && stored() !== null) {
        save(stored());
    }
}
