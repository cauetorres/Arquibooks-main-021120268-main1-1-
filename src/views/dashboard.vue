<script setup>
import { computed, nextTick, onMounted, ref } from 'vue'
import { useRouter } from 'vue-router'
import Sidebar from '../components/Sidebar.vue'
import { fmtData, get, getUsuario, normalizar, statusEmprestimo } from '../api'
import { dataHoraBR, exportarPdf } from '../utils/relatorioPdf'
import logo from '../assets/logo_icon.png'

const router = useRouter()
const erro = ref('')
const d = ref({
  emprestados: 0,
  disponiveis: 0,
  total: 0,
  outros: 0,
  avariados: 0,
  extraviados: 0,
  devolvidosMes: 0,
  alunosAvisadosEmail: 0,
  mes: '',
  mesReferencia: '',
  ehMesAtual: true,
  porMes: [],
  porSemana: [],
  ultimos: [],
  filtros: {},
  opcoes: { tipos: [], turmas: [], periodos: [], autores: [], generos: [] },
})
const filtro = ref('')

// ===== Seletor de mês =====
// O mês escolhido vai para a API como /dashboard?mes=AAAA-MM. Lista: mês atual + 11 anteriores.
const MESES_NO_SELETOR = 12
const NOMES_MESES = ['Janeiro', 'Fevereiro', 'Março', 'Abril', 'Maio', 'Junho', 'Julho', 'Agosto', 'Setembro', 'Outubro', 'Novembro', 'Dezembro']
const opcoesMes = Array.from({ length: MESES_NO_SELETOR }, (_, i) => {
  const dt = new Date(new Date().getFullYear(), new Date().getMonth() - i, 1)
  const mm = String(dt.getMonth() + 1).padStart(2, '0')
  return { valor: `${dt.getFullYear()}-${mm}`, texto: `${NOMES_MESES[dt.getMonth()]} ${dt.getFullYear()}` }
})
const mesSelecionado = ref(opcoesMes[0].valor)
const irOcorrencias = () => router.push({ path: '/devolucoes', query: { aba: 'ocorrencias' } })

// ===== Exportar PDF =====
// O PDF é gerado pela impressão do navegador ("Salvar como PDF"); o layout do papel
// está em src/assets/print.css e o passo a passo em src/utils/relatorioPdf.js.
// Os dados abaixo só aparecem no cabeçalho do relatório (classe .so-impressao).
const emitidoEm = ref('')
const emitidoPor = getUsuario()?.nome || 'Bibliotecária'

async function exportarRelatorio() {
  emitidoEm.value = dataHoraBR() // data/hora do momento em que o PDF foi gerado
  await nextTick() // espera o cabeçalho do relatório ser atualizado antes de imprimir
  exportarPdf(`Relatório do Dashboard - ${d.value.mesReferencia}`)
}

// ===== Filtros =====
// Valem para os indicadores de empréstimos, os gráficos e a tabela. Autor e gênero valem também para os totais do acervo.
const STATUS_FILTRO = [
  { valor: 'ativo', texto: 'Em andamento (não devolvidos)' },
  { valor: 'no-prazo', texto: 'No prazo' },
  { valor: 'vencendo', texto: 'Vencendo' },
  { valor: 'atrasado', texto: 'Atrasados' },
  { valor: 'devolvido', texto: 'Devolvidos' },
]
const vazio = () => ({ tipo: '', turma: '', periodo: '', status: '', autor: '', genero: '' })
const f = ref(vazio())

const chips = computed(() => {
  const x = f.value
  const lista = []
  if (x.tipo) lista.push({ chave: 'tipo', texto: x.tipo })
  if (x.turma) lista.push({ chave: 'turma', texto: `Turma ${x.turma}` })
  if (x.periodo) lista.push({ chave: 'periodo', texto: `Período: ${x.periodo}` })
  if (x.status) lista.push({ chave: 'status', texto: `Status: ${STATUS_FILTRO.find((o) => o.valor === x.status)?.texto || x.status}` })
  if (x.autor) lista.push({ chave: 'autor', texto: `Autor: ${d.value.opcoes.autores.find((a) => String(a.id) === String(x.autor))?.nome || x.autor}` })
  if (x.genero) lista.push({ chave: 'genero', texto: `Gênero: ${x.genero}` })
  return lista
})
const textoFiltros = computed(() => chips.value.map((c) => c.texto).join(' · '))

