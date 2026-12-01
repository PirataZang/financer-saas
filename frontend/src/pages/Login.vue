<template>
  <div class="login-page">
    <aside class="login-aside" aria-hidden="true">
      <div class="login-aside__brand">
        <svg class="login-aside__mark" viewBox="0 0 64 64">
          <rect width="64" height="64" rx="18" fill="currentColor" />
          <rect x="17" y="16" width="9" height="32" rx="4.5" fill="#fff" />
          <rect x="17" y="16" width="30" height="9" rx="4.5" fill="#fff" />
          <rect x="17" y="29.5" width="21" height="9" rx="4.5" fill="#fff" />
          <circle cx="45" cy="45" r="5" fill="#fff" fill-opacity="0.6" />
        </svg>
        <span>{{ APP_NAME }}</span>
      </div>

      <div class="login-aside__pitch">
        <h2>Clientes, projetos e financeiro da sua empresa no mesmo lugar.</h2>
        <ul>
          <li v-for="item in features" :key="item.title">
            <i :class="item.icon" />
            <div>
              <strong>{{ item.title }}</strong>
              <span>{{ item.text }}</span>
            </div>
          </li>
        </ul>
      </div>

      <p class="login-aside__foot">
        <i class="fa-solid fa-shield-halved" />
        Sessões expiram em 7 dias e a conta é bloqueada por alguns minutos após tentativas erradas.
      </p>
    </aside>

    <main class="login-main">
      <div class="login-mobile-brand" aria-hidden="true">
        <i class="fa-solid fa-chart-line" />
        <span>{{ APP_NAME }}</span>
      </div>
      <div class="login-card">
        <header class="login-header">
          <span class="login-header__icon" aria-hidden="true"><i :class="stepInfo.icon" /></span>
          <div>
            <h1>{{ stepInfo.title }}</h1>
            <p>{{ stepInfo.text }}</p>
          </div>
        </header>

        <p v-if="notice" class="login-notice" role="status">
          <i class="fa-solid fa-circle-check" aria-hidden="true" /> {{ notice }}
        </p>

        <!-- Entrar -->
        <form v-if="step === 'login'" class="login-form" @submit.prevent="handleLogin">
          <Input v-model="email" label="E-mail" type="email" autocomplete="email" inputmode="email" placeholder="seu@email.com" required />
          <div>
            <Input v-model="password" label="Senha" :type="showPassword ? 'text' : 'password'" autocomplete="current-password"
              placeholder="Digite sua senha" required />
            <div class="login-form__row">
              <label class="login-check">
                <input v-model="showPassword" type="checkbox" /> Mostrar senha
              </label>
              <button type="button" class="login-link" @click="goTo('forgot')">Esqueci minha senha</button>
            </div>
          </div>

          <p v-if="error" class="form-error" role="alert">{{ error }}</p>

          <Button native-type="submit" variant="primary" size="lg" block icon="fa-solid fa-right-to-bracket"
            :label="loading ? 'Entrando...' : 'Entrar'" :disabled="loading" />

          <p class="login-help">
            Não tem acesso? A conta é criada pelo administrador da sua empresa, em Usuários.
          </p>
        </form>

        <!-- Recuperar senha: pedir o código -->
        <form v-else-if="step === 'forgot'" class="login-form" @submit.prevent="requestCode">
          <Input v-model="email" label="E-mail da sua conta" type="email" autocomplete="email" inputmode="email"
            placeholder="seu@email.com" required />

          <p v-if="error" class="form-error" role="alert">{{ error }}</p>

          <Button native-type="submit" variant="primary" size="lg" block icon="fa-solid fa-paper-plane"
            :label="loading ? 'Enviando...' : 'Enviar código'" :disabled="loading" />

          <button type="button" class="login-link login-link--back" @click="goTo('login')">
            <i class="fa-solid fa-arrow-left" aria-hidden="true" /> Voltar para o login
          </button>
        </form>

        <!-- Recuperar senha: código + nova senha -->
        <form v-else class="login-form" @submit.prevent="resetPassword">
          <p class="login-info">
            <i class="fa-solid fa-envelope-open-text" aria-hidden="true" />
            <span>
              Se <strong>{{ email }}</strong> tiver uma conta ativa, enviamos um código de 6 dígitos para ele. O código vale
              10 minutos. Confira também o spam. Não chegou? Fale com o administrador da sua empresa.
            </span>
          </p>

          <Input v-model="code" class="login-code" label="Código" autocomplete="one-time-code" inputmode="numeric"
            maxlength="6" placeholder="000000" required />
          <Input v-model="newPassword" label="Nova senha" :type="showPassword ? 'text' : 'password'" autocomplete="new-password"
            placeholder="Mínimo de 8 caracteres" required />
          <div>
            <Input v-model="confirmation" label="Repita a nova senha" :type="showPassword ? 'text' : 'password'"
              autocomplete="new-password" required />
            <div class="login-form__row">
              <label class="login-check">
                <input v-model="showPassword" type="checkbox" /> Mostrar senha
              </label>
            </div>
          </div>

          <p v-if="error" class="form-error" role="alert">{{ error }}</p>

          <Button native-type="submit" variant="primary" size="lg" block icon="fa-solid fa-key"
            :label="loading ? 'Salvando...' : 'Redefinir senha'" :disabled="loading || code.length !== 6" />

          <div class="login-links">
            <button type="button" class="login-link" :disabled="cooldown > 0 || loading" @click="requestCode">
              {{ cooldown > 0 ? `Reenviar código (${cooldown}s)` : 'Reenviar código' }}
            </button>
            <button type="button" class="login-link" @click="goTo('login')">Voltar para o login</button>
          </div>
        </form>
      </div>
    </main>
  </div>
