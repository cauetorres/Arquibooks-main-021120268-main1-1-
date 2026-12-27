<script setup>
import { computed, onMounted, ref, watch } from 'vue'
import { useRoute } from 'vue-router'
import Sidebar from '../components/Sidebar.vue'
import Modal from '../components/Modal.vue'
import CampoRm from '../components/CampoRm.vue'
import { TIPOS_PESSOA, del, get, normalizar, post, put } from '../api'

const pessoas = ref([])
const msg = ref({ tipo: '', texto: '' })
const route = useRoute()
const busca = ref(route.query.q ? String(route.query.q) : '') // a barra de busca do topo abre esta tela já filtrada
watch(() => route.query.q, (q) => (busca.value = q ? String(q) : ''))
const filtroTipo = ref('')
const filtroStatus = ref('')
const filtroPeriodo = ref('')

const modal = ref(false)
const editandoId = ref(null)
const salvando = ref(false)
const erroModal = ref('')
const PERIODOS = ['Manhã', 'Tarde', 'Noite']
const vazio = () => ({ tipo: 'Aluno', nome: '', rm: '', email: '', turma: '', modulo: '', periodo: '' })
const form = ref(vazio())
const MODULOS = ['1º Módulo', '2º Módulo', '3º Módulo']
// se a pessoa já tinha um módulo digitado de outro jeito (cadastro antigo), ele continua aparecendo na lista
const opcoesModulo = computed(() => (form.value.modulo && !MODULOS.includes(form.value.modulo) ? [form.value.modulo, ...MODULOS] : MODULOS))
const ehAluno = computed(() => form.value.tipo === 'Aluno') // só aluno tem turma, módulo e período
// avisa na hora se o RM digitado já pertence a outra pessoa
const rmEmUso = computed(() => {
  const r = form.value.rm.trim()
  return r ? pessoas.value.find((p) => p.rm === r && p.id !== editandoId.value) : null
})
const classeTipo = (t) => 'tipo-' + normalizar(t)

async function carregar() {
  try {
    pessoas.value = await get('/pessoas')
  } catch (e) {
    msg.value = { tipo: 'erro', texto: e.message }
  }
}
onMounted(carregar)

const periodos = computed(() => [...new Set(pessoas.value.map((a) => a.periodo).filter(Boolean))].sort())

const lista = computed(() => {
  const b = normalizar(busca.value)
  return pessoas.value.filter(
    (a) =>
      (!b || normalizar(`${a.nome} ${a.rm} ${a.turma} ${a.email} ${a.tipo}`).includes(b)) &&
      (!filtroTipo.value || a.tipo === filtroTipo.value) &&
      (!filtroStatus.value || a.status === filtroStatus.value) &&
      (!filtroPeriodo.value || a.periodo === filtroPeriodo.value),
  )
})

function novo() {
  editandoId.value = null
  form.value = vazio()
  erroModal.value = ''
  modal.value = true
}

function editar(a) {
  editandoId.value = a.id
  form.value = { tipo: a.tipo, nome: a.nome, rm: a.rm, email: a.email, turma: a.turma, modulo: a.modulo, periodo: a.periodo }
  erroModal.value = ''
  modal.value = true
}

async function salvar() {
  salvando.value = true
  erroModal.value = ''
  try {
    if (editandoId.value) await put('/pessoas/' + editandoId.value, form.value)
    else await post('/pessoas', form.value)
    modal.value = false
    msg.value = { tipo: 'ok', texto: editandoId.value ? 'Pessoa atualizada.' : 'Pessoa cadastrada.' }
    await carregar()
  } catch (e) {
    erroModal.value = e.message
  } finally {
    salvando.value = false
  }
}

async function excluir(a) {
  if (!confirm(`Excluir a pessoa ${a.nome}?`)) return
  try {
    await del('/pessoas/' + a.id)
    msg.value = { tipo: 'ok', texto: 'Pessoa excluída.' }
    await carregar()
  } catch (e) {
    msg.value = { tipo: 'erro', texto: e.message }
  }
}
</script>

