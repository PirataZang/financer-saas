<template>
  <Modal :model-value="!!file" :title="title" size="sm" @update:model-value="cancel">
    <div class="cropper">
      <div
        ref="stage"
        class="cropper__stage"
        :class="{ 'is-dragging': dragging, 'is-company': variant === 'company' }"
        tabindex="0"
        role="application"
        aria-label="Área de recorte. Arraste ou use as setas para posicionar; roda do mouse, + e - para o zoom."
        @pointerdown="startDrag"
        @pointermove="drag"
        @pointerup="endDrag"
        @pointercancel="endDrag"
        @wheel.prevent="onWheel"
        @keydown="onKey"
      >
        <img
          v-if="src"
          :src="src"
          alt=""
          draggable="false"
          class="cropper__image"
          :style="imageStyle"
          @load="onLoad"
          @error="onError"
        />
        <div class="cropper__mask" aria-hidden="true" />
      </div>

      <div class="cropper__zoom">
        <i class="fa-solid fa-image cropper__zoom-icon is-small" aria-hidden="true" />
        <input
          v-model.number="zoom"
          type="range"
          min="1"
          :max="MAX_ZOOM"
          step="0.01"
          aria-label="Zoom"
          :disabled="!ready"
        />
        <i class="fa-solid fa-image cropper__zoom-icon" aria-hidden="true" />
      </div>
      <p class="cropper__hint">Arraste para posicionar e use o controle para aproximar.</p>
    </div>

    <template #footer>
      <Button variant="ghost" icon="fa-solid fa-rotate-left" label="Redefinir" :disabled="!ready" @click="reset" />
      <span class="cropper__spacer" />
      <Button variant="secondary" label="Cancelar" @click="cancel" />
      <Button icon="fa-solid fa-check" label="Aplicar" :disabled="!ready" @click="apply" />
    </template>
  </Modal>
</template>

<script setup>
import { computed, nextTick, onUnmounted, ref, watch } from 'vue'
import Modal from '@/components/utils/Modal.vue'
import Button from '@/components/utils/Button.vue'

// Frame a picked image before upload (like Discord): drag to move, zoom with the slider/wheel/keys.
// person (photo): circle, the image always fills it, JPEG on white.
// company (logo): rounded square, zoom 1 shows the whole logo, PNG keeps the transparency.
const props = defineProps({
  file: { type: [File, Blob], default: null },
  variant: { type: String, default: 'person' }, // person | company (see Media.vue)
  title: { type: String, default: 'Ajustar imagem' },
  size: { type: Number, default: 256 }, // output, px
})
const emit = defineEmits(['done', 'cancel', 'error'])

const MAX_ZOOM = 4

const stage = ref(null)
const src = ref(null)
const natural = ref({ w: 0, h: 0 })
const frame = ref(0) // stage side, px (measured: the modal narrows on phones)
const zoom = ref(1)
const offset = ref({ x: 0, y: 0 }) // image center relative to the frame center, px
const dragging = ref(false)
const ready = computed(() => natural.value.w > 0 && frame.value > 0)
let dragStart = null

watch(
  () => props.file,
  (file) => {
    if (src.value) URL.revokeObjectURL(src.value)
    src.value = file ? URL.createObjectURL(file) : null
    natural.value = { w: 0, h: 0 }
  },
)

onUnmounted(() => src.value && URL.revokeObjectURL(src.value))

// Scale at zoom 1: the image covers the frame (photo) or fits inside it whole (logo).
const baseScale = computed(() => {
  const { w, h } = natural.value
  if (!w || !frame.value) return 1
  return props.variant === 'company' ? frame.value / Math.max(w, h) : frame.value / Math.min(w, h)
})
const scale = computed(() => baseScale.value * zoom.value)

// Photo: no gap may show inside the circle. Logo: a small logo moves freely inside the frame.
const clamp = ({ x, y }) => {
  const limitX = Math.abs(natural.value.w * scale.value - frame.value) / 2
  const limitY = Math.abs(natural.value.h * scale.value - frame.value) / 2
  return { x: Math.max(-limitX, Math.min(limitX, x)), y: Math.max(-limitY, Math.min(limitY, y)) }
}
watch(zoom, () => (offset.value = clamp(offset.value)))

const imageStyle = computed(() => ({
  width: `${natural.value.w * scale.value}px`,
  height: `${natural.value.h * scale.value}px`,
  transform: `translate(calc(-50% + ${offset.value.x}px), calc(-50% + ${offset.value.y}px))`,
}))

const reset = () => {
  zoom.value = 1
  offset.value = { x: 0, y: 0 }
}

const onLoad = async (event) => {
  await nextTick()
  frame.value = stage.value?.clientWidth || 280
  natural.value = { w: event.target.naturalWidth, h: event.target.naturalHeight }
  reset()
  stage.value?.focus()
}

