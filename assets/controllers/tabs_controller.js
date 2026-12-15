import { Controller } from '@hotwired/stimulus';

/*
 * Switches between panels: buttons carry data-tabs-panel-param, panels data-panel with the same name.
 */
export default class extends Controller {
    static targets = ['tab', 'panel'];

    show({ params: { panel } }) {
        this.tabTargets.forEach((tab) => tab.setAttribute('aria-pressed', String(tab.dataset.tabsPanelParam === panel)));
        this.panelTargets.forEach((element) => { element.hidden = element.dataset.panel !== panel; });
    }
}
