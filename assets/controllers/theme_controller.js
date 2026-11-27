import { Controller } from '@hotwired/stimulus';

/*
 * Stores the theme choice (dark | light | system) in the mm_theme cookie and applies it right away.
 *   <button data-controller="theme" data-action="theme#set" data-theme-value-param="light">Light</button>
 */
export default class extends Controller {
    set({ params: { value } }) {
        document.cookie = `mm_theme=${value}; path=/; max-age=31536000; SameSite=Lax`;
        const root = document.documentElement;
        root.dataset.themePref = value;
        root.dataset.theme = value === 'system'
            ? (window.matchMedia('(prefers-color-scheme: light)').matches ? 'light' : 'dark')
            : value;
    }
}
