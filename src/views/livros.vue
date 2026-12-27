<script setup>
import { computed, onMounted, ref, watch } from 'vue'
import { useRoute } from 'vue-router'
import Sidebar from '../components/Sidebar.vue'
import Modal from '../components/Modal.vue'
import { del, fmtData, get, normalizar, post, put, statusLivro } from '../api'
import { lerCapa } from '../utils/imagem'

const livros = ref([])
const msg = ref({ tipo: '', texto: '' })
const route = useRoute()
const busca = ref(route.query.q ? String(route.query.q) : '') // a barra de busca do topo abre esta tela já filtrada
watch(() => route.query.q, (q) => (busca.value = q ? String(q) : ''))
const filtroAutor = ref('')
const filtroStatus = ref('')

const modal = ref(false)
const editandoId = ref(null)
const salvando = ref(false)
const erroModal = ref('')
const vazio = () => ({ tombo: '', titulo: '', autor: '', adquirido: new Date().toLocaleDateString('sv-SE'), observacao: '', genero: '', status: 'Disponível' })
const STATUS_EDITAVEIS = ['Disponível', 'Avariado', 'Extraviado']
const precisaMotivo = (s) => s === 'Avariado' || s === 'Extraviado'
const form = ref(vazio())

// capa (opcional): capaAtual = a já cadastrada; capaNova = imagem escolhida agora (ainda não enviada)
const capaAtual = ref(null)
const capaNova = ref(null)
const removerCapa = ref(false)
const erroCapa = ref('')
const arquivoCapa = ref(null)
const capaVista = ref(null) // livro cuja capa está aberta no visualizador (ícone de olho)
const capaPrevia = computed(() => capaNova.value || (removerCapa.value ? null : capaAtual.value))

async function escolherCapa(ev) {
  const f = ev.target.files?.[0]
  ev.target.value = ''
  if (!f) return
  erroCapa.value = ''
  try {
    capaNova.value = await lerCapa(f)
    removerCapa.value = false
  } catch (e) {
    erroCapa.value = e.message
  }
}

function tirarCapa() {
  capaNova.value = null
  removerCapa.value = !!capaAtual.value
}

async function carregar() {
  try {
    livros.value = await get('/livros')
  } catch (e) {
    msg.value = { tipo: 'erro', texto: e.message }
  }
}
onMounted(carregar)

const autores = computed(() => [...new Set(livros.value.map((l) => l.autor).filter(Boolean))].sort())
const generos = computed(() => [...new Set(livros.value.map((l) => l.genero).filter(Boolean))].sort())
const statusList = computed(() => [...new Set(livros.value.map((l) => l.status))].sort())

const lista = computed(() => {
  const b = normalizar(busca.value)
  return livros.value.filter(
    (l) =>
      (!b || normalizar(`${l.titulo} ${l.autor} ${l.tombo}`).includes(b)) &&
      (!filtroAutor.value || l.autor === filtroAutor.value) &&
      (!filtroStatus.value || l.status === filtroStatus.value),
  )
})

function limparCapaForm(atual = null) {
  capaAtual.value = atual
  capaNova.value = null
  removerCapa.value = false
  erroCapa.value = ''
}

function novo() {
  editandoId.value = null
  limparCapaForm()
  form.value = vazio()
  erroModal.value = ''
  modal.value = true
}

function editar(l) {
  editandoId.value = l.id
  limparCapaForm(l.capa)
  form.value = { tombo: l.tombo, titulo: l.titulo, autor: l.autor, adquirido: l.adquirido, observacao: l.observacao, genero: l.genero, status: l.status }
  erroModal.value = ''
  modal.value = true
}

async function salvar() {
  salvando.value = true
  erroModal.value = ''
  try {
    const editando = !!editandoId.value
    let id = editandoId.value
    if (editando) await put('/livros/' + id, form.value)
    else id = (await post('/livros', form.value)).id
    modal.value = false
    msg.value = { tipo: 'ok', texto: editando ? 'Livro atualizado.' : 'Livro cadastrado.' }
    // a capa é opcional: só mexe nela se o usuário escolheu ou removeu uma imagem
    try {
      if (capaNova.value) await post(`/livros/${id}/capa`, { imagem: capaNova.value })
      else if (removerCapa.value) await del(`/livros/${id}/capa`)
    } catch (e) {
      msg.value = { tipo: 'erro', texto: `Livro salvo, mas a capa não foi gravada: ${e.message}` }
    }
    await carregar()
  } catch (e) {
    erroModal.value = e.message
  } finally {
    salvando.value = false
  }
}

async function excluir(l) {
  if (!confirm(`Excluir o livro "${l.titulo}" (tombo ${l.tombo})?`)) return
  try {
    await del('/livros/' + l.id)
    msg.value = { tipo: 'ok', texto: 'Livro excluído.' }
    await carregar()
  } catch (e) {
    msg.value = { tipo: 'erro', texto: e.message }
  }
}
</script>

