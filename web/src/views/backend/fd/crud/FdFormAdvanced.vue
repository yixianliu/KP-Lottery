<template>
    <el-collapse v-model="open" class="fd-advanced">
        <el-collapse-item name="advanced">
            <template #title>
                <span class="fd-advanced-title">{{ t('fd.shell.advancedTitle', { n: count }) }}</span>
            </template>
            <div class="fd-form-grid">
                <slot />
            </div>
        </el-collapse-item>
    </el-collapse>
</template>

<script setup lang="ts">
import { ref } from 'vue'
import { useI18n } from 'vue-i18n'

defineOptions({ name: 'fd/formAdvanced' })

defineProps<{ count: number }>()

const { t } = useI18n()
const open = ref<string[]>([])
</script>