const onError = () => {
  emit('error', 'Não foi possível ler esta imagem. Use PNG, JPG ou WebP.')
  emit('cancel')
}

const startDrag = (event) => {
  if (!ready.value) return
  dragging.value = true
  dragStart = { px: event.clientX, py: event.clientY, ...offset.value }
  event.currentTarget.setPointerCapture(event.pointerId)
}

const drag = (event) => {
  if (!dragging.value) return
  offset.value = clamp({ x: dragStart.x + event.clientX - dragStart.px, y: dragStart.y + event.clientY - dragStart.py })
}

const endDrag = () => (dragging.value = false)

const setZoom = (value) => (zoom.value = Math.min(MAX_ZOOM, Math.max(1, value)))

const onWheel = (event) => setZoom(zoom.value * (event.deltaY < 0 ? 1.08 : 1 / 1.08))

const onKey = (event) => {
  const step = event.shiftKey ? 40 : 10
  const moves = { ArrowLeft: [step, 0], ArrowRight: [-step, 0], ArrowUp: [0, step], ArrowDown: [0, -step] }
  if (moves[event.key]) {
    const [dx, dy] = moves[event.key]
    offset.value = clamp({ x: offset.value.x + dx, y: offset.value.y + dy })
  } else if (event.key === '+' || event.key === '=') setZoom(zoom.value * 1.1)
  else if (event.key === '-') setZoom(zoom.value / 1.1)
  else if (event.key === 'Enter') apply()
  else return
  event.preventDefault()
}

// What the frame shows, redrawn at `size` px.
const apply = () => {
  if (!ready.value) return
  const ratio = props.size / frame.value
  const canvas = document.createElement('canvas')
  canvas.width = canvas.height = props.size
  const ctx = canvas.getContext('2d')
  ctx.imageSmoothingQuality = 'high'

  if (props.variant !== 'company') {
    ctx.fillStyle = '#ffffff' // transparent PNG photo: white, not black, behind it
    ctx.fillRect(0, 0, props.size, props.size)
  }

  const w = natural.value.w * scale.value
  const h = natural.value.h * scale.value
  const left = frame.value / 2 + offset.value.x - w / 2
  const top = frame.value / 2 + offset.value.y - h / 2
  ctx.drawImage(stage.value.querySelector('img'), left * ratio, top * ratio, w * ratio, h * ratio)

  const [type, quality] = props.variant === 'company' ? ['image/png'] : ['image/jpeg', 0.9]
  canvas.toBlob((blob) => (blob ? emit('done', blob) : onError()), type, quality)
}

const cancel = () => emit('cancel')
</script>

<style scoped>
.cropper {
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: 14px;
}

.cropper__stage {
  position: relative;
  width: min(300px, 100%);
  aspect-ratio: 1;
  overflow: hidden;
  border-radius: 12px;
  background: #0f172a;
  cursor: grab;
  touch-action: none; /* the drag moves the image, not the page */
  user-select: none;
}

/* Logo: a checkerboard behind it shows what is transparent. */
.cropper__stage.is-company {
  background: repeating-conic-gradient(#e2e8f0 0% 25%, #ffffff 0% 50%) 0 0 / 20px 20px;
}

.cropper__stage.is-dragging {
  cursor: grabbing;
}

.cropper__stage:focus-visible {
  outline: 2px solid var(--color-primary);
  outline-offset: 3px;
}

.cropper__image {
  position: absolute;
  top: 50%;
  left: 50%;
  max-width: none;
  pointer-events: none;
}

/* Darkens everything outside the crop; the circle (photo) or rounded square (logo) is what is kept. */
.cropper__mask {
  position: absolute;
  inset: 0;
  border-radius: 50%;
  box-shadow: 0 0 0 999px rgb(15 23 42 / 0.6);
  outline: 2px solid rgb(255 255 255 / 0.9);
  outline-offset: -2px;
  pointer-events: none;
}

.is-company .cropper__mask {
  border-radius: 14px;
  box-shadow: none;
  outline-color: var(--color-primary);
}

.cropper__zoom {
  display: flex;
  align-items: center;
  gap: 12px;
  width: min(300px, 100%);
}

.cropper__zoom input {
  flex: 1;
  accent-color: var(--color-primary);
}

.cropper__zoom-icon {
  color: var(--color-text-muted);
  font-size: 1.1rem;
}

.cropper__zoom-icon.is-small {
  font-size: 0.75rem;
}

.cropper__hint {
  margin: 0;
  font-size: 0.8125rem;
  color: var(--color-text-muted);
  text-align: center;
}

.cropper__spacer {
  flex: 1;
}
</style>
