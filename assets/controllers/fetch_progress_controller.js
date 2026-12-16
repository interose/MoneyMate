import { Controller } from '@hotwired/stimulus';

/*
 * Immediate feedback for a bank fetch that loads into a turbo-frame (Depot "Fetch holdings", Transactions "Fetch statements"):
 * the clicked button turns into a disabled "Fetching…" with a spinner and the frame shows the
 * progress card from the template target until the bank answers (TAN box, error or redirect).
 *
 * Wrap the area: data-controller="fetch-progress" data-fetch-progress-frame-value="depot-content",
 * buttons: data-action="fetch-progress#start", plus <template data-fetch-progress-target="card"> with a Ui:FetchProgress.
 * Several cards: name them (data-card="prices") and pick one per button (data-fetch-progress-card-param="prices").
 */
export default class extends Controller {
    static targets = ['card'];
    static values = { frame: String, label: { type: String, default: 'Fetching…' } };

    connect() {
        this.reset = this.reset.bind(this);
        document.addEventListener('turbo:frame-render', this.reset);
        document.addEventListener('turbo:fetch-request-error', this.reset);
    }

    disconnect() {
        document.removeEventListener('turbo:frame-render', this.reset);
        document.removeEventListener('turbo:fetch-request-error', this.reset);
    }

    start(event) {
        const button = event.currentTarget;
        if (button.getAttribute('aria-disabled') === 'true') {
            event.preventDefault();
            return;
        }

        this.buttons().forEach((b) => {
            b.dataset.fetchProgressHtml = b.innerHTML;
            b.setAttribute('aria-disabled', 'true');
            b.classList.add('pointer-events-none', 'opacity-70');
        });
        button.innerHTML = `<svg class="w-3.5 h-3.5 animate-spin" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" aria-hidden="true"><path d="M21 12a9 9 0 1 1-9-9"/></svg>${this.labelValue}`;

        const frame = document.getElementById(this.frameValue);
        const card = this.cardTargets.find((t) => (t.dataset.card ?? 'default') === (event.params.card ?? 'default'));
        if (frame && card) {
            frame.replaceChildren(card.content.cloneNode(true));
        }
    }

    reset(event) {
        if (event?.target?.id && event.target.id !== this.frameValue) {
            return;
        }
        this.buttons().forEach((b) => {
            if (b.dataset.fetchProgressHtml !== undefined) {
                b.innerHTML = b.dataset.fetchProgressHtml;
                delete b.dataset.fetchProgressHtml;
            }
            b.removeAttribute('aria-disabled');
            b.classList.remove('pointer-events-none', 'opacity-70');
        });
    }

    buttons() {
        return [...document.querySelectorAll('[data-action~="fetch-progress#start"]')];
    }
}
