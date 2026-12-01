<template>
  <div v-if="loading" class="loading-state">
    <i class="fa-solid fa-spinner fa-spin" aria-hidden="true" />
    <span>Carregando configurações...</span>
  </div>

  <form v-else @submit.prevent="save">
    <h3 class="form-section">Endereço do portal</h3>
    <p class="field-hint portal-hint">
      Envie este link aos seus clientes. Eles entram com o e-mail do cadastro (Clientes) e um código que chega por e-mail, e
      acompanham os projetos, as contas (receitas pendentes vinculadas a eles) e os avisos. Ninguém altera nada pelo portal.
    </p>
    <PortalLinkField v-if="slug" :slug="slug" :company-name="companyName" class="portal-link-block" />

    <h3 class="form-section">Pagamento</h3>
    <div class="form-grid">
      <div class="col-6">
        <Input v-model="form.pix_key" label="Chave PIX" placeholder="CNPJ, e-mail, telefone ou chave aleatória" maxlength="140" />
        <p class="field-hint">Aparece em Contas com o botão "Copiar chave PIX".</p>
      </div>
      <div class="col-12">
        <TextArea v-model="form.payment_instructions" label="Instruções de pagamento" :rows="3" maxlength="1000"
          placeholder="Ex.: Após pagar, envie o comprovante pelo WhatsApp (47) 99999-0000." />
        <p class="field-hint">Opcional. A baixa continua manual em Financeiro › Transações (efetivar).</p>
      </div>
    </div>

    <details class="mail-section">
      <summary class="mail-section__header">
        <i class="fa-solid fa-envelope mail-section__icon" aria-hidden="true" />
        <span class="mail-section__title">
          <strong>E-mail</strong>
          <small>{{ mailStatus }}</small>
        </span>
        <i class="fa-solid fa-chevron-down mail-section__chevron" aria-hidden="true" />
      </summary>
      <div class="mail-section__body">
        <p class="field-hint portal-hint">
          O código de acesso chega aos seus clientes com o nome {{ companyName ? `"${companyName}"` : 'da empresa' }} como remetente. Quando o
          cliente responde, a resposta vai para o e-mail de contato.
        </p>
        <div class="form-grid">
          <div class="col-6">
            <Input v-model="mail.reply_to" type="email" label="E-mail de contato" placeholder="contato@suaempresa.com" maxlength="255"
              tip="Para onde vão as respostas dos clientes (Responder para)." />
          </div>
          <div class="col-12">
            <Switch v-model="mail.smtp_enabled" label="Enviar pelo meu próprio e-mail"
              :text-label="mail.smtp_enabled ? 'Sai do seu endereço, pelo seu servidor' : 'Sai do endereço do sistema, com o seu nome'" />
          </div>
          <template v-if="mail.smtp_enabled">
            <div class="col-12">
              <p class="field-hint smtp-hint">
                Se o envio pelo seu e-mail falhar, o código sai pelo e-mail do sistema e o cliente não fica sem acesso.
              </p>
              <details class="smtp-guide">
                <summary>Como configurar com o Gmail</summary>
                <p>
                  O Gmail não aceita a sua senha normal aqui. Ele pede uma <strong>senha de app</strong>: uma senha de 16 letras que
                  só serve para este sistema enviar e-mails, e que você pode apagar quando quiser sem mexer na senha da conta.
                </p>
                <ol>
                  <li>
                    Ative a <strong>verificação em duas etapas</strong> em
                    <a href="https://myaccount.google.com/security" target="_blank" rel="noopener noreferrer">myaccount.google.com/security</a>.
                    Sem ela, a opção de senha de app não aparece.
                  </li>
                  <li>
                    Logado no Gmail que vai enviar os e-mails, abra a página de senhas de app:
                    <Button type="link" href="https://myaccount.google.com/apppasswords" target="_blank" rel="noopener noreferrer"
                      size="sm" icon="fa-solid fa-arrow-up-right-from-square" label="Clique aqui para criar a senha de app"
                      class="smtp-guide__cta" />
                  </li>
                  <li>Em "Nome do app", digite algo como <em>Portal do cliente</em> e clique em <strong>Criar</strong>.</li>
                  <li>Copie a senha que aparece (ex.: <code>abcd efgh ijkl mnop</code>). Ela só é mostrada uma vez.</li>
                  <li>
                    Preencha abaixo: servidor <code>smtp.gmail.com</code>, porta <strong>587</strong>, usuário = o seu Gmail completo
                    e senha = a senha de app.
                  </li>
                  <li>Clique em <strong>Salvar e enviar e-mail de teste</strong> e confira se ele chegou.</li>
                </ol>
                <p>
                  Se o Google disser que a configuração não está disponível, a verificação em duas etapas ainda não foi ativada ou,
                  em e-mail de empresa (Google Workspace), o administrador bloqueou senhas de app. Para parar de enviar pelo seu
                  Gmail, apague a senha em <em>apppasswords</em> ou desligue a opção acima.
              </p>
            </details>
          </div>
          <div class="col-6">
            <Input v-model="mail.smtp_host" label="Servidor SMTP" placeholder="smtp.gmail.com" maxlength="255" autocomplete="off" />
          </div>
          <div class="col-6">
            <Select v-model="mail.smtp_port" label="Porta" :options="ports" />
          </div>
          <div class="col-6">
            <Input v-model="mail.smtp_username" label="Usuário" placeholder="seuemail@gmail.com" maxlength="255" autocomplete="off" />
          </div>
          <div class="col-6">
            <Input v-model="mail.smtp_password" type="password" label="Senha" autocomplete="new-password" maxlength="255"
              :placeholder="hasPassword ? 'Salva. Preencha só para trocar' : 'Senha de app'" />
          </div>
          <div class="col-6">
            <Input v-model="mail.smtp_from_address" type="email" label="Endereço do remetente" maxlength="255"
              :placeholder="mail.smtp_username || 'Igual ao usuário'" tip="Deixe em branco para usar o usuário. Precisa ser um endereço que esse servidor aceite enviar." />
          </div>
        </template>
        <div class="col-12">
          <Button variant="secondary" size="sm" :icon="testing ? 'fa-solid fa-spinner fa-spin' : 'fa-solid fa-paper-plane'"
            label="Salvar e enviar e-mail de teste" :disabled="testing || saving" @click="sendTest" />
          <p class="field-hint">O teste vai para {{ mail.reply_to || auth.user?.email }}.</p>
        </div>
        </div>
      </div>
    </details>

    <div v-if="error" class="form-error" style="margin-top: 16px">{{ error }}</div>

    <FormActions :saving="saving" cancel-label="Descartar alterações" cancel-icon="fa-solid fa-rotate-left" @cancel="load" />
  </form>
