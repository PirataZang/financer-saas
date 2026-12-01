<template>
  <span class="media-avatar" :class="{ 'is-logo': variant === 'company' && showImage }" :aria-label="name || undefined">
    <img v-if="showImage" :src="src" alt="" :style="{ objectFit: variant === 'company' ? 'contain' : 'cover' }" @error="broken = true" />
    <slot v-else>{{ initials }}</slot>
  </span>
</template>

<script setup>
import { computed, ref, watch } from 'vue'
import { API_URL } from '@/services/api'

// Shows a person's photo or a company's logo, else the initials (or the slot, e.g. an icon).
// url: avatar_url / logo_url from the API, a signed link relative to it. Size, shape and colors
// come from the parent's class; this only fills the box.
const props = defineProps({
  name: { type: String, default: '' },
  url: { type: String, default: null },
  // A local preview (blob: URL) before upload; wins over url.
  preview: { type: String, default: null },
  // person: photo fills the box. company: logo whole, on white; initials skip "Ltda", "de"...
  variant: { type: String, default: 'person' },
})

const broken = ref(false)
const src = computed(() => props.preview || (props.url ? API_URL + props.url : null))
const showImage = computed(() => !!src.value && !broken.value)
watch(src, () => (broken.value = false))

const COMPANY_FILLERS = new Set(['ltda', 'eireli', 'me', 'epp', 'sa', 's/a', 'de', 'da', 'do', 'das', 'dos', 'e'])

// "Ana Maria Souza" → "AM"; company "Padaria São José Ltda" → "PS", "Acme" → "AC".
const initials = computed(() => {
  let words = String(props.name || '').split(/\s+/).filter(Boolean)
  if (props.variant === 'company') {
    words = words.filter((word) => !COMPANY_FILLERS.has(word.toLowerCase()))
    if (words.length === 1) return words[0].slice(0, 2).toUpperCase()
  }
  return words.slice(0, 2).map((word) => word[0]).join('').toUpperCase() || '?'
})
</script>

<style scoped>
.media-avatar {
  overflow: hidden;
}

.media-avatar img {
  width: 100%;
  height: 100%;
  display: block;
}

/* A logo keeps its own colors: white behind it (transparent PNGs), hairline border. No padding: the image
   must reach the edge so the box's rounded corners clip it (with padding a square logo kept square corners). */
.media-avatar.is-logo {
  background: #ffffff;
  box-shadow: inset 0 0 0 1px var(--color-border);
}
</style>
