import { registerPage } from './core.js';

import AccountSettings from './pages/AccountSettings.vue';

/**
 * Страницы модуля «Личный кабинет» в панели. Выключили модуль — пункт меню и
 * страница пропадают сами.
 */
registerPage({
    path: '/account/settings',
    name: 'account.settings',
    component: AccountSettings,
    permission: 'account.settings.view',
    feature: 'account',
    props: false,
    menu: { label: 'Личный кабинет', icon: 'user', group: 'Настройки' },
});
