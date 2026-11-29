import { computed, ref } from 'vue';

type AdminTheme = 'dark' | 'light';

const STORAGE_KEY = 'admin-theme';

const readStoredTheme = (): AdminTheme | null => {
    try {
        const value = localStorage.getItem(STORAGE_KEY);
        return value === 'dark' || value === 'light' ? value : null;
    } catch {
        return null;
    }
};

// Module-level singleton — shared across all components. 預設為淺色。
const theme = ref<AdminTheme>(readStoredTheme() ?? 'light');

export function useAdminTheme() {
    const isDark = computed(() => theme.value === 'dark');

    function setTheme(t: AdminTheme) {
        theme.value = t;
        try {
            localStorage.setItem(STORAGE_KEY, t);
        } catch {
            // 無法寫入時僅保留於記憶體
        }
    }

    function toggleTheme() {
        setTheme(theme.value === 'dark' ? 'light' : 'dark');
    }

    return { theme, isDark, setTheme, toggleTheme };
}
