import { Controller } from '@hotwired/stimulus';

export default class extends Controller {
    static targets = [ "hint", "regexOnly", "input", "matches" ]

    static classes = [ "hidden", "active" ]

    static values = {
        transactions: Array
    }

    connect() {
        super.connect();

        console.log(this.transactionsValue[0]);
    }

    disconnect() {
        super.disconnect();
    }

    setType(event) {
        this.typeValue = event.currentTarget.dataset.type;
        const isRegex = this.typeValue === 'regex';

        // Toggle active states on the buttons
        this.element.querySelectorAll('[data-action*="setType"]').forEach(btn => {
            btn.classList.toggle(this.activeClass, btn.dataset.type === this.typeValue)
        })

        // Toggle visibility for hints and regex-specific UI
        this.hintTargets.forEach(el => el.classList.toggle(this.hiddenClass, el.dataset.type !== this.typeValue))
        this.regexOnlyTargets.forEach(el => el.classList.toggle(this.hiddenClass, !isRegex))

        // Handle specific styling (padding) via a CSS class instead of JS
        this.inputTarget.classList.toggle("is-regex", isRegex)
    }

    onPatternInput() {

    }
}
