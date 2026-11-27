import { Controller } from '@hotwired/stimulus';

/*
 * TAN settings: when a TAN mode is chosen, its media are loaded from the bank
 * (app_account_fetch_tanmedia) into the medium select.
 */
export default class extends Controller {
    static targets = ['mode', 'medium', 'hint'];

    static values = {
        url: String,
        current: String,
    };

    connect() {
        if (this.modeTarget.value) {
            this.modeChanged();
        }
    }

    async modeChanged() {
        const option = this.modeTarget.selectedOptions[0];
        const select = this.mediumTarget;

        if (!this.modeTarget.value) {
            this.#setOptions([], 'Choose a TAN mode first');
            return;
        }
        if (option?.dataset.needsTanMedium === 'false') {
            this.#setOptions([], 'Not needed for this TAN mode');
            return;
        }

        this.#setOptions([], 'Asking the bank…');
        try {
            const response = await fetch(`${this.urlValue}?tan-mode=${encodeURIComponent(this.modeTarget.value)}`);
            const media = response.ok ? await response.json() : [];
            if (media.length === 0) {
                this.#setOptions([], response.ok ? 'No TAN medium needed' : 'The bank could not be reached');
                return;
            }
            this.#setOptions(media, null);
            select.disabled = false;
        } catch (e) {
            this.#setOptions([], 'The bank could not be reached');
        }
    }

    #setOptions(media, placeholder) {
        const select = this.mediumTarget;
        select.replaceChildren();
        select.disabled = true;

        if (placeholder) {
            select.append(new Option(placeholder, ''));
        }
        media.forEach((name) => {
            select.append(new Option(name, name, false, name === this.currentValue));
        });
    }
}