</template>

<script setup>
import { computed, onMounted, ref } from 'vue'
import { apiFetch } from '@/services/api'
import { swal } from '@/plugins/swal'
import { useAuthStore } from '@/stores/auth'
import Input from '@/components/utils/Input.vue'
import TextArea from '@/components/utils/TextArea.vue'
import Select from '@/components/utils/Select.vue'
import Switch from '@/components/utils/Switch.vue'
import Button from '@/components/utils/Button.vue'
import FormActions from '@/components/ui/FormActions.vue'
import PortalLinkField from '@/components/portal/PortalLinkField.vue'

const auth = useAuthStore()
const form = ref({ pix_key: '', payment_instructions: '' })
const slug = ref('')
const MAIL_FIELDS = ['reply_to', 'smtp_enabled', 'smtp_host', 'smtp_port', 'smtp_username', 'smtp_from_address']
const ports = [
  { value: 587, label: '587 (STARTTLS, recomendada)' },
  { value: 465, label: '465 (SSL)' },
  { value: 2525, label: '2525' },
  { value: 25, label: '25' },
]
const mail = ref({ smtp_enabled: false, smtp_port: 587, smtp_password: '' })
const hasPassword = ref(false)
const loading = ref(true)
const saving = ref(false)
const testing = ref(false)
const error = ref('')
// Shown on the closed accordion header, so the current setup is visible without opening it.
const mailStatus = computed(() =>
  mail.value.smtp_enabled && mail.value.smtp_host
    ? `Enviando pelo seu e-mail (${mail.value.smtp_from_address || mail.value.smtp_username})`
    : 'Enviando pelo e-mail do sistema, com o nome da sua empresa',
)
const companyName = computed(() => auth.user?.company?.trade_name || auth.user?.company?.name || '')

const load = async () => {
  loading.value = true
  error.value = ''
  try {
    const [response, mailResponse] = await Promise.all([apiFetch('/settings/portal'), apiFetch('/settings/portal/mail')])
    if (!response.ok || !mailResponse.ok) throw new Error('Não foi possível carregar as configurações.')
    const data = await response.json()
    form.value = { pix_key: data.values.pix_key ?? '', payment_instructions: data.values.payment_instructions ?? '' }
    slug.value = data.slug
    fillMail(await mailResponse.json())
  } catch (err) {
    error.value = err.message
  } finally {
    loading.value = false
  }
}

