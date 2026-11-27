import { Controller } from '@hotwired/stimulus';

/*
 * Stores the theme choice (dark | light | system) in the mm_theme cookie and applies it right away.
 *   <div data-controller="theme">
 *     <button role="radio" data-theme-target="option" data-action="theme#set" data-theme-value-param="light">Light</button>
 *   </div>
 */
const media = window.matchMedia('(prefers-color-scheme: light)');

function applySystemTheme() {
    if (document.documentElement.dataset.themePref === 'system') {
        document.documentElement.dataset.theme = media.matches ? 'light' : 'dark';
    }
}

media.addEventListener('change', applySystemTheme);

export default class extends Controller {
    static targets = ['option'];

    set({ params: { value } }) {
        document.cookie = `mm_theme=${value}; path=/; max-age=31536000; SameSite=Lax`;
        const root = document.documentElement;
        root.dataset.themePref = value;
        root.dataset.theme = value === 'system' ? (media.matches ? 'light' : 'dark') : value;

        this.optionTargets.forEach((option) => {
            option.setAttribute('aria-checked', option.dataset.themeValueParam === value ? 'true' : 'false');
        });
    }
}
