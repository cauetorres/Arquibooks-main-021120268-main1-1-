<script setup>
import { computed, onMounted, ref, watch } from 'vue'
import { useRoute } from 'vue-router'
import Sidebar from '../components/Sidebar.vue'
import Modal from '../components/Modal.vue'
import CampoRm from '../components/CampoRm.vue'
import { del, fmtData, get, normalizar, post, put, statusEmprestimo } from '../api'

const emprestimos = ref([])
const pessoas = ref([])
const livros = ref([])
const msg = ref({ tipo: '', texto: '' })
const route = useRoute()
const busca = ref(route.query.q ? String(route.query.q) : '') // a busca/sino do topo abrem esta tela já filtrada
watch(() => route.query.q, (q) => (busca.value = q ? String(q) : ''))
const filtroStatus = ref('')

const modal = ref(false)
const editando = ref(null) // empréstimo em edição (null = novo)
const salvando = ref(false)
const erroModal = ref('')
const regras = ref({ prazoDias: 7, maxRenovacoes: 3, esperaDias: 7, maxEmprestimosAtivos: 3 }) // vêm do servidor (/regras)
const dataEm = (dias) => {
  const d = new Date()
  d.setDate(d.getDate() + dias)
  return d.toLocaleDateString('sv-SE') // AAAA-MM-DD no fuso local
}
const form = ref({ rm: '', pessoaId: null, tombo: '', previsao: dataEm(7) }) // pessoaId: pessoa escolhida na lista (o RM é opcional)

async function carregar() {
  try {
    emprestimos.value = await get('/emprestimos')
  } catch (e) {
    msg.value = { tipo: 'erro', texto: e.message }
  }
}
onMounted(async () => {
  try {
    regras.value = await get('/regras')
  } catch {
    /* usa os valores padrão */
  }
  await carregar()
})

const lista = computed(() => {
  const b = normalizar(busca.value)
  return emprestimos.value
    .map((e) => ({ ...e, st: statusEmprestimo(e.status, { ativoComoEmprestado: true }) }))
    .filter(
      (e) =>
        (!b || normalizar(`${e.pessoa} ${e.livro} ${e.rm} ${e.tombo}`).includes(b)) &&
        (!filtroStatus.value || e.st.texto === filtroStatus.value),
    )
})

// confere o RM digitado e o livro escolhido antes de salvar
const pessoaDigitada = computed(() =>
  form.value.pessoaId ? pessoas.value.find((a) => a.id === form.value.pessoaId) : pessoas.value.find((a) => a.rm === form.value.rm.trim()),
)
// só entram na lista os livros que podem ser emprestados agora
// (ao editar, o livro do próprio empréstimo também aparece)
const livrosDisponiveis = computed(() =>
  livros.value
    .filter((l) => l.status === 'Disponível' || (editando.value && String(l.tombo) === String(editando.value.tombo)))
    .sort((x, y) => Number(x.tombo) - Number(y.tombo)),
)
const livroSelecionado = computed(() => livros.value.find((l) => String(l.tombo) === String(form.value.tombo)))

async function carregarOpcoes() {
  try {
    ;[pessoas.value, livros.value] = await Promise.all([get('/pessoas'), get('/livros')])
  } catch (e) {
    erroModal.value = e.message
  }
}

async function novo() {
  editando.value = null
  form.value = { rm: '', pessoaId: null, tombo: '', previsao: dataEm(regras.value.prazoDias) }
  erroModal.value = ''
  modal.value = true
  await carregarOpcoes()
}

async function editar(e) {
  editando.value = e
  form.value = { rm: e.rm, pessoaId: null, tombo: String(e.tombo), previsao: e.previsao }
  erroModal.value = ''
  modal.value = true
  await carregarOpcoes()
}

async function excluir(e) {
  if (!confirm(`Excluir o empréstimo de "${e.livro}" para ${e.pessoa}?\nO livro voltará a ficar disponível.`)) return
  try {
    await del('/emprestimos/' + e.id)
    msg.value = { tipo: 'ok', texto: 'Empréstimo excluído.' }
    await carregar()
  } catch (err) {
    msg.value = { tipo: 'erro', texto: err.message }
  }
}

async function salvar() {
  erroModal.value = ''
  if (!form.value.rm.trim() && !form.value.pessoaId) {
    erroModal.value = 'Informe o RM ou clique na lupa e escolha a pessoa pelo nome.'
    return
  }
  salvando.value = true
  try {
    if (editando.value) {
      const r = await put('/emprestimos/' + editando.value.id, form.value)
      msg.value = { tipo: 'ok', texto: `Empréstimo atualizado. Devolução prevista: ${fmtData(r.previsao)}.` }
    } else {
      const r = await post('/emprestimos', { rm: form.value.rm, pessoaId: form.value.pessoaId, tombo: form.value.tombo, previsao: form.value.previsao })
      msg.value = { tipo: 'ok', texto: `Empréstimo registrado. Devolução prevista: ${fmtData(r.previsao)}.` }
    }
    modal.value = false
    await carregar()
  } catch (e) {
    erroModal.value = e.message
  } finally {
    salvando.value = false
  }
}
</script>

