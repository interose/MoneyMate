import { Controller } from '@hotwired/stimulus';

/*
 * Rule modal: switches between simple and regex mode and refreshes the live
 * preview (POST of the current form to previewUrl) while typing.
 */
export default class extends Controller {
    static targets = ['preview', 'pattern', 'hint', 'regexOnly', 'flag', 'flagString', 'apply', 'applyLabel'];

    static values = {
        previewUrl: String,
        regex: Boolean,
    };

    static hints = {
        simple: 'Plain text — case-insensitive, checks if the field contains the pattern',
        regex: 'PCRE-compatible regex — flags below apply',
    };

    connect() {
        this.#syncApply();
    }

    disconnect() {
        clearTimeout(this.timeout);
        this.request?.abort();
    }

    changed(event) {
        // Ignore the category search box and other unnamed helper inputs
        if (!event.target.name || event.target.name === '_token') {
            return;
        }
        clearTimeout(this.timeout);
        this.timeout = setTimeout(() => this.refresh(), 'input' === event.type ? 300 : 0);
    }

    typeChanged(event) {
        this.regexValue = event.target.value === '1';
    }

    regexValueChanged() {
        this.regexOnlyTargets.forEach((el) => el.classList.toggle('hidden', !this.regexValue));
        this.hintTarget.textContent = this.constructor.hints[this.regexValue ? 'regex' : 'simple'];
        this.patternTarget.placeholder = this.regexValue ? '(spotify|netflix)' : 'spotify';
    }

    flagsChanged() {
        this.flagStringTarget.textContent = this.flagTargets
            .filter((flag) => flag.checked && flag.value !== 'w')
            .map((flag) => flag.value)
            .join('');
    }

    async refresh() {
        clearTimeout(this.timeout);
        this.request?.abort();
        this.request = new AbortController();

        const data = new FormData(this.element);
        try {
            const response = await fetch(this.previewUrlValue, { method: 'POST', body: data, signal: this.request.signal });
            if (!response.ok) {
                return;
            }
            this.previewTarget.innerHTML = await response.text();
            this.#syncApply();
        } catch (e) {
            if (e.name !== 'AbortError') {
                throw e;
            }
        }
    }

    submit(event) {
        event.preventDefault();
        this.element.requestSubmit();
    }

    confirmDelete(event) {
        if (!window.confirm('Delete this rule? Transactions keep their categories.')) {
            event.preventDefault();
        }
    }

    // The "assign now" checkbox only makes sense when uncategorized transactions match
    #syncApply() {
        const result = this.previewTarget.querySelector('[data-apply-label]');
        const uncategorized = parseInt(result?.dataset.uncategorized ?? '0', 10);

        this.applyLabelTarget.textContent = result?.dataset.applyLabel ?? '';
        this.applyTarget.classList.toggle('opacity-50', uncategorized === 0);
        this.applyTarget.querySelector('input').disabled = uncategorized === 0;
    }
}