<template>
  <Sidebar page-title="Livros" active="livros">
    <div class="page-header">
      <h1></h1>
      <div style="display: flex; gap: 0.6rem; flex-wrap: wrap">
        <button class="btn-primary-action" @click="novo">Cadastrar Livro</button>
      </div>
    </div>

    <div v-if="msg.texto" class="alert-msg" :class="msg.tipo">{{ msg.texto }}</div>

    <div class="filter-bar">
      <input v-model="busca" type="text" placeholder="Pesquisar por título, autor ou tombo..." />
      <select v-model="filtroAutor">
        <option value="">Todos os autores</option>
        <option v-for="a in autores" :key="a">{{ a }}</option>
      </select>
      <select v-model="filtroStatus">
        <option value="">Todos os status</option>
        <option v-for="s in statusList" :key="s">{{ s }}</option>
      </select>
    </div>

    <div class="table-card">
      <table class="data-table">
        <thead>
          <tr>
            <th>Tombo</th>
            <th>Título</th>
            <th>Autor</th>
            <th>Gênero</th>
            <th>Adquirido em</th>
            <th>Observação</th>
            <th>Status</th>
            <th>Ação</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="l in lista" :key="l.id">
            <td>{{ l.tombo }}</td>
            <td>{{ l.titulo }}</td>
            <td>{{ l.autor }}</td>
            <td>{{ l.genero }}</td>
            <td>{{ fmtData(l.adquirido) }}</td>
            <td>{{ l.observacao }}</td>
            <td><span class="badge" :class="statusLivro(l.status)">{{ l.status }}</span></td>
            <td>
              <button
                class="action-btn view"
                :title="l.capa ? 'Ver capa' : 'Sem capa cadastrada'"
                :aria-label="l.capa ? 'Ver capa' : 'Sem capa cadastrada'"
                :disabled="!l.capa"
                @click="capaVista = l"
              >
                <i class="bi bi-eye-fill"></i>
              </button>
              <button class="action-btn edit" title="Editar" @click="editar(l)"><i class="bi bi-pencil-fill"></i></button>
              <button class="action-btn delete" title="Excluir" @click="excluir(l)"><i class="bi bi-trash-fill"></i></button>
            </td>
          </tr>
          <tr v-if="!lista.length"><td colspan="8" class="empty-row">Nenhum livro encontrado.</td></tr>
        </tbody>
      </table>
    </div>

    <Modal v-if="modal" :titulo="editandoId ? 'Editar Livro' : 'Cadastrar Livro'" @fechar="modal = false">
      <form @submit.prevent="salvar">
        <div v-if="erroModal" class="alert-msg erro">{{ erroModal }}</div>
        <div class="form-grid">
          <div class="field">
            <label>Tombo</label>
            <input v-model="form.tombo" type="text" inputmode="numeric" required />
          </div>
          <div class="field">
            <label>Adquirido em</label>
            <input v-model="form.adquirido" type="date" required />
          </div>
          <div class="field full">
            <label>Título</label>
            <input v-model="form.titulo" type="text" maxlength="100" required />
          </div>
          <div class="field full">
            <label>Autor</label>
            <input v-model="form.autor" type="text" maxlength="100" required />
          </div>
          <div class="field full">
            <label>Gênero (opcional)</label>
            <input v-model="form.genero" type="text" maxlength="50" list="lista-generos" placeholder="Ex.: Romance, Didático, Poesia" />
            <datalist id="lista-generos">
              <option v-for="g in generos" :key="g" :value="g" />
            </datalist>
          </div>
          <div class="field full" v-if="editandoId">
            <label>Status do livro</label>
            <select v-model="form.status" :disabled="form.status === 'Emprestado'">
              <option v-if="form.status === 'Emprestado'" value="Emprestado">Emprestado</option>
              <option v-for="s in STATUS_EDITAVEIS" :key="s" :value="s">{{ s }}</option>
            </select>
            <p class="form-hint" v-if="form.status === 'Emprestado'">Livro emprestado: o status muda pela devolução.</p>
            <p class="form-hint" v-else-if="precisaMotivo(form.status)">Explique o que aconteceu na observação (obrigatório).</p>
          </div>
          <div class="field full">
            <label>Capa do livro (opcional)</label>
            <div class="capa-upload">
              <img v-if="capaPrevia" :src="capaPrevia" alt="Capa do livro" class="capa-mini" />
              <div v-else class="capa-mini capa-vazia"><i class="bi bi-image"></i></div>
              <div>
                <button type="button" class="btn-cancel capa-escolher" @click="arquivoCapa.click()">
                  {{ capaPrevia ? 'Trocar imagem' : 'Escolher imagem' }}
                </button>
                <input ref="arquivoCapa" type="file" accept="image/jpeg,image/png" hidden @change="escolherCapa" />
                <button v-if="capaPrevia" type="button" class="btn-cancel capa-remover" @click="tirarCapa">Remover</button>
              </div>
            </div>
            <p class="form-hint">Opcional. JPG ou PNG, até 2 MB. Sem capa, o livro é cadastrado normalmente.</p>
            <p v-if="erroCapa" class="form-hint" style="color: #c92a2a">{{ erroCapa }}</p>
          </div>
          <div class="field full">
            <label>Observação</label>
            <input
              v-model="form.observacao"
              type="text"
              maxlength="255"
              :required="precisaMotivo(form.status)"
              :placeholder="precisaMotivo(form.status) ? 'Motivo (ex.: capa rasgada / não encontrado no inventário)' : 'Opcional'"
            />
          </div>
        </div>
        <div class="modal-actions">
          <button type="button" class="btn-cancel" @click="modal = false">Cancelar</button>
          <button type="submit" class="btn-primary-action" :disabled="salvando">Salvar</button>
        </div>
      </form>
    </Modal>


    <Modal v-if="capaVista" :titulo="'Capa — ' + capaVista.titulo" @fechar="capaVista = null">
      <div class="capa-visualizador">
        <img :src="capaVista.capa" :alt="'Capa de ' + capaVista.titulo" class="capa-grande" />
        <p class="form-hint">Tombo {{ capaVista.tombo }} · {{ capaVista.autor }} · {{ capaVista.status }}</p>
      </div>
    </Modal>
  </Sidebar>
</template>
