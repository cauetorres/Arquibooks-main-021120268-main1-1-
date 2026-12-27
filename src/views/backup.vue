<script setup>
import { onMounted, ref } from 'vue'
import Sidebar from '../components/Sidebar.vue'
import { baixarBackup, baixouBackupRecentemente, lerCopiaLocal, resumirBackup, restaurarBackup } from '../utils/backup'

const msg = ref({ tipo: '', texto: '' })
const baixando = ref(false)
const copiaLocal = ref(null)

const arquivo = ref(null) // conteúdo do backup escolhido para restaurar
const resumo = ref(null)
const nomeArquivo = ref('')
const confirmacao = ref('')
const restaurando = ref(false)
const baixarAntes = ref(true) // baixar os dados atuais antes de substituir (desmarcado sozinho se o backup foi baixado há pouco)

const dataHora = (iso) => (iso ? new Date(String(iso).replace(' ', 'T')).toLocaleString('pt-BR') : '---')

function atualizarCopiaLocal() {
  const c = lerCopiaLocal()
  copiaLocal.value = c ? c.gerado_em : null
}
onMounted(atualizarCopiaLocal)

async function baixar() {
  baixando.value = true
  msg.value = { tipo: '', texto: '' }
  try {
    const r = await baixarBackup()
    msg.value =
      r.origem === 'servidor'
        ? { tipo: 'ok', texto: 'Backup baixado. Guarde o arquivo em um pen drive ou na nuvem.' }
        : {
            tipo: 'erro',
            texto: `O servidor não respondeu. Foi baixada a última cópia guardada neste navegador (de ${dataHora(r.geradoEm)}). Cadastros feitos depois disso não estão nela.`,
          }
  } catch (e) {
    msg.value = { tipo: 'erro', texto: `Não foi possível gerar o backup: ${e.message}. Também não há cópia guardada neste navegador.` }
  } finally {
    baixando.value = false
    atualizarCopiaLocal()
  }
}

async function escolherArquivo(ev) {
  const f = ev.target.files?.[0]
  arquivo.value = null
  resumo.value = null
  confirmacao.value = ''
  msg.value = { tipo: '', texto: '' }
  if (!f) return
  try {
    const obj = JSON.parse(await f.text())
    const r = resumirBackup(obj)
    if (!r) throw new Error('formato inválido')
    arquivo.value = obj
    resumo.value = r
    baixarAntes.value = !baixouBackupRecentemente()
    nomeArquivo.value = f.name
  } catch {
    msg.value = { tipo: 'erro', texto: 'Este arquivo não é um backup do ArquiBooks.' }
    ev.target.value = ''
  }
}

async function restaurar() {
  if (confirmacao.value.trim().toUpperCase() !== 'RESTAURAR') return
  restaurando.value = true
  msg.value = { tipo: '', texto: '' }
  if (baixarAntes.value) {
    try {
      await baixarBackup() // guarda os dados de agora antes de substituir (se falhar, nada é apagado)
    } catch (e) {
      msg.value = { tipo: 'erro', texto: `Nada foi alterado: não foi possível guardar os dados atuais antes de restaurar (${e.message}). Se preferir, desmarque a opção de baixar antes.` }
      restaurando.value = false
      return
    }
  }
  try {
    const r = await restaurarBackup(arquivo.value)
    msg.value = {
      tipo: 'ok',
      texto: `Backup restaurado (${r.registros} registros). ${baixarAntes.value ? 'Os dados de antes da restauração foram baixados em outro arquivo, por segurança. ' : ''}Se o sistema pedir login, entre de novo.`,
    }
    arquivo.value = null
    resumo.value = null
    confirmacao.value = ''
  } catch (e) {
    msg.value = { tipo: 'erro', texto: `Não foi possível restaurar: ${e.message}` }
  } finally {
    restaurando.value = false
  }
}
</script>

<template>
  <Sidebar page-title="Backup" active="backup">
    <div class="page-header">
      <h1>Backup dos dados</h1>
    </div>

    <div v-if="msg.texto" class="alert-msg" :class="msg.tipo">{{ msg.texto }}</div>

    <div class="table-card">
      <div class="table-card-header">
        <h3><i class="bi bi-cloud-arrow-down-fill"></i> Baixar backup</h3>
        <button class="btn-primary-action" :disabled="baixando" @click="baixar">
          {{ baixando ? 'Gerando...' : 'Baixar backup agora' }}
        </button>
      </div>
      <p class="form-hint">
        Gera um arquivo .json com pessoas, livros, empréstimos, ocorrências e valores. Faça isso com frequência e guarde fora do computador.
      </p>
      <p class="form-hint">As imagens das capas ficam na pasta <strong>uploads/capas</strong> do projeto e não vão dentro do arquivo .json: copie essa pasta junto.</p>
      <p class="form-hint">
        Se o servidor ou o banco ficar fora do ar, o botão baixa a última cópia guardada automaticamente neste navegador
        (atualizada a cada 5 minutos enquanto o sistema está aberto; apagada ao sair).
        <strong>Cópia neste navegador:</strong> {{ copiaLocal ? dataHora(copiaLocal) : 'ainda não existe' }}.
      </p>
    </div>

    <div class="table-card">
      <div class="table-card-header">
        <h3><i class="bi bi-arrow-counterclockwise"></i> Restaurar backup</h3>
      </div>
      <p class="form-hint">
        Substitui <strong>todos</strong> os dados atuais pelos do arquivo. Se você já baixou um backup agora há pouco, não precisa baixar outro.
      </p>
      <input type="file" accept=".json,application/json" @change="escolherArquivo" />

      <div v-if="resumo" style="margin-top: 1rem">
        <p>
          <strong>{{ nomeArquivo }}</strong> — gerado em {{ dataHora(resumo.geradoEm) }}: {{ resumo.pessoas }} pessoas,
          {{ resumo.livros }} livros, {{ resumo.emprestimos }} empréstimos.
        </p>
        <label class="form-hint" style="display: flex; gap: 0.5rem; align-items: center; cursor: pointer">
          <input v-model="baixarAntes" type="checkbox" />
          Baixar um backup dos dados atuais antes de restaurar
          <span v-if="!baixarAntes">(desmarcado porque você baixou um backup há menos de 1 hora)</span>
        </label>
        <label class="form-hint" for="confirma">Para confirmar, digite RESTAURAR:</label>
        <div class="table-tools" style="margin-top: 0.4rem">
          <input id="confirma" v-model="confirmacao" type="text" placeholder="RESTAURAR" autocomplete="off" />
          <button class="btn-primary-action" :disabled="restaurando || confirmacao.trim().toUpperCase() !== 'RESTAURAR'" @click="restaurar">
            {{ restaurando ? 'Restaurando...' : 'Restaurar' }}
          </button>
        </div>
      </div>
    </div>
  </Sidebar>
</template>