// The password never comes back from the API: an empty field keeps the saved one.
const fillMail = (data) => {
  mail.value = { ...Object.fromEntries(MAIL_FIELDS.map((key) => [key, data[key] ?? ''])), smtp_enabled: !!data.smtp_enabled, smtp_password: '' }
  hasPassword.value = data.has_password
}

const request = async (url, method, body) => {
  const response = await apiFetch(url, { method, body: body && JSON.stringify(body) })
  const data = await response.json()
  if (!response.ok) throw new Error(Object.values(data.errors || {})[0]?.[0] || data.message || 'Não foi possível salvar.')
  return data
}

const persist = async () => {
  await request('/settings/portal', 'PUT', form.value)
  const blankToNull = Object.fromEntries(Object.entries(mail.value).map(([key, value]) => [key, value === '' ? null : value]))
  fillMail(await request('/settings/portal/mail', 'PUT', blankToNull))
  await auth.refreshUser()
}

const save = async () => {
  saving.value = true
  error.value = ''
  try {
    await persist()
    swal.toastSuccess('Portal do cliente salvo.')
  } catch (err) {
    error.value = err.message
  } finally {
    saving.value = false
  }
}

const sendTest = async () => {
  testing.value = true
  error.value = ''
  try {
    await persist()
    swal.toastSuccess((await request('/settings/portal/mail/test', 'POST')).message)
  } catch (err) {
    error.value = err.message
  } finally {
    testing.value = false
  }
}

onMounted(load)
</script>

<style scoped>
.portal-hint {
  margin: 0 0 12px;
}

.portal-link-block {
  margin-bottom: 24px;
}

.smtp-hint {
  margin: 0;
}

.mail-section {
  margin-top: 24px;
  border: 1px solid var(--color-border);
  border-radius: 8px;
  background: var(--color-bg-card);
}

.mail-section[open] {
  border-color: var(--color-border-strong);
}

.mail-section__header {
  display: flex;
  align-items: center;
  gap: 12px;
  padding: 12px 14px;
  border-radius: 8px;
  cursor: pointer;
  list-style: none;
  user-select: none;
}

.mail-section__header::-webkit-details-marker {
  display: none;
}

.mail-section__header:hover {
  background: var(--color-bg-muted);
}

.mail-section__header:focus-visible {
  outline: 2px solid var(--color-primary);
  outline-offset: -2px;
}

.mail-section__icon {
  display: grid;
  place-items: center;
  width: 32px;
  height: 32px;
  flex-shrink: 0;
  border-radius: 8px;
  background: var(--color-primary-soft);
  color: var(--color-primary);
}

.mail-section__title {
  display: flex;
  flex: 1;
  flex-direction: column;
  min-width: 0;
}

.mail-section__title strong {
  color: var(--color-text);
  font-size: 0.9rem;
}

.mail-section__title small {
  overflow: hidden;
  color: var(--color-text-muted);
  font-size: 0.75rem;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.mail-section__chevron {
  color: var(--color-text-muted);
  transition: transform 0.2s ease;
}

.mail-section[open] .mail-section__chevron {
  transform: rotate(180deg);
}

.mail-section__body {
  padding: 14px;
  border-top: 1px solid var(--color-border);
}

@media (prefers-reduced-motion: reduce) {
  .mail-section__chevron {
    transition: none;
  }
}

.smtp-guide {
  margin-top: 10px;
  padding: 10px 14px;
  border: 1px solid var(--color-border);
  border-radius: 8px;
  background: var(--color-bg-muted);
  font-size: 0.8125rem;
  line-height: 1.55;
  color: var(--color-text-secondary);
}

.smtp-guide summary {
  cursor: pointer;
  font-weight: 600;
  color: var(--color-primary);
}

.smtp-guide ol {
  margin: 8px 0;
  padding-left: 20px;
}

.smtp-guide__cta {
  display: flex;
  width: fit-content;
  margin: 8px 0 4px;
}

.smtp-guide li + li {
  margin-top: 4px;
}

.smtp-guide p {
  margin: 8px 0 0;
}

.portal-link-block + .form-section {
  padding-top: 20px;
  border-top: 1px solid var(--color-border);
}
</style>