</template>

<script setup>
import { computed, onBeforeUnmount, ref } from 'vue'
import { useRouter } from 'vue-router'
import { useAuthStore } from '@/stores/auth'
import { API_URL } from '@/services/api'
import { APP_NAME } from '@/utils/theme'
import Button from '@/components/utils/Button.vue'
import Input from '@/components/utils/Input.vue'

const router = useRouter()
const auth = useAuthStore()

const features = [
  { icon: 'fa-solid fa-users', title: 'Clientes e projetos', text: 'Cadastro, etapas e documentos com variáveis em PDF.' },
  { icon: 'fa-solid fa-chart-line', title: 'Financeiro', text: 'Receitas, despesas, metas e dashboards por período.' },
  { icon: 'fa-solid fa-mobile-screen', title: 'Portal do cliente', text: 'Seus clientes acompanham projetos e contas pelo celular.' },
  { icon: 'fa-brands fa-telegram', title: 'Telegram e Mercado Pago', text: 'Lançamentos pelo bot e vendas importadas sozinhas.' },
]

const STEPS = {
  login: { icon: 'fa-solid fa-right-to-bracket', title: 'Entrar', text: 'Use o e-mail e a senha da sua conta.' },
  forgot: { icon: 'fa-solid fa-unlock-keyhole', title: 'Recuperar senha', text: 'Informe o e-mail da conta para receber um código.' },
  reset: { icon: 'fa-solid fa-key', title: 'Nova senha', text: 'Digite o código recebido e escolha a nova senha.' },
}

const step = ref('login')
const email = ref('')
const password = ref('')
const code = ref('')
const newPassword = ref('')
const confirmation = ref('')
const showPassword = ref(false)
const loading = ref(false)
const error = ref('')
const notice = ref('')
const cooldown = ref(0)
let timer = null

const stepInfo = computed(() => STEPS[step.value])

const goTo = (next) => {
  step.value = next
  error.value = ''
  notice.value = ''
  password.value = ''
}

/** Public endpoint (no session): the first validation message, or the API's own. */
const post = async (url, body) => {
  const response = await fetch(`${API_URL}${url}`, {
    method: 'POST',
    headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
    body: JSON.stringify(body),
  })
  const data = await response.json().catch(() => ({}))
  if (!response.ok) throw new Error(Object.values(data.errors || {})[0]?.[0] || data.message || 'Algo deu errado. Tente de novo.')
  return data
}

const run = async (action) => {
  loading.value = true
  error.value = ''
  try {
    await action()
  } catch (err) {
    error.value = err.message
  } finally {
    loading.value = false
  }
}

const handleLogin = () => run(async () => {
  await auth.login(email.value, password.value)
  await router.push('/')
})

const startCooldown = () => {
  cooldown.value = 60
  clearInterval(timer)
  timer = setInterval(() => {
    if (--cooldown.value <= 0) clearInterval(timer)
  }, 1000)
}

const requestCode = () => run(async () => {
  await post('/auth/password/code', { email: email.value })
  code.value = ''
  goTo('reset')
  startCooldown()
})

const resetPassword = () => run(async () => {
  const data = await post('/auth/password/reset', {
    email: email.value,
    code: code.value,
    password: newPassword.value,
    password_confirmation: confirmation.value,
  })
  newPassword.value = ''
  confirmation.value = ''
  goTo('login')
  notice.value = data.message
})

onBeforeUnmount(() => clearInterval(timer))
</script>

<style scoped>
.login-page {
  display: grid;
  grid-template-columns: minmax(360px, 5fr) 7fr;
  min-height: 100vh;
  background: var(--color-bg-app);
}

