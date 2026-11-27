import { Controller } from "@hotwired/stimulus"

export default class BaseDropdownController extends Controller {

    currentActiveIndex = -1;

    // -------------------------
    // Lifecycle
    // -------------------------
    connect() {
        this.hideHandler = this.hide.bind(this)

        document.addEventListener("click", this.hideHandler)
    }
    disconnect() {
        // Clean up the listener when controller disconnects
        document.removeEventListener("click", this.hideHandler)
    }

    // -------------------------
    // Actions
    // -------------------------
    toggle(event) {
        const button = event.currentTarget;

        // If clicking the same button, toggle closed
        if (this.currentButton === button && !this.dropdownTarget.classList.contains("hidden")) {
            this.close();
            return;
        }
        this.currentButton?.setAttribute('aria-expanded', 'false');

        // Store current button reference
        this.currentButton = button;

        // Reset state
        this.currentActiveIndex = -1;
        this.searchTarget.value = "";
        this.#filterCategories({ target: this.searchTarget }); // Reset filter

        // Position (the dropdown is position: fixed) below the anchor, or above it near the bottom edge
        this.currentButton?.setAttribute('aria-expanded', 'true');
        const rect = button.getBoundingClientRect();
        this.dropdownTarget.classList.remove("hidden");
        const height = this.dropdownTarget.offsetHeight;
        const width = this.dropdownTarget.offsetWidth;
        const below = rect.bottom + 4 + height <= window.innerHeight;
        this.dropdownTarget.style.top = `${below ? rect.bottom + 4 : Math.max(8, rect.top - height - 4)}px`;
        this.dropdownTarget.style.left = `${Math.min(rect.left, window.innerWidth - width - 8)}px`;
        // Copy the row context; missing keys must be removed, not set to the string "undefined"
        for (const key of ['transactionId', 'splitTransactionId', 'splitFirst']) {
            if (button.dataset[key] !== undefined) {
                this.dropdownTarget.dataset[key] = button.dataset[key];
            } else {
                delete this.dropdownTarget.dataset[key];
            }
        }

        setTimeout(() => {
            this.searchTarget.focus();
            this.searchTarget.select();
        }, 10);
    }

    handleKeyNavigation(event) {
        if (event.key === 'Escape') {
            return; // Let handleEscape deal with it
        }
        const visibleItems = Array.from(this.catItemTargets).filter(item => item.style.display !== 'none');

        if (event.key === 'ArrowDown') {
            event.preventDefault();
            this.currentActiveIndex = Math.min(this.currentActiveIndex + 1, visibleItems.length - 1);
            this.#updateHighlight(visibleItems);
        } else if (event.key === 'ArrowUp') {
            event.preventDefault();
            this.currentActiveIndex = Math.max(this.currentActiveIndex - 1, 0);
            this.#updateHighlight(visibleItems);
        } else if (event.key === 'Enter') {
            event.preventDefault();
            if (this.currentActiveIndex >= 0 && visibleItems[this.currentActiveIndex]) {
                visibleItems[this.currentActiveIndex].click();
            }
        } else {
            this.currentActiveIndex = -1;
            this.#filterCategories(event);
        }
    }
    handleEscape(event) {
        if (event.key === 'Escape' && !this.dropdownTarget.classList.contains('hidden')) {
            event.preventDefault();
            event.stopPropagation();

            // Clear search input and close
            this.searchTarget.value = '';
            this.#filterCategories({ target: this.searchTarget }); // Reset filter
            this.close();
        }
    }
    close() {
        if (this.hasDropdownTarget) {
            this.dropdownTarget.classList.add("hidden")
            this.currentButton?.setAttribute('aria-expanded', 'false');
            this.currentButton = null
        }
    }
    hide(event) {
        // Close if clicking outside
        if (this.hasDropdownTarget) {
            if (!this.dropdownTarget.contains(event.target) &&
                !this.currentButton?.contains(event.target)) {
                this.close()
            }
        }
    }

    // -------------------------
    // Private
    // -------------------------
    #updateHighlight(visibleItems) {
        visibleItems.forEach((item, idx) => {
            const active = idx === this.currentActiveIndex;
            item.setAttribute('aria-selected', active ? 'true' : 'false');
            if (active) {
                item.scrollIntoView({ block: 'nearest' });
            }
        });
    }

    #filterCategories(event) {
        const filter = event.target.value.toLowerCase().trim();
        const visibleGroups = new Set();

        this.catItemTargets.forEach(item => {
            const haystack = item.dataset.search ?? item.textContent.toLowerCase();
            const visible = haystack.includes(filter);
            item.style.display = visible ? "" : "none";
            item.setAttribute('aria-selected', 'false');
            if (visible) {
                visibleGroups.add(item.dataset.group);
            }
        });

        // Hide group headings without visible categories
        this.dropdownTarget.querySelectorAll('[data-dropdown-group]').forEach(heading => {
            heading.style.display = visibleGroups.has(heading.dataset.dropdownGroup) ? "" : "none";
        });
    }
}
