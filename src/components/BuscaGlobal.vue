<script setup>
// Barra de busca do topo: procura pessoas (aluno, professor, funcionário, visitante), livros e empréstimos em aberto.
// Clicar num resultado abre a tela correspondente já filtrada (?q=...). No celular vira um ícone que expande o campo.
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { useRouter } from 'vue-router'
import { fmtData, get, statusEmprestimo } from '../api'

const router = useRouter()
const raiz = ref(null)
const entrada = ref(null)
const q = ref('')
const aberto = ref(false) // painel de resultados
const expandida = ref(false) // campo aberto no celular
const carregando = ref(false)
const erro = ref('')
const res = ref({ pessoas: [], livros: [], emprestimos: [] })
const ativo = ref(-1) // item marcado pelas setas do teclado
let timer = null
let seq = 0

const termo = computed(() => q.value.trim())
const mostrar = computed(() => aberto.value && termo.value.length >= 2)

// lista única (na ordem exibida) para navegar com as setas
const itens = computed(() => {
  const l = []
  for (const p of res.value.pessoas) {
    l.push({
      grupo: 'Pessoas',
      id: 'p' + p.id,
      icone: 'bi-person-fill',
      titulo: p.nome,
      sub: p.tipo === 'Aluno' ? `RM ${p.rm}${p.turma ? ' · ' + p.turma : ''}` : `${p.tipo} · registro ${p.rm}`,
      selo: p.status === 'Bloqueado' ? { texto: 'Bloqueado', badge: 'badge-bloqueado' } : null,
      destino: { path: '/pessoas', query: { q: p.nome } },
    })
  }
  for (const v of res.value.livros) {
    l.push({
      grupo: 'Livros',
      id: 'l' + v.id,
      icone: 'bi-book-fill',
      titulo: v.titulo,
      sub: `Tombo ${v.tombo}${v.autor ? ' · ' + v.autor : ''}`,
      selo: { texto: v.status, badge: v.status === 'Disponível' ? 'badge-disponivel' : v.status === 'Emprestado' ? 'badge-emprestado' : 'badge-bloqueado' },
      destino: { path: '/livros', query: { q: v.titulo } },
    })
  }
  for (const e of res.value.emprestimos) {
    const st = statusEmprestimo(e.status, { ativoComoEmprestado: true })
    l.push({
      grupo: 'Empréstimos em aberto',
      id: 'e' + e.id,
      icone: 'bi-box-arrow-in-down',
      titulo: e.livro,
      sub: `${e.pessoa} · devolve ${fmtData(e.previsao)}`,
      selo: { texto: st.texto, badge: st.badge },
      destino: { path: '/emprestimos', query: { q: e.pessoa } },
    })
  }
  return l
})

watch(q, () => {
  clearTimeout(timer)
  erro.value = ''
  ativo.value = -1
  if (termo.value.length < 2) {
    seq++
    carregando.value = false
    res.value = { pessoas: [], livros: [], emprestimos: [] }
    return
  }
  carregando.value = true
  timer = setTimeout(buscar, 250) // espera parar de digitar
})

async function buscar() {
  const minha = ++seq
  try {
    const r = await get('/busca?q=' + encodeURIComponent(termo.value))
    if (minha === seq) res.value = r // ignora resposta antiga
  } catch (e) {
    if (minha === seq) erro.value = e.message
  } finally {
    if (minha === seq) carregando.value = false
  }
}

function ir(item) {
  router.push(item.destino)
  fechar()
}

function fechar() {
  aberto.value = false
  expandida.value = false
  q.value = ''
}

async function abrirNoCelular() {
  expandida.value = true
  aberto.value = true
  await nextTick()
  entrada.value?.focus()
}

function aoTeclar(e) {
  if (e.key === 'Escape') return fechar()
  if (!mostrar.value || !itens.value.length) return
  if (e.key === 'ArrowDown') {
    e.preventDefault()
    ativo.value = (ativo.value + 1) % itens.value.length
  } else if (e.key === 'ArrowUp') {
    e.preventDefault()
    ativo.value = (ativo.value - 1 + itens.value.length) % itens.value.length
  } else if (e.key === 'Enter') {
    e.preventDefault()
    ir(itens.value[ativo.value >= 0 ? ativo.value : 0])
  }
}

// clicou fora: fecha o painel
const aoClicarFora = (e) => {
  if (raiz.value && !raiz.value.contains(e.target)) {
    aberto.value = false
    expandida.value = false
  }
}
onMounted(() => document.addEventListener('mousedown', aoClicarFora))
onBeforeUnmount(() => {
  document.removeEventListener('mousedown', aoClicarFora)
  clearTimeout(timer)
})
</script>