/* ---------- painel informativo ---------- */
.login-aside {
  display: flex;
  flex-direction: column;
  justify-content: space-between;
  gap: 40px;
  padding: 48px;
  color: #fff;
  background:
    radial-gradient(circle at 85% 10%, color-mix(in srgb, #fff 14%, transparent), transparent 45%),
    linear-gradient(160deg, var(--color-primary), color-mix(in srgb, var(--color-primary) 70%, #0f172a));
}

.login-aside__brand {
  display: flex;
  align-items: center;
  gap: 12px;
  font-size: 1.15rem;
  font-weight: 700;
}

.login-aside__mark {
  width: 40px;
  height: 40px;
  color: color-mix(in srgb, #fff 22%, transparent);
}

.login-aside__pitch h2 {
  max-width: 22ch;
  margin: 0 0 28px;
  font-size: 1.75rem;
  font-weight: 700;
  line-height: 1.25;
}

.login-aside__pitch ul {
  display: grid;
  gap: 18px;
  margin: 0;
  padding: 0;
  list-style: none;
}

.login-aside__pitch li {
  display: flex;
  gap: 14px;
  align-items: flex-start;
}

.login-aside__pitch li > i {
  display: grid;
  place-items: center;
  width: 36px;
  height: 36px;
  flex-shrink: 0;
  border-radius: 10px;
  background: color-mix(in srgb, #fff 16%, transparent);
}

.login-aside__pitch strong {
  display: block;
  font-size: 0.95rem;
}

.login-aside__pitch span {
  font-size: 0.85rem;
  opacity: 0.85;
}

.login-aside__foot {
  display: flex;
  gap: 10px;
  align-items: flex-start;
  max-width: 44ch;
  margin: 0;
  font-size: 0.8rem;
  opacity: 0.8;
}

/* ---------- cartão ---------- */
.login-main {
  display: flex;
  flex-direction: column;
  gap: 20px;
  align-items: center;
  justify-content: center;
  padding: 32px 24px;
}

.login-card {
  width: 100%;
  max-width: 420px;
  padding: 36px 32px;
  border: 1px solid var(--color-border);
  border-radius: 20px;
  background: var(--color-bg-card);
  box-shadow: var(--shadow-md);
}

.login-header {
  display: flex;
  align-items: center;
  gap: 16px;
  margin-bottom: 24px;
}

.login-header__icon {
  display: grid;
  place-items: center;
  width: 48px;
  height: 48px;
  flex-shrink: 0;
  border-radius: 14px;
  background: var(--color-primary-soft);
  color: var(--color-primary);
  font-size: 1.25rem;
}

.login-header h1 {
  margin: 0 0 4px;
  font-size: 1.35rem;
  font-weight: 700;
  color: var(--color-text);
}

.login-header p {
  margin: 0;
  font-size: 0.875rem;
  color: var(--color-text-muted);
}

.login-form {
  display: flex;
  flex-direction: column;
  gap: 18px;
}

.login-form__row {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 12px;
  margin-top: 8px;
}

.login-check {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  font-size: 0.8125rem;
  color: var(--color-text-secondary);
  cursor: pointer;
}

.login-check input {
  accent-color: var(--color-primary);
}

.login-link {
  padding: 0;
  border: 0;
  background: none;
  font-size: 0.8125rem;
  font-weight: 600;
  color: var(--color-primary);
  cursor: pointer;
}

.login-link:hover:not(:disabled) {
  text-decoration: underline;
}

.login-link:disabled {
  color: var(--color-text-faint);
  cursor: default;
}

.login-link:focus-visible {
  outline: 2px solid var(--color-primary);
  outline-offset: 2px;
  border-radius: 4px;
}

.login-link--back {
  align-self: center;
}

.login-links {
  display: flex;
  justify-content: space-between;
}

.login-help {
  margin: 0;
  padding-top: 16px;
  border-top: 1px solid var(--color-border);
  font-size: 0.8125rem;
  text-align: center;
  color: var(--color-text-muted);
}

.login-info,
.login-notice {
  display: flex;
  gap: 10px;
  align-items: flex-start;
  margin: 0;
  padding: 12px 14px;
  border-radius: 10px;
  font-size: 0.8125rem;
  line-height: 1.5;
}

.login-info {
  background: var(--color-primary-soft);
  color: var(--color-text-secondary);
}

.login-info i {
  margin-top: 2px;
  color: var(--color-primary);
}

.login-notice {
  margin-bottom: 18px;
  border: 1px solid color-mix(in srgb, var(--color-success) 25%, transparent);
  background: var(--color-success-soft);
  color: var(--color-success);
}

.login-code :deep(input) {
  font-size: 1.25rem;
  font-weight: 600;
  letter-spacing: 0.4em;
  text-align: center;
}

.login-mobile-brand {
  display: none;
  align-items: center;
  gap: 10px;
  font-size: 1.05rem;
  font-weight: 700;
  color: var(--color-text);
}

.login-mobile-brand i {
  display: grid;
  place-items: center;
  width: 36px;
  height: 36px;
  border-radius: 10px;
  background: var(--color-primary);
  color: #fff;
}

@media (max-width: 900px) {
  .login-page {
    grid-template-columns: 1fr;
  }

  .login-aside {
    display: none;
  }

  .login-mobile-brand {
    display: flex;
  }
}

@media (max-width: 480px) {
  .login-card {
    padding: 28px 20px;
  }
}
</style>
