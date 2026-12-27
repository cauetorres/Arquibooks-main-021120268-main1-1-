<script setup>
// Sino do topo: avisos gerados a partir dos dados (atrasos, devoluções próximas, livros avariados/extraviados).
// "Lida" fica guardada neste navegador. Atualiza sozinho a cada minuto e ao abrir.
import { computed, onBeforeUnmount, onMounted, ref } from 'vue'
import { useRouter } from 'vue-router'
import { get } from '../api'

const CHAVE = 'arquibooks_notif_lidas'
const router = useRouter()
const raiz = ref(null)
const aberto = ref(false)
const erro = ref('')
const dados = ref({ total: 0, itens: [] })
let timer = null

function lerLidas() {
  try {
    return JSON.parse(localStorage.getItem(CHAVE)) || []
  } catch {
    return []
  }
}
const lidas = ref(lerLidas())
function salvarLidas() {
  try {
    localStorage.setItem(CHAVE, JSON.stringify(lidas.value))
  } catch {
    // sem armazenamento: só não lembra o que já foi lido
  }
}

const ICONES = {
  atraso: { icone: 'bi-exclamation-triangle-fill', cor: '#fa5252' },
  vencendo: { icone: 'bi-clock-fill', cor: '#f59f00' },
  acervo: { icone: 'bi-book-half', cor: '#868e96' },
}
const foiLida = (n) => lidas.value.includes(n.id)
const naoLidas = computed(() => dados.value.itens.filter((n) => !foiLida(n)).length)

async function carregar() {
  try {
    dados.value = await get('/notificacoes')
    erro.value = ''
    // esquece o que já não existe mais (ex.: livro devolvido)
    const ids = new Set(dados.value.itens.map((n) => n.id))
    const mantidas = lidas.value.filter((i) => ids.has(i))
    if (mantidas.length !== lidas.value.length) {
      lidas.value = mantidas
      salvarLidas()
    }
  } catch (e) {
    erro.value = e.message
  }
}

function alternar() {
  aberto.value = !aberto.value
  if (aberto.value) carregar()
}

function abrirItem(n) {
  if (!foiLida(n)) {
    lidas.value = [...lidas.value, n.id]
    salvarLidas()
  }
  aberto.value = false
  const [caminho, qs] = n.link.split('?')
  router.push({ path: caminho, query: { ...Object.fromEntries(new URLSearchParams(qs || '')), ...(n.busca ? { q: n.busca } : {}) } })
}

function marcarTodas() {
  lidas.value = dados.value.itens.map((n) => n.id)
  salvarLidas()
}

const aoClicarFora = (e) => {
  if (raiz.value && !raiz.value.contains(e.target)) aberto.value = false
}
onMounted(() => {
  carregar()
  timer = setInterval(carregar, 60000)
  document.addEventListener('mousedown', aoClicarFora)
})
onBeforeUnmount(() => {
  clearInterval(timer)
  document.removeEventListener('mousedown', aoClicarFora)
})
</script>

<template>
  <div ref="raiz" class="sino">
    <button type="button" class="icon-round-btn sino-btn" aria-label="Notificações" :aria-expanded="aberto" @click="alternar">
      <i class="bi bi-bell-fill"></i>
      <span v-if="naoLidas" class="sino-contador">{{ naoLidas > 9 ? '9+' : naoLidas }}</span>
    </button>

    <div v-if="aberto" class="sino-painel">
      <div class="sino-topo">
        <strong>Notificações</strong>
        <button v-if="naoLidas" type="button" class="sino-link" @click="marcarTodas">Marcar todas como lidas</button>
      </div>
      <p v-if="erro" class="sino-vazio erro">{{ erro }}</p>
      <p v-else-if="!dados.itens.length" class="sino-vazio">Tudo em dia: nenhum aviso no momento.</p>
      <ul v-else class="sino-lista">
        <li v-for="n in dados.itens" :key="n.id">
          <button type="button" class="sino-item" :class="{ lida: foiLida(n) }" @click="abrirItem(n)">
            <span class="sino-icone" :style="{ background: ICONES[n.tipo].cor }"><i class="bi" :class="ICONES[n.tipo].icone"></i></span>
            <span class="sino-texto">
              <strong>{{ n.titulo }}</strong>
              <span>{{ n.texto }}</span>
            </span>
            <span v-if="!foiLida(n)" class="sino-ponto"></span>
          </button>
        </li>
      </ul>
    </div>
  </div>
</template>

<style scoped>
.sino { position: relative; }
.sino-btn { position: relative; display: inline-flex; align-items: center; justify-content: center; font-size: 1rem; color: #1f2430; }
.sino-contador {
  position: absolute; top: -6px; right: -6px; min-width: 18px; height: 18px; padding: 0 4px;
  background: #fa5252; color: #fff; border-radius: 9px; font-size: 0.65rem; font-weight: 700; line-height: 18px; text-align: center;
}
.sino-painel {
  position: absolute; right: 0; top: 46px; z-index: 3000; width: 360px; max-width: 92vw;
  background: #fff; border: 1px solid #e5e7eb; border-radius: 10px; box-shadow: 0 8px 24px rgba(0, 0, 0, 0.12);
}
.sino-topo { display: flex; justify-content: space-between; align-items: center; gap: 0.5rem; padding: 0.75rem 1rem; border-bottom: 1px solid #e5e7eb; font-size: 0.9rem; }
.sino-link { background: none; border: none; color: #4c6ef5; font-size: 0.75rem; font-weight: 600; cursor: pointer; }
.sino-lista { list-style: none; margin: 0; padding: 0; max-height: 380px; overflow-y: auto; }
.sino-vazio { margin: 0; padding: 1.1rem 1rem; font-size: 0.85rem; color: #667085; }
.sino-vazio.erro { color: #c92a2a; }
.sino-item { display: flex; gap: 0.7rem; align-items: flex-start; width: 100%; padding: 0.75rem 1rem; border: none; border-bottom: 1px solid #f1f3f5; background: none; text-align: left; cursor: pointer; }
.sino-item:hover { background: #f8f9fb; }
.sino-item.lida { opacity: 0.55; }
.sino-icone { flex-shrink: 0; width: 30px; height: 30px; border-radius: 50%; color: #fff; display: flex; align-items: center; justify-content: center; font-size: 0.8rem; }
.sino-texto { flex: 1; min-width: 0; display: flex; flex-direction: column; font-size: 0.8rem; line-height: 1.3; }
.sino-texto strong { font-size: 0.82rem; }
.sino-ponto { flex-shrink: 0; width: 8px; height: 8px; margin-top: 6px; border-radius: 50%; background: #4c6ef5; }

/* celular: o painel ocupa a largura da tela, logo abaixo da barra do topo */
@media (max-width: 900px) {
  .sino-painel { position: fixed; left: 12px; right: 12px; top: 70px; width: auto; max-width: none; }
  .sino-lista { max-height: calc(100vh - 170px); }
}
</style>
