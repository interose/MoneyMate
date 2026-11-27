import { Controller } from '@hotwired/stimulus';

/*
 * Wizard step 3: rows that are not imported are dimmed, and only an imported
 * Girokonto can be the main account.
 */
export default class extends Controller {
    static targets = ['row', 'main'];

    connect() {
        this.update();
    }

    update() {
        this.rowTargets.forEach((row, index) => {
            const imported = row.querySelector('input[type=checkbox]').checked;
            const usage = row.querySelector('input[type=radio][name$="[usage]"]:checked')?.value;
            const main = this.mainTargets[index];

            row.classList.toggle('opacity-50', !imported);
            row.querySelectorAll('input[name$="[usage]"]').forEach((input) => { input.disabled = !imported; });
            main.disabled = !imported || usage !== 'checking';
            if (main.disabled) {
                main.checked = false;
            }
        });
    }
}
