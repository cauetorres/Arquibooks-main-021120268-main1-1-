<script setup>
import { onMounted, ref } from 'vue'
import Sidebar from '../components/Sidebar.vue'
import { get, fmtData } from '../api.js'

const registros = ref([])
const carregando = ref(true)
const erro = ref('')

const rotuloGatilho = {
  '2_dias_antes': '2 dias antes do vencimento',
  no_dia: 'No dia do vencimento',
  atrasado: 'Após o vencimento (atrasado)',
  '2_dias_depois': '2 dias depois do vencimento',
}

const classeGatilho = {
  '2_dias_antes': 'bg-warning-subtle text-warning-emphasis',
  no_dia: 'bg-primary-subtle text-primary-emphasis',
  atrasado: 'bg-danger-subtle text-danger-emphasis',
  '2_dias_depois': 'bg-danger-subtle text-danger-emphasis',
}

function formatarDataHora(iso) {
  if (!iso) return '---'
  const data = fmtData(iso)
  const hora = String(iso).slice(11, 16)
  return hora ? `${data} às ${hora}` : data
}

async function carregar() {
  carregando.value = true
  erro.value = ''
  try {
    const dados = await get('/notificacoes-automaticas')
    registros.value = Array.isArray(dados) ? dados : []
  } catch (e) {
    erro.value = e.message || 'Não foi possível carregar os registros de e-mails automáticos.'
  } finally {
    carregando.value = false
  }
}

onMounted(carregar)
</script>

<template>
  <Sidebar page-title="E-mails Automáticos" active="email">
    <div class="page-header">
      <div>
        <h1>E-mails Automáticos</h1>
        <p class="text-muted mb-0">
          Histórico de notificações enviadas automaticamente para pessoas com empréstimos (2 dias antes, no dia do vencimento e após o atraso).
        </p>
      </div>
    </div>

    <div v-if="erro" class="alert alert-danger" role="alert">{{ erro }}</div>

    <div class="card border-0 shadow-sm">
      <div class="card-body p-0">
        <div v-if="carregando" class="p-4 text-center text-muted" aria-live="polite">
          Carregando registros...
        </div>
        <div v-else-if="registros.length === 0" class="p-4 text-center text-muted" aria-live="polite">
          Nenhum e-mail automático enviado até o momento.
        </div>
        <div v-else class="table-responsive">
          <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
              <tr>
                <th scope="col">Quem recebeu</th>
                <th scope="col">E-mail</th>
                <th scope="col">Livro</th>
                <th scope="col">Gatilho</th>
                <th scope="col">Quando foi enviado</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="item in registros" :key="item.id">
                <td class="fw-semibold">{{ item.pessoa || '---' }}</td>
                <td>{{ item.email || '---' }}</td>
                <td>{{ item.livro || '---' }}</td>
                <td>
                  <span
                    class="badge"
                    :class="classeGatilho[item.gatilho] || 'bg-secondary-subtle text-secondary-emphasis'"
                  >
                    {{ rotuloGatilho[item.gatilho] || item.gatilho || 'Automático' }}
                  </span>
                </td>
                <td>{{ formatarDataHora(item.enviadoEm) }}</td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>
    </div>
  </Sidebar>
</template>
