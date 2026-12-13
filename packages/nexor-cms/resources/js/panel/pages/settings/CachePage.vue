<script setup>
import { computed, onMounted, reactive, ref } from 'vue';
import NBadge from '../../components/ui/NBadge.vue';
import NButton from '../../components/ui/NButton.vue';
import NCard from '../../components/ui/NCard.vue';
import NField from '../../components/ui/NField.vue';
import NIcon from '../../components/ui/NIcon.vue';
import NInput from '../../components/ui/NInput.vue';
import NPageHeader from '../../components/ui/NPageHeader.vue';
import NToggle from '../../components/ui/NToggle.vue';
import { api } from '../../api';
import { useForm } from '../../composables/useForm';
import { useUi } from '../../stores/ui';

const ui = useUi();

const state = ref(null);
const busy = ref(null);
const output = ref('');

const form = useForm({ components: false, components_ttl: 3600, menu: true, menu_ttl: 3600 });

const tones = {
    ok: { color: 'green', label: 'В порядке', icon: 'check' },
    warning: { color: 'amber', label: 'Можно лучше', icon: 'info' },
    problem: { color: 'red', label: 'Мешает', icon: 'alert' },
};

const problems = computed(() => (state.value?.checks ?? []).filter((check) => check.status !== 'ok').length);

function fill(data) {
    state.value = data;
    form.fill({ ...data.settings });
}

function formatSize(bytes) {
    if (bytes === null || bytes === undefined) {
        return null;
    }

    return bytes >= 1048576 ? `${(bytes / 1048576).toFixed(1)} МБ` : `${Math.max(1, Math.round(bytes / 1024))} КБ`;
}

function formatDate(value) {
    return value ? new Date(value).toLocaleString('ru-RU', { dateStyle: 'short', timeStyle: 'short' }) : null;
}

/** Время жизни в понятных единицах. */
function formatTtl(seconds) {
    if (seconds % 86400 === 0) {
        return `${seconds / 86400} сут.`;
    }

    return seconds % 3600 === 0 ? `${seconds / 3600} ч.` : `${Math.round(seconds / 60)} мин.`;
}

async function load() {
    try {
        fill((await api.get('cache')).data);
    } catch (error) {
        ui.notifyError(error);
    }
}

async function call(key, method, path, body = {}) {
    busy.value = key;

    try {
        const data = await api[method](path, body);

        ui.notify(data.message);
        output.value = data.output ?? '';
        fill(data.data);
    } catch (error) {
        ui.notifyError(error);
    } finally {
        busy.value = null;
    }
}

const laravel = (action, part = 'all') => call(`laravel.${action}.${part}`, 'post', 'cache/laravel', { action, part });
const clearCache = (code) => call(`clear.${code}`, 'post', 'cache/clear', { code });

async function clearEverything() {
    const confirmed = await ui.confirm({
        title: 'Сбросить весь кеш приложения?',
        message: 'Сайт несколько первых открытий страниц будет медленнее, пока кеш не наберётся заново.',
        confirmLabel: 'Сбросить',
    });

    if (confirmed) {
        await clearCache('all');
    }
}

async function saveSettings() {
    const data = await form.submit('put', 'cache/settings');

    if (data) {
        fill(data.data);
    }
}

onMounted(load);
</script>

