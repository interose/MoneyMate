import { Controller } from '@hotwired/stimulus';

/*
 * Polls the bank until a decoupled TAN (app confirmation) is approved.
 * When resolved, it loads resumeUrl into the surrounding turbo-frame
 * (which finishes the original operation), or reloads the page.
 */
export default class extends Controller {
    static values = {
        url: String,
        resumeUrl: String,
        allowsAutomatedPolling: Boolean,
        firstDelay: Number,
        periodicDelay: Number,
        maxChecks: Number,
    };

    static targets = ['status', 'statusText', 'manualButton'];

    connect() {
        this.checksRemaining = this.maxChecksValue;
        this.busy = false;

        if (this.allowsAutomatedPollingValue) {
            this.#setStatus(`Waiting for confirmation · checking every ${this.periodicDelayValue} s`);
            this.timeoutId = setTimeout(() => this.poll(), this.firstDelayValue * 1000);
        } else {
            this.#setStatus('Waiting for confirmation · press the button once you have approved');
        }
    }

    disconnect() {
        clearTimeout(this.timeoutId);
    }

    manualCheck() {
        clearTimeout(this.timeoutId);
        this.poll();
    }

    async poll() {
        if (this.busy) {
            return;
        }
        this.busy = true;
        this.manualButtonTarget.disabled = true;
        this.#setStatus('Checking…');

        let response;
        try {
            response = await fetch(this.urlValue, { method: 'POST' });
        } catch (e) {
            response = null;
        }

        this.busy = false;
        this.manualButtonTarget.disabled = false;

        if (response && response.status === 202) {
            this.checksRemaining -= 1;
            if (this.allowsAutomatedPollingValue && this.checksRemaining > 0) {
                this.#setStatus(`Waiting for confirmation · checking every ${this.periodicDelayValue} s`);
                this.timeoutId = setTimeout(() => this.poll(), this.periodicDelayValue * 1000);
            } else {
                this.#setStatus('Not confirmed yet · press the button to check again');
            }
            return;
        }

        if (!response || !response.ok) {
            this.#setStatus('The bank could not be reached · press the button to try again', true);
            return;
        }

        this.#setStatus('Confirmed · loading…');
        this.#resume();
    }

    #resume() {
        const frame = this.element.closest('turbo-frame');

        if (!this.resumeUrlValue || !frame) {
            Turbo.visit(window.location.href, { action: 'replace' });
            return;
        }

        const target = new URL(this.resumeUrlValue, window.location.href).href;
        const current = frame.src ? new URL(frame.src, window.location.href).href : null;

        if (current === target) {
            frame.reload();
        } else {
            frame.src = target;
        }
    }

    #setStatus(text, isError = false) {
        if (this.hasStatusTextTarget) {
            this.statusTextTarget.textContent = text;
        }
        if (this.hasStatusTarget) {
            this.statusTarget.classList.toggle('text-mm-danger', isError);
            this.statusTarget.classList.toggle('text-mm-accent', !isError);
        }
    }
}
