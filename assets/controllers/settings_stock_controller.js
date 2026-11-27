import { Controller } from '@hotwired/stimulus';

/* Dims the Stock Champions fields while the feature is switched off. */
export default class extends Controller {
    static targets = ['switch', 'fields'];

    connect() {
        this.toggle();
    }

    toggle() {
        this.fieldsTarget.classList.toggle('opacity-45', !this.switchTarget.checked);
    }
}
