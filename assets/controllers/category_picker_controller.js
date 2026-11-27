import BaseDropdownController from './base_dropdown_controller.js';

/*
 * Searchable category dropdown for a form field. The real field is a (visually hidden)
 * <select data-category-picker-target="input">; the trigger button shows [data-dot] and [data-label].
 */
export default class extends BaseDropdownController {
    static targets = ['dropdown', 'search', 'catItem', 'input'];

    // Enter in the search box picks a category; it must not submit the surrounding form
    handleEscape(event) {
        if (event.key === 'Enter') {
            event.preventDefault();
            return;
        }
        super.handleEscape(event);
    }

    selectCategory(event) {
        const item = event.currentTarget;
        const trigger = this.currentButton;

        this.inputTarget.value = item.dataset.categoryId;
        this.inputTarget.dispatchEvent(new Event('change', { bubbles: true }));

        if (trigger) {
            const label = trigger.querySelector('[data-label]');
            label.textContent = item.dataset.categoryName;
            label.classList.remove('text-mm-muted');
            trigger.querySelector('[data-dot]').style.background = item.dataset.categoryColor;
            trigger.classList.remove('border-mm-danger');
        }

        this.close();
        trigger?.focus();
    }
}
