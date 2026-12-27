<script setup>
import { computed, onMounted, ref } from 'vue'
import Modal from './Modal.vue'
import { del, fmtData, get, moeda, post, put, statusLivro } from '../api'

const d = ref({ valores: { atraso: 0 }, avariados: 0, extraviados: 0, livros: [], historico: [] })
const emprestimosAbertos = ref([])
const livrosAcervo = ref([])
const msg = ref({ tipo: '', texto: '' })

async function carregar() {
  try {
    const [oc, emp, liv] = await Promise.all([get('/ocorrencias'), get('/emprestimos'), get('/livros')])
    d.value = oc
    emprestimosAbertos.value = emp
    livrosAcervo.value = liv.filter((l) => l.status === 'Disponível').sort((a, b) => Number(a.tombo) - Number(b.tombo))
  } catch (e) {
    msg.value = { tipo: 'erro', texto: e.message }
  }
}
onMounted(carregar)

// ----- registrar ocorrência -----
const TIPOS = [
  { v: 'perda', rotulo: 'Pessoa perdeu o livro (extravio)', origem: 'emprestimo', ocorrencia: 'Perda' },
  { v: 'roubo', rotulo: 'Livro roubado (extravio)', origem: 'emprestimo', ocorrencia: 'Roubo' },
  { v: 'avaria', rotulo: 'Livro devolvido avariado', origem: 'emprestimo', ocorrencia: 'Dano' },
  { v: 'acervo-avariado', rotulo: 'Livro do acervo avariado (sem empréstimo)', origem: 'livro', status: 'Avariado' },
  { v: 'acervo-extraviado', rotulo: 'Livro do acervo não encontrado (extraviado)', origem: 'livro', status: 'Extraviado' },
]
const modal = ref(false)
const salvando = ref(false)
const erroModal = ref('')
const form = ref({ tipo: 'perda', emprestimo: '', livro: '', detalhes: '' })
const tipoAtual = computed(() => TIPOS.find((t) => t.v === form.value.tipo))

function abrir(tipo = 'perda') {
  form.value = { tipo, emprestimo: '', livro: '', detalhes: '' }
  erroModal.value = ''
  modal.value = true
}

function mudouTipo() {
  form.value.emprestimo = ''
  form.value.livro = ''
}

async function registrar() {
  salvando.value = true
  erroModal.value = ''
  try {
    const t = tipoAtual.value
    if (t.origem === 'emprestimo') {
      await post(`/emprestimos/${form.value.emprestimo}/devolver`, { ocorrencia: t.ocorrencia, estado: form.value.detalhes })
      msg.value = { tipo: 'ok', texto: `Ocorrência registrada: o livro ficou ${t.ocorrencia === 'Dano' ? 'Avariado' : 'Extraviado'}.` }
    } else {
      await post(`/livros/${form.value.livro}/ocorrencia`, { status: t.status, motivo: form.value.detalhes })
      msg.value = { tipo: 'ok', texto: `Livro marcado como ${t.status}.` }
    }
    modal.value = false
    await carregar()
  } catch (e) {
    erroModal.value = e.message
  } finally {
    salvando.value = false
  }
}

async function restaurar(l) {
  const nota = prompt(`"${l.titulo}" (tombo ${l.tombo}) voltará ao acervo como Disponível.\nObservação (opcional, ex.: consertado / pessoa repôs o livro):`, '')
  if (nota === null) return
  try {
    await post(`/livros/${l.id}/restaurar`, { observacao: nota })
    msg.value = { tipo: 'ok', texto: 'Livro disponível novamente.' }
    await carregar()
  } catch (e) {
    msg.value = { tipo: 'erro', texto: e.message }
  }
}

// ----- multa por dia de atraso (definida pela pessoa responsável pela biblioteca) -----
const modalValores = ref(false)
const salvandoValores = ref(false)
const erroValores = ref('')
const formValores = ref({ atraso: '', dano: '', perda: '' })
const paraCampo = (n) => (Number(n) > 0 ? Number(n).toFixed(2).replace('.', ',') : '')
const exibe = (n) => (Number(n) > 0 ? moeda(n) : 'Não definido')

function abrirValores() {
  formValores.value = { atraso: paraCampo(d.value.valores.atraso), dano: paraCampo(d.value.valores.dano), perda: paraCampo(d.value.valores.perda) }
  erroValores.value = ''
  modalValores.value = true
}

async function salvarValores() {
  salvandoValores.value = true
  erroValores.value = ''
  try {
    await put('/ocorrencias/valores', formValores.value)
    modalValores.value = false
    msg.value = { tipo: 'ok', texto: 'Multas atualizadas. Valem para as próximas devoluções.' }
    await carregar()
  } catch (e) {
    erroValores.value = e.message
  } finally {
    salvandoValores.value = false
  }
}

