<template>
  <div class="panelBody" id="auditBody"></div>
</template>

<script setup>
import { onMounted, watch } from 'vue';
import { activeTab, selectedKey } from '../../../Composables/useOwnershipLogic';

function triggerRender() {
    if (window.renderAudit) {
        window.renderAudit();
    }
}

onMounted(() => {
    setTimeout(triggerRender, 100);
});

watch(activeTab, (val) => {
    if (val === 'auditPane') {
        setTimeout(triggerRender, 50);
    }
});

watch(selectedKey, () => {
    setTimeout(triggerRender, 50);
});
</script>