function limparFiltro(chave) {
  f.value[chave] = ''
  carregar()
}
function limparFiltros() {
  f.value = vazio()
  carregar()
}

async function carregar() {
  erro.value = ''
  try {
    const q = new URLSearchParams({ mes: mesSelecionado.value })
    for (const [k, v] of Object.entries(f.value)) if (v) q.set(k, v)
    d.value = await get(`/dashboard?${q.toString()}`)
  } catch (e) {
    erro.value = e.message
  }
}
onMounted(carregar)

const maxValor = computed(() => Math.max(1, ...d.value.porMes.map((m) => m.total)))
const maxSemana = computed(() => Math.max(1, ...d.value.porSemana.map((w) => w.total)))
const totalSemanas = computed(() => d.value.porSemana.reduce((t, w) => t + w.total, 0))

// gráfico "Status do Acervo" (rosca)
const donutFundo = computed(() => {
  const t = d.value.total
  if (!t) return '#e5e7eb'
  const disp = (d.value.disponiveis / t) * 100
  const emp = disp + (d.value.emprestados / t) * 100
  const ava = emp + (d.value.avariados / t) * 100
  return `conic-gradient(#4c6ef5 0% ${disp}%, #f76707 ${disp}% ${emp}%, #f59f00 ${emp}% ${ava}%, #fa5252 ${ava}% 100%)`
})

const emprestimos = computed(() => {
  const f = normalizar(filtro.value)
  return d.value.ultimos
    .filter((e) => !f || normalizar(`${e.livro} ${e.pessoa} ${e.turma} ${e.periodo} ${e.tipo}`).includes(f))
    .map((e) => ({ ...e, st: statusEmprestimo(e.status) }))
})
</script>

