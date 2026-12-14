/**
 * Всё, что страницам кабинета нужно из панели ядра, — через window.Nexor.
 *
 * Модуль собирается отдельно от панели и приходит в vendor готовым, поэтому не
 * импортирует файлы ядра напрямую: иначе в сборке оказалась бы своя копия Vue,
 * Pinia и UI-кита. Скрипт ядра стоит на странице раньше и уже всё опубликовал.
 */
const Nexor = window.Nexor;

export const api = Nexor.api;
export const registerPage = Nexor.registerPage;
export const useForm = Nexor.useForm;
export const useSession = Nexor.stores.useSession;
export const useUi = Nexor.stores.useUi;

export const {
    NBadge, NButton, NCard, NField, NIcon, NInput, NPageHeader, NSelect, NTabs, NToggle,
} = Nexor.ui;