<template>
  <div ref="raiz" class="busca" :class="{ expandida }">
    <button type="button" class="icon-round-btn busca-toggle" aria-label="Buscar" @click="abrirNoCelular">
      <i class="bi bi-search"></i>
    </button>

    <input
      ref="entrada"
      v-model="q"
      class="busca-input"
      type="search"
      placeholder="Buscar pessoa, livro ou empréstimo..."
      autocomplete="off"
      aria-label="Buscar pessoa, livro ou empréstimo"
      @focus="aberto = true"
      @keydown="aoTeclar"
    />
    <button type="button" class="busca-fechar" aria-label="Fechar busca" @click="fechar">×</button>

    <div v-if="mostrar" class="busca-painel" role="listbox">
      <p v-if="carregando" class="busca-aviso">Buscando...</p>
      <p v-else-if="erro" class="busca-aviso erro">{{ erro }}</p>
      <p v-else-if="!itens.length" class="busca-aviso">Nada encontrado para "{{ termo }}".</p>
      <template v-else>
        <template v-for="(it, i) in itens" :key="it.id">
          <p v-if="i === 0 || itens[i - 1].grupo !== it.grupo" class="busca-grupo">{{ it.grupo }}</p>
          <button type="button" class="busca-item" :class="{ marcado: i === ativo }" role="option" @click="ir(it)" @mousemove="ativo = i">
            <i class="bi busca-icone" :class="it.icone"></i>
            <span class="busca-texto">
              <strong>{{ it.titulo }}</strong>
              <small>{{ it.sub }}</small>
            </span>
            <span v-if="it.selo" class="badge" :class="it.selo.badge">{{ it.selo.texto }}</span>
          </button>
        </template>
      </template>
    </div>
  </div>
</template>

<style scoped>
.busca { position: relative; }
.busca-toggle { display: none; align-items: center; justify-content: center; }
.busca-fechar { display: none; }
.busca-input {
  border: 1px solid #d0d5dd;
  border-radius: 6px;
  padding: 0.4rem 0.75rem;
  width: 280px;
  max-width: 100%;
  font-size: 0.85rem;
  background: #fff;
}
.busca-input:focus { outline: 2px solid #4c6ef5; outline-offset: -1px; border-color: transparent; }

.busca-painel {
  position: absolute;
  right: 0;
  top: calc(100% + 8px);
  width: 400px;
  max-width: 92vw;
  max-height: 70vh;
  overflow-y: auto;
  background: #fff;
  border: 1px solid #e5e7eb;
  border-radius: 10px;
  box-shadow: 0 8px 24px rgba(0, 0, 0, 0.12);
  z-index: 3000;
  padding: 0.25rem 0;
}
.busca-aviso { margin: 0; padding: 0.9rem 1rem; font-size: 0.85rem; color: #667085; }
.busca-aviso.erro { color: #c92a2a; }
.busca-grupo { margin: 0; padding: 0.55rem 1rem 0.25rem; font-size: 0.7rem; font-weight: 700; letter-spacing: 0.04em; text-transform: uppercase; color: #868e96; }
.busca-item {
  display: flex; align-items: center; gap: 0.7rem; width: 100%;
  padding: 0.55rem 1rem; border: none; background: none; text-align: left; cursor: pointer;
}
.busca-item.marcado, .busca-item:hover { background: #f1f3f9; }
.busca-icone { flex-shrink: 0; width: 30px; height: 30px; border-radius: 8px; background: #eef1ff; color: #4c6ef5; display: flex; align-items: center; justify-content: center; font-size: 0.85rem; }
.busca-texto { flex: 1; min-width: 0; display: flex; flex-direction: column; line-height: 1.25; }
.busca-texto strong { font-size: 0.85rem; color: #1f2430; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.busca-texto small { font-size: 0.75rem; color: #667085; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }

/* celular / tablet: só o ícone; ao tocar, o campo cobre a barra do topo */
@media (max-width: 900px) {
  .busca-toggle { display: inline-flex; }
  .busca-input { display: none; }
  .busca.expandida .busca-input {
    display: block; position: fixed; z-index: 3100;
    top: 12px; left: 12px; right: 60px; width: auto; height: 40px; font-size: 1rem;
  }
  .busca.expandida .busca-fechar {
    display: flex; align-items: center; justify-content: center;
    position: fixed; z-index: 3100; top: 12px; right: 12px; width: 40px; height: 40px;
    border: 1px solid #d0d5dd; border-radius: 8px; background: #fff; font-size: 1.4rem; line-height: 1; cursor: pointer;
  }
  .busca.expandida::before { content: ''; position: fixed; inset: 0 0 auto 0; height: 64px; background: #fff; z-index: 3050; border-bottom: 1px solid #e5e7eb; }
  .busca-painel { position: fixed; left: 12px; right: 12px; top: 70px; width: auto; max-width: none; max-height: calc(100vh - 86px); z-index: 3100; }
}
</style>