<template>
  <Sidebar page-title="Pessoas" active="pessoas">
    <div class="page-header">
      <h1></h1>
      <button class="btn-primary-action" @click="novo">Cadastrar Pessoa</button>
    </div>

    <div v-if="msg.texto" class="alert-msg" :class="msg.tipo">{{ msg.texto }}</div>

    <div class="filter-bar">
      <input v-model="busca" type="text" placeholder="Pesquisar por nome, RM/registro, tipo ou turma..." />
      <select v-model="filtroTipo">
        <option value="">Todos os tipos</option>
        <option v-for="t in TIPOS_PESSOA" :key="t">{{ t }}</option>
      </select>
      <select v-model="filtroStatus">
        <option value="">Todos os status</option>
        <option>Ativo</option>
        <option>Bloqueado</option>
      </select>
      <select v-model="filtroPeriodo">
        <option value="">Todos os períodos</option>
        <option v-for="p in periodos" :key="p">{{ p }}</option>
      </select>
    </div>

    <div class="table-card">
      <table class="data-table">
        <thead>
          <tr>
            <th>RM / Registro</th>
            <th>Nome</th>
            <th>Tipo</th>
            <th>Curso</th>
            <th>Período</th>
            <th>E-mail</th>
            <th>Empréstimos</th>
            <th>Status</th>
            <th>Ação</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="a in lista" :key="a.id">
            <td>{{ a.rm }}</td>
            <td>{{ a.nome }}</td>
            <td><span class="badge tipo-badge" :class="classeTipo(a.tipo)">{{ a.tipo }}</span></td>
            <td>{{ a.turma || '—' }}</td>
            <td>{{ a.periodo || '—' }}</td>
            <td>{{ a.email }}</td>
            <td><span class="badge badge-ativos">{{ a.emprestimos }} {{ a.emprestimos === 1 ? 'ativo' : 'ativos' }}</span></td>
            <td><span class="badge" :class="a.status === 'Ativo' ? 'badge-ativo' : 'badge-bloqueado'">{{ a.status }}</span></td>
            <td>
              <button class="action-btn edit" title="Editar" @click="editar(a)"><i class="bi bi-pencil-fill"></i></button>
              <button class="action-btn delete" title="Excluir" @click="excluir(a)"><i class="bi bi-trash-fill"></i></button>
            </td>
          </tr>
          <tr v-if="!lista.length"><td colspan="9" class="empty-row">Nenhuma pessoa encontrada.</td></tr>
        </tbody>
      </table>
    </div>

    <Modal v-if="modal" :titulo="editandoId ? 'Editar Pessoa' : 'Cadastrar Pessoa'" @fechar="modal = false">
      <form @submit.prevent="salvar">
        <div v-if="erroModal" class="alert-msg erro">{{ erroModal }}</div>
        <div class="form-grid">
          <div class="field full">
            <label>Tipo de pessoa</label>
            <select v-model="form.tipo" required>
              <option v-for="t in TIPOS_PESSOA" :key="t" :value="t">{{ t }}</option>
            </select>
            <p class="form-hint" v-if="ehAluno">Aluno é identificado pelo RM e pela turma.</p>
            <p class="form-hint" v-else>{{ form.tipo }} é identificado por um registro (não tem turma). Se não souber, deixe o registro em branco.</p>
          </div>
          <div class="field full">
            <label>Nome</label>
            <input v-model="form.nome" type="text" maxlength="150" required />
          </div>
          <div class="field full">
            <label>{{ ehAluno ? 'RM' : 'Registro (opcional)' }}</label>
            <CampoRm
              v-model="form.rm"
              :pessoas="pessoas"
              :selecionavel="false"
              :obrigatorio="ehAluno"
              :placeholder="ehAluno ? '' : 'Gerado automaticamente'"
            />
            <p class="form-hint rm-em-uso" v-if="rmEmUso">RM já cadastrado para {{ rmEmUso.nome }}. Use outro.</p>
          </div>
          <div class="field full">
            <label>E-mail</label>
            <input v-model="form.email" type="email" maxlength="150" required />
          </div>
          <div class="field" v-if="ehAluno">
            <label>Turma</label>
            <input v-model="form.turma" type="text" maxlength="30" placeholder="Digite a turma (ex.: 1MI1)" required />
          </div>
          <div class="field" v-if="ehAluno">
            <label>Período</label>
            <select v-model="form.periodo" required>
              <option value="" disabled>Selecione</option>
              <option v-for="p in PERIODOS" :key="p" :value="p">{{ p }}</option>
              <!-- mantém um período antigo (fora da lista) ao editar, para não perder o dado -->
              <option v-if="form.periodo && !PERIODOS.includes(form.periodo)" :value="form.periodo">{{ form.periodo }}</option>
            </select>
          </div>
          <div class="field" v-if="ehAluno">
            <label>Módulo</label>
            <select v-model="form.modulo">
              <option value="">Selecione (opcional)</option>
              <option v-for="m in opcoesModulo" :key="m" :value="m">{{ m }}</option>
            </select>
          </div>
        </div>
        <div class="modal-actions">
          <button type="button" class="btn-cancel" @click="modal = false">Cancelar</button>
          <button type="submit" class="btn-primary-action" :disabled="salvando">Salvar</button>
        </div>
      </form>
    </Modal>
  </Sidebar>
</template>

<style scoped>
.rm-em-uso { color: #c92a2a; font-weight: 600; }
.tipo-badge { color: #fff; }
.tipo-aluno { background: #4c6ef5; }
.tipo-professor { background: #7048e8; }
.tipo-funcionario { background: #0c8599; }
.tipo-visitante { background: #868e96; }
</style>