// ----- apagar histórico de ocorrências -----
async function apagarOcorrencia(h) {
  if (!confirm(`Apagar do histórico a ocorrência de "${h.livro}" (${h.pessoa})?\nO empréstimo continua no Histórico Geral de Devoluções.`)) return
  try {
    await del('/ocorrencias/historico/' + h.id)
    msg.value = { tipo: 'ok', texto: 'Ocorrência apagada do histórico.' }
    await carregar()
  } catch (e) {
    msg.value = { tipo: 'erro', texto: e.message }
  }
}

async function limparOcorrencias() {
  if (!d.value.historico.length) return
  if (!confirm(`Apagar TODO o histórico de ocorrências (${d.value.historico.length} registro(s))?\nOs empréstimos continuam no Histórico Geral de Devoluções.`)) return
  try {
    const r = await post('/ocorrencias/historico/limpar', {})
    msg.value = { tipo: 'ok', texto: `Histórico de ocorrências apagado (${r.removidos} registro(s)).` }
    await carregar()
  } catch (e) {
    msg.value = { tipo: 'erro', texto: e.message }
  }
}

const badgeTipo = (t) => (t === 'Avariado' ? 'badge-vencendo' : 'badge-bloqueado')
</script>

<template>
  <div class="ocorrencias-painel">
    <div class="page-header">
      <h1></h1>
      <div style="display: flex; gap: 0.6rem; flex-wrap: wrap">
        <button class="btn-primary-action" @click="abrir('perda')">+ Registrar ocorrência</button>
      </div>
    </div>

    <div v-if="msg.texto" class="alert-msg" :class="msg.tipo">{{ msg.texto }}</div>

    <div class="valores-card">
      <div>
        <h3><i class="bi bi-cash-coin"></i> Multas</h3>
        <p class="form-hint">Definidas pela pessoa responsável pela biblioteca. A multa de atraso vale também para livro avariado ou extraviado; R$ 0,00 em avaria/extravio = sem cobrança.</p>
      </div>
      <div class="valores-itens">
        <span>Atraso (por dia)<strong>{{ exibe(d.valores.atraso) }}</strong></span>
        <span>Livro avariado<strong>{{ exibe(d.valores.dano) }}</strong></span>
        <span>Livro extraviado<strong>{{ exibe(d.valores.perda) }}</strong></span>
      </div>
      <button class="btn-primary-action" @click="abrirValores">Definir valor</button>
    </div>

    <div class="proc-grid">
      <div class="proc-card amber">
        <h3><i class="bi bi-exclamation-triangle-fill"></i> Livro avariado</h3>
        <ol>
          <li>Registre em <strong>Registrar ocorrência</strong> (devolvido avariado, ou achado danificado no acervo).</li>
          <li>O livro passa a <span class="badge badge-vencendo">Avariado</span> e <strong>não pode ser emprestado</strong>.</li>
          <li>Depois do conserto, use <strong>Disponibilizar novamente</strong>.</li>
        </ol>
      </div>

      <div class="proc-card red">
        <h3><i class="bi bi-x-octagon-fill"></i> Livro extraviado (perda ou roubo)</h3>
        <ol>
          <li>Pessoa perdeu ou teve o livro roubado? Registre aqui. No roubo, anote o <strong>nº do B.O.</strong> nos detalhes.</li>
          <li>O empréstimo é <strong>encerrado</strong> e a pessoa deixa de ficar bloqueada por atraso desse livro.</li>
          <li>O livro passa a <span class="badge badge-bloqueado">Extraviado</span>, com pessoa, data e motivo registrados.</li>
          <li>Se o livro for encontrado ou a pessoa repuser, use <strong>Disponibilizar novamente</strong>.</li>
        </ol>
      </div>
    </div>

    <div class="table-card">
      <div class="table-card-header">
        <h3><i class="bi bi-journal-x"></i> Livros fora de circulação</h3>
      </div>
      <table class="data-table">
        <thead>
          <tr>
            <th>Tombo</th>
            <th>Título</th>
            <th>Autor</th>
            <th>Status</th>
            <th>Registro</th>
            <th>Ação</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="l in d.livros" :key="l.id">
            <td>{{ l.tombo }}</td>
            <td>{{ l.titulo }}</td>
            <td>{{ l.autor }}</td>
            <td><span class="badge" :class="statusLivro(l.status)">{{ l.status }}</span></td>
            <td class="col-registro">{{ l.observacao || '—' }}</td>
            <td><button class="btn-outline btn-sm" @click="restaurar(l)">Disponibilizar novamente</button></td>
          </tr>
          <tr v-if="!d.livros.length"><td colspan="6" class="empty-row">Nenhum livro avariado ou extraviado.</td></tr>
        </tbody>
      </table>
    </div>

    <div class="table-card">
      <div class="table-card-header">
        <h3><i class="bi bi-clock-history"></i> Histórico de ocorrências</h3>
        <button class="btn-outline btn-sm btn-perigo" :disabled="!d.historico.length" @click="limparOcorrencias">Apagar histórico</button>
      </div>
      <table class="data-table">
        <thead>
          <tr>
            <th>Data</th>
            <th>Pessoa</th>
            <th>RM</th>
            <th>Livro</th>
            <th>Ocorrência</th>
            <th>Detalhes</th>
            <th>Ação</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="h in d.historico" :key="h.id">
            <td>{{ fmtData(h.data) }}</td>
            <td>{{ h.pessoa }}</td>
            <td>{{ h.rm }}</td>
            <td>{{ h.tombo }} — {{ h.livro }}</td>
            <td><span class="badge" :class="badgeTipo(h.tipo)">{{ h.tipo }}</span></td>
            <td class="col-registro">{{ h.detalhes || '—' }}</td>
            <td>
              <button class="action-btn delete" title="Apagar do histórico" @click="apagarOcorrencia(h)"><i class="bi bi-trash-fill"></i></button>
            </td>
          </tr>
          <tr v-if="!d.historico.length"><td colspan="7" class="empty-row">Nenhuma ocorrência registrada.</td></tr>
        </tbody>
      </table>
    </div>

    <Modal v-if="modalValores" titulo="Definir multas" @fechar="modalValores = false">
      <form @submit.prevent="salvarValores">
        <div v-if="erroValores" class="alert-msg erro">{{ erroValores }}</div>
        <div class="form-grid">
          <div class="field full">
            <label>Multa por dia de atraso (R$)</label>
            <input v-model="formValores.atraso" type="text" inputmode="decimal" placeholder="Ex.: 1,00" />
          </div>
          <div class="field">
            <label>Multa por livro avariado (R$)</label>
            <input v-model="formValores.dano" type="text" inputmode="decimal" placeholder="Ex.: 20,00" />
          </div>
          <div class="field">
            <label>Multa por livro extraviado (R$)</label>
            <input v-model="formValores.perda" type="text" inputmode="decimal" placeholder="Ex.: 50,00" />
          </div>
          <p class="form-hint">O novo valor vale daqui para frente; o que já foi cobrado não muda.</p>
        </div>
        <div class="modal-actions">
          <button type="button" class="btn-cancel" @click="modalValores = false">Cancelar</button>
          <button type="submit" class="btn-primary-action" :disabled="salvandoValores">Salvar</button>
        </div>
      </form>
    </Modal>

    <Modal v-if="modal" titulo="Registrar Ocorrência" @fechar="modal = false">
      <form @submit.prevent="registrar">
        <div v-if="erroModal" class="alert-msg erro">{{ erroModal }}</div>
        <div class="form-grid">
          <div class="field full">
            <label>O que aconteceu?</label>
            <select v-model="form.tipo" @change="mudouTipo">
              <option v-for="t in TIPOS" :key="t.v" :value="t.v">{{ t.rotulo }}</option>
            </select>
          </div>

          <div class="field full" v-if="tipoAtual.origem === 'emprestimo'">
            <label>Empréstimo em aberto</label>
            <select v-model="form.emprestimo" required>
              <option value="" disabled>
                {{ emprestimosAbertos.length ? 'Selecione a pessoa e o livro' : 'Nenhum empréstimo em aberto' }}
              </option>
              <option v-for="e in emprestimosAbertos" :key="e.id" :value="e.id">{{ e.pessoa }} (RM {{ e.rm }}) — {{ e.tombo }} · {{ e.livro }}</option>
            </select>
          </div>

          <div class="field full" v-else>
            <label>Livro do acervo</label>
            <select v-model="form.livro" required>
              <option value="" disabled>{{ livrosAcervo.length ? 'Selecione o livro' : 'Nenhum livro disponível' }}</option>
              <option v-for="l in livrosAcervo" :key="l.id" :value="l.id">{{ l.tombo }} — {{ l.titulo }}</option>
            </select>
          </div>

          <div class="field full">
            <label>{{ form.tipo === 'roubo' ? 'Detalhes (nº do B.O.)' : 'Detalhes' }}{{ tipoAtual.origem === 'livro' ? ' (obrigatório)' : '' }}</label>
            <input
              v-model="form.detalhes"
              type="text"
              maxlength="200"
              :required="tipoAtual.origem === 'livro'"
              :placeholder="form.tipo === 'roubo' ? 'Ex.: B.O. 123/2026' : 'Ex.: capa rasgada / perdeu na mudança'"
            />
            <p class="form-hint" v-if="tipoAtual.origem === 'emprestimo'">O empréstimo será encerrado e o livro ficará fora de circulação.</p>
          </div>
        </div>
        <div class="modal-actions">
          <button type="button" class="btn-cancel" @click="modal = false">Cancelar</button>
          <button type="submit" class="btn-primary-action" :disabled="salvando">Registrar</button>
        </div>
      </form>
    </Modal>
  </div>
</template>
