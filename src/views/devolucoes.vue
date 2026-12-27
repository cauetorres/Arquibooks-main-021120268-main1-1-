<script setup>
import { computed, onMounted, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import Sidebar from '../components/Sidebar.vue'
import Modal from '../components/Modal.vue'
import OcorrenciasPainel from '../components/OcorrenciasPainel.vue'
import { del, fmtData, get, moeda, normalizar, post, statusEmprestimo } from '../api'

// abas: Devoluções | Ocorrências (livros avariados/extraviados). Link direto: /devolucoes?aba=ocorrencias
const route = useRoute()
const router = useRouter()
const abaDaUrl = () => (route.query.aba === 'ocorrencias' ? 'ocorrencias' : 'devolucoes')
const aba = ref(abaDaUrl())
watch(() => route.query.aba, () => (aba.value = abaDaUrl()))
watch(aba, (a) => a === 'devolucoes' && carregar()) // ocorrências podem ter encerrado empréstimos
function irPara(a) {
  aba.value = a
  router.replace({ path: '/devolucoes', query: a === 'ocorrencias' ? { aba: 'ocorrencias' } : {} })
}

const ativos = ref([])
const historico = ref([])
const maxRenovacoes = ref(3)
const prazoDias = ref(7)
const msg = ref({ tipo: '', texto: '' })
const filtroAtivos = ref(route.query.q ? String(route.query.q) : '') // a busca/sino do topo abrem esta tela já filtrada
const filtroHistorico = ref(route.query.q ? String(route.query.q) : '')
watch(
  () => route.query.q,
  (q) => (filtroAtivos.value = filtroHistorico.value = q ? String(q) : ''),
)

const devolvendo = ref(null)
const devForm = ref({ estado: '', ocorrencia: '' })
const erroDev = ref('')
const salvando = ref(false)

async function carregar() {
  try {
    const r = await get('/devolucoes')
    ativos.value = r.ativos
    historico.value = r.historico
    maxRenovacoes.value = r.maxRenovacoes
    prazoDias.value = r.prazoDias
  } catch (e) {
    msg.value = { tipo: 'erro', texto: e.message }
  }
}
onMounted(carregar)

// ----- apagar histórico geral (só empréstimos já devolvidos) -----
const devolvidos = computed(() => historico.value.filter((h) => h.devolucao))

async function apagarHistorico(h) {
  if (!confirm(`Apagar do histórico o empréstimo de "${h.livro}" (${h.pessoa})?\nEsta ação não pode ser desfeita.`)) return
  try {
    await del('/emprestimos/' + h.id)
    msg.value = { tipo: 'ok', texto: 'Registro apagado do histórico.' }
    await carregar()
  } catch (e) {
    msg.value = { tipo: 'erro', texto: e.message }
  }
}

async function limparHistorico() {
  if (!devolvidos.value.length) return
  if (!confirm(`Apagar TODO o histórico de empréstimos já devolvidos (${devolvidos.value.length} registro(s))?\nOs empréstimos em aberto não são afetados. Esta ação não pode ser desfeita.`)) return
  try {
    const r = await post('/emprestimos/limpar-historico', {})
    msg.value = { tipo: 'ok', texto: `Histórico apagado (${r.removidos} registro(s)).` }
    await carregar()
  } catch (e) {
    msg.value = { tipo: 'erro', texto: e.message }
  }
}

const listaAtivos = computed(() => {
  const f = normalizar(filtroAtivos.value)
  return ativos.value.filter((a) => !f || normalizar(`${a.rm} ${a.pessoa} ${a.livro}`).includes(f))
})

const listaHistorico = computed(() => {
  const f = normalizar(filtroHistorico.value)
  return historico.value
    .filter((h) => !f || normalizar(`${h.pessoa} ${h.livro} ${h.autor}`).includes(f))
    .map((h) => ({ ...h, st: statusEmprestimo(h.status, { ativoComoEmprestado: true }) }))
})

function abrirDevolucao(a) {
  devolvendo.value = a
  devForm.value = { estado: '', ocorrencia: '' }
  erroDev.value = ''
}

async function confirmarDevolucao() {
  salvando.value = true
  erroDev.value = ''
  try {
    const r = await post(`/emprestimos/${devolvendo.value.id}/devolver`, devForm.value)
    devolvendo.value = null
    msg.value = {
      tipo: 'ok',
      texto: `${r.extravio ? 'Extravio registrado: o livro foi marcado como Extraviado e o empréstimo encerrado.' : 'Devolução registrada.'}${
        r.multa > 0 ? ` Multa por atraso: R$ ${r.multa.toFixed(2).replace('.', ',')}.` : ''
      }`,
    }
    await carregar()
  } catch (e) {
    erroDev.value = e.message
  } finally {
    salvando.value = false
  }
}

// Renovação: disponível somente aqui, na tela de Devoluções
async function renovar(a) {
  try {
    const r = await post(`/emprestimos/${a.id}/renovar`)
    msg.value = { tipo: 'ok', texto: `Empréstimo renovado. Nova devolução prevista: ${fmtData(r.previsao)}.` }
    await carregar()
  } catch (e) {
    msg.value = { tipo: 'erro', texto: e.message }
  }
}
</script>

<template>
  <Sidebar page-title="Devoluções" active="devolucoes">
    <div class="page-header">
      <div class="tabs" role="tablist">
        <button type="button" role="tab" class="tab-btn" :class="{ active: aba === 'devolucoes' }" @click="irPara('devolucoes')">
          <i class="bi bi-box-arrow-up"></i> Devoluções
        </button>
        <button type="button" role="tab" class="tab-btn" :class="{ active: aba === 'ocorrencias' }" @click="irPara('ocorrencias')">
          <i class="bi bi-exclamation-triangle-fill"></i> Ocorrências (avariados / extraviados)
        </button>
      </div>
    </div>

    <template v-if="aba === 'devolucoes'">
    <div v-if="msg.texto" class="alert-msg" :class="msg.tipo">{{ msg.texto }}</div>

    <div class="table-card">
      <div class="table-card-header">
        <h3>Empréstimos Ativos</h3>
        <div class="table-tools">
          <input v-model="filtroAtivos" type="text" placeholder="Filtrar..." />
        </div>
      </div>
      <table class="data-table">
        <thead>
          <tr>
            <th>RM / Registro</th>
            <th>Nome</th>
            <th>Livro</th>
            <th>Empréstimo</th>
            <th>Devolução Prevista</th>
            <th>Status</th>
            <th>Ação</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="a in listaAtivos" :key="a.id">
            <td>{{ a.rm }}</td>
            <td>{{ a.pessoa }}<small v-if="a.tipo !== 'Aluno'" class="text-muted"> · {{ a.tipo }}</small></td>
            <td>{{ a.livro }}</td>
            <td>{{ fmtData(a.emprestimo) }}</td>
            <td>{{ fmtData(a.previsao) }}</td>
            <td><span class="badge badge-ativos">{{ a.ativosDaPessoa }} {{ a.ativosDaPessoa === 1 ? 'ativo' : 'ativos' }}</span></td>
            <td>
              <button class="action-btn check" title="Registrar devolução" @click="abrirDevolucao(a)">✓</button>
              <button
                class="action-btn renew"
                :title="a.renovacoes >= maxRenovacoes ? `Limite de ${maxRenovacoes} renovações atingido` : `Renovar por mais ${prazoDias} dias (${a.renovacoes} de ${maxRenovacoes} usadas)`"
                :disabled="a.renovacoes >= maxRenovacoes || a.status === 'atrasado'"
                @click="renovar(a)"
              >⟳</button>
            </td>
          </tr>
          <tr v-if="!listaAtivos.length"><td colspan="7" class="empty-row">Nenhum empréstimo ativo.</td></tr>
        </tbody>
      </table>
    </div>

    <div class="table-card">
      <div class="table-card-header">
        <h3>Histórico Geral de Empréstimos</h3>
        <div class="table-tools">
          <input v-model="filtroHistorico" type="text" placeholder="Filtrar..." />
          <button class="btn-outline btn-sm btn-perigo" :disabled="!devolvidos.length" @click="limparHistorico">Apagar histórico</button>
        </div>
      </div>
      <table class="data-table">
        <thead>
          <tr>
            <th>Pessoa</th>
            <th>Livro</th>
            <th>Autor</th>
            <th>Empréstimo</th>
            <th>Devolução</th>
            <th>Renovações</th>
            <th>Valor devido</th>
            <th>Status</th>
            <th>Ação</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="h in listaHistorico" :key="h.id">
            <td>{{ h.pessoa }}</td>
            <td>{{ h.livro }}</td>
            <td>{{ h.autor }}</td>
            <td>{{ fmtData(h.emprestimo) }}</td>
            <td>{{ fmtData(h.devolucao) }}</td>
            <td>{{ h.renovacoes }}</td>
            <td>{{ h.multa > 0 ? moeda(h.multa) : '—' }}</td>
            <td><span class="badge" :class="h.st.badge">{{ h.st.texto }}</span></td>
            <td>
              <button v-if="h.devolucao" class="action-btn delete" title="Apagar do histórico" @click="apagarHistorico(h)">
                <i class="bi bi-trash-fill"></i>
              </button>
            </td>
          </tr>
          <tr v-if="!listaHistorico.length"><td colspan="9" class="empty-row">Nenhum empréstimo registrado.</td></tr>
        </tbody>
      </table>
    </div>

    <Modal v-if="devolvendo" titulo="Registrar Devolução" @fechar="devolvendo = null">
      <form @submit.prevent="confirmarDevolucao">
        <div v-if="erroDev" class="alert-msg erro">{{ erroDev }}</div>
        <p><strong>{{ devolvendo.livro }}</strong> — {{ devolvendo.pessoa }}</p>
        <div class="form-grid">
          <div class="field full">
            <label>Ocorrência</label>
            <select v-model="devForm.ocorrencia">
              <option value="">Devolvido normalmente</option>
              <option value="Dano">Livro avariado</option>
              <option value="Perda">Livro extraviado — perda</option>
              <option value="Roubo">Livro extraviado — roubo</option>
            </select>
            <p class="form-hint" v-if="devForm.ocorrencia === 'Dano'">O livro fica como Avariado e não pode ser emprestado até ser disponibilizado novamente.</p>
            <p class="form-hint" v-else-if="devForm.ocorrencia">
              O empréstimo é encerrado e o livro fica como Extraviado.
            </p>
          </div>
          <div class="field full">
            <label>{{ devForm.ocorrencia === 'Roubo' ? 'Detalhes (ex.: nº do B.O.)' : 'Estado do livro / detalhes' }}</label>
            <input v-model="devForm.estado" type="text" maxlength="255" placeholder="Opcional (ex.: em bom estado)" />
          </div>
        </div>
        <div class="modal-actions">
          <button type="button" class="btn-cancel" @click="devolvendo = null">Cancelar</button>
          <button type="submit" class="btn-primary-action" :disabled="salvando">Confirmar devolução</button>
        </div>
      </form>
    </Modal>
    </template>

    <OcorrenciasPainel v-else />
  </Sidebar>
</template>
