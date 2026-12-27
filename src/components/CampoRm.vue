<script setup>
// Campo de RM/registro com consulta (lookup): dá para digitar o RM ou abrir a lista de pessoas cadastradas.
// - selecionavel = true (Empréstimos): clicar numa linha preenche o campo com o RM.
// - selecionavel = false (Pessoas): a lista é só consulta, para ver quais RMs já existem.
import { computed, nextTick, ref } from 'vue'
import { normalizar } from '../api'

const props = defineProps({
  modelValue: { type: String, default: '' },
  pessoas: { type: Array, default: () => [] }, // lista vinda de GET /pessoas
  selecionavel: { type: Boolean, default: true },
  obrigatorio: { type: Boolean, default: false },
  placeholder: { type: String, default: '' },
  maxlength: { type: Number, default: 10 },
})
const emit = defineEmits(['update:modelValue', 'escolher', 'digitou'])

const aberto = ref(false)
const busca = ref('')
const campoBusca = ref(null)

const lista = computed(() => {
  const b = normalizar(busca.value)
  return props.pessoas
    .filter((p) => p.rm && (!b || normalizar(`${p.rm} ${p.nome} ${p.turma} ${p.tipo}`).includes(b)))
    .sort((x, y) => String(x.rm).localeCompare(String(y.rm), 'pt-BR', { numeric: true }))
})

function alternar() {
  busca.value = ''
  aberto.value = !aberto.value
  if (aberto.value) nextTick(() => campoBusca.value?.focus())
}

function digitar(e) {
  emit('digitou') // quem digita o RM deixa de ter "pessoa escolhida na lista"
  emit('update:modelValue', e.target.value)
}

function escolher(p) {
  if (!props.selecionavel) return
  emit('escolher', p)
  emit('update:modelValue', String(p.rm))
  aberto.value = false
}
</script>

<template>
  <div class="rm-lookup">
    <div class="rm-linha">
      <input
        :value="modelValue"
        type="text"
        :maxlength="maxlength"
        :required="obrigatorio"
        :placeholder="placeholder"
        @input="digitar"
      />
      <button type="button" class="rm-btn" :class="{ ativo: aberto }" title="Consultar RMs cadastrados" aria-label="Consultar RMs cadastrados" @click="alternar">
        <i class="bi bi-search"></i>
      </button>
    </div>

    <div v-if="aberto" class="rm-painel">
      <input ref="campoBusca" v-model="busca" type="text" class="rm-busca" placeholder="Buscar por RM, nome ou turma..." />
      <div class="rm-rolagem">
        <table class="rm-tabela">
          <thead>
            <tr><th>RM</th><th>Nome</th><th>Turma / Tipo</th></tr>
          </thead>
          <tbody>
            <tr v-for="p in lista" :key="p.id" :class="{ clicavel: selecionavel }" @click="escolher(p)">
              <td><strong>{{ p.rm }}</strong></td>
              <td>{{ p.nome }}</td>
              <td>{{ p.tipo === 'Aluno' ? p.turma || 'Aluno' : p.tipo }}</td>
            </tr>
            <tr v-if="!lista.length"><td colspan="3" class="rm-vazio">Nenhuma pessoa encontrada.</td></tr>
          </tbody>
        </table>
      </div>
      <p class="form-hint rm-rodape">
        {{ lista.length }} cadastrado(s).
        {{ selecionavel ? 'Clique em uma linha para usar o RM.' : 'Consulta: não use um RM que já está na lista.' }}
      </p>
    </div>
  </div>
</template>

<style scoped>
.rm-linha {
  display: flex;
  gap: 0.4rem;
}
.rm-btn {
  flex-shrink: 0;
  border: 1px solid #d0d5dd;
  background: #fff;
  border-radius: 6px;
  padding: 0 0.8rem;
  color: #4c6ef5;
  cursor: pointer;
}
.rm-btn:hover,
.rm-btn.ativo {
  background: #edf2ff;
  border-color: #4c6ef5;
}
.rm-painel {
  margin-top: 0.5rem;
  border: 1px solid #d0d5dd;
  border-radius: 8px;
  padding: 0.6rem;
  background: #f8f9fb;
}
.rm-busca {
  margin-bottom: 0.5rem;
}
.rm-rolagem {
  max-height: 210px;
  overflow-y: auto;
  background: #fff;
  border: 1px solid #e5e7eb;
  border-radius: 6px;
}
.rm-tabela {
  width: 100%;
  border-collapse: collapse;
  font-size: 0.85rem;
}
.rm-tabela th {
  position: sticky;
  top: 0;
  background: #f1f3f5;
  text-align: left;
  font-size: 0.7rem;
  text-transform: uppercase;
  color: #6b7280;
  padding: 0.4rem 0.6rem;
}
.rm-tabela td {
  padding: 0.4rem 0.6rem;
  border-top: 1px solid #f1f3f5;
}
.rm-tabela tr.clicavel {
  cursor: pointer;
}
.rm-tabela tr.clicavel:hover td {
  background: #edf2ff;
}
.rm-vazio {
  text-align: center;
  color: #868e96;
}
.rm-rodape {
  margin: 0.4rem 0 0;
}
</style>