<template>
    <div>
        <NPageHeader title="Кеширование"
                     description="Что мешает скорости сайта, кеш Laravel, кеш данных и компонентов." />

        <div v-if="!state" class="text-sm text-[var(--text-muted)]">Загрузка…</div>

        <div v-else class="space-y-6">
            <!-- Состояние сервера -->
            <NCard title="Состояние сайта"
                   :description="problems ? `Можно ускорить: ${problems}` : 'Всё, что видно отсюда, настроено.'"
                   :padding="false">
                <ul class="divide-y divide-[var(--surface-border)]">
                    <li v-for="check in state.checks" :key="check.code" class="flex items-start gap-3 px-5 py-3.5">
                        <NIcon :name="tones[check.status].icon" size="size-5 mt-0.5 shrink-0"
                               :class="{
                                   'text-emerald-600 dark:text-emerald-400': check.status === 'ok',
                                   'text-amber-600 dark:text-amber-400': check.status === 'warning',
                                   'text-red-600 dark:text-red-400': check.status === 'problem',
                               }" />
                        <div class="min-w-0 flex-1">
                            <div class="flex flex-wrap items-center gap-x-3 gap-y-1">
                                <span class="text-sm font-medium text-[var(--text-strong)]">{{ check.label }}</span>
                                <span class="text-sm text-[var(--text-muted)]">{{ check.value }}</span>
                            </div>
                            <p v-if="check.hint" class="mt-1 text-xs text-[var(--text-muted)]">{{ check.hint }}</p>
                        </div>
                        <NBadge :color="tones[check.status].color">{{ tones[check.status].label }}</NBadge>
                    </li>
                </ul>
            </NCard>

            <div class="grid gap-6 xl:grid-cols-2">
                <!-- Кеш Laravel -->
                <NCard title="Кеш Laravel" description="То же, что php artisan optimize в консоли. На рабочем сайте держите собранным.">
                    <p v-if="state.laravel_problem"
                       class="mb-4 flex items-start gap-2 rounded-lg bg-red-50 p-3 text-xs text-red-700 dark:bg-red-500/10 dark:text-red-300">
                        <NIcon name="alert" size="size-4 shrink-0" />
                        {{ state.laravel_problem }}
                    </p>

                    <ul class="mb-5 divide-y divide-[var(--surface-border)] text-sm">
                        <li v-for="(part, code) in state.laravel" :key="code" class="flex items-center gap-3 py-2">
                            <span class="flex-1 text-[var(--text-strong)]">{{ part.label }}</span>
                            <span class="text-xs text-[var(--text-muted)]">
                                <template v-if="part.stale">.env изменён после сборки</template>
                                <template v-else-if="code === 'views'">{{ part.cached ? 'скомпилированы' : 'не скомпилированы' }}</template>
                                <template v-else-if="part.cached">собран {{ formatDate(part.built_at) }}</template>
                                <template v-else>не собран</template>
                            </span>
                            <NBadge :color="part.stale ? 'red' : (part.cached ? 'green' : 'gray')">
                                {{ part.stale ? 'устарел' : (part.cached ? 'есть' : 'нет') }}
                            </NBadge>
                            <NButton size="sm" variant="ghost" :loading="busy === `laravel.build.${code}`"
                                     :disabled="Boolean(busy)" @click="laravel('build', code)">
                                Собрать
                            </NButton>
                            <NButton size="sm" variant="ghost" :loading="busy === `laravel.clear.${code}`"
                                     :disabled="Boolean(busy) || !part.cached" @click="laravel('clear', code)">
                                Сбросить
                            </NButton>
                        </li>
                    </ul>

                    <div class="flex flex-wrap gap-2">
                        <NButton icon="save" :loading="busy === 'laravel.build.all'" :disabled="Boolean(busy)"
                                 @click="laravel('build')">
                            Собрать кеш
                        </NButton>
                        <NButton variant="secondary" :loading="busy === 'laravel.clear.all'" :disabled="Boolean(busy)"
                                 @click="laravel('clear')">
                            Сбросить всё
                        </NButton>
                    </div>

                    <p class="mt-3 text-xs text-[var(--text-muted)]">
                        Пока кеш собран, сайт не читает .env. CMS собирает его заново сама после своих правок .env,
                        обновления и восстановления; после ручной правки .env нажмите «Собрать кеш».
                    </p>

                    <pre v-if="output" class="mt-3 max-h-40 overflow-auto rounded-lg bg-[var(--surface-muted)] p-3 text-xs whitespace-pre-wrap">{{ output }}</pre>
                </NCard>

                <!-- Настройки -->
                <NCard title="Кеш компонентов и меню">
                    <form class="space-y-5" @submit.prevent="saveSettings">
                        <NToggle v-model="form.fields.components" label="Кешировать компоненты"
                                 hint="Списки, разделы, карточки и фильтры каталога берут данные из кеша, а не из базы. Сбрасывается сам при любой правке инфоблоков и каталога." />

                        <NField label="Время жизни кеша компонентов, сек." :error="form.error('components_ttl')"
                                :hint="`${formatTtl(Number(form.fields.components_ttl) || 0)} Отдельному компоненту: cache=&quot;600&quot; или cache=&quot;0&quot; — без кеша.`">
                            <NInput v-model="form.fields.components_ttl" type="number" min="60" class="w-40"
                                    :disabled="!form.fields.components" />
                        </NField>

                        <NToggle v-model="form.fields.menu" label="Кешировать меню"
                                 hint="Собранные деревья меню. Сбрасываются сами при правке меню и разделов." />

                        <NField label="Время жизни кеша меню, сек." :error="form.error('menu_ttl')"
                                :hint="formatTtl(Number(form.fields.menu_ttl) || 0)">
                            <NInput v-model="form.fields.menu_ttl" type="number" min="60" class="w-40"
                                    :disabled="!form.fields.menu" />
                        </NField>

                        <NButton type="submit" :loading="form.busy.value">Сохранить</NButton>
                    </form>
                </NCard>
            </div>

            <!-- Кеш данных -->
            <NCard title="Кеш данных" :padding="false">
                <template #actions>
                    <span class="text-xs text-[var(--text-muted)]">
                        Хранилище: {{ state.store.driver }}<template v-if="state.store.entries !== null">,
                        записей {{ state.store.entries }}</template><template v-if="formatSize(state.store.bytes)">,
                        {{ formatSize(state.store.bytes) }}</template>
                    </span>
                </template>

                <ul class="divide-y divide-[var(--surface-border)]">
                    <li v-for="cache in state.caches" :key="cache.code" class="flex items-center gap-3 px-5 py-3">
                        <div class="min-w-0 flex-1">
                            <p class="text-sm font-medium text-[var(--text-strong)]">
                                {{ cache.label }}
                                <span v-if="cache.code === 'components' && state.components_entries !== null"
                                      class="ml-1 text-xs font-normal text-[var(--text-muted)]">
                                    записей: {{ state.components_entries }}
                                </span>
                            </p>
                            <p class="text-xs text-[var(--text-muted)]">{{ cache.hint }}</p>
                        </div>
                        <NButton size="sm" variant="secondary" :loading="busy === `clear.${cache.code}`"
                                 :disabled="Boolean(busy)" @click="clearCache(cache.code)">
                            Сбросить
                        </NButton>
                    </li>
                </ul>

                <div class="flex flex-wrap gap-2 border-t border-[var(--surface-border)] px-5 py-4">
                    <NButton variant="secondary" :loading="busy === 'clear.all'" :disabled="Boolean(busy)" @click="clearEverything">
                        Сбросить весь кеш
                    </NButton>
                    <NButton v-if="state.store.driver === 'database'" variant="ghost"
                             :loading="busy === 'prune'" :disabled="Boolean(busy)"
                             @click="call('prune', 'post', 'cache/prune')">
                        Удалить просроченное<template v-if="state.store.expired">: {{ state.store.expired }}</template>
                    </NButton>
                </div>
            </NCard>
        </div>
    </div>
</template>
