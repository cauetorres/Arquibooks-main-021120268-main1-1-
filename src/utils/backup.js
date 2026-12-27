// Backup dos dados em JSON.
//
// - O botão da tela "Backup" pede ao servidor todos os dados (GET /api/backup) e baixa um arquivo .json.
// - Enquanto o sistema está aberto, uma cópia é guardada no próprio navegador a cada 5 minutos. Se o servidor ou o
//   banco cair (ex.: MySQL desligado), o botão baixa essa última cópia, para a biblioteca não ficar sem nada.
// - A cópia do navegador é apagada ao sair do sistema (ela contém dados pessoais dos cadastrados).
import { CHAVE_COPIA, get, post } from '../api'

const INTERVALO_MS = 5 * 60 * 1000
const CHAVE_ULTIMO_DOWNLOAD = 'arquibooks_ultimo_backup_baixado'
const RECENTE_MS = 60 * 60 * 1000 // backup baixado na última hora conta como "recente"

function marcarDownload() {
  try {
    localStorage.setItem(CHAVE_ULTIMO_DOWNLOAD, String(Date.now()))
  } catch {
    // sem armazenamento: só não lembramos do download
  }
}

// true se o usuário baixou um backup há pouco tempo (usado para não pedir outro download ao restaurar)
export function baixouBackupRecentemente() {
  try {
    const t = Number(localStorage.getItem(CHAVE_ULTIMO_DOWNLOAD))
    return t > 0 && Date.now() - t < RECENTE_MS
  } catch {
    return false
  }
}

export function lerCopiaLocal() {
  try {
    const bruto = localStorage.getItem(CHAVE_COPIA)
    return bruto ? JSON.parse(bruto) : null
  } catch {
    return null
  }
}

function guardarCopiaLocal(dados) {
  try {
    localStorage.setItem(CHAVE_COPIA, JSON.stringify(dados))
    return true
  } catch {
    return false // navegador sem espaço ou com armazenamento bloqueado: o backup normal continua funcionando
  }
}

// Chamada em segundo plano pelo menu lateral; não mostra erro nenhum.
export async function atualizarCopiaLocal() {
  const atual = lerCopiaLocal()
  if (atual?.gerado_em_navegador && Date.now() - atual.gerado_em_navegador < INTERVALO_MS) return
  try {
    const dados = await get('/backup')
    guardarCopiaLocal({ ...dados, gerado_em_navegador: Date.now() })
  } catch {
    // servidor fora do ar: mantém a cópia que já existe
  }
}
export const INTERVALO_COPIA_MS = INTERVALO_MS

function dois(n) {
  return String(n).padStart(2, '0')
}

function nomeArquivo(d = new Date()) {
  return `arquibooks-backup-${d.getFullYear()}-${dois(d.getMonth() + 1)}-${dois(d.getDate())}_${dois(d.getHours())}-${dois(d.getMinutes())}.json`
}

function baixarJson(dados) {
  const { gerado_em_navegador: _ignorar, ...limpo } = dados
  const blob = new Blob([JSON.stringify(limpo, null, 2)], { type: 'application/json' })
  const url = URL.createObjectURL(blob)
  const a = document.createElement('a')
  a.href = url
  a.download = nomeArquivo()
  document.body.appendChild(a)
  a.click()
  a.remove()
  setTimeout(() => URL.revokeObjectURL(url), 1000)
  marcarDownload()
}

// Baixa o backup. Devolve { origem: 'servidor' } ou { origem: 'navegador', geradoEm } quando o servidor não respondeu.
export async function baixarBackup() {
  try {
    const dados = await get('/backup')
    guardarCopiaLocal({ ...dados, gerado_em_navegador: Date.now() })
    baixarJson(dados)
    return { origem: 'servidor' }
  } catch (e) {
    const copia = lerCopiaLocal()
    if (!copia) throw e
    baixarJson(copia)
    return { origem: 'navegador', geradoEm: copia.gerado_em || null }
  }
}

// Resumo de um arquivo de backup (para mostrar antes de restaurar). Devolve null se o arquivo não for um backup.
export function resumirBackup(obj) {
  if (!obj || obj.sistema !== 'ArquiBooks' || typeof obj.tabelas !== 'object' || !obj.tabelas) return null
  const n = (t) => (Array.isArray(obj.tabelas[t]) ? obj.tabelas[t].length : 0)
  return {
    geradoEm: obj.gerado_em || null,
    pessoas: n('tb_pessoa'),
    livros: n('tb_livro'),
    emprestimos: n('tb_emprestimo'),
  }
}

export const restaurarBackup = (obj) => post('/backup/restaurar', obj)
