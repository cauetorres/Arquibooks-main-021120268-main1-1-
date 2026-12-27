// tudo ok //

<script setup>
import { onMounted, onUnmounted, ref } from 'vue'
import { useRouter } from 'vue-router'
import { api, getUsuario, limparSessao } from '../api'
import BuscaGlobal from './BuscaGlobal.vue'
import Sino from './Sino.vue'
import { atualizarCopiaLocal, INTERVALO_COPIA_MS } from '../utils/backup'

defineProps({
  pageTitle: { type: String, required: true },
  active: { type: String, required: true },
})

const sidebarOpen = ref(false)
const router = useRouter()
const usuario = getUsuario()

// guarda uma cópia dos dados no navegador (plano B do botão de backup se o servidor/banco cair)
let timerCopia = null
onMounted(() => {
  atualizarCopiaLocal()
  timerCopia = setInterval(atualizarCopiaLocal, INTERVALO_COPIA_MS)
})
onUnmounted(() => clearInterval(timerCopia))

async function sair() {
  try {
    await api('POST', '/auth/logout', {})
  } catch {
    // mesmo se falhar, encerra a sessão local
  }
  limparSessao()
  router.push('/')
}

function toggleSidebar() {
  sidebarOpen.value = !sidebarOpen.value
}

function closeSidebar() {
  sidebarOpen.value = false
}
</script>

<template>
  <div class="app-layout">
    <aside class="sidebar" :class="{ open: sidebarOpen }">
      <div class="sidebar-logo">
        <img src="/src/assets/logo_icon.png" alt="ArquiBooks" class="logo-icon-img" />
        <div>
          <h1>ArquiBooks</h1>
          <small>SISTEMA DE GESTÃO DE BIBLIOTECA</small>
        </div>
      </div>

      <nav class="sidebar-nav">
        <div class="nav-group">
          <p class="nav-group-title">Principal</p>
          <RouterLink to="/dashboard" class="nav-link" :class="{ active: active === 'dashboard' }" @click="closeSidebar">
            <i class="bi bi-speedometer2 nav-icon"></i> Dashboard
          </RouterLink>
        </div>

        <div class="nav-group">
          <p class="nav-group-title">Acervo</p>
          <RouterLink to="/livros" class="nav-link" :class="{ active: active === 'livros' }" @click="closeSidebar">
            <i class="bi bi-book-fill nav-icon"></i> Livros
          </RouterLink>
          <RouterLink to="/pessoas" class="nav-link" :class="{ active: active === 'pessoas' }" @click="closeSidebar">
            <i class="bi bi-people-fill nav-icon"></i> Pessoas
          </RouterLink>
        </div>

        <div class="nav-group">
          <p class="nav-group-title">Circulação</p>
          <RouterLink to="/emprestimos" class="nav-link" :class="{ active: active === 'emprestimos' }" @click="closeSidebar">
            <i class="bi bi-box-arrow-in-down nav-icon"></i> Empréstimos
          </RouterLink>
          <RouterLink to="/devolucoes" class="nav-link" :class="{ active: active === 'devolucoes' }" @click="closeSidebar">
            <i class="bi bi-box-arrow-up nav-icon"></i> Devoluções
          </RouterLink>
        </div>

        <div class="nav-group">
          <p class="nav-group-title">Comunicação</p>
          <RouterLink to="/email" class="nav-link" :class="{ active: active === 'email' }" @click="closeSidebar">
            <i class="bi bi-envelope-fill nav-icon"></i> E-mails Automáticos
          </RouterLink>
        </div>

        <div class="nav-group">
          <p class="nav-group-title">Sistema</p>
          <RouterLink to="/backup" class="nav-link" :class="{ active: active === 'backup' }" @click="closeSidebar">
            <i class="bi bi-cloud-arrow-down-fill nav-icon"></i> Backup
          </RouterLink>
        </div>
      </nav>

      <div class="sidebar-user">
        <div class="user-avatar"></div>
        <div>
          <strong>{{ usuario?.nome || 'Bibliotecária' }}</strong>
          <small>Administrador</small>
        </div>
        <button class="logout-btn" title="Sair" aria-label="Sair" @click="sair">
          <i class="bi bi-box-arrow-right"></i>
        </button>
      </div>
    </aside>

    <div class="sidebar-overlay" v-if="sidebarOpen" @click="closeSidebar"></div>

    <div class="main-area">
      <header class="topbar">
        <div class="topbar-left">
          <button class="menu-toggle-btn" @click="toggleSidebar" aria-label="Abrir menu">☰</button>
          <h2>{{ pageTitle }}</h2>
        </div>
        <div class="topbar-actions">
          <BuscaGlobal />
          <Sino />
        </div>
      </header>

      <main class="page-content">
        <slot />
      </main>
    </div>
  </div>
</template>