<template>
  <Sidebar page-title="Dashboard" active="dashboard">
    <!-- Cabeçalho do relatório: aparece somente no PDF -->
    <header class="relatorio-cabecalho so-impressao">
      <img :src="logo" alt="" class="relatorio-logo" />
      <div class="relatorio-titulo">
        <h1>Relatório do Dashboard</h1>
        <p>ArquiBooks · Sistema de Gestão de Biblioteca · Referência: {{ d.mesReferencia }}</p>
        <p v-if="textoFiltros">Filtros aplicados: {{ textoFiltros }}</p>
      </div>
      <dl class="relatorio-meta">
        <div><dt>Emitido em: </dt><dd>{{ emitidoEm }}</dd></div>
        <div><dt>Emitido por: </dt><dd>{{ emitidoPor }}</dd></div>
      </dl>
    </header>

    <!-- Botões da tela: não vão para o PDF -->
    <div class="page-header nao-imprimir">
      <h1></h1>

      <div style="display:flex; gap:0.6rem; align-items:center;">
        <select v-model="mesSelecionado" class="btn-primary-action seletor-mes" aria-label="Mês de referência" @change="carregar">
          <option v-for="o in opcoesMes" :key="o.valor" :value="o.valor">{{ o.texto }}</option>
        </select>
        <button class="btn-primary-action" @click="exportarRelatorio">Exportar PDF</button>
        <button class="btn-primary-action" @click="carregar">Atualizar</button>
      </div>
    </div>

    <!-- Filtros: não vão para o PDF (o PDF mostra só o resumo no cabeçalho) -->
    <div class="table-card filtros-dash nao-imprimir">
      <div class="filtros-grid">
        <div class="field">
          <label>Tipo de pessoa</label>
          <select v-model="f.tipo" @change="carregar">
            <option value="">Todos</option>
            <option v-for="t in d.opcoes.tipos" :key="t" :value="t">{{ t }}</option>
          </select>
        </div>
        <div class="field">
          <label>Turma</label>
          <select v-model="f.turma" @change="carregar">
            <option value="">Todas</option>
            <option v-for="t in d.opcoes.turmas" :key="t" :value="t">{{ t }}</option>
          </select>
        </div>
        <div class="field">
          <label>Período</label>
          <select v-model="f.periodo" @change="carregar">
            <option value="">Todos</option>
            <option v-for="p in d.opcoes.periodos" :key="p" :value="p">{{ p }}</option>
          </select>
        </div>
        <div class="field">
          <label>Status do empréstimo</label>
          <select v-model="f.status" @change="carregar">
            <option value="">Todos</option>
            <option v-for="o in STATUS_FILTRO" :key="o.valor" :value="o.valor">{{ o.texto }}</option>
          </select>
        </div>
        <div class="field">
          <label>Autor</label>
          <select v-model="f.autor" @change="carregar">
            <option value="">Todos</option>
            <option v-for="a in d.opcoes.autores" :key="a.id" :value="a.id">{{ a.nome }}</option>
          </select>
        </div>
        <div class="field">
          <label>Livro / Gênero</label>
          <select v-model="f.genero" @change="carregar">
            <option value="">Todos</option>
            <option v-for="g in d.opcoes.generos" :key="g" :value="g">{{ g }}</option>
          </select>
        </div>
        <button type="button" class="limpar-filtros" :disabled="!chips.length" @click="limparFiltros"><i class="bi bi-x-lg"></i> Limpar filtros</button>
      </div>
      <div v-if="chips.length" class="chips-filtro">
        <span v-for="c in chips" :key="c.chave" class="chip-filtro">
          {{ c.texto }}
          <button type="button" :aria-label="'Remover filtro ' + c.texto" @click="limparFiltro(c.chave)">×</button>
        </span>
        <span class="form-hint">Indicadores, gráficos e tabela mostram só esses filtros.</span>
      </div>
    </div>

    <div v-if="erro" class="alert-msg erro">{{ erro }}</div>

    <!-- 1. Indicadores do acervo -->
    <section class="relatorio-secao">
    <h2 class="relatorio-secao-titulo so-impressao">1. Indicadores do acervo</h2>
    <p v-if="!d.ehMesAtual" class="form-hint aviso-indicadores">
      Em {{ d.mesReferencia }}: “Devolvidos no Mês”, “Alunos Avisados por E-mail”, os gráficos e a tabela mostram esse mês. Os demais indicadores mostram a situação atual do acervo, pois o sistema não guarda o histórico de status dos livros.
    </p>
    <div class="stats-grid">
      <div class="stat-card orange">
        <span class="stat-label">Livros Emprestados</span>
        <div class="stat-value">{{ d.emprestados }}</div>
      </div>
      <div class="stat-card green">
        <span class="stat-label">Livros Disponíveis</span>
        <div class="stat-value">{{ d.disponiveis }}</div>
      </div>
      <div class="stat-card blue">
        <span class="stat-label">Total de Livros</span>
        <div class="stat-value">{{ d.total }}</div>
      </div>
      <div class="stat-card purple">
        <span class="stat-label">Devolvidos no Mês</span>
        <div class="stat-value">{{ d.devolvidosMes }}</div>
      </div>
      <div class="stat-card blue">
        <span class="stat-label">Alunos Avisados por E-mail</span>
        <div class="stat-value">{{ d.alunosAvisadosEmail ?? 0 }}</div>
      </div>
      <div class="stat-card amber stat-link" role="button" tabindex="0" @click="irOcorrencias" @keydown.enter="irOcorrencias">
        <span class="stat-label">Livros Avariados</span>
        <div class="stat-value">{{ d.avariados }}</div>
      </div>
      <div class="stat-card red stat-link" role="button" tabindex="0" @click="irOcorrencias" @keydown.enter="irOcorrencias">
        <span class="stat-label">Livros Extraviados</span>
        <div class="stat-value">{{ d.extraviados }}</div>
      </div>
    </div>
    </section>

    <!-- 2. Movimentação de empréstimos (gráficos) -->
    <section class="relatorio-secao">
    <h2 class="relatorio-secao-titulo so-impressao">2. Movimentação de empréstimos</h2>
    <div class="charts-grid">
      <div class="chart-card">
        <h3><i class="bi bi-bar-chart-line-fill"></i> Empréstimos por Mês</h3>
        <div class="bar-chart">
          <div class="bar-col" v-for="m in d.porMes" :key="m.mes">
            <div class="bar" :style="{ height: (m.total / maxValor) * 100 + '%' }" :title="m.total + ' empréstimo(s)'"></div>
            <span class="bar-label">{{ m.mes }}</span>
          </div>
        </div>
      </div>

      <div class="chart-card">
        <h3>  <i class="bi bi-record-circle-fill"></i> Status do Acervo</h3>
        <div class="donut" :style="{ background: donutFundo }"></div>
        <div class="donut-legend">
          <span><i style="background:#4c6ef5"></i>Disponíveis ({{ d.disponiveis }})</span>
          <span><i style="background:#f76707"></i>Emprestados ({{ d.emprestados }})</span>
          <span><i style="background:#f59f00"></i>Avariados ({{ d.avariados }})</span>
          <span><i style="background:#fa5252"></i>Extraviados ({{ d.extraviados }})</span>
        </div>
      </div>
    </div>

    <div class="chart-card chart-semanal">
      <h3><i class="bi bi-calendar-week-fill"></i> Livros Emprestados por Semana <small>({{ d.ehMesAtual ? 'últimas 8 semanas' : '8 semanas até o fim de ' + d.mesReferencia }} · {{ totalSemanas }} no total)</small></h3>
      <div class="bar-chart">
        <div class="bar-col" v-for="w in d.porSemana" :key="w.ini">
          <span class="bar-valor">{{ w.total }}</span>
          <div class="bar bar-semana" :style="{ height: (w.total / maxSemana) * 85 + '%', minHeight: w.total ? '4px' : '2px' }" :title="`Semana de ${w.semana}: ${w.total} empréstimo(s)`"></div>
          <span class="bar-label">{{ w.semana }}</span>
        </div>
      </div>
      <p class="form-hint">Cada barra é uma semana (segunda a domingo); o rótulo é a data da segunda-feira.</p>
    </div>
    </section>

    <!-- 3. Últimos empréstimos (tabela) — só 5 linhas, então vai inteira para a mesma página -->
    <section class="relatorio-secao evitar-quebra">
    <h2 class="relatorio-secao-titulo so-impressao">3. Últimos empréstimos realizados</h2>
    <p v-if="filtro" class="relatorio-nota so-impressao">Filtro aplicado: “{{ filtro }}”</p>
    <div class="table-card">
      <div class="table-card-header">
        <h3> <i class="bi bi-calendar-minus-fill"></i> Últimos Empréstimos Realizados</h3>
        <div class="table-tools nao-imprimir">
          <input v-model="filtro" type="text" placeholder="Filtrar..." />
          <button class="btn-outline" @click="router.push('/emprestimos')">Ver todos</button>
        </div>
      </div>
      <table class="data-table">
        <thead>
          <tr>
            <th>#</th>
            <th>Livro</th>
            <th>Pessoa</th>
            <th>Curso</th>
            <th>Período</th>
            <th>Data Empréstimos</th>
            <th>Data Devolução</th>
            <th>Status</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="(e, i) in emprestimos" :key="e.id">
            <td>{{ i + 1 }}</td>
            <td>{{ e.livro }}</td>
            <td>{{ e.pessoa }}</td>
            <td>{{ e.turma || e.tipo }}</td>
            <td>{{ e.periodo || '—' }}</td>
            <td>{{ fmtData(e.emprestimo) }}</td>
            <td>{{ fmtData(e.previsao) }}</td>
            <td><span class="badge" :class="e.st.badge">{{ e.st.texto }}</span></td>
          </tr>
          <tr v-if="!emprestimos.length"><td colspan="8" class="empty-row">Nenhum empréstimo registrado.</td></tr>
        </tbody>
      </table>
    </div>
    </section>

    <!-- Rodapé do relatório: aparece somente no PDF -->
    <footer class="relatorio-rodape so-impressao">
      Documento gerado automaticamente pelo ArquiBooks em {{ emitidoEm }}. Os dados refletem o momento da emissão.
    </footer>
  </Sidebar>
</template>
