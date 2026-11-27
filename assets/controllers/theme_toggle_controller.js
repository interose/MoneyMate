import { Controller } from '@hotwired/stimulus';

/*
 * Switches the Graphite theme of an element between dark and light (styleguide preview).
 *   <div data-controller="theme-toggle" data-theme="dark">
 *     <button data-action="theme-toggle#toggle">…</button>
 */
export default class extends Controller {
    toggle() {
        this.element.dataset.theme = this.element.dataset.theme === 'light' ? 'dark' : 'light';
    }
}
