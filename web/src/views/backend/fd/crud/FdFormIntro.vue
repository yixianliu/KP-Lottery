<template>
    <div class="fd-form-intro">
        <Icon name="fa fa-info-circle" />
        <span>{{ t('fd.shell.formIntro', { n: requiredCount }) }}</span>
    </div>
</template>

<script setup lang="ts">
import { useI18n } from 'vue-i18n'

defineOptions({ name: 'fd/formIntro' })

defineProps<{ requiredCount: number }>()

const { t } = useI18n()
</script>
