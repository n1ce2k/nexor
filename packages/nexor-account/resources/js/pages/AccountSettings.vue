<script setup>
import { computed, onMounted, ref } from 'vue';
import {
    api, NButton, NCard, NField, NIcon, NInput, NPageHeader, NSelect, NTabs, NToggle, useForm, useSession, useUi,
} from '../core.js';

/**
 * «Личный кабинет»: адрес и разделы, регистрация, поля, защита.
 */
const session = useSession();
const ui = useUi();

const ready = ref(false);
const tab = ref('main');
const fields = ref([]);
const agreements = ref([]);
const shop = ref(false);
const url = ref('');
const captchaGd = ref(true);

const defaultProtection = () => ({
    captcha: 'none',
    yandex: { client_key: '', server_key: '', webview: false, invisible: false, hide_shield: false },
    google: { site_key: '', secret_key: '', version: 'v2', min_score: 0.5 },
    nexor: { length: 5, chars: 'mixed' },
});

const form = useForm({
    path: 'personal',
    registration: true,
    email_verification: false,
    agreement: false,
    agreement_id: null,
    guest_accounts: true,
    sections: { orders: true },
    protection: defaultProtection(),
});

const canSave = computed(() => session.can('account.settings.update'));

const hasError = (prefix) => Object.keys(form.errors.value ?? {}).some((key) => key.startsWith(prefix));

const tabs = computed(() => [
    { key: 'main', label: 'Общие', mark: hasError('path') || hasError('sections') },
    { key: 'registration', label: 'Регистрация', mark: hasError('agreement') || hasError('registration') },
    { key: 'fields', label: 'Поля', mark: hasError('fields') },
    { key: 'protection', label: 'Защита', mark: hasError('protection') },
]);

const captchas = [
    { key: 'yandex', label: 'Yandex SmartCaptcha', hint: 'Капча Яндекса. Ключи — в консоли Yandex Cloud, раздел SmartCaptcha.' },
    { key: 'google', label: 'Google reCAPTCHA', hint: 'Капча Google. Ключи — в консоли reCAPTCHA (google.com/recaptcha/admin).' },
    { key: 'nexor', label: 'Nexor Captcha', hint: 'Своя капча: код с картинки. Без внешних сервисов, работает и без JavaScript.' },
];

const agreementOptions = computed(() => agreements.value.map((item) => ({
    value: item.id,
    label: item.is_active ? item.name : `${item.name} (выключено)`,
})));

/** Чем можно входить — для подсказки под таблицей полей. */
const loginNames = computed(() => {
    const names = fields.value.filter((field) => field.login).map((field) => field.label.toLowerCase());

    return names.length ? names.join(', ') : 'e-mail';
});

function captchaOn(key) {
    return form.fields.protection.captcha === key;
}

function toggleCaptcha(key, value) {
    form.fields.protection.captcha = value ? key : 'none';
}

/** Поле для входа должно быть в форме регистрации, иначе им некому будет войти. */
function toggleLogin(field, value) {
    field.login = value;

    if (value) {
        field.show = true;
    }
}

function fill(data) {
    const settings = data.settings;

    form.fill({
        path: settings.path,
        registration: settings.registration,
        email_verification: settings.email_verification,
        agreement: settings.agreement,
        agreement_id: settings.agreement_id,
        guest_accounts: settings.guest_accounts,
        sections: { ...settings.sections },
        protection: {
            captcha: settings.protection.captcha,
            yandex: { ...defaultProtection().yandex, ...settings.protection.yandex },
            google: { ...defaultProtection().google, ...settings.protection.google },
            nexor: { ...defaultProtection().nexor, ...settings.protection.nexor },
        },
    });

    fields.value = data.fields.map((field) => ({ ...field }));
    agreements.value = data.agreements;
    shop.value = data.shop;
    url.value = data.url;
    captchaGd.value = data.captcha_gd;
}

async function save() {
    const body = {
        ...form.fields,
        fields: Object.fromEntries(fields.value.map((field) => [field.code, {
            show: field.show,
            required: field.required,
            login: field.login,
        }])),
    };

    const data = await form.submit('put', 'account/settings', { body });

    if (data) {
        fill(data);
    }
}

onMounted(async () => {
    try {
        fill(await api.get('account/settings'));
    } catch (error) {
        ui.notifyError(error);
    } finally {
        ready.value = true;
    }
});
</script>

