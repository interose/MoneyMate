import { Controller } from '@hotwired/stimulus';

/*
 * Filter form of a list page (Stock Champions, Rules): debounced search, ⌘K focus, Esc clears.
 * Controls inside the list turbo-frame join the form via the form="…" attribute.
 */
export default class extends Controller {
    static targets = ['form', 'query'];

    connect() {
        this.onShortcut = (event) => {
            if ((event.metaKey || event.ctrlKey) && 'k' === event.key.toLowerCase()) {
                event.preventDefault();
                this.queryTarget.focus();
                this.queryTarget.select();
            }
        };
        window.addEventListener('keydown', this.onShortcut);
    }

    disconnect() {
        window.removeEventListener('keydown', this.onShortcut);
        clearTimeout(this.timeout);
    }

    search() {
        clearTimeout(this.timeout);
        this.timeout = setTimeout(() => this.submit(), 250);
    }

    clear() {
        if ('' !== this.queryTarget.value) {
            this.queryTarget.value = '';
            this.submit();
        }
    }

    submit() {
        this.formTarget.requestSubmit();
    }
}