<template>
  <Sidebar page-title="Empréstimos" active="emprestimos">
    <div class="page-header">
      <h1></h1>
      <button class="btn-primary-action" @click="novo">Novo Empréstimo</button>
    </div>

    <div v-if="msg.texto" class="alert-msg" :class="msg.tipo">{{ msg.texto }}</div>

    <div class="filter-bar">
      <input v-model="busca" type="text" placeholder="Pesquisar por pessoa, livro ou RM/registro..." />
      <select v-model="filtroStatus">
        <option value="">Todos os status</option>
        <option>Emprestado</option>
        <option>Vencendo</option>
        <option>Atrasado</option>
      </select>
    </div>

    <div class="table-card">
      <table class="data-table">
        <thead>
          <tr>
            <th>RM / Registro</th>
            <th>Pessoa</th>
            <th>Livro</th>
            <th>Empréstimo</th>
            <th>Previsão de Devolução</th>
            <th>Status</th>
            <th>Ação</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="e in lista" :key="e.id">
            <td>{{ e.rm }}</td>
            <td>{{ e.pessoa }}<small v-if="e.tipo !== 'Aluno'" class="text-muted"> · {{ e.tipo }}</small></td>
            <td>{{ e.livro }}</td>
            <td>{{ fmtData(e.emprestimo) }}</td>
            <td>{{ fmtData(e.previsao) }}</td>
            <td><span class="badge" :class="e.st.badge">{{ e.st.texto }}</span></td>
            <td class="col-acao">
              <button class="action-btn edit" title="Editar" @click="editar(e)"><i class="bi bi-pencil-fill"></i></button>
              <button class="action-btn delete" title="Excluir" @click="excluir(e)"><i class="bi bi-trash-fill"></i></button>
            </td>
          </tr>
          <tr v-if="!lista.length"><td colspan="7" class="empty-row">Nenhum empréstimo em aberto.</td></tr>
        </tbody>
      </table>
    </div>

    <Modal v-if="modal" :titulo="editando ? 'Editar Empréstimo' : 'Novo Empréstimo'" @fechar="modal = false">
      <form @submit.prevent="salvar">
        <div v-if="erroModal" class="alert-msg erro">{{ erroModal }}</div>
        <div class="form-grid">
          <div class="field full">
            <label>RM / Registro da pessoa (opcional)</label>
            <CampoRm v-model="form.rm" :pessoas="pessoas" placeholder="Deixe em branco se não souber" @escolher="(p) => (form.pessoaId = p.id)" @digitou="form.pessoaId = null" />
            <p class="form-hint" v-if="!pessoaDigitada">Não sabe o RM? Clique na lupa e busque a pessoa pelo nome ou turma.</p>
            <p class="form-hint" v-if="pessoaDigitada">{{ pessoaDigitada.nome }} — {{ pessoaDigitada.tipo === 'Aluno' ? pessoaDigitada.turma : pessoaDigitada.tipo }} ({{ pessoaDigitada.status }})</p>
          </div>
          <div class="field full">
            <label>Tombo do livro</label>
            <select v-model="form.tombo" required>
              <option value="" disabled>
                {{ livrosDisponiveis.length ? 'Selecione o livro' : 'Nenhum livro disponível' }}
              </option>
              <option v-for="l in livrosDisponiveis" :key="l.id" :value="String(l.tombo)">
                {{ l.tombo }} — {{ l.titulo }}
              </option>
            </select>
            <p class="form-hint" v-if="livroSelecionado">{{ livroSelecionado.autor }}</p>
          </div>
          <div class="field full">
            <label>Previsão de devolução</label>
            <input v-model="form.previsao" type="date" :min="editando ? editando.emprestimo : dataEm(0)" required />
            <p class="form-hint" v-if="!editando">
              Sugerida: {{ regras.prazoDias }} dias a partir de hoje, renovável até {{ regras.maxRenovacoes }} vezes de {{ regras.prazoDias }} dias.
            </p>
          </div>
        </div>
        <div class="modal-actions">
          <button type="button" class="btn-cancel" @click="modal = false">Cancelar</button>
          <button type="submit" class="btn-primary-action" :disabled="salvando">{{ editando ? 'Salvar' : 'Registrar' }}</button>
        </div>
      </form>
    </Modal>
  </Sidebar>
</template>
