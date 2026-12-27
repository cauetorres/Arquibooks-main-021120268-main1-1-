<script setup>
import { onMounted, onUnmounted } from 'vue'

defineProps({ titulo: { type: String, required: true }, largo: { type: Boolean, default: false } })
const emit = defineEmits(['fechar'])

// fecha com ESC e trava a rolagem da página enquanto o modal está aberto
const aoTeclar = (e) => e.key === 'Escape' && emit('fechar')
onMounted(() => {
  document.addEventListener('keydown', aoTeclar)
  document.body.style.overflow = 'hidden'
})
onUnmounted(() => {
  document.removeEventListener('keydown', aoTeclar)
  document.body.style.overflow = ''
})
</script>

<template>
  <div class="ab-modal-backdrop" @mousedown.self="$emit('fechar')">
    <div class="ab-modal-box" :class="{ largo }" role="dialog" aria-modal="true">
      <div class="ab-modal-head">
        <h3>{{ titulo }}</h3>
        <button type="button" class="ab-modal-x" aria-label="Fechar" @click="$emit('fechar')">×</button>
      </div>
      <div class="ab-modal-body">
        <slot />
      </div>
    </div>
  </div>
</template>
