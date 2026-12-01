<template>
  <div class="media" :class="`is-${variant}`">
    <button
      type="button"
      class="media__frame"
      :title="`${hasImage ? 'Trocar' : 'Escolher'} ${noun} (PNG, JPG ou WebP)`"
      :aria-label="`${hasImage ? 'Trocar' : 'Escolher'} ${noun}`"
      @click="input.click()"
    >
      <MediaAvatar class="media__avatar" :name="name" :url="change === false ? null : url" :preview="preview" :variant="variant" />
      <span class="media__overlay" aria-hidden="true"><i class="fa-solid fa-camera" /></span>
      <span class="media__badge" aria-hidden="true"><i class="fa-solid fa-pen" /></span>
    </button>

    <button v-if="hasImage" type="button" class="media__remove" :aria-label="`Remover ${noun}`" :title="`Remover ${noun}`" @click="remove">
      <i class="fa-solid fa-xmark" aria-hidden="true" />
    </button>

    <input ref="input" type="file" accept="image/png,image/jpeg,image/webp" hidden @change="pick" />

    <MediaCropModal :file="picked" :variant="variant" :title="`Ajustar ${noun}`" @done="setChange" @cancel="picked = null" @error="emit('error', $event)" />
  </div>
</template>

<script setup>
import { computed, onUnmounted, ref } from 'vue'
import { apiFetch } from '@/services/api'
import MediaAvatar from './MediaAvatar.vue'
import MediaCropModal from './MediaCropModal.vue'

/**
 * Photo/logo field: click the image to pick a file, frame it (MediaCropModal), ✕ to remove.
 * Nothing is uploaded on pick: the change waits for the form's Salvar, which calls save(endpoint)
 * (so Cancelar really cancels, and a new record can get its photo once it has an id).
 *
 *   <Media ref="photo" :url="user.avatar_url" :name="form.name" />
 *   await photo.value.save(`/users/${id}/avatar`)   // POST the new image, DELETE if removed, nothing if untouched
 */
const props = defineProps({
  url: { type: String, default: null }, // the saved image (avatar_url / logo_url)
  name: { type: String, default: '' }, // initials while there is no image
  // person: photo, circle crop. company: logo, whole inside a rounded square, transparency kept.
  variant: { type: String, default: 'person' },
})
const emit = defineEmits(['error'])

const noun = computed(() => (props.variant === 'company' ? 'logo' : 'foto'))

const input = ref(null)
const picked = ref(null) // file being framed in the modal
const change = ref(null) // pending: Blob = new image, false = remove, null = untouched
const preview = ref(null)

const setChange = (value) => {
  picked.value = null
  if (preview.value) URL.revokeObjectURL(preview.value)
  preview.value = value instanceof Blob ? URL.createObjectURL(value) : null
  change.value = value
}
onUnmounted(() => preview.value && URL.revokeObjectURL(preview.value))

const hasImage = computed(() => !!preview.value || (!!props.url && change.value !== false))

const pick = (event) => {
  picked.value = event.target.files?.[0] || null
  event.target.value = '' // picking the same file again still fires change
}

// An image only picked (not saved yet) is just dropped.
const remove = () => setChange(props.url ? false : null)

/** Sends the pending change. Returns the API's JSON (the updated record) or null if nothing changed. */
const save = async (endpoint) => {
  if (change.value === null) return null

  let response
  if (change.value) {
    const body = new FormData()
    body.append('image', change.value, change.value.type === 'image/png' ? 'imagem.png' : 'imagem.jpg')
    response = await apiFetch(endpoint, { method: 'POST', body })
  } else {
    response = await apiFetch(endpoint, { method: 'DELETE' })
  }

  const data = await response.json().catch(() => ({}))
  if (!response.ok) throw new Error(Object.values(data.errors || {})[0]?.[0] || data.message || `Não foi possível salvar a ${noun.value}.`)
  setChange(null)
  return data
}

defineExpose({ save, reset: () => setChange(null), dirty: computed(() => change.value !== null) })
</script>

<style scoped>
.media {
  position: relative;
  flex: 0 0 auto;
  width: 68px;
  height: 68px;
}

.media__frame,
.media__avatar,
.media__overlay {
  border-radius: 50%;
}

.is-company .media__frame,
.is-company .media__avatar,
.is-company .media__overlay {
  border-radius: 14px;
}

.media__frame {
  position: relative;
  width: 100%;
  height: 100%;
  padding: 0;
  border: 0;
  background: none;
  cursor: pointer;
}

.media__frame:focus-visible {
  outline: 2px solid var(--color-primary);
  outline-offset: 3px;
}

.media__avatar {
  width: 100%;
  height: 100%;
  display: grid;
  place-items: center;
  background: var(--color-primary);
  color: #ffffff;
  font-size: 1.3rem;
  font-weight: 700;
}

.is-company .media__avatar:not(.is-logo) {
  background: var(--color-primary-soft);
  color: var(--color-primary);
}

.media__overlay {
  position: absolute;
  inset: 0;
  display: grid;
  place-items: center;
  background: rgb(15 23 42 / 0.45);
  color: #ffffff;
  font-size: 1.1rem;
  opacity: 0;
  transition: opacity 0.15s ease;
}

.media__frame:hover .media__overlay,
.media__frame:focus-visible .media__overlay {
  opacity: 1;
}

/* Always visible: touch screens have no hover to reveal the overlay. */
.media__badge,
.media__remove {
  position: absolute;
  display: grid;
  place-items: center;
  width: 24px;
  height: 24px;
  border-radius: 50%;
  border: 2px solid #ffffff;
  font-size: 0.65rem;
  box-shadow: 0 1px 3px rgb(15 23 42 / 0.2);
}

.media__badge {
  right: -4px;
  bottom: -4px;
  background: var(--color-primary);
  color: #ffffff;
}

.media__remove {
  top: -4px;
  right: -4px;
  padding: 0;
  background: #ffffff;
  color: var(--color-text-muted);
  border-color: var(--color-border);
  cursor: pointer;
}

.media__remove:hover,
.media__remove:focus-visible {
  color: var(--color-danger);
  border-color: var(--color-danger);
}
</style>