<template>
    <div v-if="ready">
        <NPageHeader title="Личный кабинет"
                     description="Регистрация и вход на сайте, профиль покупателя, его заказы." />

        <NCard :padding="false">
            <div class="px-5 pt-3">
                <NTabs v-model="tab" :tabs="tabs" />
            </div>

            <form class="p-5" @submit.prevent="save">
                <!-- Общие -->
                <div v-show="tab === 'main'" class="grid max-w-3xl gap-5">
                    <NField label="Адрес кабинета" required :error="form.error('path')"
                            hint="Латиница, цифры и дефис. Вход — по адресу …/login, регистрация — …/register.">
                        <div class="flex items-center gap-2">
                            <span class="text-sm text-[var(--text-muted)]">/</span>
                            <NInput v-model="form.fields.path" class="max-w-xs font-mono" :invalid="Boolean(form.error('path'))" />
                            <a :href="url" target="_blank" rel="noopener"
                               class="inline-flex items-center gap-1 text-sm font-medium text-brand-600 hover:underline dark:text-brand-400">
                                Открыть
                                <NIcon name="eye" size="size-4" />
                            </a>
                        </div>
                    </NField>

                    <NToggle v-model="form.fields.sections.orders" label="Раздел «Мои заказы»"
                             :hint="shop ? 'Заказы покупателя, их статус, оплата и трек-номер.' : 'Появится, когда будет включён модуль «Магазин».'"
                             :disabled="!shop" />

                    <NToggle v-model="form.fields.guest_accounts" label="Создавать аккаунт при заказе без входа"
                             hint="На e-mail покупателя придёт письмо со ссылкой «задать пароль». Заказы привяжутся к аккаунту, когда он подтвердит адрес." />

                    <p class="text-xs text-[var(--text-muted)]">
                        Ссылку «Войти» / «Кабинет» в шапку сайта ставит компонент
                        <code class="font-mono">&lt;x-nexor-account::link /&gt;</code>.
                    </p>
                </div>

                <!-- Регистрация -->
                <div v-show="tab === 'registration'" class="grid max-w-3xl gap-5">
                    <NToggle v-model="form.fields.registration" label="Регистрация открыта"
                             hint="Выключите — войти смогут только те, кого вы завели в панели." />

                    <NToggle v-model="form.fields.email_verification" label="Подтверждение e-mail"
                             hint="Пока адрес не подтверждён по ссылке из письма, войти нельзя." />

                    <div class="surface rounded-xl border p-4">
                        <NToggle v-model="form.fields.agreement" label="Согласие на обработку данных"
                                 hint="Галочка в форме регистрации. Без неё зарегистрироваться нельзя." />

                        <div v-if="form.fields.agreement" class="mt-4 border-t border-[var(--surface-border)] pt-4">
                            <NField label="Соглашение" required :error="form.error('agreement_id')"
                                    hint="Тексты — в разделе «Соглашения».">
                                <NSelect v-model="form.fields.agreement_id" :options="agreementOptions" placeholder="Выберите соглашение"
                                         :invalid="Boolean(form.error('agreement_id'))" />
                            </NField>
                        </div>
                    </div>

                    <p class="text-xs text-[var(--text-muted)]">
                        Новый пользователь получает роль «Пользователь». Роль «Оптовик» выдаётся вручную в разделе
                        «Пользователи». В панель управления ни та, ни другая не пускают.
                    </p>
                </div>

                <!-- Поля -->
                <div v-show="tab === 'fields'" class="grid gap-4">
                    <div class="overflow-x-auto">
                        <table class="w-full text-sm">
                            <thead class="text-left text-xs text-[var(--text-muted)]">
                                <tr class="border-b border-[var(--surface-border)]">
                                    <th class="py-2 pr-4 font-medium">Поле</th>
                                    <th class="w-40 px-3 py-2 text-center font-medium">При регистрации</th>
                                    <th class="w-32 px-3 py-2 text-center font-medium">Обязательное</th>
                                    <th class="w-40 px-3 py-2 text-center font-medium">Использовать для входа</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-[var(--surface-border)]">
                                <tr v-for="field in fields" :key="field.code">
                                    <td class="py-2.5 pr-4">
                                        <span class="text-[var(--text-strong)]">{{ field.label }}</span>
                                        <span v-if="!field.base" class="ml-2 text-xs text-[var(--text-faint)]">своё поле</span>
                                    </td>
                                    <td class="px-3 py-2.5 text-center">
                                        <input v-model="field.show" type="checkbox" :disabled="field.code === 'email'"
                                               class="size-4 rounded border-[var(--surface-border-strong)] text-brand-600">
                                    </td>
                                    <td class="px-3 py-2.5 text-center">
                                        <input v-model="field.required" type="checkbox" :disabled="field.code === 'email' || !field.show"
                                               class="size-4 rounded border-[var(--surface-border-strong)] text-brand-600">
                                    </td>
                                    <td class="px-3 py-2.5 text-center">
                                        <input v-if="field.can_login" type="checkbox" :checked="field.login"
                                               class="size-4 rounded border-[var(--surface-border-strong)] text-brand-600"
                                               @change="toggleLogin(field, $event.target.checked)">
                                        <span v-else class="text-[var(--text-faint)]">—</span>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>

                    <div class="max-w-3xl space-y-1 text-xs text-[var(--text-muted)]">
                        <p>
                            На форме входа одно поле, сейчас в нём принимаются: <span class="font-medium">{{ loginNames }}</span>.
                            Что ввели, система понимает сама: с «@» — e-mail, из цифр — телефон, остальное — логин.
                        </p>
                        <p>E-mail обязателен всегда: на него приходят подтверждение, восстановление пароля и письма о заказах.</p>
                        <p>Свои поля добавляются в разделе «Поля пользователей»; здесь видны те, что можно спросить в форме (без файлов и привязок).</p>
                    </div>
                </div>

                <!-- Защита -->
                <div v-show="tab === 'protection'" class="grid max-w-3xl gap-4">
                    <p class="text-sm text-[var(--text-muted)]">
                        Капча на регистрации и восстановлении пароля. Вход защищён ограничением: после 10 неудачных попыток
                        он закрывается на 15 минут.
                    </p>

                    <div v-for="captcha in captchas" :key="captcha.key"
                         :class="['surface rounded-xl border p-4', captchaOn(captcha.key) && 'border-brand-500']">
                        <NToggle :model-value="captchaOn(captcha.key)" :label="captcha.label" :hint="captcha.hint"
                                 @update:model-value="toggleCaptcha(captcha.key, $event)" />

                        <div v-if="captcha.key === 'yandex' && captchaOn('yandex')"
                             class="mt-4 grid gap-4 border-t border-[var(--surface-border)] pt-4">
                            <NField label="Ключ клиента" required :error="form.error('protection.yandex.client_key')">
                                <NInput v-model="form.fields.protection.yandex.client_key" class="font-mono" />
                            </NField>
                            <NField label="Ключ сервера" required :error="form.error('protection.yandex.server_key')">
                                <NInput v-model="form.fields.protection.yandex.server_key" type="password" autocomplete="new-password" class="font-mono" />
                            </NField>
                            <NToggle v-model="form.fields.protection.yandex.invisible" label="Невидимая капча" />
                        </div>

                        <div v-if="captcha.key === 'google' && captchaOn('google')"
                             class="mt-4 grid gap-4 border-t border-[var(--surface-border)] pt-4">
                            <NField label="Ключ сайта" required :error="form.error('protection.google.site_key')">
                                <NInput v-model="form.fields.protection.google.site_key" class="font-mono" />
                            </NField>
                            <NField label="Секретный ключ" required :error="form.error('protection.google.secret_key')">
                                <NInput v-model="form.fields.protection.google.secret_key" type="password" autocomplete="new-password" class="font-mono" />
                            </NField>
                            <NField label="Версия" hint="Ключи v2 и v3 разные — выберите ту, под которую их создавали.">
                                <NSelect v-model="form.fields.protection.google.version"
                                         :options="[{ value: 'v2', label: 'v2 — галочка «Я не робот»' }, { value: 'v3', label: 'v3 — невидимая, по баллу' }]" />
                            </NField>
                            <NField v-if="form.fields.protection.google.version === 'v3'" label="Минимальный балл"
                                    :error="form.error('protection.google.min_score')" hint="От 0 до 1. Google советует 0.5.">
                                <NInput v-model="form.fields.protection.google.min_score" type="number" min="0" max="1" step="0.1" />
                            </NField>
                        </div>

                        <div v-if="captcha.key === 'nexor' && captchaOn('nexor')"
                             class="mt-4 grid gap-4 border-t border-[var(--surface-border)] pt-4 sm:grid-cols-2">
                            <NField label="Длина кода" :error="form.error('protection.nexor.length')">
                                <NInput v-model="form.fields.protection.nexor.length" type="number" min="4" max="8" />
                            </NField>
                            <NField label="Символы">
                                <NSelect v-model="form.fields.protection.nexor.chars"
                                         :options="[{ value: 'mixed', label: 'Буквы и цифры' }, { value: 'digits', label: 'Только цифры' }]" />
                            </NField>
                            <p v-if="!captchaGd" class="text-xs text-amber-600 sm:col-span-2">
                                На сервере нет PHP-расширения GD — картинка будет упрощённой (SVG), её легче распознать ботам.
                            </p>
                        </div>
                    </div>
                </div>

                <div v-if="canSave" class="mt-6 border-t border-[var(--surface-border)] pt-5">
                    <NButton type="submit" size="lg" :loading="form.busy.value">Сохранить</NButton>
                </div>
            </form>
        </NCard>
    </div>
</template>
